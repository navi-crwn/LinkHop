<?php

namespace App\Support;

use Hop\Safety\UrlGuard;

/**
 * Decides whether a webhook address may be called: https only, no login in the address, and every address the host
 * resolves to has to be a public one (no loopback, private, link-local, shared-address or cloud-metadata ranges,
 * also when written inside an IPv6 address). The delivery pins the connection to the address checked here, so
 * a host that changes its answer between the check and the call cannot reach an internal network.
 */
class WebhookGuard extends UrlGuard
{
    /**
     * @return array{0: string|null, 1: list<string>, 2: string, 3: int} problem (a code for the message), resolved IPs, host, port
     */
    public function inspect(?string $url): array
    {
        $parts = is_string($url) ? parse_url($url) : false;
        if (! $parts || empty($parts['scheme']) || empty($parts['host'])) {
            return ['invalid', [], '', 0];
        }
        $host = strtolower(trim($parts['host'], '[]'));
        $port = (int) ($parts['port'] ?? 443);
        if (strtolower($parts['scheme']) !== 'https') {
            return ['https', [], $host, $port];
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['userinfo', [], $host, $port];
        }
        if ($port < 1 || $port > 65535) {
            return ['invalid', [], $host, $port];
        }
        if ($host === 'localhost' || preg_match('/\.(localhost|local|internal|lan|home|corp|intranet)$/', $host)) {
            return ['private', [], $host, $port];
        }
        $ips = $this->resolveHost($host);
        if ($ips === []) {
            return ['resolve', [], $host, $port];
        }
        foreach ($ips as $ip) {
            if (! $this->isPublicAddress($ip)) {
                return ['private', $ips, $host, $port];
            }
        }

        return [null, array_values($ips), $host, $port];
    }

    public function isSafe(?string $url): bool
    {
        return $this->inspect($url)[0] === null;
    }

    /** The message for a problem code from inspect(). */
    public static function message(string $code): string
    {
        return match ($code) {
            'https' => __('The address has to start with https://'),
            'userinfo' => __('The address cannot contain a user name or password.'),
            'private' => __('This address points to a private or internal network, which is not allowed.'),
            'resolve' => __('We could not find this address. Check the spelling.'),
            default => __('That is not a valid web address.'),
        };
    }

    /** The package's check, open to the callers here. fec0::/10, private addresses from before fc00::/7, is the one range it lets through. */
    public function isPublicAddress(string $ip): bool
    {
        return ! preg_match('/^fe[c-f]/i', $ip) && $this->isPublicIp($ip);
    }
}
