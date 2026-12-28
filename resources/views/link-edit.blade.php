<x-app-layout>
    <x-slot name="pageTitle">{{ __('Edit') }} /{{ $link->slug }}</x-slot>
    @php
        // The state a visitor meets, next to the address: an exhausted or expired link is not simply "active".
        $state = $link->isExpired() ? __('Expired') : ($link->status !== 'active' ? __('Inactive') : ($link->isLimitReached() ? __('Limit reached') : ($link->isNotStarted() ? __('Not started yet') : __('Active'))));
    @endphp
    <x-page-header :title="__('Edit link')" subtitle="{{ $link->short_url }} · {{ $state }}">
        <x-slot name="actions">
            <a href="{{ route('links.show', $link) }}" class="btn-ghost btn-sm">{{ __('Analytics') }}</a>
            <a href="{{ route('links.index') }}" class="btn-soft btn-sm">{{ __('My links') }}</a>
        </x-slot>
    </x-page-header>

    <x-link-owner-banner :link="$link" />
    <x-link-moderation-notice :link="$link" />
    <x-flash />

    @php
        $selectedTags = collect(old('tags', $link->tags->pluck('id')->all()))->map(fn ($id) => (int) $id)->all();
        $redirect = (string) old('redirect_type', $link->redirect_type);
        // One form in five tabs. The fields each tab holds, so a refused save opens the tab with the problem and counts it.
        $tabs = [
            'basics' => [__('Basics'), ['target_url', 'slug', 'status', 'redirect_type', 'folder_id', 'tags']],
            'protect' => [__('Protection and schedule'), ['password', 'remove_password', 'expires_at', 'starts_at', 'max_clicks', 'fallback_url']],
            'routing' => [__('Routing'), ['store_links', 'store_mode', 'ab_variants', 'routing_rules', 'app_links', 'wa_mode', 'wa_numbers']],
            'social' => [__('Social preview'), ['custom_title', 'custom_description', 'custom_image_url', 'content_warning', 'warning_reason']],
            'note' => [__('Note'), ['comment']],
        ];
        $tabErrors = [];
        foreach ($tabs as $id => [, $fields]) {
            $tabErrors[$id] = collect($errors->keys())->filter(fn ($key) => in_array(strtok($key, '.'), $fields, true))->count();
        }
    @endphp

    <form x-data="{ submitting: false }" x-on:submit="submitting = true" method="POST" action="{{ route('links.update', $link) }}"
          class="glass mx-auto w-full max-w-4xl divide-glass rounded-2xl">
        @csrf
        @method('PUT')
        <div x-data="formTabs(@js(array_keys($tabs)), @js($tabErrors))" class="divide-glass">
        {{-- Hidden until JavaScript runs: without it every section shows, one below the other. --}}
        <div x-cloak class="flex gap-1 overflow-x-auto p-3" role="tablist" aria-label="{{ __('Parts of the link') }}"
             @keydown.arrow-right.prevent="move(1)" @keydown.arrow-left.prevent="move(-1)">
            @foreach ($tabs as $id => [$label])
                <button type="button" role="tab" id="tab-btn-{{ $id }}" aria-controls="tab-{{ $id }}" data-tab="{{ $id }}"
                        :aria-selected="(tab === '{{ $id }}').toString()" :tabindex="tab === '{{ $id }}' ? 0 : -1" @click="show('{{ $id }}')"
                        class="tab shrink-0 gap-1.5" :class="tab === '{{ $id }}' ? 'bg-slate-900/5 text-ink dark:bg-white/10' : 'text-muted hover:text-ink'">
                    {{ $label }}
                    <span x-show="dirty['{{ $id }}'] && !errors['{{ $id }}']" class="h-1.5 w-1.5 rounded-full bg-indigo-500" title="{{ __('Changed, not saved yet') }}"></span>
                    <span x-show="dirty['{{ $id }}'] && !errors['{{ $id }}']" class="sr-only">{{ __('Changed, not saved yet') }}</span>
                    @if ($tabErrors[$id] > 0)
                        <span class="rounded-full bg-rose-600 px-1.5 text-[11px] font-semibold leading-4 text-white">{{ $tabErrors[$id] }}<span class="sr-only"> {{ __('Problems in this tab: :count', ['count' => $tabErrors[$id]]) }}</span></span>
                    @endif
                </button>
            @endforeach
        </div>

        <div id="tab-basics" data-tab-panel="basics" :role="'tabpanel'" aria-labelledby="tab-btn-basics" x-show="tab === 'basics'" class="divide-glass">
        <div class="grid gap-4 p-5 md:grid-cols-3">
            <div>
                <h2 class="section-title">{{ __('Destination') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('Where the short link sends visitors.') }}</p>
            </div>
            <div class="space-y-3 md:col-span-2">
                <div x-data="urlPreview('{{ route('links.fetch-og') }}', @js($link->target_url))">
                    <label class="label" for="target_url">{{ __('Destination URL') }}</label>
                    <input id="target_url" type="url" name="target_url" value="{{ old('target_url', $link->target_url) }}" required class="input"
                           @input="schedule($event.target.value)" @paste="$nextTick(() => schedule($el.value, true))">
                    <div x-show="loading || info" x-cloak class="mt-2 rounded-xl border border-slate-500/15 px-3 py-2" aria-live="polite">
                        <p x-show="loading && !info" class="text-xs text-muted">{{ __('Looking up the page…') }}</p>
                        <p x-show="info" class="truncate text-sm font-medium text-ink" x-text="info?.title"></p>
                        <p x-show="info?.description" class="line-clamp-2 text-xs text-muted" x-text="info?.description"></p>
                    </div>
                </div>
                <p class="-mt-1 text-xs text-muted">{{ __('The QR code holds the short address. Change the destination any time: the printed code keeps working.') }}</p>
                <x-utm-builder target="target_url" />
                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="sm:col-span-2" x-data="slugField('{{ route('links.slug-check') }}', {{ $link->id }}, @js($link->slug))">
                        <label class="label" for="slug">{{ __('Slug') }}</label>
                        <div class="flex items-center gap-2">
                            <span class="shrink-0 text-sm text-muted">{{ public_host() }}/l/</span>
                            <input id="slug" type="text" name="slug" value="{{ old('slug', $link->slug) }}" pattern="[A-Za-z0-9\-]{3,48}" title="{{ __('Slug can only contain letters, numbers, and hyphens.') }}" class="input" autocomplete="off" aria-describedby="slug-check"
                                   @input.debounce.350ms="check.run($event.target.value)">
                        </div>
                        <p id="slug-check" x-show="check.state === 'ok' || check.state === 'bad'" x-cloak x-text="check.message" role="status" aria-live="polite"
                           class="mt-1 text-xs" :class="check.state === 'ok' ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-300'"></p>
                        <p id="slug-qr-note" x-data="{ changed: false }" @input.window="if ($event.target.id === 'slug') changed = $event.target.value !== @js($link->slug)" role="status" class="mt-1 text-xs" :class="changed ? 'font-medium text-amber-700 dark:text-amber-300' : 'text-muted'">{{ __('Changing the slug changes the QR code. The old printed code will stop working.') }}</p>
                    </div>
                    <div>
                        <label class="label" for="status">{{ __('Link status') }}</label>
                        <select id="status" name="status" class="input">
                            <option value="active" @selected(old('status', $link->status) === 'active') @disabled($link->status !== 'active' && (int) $link->user_id === (int) auth()->id() && \App\Models\AbuseFlag::locks('link', $link->id))>{{ __('Active') }}</option>
                            <option value="inactive" @selected(old('status', $link->status) === 'inactive')>{{ __('Inactive') }}</option>
                        </select>
                        <x-input-error :messages="$errors->get('status')" class="mt-1" />
                    </div>
                </div>
                <div x-data="{ redirect: @js($redirect) }">
                    <label class="label" for="redirect_type">{{ __('Redirect type') }}</label>
                    <select id="redirect_type" name="redirect_type" class="input sm:w-60!" x-model="redirect" aria-describedby="redirect-note">
                        <option value="302" @selected($redirect === '302')>{{ __('Normal (recommended)') }}</option>
                        <option value="301" @selected($redirect === '301')>{{ __('Permanent (search engines remember it)') }}</option>
                        <optgroup label="{{ __('Advanced') }}">
                            <option value="307" @selected($redirect === '307')>{{ __('Normal, keeps form data') }} (307)</option>
                            <option value="308" @selected($redirect === '308')>{{ __('Permanent, keeps form data') }} (308)</option>
                        </optgroup>
                    </select>
                    <p id="redirect-note" x-show="redirect === '301' || redirect === '308'" x-cloak class="mt-1 text-xs text-amber-700 dark:text-amber-300">{{ __('Browsers remember a permanent redirect: visitors who already opened the link keep going to the old address if you change it. A link with a warning, a password, a rule, a limit or a start or end time answers with a temporary redirect instead.') }}</p>
                </div>
            </div>
        </div>

        <div class="grid gap-4 p-5 md:grid-cols-3">
            <div>
                <h2 class="section-title">{{ __('Organize') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('Folder and tags only you can see.') }}</p>
            </div>
            <div class="space-y-3 md:col-span-2">
                <div>
                    <label class="label" for="folder_id">{{ __('Folder') }}</label>
                    {{-- Optional: a link may sit in no folder. Without the empty choice the form could not be saved
                         when there were no folders, and saving silently moved an unfiled link into the first one. --}}
                    <select id="folder_id" name="folder_id" class="input">
                        <option value="" @selected(blank(old('folder_id', $link->folder_id)))>{{ __('No folder') }}</option>
                        @foreach ($folders as $folder)
                            <option value="{{ $folder->id }}" @selected((int) old('folder_id', $link->folder_id) === (int) $folder->id)>{{ $folder->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-data="{ search: '' }">
                    <div class="flex items-center justify-between gap-2">
                        <span class="label">{{ __('Tags') }}</span>
                        @if (count($tags) > 12)
                            <input type="search" x-model="search" placeholder="{{ __('Filter tags') }}" aria-label="{{ __('Filter tags') }}" class="input input-dense w-40!">
                        @endif
                    </div>
                    @if (count($tags) === 0)
                        <p class="text-xs text-muted">{{ __('No tags yet.') }} <a href="{{ route('tags.index') }}" class="underline">{{ __('Create a tag') }}</a></p>
                    @else
                        <div class="flex max-h-36 flex-wrap gap-1.5 overflow-y-auto" role="group" aria-label="{{ __('Tags') }}">
                            @foreach ($tags as $tag)
                                <label class="cursor-pointer" x-show="!search || @js(mb_strtolower($tag->name)).includes(search.toLowerCase())">
                                    <input type="checkbox" name="tags[]" value="{{ $tag->id }}" class="peer sr-only" @checked(in_array((int) $tag->id, $selectedTags, true))>
                                    <span class="inline-flex rounded-full border border-slate-500/20 px-2.5 py-1 text-xs text-muted transition peer-checked:border-indigo-500/50 peer-checked:bg-indigo-500/15 peer-checked:text-indigo-700 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-500/40 dark:peer-checked:text-indigo-300">#{{ $tag->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>

        </div>

        <div id="tab-protect" data-tab-panel="protect" :role="'tabpanel'" aria-labelledby="tab-btn-protect" x-show="tab === 'protect'" class="divide-glass">
        <div class="grid gap-4 p-5 md:grid-cols-3">
            <div>
                <h2 class="section-title">{{ __('Protection') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ $link->requiresPassword() ? __('A password is set.') : __('No password set.') }} {{ $link->expires_at ? ($link->isExpired() ? __('Expired :when.', ['when' => $link->expires_at->diffForHumans()]) : __('Expires :when.', ['when' => $link->expires_at->diffForHumans()])) : '' }}</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 md:col-span-2">
                <div>
                    <label for="flinked-1" class="label">{{ __('New password') }}</label>
                    <input id="flinked-1" type="password" name="password" class="input" placeholder="{{ __('Leave blank to keep') }}" autocomplete="new-password">
                    @if ($link->requiresPassword())
                        <label class="mt-2 flex items-center gap-2 text-xs text-muted">
                            <input type="checkbox" name="remove_password" value="1" class="border-slate-400/50 text-indigo-600 focus:ring-indigo-500">
                            {{ __('Remove the current password') }}
                        </label>
                    @endif
                </div>
                <div>
                    <label for="flinked-2" class="label">{{ __('Expires at') }} <span class="font-normal text-muted">(UTC)</span></label>
                    <input id="flinked-2" type="datetime-local" name="expires_at" value="{{ old('expires_at', optional($link->expires_at)->format('Y-m-d\TH:i')) }}" class="input">
                    <x-input-error :messages="$errors->get('expires_at')" class="mt-1" />
                </div>
            </div>
        </div>

        <div class="grid gap-4 p-5 md:grid-cols-3">
            <div>
                <h2 class="section-title">{{ __('Limits and schedule') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('Start later, stop after a number of visits, and say where visitors go when the link has ended.') }}</p>
            </div>
            <div class="space-y-3 md:col-span-2">
                <div>
                    <label for="starts_at" class="label">{{ __('Starts at') }} <span class="font-normal text-muted">(UTC)</span></label>
                    <input id="starts_at" type="datetime-local" name="starts_at" value="{{ old('starts_at', optional($link->starts_at)->format('Y-m-d\TH:i')) }}" class="input">
                    <x-input-error :messages="$errors->get('starts_at')" class="mt-1" />
                    <p class="mt-1 text-xs text-muted">{{ __('Until then the link says it is not live yet.') }}</p>
                </div>
                <div>
                    <label for="max_clicks" class="label">{{ __('Stop after this many clicks') }}</label>
                    <input id="max_clicks" type="number" min="1" max="10000000" inputmode="numeric" name="max_clicks" value="{{ old('max_clicks', $link->max_clicks) }}" placeholder="{{ __('Leave empty for no limit') }}" class="input sm:w-60!">
                    <x-input-error :messages="$errors->get('max_clicks')" class="mt-1" />
                    <p class="mt-1 text-xs text-muted">{{ __('Visits by crawlers and link-preview bots are not counted.') }} {{ __(':count clicks so far.', ['count' => number_format($link->clicks)]) }}</p>
                </div>
                <div>
                    <label for="fallback_url" class="label">{{ __('When the link has ended, send visitors to') }}</label>
                    <input id="fallback_url" type="url" name="fallback_url" value="{{ old('fallback_url', $link->fallback_url) }}" placeholder="https://" class="input">
                    <x-input-error :messages="$errors->get('fallback_url')" class="mt-1" />
                    <p class="mt-1 text-xs text-muted">{{ __('Used after the expiry date or when the clicks run out. Empty shows a notice.') }}</p>
                </div>
            </div>
        </div>

        </div>

        <div id="tab-routing" data-tab-panel="routing" :role="'tabpanel'" aria-labelledby="tab-btn-routing" x-show="tab === 'routing'" class="divide-glass">
        <x-link-store-fields :link="$link" :section="true" />

        <x-link-routing-fields :link="$link" :section="true" />

        <x-link-app-fields :link="$link" :section="true" />

        <x-link-whatsapp-fields :link="$link" :section="true" />

        </div>

        <div id="tab-social" data-tab-panel="social" :role="'tabpanel'" aria-labelledby="tab-btn-social" x-show="tab === 'social'" class="divide-glass">
        <div class="grid gap-4 p-5 md:grid-cols-3">
            <div>
                <h2 class="section-title">{{ __('Social preview') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('Overrides the title, description and image shown when the link is shared.') }}</p>
            </div>
            <div class="space-y-3 md:col-span-2">
                <div>
                    <label for="flinked-3" class="label">{{ __('Title') }}</label>
                    <input id="flinked-3" type="text" name="custom_title" value="{{ old('custom_title', $link->custom_title) }}" class="input">
                </div>
                <div>
                    <label for="flinked-5" class="label">{{ __('Description') }}</label>
                    <textarea id="flinked-5" name="custom_description" rows="2" class="input">{{ old('custom_description', $link->custom_description) }}</textarea>
                </div>
                <div>
                    <label for="flinked-6" class="label">{{ __('Image URL') }}</label>
                    <input id="flinked-6" type="url" name="custom_image_url" value="{{ old('custom_image_url', $link->custom_image_url) }}" class="input" placeholder="https://">
                </div>
                <x-content-warning-fields :link="$link" />
            </div>
        </div>

        </div>

        <div id="tab-note" data-tab-panel="note" :role="'tabpanel'" aria-labelledby="tab-btn-note" x-show="tab === 'note'" class="divide-glass">
        <div class="grid gap-4 p-5 md:grid-cols-3">
            <div>
                <h2 class="section-title">{{ __('Note') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('Adds an internal note to the link\'s history.') }}</p>
            </div>
            <div class="md:col-span-2">
                <label for="flinked-4" class="sr-only">{{ __('New note') }}</label>
                <textarea id="flinked-4" name="comment" rows="2" class="input" placeholder="{{ __('Internal note') }}"></textarea>
            </div>
        </div>

        </div>
        </div>

        <div class="flex items-center justify-end gap-2 p-4">
            <a href="{{ route('links.index') }}" class="btn-ghost btn-sm">{{ __('Cancel') }}</a>
            <button type="submit" class="btn-primary btn-sm" :disabled="submitting">
                <span x-text="submitting ? @js(__('Saving…')) : @js(__('Save changes'))">{{ __('Save changes') }}</span>
            </button>
        </div>
    </form>
</x-app-layout>
