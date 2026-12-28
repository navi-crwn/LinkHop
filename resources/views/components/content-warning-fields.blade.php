@props(['link' => null, 'model' => false, 'prefix' => 'link-warning'])
@php
    // What a moderator set is the least this link can have; an admin on a member's link chooses freely.
    $least = $link && (int) $link->user_id === (int) auth()->id() ? \App\Support\LinkModeration::markLevel($link->id) : 'none';
@endphp
<div class="space-y-3">
    <div>
        <label for="{{ $prefix }}" class="label">{{ __('Content warning') }}</label>
        <select id="{{ $prefix }}" name="content_warning" class="input" @if($model) x-model="formData.content_warning" @endif>
            @foreach(['none' => 'None', 'sensitive' => 'Sensitive content', 'adult' => 'Adult 18+'] as $value => $label)
                <option value="{{ $value }}" @selected(old('content_warning', $link?->content_warning ?? 'none') === $value) @disabled(\App\Support\LinkModeration::isLower($value, $least))>{{ __($label) }}</option>
            @endforeach
        </select>
        @if ($least !== 'none')
            <p class="mt-1 text-xs text-muted">{{ __('A moderator set this content warning. You can choose a stronger one, not a weaker one.') }}</p>
        @endif
    </div>
    <div>
        <label for="{{ $prefix }}-reason" class="label">{{ __('Reason (optional)') }}</label>
        <input id="{{ $prefix }}-reason" name="warning_reason" maxlength="255" class="input" value="{{ old('warning_reason', $link?->warning_reason) }}" @if($model) x-model="formData.warning_reason" @endif>
    </div>
</div>
