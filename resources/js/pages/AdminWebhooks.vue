<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { Copy, KeyRound, Pencil, RefreshCw, Send, Trash2, Webhook } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import ConfirmDialog from '../components/admin/ConfirmDialog.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import StatusBadge from '../components/admin/StatusBadge.vue';
import { dateTime } from '../support/format.js';
import { mark, t } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, endpoints: Array, deliveries: Array, events: Array, createUrl: String, docs: String });
const page = usePage();
const STATUS = { delivered: ['ok', mark('Delivered')], pending: ['info', mark('Waiting')], failed: ['fail', mark('Failed')] };

const secret = ref('');
const copied = ref('');
watch(() => page.flash?.newWebhookSecret, value => { if (value) { secret.value = value; copied.value = ''; } }, { immediate: true });
async function copy() {
    try { await navigator.clipboard.writeText(secret.value); copied.value = t('Copied.'); } catch { copied.value = t('Select the secret and copy it manually.'); }
}

const editing = ref(null);
const form = useForm({ name: '', url: '', events: ['*'], enabled: true });
const all = computed({
    get: () => form.events.includes('*'),
    set: on => { form.events = on ? ['*'] : []; },
});
function edit(endpoint) {
    editing.value = endpoint;
    form.defaults({ name: endpoint.name, url: endpoint.url, events: [...endpoint.events], enabled: endpoint.enabled }).reset();
    form.clearErrors();
}
function cancel() {
    editing.value = null;
    form.defaults({ name: '', url: '', events: ['*'], enabled: true }).reset();
}
function submit() {
    const done = { preserveScroll: true, onSuccess: cancel };
    if (editing.value) form.put(editing.value.updateUrl, done);
    else form.post(props.createUrl, done);
}

const act = url => router.post(url, {}, { preserveScroll: true });
const rotating = ref(null);
const removing = ref(null);
const rotate = () => { act(rotating.value.secretUrl); rotating.value = null; };
const remove = () => { router.delete(removing.value.removeUrl, { preserveScroll: true }); removing.value = null; };
const eventLabel = e => (e.events.includes('*') ? t('All events') : e.events.map(k => props.events.find(x => x.key === k)?.label ?? k).join(', '));
const pretty = payload => (typeof payload === 'string' ? payload : JSON.stringify(payload, null, 2));
</script>

<template>
    <AppShell :title="t('Webhooks')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('System')" :title="t('Webhooks')" :description="t('Send signed messages to other programs when something happens in Clubarr.')">
                <a v-if="docs" class="cx-btn" :href="docs" target="_blank" rel="noopener noreferrer">{{ t('Documentation') }}</a>
            </PageHeader>
            <Notice />

            <section v-if="secret" class="cx-notice is-warn" style="display: grid" :aria-label="t('Webhook secret')" aria-live="polite">
                <strong><KeyRound :size="16" aria-hidden="true" /> {{ t('Webhook secret') }}</strong>
                <p>{{ t('Copy it now. It is shown once and cannot be shown again.') }}</p>
                <code style="display: block; overflow-wrap: anywhere; user-select: all">{{ secret }}</code>
                <div class="cx-actions">
                    <button type="button" class="cx-btn is-sm" @click="copy"><Copy :size="14" aria-hidden="true" /> {{ t('Copy secret') }}</button>
                    <button type="button" class="cx-btn is-sm" @click="secret = ''">{{ t('Hide secret') }}</button>
                    <span v-if="copied" role="status">{{ copied }}</span>
                </div>
            </section>

            <Panel :title="editing ? t('Edit :name', { name: editing.name }) : t('Add a webhook')" :icon="Webhook">
                <form class="cx-form-grid" @submit.prevent="submit">
                    <label class="cx-field">{{ t('Name') }}<input v-model.trim="form.name" maxlength="80" required><small v-if="form.errors.name" class="cx-error" role="alert">{{ form.errors.name }}</small></label>
                    <label class="cx-field">{{ t('Address (URL)') }}<input v-model.trim="form.url" type="url" maxlength="500" required placeholder="https://example.com/hook"><small v-if="form.errors.url" class="cx-error" role="alert">{{ form.errors.url }}</small></label>
                    <fieldset class="cx-field" style="border: 0; padding: 0; margin: 0; grid-column: 1 / -1">
                        <legend>{{ t('Events') }}</legend>
                        <label class="cx-check"><input v-model="all" type="checkbox"> {{ t('All events') }}</label>
                        <div v-if="!all" class="cx-form-grid">
                            <label v-for="e in events" :key="e.key" class="cx-check"><input v-model="form.events" type="checkbox" :value="e.key"> {{ e.label }}</label>
                        </div>
                        <small v-if="form.errors.events" class="cx-error" role="alert">{{ form.errors.events }}</small>
                    </fieldset>
                    <label v-if="editing" class="cx-check"><input v-model="form.enabled" type="checkbox"> {{ t('Turned on') }}</label>
                    <div class="cx-actions">
                        <button class="cx-btn is-primary" :disabled="form.processing || !form.events.length">{{ editing ? t('Save webhook') : t('Add webhook') }}</button>
                        <button v-if="editing" type="button" class="cx-btn" @click="cancel">{{ t('Cancel') }}</button>
                    </div>
                </form>
            </Panel>

            <Panel :title="t('Endpoints')" :icon="Webhook" flush>
                <ul v-if="endpoints.length" class="cx-list">
                    <li v-for="e in endpoints" :key="e.id" style="flex-wrap: wrap; align-items: flex-start">
                        <div class="cx-list-main">
                            <strong>{{ e.name }}</strong>
                            <span class="cx-mono" style="overflow-wrap: anywhere">{{ e.url }}</span>
                            <small>{{ eventLabel(e) }}</small>
                            <span class="cx-chips">
                                <StatusBadge :status="e.enabled ? 'ok' : 'off'" :label="e.enabled ? t('On') : t('Off')" />
                                <StatusBadge v-if="e.failed" status="fail" :label="t(':count failed deliveries', { count: e.failed })" />
                            </span>
                        </div>
                        <div class="cx-actions">
                            <button type="button" class="cx-btn is-sm" @click="edit(e)"><Pencil :size="14" aria-hidden="true" /> {{ t('Edit') }}<span class="sr-only"> {{ e.name }}</span></button>
                            <button type="button" class="cx-btn is-sm" @click="act(e.testUrl)"><Send :size="14" aria-hidden="true" /> {{ t('Send test') }}<span class="sr-only"> {{ e.name }}</span></button>
                            <button type="button" class="cx-btn is-sm" @click="rotating = e"><KeyRound :size="14" aria-hidden="true" /> {{ t('New secret') }}<span class="sr-only"> {{ e.name }}</span></button>
                            <button type="button" class="cx-btn is-sm is-danger" @click="removing = e"><Trash2 :size="14" aria-hidden="true" /> {{ t('Delete') }}<span class="sr-only"> {{ e.name }}</span></button>
                        </div>
                    </li>
                </ul>
                <EmptyState v-else :icon="Webhook" :title="t('No webhooks yet')" :text="t('Add one above to get signed messages when members, requests or other events happen.')" />
            </Panel>

            <Panel :title="t('Checking the signature')" :icon="KeyRound">
                <p>{{ t('Every message carries the header X-Clubarr-Signature with the value:') }} <code>sha256=</code> + HMAC-SHA256(secret, <code>X-Clubarr-Timestamp</code> + "." + body). {{ t('Compute it yourself and compare before you trust the message. Reject old timestamps to stop replays.') }}</p>
            </Panel>

            <Panel :title="t('Delivery history')" :description="t('The latest 100 deliveries.')" :icon="RefreshCw" flush>
                <div v-if="deliveries.length" class="cx-table-wrap">
                    <table>
                        <thead><tr><th scope="col">{{ t('When') }}</th><th scope="col">{{ t('Endpoint') }}</th><th scope="col">{{ t('Event') }}</th><th scope="col">{{ t('Status') }}</th><th scope="col" class="is-num">{{ t('Tries') }}</th><th scope="col">{{ t('Details') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="d in deliveries" :key="d.id">
                                <td>{{ dateTime(d.at) }}</td>
                                <td>{{ d.endpoint }}</td>
                                <td class="cx-mono">{{ d.event }}</td>
                                <td>
                                    <StatusBadge :status="STATUS[d.status]?.[0] ?? 'off'" :label="t(STATUS[d.status]?.[1] ?? d.status)" />
                                    <small v-if="d.code"> HTTP {{ d.code }}</small>
                                    <small v-if="d.error" class="cx-error" style="display: block">{{ d.error }}</small>
                                    <small v-if="d.next && d.status === 'pending'" style="display: block">{{ t('Next try: :time', { time: dateTime(d.next) }) }}</small>
                                </td>
                                <td class="is-num">{{ d.attempts }}</td>
                                <td>
                                    <details><summary>{{ t('Payload') }}<span class="sr-only"> {{ d.event }}</span></summary><pre class="cx-mono" style="max-width: 28rem; overflow: auto; white-space: pre-wrap">{{ pretty(d.payload) }}</pre></details>
                                    <button v-if="d.status === 'failed'" type="button" class="cx-btn is-sm" @click="act(d.retryUrl)"><RefreshCw :size="14" aria-hidden="true" /> {{ t('Retry') }}<span class="sr-only"> {{ d.event }}</span></button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="Send" :title="t('Nothing sent yet')" />
            </Panel>
        </div>
        <ConfirmDialog :open="!!rotating" :title="t('Make a new secret?')" :confirm-label="t('New secret')" :cancel-label="t('Cancel')" @close="rotating = null" @confirm="rotate">
            <p>{{ t('The old secret stops working at once. Update the receiving program with the new one.') }}</p>
        </ConfirmDialog>
        <ConfirmDialog :open="!!removing" :title="t('Delete this webhook?')" :confirm-label="t('Delete')" :cancel-label="t('Cancel')" danger @close="removing = null" @confirm="remove">
            <p>{{ t('Nothing more is sent to it. Its delivery history is removed too.') }}</p>
        </ConfirmDialog>
    </AppShell>
</template>
