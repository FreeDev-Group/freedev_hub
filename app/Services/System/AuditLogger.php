<?php

namespace App\Services\System;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Records sensitive actions. Values of secret-looking keys are always masked.
 */
class AuditLogger
{
    private const SECRET_PATTERN = '/pass|secret|token|private|key|credential/i';

    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(string $action, ?Model $subject = null, array $properties = [], ?User $actor = null): AuditLog
    {
        $request = app()->runningInConsole() ? null : Request::instance();

        return AuditLog::create([
            'user_id' => ($actor ?? Auth::user())?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'properties' => $properties === [] ? null : self::mask($properties),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function mask(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = self::mask($value);
            } elseif (is_string($key) && preg_match(self::SECRET_PATTERN, $key) && $value !== null && $value !== '') {
                $values[$key] = '[redacted]';
            }
        }

        return $values;
    }

    /**
     * Changed keys between two value sets, masked: ['key' => ['from' => ..., 'to' => ...]].
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public static function diff(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $key => $value) {
            if (($before[$key] ?? null) !== $value) {
                $changes[$key] = ['from' => $before[$key] ?? null, 'to' => $value];
            }
        }

        foreach ($changes as $key => $change) {
            if (preg_match(self::SECRET_PATTERN, (string) $key)) {
                $changes[$key] = ['from' => '[redacted]', 'to' => '[redacted]'];
            }
        }

        return $changes;
    }
}
