<?php

namespace App\Services\AI\Providers;

use App\Services\AI\AIProviderException;
use App\Services\AI\ChatRequest;
use App\Services\AI\ChatResult;
use App\Services\AI\Contracts\AIProviderInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Local Ollama server (https://github.com/ollama/ollama/blob/main/docs/api.md).
 *
 * The endpoint comes from config/ai.php only and must resolve to an allowlisted
 * host; redirects are never followed. Answers are streamed from /api/chat
 * (newline-delimited JSON).
 */
class OllamaProvider implements AIProviderInterface
{
    /**
     * @param  array{base_url: string, allowed_hosts: list<string>, keep_alive: ?string, think: bool, connect_timeout: int}  $config
     */
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'ollama';
    }

    public function stream(ChatRequest $request, callable $onDelta): ChatResult
    {
        $payload = [
            'model' => $request->model,
            'messages' => $request->messages,
            'stream' => true,
            'think' => (bool) $this->config['think'],
            'options' => ['num_predict' => $request->maxTokens, 'num_ctx' => $request->contextLength],
        ];

        if (filled($this->config['keep_alive'] ?? null)) {
            $payload['keep_alive'] = $this->config['keep_alive'];
        }

        $started = microtime(true);
        $response = $this->post($payload, $request->timeout);

        // Older Ollama versions and non-reasoning models may reject the "think" option: retry once without it.
        if ($response->status() === 400 && str_contains(strtolower((string) $this->errorOf($response)), 'think')) {
            unset($payload['think']);
            $response = $this->post($payload, $request->timeout);
        }

        if ($response->failed()) {
            $error = $this->errorOf($response);

            throw new AIProviderException(
                $response->status() === 404 ? AIProviderException::MODEL_UNAVAILABLE : AIProviderException::UNAVAILABLE,
                'Ollama HTTP '.$response->status().($error ? ': '.Str::limit($error, 200) : ''),
            );
        }

        $body = $response->toPsrResponse()->getBody();
        $content = '';
        $buffer = '';
        $final = null;

        try {
            while (! $body->eof()) {
                if (microtime(true) - $started > $request->timeout) {
                    throw new AIProviderException(AIProviderException::TIMEOUT, "Generation exceeded {$request->timeout} s");
                }

                $buffer .= $body->read(1024);

                while (($newline = strpos($buffer, "\n")) !== false) {
                    $line = substr($buffer, 0, $newline);
                    $buffer = substr($buffer, $newline + 1);

                    if (($chunk = $this->decode($line)) === null) {
                        continue;
                    }

                    $delta = (string) ($chunk['message']['content'] ?? '');

                    if ($delta !== '') {
                        $content .= $delta;

                        if ($onDelta($delta) === false) {
                            $body->close();

                            return new ChatResult($content, cancelled: true, finishReason: 'cancelled', durationMs: $this->elapsed($started));
                        }
                    }

                    if ($chunk['done'] ?? false) {
                        $final = $chunk;
                        break 2;
                    }
                }
            }
        } catch (AIProviderException $e) {
            throw $e;
        } catch (Throwable $e) {
            $timedOut = microtime(true) - $started >= $request->timeout - 1;

            throw new AIProviderException($timedOut ? AIProviderException::TIMEOUT : AIProviderException::UNAVAILABLE, 'Stream interrupted: '.class_basename($e));
        }

        // A last line without a trailing newline.
        if ($final === null && ($chunk = $this->decode($buffer)) !== null) {
            $content .= (string) ($chunk['message']['content'] ?? '');
            $final = ($chunk['done'] ?? false) ? $chunk : null;
        }

        if ($final === null) {
            throw new AIProviderException(AIProviderException::INVALID_RESPONSE, 'Stream ended without a final chunk');
        }

        return new ChatResult(
            $content,
            finishReason: isset($final['done_reason']) ? (string) $final['done_reason'] : 'stop',
            promptTokens: isset($final['prompt_eval_count']) ? (int) $final['prompt_eval_count'] : null,
            completionTokens: isset($final['eval_count']) ? (int) $final['eval_count'] : null,
            durationMs: isset($final['total_duration']) ? (int) round($final['total_duration'] / 1_000_000) : $this->elapsed($started),
        );
    }

    public function models(): array
    {
        $response = $this->send(fn (PendingRequest $http) => $http->timeout(10)->get('/api/tags'));

        if ($response->failed()) {
            throw new AIProviderException(AIProviderException::UNAVAILABLE, 'Ollama HTTP '.$response->status());
        }

        $models = collect($response->json('models', []))
            ->map(fn ($model) => is_array($model) ? (string) ($model['name'] ?? $model['model'] ?? '') : '')
            ->filter()->unique()->sort()->values()->all();

        return $models;
    }

    public function check(): array
    {
        try {
            $version = $this->send(fn (PendingRequest $http) => $http->timeout(10)->get('/api/version'));

            if ($version->failed()) {
                throw new AIProviderException(AIProviderException::UNAVAILABLE, 'Ollama HTTP '.$version->status());
            }

            return ['ok' => true, 'version' => (string) $version->json('version') ?: null, 'models' => $this->models(), 'error' => null];
        } catch (AIProviderException $e) {
            return ['ok' => false, 'version' => null, 'models' => [], 'error' => $e->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function post(array $payload, int $timeout): Response
    {
        return $this->send(fn (PendingRequest $http) => $http
            ->timeout($timeout)
            ->withOptions(['stream' => true, 'read_timeout' => $timeout])
            ->post('/api/chat', $payload));
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     */
    private function send(callable $call): Response
    {
        $http = Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->connectTimeout((int) ($this->config['connect_timeout'] ?? 5))
            ->withOptions(['allow_redirects' => false]);

        try {
            return $call($http);
        } catch (ConnectionException $e) {
            $timedOut = str_contains(strtolower($e->getMessage()), 'timed out') || str_contains($e->getMessage(), 'cURL error 28');

            throw new AIProviderException($timedOut ? AIProviderException::TIMEOUT : AIProviderException::UNAVAILABLE, $timedOut ? 'Ollama request timed out' : 'Ollama is not reachable');
        }
    }

    /**
     * The configured endpoint, only when it targets an allowlisted host over HTTP(S).
     */
    private function baseUrl(): string
    {
        $url = rtrim((string) $this->config['base_url'], '/');
        $parts = parse_url($url);
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        $allowed = array_map(fn ($h) => strtolower(trim($h, '[] ')), $this->config['allowed_hosts'] ?? []);

        if (! in_array($parts['scheme'] ?? null, ['http', 'https'], true) || $host === '' || ! in_array($host, $allowed, true)
            || isset($parts['user']) || isset($parts['pass'])) {
            throw new AIProviderException(AIProviderException::NOT_ALLOWED, 'AI_BASE_URL host is not in AI_ALLOWED_HOSTS');
        }

        return $url;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decode(string $line): ?array
    {
        $line = trim($line);

        if ($line === '') {
            return null;
        }

        $chunk = json_decode($line, true);

        if (! is_array($chunk)) {
            throw new AIProviderException(AIProviderException::INVALID_RESPONSE, 'Malformed stream line');
        }

        if (isset($chunk['error'])) {
            throw new AIProviderException(AIProviderException::UNAVAILABLE, 'Ollama: '.Str::limit((string) $chunk['error'], 200));
        }

        return $chunk;
    }

    private function errorOf(Response $response): ?string
    {
        $error = rescue(fn () => $response->json('error'), null, report: false);

        return is_string($error) ? $error : null;
    }

    private function elapsed(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }
}
