<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        {{-- Signed-in pages (dashboard, links, analytics, settings, API docs) are never search results. --}}
        <meta name="robots" content="noindex, nofollow">
        @php $docTitle = trim((string) ($pageTitle ?? '')) ?: trim($__env->yieldContent('title')); @endphp
        <title>{{ $docTitle !== '' ? $docTitle.' · LinkHop' : config('app.name').' · '.__('Your destination is a hop away') }}</title>
        <meta name="description" content="LinkHop">
        <link rel="icon" href="{{ route('brand.favicon') }}">
        {{-- Apply the saved style and theme before first paint (no light flash in dark mode) --}}
        <script nonce="{{ Vite::cspNonce() }}">if (/(^|; )hop_ui=clean/.test(document.cookie)) document.documentElement.dataset.ui = 'clean';</script>
        @include('partials.theme-boot', ['palette' => true])
        <x-hop::fonts />
        {{-- The family's dialogs and reminder buttons (hop-assets hop-ui, v5 on): loaded once the hub's manifest lists
             them, and only with their SRI hashes. Until then the dashboard asks with the browser's dialogs (resources/js/dialogs.js)
             and the reminder cards have no Hide button. --}}
        @php
            $hopUiCss = \Hop\Ui\Assets::asset('ui_css');
            $hopUiJs = \Hop\Ui\Assets::asset('ui_js');
        @endphp
        @if (! empty($hopUiCss['url']) && ! empty($hopUiCss['integrity']) && ! empty($hopUiJs['url']) && ! empty($hopUiJs['integrity']))
            <link rel="stylesheet" href="{{ $hopUiCss['url'] }}" integrity="{{ $hopUiCss['integrity'] }}" crossorigin="anonymous">
            <script nonce="{{ Vite::cspNonce() }}" src="{{ $hopUiJs['url'] }}" integrity="{{ $hopUiJs['integrity'] }}" crossorigin="anonymous" defer></script>
        @endif
        {{-- Self-hosted copies (public/vendor, see its README): no script, style or image from a third-party host. --}}
        @php
            $vendor = fn (string $path) => asset('vendor/'.$path).'?v='.substr((string) @md5_file(public_path('vendor/'.$path)), 0, 8);
        @endphp
        <script nonce="{{ Vite::cspNonce() }}" src="{{ $vendor('chartjs/chart.umd.min.js') }}"></script>
        <script nonce="{{ Vite::cspNonce() }}" src="{{ $vendor('chartjs/chartjs-plugin-zoom.min.js') }}"></script>
        <link rel="stylesheet" href="{{ $vendor('leaflet/leaflet.css') }}" />
        <script nonce="{{ Vite::cspNonce() }}" src="{{ $vendor('leaflet/leaflet.js') }}"></script>
        {{-- Only used from Alpine components, which start after deferred scripts (P2). --}}
        <script nonce="{{ Vite::cspNonce() }}" defer src="{{ $vendor('qr-code-styling/qr-code-styling.js') }}"></script>
        @stack('scripts-head')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @stack('styles')
    </head>
    <body class="app-bg min-h-screen">
        <x-session-expired-notice />
        @auth
            @php
                $user = auth()->user();
                $isAdmin = $user->isAdmin();
                $abuseCount = $isAdmin
                    ? \App\Models\AbuseReport::aboutLinks()->where('status', 'open')->count()
                        + \App\Models\AbuseFlag::where('status', 'open')->count()
                    : 0;
                $sectionTitle = $docTitle !== '' ? $docTitle : 'LinkHop';
            @endphp
            <div x-data="{ nav: false }" x-init="$watch('nav', open => $nextTick(() => (open ? $refs.navClose : $refs.navOpen).focus({ preventScroll: true })))" @keydown.escape.window="nav = false" class="lg:pl-68">
                {{-- Sidebar: floating glass panel on desktop, drawer on mobile --}}
                <div x-show="nav" x-cloak x-transition.opacity @click="nav = false" class="fixed inset-0 z-40 bg-slate-950/40 backdrop-blur-xs lg:hidden"></div>
                {{-- Closed on phones from the first paint: Alpine takes the two classes off when the menu opens. --}}
                <aside class="fixed inset-y-0 left-0 z-50 w-68 p-3 transition-[translate,visibility] duration-300 -translate-x-full max-lg:invisible lg:translate-x-0"
                       :class="{ '-translate-x-full max-lg:invisible': ! nav }"
                       @click="if ($event.target.closest('a')) nav = false">
                    <div class="glass flex h-full flex-col rounded-3xl">
                        <div class="flex h-16 items-center justify-between px-5">
                            <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5">
                                <x-wordmark class="h-11 w-auto" />
                                @if ($isAdmin)
                                    <span class="chip-blue">{{ __('Admin') }}</span>
                                @endif
                            </a>
                            <button type="button" x-ref="navClose" class="icon-btn lg:hidden" @click="nav = false" aria-label="{{ __('Close menu') }}">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
                            </button>
                        </div>
                        <div class="px-3 pb-2">
                            {{-- Closes the drawer first, so the palette's input can take the focus. --}}
                            <button type="button" @click="nav = false; $dispatch('open-palette')" data-ctl="tab" class="nav-item w-full" aria-haspopup="dialog">
                                <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                                <span class="flex-1 text-left">{{ __('Search') }}</span>
                                <kbd class="font-mono text-[11px] text-muted" x-text="/Mac|iPhone|iPad/.test(navigator.platform) ? '⌘K' : 'Ctrl K'">Ctrl K</kbd>
                            </button>
                        </div>
                        {{-- One scrolling area: on a phone the footer scrolls with the menu instead of squeezing it into a small box. --}}
                        <div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
                            <nav class="px-3 pb-3">
                                @include('components.partials.nav', ['isAdmin' => $isAdmin, 'abuseCount' => $abuseCount])
                            </nav>
                            <div class="mt-auto">
                            {{-- The family colour set: one choice for every HOP dashboard (cookie hop_palette, written by theme-boot.js). --}}
                            <div data-palette-picker class="px-5 pb-3"
                                 x-data="{ p: document.documentElement.getAttribute('data-palette') || 'classic', set(v) { window.hopSetPalette?.(v); this.p = v; } }">
                                <p id="palette-label" class="pb-1.5 text-[11px] font-semibold uppercase tracking-wide text-muted">{{ __('Colours') }}</p>
                                <div role="group" aria-labelledby="palette-label" class="grid grid-cols-3 gap-1.5">
                                    @foreach (['classic' => __('Classic'), 'mist' => __('Mist'), 'sand' => __('Sand')] as $choice => $name)
                                        <button type="button" data-palette-choice="{{ $choice }}" :aria-pressed="(p === '{{ $choice }}').toString()" @click="set('{{ $choice }}')" class="palette-choice">
                                            <span class="palette-dot palette-dot-{{ $choice }}" aria-hidden="true"></span>
                                            <span>{{ $name }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                            <div data-sidebar-footer class="space-y-2 border-t border-slate-500/10 px-5 py-3 text-[13px] text-muted">
                                {{-- The same footer in every dashboard of the family: seven lines (six where no hub address is set, since Feedback is the hub's form), then the family row. --}}
                                <ul>
                                    <li><a href="{{ route('pages.help') }}" class="block leading-7 hover:text-ink hover:underline">{{ __('Help') }}</a></li>
                                    @if ($feedbackUrl = \App\Support\Feedback::url())
                                        <li><a href="{{ $feedbackUrl }}" target="_blank" rel="noopener" class="block leading-7 hover:text-ink hover:underline">{{ __('Feedback') }}</a></li>
                                    @endif
                                    <li><a href="{{ route('pages.terms') }}" class="block leading-7 hover:text-ink hover:underline">{{ __('Terms') }}</a></li>
                                    <li><a href="{{ route('pages.privacy') }}" class="block leading-7 hover:text-ink hover:underline">{{ __('Privacy') }}</a></li>
                                    <li><a href="{{ route('changelog') }}" class="block leading-7 hover:text-ink hover:underline">{{ __('Changelog') }}</a></li>
                                    <li><a href="https://github.com/navi-crwn/LinkHop" rel="noopener" class="block leading-7 hover:text-ink hover:underline">GitHub</a></li>
                                    <li><a href="https://hel.ink/announcements" rel="noopener" class="block leading-7 hover:text-ink hover:underline">{{ __('Announcement') }}</a></li>
                                </ul>
                                {{-- The family row is the last thing in the sidebar, on every dashboard of the family. --}}
                                @include('partials.family-row')
                            </div>
                            </div>
                        </div>
                    </div>
                </aside>

                {{-- Top bar --}}
                <header class="sticky top-0 z-30 px-3 pt-3 sm:px-5">
                    <div class="glass flex h-14 items-center gap-2 rounded-2xl px-2 sm:px-3">
                        <button type="button" x-ref="navOpen" class="icon-btn lg:hidden" @click="nav = true" :aria-expanded="nav.toString()" aria-label="{{ __('Open menu') }}">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h10"/></svg>
                        </button>
                        <p class="truncate pl-1 text-sm font-semibold text-ink">{{ $sectionTitle }}</p>
                        <div class="ml-auto flex items-center gap-1.5">
                            @if (request()->routeIs('bio.*'))
                                <a href="{{ route('bio.create') }}" aria-label="{{ __('New bio page') }}" class="btn-primary btn-sm">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                                    <span class="hidden sm:inline">{{ __('New bio') }}</span>
                                </a>
                            @elseif (request()->routeIs('folders.index'))
                                <button type="button" data-call="openFolderModal" aria-label="{{ __('New folder') }}" class="btn-primary btn-sm">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                                    <span class="hidden sm:inline">{{ __('New folder') }}</span>
                                </button>
                            @elseif (request()->routeIs('tags.index'))
                                <button type="button" data-call="openTagModal" aria-label="{{ __('New tag') }}" class="btn-primary btn-sm">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                                    <span class="hidden sm:inline">{{ __('New tag') }}</span>
                                </button>
                            @else
                                {{-- Create: the main button opens the lean create dialog; the caret offers the presets
                                     (QR code, deep link). Pages without the dialog fall back to /links?create=... --}}
                                <div class="relative flex items-center" x-data="{
                                        createMenu: false,
                                        move(step) {
                                            const items = [...this.$refs.createMenu.querySelectorAll('button')];
                                            const i = items.indexOf(document.activeElement);
                                            const next = items[(i + step + items.length) % items.length] ?? items[0];
                                            next?.focus();
                                        },
                                    }"
                                    @click.outside="createMenu = false"
                                    @keydown.escape.window="createMenu = false"
                                    @keydown.arrow-down.prevent="createMenu && move(1)"
                                    @keydown.arrow-up.prevent="createMenu && move(-1)">
                                    <button type="button" data-call="openLinkPanel" data-fallback-href="{{ route('links.index') }}?create=1" aria-label="{{ __('Create') }}" class="create-link-trigger btn-primary btn-sm rounded-r-none!">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                                        <span class="hidden sm:inline">{{ __('Create') }}</span>
                                    </button>
                                    <button type="button" @click="createMenu = !createMenu" :aria-expanded="createMenu.toString()" aria-haspopup="true" aria-label="{{ __('Create options') }}" class="btn-primary btn-sm rounded-l-none! border-l border-white/30 px-1.5!">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="m6 9 6 6 6-6"/></svg>
                                    </button>
                                    <div x-ref="createMenu" x-show="createMenu" x-transition x-cloak class="glass-strong glass-popover absolute right-0 top-full z-50 mt-1 w-48 rounded-xl p-1.5">
                                        <button type="button" data-call="openLinkPanel" data-args='["link"]' data-fallback-href="{{ route('links.index') }}?create=1" @click="createMenu = false" class="option w-full text-left text-ink">{{ __('Link') }}</button>
                                        <button type="button" data-call="openLinkPanel" data-args='["qr"]' data-fallback-href="{{ route('links.index') }}?create=qr" @click="createMenu = false" class="option w-full text-left text-ink">{{ __('QR code') }}</button>
                                        <button type="button" data-call="openLinkPanel" data-args='["deeplink"]' data-fallback-href="{{ route('links.index') }}?create=deeplink" @click="createMenu = false" class="option w-full text-left text-ink">{{ __('Deep link') }}</button>
                                    </div>
                                </div>
                            @endif
                            <x-hop::language-switcher />
                            <button type="button" data-call="toggleTheme" id="theme-toggle-button" class="icon-btn" aria-label="{{ __('Switch light or dark theme') }}" title="{{ __('Switch light or dark theme') }}">
                                <svg class="h-[18px] w-[18px] dark:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5Z"/></svg>
                                <svg class="hidden h-[18px] w-[18px] dark:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2m0 16v2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M2 12h2m16 0h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                            </button>
                            <x-hop::account-menu :user="$user" :settings-url="route('settings')" :account-url="hub_url('settings').'#account'" :logout-url="route('logout')" />
                        </div>
                    </div>
                </header>

                <main class="app-shell px-3 pb-10 pt-4 sm:px-5 sm:pt-6">
                    <div class="mx-auto w-full @yield('container-width', 'max-w-(--breakpoint-xl) 2xl:max-w-(--breakpoint-2xl)') space-y-5">
                        @isset($header)
                            <div>{{ $header }}</div>
                        @endisset
                        @hasSection('content')
                            @yield('content')
                        @else
                            {{ $slot ?? '' }}
                        @endif
                    </div>
                </main>
                <x-command-palette />
            </div>
        @else
            {{-- A signed-out reader (the short-links notice from an email): the page body with room around it, no sidebar. --}}
            <div class="min-h-screen">
                <main class="app-shell px-3 pb-10 pt-4 sm:px-5 sm:pt-6">
                    <div class="mx-auto w-full max-w-3xl space-y-5">
                        <a href="{{ route('home') }}" class="inline-flex items-center gap-2 text-sm text-muted hover:text-ink"><x-wordmark class="h-9 w-auto" /></a>
                        @hasSection('content')
                            @yield('content')
                        @else
                            {{ $slot ?? '' }}
                        @endif
                        <p class="text-xs text-muted"><a href="{{ route('login') }}" class="underline">{{ __('Sign in') }}</a> · <a href="{{ route('home') }}" class="underline">LinkHop</a></p>
                    </div>
                </main>
            </div>
        @endauth
        <x-cookie-consent />
        <script nonce="{{ Vite::cspNonce() }}">
            window.toggleTheme = function () {
                const isDark = document.documentElement.classList.toggle('dark');
                // hop_theme for every HOP app, and the old helink-theme key (partials/theme-boot)
                window.hopSetTheme(isDark ? 'dark' : 'light');
                window.dispatchEvent(new CustomEvent('theme-changed'));
            };
        </script>
        @stack('scripts')
    </body>
</html>
