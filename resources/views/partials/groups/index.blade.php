{{--
    Shared folders / tags overview.
    Expects: $kind ('folder'|'tag'), $groups (paginator with links_count, links_sum_clicks and up to 3 recent links).
--}}
@php
    $plural = $kind.'s';
    $label = ucfirst($kind);
@endphp

{{-- The top bar already carries the "New {{ $kind }}" button. --}}
<x-page-header :title="$kind === 'folder' ? __('Folders') : __('Tags')" :subtitle="$kind === 'folder' ? __('Group shortlinks by campaign or project.') : __('Label shortlinks for faster filtering.')" />

<x-flash />

@if ($groups->isEmpty())
    <div class="glass-card py-12 text-center">
        <p class="text-sm text-muted">{{ $kind === 'folder' ? __('No folders yet.') : __('No tags yet.') }}</p>
        <button type="button" class="btn-soft btn-sm mt-3" x-data @click="$dispatch('open-modal', 'create-{{ $kind }}')">{{ $kind === 'folder' ? __('Create your first folder') : __('Create your first tag') }}</button>
    </div>
@else
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($groups as $group)
            @php $isDefault = $kind === 'folder' && $group->is_default; @endphp
            <section id="{{ $kind }}-{{ $group->id }}" class="glass-card flex min-w-0 flex-col gap-3" x-data="{ renaming: false }">
                <div class="flex items-start gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-indigo-500/15 text-indigo-600 dark:text-indigo-300">
                        @if ($kind === 'folder')
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"/></svg>
                        @else
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5a1.99 1.99 0 011.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                        @endif
                    </span>
                    <div class="min-w-0 flex-1">
                        <div x-show="!renaming" class="flex items-center gap-1.5">
                            <h2 class="truncate text-sm font-semibold text-ink">{{ $group->name }}</h2>
                            @if ($isDefault)
                                <span class="chip-gray">{{ __('Default') }}</span>
                            @endif
                        </div>
                        @unless ($isDefault)
                            {{-- The name takes the whole row; the buttons sit under it, so the input is never squeezed to 90px. --}}
                            <form x-show="renaming" x-cloak method="POST" action="{{ route($plural.'.update', $group) }}" class="flex flex-wrap gap-1.5">
                                @csrf
                                @method('PUT')
                                <input type="text" name="name" value="{{ $group->name }}" aria-label="{{ $kind === 'folder' ? __('Folder name') : __('Tag name') }}" class="input" required x-ref="rename" x-effect="if (renaming) $nextTick(() => { $refs.rename.focus(); $refs.rename.select(); })">
                                <button class="btn-primary btn-sm">{{ __('Save') }}</button>
                                <button type="button" class="btn-ghost btn-sm" @click="renaming = false">{{ __('Cancel') }}</button>
                            </form>
                        @endunless
                        <p class="text-xs text-muted">{{ __('Links: :links · Clicks: :clicks', ['links' => number_format($group->links_count), 'clicks' => number_format((int) $group->links_sum_clicks)]) }}</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-0.5" x-show="!renaming">
                        @unless ($isDefault)
                            <button type="button" class="icon-btn icon-btn-dense" title="{{ __('Rename') }}" aria-label="{{ __('Rename :name', ['name' => $group->name]) }}" @click="renaming = true">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </button>
                        @endunless
                        <form method="POST" action="{{ route($plural.'.destroy', $group) }}" data-confirm="{{ $kind === 'folder' ? __('Delete this folder?') : __('Delete this tag?') }}" data-confirm-message="{{ $kind === 'folder' ? __('A folder that still holds links cannot be deleted: move them out first.') : __('Links keep working but lose this tag.') }}" data-confirm-danger data-confirm-subject="{{ $group->name }}">
                            @csrf
                            @method('DELETE')
                            <button class="icon-btn icon-btn-dense hover:text-rose-500!" title="{{ __('Delete') }}" aria-label="{{ __('Delete :name', ['name' => $group->name]) }}">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </form>
                    </div>
                </div>

                <ul class="glass-inset divide-glass flex-1 rounded-xl">
                    @forelse ($group->links as $link)
                        <li class="flex items-center justify-between gap-2 px-3 py-1.5">
                            <a href="{{ route('links.show', $link) }}" class="min-w-0">
                                <span class="block truncate text-xs font-medium text-ink hover:underline">/{{ $link->slug }}</span>
                                <span class="block truncate text-[11px] text-muted">{{ $link->target_url }}</span>
                            </a>
                            <span class="shrink-0 text-[11px] tabular-nums text-muted">{{ number_format($link->clicks) }}</span>
                        </li>
                    @empty
                        <li class="px-3 py-4 text-center text-xs text-muted">{{ __('No links yet.') }}</li>
                    @endforelse
                </ul>

                <a href="{{ route($plural.'.manage', $group) }}" class="btn-soft btn-sm self-start">{{ $kind === 'folder' ? __('Open folder') : __('Open tag') }}</a>
            </section>
        @endforeach
    </div>

    @if ($groups->hasPages())
        <div>{{ $groups->links() }}</div>
    @endif
@endif

{{-- The top bar's "New {{ $kind }}" button calls window.open{{ $label }}Modal. --}}
<div x-data x-init="window.open{{ $label }}Modal = () => $dispatch('open-modal', 'create-{{ $kind }}')"></div>
<x-modal name="create-{{ $kind }}" :show="$errors->has('name')" maxWidth="md">
    <form method="POST" action="{{ route($plural.'.store') }}" class="space-y-4 p-5">
        @csrf
        <h2 class="section-title text-base">{{ $kind === 'folder' ? __('Create new folder') : __('Create new tag') }}</h2>
        <div>
            <label for="{{ $kind }}-name" class="label">{{ __('Name') }}</label>
            <input type="text" id="{{ $kind }}-name" name="name" value="{{ old('name') }}" placeholder="{{ $kind === 'folder' ? __('e.g. Marketing campaign') : __('e.g. social') }}" class="input" required autofocus>
        </div>
        <div class="flex justify-end gap-2">
            <button type="button" class="btn-ghost btn-sm" @click="$dispatch('close-modal', 'create-{{ $kind }}')">{{ __('Cancel') }}</button>
            <button type="submit" class="btn-primary btn-sm">{{ $kind === 'folder' ? __('Create folder') : __('Create tag') }}</button>
        </div>
    </form>
</x-modal>
