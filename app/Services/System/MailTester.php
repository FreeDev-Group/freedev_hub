<?php

namespace App\Services\System;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Throwable;

/**
 * Opens (and closes) an SMTP connection with candidate settings, without sending.
 */
class MailTester
{
    public function __construct(protected HostGuard $guard) {}

    /**
     * @param  array<string, mixed>  $mail  values keyed like the settings
     * @return array{ok: bool, message: string}
     */
    public function test(array $mail): array
    {
        $this->guard->assertAllowed((string) $mail['mail.host'], 'mail.host');

        try {
            $transport = $this->transport($mail);
            $transport->start();
            $transport->stop();

            return ['ok' => true, 'message' => __('Connected to :host on port :port.', ['host' => $mail['mail.host'], 'port' => $mail['mail.port']])];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => self::sanitize($e->getMessage(), $mail)];
        }
    }

    protected function transport(array $mail): EsmtpTransport
    {
        $transport = new EsmtpTransport((string) $mail['mail.host'], (int) $mail['mail.port'], $mail['mail.encryption'] === 'ssl' ? true : null);

        if ($mail['mail.encryption'] === 'none') {
            $transport->setAutoTls(false);
        }

        $transport->getStream()->setTimeout(8);

        if ($mail['mail.username']) {
            $transport->setUsername((string) $mail['mail.username']);
            $transport->setPassword((string) ($mail['mail.password'] ?? ''));
        }

        return $transport;
    }

    /**
     * Removes credentials from transport error messages.
     */
    public static function sanitize(string $message, array $mail = []): string
    {
        foreach (['mail.password', 'mail.username'] as $key) {
            if (filled($mail[$key] ?? null)) {
                $message = str_replace((string) $mail[$key], '[redacted]', $message);
            }
        }

        $message = preg_replace('/\s+/', ' ', $message);

        return mb_substr(trim((string) $message), 0, 250);
    }
}
