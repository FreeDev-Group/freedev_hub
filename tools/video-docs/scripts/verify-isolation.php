<?php

use App\Models\User;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;

$app = require __DIR__.'/bootstrap.php';
$run = getenv('VIDEO_RUN_DIR');
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $run.'/demo.sqlite'
    || storage_path() !== $run.'/storage' || $app->environmentPath() !== $run
    || config('mail.default') !== 'array' || ! (Mail::getFacadeRoot() instanceof MailFake)
    || ! Http::preventingStrayRequests() || User::where('email', 'not like', '%@video.freedev.test')->exists()) {
    throw new RuntimeException('Demo isolation verification failed.');
}

// This must throw before any network connection is attempted.
try {
    Http::get('https://external-service.invalid/video-isolation-check');
    throw new RuntimeException('Outbound HTTP was not blocked.');
} catch (StrayRequestException) {
    // Expected: even an accidental new integration call must fail closed.
}

echo "Isolated database, storage, accounts, mail and outbound HTTP verified.\n";
