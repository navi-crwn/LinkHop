@props(['link', 'button' => false])
{{-- Opens where the link goes, in a new tab, straight from a list: no detour through the detail page, and no click
     counted. It is not the short link: when visitors would get "Link not found" or "This link has ended" instead, the
     button is grey and its tooltip says what they see, so a working destination never passes for a working link. --}}
@php
    $dest = $link->target_url ?: $link->short_url;
    $block = $link->visitorBlock();
    $tip = match ($block) {
        'inactive' => __('Visitors see: Link not found (the link is switched off)'),
        'scheduled' => __('Visitors see: this link is not live yet'),
        'expired', 'limit' => __('Visitors see: this link has ended'),
        default => __('Opens the page this link points to; not counted as a click'),
    };
    $label = __('Open destination (not counted)');
@endphp
@if ($button)
<a href="{{ $dest }}" target="_blank" rel="noopener noreferrer nofollow" @class(['btn-soft btn-sm', 'opacity-50' => $block]) title="{{ $tip }}" aria-label="{{ $label }}: {{ $tip }}" data-visitor-block="{{ $block }}">{{ __('Open destination') }}</a>
@else
<a href="{{ $dest }}" target="_blank" rel="noopener noreferrer nofollow" @class(['icon-btn', 'opacity-40 grayscale' => $block]) title="{{ $label }}. {{ $tip }}" aria-label="{{ $label }}: {{ $tip }}" data-visitor-block="{{ $block }}">
    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>
</a>
@endif
