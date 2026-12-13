<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Check, ClipboardList, Mail, Ticket } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import MxNotice from '../components/member/MxNotice.vue';
import PublicShell from '../components/PublicShell.vue';
import { t } from '../support/i18n.js';

const props = defineProps({ kind: String, storeUrl: String, signInUrl: String, mailEnabled: Boolean, packages: Array, servers: Array, questions: Array, hours: Number, perServer: Boolean });
const page = usePage();
const application = computed(() => props.kind === 'application');
const returning = computed(() => props.kind === 'return');
const done = computed(() => page.flash.registrationComplete);
const title = computed(() => application.value ? t('Apply to join') : returning.value ? t('Request access again') : t('Join the waiting list'));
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
    submissionError.value = t('We could not confirm the submission. Check your connection and try again.');
    return false;
}

function send() {
    submissionError.value = '';
    if (offered.value.length > 1 && !form.servers.length) {
        form.setError('servers', t('Choose at least one server.'));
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
                    <p v-if="application">{{ t('Send your details to request access to :site.', { site: page.props.branding.name }) }}</p>
                    <p v-else-if="returning">{{ t('Use your existing account’s email and choose the servers you want back.') }}</p>
                    <p v-else>{{ t('Leave your contact details and you’ll be added to the waiting list.') }}</p>
                </header>

                <section v-if="done" class="mx-card registration-panel confirmation-panel" aria-live="polite">
                    <span class="confirmation-mark" aria-hidden="true"><Check :size="27" /></span>
                    <h2 ref="confirmation" tabindex="-1">{{ application ? t('Application received') : returning ? t('Request received') : t('You’re on the waiting list') }}</h2>
                    <p v-if="returning">{{ t('If your account is eligible, the club will contact you about the next available place.') }}</p>
                    <p v-else-if="mailEnabled">{{ application ? t('The club will review your application. Check your inbox for a reply or invitation.') : t('Watch your inbox for an invitation when a spot opens.') }}</p>
                    <p v-else>{{ application ? t('The club has your details and can review your application.') : t('The club has your details and can contact you when there’s space.') }}</p>
                    <a class="mx-btn" href="/"><ArrowLeft :size="17" aria-hidden="true" /> {{ t('Back to :site', { site: page.props.branding.name }) }}</a>
                </section>

                <section v-else class="mx-card registration-panel">
                    <h2>{{ application ? t('Your application') : t('Your details') }}</h2>
                    <form ref="formElement" class="mx-form registration-form" @submit.prevent="send">
                        <div class="mx-form-row">
                            <div class="mx-field">
                                <label for="registration-name">{{ t('Name') }}</label>
                                <input id="registration-name" v-model.trim="form.name" class="mx-input" required maxlength="100" autocomplete="name"
                                    :aria-invalid="form.errors.name ? true : undefined" :aria-describedby="form.errors.name ? 'name-error' : undefined">
                                <p v-if="form.errors.name" id="name-error" class="mx-error" role="alert">{{ form.errors.name }}</p>
                            </div>
                            <div class="mx-field">
                                <label for="registration-email">{{ t('Email address') }}</label>
                                <input id="registration-email" v-model.trim="form.email" class="mx-input" type="email" required maxlength="190" autocomplete="email"
                                    :aria-invalid="form.errors.email ? true : undefined" :aria-describedby="form.errors.email ? 'email-error' : undefined">
                                <p v-if="form.errors.email" id="email-error" class="mx-error" role="alert">{{ form.errors.email }}</p>
                            </div>
                        </div>
                        <fieldset v-if="packages.length" :data-invalid="form.errors.package ? '' : undefined">
                            <legend>{{ t('Choose access') }}</legend>
                            <label v-for="(entry, index) in packages" :key="index" class="access-option">
                                <input v-model="form.package" type="radio" name="access-package" :value="index" required
                                    :aria-describedby="form.errors.package ? 'package-error' : undefined">
                                <span><strong>{{ entry.label }}</strong>
                                    <span v-if="entry.description" class="mx-muted">{{ entry.description }}</span>
                                    <span v-if="entry.servers.length" class="mx-muted">{{ entry.servers.map(server => server.name).join(' · ') }}</span>
                                </span>
                            </label>
                            <p v-if="form.errors.package" id="package-error" class="mx-error" role="alert">{{ form.errors.package }}</p>
                        </fieldset>
                        <fieldset v-if="offered.length" :data-invalid="serverError ? '' : undefined">
                            <legend>{{ application ? t('Which servers are you applying for?') : t('Which servers do you want access to?') }}</legend>
                            <p v-if="offered.length === 1" class="server-summary">{{ offered[0].name }} <small class="mx-muted">· {{ offered[0].type }}</small></p>
                            <label v-if="offered.length > 1" class="access-option">
                                <input type="checkbox" :checked="allSelected" :indeterminate="form.servers.length > 0 && !allSelected" @change="selectAll"
                                    :aria-describedby="serverError ? 'servers-error' : undefined">
                                <span>{{ t('Select all servers') }}</span>
                            </label>
                            <label v-for="server in offered.length > 1 ? offered : []" :key="server.id" class="access-option">
                                <input v-model="form.servers" type="checkbox" :value="server.id" @change="form.clearErrors('servers')"
                                    :aria-describedby="serverError ? 'servers-error' : undefined">
                                <span>{{ server.name }} <small class="mx-muted">· {{ server.type }}</small></span>
                            </label>
                            <p v-if="serverError" id="servers-error" class="mx-error" role="alert">{{ serverError }}</p>
                        </fieldset>
                        <div v-for="(question, index) in questions" :key="index" class="mx-field">
                            <label :for="'registration-answer-' + index">{{ question }}</label>
                            <textarea :id="'registration-answer-' + index" v-model.trim="form.answers[index]" rows="2" required maxlength="1000"
                                :aria-invalid="form.errors['answers.' + index] ? true : undefined"
                                :aria-describedby="form.errors['answers.' + index] ? 'answer-error-' + index : undefined"></textarea>
                            <p v-if="form.errors['answers.' + index]" :id="'answer-error-' + index" class="mx-error" role="alert">{{ form.errors['answers.' + index] }}</p>
                        </div>
                        <div v-if="application" class="mx-field">
                            <label for="registration-message">{{ t('Message to the club') }} <span class="mx-muted">{{ t('optional') }}</span></label>
                            <textarea id="registration-message" v-model.trim="form.message" rows="3" maxlength="1000"
                                :aria-invalid="form.errors.message ? true : undefined" :aria-describedby="form.errors.message ? 'message-error' : undefined"></textarea>
                            <p v-if="form.errors.message" id="message-error" class="mx-error" role="alert">{{ form.errors.message }}</p>
                        </div>
                        <label class="mx-honeypot" aria-hidden="true">{{ t('Website') }}<input v-model="form.website" tabindex="-1" autocomplete="off"></label>
                        <MxNotice v-if="submissionError" tone="fail">{{ submissionError }}</MxNotice>
                        <ul v-if="otherErrors.length" class="mx-error registration-errors" role="alert"><li v-for="[field, error] in otherErrors" :key="field">{{ error }}</li></ul>
                        <div class="registration-actions">
                            <button class="mx-btn mx-btn-primary" :disabled="form.processing">
                                {{ form.processing ? t('Sending…') : application ? t('Send application') : returning ? t('Request access') : t('Join the waiting list') }}
                                <ArrowRight :size="18" aria-hidden="true" />
                            </button>
                            <a class="mx-link" :href="signInUrl">{{ t('Already a member? Sign in') }}</a>
                            <a v-if="!application && !returning" class="mx-link" :href="storeUrl + '?return=1'">{{ t('Request access again') }}</a>
                        </div>
                    </form>
                </section>

                <aside class="mx-card registration-next" aria-labelledby="registration-next">
                    <h2 id="registration-next">{{ t('What happens next?') }}</h2>
                    <ol>
                        <li>
                            <span class="step-icon"><ClipboardList :size="17" aria-hidden="true" /></span>
                            <div><strong>{{ application ? t('The club reviews your application') : t('You wait for a spot') }}</strong>
                                <p class="mx-muted">{{ application ? t('An admin checks your request and the access you’ve selected.') : t('The club invites people as capacity becomes available.') }}</p>
                            </div>
                        </li>
                        <li>
                            <span class="step-icon"><component :is="mailEnabled ? Mail : Ticket" :size="17" aria-hidden="true" /></span>
                            <div><strong>{{ mailEnabled ? t('Look out for an invitation email') : t('The club can share an invitation') }}</strong>
                                <p v-if="application" class="mx-muted">{{ t('Once approved, use your invitation to set up access.') }}</p>
                                <p v-else class="mx-muted">{{ t('Use your invitation within :hours hours of receiving it.', { hours }) }}</p>
                            </div>
                        </li>
                    </ol>
                    <a v-if="!done" class="mx-link back-link" href="/"><ArrowLeft :size="15" aria-hidden="true" /> {{ t('Back to :site', { site: page.props.branding.name }) }}</a>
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
}
.registration-intro { grid-area: intro; display: grid; gap: .85rem; min-width: 0; }
.registration-intro h1 { font-size: clamp(1.75rem, 1.2rem + 2.2vw, 2.8rem); max-width: 18ch; }
.registration-intro p { max-width: 34ch; color: var(--mx-muted); font-size: clamp(1rem, 2vw, 1.125rem); }
.registration-panel { grid-area: form; padding: clamp(1.15rem, 3.2vw, 2rem); box-shadow: var(--mx-shadow); }
.registration-panel h2 { margin-bottom: 1.1rem; }
.registration-form { gap: 1.15rem; max-width: none; }
.registration-form fieldset { display: grid; gap: .55rem; }
.registration-form legend { margin-bottom: .45rem; }
.server-summary { margin: 0; padding: .7rem .8rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); }
.registration-form .access-option { display: flex; gap: .65rem; align-items: baseline; min-height: 2.75rem; padding: .7rem .8rem; border: 1px solid var(--mx-control); border-radius: var(--mx-radius-sm); background: var(--mx-surface); font-size: .9375rem; cursor: pointer; }
.access-option > span { min-width: 0; overflow-wrap: anywhere; }
.access-option span > span { display: block; font-weight: 400; }
.access-option:has(input:checked) { border-color: var(--mx-accent); background: var(--mx-accent-soft); }
.access-option input { flex: none; width: 1.15rem; height: 1.15rem; margin: 0; accent-color: var(--mx-accent); }
.registration-errors { margin: 0; padding-left: 1.1rem; }
.registration-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .8rem 1rem; padding-top: .75rem; border-top: 1px solid var(--mx-line); }
.registration-actions .mx-btn { max-width: 100%; white-space: normal; overflow-wrap: anywhere; }
.registration-next { grid-area: next; min-width: 0; }
.registration-next ol { display: grid; gap: 1rem; list-style: none; margin: .85rem 0 1.2rem; padding: 0; }
.registration-next li { display: flex; gap: .8rem; }
.registration-next li p { margin-top: .2rem; }
.back-link { display: inline-flex; align-items: center; gap: .3rem; }
.step-icon, .confirmation-mark { display: grid; flex: none; place-items: center; width: 2.1rem; height: 2.1rem; border-radius: var(--mx-radius-sm); color: var(--mx-accent-text); background: var(--mx-accent-soft); }
.confirmation-panel { display: grid; gap: 1rem; }
.confirmation-panel .confirmation-mark { width: 3rem; height: 3rem; }
.confirmation-panel h2 { margin: 0; }
.confirmation-panel .mx-btn { justify-self: start; white-space: normal; }
@media (max-width: 45rem) {
    .registration-layout { grid-template-columns: minmax(0, 1fr); grid-template-areas: "intro" "form" "next"; row-gap: 1.2rem; }
    .registration-actions .mx-btn { width: 100%; }
}
</style>
