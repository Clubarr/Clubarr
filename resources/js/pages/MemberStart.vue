<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ArrowUpRight, Gamepad2, Globe, Laptop, Play, Smartphone, Tablet, Tv } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxStatus from '../components/member/MxStatus.vue';
import MxTicket from '../components/member/MxTicket.vue';
import MxOnboardingAccounts from '../components/member/MxOnboardingAccounts.vue';
import { mark, t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, guides: Array, accounts: Array, helpText: String, onboarding: Object });

const DEVICES = {
    phone_ios: [mark('iPhone'), Smartphone], phone_android: [mark('Android phone'), Smartphone], tablet: [mark('Tablet'), Tablet],
    tv: [mark('TV or streaming box'), Tv], computer: [mark('Computer'), Laptop], console: [mark('Game console'), Gamepad2], browser: [mark('Web browser'), Globe],
};
const STEPS = {
    account: [mark('Your account on the servers'), mark('Each server needs your account before you can watch.')],
    device: [mark('Where you will watch'), mark('Pick the device you want to start on. You can change it later.')],
    app: [mark('Get the app'), mark('Install the app for your server on that device.')],
    signin: [mark('Sign in'), mark('Sign in to the app with the details below.')],
    watch: [mark('Start watching'), mark('Open your server and pick something to watch.')],
};
const LINKS = { app_store: mark('App Store'), play_store: mark('Google Play'), downloads: mark('Apps for :type'), browser: mark('Open in the browser') };

const o = computed(() => props.onboarding);
const step = key => o.value.steps.find(s => s.key === key);
const busy = ref(false);
const failed = ref(false);

function save(data) {
    busy.value = true;
    failed.value = false;
    router.post(o.value.save, data, { preserveScroll: true, preserveState: true, onError: () => { failed.value = true; }, onFinish: () => { busy.value = false; } });
}
const tick = key => save({ done: [key] });
const deviceName = computed(() => (o.value.device ? t(DEVICES[o.value.device][0]) : ''));
</script>

<template>
    <AppShell :title="t('Get started')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text">
                <h1>{{ o.complete ? t('You are all set') : t('Get started') }}</h1>
                <p>{{ o.complete ? t('Your servers are ready. Enjoy watching.') : t('A few steps from your invitation to your first film. You can stop and come back at any time.') }}</p>
            </div>
            <div class="mx-head-actions"><Link class="mx-btn" :href="urls.home">{{ o.complete ? t('Go to Home') : t('Finish later') }}</Link></div>
        </header>

        <MxOnboardingAccounts :accounts="o.accounts" :access-url="urls.access" />
        <div class="mx-meter" role="group" :aria-label="t('Progress')">
            <div class="mx-meter-track" role="progressbar" :aria-valuenow="o.percent" aria-valuemin="0" aria-valuemax="100" :aria-label="t(':percent% done', { percent: o.percent })">
                <span :style="{ width: `${o.percent}%` }" />
            </div>
            <span class="mx-muted mx-small">{{ t(':percent% done', { percent: o.percent }) }}</span>
        </div>

        <MxNotice v-if="failed" tone="fail" :title="t('Your progress was not saved. Try again.')" />

        <MxTicket v-if="o.complete" :title="t('Ready to watch')" :stub="o.accounts.filter(a => a.ready).length" :stub-label="t('ready')">
            <p>{{ t('Open a server to start watching.') }}</p>
            <template #actions>
                <a v-for="account in o.accounts.filter(a => a.watchUrl)" :key="account.id" class="mx-btn mx-btn-small" :href="account.watchUrl" target="_blank" rel="noopener noreferrer">
                    <Play :size="16" aria-hidden="true" />{{ t('Watch on :server', { server: account.name }) }}
                </a>
            </template>
        </MxTicket>

        <ol class="mx-steps">
            <li v-for="s in o.steps" :key="s.key" class="mx-step" :class="[`is-${s.state}`, `step-${s.key}`]" :aria-current="s.state === 'current' ? 'step' : undefined">
                <div class="start-step">
                    <div class="start-step-head">
                        <h2>{{ t(STEPS[s.key][0]) }}</h2>
                        <MxStatus v-if="s.state === 'done'" status="ok" :label="t('Done')" />
                    </div>
                    <p class="mx-muted">{{ t(STEPS[s.key][1]) }}</p>

                    <!-- 1. Accounts -->
                    <ul v-if="s.key === 'account'" class="mx-list">
                        <li v-for="account in o.accounts" :key="account.id">
                            <div class="mx-list-main">
                                <strong>{{ account.name }}</strong>
                                <span class="mx-muted mx-small">{{ account.type }}</span>
                            </div>
                            <MxStatus v-if="account.ready" status="active" :label="t('Ready')" />
                            <a v-else-if="account.claimUrl" class="mx-btn mx-btn-primary mx-btn-small" :href="account.claimUrl" target="_blank" rel="noopener noreferrer">{{ t('Choose your username and password') }}<ArrowUpRight :size="16" aria-hidden="true" /></a>
                            <a v-else-if="account.setup === 'pending' && account.kind === 'plex'" class="mx-btn mx-btn-primary mx-btn-small" href="https://app.plex.tv/desktop/#!/settings/friends" target="_blank" rel="noopener noreferrer">{{ t('Accept the invitation in Plex') }}<ArrowUpRight :size="16" aria-hidden="true" /></a>
                            <Link v-else-if="account.setup === 'pending' && account.kind === 'silo'" class="mx-btn mx-btn-small" :href="urls.access">{{ t('Finish setup') }}</Link>
                            <MxStatus v-else-if="account.setup === 'unavailable'" status="inactive" :label="t('Unavailable')" />
                            <MxStatus v-else status="waiting" :label="t('The club is setting it up')" />
                        </li>
                        <li v-if="!o.accounts.length"><span class="mx-muted">{{ t('No server accounts yet. Open your invitation link to get one.') }}</span></li>
                    </ul>

                    <!-- 2. Device -->
                    <div v-else-if="s.key === 'device'" class="mx-choice" role="group" :aria-label="t('Where you will watch')">
                        <button v-for="device in o.devices" :key="device" type="button" :aria-pressed="o.device === device ? 'true' : 'false'" :disabled="busy" @click="save({ device })">
                            <component :is="DEVICES[device][1]" :size="22" aria-hidden="true" />{{ t(DEVICES[device][0]) }}
                        </button>
                    </div>

                    <!-- 3. App -->
                    <template v-else-if="s.key === 'app'">
                        <p v-if="!o.device" class="mx-small">{{ t('Choose a device first.') }}</p>
                        <template v-else>
                            <div v-for="account in o.accounts.filter(a => a.setup !== 'unavailable')" :key="account.id" class="start-guide">
                                <h3>{{ t(':type on :device', { type: account.type, device: deviceName }) }}</h3>
                                <p v-if="['tv', 'console'].includes(o.device) && account.kind !== 'silo'" class="mx-small">{{ t('Search for “:app” in the app store on your :device.', { app: account.type, device: deviceName.toLowerCase() }) }}</p>
                                <p v-if="account.kind === 'silo' || o.device === 'browser'" class="mx-small">{{ t('Nothing to install: :server works in the browser.', { server: account.name }) }}</p>
                                <div class="start-links">
                                    <a v-for="link in account.guide?.links ?? []" :key="link.url" class="mx-btn mx-btn-small" :href="link.url" target="_blank" rel="noopener noreferrer">
                                        {{ t(LINKS[link.kind], { type: account.type }) }}<ArrowUpRight :size="16" aria-hidden="true" />
                                    </a>
                                </div>
                            </div>
                            <button v-if="s.state !== 'done'" type="button" class="mx-btn mx-btn-primary" :disabled="busy" @click="tick('app')">{{ t('The app is installed') }}</button>
                        </template>
                    </template>

                    <!-- 4. Sign in -->
                    <template v-else-if="s.key === 'signin'">
                        <dl v-for="account in o.accounts.filter(a => a.setup !== 'unavailable')" :key="account.id" class="mx-facts start-signin">
                            <div><dt>{{ t('Server') }}</dt><dd>{{ account.name }}</dd></div>
                            <div v-if="account.kind === 'plex'" style="grid-column: span 2"><dt>{{ t('Sign in with') }}</dt><dd>{{ t('Your Plex account') }}</dd></div>
                            <template v-else>
                                <div v-if="account.address"><dt>{{ t('Server address') }}</dt><dd class="start-address">{{ account.address }}</dd></div>
                                <div v-if="account.username"><dt>{{ t('Username') }}</dt><dd>{{ account.username }}</dd></div>
                                <div><dt>{{ t('Password') }}</dt><dd>{{ t('The one you chose') }}</dd></div>
                            </template>
                        </dl>
                        <button v-if="s.state !== 'done'" type="button" class="mx-btn mx-btn-primary" :disabled="busy" @click="tick('signin')">{{ t('I am signed in') }}</button>
                    </template>

                    <!-- 5. Watch -->
                    <template v-else-if="s.key === 'watch'">
                        <div class="start-links">
                            <a v-for="account in o.accounts.filter(a => a.watchUrl)" :key="account.id" class="mx-btn mx-btn-small" :href="account.watchUrl" target="_blank" rel="noopener noreferrer" @click="s.state !== 'done' && tick('watch')">
                                <Play :size="16" aria-hidden="true" />{{ t('Watch on :server', { server: account.name }) }}
                            </a>
                        </div>
                        <button v-if="s.state !== 'done'" type="button" class="mx-btn" :disabled="busy" @click="tick('watch')">{{ t('I have started watching') }}</button>
                    </template>
                </div>
            </li>
        </ol>

        <section v-if="guides.length" class="mx-section" aria-labelledby="start-club">
            <h2 id="start-club">{{ t('From your club') }}</h2>
            <article v-for="guide in guides" :key="guide.id" class="mx-card start-club">
                <h3>{{ guide.title }}</h3>
                <p v-if="guide.server" class="mx-muted mx-small">{{ guide.server }}</p>
                <div class="start-html" v-html="guide.html"></div>
                <div v-if="guide.buttonUrl && guide.buttonLabel"><a class="mx-btn mx-btn-small" :href="guide.buttonUrl" target="_blank" rel="noopener noreferrer">{{ guide.buttonLabel }}<ArrowUpRight :size="16" aria-hidden="true" /></a></div>
            </article>
        </section>

        <section v-if="helpText" class="mx-card mx-card-flat" aria-labelledby="start-help">
            <h2 id="start-help">{{ t('Good to know') }}</h2>
            <p class="start-pre">{{ helpText }}</p>
            <div><Link class="mx-btn mx-btn-small" :href="urls.help">{{ t('Get help') }}</Link></div>
        </section>
    </AppShell>
</template>

<style scoped>
.start-step { display: grid; gap: .7rem; min-width: 0; padding-top: .2rem; }
.start-step-head { display: flex; align-items: center; gap: .75rem; flex-wrap: wrap; }
/* A finished step folds away, except the device: that one can still be changed. */
.mx-step.is-done:not(.step-device) .start-step > :not(.start-step-head):not(p) { display: none; }
.start-guide { display: grid; gap: .45rem; padding: .9rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); background: var(--mx-surface); }
.start-links { display: flex; gap: .5rem; flex-wrap: wrap; }
.start-signin { padding: .9rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); background: var(--mx-surface); }
.start-address { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .875rem; }
.start-club { display: grid; gap: .6rem; }
.start-html :deep(a) { color: var(--mx-accent-text); text-decoration: underline; }
.start-pre { white-space: pre-wrap; overflow-wrap: anywhere; }
.start-step .mx-list li { flex-wrap: wrap; min-width: 0; overflow-wrap: anywhere; }
.start-step .mx-list .mx-btn { max-width: 100%; white-space: normal; }
.start-address { overflow-wrap: anywhere; }
@media (max-width: 520px) { .mx-step { grid-template-columns: 1.8rem minmax(0, 1fr); gap: .55rem; } .mx-step::before { width: 1.8rem; height: 1.8rem; } .mx-step::after { left: calc(.9rem - 1px); top: 1.8rem; } }
</style>
