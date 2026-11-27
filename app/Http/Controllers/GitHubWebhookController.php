<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessGitHubWebhook;
use App\Services\GitHub\GitHubClient;
use App\Services\GitHub\WebhookProcessor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Receives GitHub App webhooks: HMAC-SHA256 signature check (X-Hub-Signature-256) against the
 * encrypted webhook secret, duplicate delivery protection, then queued processing.
 */
class GitHubWebhookController extends Controller
{
    public function __invoke(Request $request, GitHubClient $client): JsonResponse
    {
        $setting = $client->setting();
        abort_unless($setting?->enabled && $setting->hasSecret('webhook_secret'), 404);

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $setting->secrets['webhook_secret']);
        abort_unless(hash_equals($expected, (string) $request->header('X-Hub-Signature-256')), 401, 'Invalid signature.');

        $event = (string) $request->header('X-GitHub-Event');
        $delivery = (string) $request->header('X-GitHub-Delivery');
        abort_unless(preg_match('/^[a-z_]{1,50}$/', $event) && preg_match('/^[A-Za-z0-9-]{1,100}$/', $delivery), 400);

        if ($event === 'ping') {
            return response()->json(['status' => 'pong']);
        }

        if (! in_array($event, WebhookProcessor::EVENTS, true)) {
            return response()->json(['status' => 'ignored'], 202);
        }

        $payload = $request->json()->all();

        try {
            DB::table('github_webhook_deliveries')->insert([
                'delivery_id' => $delivery,
                'event' => $event,
                'action' => isset($payload['action']) ? mb_substr((string) $payload['action'], 0, 50) : null,
                'received_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['status' => 'duplicate']);
        }

        ProcessGitHubWebhook::dispatch($event, Arr::only($payload, [
            'action', 'repository', 'installation', 'sender', 'commits', 'issue', 'pull_request', 'review',
            'repositories', 'repositories_added', 'repositories_removed',
        ]));

        return response()->json(['status' => 'queued'], 202);
    }
}
