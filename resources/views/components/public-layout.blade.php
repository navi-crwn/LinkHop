@props(['title' => null, 'description' => null])
{{-- Shell for the few public pages left in this app (the link checker); the home page and marketing pages are the hub's. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title ?? config('app.name') }}</title>
        @include('partials.seo-head', ['title' => $title ?? config('app.name'), 'description' => $description ?? config('app.name')])
        <link rel="icon" href="{{ route('brand.favicon') }}">
        <x-hop::fonts />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-full bg-[#070a17] font-sans text-white antialiased">
        <div class="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
            <div class="absolute -left-40 -top-40 h-136 w-136 rounded-full bg-indigo-600/30 blur-[120px]"></div>
            <div class="absolute -right-32 top-20 h-112 w-md rounded-full bg-sky-500/20 blur-[120px]"></div>
        </div>
        <header class="px-3 pt-3 sm:px-5">
            <nav class="mx-auto flex h-14 max-w-6xl items-center justify-between gap-2 rounded-2xl border border-white/10 bg-slate-900/50 px-2.5 backdrop-blur-xl sm:px-4">
                <a href="{{ auth()->check() ? route('dashboard') : route('home') }}" data-logo class="flex items-center gap-2.5 text-white" aria-label="LinkHop"><x-wordmark class="h-9 w-auto sm:h-11" /></a>
                <div class="flex min-w-0 items-center gap-2 text-sm">
                    <a href="{{ auth()->check() ? route('dashboard') : route('home') }}" class="whitespace-nowrap text-white/70 hover:text-white max-sm:hidden">&larr; {{ auth()->check() ? __('Go to dashboard') : __('Back to LinkHop') }}</a>
                    <span class="max-sm:hidden"><x-hop::badge class="whitespace-nowrap">{{ __('a HOP app') }}</x-hop::badge></span>
                    @auth
                        <a href="{{ route('dashboard') }}" class="whitespace-nowrap rounded-xl bg-white px-3.5 py-1.5 font-semibold text-slate-900 hover:bg-white/90">{{ __('Dashboard') }}</a>
                    @else
                        <a href="{{ route('login') }}" class="whitespace-nowrap rounded-xl bg-white px-3.5 py-1.5 font-semibold text-slate-900 hover:bg-white/90">{{ __('Log in') }}</a>
                    @endauth
                </div>
            </nav>
        </header>
        <main>
            {{ $slot }}
        </main>
        <footer class="mx-auto max-w-6xl px-4 py-8 text-center text-xs text-white/50">
            <a href="{{ route('pages.terms') }}" class="hover:text-white">{{ __('Terms') }}</a> · <a href="{{ route('pages.privacy') }}" class="hover:text-white">{{ __('Privacy') }}</a> · <a href="{{ route('report.create') }}" class="hover:text-white">{{ __('Report abuse') }}</a> · <a href="{{ hub_url('help') }}" class="hover:text-white">{{ __('Help') }}</a>@if ($feedbackUrl = \App\Support\Feedback::url()) · <a href="{{ $feedbackUrl }}" target="_blank" rel="noopener" class="hover:text-white">{{ __('Feedback') }}</a>@endif
        </footer>
        <x-cookie-consent />
    </body>
</html>
