@props(['link'])
{{-- What a moderator or the safety check decided about this link: why, since when, and how to ask for a review. --}}
@php
    $lock = $link->status === 'active' ? null : \App\Support\LinkModeration::standingLock($link->id);
    $mark = \App\Support\LinkModeration::markLevel($link->id);
    $review = \App\Support\Feedback::url() ?: route('pages.contact');
@endphp
@if ($lock || $mark !== 'none')
    <div role="note" data-moderation-notice class="mb-4 flex items-start gap-3 rounded-2xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-900 dark:text-rose-100">
        <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
        <div class="flex min-w-0 flex-1 flex-col items-start gap-3 sm:flex-row">
        <div class="min-w-0 flex-1 space-y-1">
            @if ($lock)
                <p class="font-semibold">{{ __('Switched off by moderation on :date', ['date' => $lock->created_at?->isoFormat('LL')]) }}</p>
                <p>{{ \App\Support\LinkModeration::reason($lock) }} {{ __('Visitors see: Link not found. You can edit the link, but only a moderator can switch it on again.') }}</p>
            @endif
            @if ($mark !== 'none')
                <p @class(['font-semibold' => ! $lock])>{{ $mark === 'adult' ? __('A moderator marked this link as Adult 18+.') : __('A moderator marked this link as sensitive content.') }}</p>
                <p>{{ __('Visitors see a warning first. You can choose a stronger warning, not a weaker one.') }}</p>
            @endif
            <p>{{ __('Is this a mistake? Ask for a review and name the link: :slug', ['slug' => '/l/'.$link->slug]) }}</p>
        </div>
        <a href="{{ $review }}" target="_blank" rel="noopener" class="btn-soft btn-sm shrink-0">{{ __('Ask for a review') }}</a>
        </div>
    </div>
@endif
