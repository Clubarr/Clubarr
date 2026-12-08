<script setup>
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Panel from './Panel.vue';
import StatusBadge from './StatusBadge.vue';
import { dateTime } from '../../support/format.js';

const props = defineProps({ settings: { type: Array, required: true }, history: { type: Array, default: () => [] } });
const provider = ref(props.settings[0]?.provider ?? '');
const selected = computed(() => props.settings.find(item => item.provider === provider.value));
const mode = ref(selected.value?.mode ?? 'environment');
const token = ref('');
const busy = ref(false);
const errors = ref({});
const showToken = ref(false);
watch(selected, entry => {
    mode.value = entry?.mode ?? 'environment';
    token.value = '';
    errors.value = {};
    showToken.value = false;
});
function generate() {
    const bytes = globalThis.crypto.getRandomValues(new Uint8Array(32));
    token.value = Array.from(bytes, value => value.toString(16).padStart(2, '0')).join('');
    showToken.value = true;
}
function save() {
    if (!selected.value || busy.value) return;
    errors.value = {};
    router.post(selected.value.save_url, { mode: mode.value, token: mode.value === 'managed' ? token.value : null }, {
        preserveScroll: true,
        onStart: () => { busy.value = true; },
        onError: value => { errors.value = value; },
        onFinish: () => { busy.value = false; token.value = ''; showToken.value = false; },
    });
}
</script>

<template>
    <div class="cx-inbound">
        <Panel title="Inbound webhooks" description="Receive notifications from Seerr, Sonarr and Radarr.">
            <div class="cx-inbound-grid">
                <button v-for="entry in settings" :key="entry.provider" type="button" class="cx-stat" :aria-pressed="provider === entry.provider" :disabled="busy" @click="provider = entry.provider">
                    <strong>{{ entry.provider }}</strong>
                    <StatusBadge :status="entry.enabled ? 'ok' : 'off'" :label="entry.enabled ? 'Enabled' : 'Disabled'" />
                    <span class="cx-hint">{{ entry.mode }}</span>
                </button>
            </div>
            <form v-if="selected" class="cx-inbound-form" @submit.prevent="save">
                <label class="cx-field">Webhook endpoint<input :value="selected.endpoint" readonly type="text" @focus="$event.target.select()"></label>
                <label class="cx-field">Configuration source
                    <select v-model="mode" :disabled="busy"><option value="environment">Use Unraid / environment secret</option><option value="managed">Manage in Clubarr</option><option value="disabled">Disable receiver</option></select>
                </label>
                <template v-if="mode === 'managed'">
                    <label class="cx-field">New webhook secret
                        <input v-model="token" :type="showToken ? 'text' : 'password'" autocomplete="new-password" spellcheck="false" minlength="32" maxlength="128" required :disabled="busy">
                    </label>
                    <div class="cx-actions">
                        <button class="cx-btn" type="button" :disabled="busy" @click="generate">Generate secret</button>
                        <button class="cx-btn" type="button" :disabled="busy" @click="showToken = !showToken">{{ showToken ? 'Hide' : 'Show' }}</button>
                    </div>
                    <p class="cx-hint">Copy the new secret before saving and configure the sender's Authorization header as Bearer followed by the secret. Existing managed secrets cannot be retrieved. Saving replaces the previous secret immediately.</p>
                </template>
                <p v-else class="cx-hint">{{ mode === 'disabled' ? 'Disable this receiver even when an environment secret exists.' : 'Use the existing environment variable. The managed secret will be cleared.' }}</p>
                <ul v-if="Object.keys(errors).length" class="errors" role="alert"><li v-for="(error, key) in errors" :key="key">{{ error }}</li></ul>
                <button class="button primary" :disabled="busy">{{ busy ? 'Saving…' : 'Save webhook' }}</button>
            </form>
            <details class="cx-inbound-help">
                <summary>Sender setup and security</summary>
                <p class="cx-hint">Use HTTPS, POST and JSON. In Seerr use Settings → Notifications → Webhook; in Sonarr/Radarr use Settings → Connect → Webhook. Set the endpoint above and the Authorization header. Enable only supported notifications. Polling remains enabled. Test and duplicate notifications do not enter the processed history.</p>
                <a class="text-link" href="https://github.com/Lolles1911/Clubarr-next/blob/main/docs/inbound-webhooks.md" target="_blank" rel="noopener noreferrer">Setup documentation</a>
            </details>
        </Panel>
        <Panel title="Recent processed notifications" description="Latest 30 recorded events from the existing audit log. Not a complete delivery log.">
            <p v-if="!history.length" class="cx-hint">No processed notifications yet.</p>
            <div v-for="entry in history" :key="entry.id" class="cx-inbound-event">
                <div><strong>{{ entry.provider }} · {{ entry.event }}</strong><p v-if="entry.title_id !== null" class="cx-hint">Title ID {{ entry.title_id }}</p></div>
                <span class="cx-hint">{{ dateTime(entry.at) }}</span>
            </div>
        </Panel>
    </div>
</template>

<style scoped>
.cx-inbound { display: grid; gap: .85rem; min-width: 0; }
.cx-inbound-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; }
.cx-inbound-grid .cx-stat { text-align: start; padding: .6rem; cursor: pointer; min-width: 0; overflow-wrap: anywhere; }
.cx-inbound-grid .cx-stat[aria-pressed=true] { outline: 2px solid var(--cx-accent); outline-offset: -2px; }
.cx-inbound-grid :deep(.cx-status) { max-width: 100%; white-space: normal; padding-inline: .3rem; }
.cx-inbound-form { display: grid; gap: .75rem; margin-top: 1rem; min-width: 0; }
.cx-inbound-form input, .cx-inbound-form select { width: 100%; min-width: 0; max-width: 100%; }
.cx-inbound-form > button { justify-self: start; }
.cx-inbound-help { margin-top: 1rem; }
.cx-inbound-help summary { cursor: pointer; }
.cx-inbound-event { display: flex; justify-content: space-between; flex-wrap: wrap; gap: .4rem; padding-block: .6rem; border-bottom: 1px solid var(--cx-line); overflow-wrap: anywhere; }
.cx-inbound-event:last-child { border-bottom: 0; }
@media (max-width: 390px) { .cx-inbound-grid { grid-template-columns: minmax(0, 1fr); } }
</style>
