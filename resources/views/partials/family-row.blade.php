{{-- The family row: HOP ID mark + "Part of HEL.ink", the same for everyone in both looks. It leads to hel.ink on the
     public family and to this install's own hub otherwise. The mark comes from hel.ink only on the public family;
     elsewhere (or when the manifest has none) the copy in public/images/brand is used, so it never shows broken. --}}
@php
    $hopMarkRemote = collect(\Hop\Ui\Assets::manifest()['apps'] ?? [])->firstWhere('slug', 'hub')['icons']['mark']['url'] ?? null;
    $hopMark = (\Hop\Ui\Apps::isProduction() && $hopMarkRemote) ? $hopMarkRemote : asset('images/brand/rabbit-mark.png');
@endphp
<a href="{{ \Hop\Ui\Apps::siteUrl() }}" class="hop-family-row">
    <img src="{{ $hopMark }}" alt="" width="20" height="20">
    <span>{!! __('Part of :name', ['name' => '<b>HEL.ink</b>']) !!}</span>
</a>
