<?php

namespace App\Services\System;

use Illuminate\Contracts\Encryption\Encrypter as EncrypterContract;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Validates the application encryption key without ever exposing, generating or replacing it.
 * Used by `system:verify-encryption`, which deploy.sh runs before migrations and activation.
 */
class EncryptionKeyValidator
{
    /**
     * Problems with a raw APP_KEY value for the given cipher (empty when valid). Messages never contain the key.
     *
     * @return list<string>
     */
    public function keyProblems(?string $key, ?string $cipher, string $label = 'APP_KEY'): array
    {
        $cipher = (string) $cipher;
        $lengths = ['aes-128-cbc' => 16, 'aes-256-cbc' => 32, 'aes-128-gcm' => 16, 'aes-256-gcm' => 32];
        $expected = $lengths[strtolower($cipher)] ?? null;

        if ($expected === null) {
            return ["Unsupported cipher [{$cipher}]; expected one of AES-128-CBC, AES-256-CBC, AES-128-GCM, AES-256-GCM."];
        }

        $key = trim((string) $key);

        if ($key === '') {
            return ["{$label} is empty."];
        }

        if (! Str::startsWith($key, 'base64:')) {
            return ["{$label} must use the 'base64:' prefix produced by Laravel."];
        }

        $decoded = base64_decode(Str::after($key, 'base64:'), true);

        if ($decoded === false || $decoded === '') {
            return ["{$label} is not valid base64 after the 'base64:' prefix."];
        }

        if (strlen($decoded) !== $expected) {
            return ["{$label} decodes to ".strlen($decoded)." bytes; {$cipher} requires {$expected} bytes."];
        }

        return Encrypter::supported($decoded, $cipher) ? [] : ["{$label} is not supported by {$cipher}."];
    }

    /**
     * Validates the configured key and previous keys, then resolves Laravel's encrypter and round-trips a value.
     *
     * @return list<string>
     */
    public function configuredProblems(): array
    {
        $cipher = config('app.cipher');
        $problems = $this->keyProblems(config('app.key'), $cipher);

        foreach (array_values((array) config('app.previous_keys', [])) as $i => $previous) {
            array_push($problems, ...$this->keyProblems($previous, $cipher, 'APP_PREVIOUS_KEYS #'.($i + 1)));
        }

        if ($problems !== []) {
            return $problems;
        }

        try {
            $encrypter = app(EncrypterContract::class);
            $probe = Str::random(32);

            if ($encrypter->decrypt($encrypter->encrypt($probe, false), false) !== $probe) {
                return ['The encryption service did not round-trip a test value.'];
            }
        } catch (Throwable $e) {
            return ['The encryption service could not be resolved: '.class_basename($e).'.'];
        }

        return [];
    }
}
