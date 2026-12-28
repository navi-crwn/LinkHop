<x-info-page description="What LinkHop keeps and what it does not: what a click records, what we store when you make links, and the privacy policy for every HOP app." title="Privacy" lead="What LinkHop keeps, and what it does not. The privacy policy for every HOP app is at hel.ink/privacy.">
    <div class="mb-6 rounded-2xl border border-sky-500/30 bg-sky-50/50 p-4 text-sm text-sky-900 dark:border-sky-500/20 dark:bg-sky-950/20 dark:text-sky-200">
        <p class="font-semibold">{{ __('Master HOP Privacy Policy') }}</p>
        <p class="mt-1">{!! __('This policy explains LinkHop-specific data processing. It operates alongside the Master HOP Privacy Policy at <a href="https://hel.ink/privacy" class="underline font-medium">hel.ink/privacy</a>. Both documents govern your data protection rights across the HOP ecosystem.') !!}</p>
    </div>

    <h2>{{ __('When someone opens a short link') }}</h2>
    <p>{{ __('We record the time, the country, region and city, the network provider, the device and browser (the line the browser sends about itself), the page the visitor came from, whether it was a QR scan, and whether the visit looks like a VPN or proxy. To count unique visitors we keep a keyed hash of the IP address that changes every day. The IP address itself is not stored with the click. These details are deleted after :days days. The total number of clicks stays with the link.', ['days' => config('shortener.analytics_days')]) }}</p>
    {{-- The services an operator switched on by name in .env (config/services.php): the page says so by itself. --}}
    @php($asked = array_keys(array_filter((array) config('services.visitor_lookups'))))
    @if ($asked === [])
        <p>{{ __('We do not send the IP address of visitors to outside lookup services. The country comes from Cloudflare or from a file on this server, the city and the network from that file. Whether a visit looks like a VPN or proxy is judged by the name of its network, so some are missed and the VPN and proxy numbers in Analytics are lower than with such a service.') }}</p>
    @else
        <p>{{ __('This server sends the IP address of visitors to these lookup services, to find where they are or whether they use a VPN or proxy: :services.', ['services' => implode(', ', array_map(fn ($service) => \App\Support\OutsideLookups::NAMES[$service] ?? $service, $asked))]) }}</p>
    @endif
    <h2>{{ __('When you make links') }}</h2>
    <p>{{ __('Your links, their settings, folders, tags and comments. With an account, they belong to your HOP ID; the account itself (email, password, two-factor) is kept by the hub.') }}</p>
    <p>{{ __('The activity log in Settings keeps what you changed, with your IP address and browser, for :days days. For a link made without an account we keep a keyed hash of the connection, to hold the guest limits. It stays with the link, and for :guest days in a log.', ['days' => \App\Console\Commands\PrunePersonalData::ACTIVITY_LOG_DAYS, 'guest' => config('shortener.guest_policy.retention_days')]) }}</p>
    <p>{{ __('When you delete a link or give it another name, the old name is held for :days days: nobody else can take it, and you can use it again at once. If moderation had switched the link off, or deleted it, you cannot use it either. When you delete your account, its names are held without saying whose they were.', ['days' => config('shortener.retired_slug_days')]) }}</p>
    <h2>{{ __('When you report a link') }}</h2>
    <p>{{ __('We keep your report, your email address and your IP address. The IP address is deleted after :ip days, the report :closed days after it is closed.', ['ip' => \App\Console\Commands\PrunePersonalData::ABUSE_REPORT_IP_DAYS, 'closed' => \App\Console\Commands\PrunePersonalData::CLOSED_ABUSE_REPORT_DAYS]) }}</p>
    <h2>{{ __('What other services see') }}</h2>
    <p>{{ __('The address a link goes to is checked against outside block lists: Spamhaus, and Google Safe Browsing and URLhaus when the owner of the server has set them up. For a guest link the age of the domain is looked up too. They see the address or its domain, not who made the link or who opens it.') }}</p>
    @if (\App\Services\TurnstileService::siteKey())
        <p>{{ __('The forms for guest links and reports use Cloudflare Turnstile to keep bots out. Cloudflare receives your IP address when you send one of them.') }}</p>
    @endif
    <p>{{ __('The map in Analytics is loaded from OpenStreetMap, which sees the IP address of the member who opens it.') }}</p>
    <h2>{{ __('What we never do') }}</h2>
    <ul>
        <li>{{ __('No ads and no third-party trackers.') }}</li>
        <li>{{ __('No selling of data, and nothing for advertisers.') }}</li>
    </ul>
    <h2>{{ __('Your data') }}</h2>
    <p>{!! __('Download or delete everything from your <a href=":url">HOP ID settings</a>. Deleting the account deletes your links and their stats in LinkHop too.', ['url' => hub_url('settings')]) !!}</p>
    <p>{{ __('Backup copies are not edited, so deleted data stays in them until the copy itself is deleted.') }}</p>
    @if ($feedbackPolicy = \App\Support\Feedback::privacyUrl())
        <p>{!! __('The Feedback link opens a form on the HOP ID site this app is connected to. This app receives nothing from that form; what the form stores and for how long is described in the :link.', ['link' => '<a href="'.e($feedbackPolicy).'" rel="noopener">'.e(__('HOP ID privacy policy')).'</a>']) !!}</p>
    @endif
    <p>{!! with_support_address(__('The full policy: <a href="https://hel.ink/privacy">hel.ink/privacy</a>. Questions or deletion requests: <!--email_off--><a href="mailto:support@hel.ink">support@hel.ink</a><!--/email_off-->.')) !!}</p>
</x-info-page>
