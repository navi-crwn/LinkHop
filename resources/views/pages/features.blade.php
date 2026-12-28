@push('head')
<link rel="stylesheet" href="{{ asset('hop-home/hop-bento.css') }}?v={{ substr(md5_file(public_path('hop-home/hop-bento.css')), 0, 8) }}">
@endpush
@push('scripts')
<script nonce="{{ Vite::cspNonce() }}" src="{{ asset('hop-home/hop-motion.js') }}?v={{ substr(md5_file(public_path('hop-home/hop-motion.js')), 0, 8) }}" defer></script>
@endpush
<x-info-page description="Every LinkHop feature is free for every account: short links, custom addresses, QR codes, click analytics, link checks and an API." title="Features" lead="Everything is included for every account. No premium tier, no locked features." :wide="true">
    {{-- Bento grid for features --}}
    <div class="not-prose hop-bento">
        {{-- Card 1: Short links --}}
        <div data-spot class="rounded-3xl border border-slate-200/80 bg-white/80 p-6 shadow-sm transition hover:shadow-md dark:border-white/10 dark:bg-white/[0.03]">
            <div data-scene class="mb-4 flex h-10 w-10 items-center justify-center rounded-2xl bg-sky-500/10 text-sky-600 dark:text-sky-400">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
            </div>
            <h2 id="links" class="text-lg font-bold text-slate-900 dark:text-white">{{ __('Short links') }}</h2>
            <x-feature-demo name="links" label="Short links" />
            <ul class="mt-3 space-y-2 text-sm text-slate-600 dark:text-white/70">
                <li>{!! __('<strong>Random or custom slugs</strong> at <code>hel.ink/l/your-slug</code>.') !!}</li>
                <li>{!! __('<strong>Password, start and expiry date, click limit</strong> and a fallback address, for each link.') !!}</li>
                <li>{!! __('<strong>Rules and A/B split</strong>: send visitors to another address by country, language, device or browser, or split them between up to :max pages.', ['max' => \App\Support\AbSplit::MAX]) !!}</li>
                <li>{!! __('<strong>Open in the app</strong>: on a phone a link can try the installed app first, and one link can send each system to its own app store.') !!}</li>
                <li>{!! __('<strong>WhatsApp numbers</strong>: up to :max numbers behind one link, in turn or by weight.', ['max' => \App\Support\WhatsAppRotator::MAX_NUMBERS]) !!}</li>
                <li>{!! __('<strong>Your own preview</strong>: a title, description and picture for chat apps and feeds.') !!}</li>
                <li>{!! __('<strong>QR codes</strong> for every link, as PNG, SVG or JPG.') !!}</li>
                <li>{!! __('<strong>QR maker</strong> for <a href=":url">Wi-Fi, contact cards, links and text</a>. Your account keeps up to :max of these codes.', ['url' => route('qr'), 'max' => \App\Models\QrCode::MAX_PER_USER]) !!}</li>
                <li>{!! __('<strong>No account needed</strong> to shorten. Guest links are deleted after :idle days without a click, and after :max days at most.', ['idle' => $idleDays, 'max' => $maxDays]) !!}</li>
            </ul>
        </div>

        {{-- Card 2: Analytics --}}
        <div data-spot class="rounded-3xl border border-slate-200/80 bg-white/80 p-6 shadow-sm transition hover:shadow-md dark:border-white/10 dark:bg-white/[0.03]">
            <div data-scene class="mb-4 flex h-10 w-10 items-center justify-center rounded-2xl bg-indigo-500/10 text-indigo-600 dark:text-indigo-400">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/></svg>
            </div>
            <h2 id="analytics" class="text-lg font-bold text-slate-900 dark:text-white">{{ __('Analytics') }}</h2>
            <x-feature-demo name="analytics" label="Analytics" />
            <p class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-white/70">{{ __('Clicks, unique visitors, countries and cities, devices, browsers and referrers, in real time, with CSV export. Visitors are counted with a keyed hash of their IP address, never the address itself.') }}</p>
        </div>

        {{-- Card 3: Organize --}}
        <div data-spot class="rounded-3xl border border-slate-200/80 bg-white/80 p-6 shadow-sm transition hover:shadow-md dark:border-white/10 dark:bg-white/[0.03]">
            <div data-scene class="mb-4 flex h-10 w-10 items-center justify-center rounded-2xl bg-emerald-500/10 text-emerald-700 dark:text-emerald-400">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
            </div>
            <h2 id="organize" class="text-lg font-bold text-slate-900 dark:text-white">{{ __('Organize') }}</h2>
            <x-feature-demo name="organize" label="Organize" />
            <p class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-white/70">{{ __('Folders and tags, search, import from a CSV file (:rows links at a time), changes to several links at once, and notes on a link.', ['rows' => \App\Support\LinkImport::MAX_ROWS]) }}</p>
        </div>

        {{-- Card 4: Safety --}}
        <div data-spot class="rounded-3xl border border-slate-200/80 bg-white/80 p-6 shadow-sm transition hover:shadow-md dark:border-white/10 dark:bg-white/[0.03]">
            <div data-scene class="mb-4 flex h-10 w-10 items-center justify-center rounded-2xl bg-rose-500/10 text-rose-600 dark:text-rose-400">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            </div>
            <h2 id="safety" class="text-lg font-bold text-slate-900 dark:text-white">{{ __('Safety') }}</h2>
            <x-feature-demo name="safety" label="Safety" />
            <ul class="mt-3 space-y-2 text-sm text-slate-600 dark:text-white/70">
                <li>{!! __('<strong>Link check</strong>: see where a short link goes before you open it, at <a href=":url">Check a link</a>.', ['url' => route('link.check')]) !!}</li>
                <li>{!! __('<strong>Content warning</strong>: visitors confirm before a sensitive or adult page opens.') !!}</li>
                <li>{!! __('<strong>Destination check</strong>: an email when the page behind your link stops answering.') !!}</li>
                <li>{!! __('<strong>Abuse protection</strong>: rate limits, a domain blacklist, repeated scans of new and older links for phishing and scams, and a <a href=":url">report form</a>.', ['url' => route('report.create')]) !!}</li>
            </ul>
        </div>

        {{-- Card 5: API --}}
        <div data-spot class="rounded-3xl border border-slate-200/80 bg-white/80 p-6 shadow-sm transition hover:shadow-md dark:border-white/10 dark:bg-white/[0.03]">
            <div data-scene class="mb-4 flex h-10 w-10 items-center justify-center rounded-2xl bg-amber-500/10 text-amber-600 dark:text-amber-400">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>
            </div>
            <h2 id="api" class="text-lg font-bold text-slate-900 dark:text-white">{{ __('API and ShareX') }}</h2>
            <x-feature-demo name="api" label="API and ShareX" />
            <p class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-white/70">{!! __('A REST API with scoped tokens, signed webhooks and a ready-made ShareX config. See the <a href=":url">API docs</a>.', ['url' => route('pages.docs')]) !!}</p>
        </div>

        {{-- Card 6: One account --}}
        <div data-spot class="rounded-3xl border border-slate-200/80 bg-white/80 p-6 shadow-sm transition hover:shadow-md dark:border-white/10 dark:bg-white/[0.03]">
            <div data-scene class="mb-4 flex h-10 w-10 items-center justify-center rounded-2xl bg-violet-500/10 text-violet-600 dark:text-violet-400">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
            </div>
            <h2 id="account" class="text-lg font-bold text-slate-900 dark:text-white">{{ __('One account') }}</h2>
            <x-feature-demo name="account" label="One account" />
            <p class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-white/70">{!! __('Sign in with your free <a href="https://hel.ink">HOP ID</a>, the same account as BioHop, PixelHop, NoteHop, FileHop and PayHop, with two-factor sign-in and a login history.') !!}</p>
        </div>
    </div>

    <div class="not-prose mt-12 text-center">
        <a class="inline-flex items-center gap-2 rounded-2xl bg-gradient-to-r from-sky-600 to-indigo-600 px-8 py-4 font-semibold text-white! no-underline! shadow-lg shadow-sky-600/20 transition hover:from-sky-500 hover:to-indigo-500" href="{{ route('home') }}">
            {{ __('Shorten a link') }} &rarr;
        </a>
    </div>
</x-info-page>
