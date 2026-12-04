<?php

// OpenRiC Workspace - a request to an address someone else gave (a peer, a harvest source, a webhook, a sign-in provider)
// goes to a public address and stays there (adversarial tests, after the external audit of 8 November 2026). The host is
// resolved once, every address it resolves to must be public (no loopback, private, link-local, reserved or cloud
// metadata range), and the request then connects to the address that was checked (curl's CURLOPT_RESOLVE), so a name
// that resolves again to an inside address (DNS rebinding) is not reached; and no redirect is followed, since a public
// server could send the request on to an inside one.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Support;

use InvalidArgumentException;

final class OutboundAddress
{
    /** Whether a URL is http(s), has no user part and names a host whose every address is public. */
    public static function isPublic(string $url): bool
    {
        try {
            self::options($url);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** The options below, or null when the URL is not one to a public address. @return array<string, mixed>|null */
    public static function tryOptions(string $url): ?array
    {
        try {
            return self::options($url);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * The HTTP client's options for a request to the URL: connect to the public address checked, follow no redirect.
     * Where config workspace.webhooks_check_hosts is off (tests, or an install that reaches its peers inside its own
     * network on purpose), the address is not checked, but redirects are still not followed.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException when the URL is not one to a public address
     */
    public static function options(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException(__('Give a public http or https address.'));
        }
        if (! config('workspace.webhooks_check_hosts', true)) {
            return ['allow_redirects' => false];
        }
        $host = trim($parts['host'], '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host]
            : [...(gethostbynamel($host) ?: []), ...array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6')];
        if ($addresses === [] || array_filter($addresses, fn ($ip) => ! self::publicIp($ip)) !== []) {
            throw new InvalidArgumentException(__('The address is not a public one.'));
        }
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $ip = $addresses[0];

        return ['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)]]];
    }

    /** Not loopback, private, link-local, reserved, carrier-grade NAT, or an IPv4 address dressed as IPv6. */
    private static function publicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        // PHP's flags leave out 100.64.0.0/10 (shared address space, used inside clouds) and IPv4-mapped IPv6.
        if (str_contains($ip, '.') && (ip2long($ip) & 0xFFC00000) === (ip2long('100.64.0.0') & 0xFFC00000)) {
            return false;
        }

        return ! preg_match('/^::ffff:/i', $ip);
    }
}
