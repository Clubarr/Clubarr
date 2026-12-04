<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { Clock3, Gauge, ListChecks, Server, ShieldCheck } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, servers: Array, groups: Array, member: Object,
    options: Object, preview: Boolean, decisions: Array, saveUrl: String, previewUrl: String, waitingUrl: String, templateUrl: String,
});
const page = usePage();
const optionsForm = useForm({ ...props.options });
watch(() => props.options, values => optionsForm.defaults(values).reset());
const rule = useForm({ days: '', warning: '', activity: '' });
const action = useForm({ account: null, days: 14, exempt: false });
const groupForm = useForm({ exempt: false });
const ruleDialog = ref(null);
const graceDialog = ref(null);
const selected = ref(null);
const graceTarget = ref(null);
const date = value => value ? new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(typeof value === 'number' ? value * 1000 : value)) : '—';
const activity = { any: 'Media or Clubarr activity', playback: 'Playback only', portal: 'Clubarr logins and visits' };
const queueStatus = { disabled: 'Server disabled', offline: 'Waiting for server', no_template: 'Not on the invitation', full: 'All places taken or held', open: 'Places available' };
const outcomes = {
    unverified: ['Waiting for data', 'Could not verify activity on a linked media account.'],
    protected: ['Protected', 'A member, group or grace-period exception applies.'],
    warned: ['Notice sent', 'The warning period is still running.'],
    warn: ['Would warn', 'The member has reached the warning period.'],
    pause: ['Eligible to pause', 'The inactivity and warning periods have both ended.'],
};

function openRules(server) {
    selected.value = server;
    rule.clearErrors();
    rule.days = server.rules.days ?? '';
    rule.warning = server.rules.warning ?? '';
    rule.activity = server.rules.activity ?? '';
    ruleDialog.value.showModal();
}
function openGrace(target) {
    graceTarget.value = target;
    action.clearErrors();
    action.account = target.account ?? null;
    action.days = target.graceUntil ? Math.max(1, Math.ceil((new Date(target.graceUntil).getTime() - Date.now()) / 86400000)) : 14;
    action.exempt = target.exempt ?? false;
    graceDialog.value.showModal();
}
function setGroup(group, event) {
    groupForm.exempt = event.target.checked;
    groupForm.post(group.url, { preserveScroll: true, onError: () => { event.target.checked = group.exempt; } });
}
function pause(entry) {
    if (!window.confirm(`Pause access for ${entry.name}?`)) return;
    action.transform(() => ({ account: entry.account })).post(entry.pauseUrl, { preserveScroll: true, onFinish: () => action.transform(data => data) });
}
</script>

<template>
    <AppShell title="Automation" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="page-header">
            <h1>Automation</h1>
            <div class="row-actions">
                <Link class="button secondary" :href="waitingUrl">Waiting list</Link>
                <Link class="button primary" :href="previewUrl"><ListChecks :size="17" /> {{ preview ? 'Refresh preview' : 'Preview inactivity decisions' }}</Link>
            </div>
        </header>
        <p v-if="page.flash.notice" class="surface section" role="status">{{ page.flash.notice }}</p>
        <p v-if="action.hasErrors && !graceDialog?.open" class="errors" role="alert">{{ Object.values(action.errors)[0] }}</p>
        <section v-if="member" class="surface section section-heading member-exception">
            <div><h2>{{ member.name }}</h2><p class="muted">{{ member.exempt ? 'Exempt from inactivity' : (member.graceUntil ? 'Extra time until ' + date(member.graceUntil) : 'Uses the configured inactivity rules') }}</p></div>
            <button type="button" class="button secondary" @click="openGrace(member)">Edit exception</button>
        </section>

        <section class="surface section" aria-labelledby="seat-heading">
            <div class="section-heading">
                <h2 id="seat-heading"><Server :size="19" /> Server places</h2>
                <Link class="text-link" :href="templateUrl">Invitation for the waiting list</Link>
            </div>
            <p v-if="!servers.length" class="muted">Add a media server to configure its rules.</p>
            <div v-else class="server-places">
                <article v-for="server in servers" :key="server.id" class="server-place">
                    <header><div><h3>{{ server.name }}</h3><span class="muted">{{ server.type }}</span></div><span class="pill" :class="{ good: server.status === 'open', caution: server.status === 'offline' }">{{ queueStatus[server.status] }}</span></header>
                    <dl>
                        <div><dt>In use</dt><dd>{{ server.taken }}<small v-if="server.capacity !== null"> / {{ server.capacity }}</small></dd></div>
                        <div><dt>Reserved</dt><dd>{{ server.held }}</dd></div>
                        <div><dt>Waiting</dt><dd>{{ server.waiting }}</dd></div>
                        <div><dt>Warned</dt><dd>{{ server.warned }}</dd></div>
                    </dl>
                    <p v-if="server.failed || server.review" class="muted"><Link class="text-link" :href="waitingUrl">{{ [server.failed ? server.failed + ' delivery failed' : '', server.review ? server.review + ' awaiting review' : ''].filter(Boolean).join(' · ') }}</Link></p>
                    <footer v-if="options.inactivity_scope === 'server'">
                        <span class="muted">{{ server.effective.days ? server.effective.days + ' inactive days' : 'Inactivity pauses off' }}</span>
                        <button class="button secondary" type="button" @click="openRules(server)">Edit server rule</button>
                    </footer>
                </article>
            </div>
        </section>

        <section v-if="preview" class="surface section" aria-labelledby="preview-heading">
            <h2 id="preview-heading"><ListChecks :size="19" /> Inactivity preview</h2>
            <p class="muted">The preview checks current activity and changes no accounts. Showing up to 200 decisions that need attention.</p>
            <p v-if="!decisions.length" class="no-decisions">No warnings, pauses or activity checks pending.</p>
            <ul v-else class="lines decisions">
                <li v-for="entry in decisions" :key="entry.id">
                    <div class="decision-body">
                        <Link class="text-link" :href="entry.memberUrl">{{ entry.name }}</Link>
                        <strong>{{ entry.server ?? 'Whole membership' }} · {{ outcomes[entry.state][0] }}</strong>
                        <span>{{ outcomes[entry.state][1] }}</span>
                        <span v-if="entry.last">Last activity {{ date(entry.last) }}<template v-if="entry.due"> · Earliest pause {{ date(entry.due) }}</template></span>
                    </div>
                    <div class="row-actions decision-actions">
                        <button type="button" class="button secondary" @click="openGrace(entry)">Give extra time</button>
                        <button v-if="options.inactivity_mode !== 'preview' && entry.state === 'pause'" type="button" class="button secondary"
                            :disabled="action.processing" @click="pause(entry)">Approve pause</button>
                    </div>
                </li>
            </ul>
        </section>

        <form class="automation-settings" @submit.prevent="optionsForm.post(saveUrl, { preserveScroll: true })">
            <section class="surface section settings-form">
                <h2><Gauge :size="19" /> Inactivity rules</h2>
                <label>Pause access
                    <select v-model="optionsForm.inactivity_scope"><option value="membership">Across the whole membership</option><option value="server">Separately for each server</option></select>
                </label>
                <label>How decisions are applied
                    <select v-model="optionsForm.inactivity_mode"><option value="automatic">Warn and pause automatically</option><option value="approval">Warn automatically, approve pauses here</option><option value="preview">Preview only</option></select>
                </label>
                <div class="form-grid">
                    <label>Inactive days<input v-model.number="optionsForm.inactive_days" type="number" min="0" max="3650" required></label>
                    <label>Warning days<input v-model.number="optionsForm.inactivity_warning_days" type="number" min="1" max="90" required></label>
                </div>
                <label>Activity that keeps access
                    <select v-model="optionsForm.inactivity_signal"><option v-for="(label, value) in activity" :key="value" :value="value">{{ label }}</option></select>
                </label>
                <p class="muted">Set inactive days to 0 to turn off the default. Server rules can override it when access is paused per server. Unverified activity holds the decision.</p>
            </section>
            <section class="surface section settings-form">
                <h2><Clock3 :size="19" /> Queue and return access</h2>
                <label class="checkbox-label"><input v-model="optionsForm.waitlist_auto_invite" type="checkbox"> Automatically invite the next person when a place opens</label>
                <label class="checkbox-label"><input v-model="optionsForm.waitlist_per_server" type="checkbox"> Let new applicants join a separate queue for each server</label>
                <label>Hold a place for
                    <select v-model.number="optionsForm.waitlist_hold_hours"><option v-for="hours in [24,48,72]" :key="hours" :value="hours">{{ hours }} hours</option></select>
                </label>
                <label>How previously paused members return
                    <select v-model="optionsForm.waitlist_return_mode"><option value="queue">Join the queue at the end</option><option value="priority">Give returning members priority</option><option value="review">Require admin approval</option></select>
                </label>
                <p class="muted">New applications use the selected queue. Existing entries keep their place. Invitations are checked every 10 minutes.</p>
            </section>
            <ul v-if="optionsForm.hasErrors" class="errors full-row" role="alert"><li v-for="(error, key) in optionsForm.errors" :key="key">{{ error }}</li></ul>
            <div class="full-row"><button class="button primary" :disabled="optionsForm.processing">Save automation settings</button></div>
        </form>

        <section v-if="groups.length" class="surface section">
            <h2><ShieldCheck :size="19" /> Group exceptions</h2>
            <ul class="lines"><li v-for="group in groups" :key="group.url">
                <strong>{{ group.name }}</strong>
                <label class="exception"><input type="checkbox" :checked="group.exempt" :disabled="groupForm.processing" @change="setGroup(group, $event)"> Skip inactivity pauses</label>
            </li></ul>
        </section>

        <dialog ref="ruleDialog" class="surface editor" aria-labelledby="rule-title">
            <form v-if="selected" @submit.prevent="rule.post(selected.saveUrl, { preserveScroll: true, onSuccess: () => ruleDialog.close() })">
                <h2 id="rule-title">{{ selected.name }} inactivity rule</h2>
                <p class="muted">Leave a field empty to use the club default. Set inactive days to 0 to turn off pauses for this server.</p>
                <label>Inactive days<input v-model.number="rule.days" type="number" min="0" max="3650" :placeholder="String(options.inactive_days)"></label>
                <label>Warning days<input v-model.number="rule.warning" type="number" min="1" max="90" :placeholder="String(options.inactivity_warning_days)"></label>
                <label>Activity<select v-model="rule.activity"><option value="">Club default</option><option v-for="(label, value) in activity" :key="value" :value="value">{{ label }}</option></select></label>
                <ul v-if="rule.hasErrors" class="errors" role="alert"><li v-for="(error, key) in rule.errors" :key="key">{{ error }}</li></ul>
                <div class="dialog-actions"><button type="button" class="button secondary" @click="ruleDialog.close()">Cancel</button><button class="button primary" :disabled="rule.processing">Save server rule</button></div>
            </form>
        </dialog>
        <dialog ref="graceDialog" class="surface editor" aria-labelledby="grace-title">
            <form v-if="graceTarget" @submit.prevent="action.post(graceTarget.graceUrl, { preserveScroll: true, onSuccess: () => graceDialog.close() })">
                <h2 id="grace-title">Extra time for {{ graceTarget.name }}</h2>
                <p v-if="graceTarget.server" class="muted">{{ graceTarget.server }}</p>
                <label>Protect from pauses for (days)<input v-model.number="action.days" type="number" min="0" max="365" required></label>
                <p class="muted">Use 0 to remove the grace period.</p>
                <label v-if="graceTarget.exempt !== undefined" class="checkbox-label"><input v-model="action.exempt" type="checkbox"> Permanent exception</label>
                <ul v-if="action.hasErrors" class="errors" role="alert"><li v-for="(error, key) in action.errors" :key="key">{{ error }}</li></ul>
                <div class="dialog-actions"><button type="button" class="button secondary" @click="graceDialog.close()">Cancel</button><button class="button primary" :disabled="action.processing">Save exception</button></div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped>
.section-heading h2, .member-exception { margin-bottom: 0; }
.server-places, .automation-settings { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: .85rem; }
.server-place { min-width: 0; padding: 1rem; border: 1px solid var(--line); border-radius: .75rem; background: var(--base); }
.server-place header, .server-place footer { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .55rem; }
.server-place footer, .server-place p { margin-top: .75rem; }
.server-place dl { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .4rem; margin: .8rem 0 0; }
.server-place dt { color: var(--quiet); font-size: .73rem; overflow-wrap: anywhere; }
.server-place dd { margin: 0; font-size: 1.15rem; font-weight: 720; }
.server-place dd small { color: var(--quiet); font-size: .78rem; }
.automation-settings > .settings-form { max-width: none; align-content: start; }
.full-row { grid-column: 1 / -1; }
.no-decisions, .decisions { margin-top: .8rem; }
.decisions li { flex-wrap: wrap; }
.decisions li .decision-actions { display: flex; flex: 0 1 auto; }
.exception, .editor .checkbox-label { display: flex; gap: .5rem; align-items: center; }
</style>
