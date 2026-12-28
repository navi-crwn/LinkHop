<?php

namespace App\Support;

/**
 * Services on the internet that can tell where a visitor is or whether they use a VPN. Asking one hands it the visitor's
 * IP address, so each is off until the operator switches it on by name (SEND_VISITOR_IP_TO_... in .env,
 * config/services.php). An API key alone switches nothing on.
 */
class OutsideLookups
{
    /** The names people know the services by, for the privacy page. */
    public const NAMES = [
        'freeipapi' => 'freeipapi.com', 'ipapi' => 'ip-api.com', 'ipapico' => 'ipapi.co', 'ipinfo' => 'ipinfo.io', 'abstractapi' => 'abstractapi.com',
        'proxycheck' => 'proxycheck.io', 'iphub' => 'iphub.info', 'ipqualityscore' => 'ipqualityscore.com', 'vpnapi' => 'vpnapi.io',
    ];

    public static function allowed(string $service): bool
    {
        return (bool) config('services.visitor_lookups.'.$service, false);
    }
}
