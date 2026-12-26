{{-- No access: another member's link, folder or tag, an admin page for a member, a suspended account. Same family look
     as 404: the marketing shell, light or dark with the visitor's theme, and a way back. App-local for now; it moves to
     the shared hop-ui error page once that ships (same title, text and buttons). --}}
@php
    $reason = isset($exception) ? trim((string) $exception->getMessage()) : '';
    // The framework's own words ("Forbidden", "This action is unauthorized.") say nothing the heading does not.
    $reason = in_array($reason, ['', 'Forbidden', 'This action is unauthorized.'], true) ? '' : $reason;
@endphp
<x-marketing-layout :title="__('No access').' · LinkHop'" :themed="true" :index="false">
    <div class="mx-auto max-w-xl px-4 py-20 text-center sm:px-6 sm:py-28">
        <p class="font-mono text-5xl font-semibold text-slate-300 dark:text-white/25" aria-hidden="true">403</p>
        <h1 class="mt-4 text-4xl font-bold tracking-tight text-slate-900 sm:text-5xl dark:text-white">{{ __('No access') }}</h1>
        <p class="mt-4 text-lg text-slate-600 dark:text-white/70">{{ __('You do not have access to this page. It may belong to another account.') }}</p>
        @if ($reason !== '')
            <p class="mt-2 text-sm text-slate-500 dark:text-white/60">{{ __($reason) }}</p>
        @endif
        <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
            @auth
                <a href="{{ route('links.index') }}" class="btn-primary btn-lg">{{ __('Back to my links') }}</a>
                <a href="{{ route('dashboard') }}" class="btn-outline btn-lg">{{ __('Go to dashboard') }}</a>
            @else
                <a href="{{ url('/') }}" class="btn-primary btn-lg">{{ __('Back to homepage') }}</a>
            @endauth
        </div>
    </div>
</x-marketing-layout>
