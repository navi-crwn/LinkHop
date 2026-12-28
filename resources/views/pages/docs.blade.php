<x-info-page description="The LinkHop API: create, read and delete short links from your own scripts and apps with a scoped token, plus a ready-made ShareX config." title="API" lead="Create, read and delete short links from scripts and apps.">
    <h2 id="token">{{ __('Tokens') }}</h2>
    <p>{!! __('Create a token at the hub (<strong>HOP ID → Settings → API</strong>). A token carries scopes: <code>link:create</code>, <code>link:read</code>, <code>link:write</code>. Send it as <code>Authorization: Bearer YOUR_TOKEN</code>.') !!}</p>
    <h2 id="create">{{ __('Create a short link') }}</h2>
    <pre tabindex="0" role="region" aria-label="{{ __('Code example') }}"><code>curl -X POST {{ url('/api/shorten') }} \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"url": "https://example.com", "alias": "my-link"}'</code></pre>
    <p>{!! __('Fields: <code>url</code> (required), :fields. Dates are ISO date-times. What each field takes is on the API page of your <a href=":page">dashboard</a>. The answer is <code>201</code> with the link in <code>data</code>.', ['page' => route('dashboard'), 'fields' => implode(', ', array_map(fn ($field) => '<code>'.$field.'</code>', ['alias', 'title', 'folder', 'expires_at', 'starts_at', 'max_clicks', 'fallback_url', 'password', 'redirect_type', 'routing_rules', 'ab_variants', 'app_links', 'content_warning', 'warning_reason']))]) !!}</p>
    <h2 id="read">{{ __('List, read and delete') }}</h2>
    <p>{!! __('<code>GET /api/me/links</code> lists your links that still work, newest first (<code>link:read</code>). <code>GET /api/links/{slug}</code> returns one link with its clicks (<code>link:read</code>). <code>DELETE /api/links/{slug}</code> removes it (<code>link:write</code>).') !!}</p>
    <h2 id="errors">{{ __('Errors') }}</h2>
    <p>{!! __('One shape, <code>{"success": false, "error": "…", "message": "…"}</code>: <code>401</code> unknown or expired token, <code>403</code> missing scope, suspended account or unconfirmed email address, <code>404</code> no such link on your account, <code>422</code> a wrong field (<code>messages</code> lists the problems of each field), <code>429</code> quota or rate limit.') !!}</p>
    <h2 id="limits">{{ __('Limits') }}</h2>
    @php
        $limits = \Hop\Auth\ApiLimits::account();
        $rate = fn (int $minute, int $hour) => __(':minute a minute, :hour an hour', ['minute' => $minute, 'hour' => $hour]);
    @endphp
    <ul>
        <li><strong>{{ __('All requests') }}</strong>: {{ $rate($limits['per_minute'], $limits['per_hour']) }}</li>
        <li><strong>{{ __('Creating and deleting') }}</strong>: {{ $rate($limits['writes_per_minute'], $limits['writes_per_hour']) }}</li>
        <li><strong>{{ __('New links') }}</strong>: {{ __(':count a day', ['count' => config('limits.user.max_links_per_day')]) }}</li>
    </ul>
    <p>{{ __('The limits belong to your account: all your tokens share them, so a second token gives no extra room. Give each app its own token anyway, so you can revoke one without stopping the others.') }}</p>
    <p>{!! __('Every answer to a valid token carries <code>RateLimit-Limit</code>, <code>RateLimit-Remaining</code> and <code>RateLimit-Reset</code> (seconds) for the limit you are closest to. <code>X-RateLimit-*</code> has the same values, with Reset as a Unix time.') !!}</p>
    <p>{!! __('A 429 for too many requests also has <code>Retry-After</code> and, in the body, <code>retry_after</code>. Wait that many seconds and send the request again.') !!}</p>
    <h2 id="sharex">{{ __('ShareX') }}</h2>
    <p>{!! __('A ready-made ShareX config is on the API page of your <a href=":url">dashboard</a>.', ['url' => route('dashboard')]) !!}</p>
</x-info-page>
