<?php

return [
    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],
    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],
    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],
    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    // Only read by `hop:bootstrap`, which moves these into the `apps` table (HopApp).
    // PixelHop: image hosting (p.hel.ink).
    'pixelhop' => [
        'url' => env('PIXELHOP_URL'),
        'sso_secret' => env('PIXELHOP_SSO_SECRET'),
    ],
    // NoteHop: encrypted notes (note.hel.ink).
    'notehop' => [
        'url' => env('NOTEHOP_URL'),
        // NoteHop's optional second domain for share links (its NOTEHOP_SHARE_URL); also a NoteHop host here.
        'share_url' => env('NOTEHOP_SHARE_URL'),
        'sso_secret' => env('NOTEHOP_SSO_SECRET'),
    ],
    // Imperium: the HOP control center (admin_client; hidden from the sidebar).
    'imperium' => [
        'url' => env('IMPERIUM_URL'),
        'sso_secret' => env('IMPERIUM_SSO_SECRET'),
    ],
    'citadel' => [
        'url' => env('CITADEL_URL'),
        'sso_secret' => env('CITADEL_SSO_SECRET'),
    ],
    // The check against bots on the guest link form and the abuse report. Without keys those forms are refused in production,
    // so that a lost key never switches it off by itself; TURNSTILE_ENABLED=false goes without it on purpose.
    'turnstile' => [
        'enabled' => (bool) env('TURNSTILE_ENABLED', true),
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
    ],
    'ipinfo' => [
        'api_key' => env('IPINFO_API_KEY'), // Optional, 50k/month free without key
    ],
    'abstractapi' => [
        'api_key' => env('ABSTRACTAPI_KEY'), // Required, 20k/month free
    ],
    'proxycheck' => [
        'api_key' => env('PROXYCHECK_API_KEY'), // Optional, 1k/day free, 10k with key
    ],
    'iphub' => [
        'api_key' => env('IPHUB_API_KEY'), // Required, 1k/day free
    ],
    'ipqualityscore' => [
        'api_key' => env('IPQUALITYSCORE_API_KEY'), // Required, 5k/month free
    ],
    // Services that are given a visitor's IP address, one switch each, off by default (App\Support\OutsideLookups).
    // The first five say where a visitor is and are asked only when the local database has no answer; the last four
    // say whether a visitor uses a VPN or proxy.
    'visitor_lookups' => [
        'freeipapi' => env('SEND_VISITOR_IP_TO_FREEIPAPI', false),
        'ipapi' => env('SEND_VISITOR_IP_TO_IPAPI_COM', false),
        'ipapico' => env('SEND_VISITOR_IP_TO_IPAPI_CO', false),
        'ipinfo' => env('SEND_VISITOR_IP_TO_IPINFO', false),
        'abstractapi' => env('SEND_VISITOR_IP_TO_ABSTRACTAPI', false),
        'proxycheck' => env('SEND_VISITOR_IP_TO_PROXYCHECK', false),
        'iphub' => env('SEND_VISITOR_IP_TO_IPHUB', false),
        'ipqualityscore' => env('SEND_VISITOR_IP_TO_IPQUALITYSCORE', false),
        'vpnapi' => env('SEND_VISITOR_IP_TO_VPNAPI', false),
    ],
    'geolite' => [
        'account_id' => env('GEOLITE_ACCOUNT_ID'),
        'license_key' => env('GEOLITE_LICENSE_KEY'),
        'city_db' => storage_path('app/GeoLite2-City.mmdb'),
        'asn_db' => storage_path('app/GeoLite2-ASN.mmdb'),
    ],
];
