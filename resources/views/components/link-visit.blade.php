@props(['link'])
{{-- Opens where the link goes, in a new tab, straight from a list: no detour through the detail page, and no click counted. --}}
@php $dest = $link->target_url ?: $link->short_url; @endphp
<a href="{{ $dest }}" target="_blank" rel="noopener noreferrer nofollow" class="icon-btn" title="{{ __('Visit') }}" aria-label="{{ __('Visit :slug', ['slug' => '/l/'.$link->slug]) }}">
    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>
</a>
