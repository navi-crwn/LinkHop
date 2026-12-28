{{-- Cloudflare Turnstile for a form whose x-data includes turnstileForm(siteKey).
     size: normal (300x65), flexible (full width, min 300) or compact. --}}
@props(['size' => 'normal'])
@if (\App\Services\TurnstileService::missing())
    <p {{ $attributes->merge(['class' => 'text-sm text-rose-700 dark:text-rose-200']) }} role="alert">{{ \App\Services\TurnstileService::message() }}</p>
@elseif (\App\Services\TurnstileService::siteKey())
    @once
        <script nonce="{{ Vite::cspNonce() }}" id="turnstile-script" src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit" async defer></script>
    @endonce
    <div {{ $attributes }}>
        <div x-ref="captcha" data-size="{{ $size }}"></div>
        <p x-cloak x-show="status === 'error'" class="mt-2 text-sm text-red-500" role="alert">
            {{ __('Security check could not load.') }}
            <button type="button" data-ctl="link" class="font-semibold underline" @click="retry()">{{ __('Try again') }}</button>
        </p>
        <x-input-error :messages="$errors->get('turnstile')" class="mt-2" />
        <input type="hidden" name="cf-turnstile-response" :value="token">
    </div>
@endif
