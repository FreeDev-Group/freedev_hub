<?php

namespace App\Services\System;

use Illuminate\Validation\ValidationException;

/**
 * SSRF protection for outbound connections configured through the UI.
 *
 * Hosts must resolve exclusively to public addresses unless private networks
 * are explicitly allowed by the server configuration (config/system.php).
 */
class HostGuard
{
    public const SMTP_PORTS = [25, 465, 587, 2525, 1025];

    public function assertAllowed(string $host, string $field = 'host'): void
    {
        if (! preg_match('/^[A-Za-z0-9.-]+$/', $host)) {
            throw ValidationException::withMessages([$field => __('Enter a valid host name.')]);
        }

        if (config('system.allow_private_network')) {
            return;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);

        if ($addresses === []) {
            throw ValidationException::withMessages([$field => __('The host could not be resolved.')]);
        }

        foreach ($addresses as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw ValidationException::withMessages([$field => __('Connections to private or reserved network addresses are not allowed.')]);
            }
        }
    }

    /**
     * @return list<string>
     */
    protected function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn ($r) => $r['ip'] ?? $r['ipv6'] ?? null, $records)));
    }
}
