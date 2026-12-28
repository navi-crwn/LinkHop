{{--
    Shared folder / tag detail page.
    Expects: $kind ('folder'|'tag'), $group, $links (paginator), $search.
--}}
@php
    $plural = $kind.'s';
    $label = ucfirst($kind);
    $isDefault = $kind === 'folder' && $group->is_default;
@endphp

<x-page-header :title="$group->name" subtitle="{{ __($kind === 'folder' ? 'Folder · Links: :links · Created :when' : 'Tag · Links: :links · Created :when', ['links' => number_format($links->total()), 'when' => optional($group->created_at)->diffForHumans()]) }}">
    <x-slot name="actions">
        <a href="{{ route($plural.'.index') }}" class="btn-ghost btn-sm">{{ $kind === 'folder' ? __('All folders') : __('All tags') }}</a>
        <a href="{{ route('links.index', [$kind => $group->id]) }}" class="btn-soft btn-sm">{{ __('Open in My links') }}</a>
    </x-slot>
</x-page-header>

<x-flash />

<div class="grid items-start gap-3 lg:grid-cols-[16rem_minmax(0,1fr)]">
    <aside class="space-y-3 lg:sticky lg:top-24">
        <section class="glass-card space-y-3">
            <h2 class="section-title">{{ $kind === 'folder' ? __('Folder name') : __('Tag name') }}</h2>
            @if ($isDefault)
                <p class="text-xs text-muted">{{ __('The default folder can\'t be renamed.') }}</p>
            @else
                <form method="POST" action="{{ route($plural.'.update', $group) }}" class="space-y-2">
                    @csrf
                    @method('PUT')
                    <input id="{{ $kind }}-name" type="text" name="name" value="{{ $group->name }}" aria-label="{{ $kind === 'folder' ? __('Folder name') : __('Tag name') }}" class="input" required>
                    <button class="btn-primary btn-sm">{{ __('Save name') }}</button>
                </form>
            @endif
        </section>
        <form method="POST" action="{{ route($plural.'.destroy', $group) }}" data-confirm="{{ $kind === 'folder' ? __('Delete this folder?') : __('Delete this tag?') }}" data-confirm-message="{{ $kind === 'folder' ? __('A folder that still holds links cannot be deleted: move them out first.') : __('Links keep working but lose this tag.') }}" data-confirm-danger data-confirm-subject="{{ $group->name }}" class="glass-card space-y-2">
            @csrf
            @method('DELETE')
            <h2 class="section-title">{{ $kind === 'folder' ? __('Delete folder') : __('Delete tag') }}</h2>
            <p class="text-xs text-muted">{{ $kind === 'folder' ? __('Empty the folder before deleting it.') : __('Links keep working but lose this tag.') }}</p>
            <button class="btn-danger-outline btn-sm">{{ $kind === 'folder' ? __('Delete folder') : __('Delete tag') }}</button>
        </form>
    </aside>

    <section class="glass overflow-hidden rounded-2xl">
        <form method="GET" class="flex items-center gap-2 px-4 pb-2 pt-4">
            <h2 class="section-title flex-1">{{ __('Links') }}</h2>
            <div class="search">
                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/></svg>
                <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Search links') }}" aria-label="{{ __('Search links') }}" class="input">
            </div>
        </form>
        <div class="overflow-x-auto">
            <table class="table-glass">
                <thead>
                    <tr>
                        <th>{{ __('Link') }}</th>
                        <th class="text-right">{{ __('Clicks') }}</th>
                        <th class="hidden sm:table-cell">{{ __('Link status') }}</th>
                        <th class="text-right"><span class="sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($links as $link)
                        <tr>
                            <td class="max-w-56 sm:max-w-md">
                                <a href="{{ route('links.show', $link) }}" class="block truncate text-sm font-semibold text-ink hover:underline">/l/{{ $link->slug }}</a>
                                <p class="truncate text-xs text-muted" title="{{ $link->target_url }}">{{ $link->target_url }}</p>
                            </td>
                            <td class="text-right tabular-nums text-ink">{{ number_format($link->clicks) }}</td>
                            <td class="hidden sm:table-cell">
                                <div class="flex flex-wrap gap-1">
                                    @if ($link->isExpired())
                                        <span class="chip-red">{{ __('Expired') }}</span>
                                    @elseif ($link->status !== 'active' && \App\Models\AbuseFlag::locks('link', $link->id))
                                        <span class="chip-red">{{ __('Switched off by moderation') }}</span>
                                    @else
                                        <span class="{{ $link->status === 'active' ? 'chip-green' : 'chip-gray' }}">{{ __(ucfirst($link->status)) }}</span>
                                    @endif
                                    @if ($link->requiresPassword())
                                        <span class="chip-blue">{{ __('Password') }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="whitespace-nowrap text-right">
                                <div class="inline-flex items-center gap-0.5">
                                    <a href="{{ route('links.edit', $link) }}" class="icon-btn icon-btn-dense" title="{{ __('Edit') }}" aria-label="{{ __('Edit :name', ['name' => $link->slug]) }}">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                    </a>
                                    <form method="POST" action="{{ route('links.destroy', $link) }}" data-confirm="{{ __('Delete this link permanently?') }}" data-confirm-message="{{ __('The short link stops working and its statistics are removed. This cannot be undone.') }}" data-confirm-danger data-confirm-subject="/l/{{ $link->slug }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="icon-btn icon-btn-dense hover:text-rose-500!" title="{{ __('Delete') }}" aria-label="{{ __('Delete :name', ['name' => $link->slug]) }}">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-10 text-center text-sm text-muted">{{ $search ? __('No links match your search.') : ($kind === 'folder' ? __('No links in this folder yet.') : __('No links in this tag yet.')) }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($links->hasPages())
            <div class="border-t border-slate-500/10 px-4 py-3">{{ $links->links() }}</div>
        @endif
    </section>
</div>
