@props(['link'])
{{-- A link saved before short links were refused as destinations, still pointing at one of ours (LH2-05). --}}
@if ($link->pointsAtShortLink())
    <span class="chip-amber whitespace-nowrap" data-loop-chip title="{{ __('This link opens another short link, which can send visitors round in a circle. Edit it and paste the final page address instead.') }}">{{ __('Points to a short link') }}</span>
@endif
