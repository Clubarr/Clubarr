{{-- My page → Settings: Discord. (The weekly mail and deleting the account are the actions below.) --}}
@if ($discord)
    <x-filament::section :heading="__('Discord')" :compact="true">
        @if ($member->discord_id)
            <div class="cb-split">
                <span>{{ __('Linked as :name.', ['name' => $member->discord_username]) }}</span>
                <form method="POST" action="{{ route('filament.app.discord.disconnect') }}">@csrf<x-filament::button type="submit" color="gray" size="sm">{{ __('Unlink') }}</x-filament::button></form>
            </div>
        @else
            <div class="cb-split">
                <span class="cb-soft">{{ __('Link your Discord account to get the members\' role on our Discord, and our messages there.') }}</span>
                <x-filament::button tag="a" :href="route('filament.app.discord.connect')" size="sm">{{ __('Link Discord') }}</x-filament::button>
            </div>
        @endif
    </x-filament::section>
@endif
@if ($push)
    {{-- Push on this device: the browser asks first; only the endpoint goes to Clubarr. --}}
    <x-filament::section :heading="__('Notifications on this device')" :compact="true">
        <div x-data="clubarrPush(@js($pushKey), @js(route('filament.app.push.subscribe')), @js(route('filament.app.push.unsubscribe')))" x-init="init()"
             class="cb-split">
            <span class="cb-soft" x-text="text"></span>
            <x-filament::button size="sm" x-show="state === 'off'" x-on:click="turnOn()" x-cloak>{{ __('Turn on') }}</x-filament::button>
            <x-filament::button size="sm" color="gray" x-show="state === 'on'" x-on:click="turnOff()" x-cloak>{{ __('Turn off') }}</x-filament::button>
        </div>
    </x-filament::section>
    <script>
        window.clubarrPush = (key, onUrl, offUrl) => ({
            state: 'checking', text: '',
            texts: {
                off: @js(__('Get our messages as notifications on this phone or browser.')),
                on: @js(__('This device gets our messages as notifications.')),
                blocked: @js(__('Notifications are blocked for this site in the browser\'s settings.')),
                unsupported: @js(__('This browser can\'t get notifications. On an iPhone, add Clubarr to the home screen first and open it from there.')),
            },
            async init() {
                if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) { return this.set('unsupported'); }
                if (Notification.permission === 'denied') { return this.set('blocked'); }
                const reg = await navigator.serviceWorker.register('/sw.js');
                const sub = await reg.pushManager.getSubscription();
                this.set(sub ? 'on' : 'off');
            },
            set(state) { this.state = state; this.text = this.texts[state] || ''; },
            post(url, endpoint) {
                return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) }, body: JSON.stringify({ endpoint }) });
            },
            async turnOn() {
                if (await Notification.requestPermission() !== 'granted') { return this.set('blocked'); }
                const reg = await navigator.serviceWorker.ready;
                const raw = atob(key.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - key.length % 4) % 4));
                const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: Uint8Array.from(raw, c => c.charCodeAt(0)) });
                const response = await this.post(onUrl, sub.endpoint);
                if (response.ok) { this.set('on'); } else { await sub.unsubscribe(); this.set('unsupported'); }
            },
            async turnOff() {
                const reg = await navigator.serviceWorker.ready;
                const sub = await reg.pushManager.getSubscription();
                if (sub) { await this.post(offUrl, sub.endpoint); await sub.unsubscribe(); }
                this.set('off');
            },
        });
    </script>
@endif
