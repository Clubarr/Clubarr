<script setup>
import { registrationAnswerRows, registrationMessageRows } from '../../theme/geometry.js';
import { useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Check, ClipboardList, Mail, Ticket } from '../../theme/icons.js';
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
                    <span class="confirmation-mark" aria-hidden="true"><Check data-icon-role="confirmation" /></span>
                    <h2 ref="confirmation" tabindex="-1">{{ application ? t('Application received') : returning ? t('Request received') : t('You’re on the waiting list') }}</h2>
                    <p v-if="returning">{{ t('If your account is eligible, the club will contact you about the next available place.') }}</p>
                    <p v-else-if="mailEnabled">{{ application ? t('The club will review your application. Check your inbox for a reply or invitation.') : t('Watch your inbox for an invitation when a spot opens.') }}</p>
                    <p v-else>{{ application ? t('The club has your details and can review your application.') : t('The club has your details and can contact you when there’s space.') }}</p>
                    <a class="mx-btn" href="/"><ArrowLeft data-icon-role="feedback" aria-hidden="true" /> {{ t('Back to :site', { site: page.props.branding.name }) }}</a>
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
                            <textarea :id="'registration-answer-' + index" v-model.trim="form.answers[index]" :rows="registrationAnswerRows" required maxlength="1000"
                                :aria-invalid="form.errors['answers.' + index] ? true : undefined"
                                :aria-describedby="form.errors['answers.' + index] ? 'answer-error-' + index : undefined"></textarea>
                            <p v-if="form.errors['answers.' + index]" :id="'answer-error-' + index" class="mx-error" role="alert">{{ form.errors['answers.' + index] }}</p>
                        </div>
                        <div v-if="application" class="mx-field">
                            <label for="registration-message">{{ t('Message to the club') }} <span class="mx-muted">{{ t('optional') }}</span></label>
                            <textarea id="registration-message" v-model.trim="form.message" :rows="registrationMessageRows" maxlength="1000"
                                :aria-invalid="form.errors.message ? true : undefined" :aria-describedby="form.errors.message ? 'message-error' : undefined"></textarea>
                            <p v-if="form.errors.message" id="message-error" class="mx-error" role="alert">{{ form.errors.message }}</p>
                        </div>
                        <label class="mx-honeypot" aria-hidden="true">{{ t('Website') }}<input v-model="form.website" tabindex="-1" autocomplete="off"></label>
                        <MxNotice v-if="submissionError" tone="fail">{{ submissionError }}</MxNotice>
                        <ul v-if="otherErrors.length" class="mx-error registration-errors" role="alert"><li v-for="[field, error] in otherErrors" :key="field">{{ error }}</li></ul>
                        <div class="registration-actions">
                            <button class="mx-btn mx-btn-primary" :disabled="form.processing">
                                {{ form.processing ? t('Sending…') : application ? t('Send application') : returning ? t('Request access') : t('Join the waiting list') }}
                                <ArrowRight data-icon-role="navigation" aria-hidden="true" />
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
                            <span class="step-icon"><ClipboardList data-icon-role="feedback" aria-hidden="true" /></span>
                            <div><strong>{{ application ? t('The club reviews your application') : t('You wait for a spot') }}</strong>
                                <p class="mx-muted">{{ application ? t('An admin checks your request and the access you’ve selected.') : t('The club invites people as capacity becomes available.') }}</p>
                            </div>
                        </li>
                        <li>
                            <span class="step-icon"><component :is="mailEnabled ? Mail : Ticket" data-icon-role="feedback" aria-hidden="true" /></span>
                            <div><strong>{{ mailEnabled ? t('Look out for an invitation email') : t('The club can share an invitation') }}</strong>
                                <p v-if="application" class="mx-muted">{{ t('Once approved, use your invitation to set up access.') }}</p>
                                <p v-else class="mx-muted">{{ t('Use your invitation within :hours hours of receiving it.', { hours }) }}</p>
                            </div>
                        </li>
                    </ol>
                    <a v-if="!done" class="mx-link back-link" href="/"><ArrowLeft data-icon-role="inline" aria-hidden="true" /> {{ t('Back to :site', { site: page.props.branding.name }) }}</a>
                </aside>
            </div>
        </template>
    </PublicShell>
</template>

<style scoped src="../../theme/pages/PublicRegistration.css"></style>
