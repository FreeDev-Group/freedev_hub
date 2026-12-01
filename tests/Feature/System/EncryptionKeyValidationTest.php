<?php

namespace Tests\Feature\System;

use App\Services\System\EncryptionKeyValidator;
use Illuminate\Contracts\Encryption\Encrypter;
use Tests\TestCase;

class EncryptionKeyValidationTest extends TestCase
{
    private function key(int $bytes): string
    {
        return 'base64:'.base64_encode(random_bytes($bytes));
    }

    /** Swaps the key as a new release would see it: config changes, encrypter resolved afresh. */
    private function useKey(?string $key, string $cipher = 'AES-256-CBC'): void
    {
        config(['app.key' => $key, 'app.cipher' => $cipher, 'app.previous_keys' => []]);
        $this->app->forgetInstance('encrypter');
        $this->app->forgetInstance(Encrypter::class);
    }

    public function test_valid_keys_pass_for_each_supported_cipher(): void
    {
        $validator = new EncryptionKeyValidator;

        $this->assertSame([], $validator->keyProblems($this->key(32), 'AES-256-CBC'));
        $this->assertSame([], $validator->keyProblems($this->key(32), 'aes-256-gcm'));
        $this->assertSame([], $validator->keyProblems($this->key(16), 'AES-128-CBC'));
    }

    public function test_invalid_keys_are_rejected_without_exposing_them(): void
    {
        $validator = new EncryptionKeyValidator;
        $short = $this->key(16);
        $cases = [
            '' => 'is empty',
            $short => 'decodes to 16 bytes; AES-256-CBC requires 32',
            'base64:not*valid*base64' => 'not valid base64',
            base64_encode(random_bytes(32)) => "'base64:' prefix",
            str_repeat('a', 32) => "'base64:' prefix",
        ];

        foreach ($cases as $key => $expected) {
            $problems = $validator->keyProblems($key, 'AES-256-CBC');
            $this->assertCount(1, $problems);
            $this->assertStringContainsString($expected, $problems[0]);
            if ($key !== '') {
                $this->assertStringNotContainsString((string) $key, $problems[0]);
            }
        }

        $this->assertStringContainsString('Unsupported cipher', $validator->keyProblems($this->key(32), 'DES')[0]);
    }

    public function test_command_passes_with_a_valid_key_and_working_encrypter(): void
    {
        $this->useKey($this->key(32));

        $this->artisan('system:verify-encryption')
            ->expectsOutputToContain('Encryption key valid for AES-256-CBC')
            ->assertExitCode(0);
    }

    public function test_command_fails_on_invalid_key_and_never_prints_or_changes_it(): void
    {
        $short = $this->key(16);
        $this->useKey($short);

        $this->artisan('system:verify-encryption')
            ->expectsOutputToContain('APP_KEY decodes to 16 bytes; AES-256-CBC requires 32 bytes.')
            ->doesntExpectOutputToContain($short)
            ->assertExitCode(1);

        $this->assertSame($short, config('app.key'));
    }

    public function test_command_fails_on_missing_key_and_invalid_previous_key(): void
    {
        $this->useKey(null);
        $this->artisan('system:verify-encryption')->expectsOutputToContain('APP_KEY is empty.')->assertExitCode(1);

        $this->useKey($this->key(32));
        config(['app.previous_keys' => ['base64:abc']]);
        $this->artisan('system:verify-encryption')->expectsOutputToContain('APP_PREVIOUS_KEYS #1')->assertExitCode(1);
    }

    public function test_command_fails_when_the_encrypter_cannot_be_resolved(): void
    {
        $this->useKey($this->key(32));
        $this->app->bind(Encrypter::class, fn () => throw new \RuntimeException('boom'));

        $this->artisan('system:verify-encryption')
            ->expectsOutputToContain('The encryption service could not be resolved: RuntimeException.')
            ->assertExitCode(1);
    }
}
