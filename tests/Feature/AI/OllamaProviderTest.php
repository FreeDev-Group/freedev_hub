<?php

namespace Tests\Feature\AI;

use App\Services\AI\AIProviderException;
use App\Services\AI\ChatRequest;
use App\Services\AI\Providers\OllamaProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class OllamaProviderTest extends AiTestCase
{
    private function provider(array $overrides = []): OllamaProvider
    {
        return new OllamaProvider(array_merge(config('ai.providers.ollama'), $overrides));
    }

    private function request(): ChatRequest
    {
        return new ChatRequest('qwen3:1.7b', [['role' => 'system', 'content' => 'You are a tutor.'], ['role' => 'user', 'content' => 'Hi']], 256, 2048, 300);
    }

    public function test_streams_chunks_and_reports_usage(): void
    {
        $this->fakeOllama(['Hel', 'lo', ' **world**']);
        $deltas = [];

        $result = $this->provider()->stream($this->request(), function (string $delta) use (&$deltas) {
            $deltas[] = $delta;

            return true;
        });

        $this->assertSame(['Hel', 'lo', ' **world**'], $deltas);
        $this->assertSame('Hello **world**', $result->content);
        $this->assertFalse($result->cancelled);
        $this->assertSame('stop', $result->finishReason);
        $this->assertSame(42, $result->promptTokens);
        $this->assertSame(7, $result->completionTokens);
        $this->assertSame(3250, $result->durationMs);

        Http::assertSent(function (Request $request) {
            return $request->url() === self::CHAT_URL
                && $request['stream'] === true
                && $request['think'] === false
                && $request['model'] === 'qwen3:1.7b'
                && $request['options'] === ['num_predict' => 256, 'num_ctx' => 2048]
                && $request['messages'][0]['role'] === 'system';
        });
    }

    public function test_callback_returning_false_stops_the_stream(): void
    {
        $this->fakeOllama(['one', 'two', 'three']);

        $result = $this->provider()->stream($this->request(), fn (string $delta) => $delta !== 'two');

        $this->assertTrue($result->cancelled);
        $this->assertSame('onetwo', $result->content);
    }

    public function test_retries_without_think_when_the_server_rejects_it(): void
    {
        Http::fake([self::CHAT_URL => Http::sequence()
            ->push(['error' => 'registry.ollama.ai/library/x does not support thinking'], 400)
            ->push($this->ndjson(['ok']), 200)]);

        $result = $this->provider()->stream($this->request(), fn () => true);

        $this->assertSame('ok', $result->content);
        $recorded = Http::recorded();
        $this->assertCount(2, $recorded);
        $this->assertArrayNotHasKey('think', $recorded[1][0]->data());
    }

    /**
     * @return array<string, array{0: callable(): mixed, 1: string}>
     */
    public static function failures(): array
    {
        return [
            'model not installed' => [fn () => Http::response(['error' => 'model "qwen3:1.7b" not found, try pulling it first'], 404), AIProviderException::MODEL_UNAVAILABLE],
            'server error' => [fn () => Http::response(['error' => 'boom'], 500), AIProviderException::UNAVAILABLE],
            'error inside the stream' => [fn () => Http::response(json_encode(['error' => 'out of memory'])."\n", 200), AIProviderException::UNAVAILABLE],
            'stream without final chunk' => [fn () => Http::response(json_encode(['message' => ['content' => 'cut'], 'done' => false])."\n", 200), AIProviderException::INVALID_RESPONSE],
            'malformed line' => [fn () => Http::response("not json\n", 200), AIProviderException::INVALID_RESPONSE],
            'connection refused' => [fn () => throw new ConnectionException('cURL error 7: Failed to connect to 127.0.0.1 port 11434'), AIProviderException::UNAVAILABLE],
            'timeout' => [fn () => throw new ConnectionException('cURL error 28: Operation timed out after 300001 milliseconds'), AIProviderException::TIMEOUT],
        ];
    }

    #[DataProvider('failures')]
    public function test_failures_map_to_stable_codes(callable $response, string $code): void
    {
        Http::fake($response);

        try {
            $this->provider()->stream($this->request(), fn () => true);
            $this->fail("Expected provider error [{$code}].");
        } catch (AIProviderException $e) {
            $this->assertSame($code, $e->errorCode, $e->getMessage());
        }
    }

    public function test_endpoint_must_be_an_allowlisted_host(): void
    {
        Http::fake();

        foreach (['http://169.254.169.254', 'http://10.0.0.5:11434', 'ftp://127.0.0.1', 'http://user:pass@127.0.0.1:11434', 'http://127.0.0.1.evil.test'] as $url) {
            try {
                $this->provider(['base_url' => $url])->stream($this->request(), fn () => true);
                $this->fail("Endpoint {$url} should be refused.");
            } catch (AIProviderException $e) {
                $this->assertSame(AIProviderException::NOT_ALLOWED, $e->errorCode);
            }
        }

        Http::assertNothingSent();
    }

    public function test_check_lists_installed_models(): void
    {
        Http::fake([
            '127.0.0.1:11434/api/version' => Http::response(['version' => '0.12.3']),
            '127.0.0.1:11434/api/tags' => Http::response(['models' => [['name' => 'qwen3:4b-instruct'], ['name' => 'qwen3:1.7b']]]),
        ]);

        $this->assertSame(['ok' => true, 'version' => '0.12.3', 'models' => ['qwen3:1.7b', 'qwen3:4b-instruct'], 'error' => null], $this->provider()->check());
    }

    public function test_check_reports_an_unreachable_server(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));
        $check = $this->provider()->check();
        $this->assertFalse($check['ok']);
        $this->assertSame([], $check['models']);
    }
}
