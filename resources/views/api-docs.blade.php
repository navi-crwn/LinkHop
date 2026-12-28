<x-app-layout>
    <x-slot name="pageTitle">{{ __('API') }}</x-slot>
    <x-page-header :title="__('API documentation')" :subtitle="__('Use LinkHop from ShareX, the command line or your own apps.')">
        <x-slot name="actions">
            <a href="{{ hub_url('settings') }}#api" class="btn-soft btn-sm">{{ __('Manage API tokens (HOP ID)') }}</a>
        </x-slot>
    </x-page-header>
    @php
        // The numbers on this page come from the code that enforces them (hop/auth, config/limits.php, LinkRouting, AbSplit, Webhooks).
        $api = \Hop\Auth\ApiLimits::account();
        $perMinuteAndHour = fn (int $minute, int $hour) => __(':minute a minute, :hour an hour', ['minute' => $minute, 'hour' => $hour]);
        $tokenPage = hub_url('settings?scopes=link:create').'#api';
        $code = 'glass-inset overflow-x-auto rounded-xl p-3 font-mono text-xs leading-relaxed text-ink';
    @endphp

    <div class="grid items-start gap-3 lg:grid-cols-3">
        <div class="min-w-0 space-y-3 lg:col-span-2">
            <section class="glass-card min-w-0 space-y-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="chip-green font-mono">POST</span>
                    <h2 class="font-mono text-sm font-semibold text-ink">/api/shorten</h2>
                    <span class="text-xs text-muted">{{ __('Create a short link') }}</span>
                </div>
                <div>
                    <p class="eyebrow mb-1.5">{{ __('Headers') }}</p>
                    <pre tabindex="0" role="region" aria-label="{{ __('Code example') }}" class="{{ $code }}"><code>Authorization: Bearer YOUR_API_TOKEN
Content-Type: application/json</code></pre>
                </div>
                <div>
                    <p class="eyebrow mb-1.5">{{ __('Request body') }}</p>
                    <pre tabindex="0" role="region" aria-label="{{ __('Code example') }}" class="{{ $code }}"><code>{
  "url": "https://example.com/very/long/url",
  "alias": "my-custom-slug",
  "folder": "Marketing",
  "expires_at": "2026-12-31T23:59:00Z",
  "starts_at": "2026-12-01T00:00:00Z",
  "max_clicks": 500,
  "fallback_url": "https://example.com/offer-ended",
  "redirect_type": "302",
  "password": "secret123"
}</code></pre>
                    <div class="mt-2 overflow-x-auto">
                        <table class="table-glass">
                            <thead><tr><th>{{ __('Field') }}</th><th>{{ __('Required') }}</th><th>{{ __('Notes') }}</th></tr></thead>
                            <tbody class="text-xs">
                                <tr><td class="font-mono text-ink">url</td><td><span class="chip-amber">{{ __('Yes') }}</span></td><td class="text-muted">{{ __('Destination URL. It needs a full host name, like example.com.') }}</td></tr>
                                <tr><td class="font-mono text-ink">alias</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{{ __(':min to :max characters: letters, numbers and hyphens. Leave it out for a random slug of :length characters.', ['min' => config('shortener.min_custom_slug_length', 3), 'max' => 48, 'length' => config('shortener.random_slug_length', 6)]) }}</td></tr>
                                <tr><td class="font-mono text-ink">title</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{{ __('Up to :max characters. Shown in the preview when the link is shared, and you can search your links by it.', ['max' => 255]) }}</td></tr>
                                <tr><td class="font-mono text-ink">folder</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{{ __('Folder name. The folder is made if you do not have one with this name.') }}</td></tr>
                                <tr><td class="font-mono text-ink">expires_at</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{{ __('Date the link stops working') }}<br>{{ __('Times are UTC unless they name a time zone, like 2027-03-31T23:59+07:00.') }}</td></tr>
                                <tr><td class="font-mono text-ink">password</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{{ __(':min to :max characters. Visitors have to enter it first.', ['min' => 6, 'max' => 50]) }}</td></tr>
                                <tr><td class="font-mono text-ink">starts_at</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{{ __('The link says "not live yet" until this moment') }}</td></tr>
                                <tr><td class="font-mono text-ink">max_clicks</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{{ __('Stops after this many counted clicks (crawlers and preview bots are not counted)') }}</td></tr>
                                <tr><td class="font-mono text-ink">fallback_url</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{{ __('Where visitors go after the expiry date or when the clicks run out. It cannot be another short link.') }}</td></tr>
                                <tr><td class="font-mono text-ink">redirect_type</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{{ __('301, 302 (default), 307 or 308') }}</td></tr>
                                <tr><td class="font-mono text-ink">routing_rules</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{!! __('Up to :max rules. The first one that fits the visitor decides; everyone else, and every crawler, goes to <code>url</code>. A rule needs a <code>url</code>, which passes the same checks as the main one, and at least one of <code>country</code> (list of ISO codes), <code>language</code> (list, compared with the first Accept-Language entry), <code>device</code> (mobile, tablet, desktop), <code>os</code> (ios, android, windows, macos, linux, chromeos) or <code>browser</code> (chrome, safari, firefox, edge, opera, samsung).', ['max' => \App\Support\LinkRouting::MAX_RULES]) !!}</td></tr>
                                <tr><td class="font-mono text-ink">ab_variants</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{!! __(':min to :max objects with <code>url</code> and a whole-number <code>weight</code> (1 to :weight, default 1). The same visitor always gets the same one. A matching routing rule comes first.', ['min' => \App\Support\AbSplit::MIN, 'max' => \App\Support\AbSplit::MAX, 'weight' => \App\Support\AbSplit::MAX_WEIGHT]) !!}</td></tr>
                                <tr><td class="font-mono text-ink">app_links</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{!! __('Opens the app on iOS and Android. An object with <code>mode</code> and optional <code>ios_store</code> and <code>android_store</code> pages. With <code>auto</code> the destination is recognised (for example YouTube, Spotify, WhatsApp, Telegram, Instagram, X, TikTok, Zoom, App Store or Google Play). With <code>custom</code> you give <code>ios</code>, <code>android</code> or both: a URL scheme, an https app link or an <code>intent://</code> address. Visitors without the app go to the store page or the destination. Desktops and crawlers always get a plain redirect.') !!}</td></tr>
                                <tr><td class="font-mono text-ink">content_warning</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{{ __('none (default), sensitive or adult. Visitors confirm before the page opens.') }}</td></tr>
                                <tr><td class="font-mono text-ink">warning_reason</td><td class="text-muted">{{ __('No') }}</td><td class="text-muted">{{ __('Up to :max characters, shown with the content warning.', ['max' => 255]) }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="eyebrow mb-1.5 mt-3">{{ __('Routing rules and A/B split') }}</p>
                    <pre tabindex="0" role="region" aria-label="{{ __('Code example') }}" class="{{ $code }}"><code>{
  "url": "https://example.com/en",
  "routing_rules": [
    { "country": ["DE", "AT", "CH"], "url": "https://example.com/de" },
    { "device": "mobile", "os": "ios", "url": "https://apps.apple.com/app/id123" }
  ],
  "ab_variants": [
    { "url": "https://example.com/landing-a", "weight": 70 },
    { "url": "https://example.com/landing-b", "weight": 30 }
  ],
  "app_links": { "mode": "auto", "ios_store": "https://apps.apple.com/app/id123" }
}</code></pre>
                    <p class="eyebrow mb-1.5 mt-3">{{ __('App store link: one link, each system to its own store') }}</p>
                    <p class="mb-1.5 text-xs text-muted">{!! __('The same <code>routing_rules</code> field, with one rule per system and nothing else in the rule. Add <code>"store"</code> (<code>play</code> for Android, <code>appstore</code> for iOS, <code>macstore</code> for macOS, <code>msstore</code> for Windows) and the dashboard shows the rules in its app store form; without it they are ordinary rules. Everyone else, and every crawler, goes to <code>url</code>. The <code>store</code> marker is only kept on a rule whose address is a page of that store (Google Play, App Store, Microsoft Store).') !!}</p>
                    <pre tabindex="0" role="region" aria-label="{{ __('Code example') }}" class="{{ $code }}"><code>{
  "url": "https://example.com/get-the-app",
  "routing_rules": [
    { "os": "android", "store": "play", "url": "https://play.google.com/store/apps/details?id=com.example.app" },
    { "os": "ios", "store": "appstore", "url": "https://apps.apple.com/app/id0000000000" },
    { "os": "macos", "store": "macstore", "url": "https://apps.apple.com/app/id0000000000" },
    { "os": "windows", "store": "msstore", "url": "https://apps.microsoft.com/detail/9abcdef12345" }
  ]
}</code></pre>
                </div>
                <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                    <div class="min-w-0">
                        <p class="eyebrow mb-1.5">{{ __('Success') }} <span class="chip-green ml-1">201</span></p>
                        <pre tabindex="0" role="region" aria-label="{{ __('Code example') }}" class="{{ $code }}"><code>{
  "success": true,
  "data": {
    "url": "{{ public_url('l') }}/abc123",
    "slug": "abc123",
    "target_url": "https://example.com/...",
    "title": null,
    "status": "active",
    "created_at": "2026-12-01T13:30:00Z",
    "expires_at": null
  },
  "message": "Link created successfully"
}</code></pre>
                    </div>
                    <div class="min-w-0">
                        <p class="eyebrow mb-1.5">{{ __('Error') }} <span class="chip-red ml-1">401 · 422 · 429</span></p>
                        <pre tabindex="0" role="region" aria-label="{{ __('Code example') }}" class="{{ $code }}"><code>{
  "success": false,
  "error": "Unauthorized",
  "message": "Invalid API token"
}</code></pre>
                    </div>
                </div>
            </section>

            <section class="glass-card space-y-2">
                <h2 class="section-title">{{ __('cURL example') }}</h2>
                <pre tabindex="0" role="region" aria-label="{{ __('Code example') }}" class="{{ $code }}"><code>curl -X POST {{ url('/api/shorten') }} \
  -H "Authorization: Bearer YOUR_API_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "url": "https://example.com/page",
    "alias": "mylink"
  }'</code></pre>
            </section>

            <section id="read" class="glass-card min-w-0 space-y-3">
                <h2 class="section-title">{{ __('List, read and delete') }}</h2>
                <div class="overflow-x-auto">
                    <table class="table-glass">
                        <thead><tr><th>{{ __('Request') }}</th><th>{{ __('Scope') }}</th><th>{{ __('Notes') }}</th></tr></thead>
                        <tbody class="text-xs">
                            <tr><td class="whitespace-nowrap font-mono text-ink"><code>GET /api/me/links</code></td><td class="whitespace-nowrap font-mono text-muted">link:read</td><td class="text-muted">{!! __('Your links that still work, newest first, up to :max a page. <code>search</code> filters by title, address or slug, <code>limit</code> sets the size of the page, and <code>cursor</code> takes the <code>next</code> of the page before.', ['max' => 50]) !!}</td></tr>
                            <tr><td class="whitespace-nowrap font-mono text-ink"><code>GET /api/links/{slug}</code></td><td class="whitespace-nowrap font-mono text-muted">link:read</td><td class="text-muted">{!! __('One link with all its settings and <code>clicks</code>, the total since it was made.') !!}</td></tr>
                            <tr><td class="whitespace-nowrap font-mono text-ink"><code>DELETE /api/links/{slug}</code></td><td class="whitespace-nowrap font-mono text-muted">link:write</td><td class="text-muted">{!! __('Deletes the link and its QR code. The name is held for you for :days days.', ['days' => config('shortener.retired_slug_days')]) !!}</td></tr>
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-muted">{{ __('A slug that is not on your account answers 404.') }}</p>
            </section>

            {{-- Batch D: idempotency keys and webhooks --}}
            <section id="idempotency" class="glass-card min-w-0 space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="chip-blue font-mono">{{ __('Header') }}</span>
                    <h2 class="font-mono text-sm font-semibold text-ink">Idempotency-Key</h2>
                    <span class="text-xs text-muted">{{ __('Retry a create request without making the link twice') }}</span>
                </div>
                <p class="text-sm text-muted">{{ __('Send a unique key (a UUID is fine) with POST /api/shorten. If the connection drops and you send the same request again with the same key, you get the first answer back and no second link is made.') }}</p>
                <ul class="list-disc space-y-1 pl-5 text-xs text-muted">
                    <li>{{ __('Same key, same account and same body: the stored answer is returned with the header Idempotent-Replayed: true.') }}</li>
                    <li>{{ __('Same key with a different body or address: 422 "Idempotency Key Reuse". Use a new key for a new request.') }}</li>
                    <li>{{ __('Same key while the first request is still running: 409, try again in a moment.') }}</li>
                    <li>{{ __('Only successful answers (2xx) are kept, so a request that failed can be sent again with the same key. Keys are kept for :hours hours. A key is 1 to 255 printable characters.', ['hours' => \App\Http\Middleware\IdempotentRequest::TTL_HOURS]) }}</li>
                </ul>
                <pre tabindex="0" role="region" aria-label="{{ __('Code example') }}" class="{{ $code }}"><code>curl -X POST {{ url('/api/shorten') }} \
  -H "Authorization: Bearer YOUR_API_TOKEN" \
  -H "Idempotency-Key: 6f1c0b7e-3f58-4c0e-9d0e-2a2f4c9b1a10" \
  -H "Content-Type: application/json" \
  -d '{"url": "https://example.com/page"}'</code></pre>
            </section>

            <section id="webhooks" class="glass-card min-w-0 space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="chip-blue font-mono">{{ __('Webhooks') }}</span>
                    <h2 class="section-title">{{ __('Signed messages when your links change') }}</h2>
                </div>
                <p class="text-sm text-muted">{{ __('Add an https:// address in Settings, Webhooks. LinkHop sends it a JSON message for the events you choose. The secret is shown once when you add the webhook.') }} <a href="{{ route('settings') }}#webhooks" class="text-ink underline">{{ __('Open Webhooks') }}</a></p>
                <div class="overflow-x-auto">
                    <table class="table-glass">
                        <thead><tr><th>{{ __('Event') }}</th><th>{{ __('When') }}</th></tr></thead>
                        <tbody class="text-xs">
                            <tr><td class="font-mono text-ink">link.created</td><td class="text-muted">{{ __('A link was made (dashboard, API or import).') }}</td></tr>
                            <tr><td class="font-mono text-ink">link.updated</td><td class="text-muted">{{ __('The address, slug, status, dates, limit, redirect, folder, password or social card changed. "changed" lists the fields.') }}</td></tr>
                            <tr><td class="font-mono text-ink">link.deleted</td><td class="text-muted">{{ __('A link was deleted.') }}</td></tr>
                            <tr><td class="font-mono text-ink">link.limit_reached</td><td class="text-muted">{{ __('The last allowed click was used (max_clicks).') }}</td></tr>
                            <tr><td class="font-mono text-ink">link.expired</td><td class="text-muted">{{ __('The expiry time passed. Sent within a few minutes.') }}</td></tr>
                        </tbody>
                    </table>
                </div>
                <div>
                    <p class="eyebrow mb-1.5">{{ __('What you receive') }}</p>
                    <pre tabindex="0" role="region" aria-label="{{ __('Code example') }}" class="{{ $code }}"><code>POST /your/endpoint
Content-Type: application/json
User-Agent: LinkHop-Webhook/1
X-LinkHop-Event: link.created
X-LinkHop-Delivery: 5c1d7c52-8d2e-4a43-9a37-6b2f2d2a1b10
X-LinkHop-Timestamp: 1793894400
X-LinkHop-Signature: sha256=3f7a...c91

{
  "id": "5c1d7c52-8d2e-4a43-9a37-6b2f2d2a1b10",
  "event": "link.created",
  "created_at": "2026-11-05T10:00:00+00:00",
  "data": {
    "link": {
      "id": 42, "slug": "abc123", "short_url": "{{ public_url('l') }}/abc123",
      "target_url": "https://example.com/page", "status": "active",
      "clicks": 0, "max_clicks": null, "expires_at": null, "password_protected": false
    }
  }
}</code></pre>
                </div>
                <div>
                    <p class="eyebrow mb-1.5">{{ __('Check the signature') }}</p>
                    <p class="mb-1.5 text-xs text-muted">{{ __('The signature is HMAC-SHA256 of the timestamp, a dot and the raw body, with your secret as the key. Compare it in constant time and refuse timestamps older than five minutes.') }}</p>
                    <pre tabindex="0" role="region" aria-label="{{ __('Code example') }}" class="{{ $code }}"><code>$body = file_get_contents('php://input');
$ts   = $_SERVER['HTTP_X_LINKHOP_TIMESTAMP'];
$sig  = 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, $secret);
$ok   = abs(time() - (int) $ts) < 300
     && hash_equals($sig, $_SERVER['HTTP_X_LINKHOP_SIGNATURE']);</code></pre>
                    <pre tabindex="0" role="region" aria-label="{{ __('Code example') }}" class="{{ $code }} mt-2"><code>// Node.js (Express, with the raw body)
const sig = 'sha256=' + crypto.createHmac('sha256', secret)
  .update(req.get('X-LinkHop-Timestamp') + '.' + rawBody).digest('hex');
const ok = Math.abs(Date.now() / 1000 - Number(req.get('X-LinkHop-Timestamp'))) < 300
  && crypto.timingSafeEqual(Buffer.from(sig), Buffer.from(req.get('X-LinkHop-Signature')));</code></pre>
                </div>
                <ul class="list-disc space-y-1 pl-5 text-xs text-muted">
                    <li>{{ __('Answer with any 2xx within 5 seconds. Anything else counts as a failure.') }}</li>
                    <li>{{ __('A failed delivery is tried again after 1 minute, 5 minutes, 30 minutes and 2 hours (five tries). The id in X-LinkHop-Delivery stays the same, so you can ignore repeats.') }}</li>
                    <li>{{ __('Redirects are not followed. Addresses on private or internal networks are refused.') }}</li>
                    <li>{{ __('After :count deliveries in a row fail, the webhook is switched off. You can switch it on again in Settings.', ['count' => \App\Support\Webhooks::DISABLE_AFTER]) }}</li>
                    <li>{{ __('Up to :max webhooks per account. The last :keep deliveries of each are kept in the log.', ['max' => \App\Support\Webhooks::MAX_ENDPOINTS, 'keep' => \App\Support\Webhooks::KEEP]) }}</li>
                </ul>
            </section>
        </div>

        <aside class="space-y-3 lg:sticky lg:top-24">
            <section class="glass-card space-y-2">
                <h2 class="section-title">{{ __('Quick start') }}</h2>
                <ol class="list-decimal space-y-1 pl-4 text-sm text-muted marker:text-ink">
                    <li>{!! __('Open <a href=":url" class="text-ink underline">HOP ID → Settings → API</a>. Tokens are made there and work in every HOP app.', ['url' => e($tokenPage)]) !!}</li>
                    <li>{!! __('Create a token with a name you will recognise and the scopes you need: <code>link:create</code> to make links, <code>link:read</code> to read them, <code>link:write</code> to delete them.') !!}</li>
                    <li>{{ __('Copy it now. It is shown only once.') }}</li>
                    <li>{!! __('Send it as <code>Authorization: Bearer YOUR_API_TOKEN</code>.') !!}</li>
                </ol>
            </section>

            <section id="limits" class="glass-card space-y-2">
                <h2 class="section-title">{{ __('Limits') }}</h2>
                <dl class="space-y-1 text-xs">
                    <div class="flex justify-between gap-2"><dt class="text-muted">{{ __('All requests') }}</dt><dd class="text-right text-ink">{{ $perMinuteAndHour($api['per_minute'], $api['per_hour']) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-muted">{{ __('Creating and deleting') }}</dt><dd class="text-right text-ink">{{ $perMinuteAndHour($api['writes_per_minute'], $api['writes_per_hour']) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-muted">{{ __('New links') }}</dt><dd class="text-right text-ink">{{ __(':count a day', ['count' => (int) config('limits.user.max_links_per_day')]) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-muted">{{ __('Over the limit') }}</dt><dd class="text-right text-ink">429 Too Many Requests</dd></div>
                </dl>
                <p class="text-xs text-muted">{{ __('The limits belong to your account: all your tokens share them, so a second token gives no extra room. Give each app its own token anyway, so you can revoke one without stopping the others.') }}</p>
                <p class="text-xs text-muted">{!! __('Every answer to a valid token carries <code>RateLimit-Limit</code>, <code>RateLimit-Remaining</code> and <code>RateLimit-Reset</code> (seconds) for the limit you are closest to. <code>X-RateLimit-*</code> has the same values, with Reset as a Unix time.') !!}</p>
                <p class="text-xs text-muted">{!! __('A 429 for too many requests also has <code>Retry-After</code> and, in the body, <code>retry_after</code>. Wait that many seconds and send the request again.') !!}</p>
            </section>

            <section class="glass-card space-y-3">
                <div>
                    <h2 class="section-title">ShareX</h2>
                    <p class="mt-0.5 text-xs text-muted">{{ __('Shorten a web address from ShareX on Windows.') }}</p>
                </div>
                <ol class="list-decimal space-y-1 pl-4 text-xs text-muted marker:text-ink">
                    <li>{!! __('<a href=":url" class="text-ink underline">Create an API token</a> with the scope <code>link:create</code>.', ['url' => e($tokenPage)]) !!}</li>
                    <li>{{ __('Download the config below and open it with ShareX.') }}</li>
                    <li>{!! __('Replace <code>YOUR_API_TOKEN_HERE</code> with your token.') !!}</li>
                </ol>
                <form method="POST" action="{{ route('api.sharex-config') }}">
                    @csrf
                    <button type="submit" class="btn-primary btn-sm">{{ __('Download ShareX config (.sxcu)') }}</button>
                </form>
            </section>

            <section class="glass-card space-y-2">
                <h2 class="section-title">{{ __('Works with') }}</h2>
                <div class="flex flex-wrap gap-1.5">
                    <span class="chip-gray">Alfred</span>
                    <span class="chip-gray">{{ __('Python and Node scripts') }}</span>
                </div>
            </section>

            <section class="glass-card flex flex-wrap gap-2">
                <a href="mailto:{{ config('mail.addresses.support') }}" class="btn-soft btn-sm">{{ __('Email support') }}</a>
                <a href="https://github.com/navi-crwn/LinkHop/issues" target="_blank" rel="noopener" class="btn-ghost btn-sm">{{ __('Report an issue') }}</a>
            </section>
        </aside>
    </div>
</x-app-layout>
