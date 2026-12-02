<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import PublicShell from '../components/PublicShell.vue';

const props = defineProps({ kind: String, storeUrl: String, packages: Array, questions: Array, hours: Number });
const page = usePage();
const application = computed(() => props.kind === 'application');
const done = computed(() => page.flash.registrationComplete);
const form = useForm({ name: '', email: '', website: '', package: null, servers: [], answers: props.questions.map(() => ''), message: '' });
const selected = computed(() => form.package === null ? null : props.packages[form.package]);

watch(selected, entry => { form.servers = entry?.servers.map(server => server.id) ?? []; });

function send() {
    form.post(props.storeUrl, { onSuccess: () => form.reset() });
}
</script>

<template>
    <PublicShell :title="application ? 'Apply to join' : 'Waiting list'">
        <template v-if="done">
            <p role="status">{{ application ? 'Thanks! We will review your application and reply by email.' : 'You are on the waiting list. We will email you when there is room.' }}</p>
            <a class="text-link" href="/">Back to Clubarr</a>
        </template>
        <template v-else>
            <p class="muted">{{ application ? 'If your application is approved, we will email you an invitation.' : `Leave your name and email. When there is room, we will email you an invitation valid for ${hours} hours.` }}</p>
            <form class="public-form" @submit.prevent="send">
                <label>Name<input v-model.trim="form.name" required maxlength="100" autocomplete="name"></label>
                <label>Email<input v-model.trim="form.email" type="email" required maxlength="190" autocomplete="email"></label>
                <fieldset v-if="packages.length">
                    <legend>What would you like?</legend>
                    <label v-for="(entry, index) in packages" :key="index">
                        <input v-model="form.package" type="radio" name="access-package" :value="index" required>
                        <span><strong>{{ entry.label }}</strong><br><span class="muted">{{ entry.description }}</span></span>
                    </label>
                </fieldset>
                <fieldset v-if="selected?.servers.length > 1">
                    <legend>Servers</legend>
                    <label v-for="server in selected.servers" :key="server.id">
                        <input v-model="form.servers" type="checkbox" :value="server.id"> {{ server.name }} ({{ server.type }})
                    </label>
                </fieldset>
                <label v-for="(question, index) in questions" :key="index">{{ question }}
                    <textarea v-model.trim="form.answers[index]" rows="2" required maxlength="1000"></textarea>
                </label>
                <label v-if="application">Additional message (optional)<textarea v-model.trim="form.message" rows="3" maxlength="1000"></textarea></label>
                <label class="honeypot" aria-hidden="true">Website<input v-model="form.website" tabindex="-1" autocomplete="off"></label>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
                <button class="button primary" :disabled="form.processing || (selected?.servers.length > 1 && !form.servers.length)">{{ application ? 'Send application' : 'Join the waiting list' }}</button>
            </form>
        </template>
    </PublicShell>
</template>
