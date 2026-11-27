<?php

namespace App\Actions\System;

use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevokeSession
{
    public function __construct(protected AuditLogger $audit) {}

    /**
     * Session ids are never sent to the browser; sessions are referenced by a SHA-256 hash.
     */
    public static function reference(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    public function handle(User $actor, string $reference, string $currentSessionId): void
    {
        if (hash_equals(self::reference($currentSessionId), $reference)) {
            throw ValidationException::withMessages(['session' => __('Use “Log out” to end your current session.')]);
        }

        $sessionId = DB::table('sessions')->pluck('id')->first(fn ($id) => hash_equals(self::reference($id), $reference));
        $session = $sessionId ? DB::table('sessions')->where('id', $sessionId)->first(['id', 'user_id', 'ip_address']) : null;

        if (! $session) {
            return; // Already ended: idempotent.
        }

        DB::table('sessions')->where('id', $sessionId)->delete();
        $this->audit->record('security.session_revoked', $session->user_id ? User::find($session->user_id) : null, ['ip_address' => $session->ip_address], $actor);
    }
}
