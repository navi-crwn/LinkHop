@props(['link'])
{{-- An admin on a member's link (LH2-06): say whose it is before anything can be changed, and where moderation lives. --}}
@if (auth()->check() && $link->user_id && (int) $link->user_id !== (int) auth()->id())
    @php
        $owner = $link->user;
        $ownerLabel = $owner ? trim(($owner->name ?: '').' <'.$owner->email.'>') : '#'.$link->user_id;
        $control = config('hop.control_url');
    @endphp
    <div role="note" data-owner-banner class="mb-4 flex flex-wrap items-start gap-3 rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-900 dark:text-amber-100">
        <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
        <div class="min-w-0 flex-1">
            <p class="font-semibold">{{ __('This link belongs to :owner', ['owner' => $ownerLabel]) }}</p>
            <p class="mt-0.5">{{ __('You can open it because you are an admin. Anything you change here is also shown in the owner\'s activity log, with your email.') }}</p>
        </div>
        @if ($control)
            <a href="{{ $control }}" target="_blank" rel="noopener" class="btn-soft btn-sm">{{ __('Moderate in :name', ['name' => __(config('hop.control_name', 'Control center'))]) }}</a>
        @endif
    </div>
@endif
