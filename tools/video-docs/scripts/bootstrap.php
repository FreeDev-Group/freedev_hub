<?php

// This entry point belongs only to the offline video harness, never to production.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

require __DIR__.'/../../../vendor/autoload.php';

$run = getenv('VIDEO_RUN_DIR');
if (! $run || ! is_file($run.'/.video-docs-run') || realpath(dirname($run)) !== realpath(__DIR__.'/../../../.video-docs/work')) {
    throw new RuntimeException('An isolated video run directory is required. Use npm run video:demo.');
}
if (getenv('APP_ENV') !== 'video-docs' || getenv('DB_CONNECTION') !== 'sqlite' || getenv('DB_DATABASE') !== $run.'/demo.sqlite') {
    throw new RuntimeException('Refusing to boot outside the isolated video database.');
}

$app = require __DIR__.'/../../../bootstrap/app.php';
// Never load the developer's .env or production caches/storage.
$app->useEnvironmentPath($run);
$app->loadEnvironmentFrom('.env');
$app->useStoragePath($run.'/storage');
$app->make(Kernel::class)->bootstrap();

// Real authorization, sessions, CSRF and Fortify remain enabled. All outbound HTTP is fail-closed.
Http::preventStrayRequests();
Mail::fake();
$french = getenv('VIDEO_LANGUAGE') === 'fr';
$answer = $french
    ? "**Réponse simulée pour cette démonstration.**\n\nUne closure est une fonction anonyme que vous pouvez transmettre comme une valeur.\n\n```php\n\$double = fn (int \$n): int => \$n * 2;\necho \$double(4); // 8\n```\n\nEssayez de modifier cette fonction pour tripler une valeur."
    : "**Simulated response for this demonstration.**\n\nA closure is an anonymous function you can pass as a value.\n\n```php\n\$double = fn (int \$n): int => \$n * 2;\necho \$double(4); // 8\n```\n\nTry changing this function to triple a value.";
Http::fake(['127.0.0.1:11434/api/chat' => Http::response(
    json_encode(['message' => ['content' => $answer], 'done' => false])."\n".
    json_encode(['done' => true, 'done_reason' => 'stop', 'prompt_eval_count' => 24, 'eval_count' => 60])."\n",
    200, ['Content-Type' => 'application/x-ndjson'],
)]);

return $app;
