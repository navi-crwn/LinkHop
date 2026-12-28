{{-- Page numbers in the app's own controls. The row wraps, so many pages never push the screen sideways. --}}
@if ($paginator->hasPages())
    <nav aria-label="{{ __('Pagination Navigation') }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <p class="text-sm text-muted">
            @if ($paginator->firstItem())
                {{ __(':from to :to of :total', ['from' => \Hop\Ui\Format::number($paginator->firstItem()), 'to' => \Hop\Ui\Format::number($paginator->lastItem()), 'total' => \Hop\Ui\Format::number($paginator->total())]) }}
            @else
                {{ \Hop\Ui\Format::number($paginator->total()) }}
            @endif
        </p>
        <ul class="flex min-w-0 flex-wrap items-center gap-1">
            @unless ($paginator->onFirstPage())
                <li><a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn-ghost btn-dense" aria-label="{{ __('Previous page') }}">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg>
                </a></li>
            @endunless
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="px-1 text-sm text-muted max-sm:hidden" aria-hidden="true">{{ $element }}</li>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <li><span aria-current="page" class="btn-soft btn-dense cursor-default! tabular-nums">{{ $page }}</span></li>
                        @else
                            <li class="max-sm:hidden"><a href="{{ $url }}" class="btn-ghost btn-dense tabular-nums" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach
            @if ($paginator->hasMorePages())
                <li><a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn-ghost btn-dense" aria-label="{{ __('Next page') }}">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg>
                </a></li>
            @endif
        </ul>
    </nav>
@endif
