<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Check, ClipboardList, Mail, Ticket } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import PublicShell from '../components/PublicShell.vue';

const props = defineProps({ kind: String, storeUrl: String, signInUrl: String, mailEnabled: Boolean, packages: Array, servers: Array, questions: Array, hours: Number, perServer: Boolean });
const page = usePage();
const application = computed(() => props.kind === 'application');
const returning = computed(() => props.kind === 'return');
const done = computed(() => page.flash.registrationComplete);
const title = computed(() => application.value ? 'Apply to join' : returning.value ? 'Request access again' : 'Join the waiting list');
const confirmation = ref(null);
const formElement = ref(null);
const submissionError = ref('');
const form = useForm({ name: '', email: '', website: '', package: null, returning: returning.value, servers: [], answers: props.questions.map(() => ''), message: '' });
const selected = computed(() => form.package === null ? null : props.packages[form.package]);
const offered = computed(() => selected.value?.servers ?? (application.value || props.perServer || returning.value ? props.servers : []));
const allSelected = computed(() => offered.value.length > 0 && form.servers.length === offered.value.length);
const serverError = computed(() => Object.entries(form.errors).find(([key]) => key === 'servers' || key.startsWith('servers.'))?.[1]);
const otherErrors = computed(() => Object.entries(form.errors).filter(([key]) =>
    !['name', 'email', 'package', 'message', 'servers'].includes(key) && !key.startsWith('servers.') && !/^answers\.\d+$/.test(key)));

watch(offered, servers => {
    form.servers = servers.length === 1 ? [servers[0].id] : [];
    form.clearErrors('package', 'servers');
}, { immediate: true });

function selectAll(event) {
    form.servers = event.target.checked ? offered.value.map(server => server.id) : [];
    form.clearErrors('servers');
}
watch(done, async received => {
    if (!received) return;
    await nextTick();
    confirmation.value?.focus();
});

function focusError() {
    nextTick(() => formElement.value?.querySelector('[aria-invalid="true"], [data-invalid] input')?.focus());
}

function submitFailed() {
    submissionError.value = 'We could not confirm the submission. Check your connection and try again.';
    return false;
}

function send() {
    submissionError.value = '';
    if (offered.value.length > 1 && !form.servers.length) {
        form.setError('servers', 'Choose at least one server.');
        focusError();
        return;
    }
    form.post(props.storeUrl, { onSuccess: () => form.reset(), onError: focusError,
        onHttpException: submitFailed, onNetworkError: submitFailed });
}
</script>

<template>
    <PublicShell :title="title">
        <template #body>
            <div class="registration-layout">
                <header class="registration-intro">
                    <h1>{{ title }}</h1>
                    <p v-if="application">Send your details to request access to {{ page.props.branding.name }}.</p>
                    <p v-else-if="returning">Use your existing account’s email and choose the servers you want back.</p>
                    <p v-else>Leave your contact details and you’ll be added to the waiting list.</p>
                </header>

                <section v-if="done" class="surface registration-panel confirmation-panel">
                    <span class="confirmation-mark" aria-hidden="true"><Check :size="27" /></span>
                    <h2 ref="confirmation" tabindex="-1">{{ application ? 'Application received' : returning ? 'Request received' : 'You’re on the waiting list' }}</h2>
                    <p v-if="returning">If your account is eligible, the club will contact you about the next available place.</p>
                    <p v-else-if="mailEnabled">{{ application ? 'The club will review your application. Check your inbox for a reply or invitation.' : 'Watch your inbox for an invitation when a spot opens.' }}</p>
                    <p v-else>{{ application ? 'The club has your details and can review your application.' : 'The club has your details and can contact you when there’s space.' }}</p>
                    <a class="button secondary" href="/"><ArrowLeft :size="17" aria-hidden="true" /> Back to {{ page.props.branding.name }}</a>
                </section>

                <section v-else class="surface registration-panel">
                    <h2>{{ application ? 'Your application' : 'Your details' }}</h2>
                    <form ref="formElement" class="registration-form" @submit.prevent="send">
                        <div class="contact-grid">
                            <div>
                                <label for="registration-name">Name</label>
                                <input id="registration-name" v-model.trim="form.name" required maxlength="100" autocomplete="name"
                                    :aria-invalid="form.errors.name ? true : undefined" :aria-describedby="form.errors.name ? 'name-error' : undefined">
                                <p v-if="form.errors.name" id="name-error" class="field-error" role="alert">{{ form.errors.name }}</p>
                            </div>
                            <div>
                                <label for="registration-email">Email address</label>
                                <input id="registration-email" v-model.trim="form.email" type="email" required maxlength="190" autocomplete="email"
                                    :aria-invalid="form.errors.email ? true : undefined" :aria-describedby="form.errors.email ? 'email-error' : undefined">
                                <p v-if="form.errors.email" id="email-error" class="field-error" role="alert">{{ form.errors.email }}</p>
                            </div>
                        </div>
                        <fieldset v-if="packages.length" :data-invalid="form.errors.package ? '' : undefined">
                            <legend>Choose access</legend>
                            <label v-for="(entry, index) in packages" :key="index" class="access-option">
                                <input v-model="form.package" type="radio" name="access-package" :value="index" required
                                    :aria-describedby="form.errors.package ? 'package-error' : undefined">
                                <span><strong>{{ entry.label }}</strong>
                                    <span v-if="entry.description" class="muted">{{ entry.description }}</span>
                                    <span v-if="entry.servers.length" class="muted">{{ entry.servers.map(server => server.name).join(' · ') }}</span>
                                </span>
                            </label>
                            <p v-if="form.errors.package" id="package-error" class="field-error" role="alert">{{ form.errors.package }}</p>
                        </fieldset>
                        <fieldset v-if="offered.length" :data-invalid="serverError ? '' : undefined">
                            <legend>{{ application ? 'Which servers are you applying for?' : 'Which servers do you want access to?' }}</legend>
                            <p v-if="offered.length === 1" class="server-summary">{{ offered[0].name }} <small class="muted">· {{ offered[0].type }}</small></p>
                            <label v-if="offered.length > 1" class="access-option">
                                <input type="checkbox" :checked="allSelected" :indeterminate="form.servers.length > 0 && !allSelected" @change="selectAll"
                                    :aria-describedby="serverError ? 'servers-error' : undefined">
                                <span>Select all servers</span>
                            </label>
                            <label v-for="server in offered.length > 1 ? offered : []" :key="server.id" class="access-option">
                                <input v-model="form.servers" type="checkbox" :value="server.id" @change="form.clearErrors('servers')"
                                    :aria-describedby="serverError ? 'servers-error' : undefined">
                                <span>{{ server.name }} <small class="muted">· {{ server.type }}</small></span>
                            </label>
                            <p v-if="serverError" id="servers-error" class="field-error" role="alert">{{ serverError }}</p>
                        </fieldset>
                        <div v-for="(question, index) in questions" :key="index" class="answer">
                            <label :for="'registration-answer-' + index">{{ question }}</label>
                            <textarea :id="'registration-answer-' + index" v-model.trim="form.answers[index]" rows="2" required maxlength="1000"
                                :aria-invalid="form.errors['answers.' + index] ? true : undefined"
                                :aria-describedby="form.errors['answers.' + index] ? 'answer-error-' + index : undefined"></textarea>
                            <p v-if="form.errors['answers.' + index]" :id="'answer-error-' + index" class="field-error" role="alert">{{ form.errors['answers.' + index] }}</p>
                        </div>
                        <div v-if="application" class="answer">
                            <label for="registration-message">Message to the club <span class="muted">optional</span></label>
                            <textarea id="registration-message" v-model.trim="form.message" rows="3" maxlength="1000"
                                :aria-invalid="form.errors.message ? true : undefined" :aria-describedby="form.errors.message ? 'message-error' : undefined"></textarea>
                            <p v-if="form.errors.message" id="message-error" class="field-error" role="alert">{{ form.errors.message }}</p>
                        </div>
                        <label class="registration-trap" aria-hidden="true">Website<input v-model="form.website" tabindex="-1" autocomplete="off"></label>
                        <p v-if="submissionError" class="field-error" role="alert">{{ submissionError }}</p>
                        <ul v-if="otherErrors.length" class="errors" role="alert"><li v-for="[field, error] in otherErrors" :key="field">{{ error }}</li></ul>
                        <div class="registration-actions">
                            <button class="button primary" :disabled="form.processing">
                                {{ form.processing ? 'Sending…' : application ? 'Send application' : returning ? 'Request access' : 'Join the waiting list' }}
                                <ArrowRight :size="18" aria-hidden="true" />
                            </button>
                            <a class="text-link" :href="signInUrl">Already a member? Sign in</a>
                            <a v-if="!application && !returning" class="text-link" :href="storeUrl + '?return=1'">Request access again</a>
                        </div>
                    </form>
                </section>

                <aside class="registration-next" aria-labelledby="registration-next">
                    <h2 id="registration-next">What happens next?</h2>
                    <ol>
                        <li>
                            <span class="step-icon"><ClipboardList :size="17" aria-hidden="true" /></span>
                            <div><strong>{{ application ? 'The club reviews your application' : 'You wait for a spot' }}</strong>
                                <p class="muted">{{ application ? 'An admin checks your request and the access you’ve selected.' : 'The club invites people as capacity becomes available.' }}</p>
                            </div>
                        </li>
                        <li>
                            <span class="step-icon"><component :is="mailEnabled ? Mail : Ticket" :size="17" aria-hidden="true" /></span>
                            <div><strong>{{ mailEnabled ? 'Look out for an invitation email' : 'The club can share an invitation' }}</strong>
                                <p v-if="application" class="muted">Once approved, use your invitation to set up access.</p>
                                <p v-else class="muted">Use your invitation within {{ hours }} hours of receiving it.</p>
                            </div>
                        </li>
                    </ol>
                    <a v-if="!done" class="text-link back-link" href="/"><ArrowLeft :size="15" aria-hidden="true" /> Back to {{ page.props.branding.name }}</a>
                </aside>
            </div>
        </template>
    </PublicShell>
</template>

<style scoped>
.registration-layout {
    display: grid;
    grid-template-columns: minmax(0, .85fr) minmax(0, 1.15fr);
    grid-template-areas: "intro form" "next form";
    grid-template-rows: auto 1fr;
    column-gap: clamp(2rem, 6vw, 5rem);
    row-gap: 2rem;
    align-items: start;
    border-top: 1px solid var(--line);
    padding-top: clamp(1.25rem, 4vw, 3rem);
}
.registration-intro { grid-area: intro; display: grid; gap: .85rem; }
.registration-intro h1 { font-size: clamp(2.6rem, 6.2vw, 5rem); max-width: 13ch; }
.registration-intro p { max-width: 34ch; color: var(--quiet); font-size: clamp(1rem, 2vw, 1.125rem); }
.registration-panel { grid-area: form; padding: clamp(1.15rem, 3.2vw, 2.25rem); }
.registration-panel h2 { font-size: 1.4rem; margin-bottom: 1.2rem; }
.registration-form, .answer, .contact-grid, .contact-grid > div { display: grid; }
.registration-form { gap: 1.15rem; }
.answer, .contact-grid > div { gap: .35rem; min-width: 0; }
.contact-grid { grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .85rem; }
.registration-form label { font-weight: 650; color: var(--foreground); font-size: .92rem; }
.registration-form input:not([type="radio"], [type="checkbox"]), .registration-form textarea { min-height: 2.75rem; width: 100%; }
.registration-form textarea { resize: vertical; }
.registration-form [aria-invalid="true"] { border-color: #f9b9b1; }
.registration-form fieldset { display: grid; gap: .55rem; margin: 0; padding: 0; min-width: 0; border: 0; }
.registration-form legend { font-weight: 700; margin-bottom: .45rem; }
.server-summary { margin: 0; padding: .7rem .8rem; border: 1px solid var(--line); border-radius: .6rem; }
.registration-form .access-option { display: flex; gap: .65rem; align-items: baseline; padding: .7rem .8rem; border: 1px solid var(--line); border-radius: .6rem; }
.access-option span > span { display: block; font-weight: 400; }
.access-option:has(input:checked) { border-color: var(--accent); background: color-mix(in srgb, var(--accent) 8%, var(--panel)); }
.access-option input { width: auto; margin: 0; accent-color: var(--accent); }
.field-error { color: #f9b9b1; font-size: .86rem; }
.registration-trap { position: absolute; clip-path: inset(50%); width: 1px; height: 1px; overflow: hidden; }
.registration-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .8rem 1rem; padding-top: .5rem; border-top: 1px solid var(--line); }
.registration-actions .button { min-height: 2.8rem; justify-content: space-between; gap: 1.15rem; }
.registration-next { grid-area: next; border-top: 1px solid var(--line); padding-top: 1.15rem; }
.registration-next ol { display: grid; gap: 1rem; list-style: none; margin: .85rem 0 1.2rem; padding: 0; }
.registration-next li { display: flex; gap: .8rem; }
.registration-next li p { margin-top: .2rem; }
.step-icon, .confirmation-mark { display: grid; flex: none; place-items: center; width: 2.1rem; height: 2.1rem; border-radius: .55rem; color: var(--accent); background: color-mix(in srgb, var(--accent) 12%, var(--panel)); }
.confirmation-panel { display: grid; gap: 1rem; }
.confirmation-panel .confirmation-mark { width: 3rem; height: 3rem; }
.confirmation-panel h2 { margin: 0; }
.confirmation-panel .button { justify-self: start; white-space: normal; }
@media (max-width: 45rem) {
    .registration-layout { grid-template-columns: minmax(0, 1fr); grid-template-areas: "intro" "form" "next"; row-gap: 1.2rem; }
    .registration-actions .button { width: 100%; }
}
</style>
