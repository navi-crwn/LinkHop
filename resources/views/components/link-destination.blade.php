@props(['link', 'class' => 'truncate text-xs text-muted'])
{{-- The destination as a real link (new tab), shortened on screen with the full address on hover. --}}
@if ($link->target_url)
    <a href="{{ $link->target_url }}" target="_blank" rel="noopener noreferrer nofollow" title="{{ $link->target_url }}" {{ $attributes->merge(['class' => 'block '.$class.' hover:text-indigo-600 hover:underline dark:hover:text-indigo-300']) }}>{{ $link->target_url }}</a>
@endif
