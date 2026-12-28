@props([
    // [['label' => string, 'value' => int, 'flag' => ?string (ISO-2), 'href' => ?string, 'sub' => ?string], ...]
    'items' => [],
    // What the percentages are shares of: all clicks of the period. The list shows only the first few rows, so their sum is not it.
    'total' => null,
    'empty' => null,
    'limit' => 6,
    'color' => 'bg-indigo-500/70',
])
@php
    $items = collect($items)->values();
    $max = max(1, (int) $items->max('value'));
    $all = max(1, (int) ($total ?? $items->sum('value')));
    $share = fn (int $value) => ($percent = $value / $all * 100) > 0 && $percent < 0.5 ? '<1%' : round($percent).'%';
@endphp
@if ($items->isEmpty())
    <p {{ $attributes->merge(['class' => 'py-6 text-center text-sm text-muted']) }}>{{ $empty ?? __('No data yet.') }}</p>
@else
    <ul {{ $attributes->merge(['class' => 'space-y-1.5']) }} x-data="{ all: false }">
        @foreach ($items as $i => $item)
            <li class="relative overflow-hidden rounded-lg" @if ($i >= $limit) x-show="all" x-cloak @endif>
                <span class="absolute inset-y-0 left-0 rounded-lg {{ $color }} opacity-[0.18]" style="width: {{ round($item['value'] / $max * 100, 1) }}%"></span>
                <div class="relative flex items-center gap-2 px-2.5 py-1.5 text-[13px]">
                    @if (! empty($item['flag']))
                        <span class="shrink-0 [&_img]:rounded-xs">{!! country_flag($item['flag']) !!}</span>
                    @endif
                    <span class="min-w-0 flex-1 truncate text-ink" title="{{ $item['label'] }}">
                        @if (! empty($item['href']))
                            <a href="{{ $item['href'] }}" class="hover:underline">{{ $item['label'] }}</a>
                        @else
                            {{ $item['label'] }}
                        @endif
                        @if (! empty($item['sub']))
                            <span class="block truncate text-[11px] text-muted">{{ $item['sub'] }}</span>
                        @endif
                    </span>
                    <span class="shrink-0 tabular-nums font-semibold text-ink">{{ number_format($item['value']) }}</span>
                    <span class="w-10 shrink-0 text-right tabular-nums text-[11px] text-muted">{{ $share((int) $item['value']) }}</span>
                </div>
            </li>
        @endforeach
        @if ($items->count() > $limit)
            <li>
                <button type="button" class="btn-ghost btn-dense" @click="all = !all" x-text="all ? @js(__('Show less')) : @js(__('Show all (:count)')).replace(':count', {{ $items->count() }})"></button>
            </li>
        @endif
    </ul>
@endif
