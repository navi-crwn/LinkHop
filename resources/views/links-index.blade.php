<x-app-layout>
    <x-slot name="pageTitle">{{ __('My links') }}</x-slot>
    <div x-data="linksManager()" class="space-y-4">
        <x-page-header :title="__('My links')">
            {{-- Kept current by the script after a delete, so it never says "4 short links" above 3 rows. --}}
            <x-slot name="sub"><span class="tabular-nums" x-text="countLabel()">{{ $links->total() === 1 ? __('1 short link') : __(':count short links', ['count' => number_format($links->total())]) }}</span></x-slot>
        </x-page-header>

        @if (session('status'))
            <div class="glass rounded-2xl px-4 py-3 text-sm text-emerald-700 dark:text-emerald-300">{{ session('status') }}</div>
        @endif
        <x-claim-notice />
        @if (session('shortlink'))
            @php $newLink = session('shortlink'); @endphp
            <div class="glass-card flex flex-col gap-3 sm:flex-row sm:items-center" x-data="{ copied: false }">
                <div class="min-w-0 flex-1">
                    <p class="eyebrow">{{ __('Link created') }}</p>
                    <a href="{{ $newLink->short_url }}" target="_blank" class="block truncate font-mono text-base font-semibold text-indigo-600 dark:text-indigo-300">{{ $newLink->short_url }}</a>
                </div>
                <button type="button" class="btn-primary btn-sm" @click="navigator.clipboard.writeText(@js($newLink->short_url)); copied = true; setTimeout(() => copied = false, 2000)">
                    <span x-text="copied ? @js(__('Copied')) : @js(__('Copy'))">{{ __('Copy') }}</span>
                </button>
            </div>
        @endif

        {{-- Filters --}}
        <form method="GET" class="glass flex flex-col gap-2 rounded-2xl p-2 sm:flex-row sm:items-center" x-data="{ more: {{ ($filters['folder'] || $filters['tag'] || $filters['sort'] !== 'created_desc') ? 'true' : 'false' }} }">
            {{-- The search field is 20rem wide from 640px up; the filters keep to the right of it. --}}
            <div class="search sm:mr-auto">
                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('Search links…') }}" aria-label="{{ __('Search links…') }}" class="input">
            </div>
            <div class="flex flex-wrap gap-2 sm:flex-nowrap" :class="more ? '' : 'hidden sm:flex'">
                <select name="folder" data-autosubmit class="input sm:w-36" aria-label="{{ __('Filter by folder') }}">
                    <option value="">{{ __('All folders') }}</option>
                    @foreach ($folders as $folder)
                        <option value="{{ $folder->id }}" @selected($filters['folder'] == $folder->id)>{{ $folder->name }}</option>
                    @endforeach
                </select>
                <select name="tag" data-autosubmit class="input sm:w-32" aria-label="{{ __('Filter by tag') }}">
                    <option value="">{{ __('All tags') }}</option>
                    @foreach ($tags as $tag)
                        <option value="{{ $tag->id }}" @selected($filters['tag'] == $tag->id)>{{ $tag->name }}</option>
                    @endforeach
                </select>
                <select name="sort" data-autosubmit class="input sm:w-36" aria-label="{{ __('Sort links') }}">
                    <option value="created_desc" @selected($filters['sort'] == 'created_desc')>{{ __('Newest') }}</option>
                    <option value="created_asc" @selected($filters['sort'] == 'created_asc')>{{ __('Oldest') }}</option>
                    <option value="clicks_desc" @selected($filters['sort'] == 'clicks_desc')>{{ __('Most clicks') }}</option>
                    <option value="clicks_asc" @selected($filters['sort'] == 'clicks_asc')>{{ __('Least clicks') }}</option>
                    <option value="slug_asc" @selected($filters['sort'] == 'slug_asc')>A–Z</option>
                    <option value="slug_desc" @selected($filters['sort'] == 'slug_desc')>Z–A</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="button" class="btn-ghost btn-sm sm:hidden" @click="more = !more" :aria-expanded="more.toString()">{{ __('Filters') }}</button>
                {{-- The folder, tag and sort lists apply as soon as they change; Enter in the search field searches. --}}
                <button class="sr-only">{{ __('Search') }}</button>
            </div>
        </form>

        {{-- Bulk actions --}}
        <div x-show="selectedLinks.length > 0" x-cloak x-transition class="glass sticky top-20 z-20 flex flex-wrap items-center gap-2 rounded-2xl px-4 py-2.5" data-bulk-bar>
            <span class="mr-auto text-sm font-medium tabular-nums text-ink" x-text="@js(__(':count selected')).replace(':count', selectedLinks.length)"></span>
            @if ($folders->count())
                <select class="input input-dense w-auto" aria-label="{{ __('Move to folder') }}" :disabled="busy" @change="if ($event.target.value !== '') { bulk('move', { folder_id: $event.target.value }); } $event.target.value = ''">
                    <option value="">{{ __('Move to folder…') }}</option>
                    @foreach ($folders as $folder)
                        <option value="{{ $folder->id }}">{{ $folder->name }}</option>
                    @endforeach
                </select>
            @endif
            @if ($tags->count())
                <select class="input input-dense w-auto" aria-label="{{ __('Add tag') }}" :disabled="busy" @change="if ($event.target.value !== '') { bulk('tag', { tag_id: $event.target.value }); } $event.target.value = ''">
                    <option value="">{{ __('Add tag…') }}</option>
                    @foreach ($tags as $tag)
                        <option value="{{ $tag->id }}">{{ $tag->name }}</option>
                    @endforeach
                </select>
            @endif
            <button type="button" @click="bulk('activate')" :disabled="busy" class="btn-soft btn-sm">{{ __('Turn on') }}</button>
            <button type="button" @click="bulk('deactivate')" :disabled="busy" class="btn-soft btn-sm">{{ __('Turn off') }}</button>
            <button type="button" @click="bulkDelete($el)" class="btn-danger btn-sm">{{ __('Delete') }}</button>
            <button type="button" @click="selectedLinks = []; selectAll = false" class="btn-ghost btn-sm">{{ __('Clear') }}</button>
        </div>

        <section class="glass overflow-hidden rounded-2xl">
            @if ($links->count())
                <div class="hidden items-center gap-3 px-4 py-2.5 text-[11px] font-semibold uppercase tracking-wider text-muted md:flex">
                    <input type="checkbox" aria-label="{{ __('Select all links') }}" x-model="selectAll" @change="toggleSelectAll()" class="border-slate-400/50 bg-transparent text-indigo-500">
                    <span class="flex-1">{{ __('Link') }}</span>
                    <span class="w-20 text-right">{{ __('Clicks') }}</span>
                    <span class="w-24 text-right">{{ __('Created') }}</span>
                    <span class="w-40"></span>
                </div>
            @endif
            <div class="divide-glass">
                @forelse ($links as $link)
                    <div class="list-row flex-wrap md:flex-nowrap" x-show="!deletedLinks.includes('{{ $link->id }}')">
                        <input type="checkbox" aria-label="{{ __('Select :slug', ['slug' => $link->slug]) }}" value="{{ $link->id }}" x-model="selectedLinks" class="border-slate-400/50 bg-transparent text-indigo-500">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <a href="{{ route('links.show', $link) }}" class="truncate text-sm font-semibold text-ink hover:text-indigo-600 dark:hover:text-indigo-300">/l/{{ $link->slug }}</a>
                                @if ($link->isExpired())
                                    <span class="chip-red">{{ __('Expired') }}</span>
                                @elseif ($link->status !== 'active' && isset($moderated[$link->id]))
                                    <span class="chip-red whitespace-nowrap" title="{{ $moderated[$link->id] }}">{{ __('Switched off by moderation') }}</span>
                                @elseif ($link->status !== 'active')
                                    <span class="chip-gray">{{ ucfirst($link->status) }}</span>
                                @endif
                                @if ($link->expires_at && ! $link->isExpired())
                                    <span class="chip-gray whitespace-nowrap" title="{{ $link->expires_at }} UTC">{{ __('Ends in :when', ['when' => $link->expires_at->diffForHumans(null, \Carbon\CarbonInterface::DIFF_ABSOLUTE, true)]) }}</span>
                                @endif
                                @if ($link->isNotStarted())
                                    <span class="chip-gray whitespace-nowrap" title="{{ $link->starts_at }} UTC">{{ __('Starts in :when', ['when' => $link->starts_at->diffForHumans(null, \Carbon\CarbonInterface::DIFF_ABSOLUTE, true)]) }}</span>
                                @endif
                                @if ($link->isLimitReached())
                                    <span class="chip-red whitespace-nowrap">{{ __('Limit reached') }}</span>
                                @elseif ($link->max_clicks)
                                    <span class="chip-gray whitespace-nowrap">{{ number_format($link->clicks) }}/{{ number_format($link->max_clicks) }}</span>
                                @endif
                                @if ($link->routing_rules)
                                    <span class="chip-blue whitespace-nowrap" title="{{ __('Routing rules') }}">{{ count($link->routing_rules) === 1 ? __('1 rule') : __(':count rules', ['count' => count($link->routing_rules)]) }}</span>
                                @endif
                                @if ($link->ab_variants)
                                    <span class="chip-blue whitespace-nowrap" title="{{ __('A/B split') }}">A/B</span>
                                @endif
                                @if ($link->wa_mode)
                                    <span class="chip-blue whitespace-nowrap" title="{{ __('WhatsApp rotator') }}">WhatsApp</span>
                                @endif
                                @if ($link->app_links)
                                    <span class="chip-blue whitespace-nowrap" title="{{ __('Open in the app') }}">{{ __('App') }}</span>
                                @endif
                                @if ($link->isBroken())
                                    <span class="chip-amber whitespace-nowrap" title="{{ __('Since :date', ['date' => $link->broken_since->toDateString()]) }}{{ $link->last_status ? ' · HTTP '.$link->last_status : '' }}">{{ __('Destination not responding') }}</span>
                                @endif
                                <x-link-loop-chip :link="$link" />
                                @if ($link->requiresPassword())
                                    <span class="chip-blue" title="{{ __('Password protected') }}">🔒</span>
                                @endif
                                @foreach ($link->tags as $tag)
                                    <span class="chip-gray">{{ $tag->name }}</span>
                                @endforeach
                            </div>
                            <x-link-destination :link="$link" />
                            @if ($link->folder)
                                <p class="mt-0.5 text-[11px] text-muted">📁 {{ $link->folder->name }}</p>
                            @endif
                        </div>
                        <x-spark :values="$sparks[$link->id] ?? []" class="hidden lg:block" />
                        <div class="w-20 text-right">
                            <p class="text-sm font-semibold tabular-nums text-ink">{{ number_format($link->clicks) }}</p>
                            <p class="text-[11px] text-muted md:hidden">{{ __('clicks') }}</p>
                        </div>
                        <p class="hidden w-28 whitespace-nowrap text-right text-xs text-muted md:block" title="{{ $link->created_at }}">{{ $link->created_at->isoFormat('ll') }}</p>
                        {{-- Wide screens: the five buttons in a row. Phones: Copy stays visible, the rest sit in a "⋯" menu with words. --}}
                        <div class="flex w-full shrink-0 items-center justify-end md:w-40">
                            <span class="mr-auto text-[11px] text-muted md:hidden" title="{{ $link->created_at }}">{{ $link->created_at->isoFormat('ll') }}</span>
                            <span class="hidden md:contents"><x-link-visit :link="$link" /></span>
                            <button type="button" class="icon-btn" title="{{ __('Copy link') }}" aria-label="{{ __('Copy link') }}" data-copied="{{ __('Copied') }}" data-failed="{{ __('Copy failed') }}" x-data @click="hopCopy(@js($link->short_url), $el)">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/></svg>
                            </button>
                            <a href="{{ route('links.show', $link) }}" class="icon-btn max-md:hidden" title="{{ __('Analytics') }}" aria-label="{{ __('Analytics') }}">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 20V10m6 10V4m6 16v-7"/></svg>
                            </a>
                            <a href="{{ route('links.edit', $link) }}" class="icon-btn max-md:hidden" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m15 5 4 4L8 20H4v-4L15 5Z"/></svg>
                            </a>
                            <button type="button" @click="deleteLink('{{ $link->id }}', @js('/l/'.$link->slug), $el)" class="icon-btn hover:text-rose-500! max-md:hidden" title="{{ __('Delete') }}" aria-label="{{ __('Delete :slug', ['slug' => $link->slug]) }}">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>
                            </button>
                            <div class="relative md:hidden" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false" data-row-menu>
                                <button type="button" class="icon-btn" @click="open = !open" :aria-expanded="open.toString()" aria-haspopup="menu" aria-label="{{ __('More actions for :slug', ['slug' => '/l/'.$link->slug]) }}">
                                    <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
                                </button>
                                <div x-show="open" x-transition x-cloak role="menu" class="glass-strong glass-popover absolute right-0 z-40 mt-1 w-60 rounded-xl p-1.5">
                                    @php $block = $link->visitorBlock(); @endphp
                                    <a role="menuitem" href="{{ $link->target_url ?: $link->short_url }}" target="_blank" rel="noopener noreferrer nofollow" @class(['option text-ink', 'opacity-50' => $block])>
                                        {{ __('Open destination (not counted)') }}
                                        @if ($block)
                                            <span class="block text-[11px] text-muted">{{ $block === 'inactive' ? __('Visitors see: Link not found (the link is switched off)') : ($block === 'scheduled' ? __('Visitors see: this link is not live yet') : __('Visitors see: this link has ended')) }}</span>
                                        @endif
                                    </a>
                                    <a role="menuitem" href="{{ route('links.show', $link) }}" class="option text-ink">{{ __('Analytics') }}</a>
                                    <a role="menuitem" href="{{ route('links.edit', $link) }}" class="option text-ink">{{ __('Edit') }}</a>
                                    <button role="menuitem" type="button" class="option w-full text-left text-rose-600 dark:text-rose-400" @click="open = false; deleteLink('{{ $link->id }}', @js('/l/'.$link->slug), $el)">{{ __('Delete') }}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="px-4 py-14 text-center">
                        <p class="text-sm text-muted">{{ $filters['q'] ? __('No links match your search.') : __('No links yet.') }}</p>
                        <button type="button" data-call="openLinkPanel" class="btn-primary btn-sm mt-3">{{ __('Create a link') }}</button>
                    </div>
                @endforelse
            </div>
        </section>
        <div>{{ $links->links() }}</div>
    </div>
    <script nonce="{{ Vite::cspNonce() }}">
        // Ids are strings throughout (checkbox values are strings), so a deleted link is found again whatever made it.
        function linksManager() {
            return {
                selectedLinks: [],
                selectAll: false,
                deletedLinks: [],
                linkIds: @json($links->pluck('id')->map(fn ($id) => (string) $id)->values()->all()),
                total: {{ (int) $links->total() }},
                countLabel() {
                    const n = Math.max(0, this.total - this.deletedLinks.length);
                    return n === 1 ? @js(__('1 short link')) : @js(__(':count short links')).replace(':count', n.toLocaleString());
                },
                toggleSelectAll() {
                    if (this.selectAll) {
                        this.selectedLinks = this.linkIds.filter(id => !this.deletedLinks.includes(id));
                    } else {
                        this.selectedLinks = [];
                    }
                },
                // The server has no row any more: drop it from the list, the selection and the count.
                forget(id) {
                    id = String(id);
                    if (!this.deletedLinks.includes(id)) {
                        this.deletedLinks.push(id);
                    }
                    this.selectedLinks = this.selectedLinks.filter(lid => String(lid) !== id);
                    if (this.selectedLinks.length === 0) {
                        this.selectAll = false;
                    }
                },
                async remove(id) {
                    const response = await fetch(`/links/${id}`, {
                        method: 'DELETE',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin'
                    });
                    // 404: it was deleted already (another tab, or an earlier attempt that did not answer): gone either way.
                    return response.ok || response.status === 404;
                },
                // The family dialog (hop-ui) when the page has it, the browser's own otherwise: see resources/js/dialogs.js.
                failed(title) {
                    return window.hopDialog.alert({ title, message: @js(__('Nothing else was changed. Try again in a moment.')) });
                },
                async deleteLink(id, name, button) {
                    const yes = await window.hopDialog.confirm({
                        title: @js(__('Delete this link permanently?')),
                        message: @js(__('The short link stops working and its statistics are removed. This cannot be undone.')),
                        danger: true,
                        subject: name,
                        anchor: button,
                    });
                    if (!yes) return;
                    try {
                        if (await this.remove(id)) {
                            this.forget(id);
                        } else {
                            this.failed(@js(__('Failed to delete link')));
                        }
                    } catch (e) {
                        console.error('Delete error:', e);
                        this.failed(@js(__('Failed to delete link')));
                    }
                },
                busy: false,
                // Move, tag, switch on or off: one request for the whole selection, then the page shows the new state.
                async bulk(action, extra = {}) {
                    const ids = this.selectedLinks.map(String).filter(id => !this.deletedLinks.includes(id));
                    if (ids.length === 0 || this.busy) return;
                    this.busy = true;
                    try {
                        const response = await fetch(@js(route('links.bulk')), {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            credentials: 'same-origin',
                            body: JSON.stringify({ action, ids, ...extra })
                        });
                        const data = await response.json().catch(() => ({}));
                        if (!response.ok) {
                            this.busy = false;
                            return this.failed(@js(__('Could not change the selected links')));
                        }
                        if (data.message) {
                            await window.hopDialog.alert({ title: @js(__('Some links stay off')), message: data.message });
                        }
                        window.location.reload();
                    } catch (e) {
                        console.error('Bulk error:', e);
                        this.busy = false;
                        this.failed(@js(__('Could not change the selected links')));
                    }
                },
                async bulkDelete(button) {
                    const ids = this.selectedLinks.map(String).filter(id => !this.deletedLinks.includes(id));
                    if (ids.length === 0) {
                        this.selectedLinks = [];
                        this.selectAll = false;
                        return;
                    }
                    const question = ids.length === 1 ? @js(__('Delete 1 link permanently?')) : @js(__('Delete :count links permanently?')).replace(':count', ids.length);
                    const yes = await window.hopDialog.confirm({
                        title: question,
                        message: ids.length === 1
                            ? @js(__('The short link stops working and its statistics are removed. This cannot be undone.'))
                            : @js(__('The short links stop working and their statistics are removed. This cannot be undone.')),
                        danger: true,
                        anchor: button,
                    });
                    if (!yes) return;
                    let failed = 0;
                    for (const id of ids) {
                        try {
                            if (await this.remove(id)) {
                                this.forget(id);
                            } else {
                                failed++;
                            }
                        } catch (e) {
                            console.error('Delete error for', id, e);
                            failed++;
                        }
                    }
                    if (failed > 0) {
                        this.failed(failed === 1 ? @js(__('Could not delete 1 link.')) : @js(__('Could not delete :count links.')).replace(':count', failed));
                    }
                    this.selectedLinks = [];
                    this.selectAll = false;
                }
            };
        }
    </script>
    {{-- Link Creation Modal Component --}}
    <x-link-creation-modal :folders="$folders" :tags="$tags" :isAdmin="auth()->user()->isSuperAdmin()" />
</x-app-layout>
