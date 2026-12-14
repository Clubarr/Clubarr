<script setup>
import PageHeader from '../components/admin/PageHeader.vue';
import { announcementRows } from '../../theme/geometry.js';
import { useForm, usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import AppShell from '../components/AppShell.vue';
import PortalPagination from '../components/PortalPagination.vue';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, records: Object, servers: Array,
    mail: Boolean, discord: Boolean, bannerDefault: String, createUrl: String, showComposer: Boolean });
const page = usePage();
const editor = ref(null);
const form = useForm({ title: '', body: '', media_server_id: '', by_mail: props.mail, by_discord: props.discord, as_banner: true, banner_until: props.bannerDefault });
const tools = useForm({});

onMounted(() => { if (props.showComposer) editor.value.showModal(); });

function send() {
    if ((form.by_mail || form.by_discord) && !window.confirm('Send this message to the selected audience?')) return;
    form.post(props.createUrl, { onSuccess: () => { form.reset(); editor.value?.close(); } });
}

function remove(entry) {
    if (window.confirm('Delete this message and remove its banner?')) tools.delete(entry.removeUrl, { preserveScroll: true });
}
</script>

<template>
    <AppShell title="Messages" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <PageHeader title="Messages"><button type="button" class="button primary" @click="editor.showModal()">New message</button></PageHeader>
        <p v-if="page.flash.notice" role="status">{{ page.flash.notice }}</p>
        <section class="surface section">
            <p v-if="!records.data.length" class="muted">No messages yet.</p>
            <article v-for="entry in records.data" :key="entry.id" class="message-row">
                <div class="entry">
                    <h2>{{ entry.title }}</h2>
                    <p class="muted">{{ entry.server ?? 'All members' }}<template v-if="entry.sent"> · {{ entry.sent }}</template></p>
                    <p class="body">{{ entry.body }}</p>
                    <p v-if="entry.by_mail || entry.by_discord" class="muted">{{ entry.mailed }} emails · {{ entry.discorded }} Discord messages</p>
                    <p v-if="entry.banner" class="muted">{{ entry.endUrl ? 'Banner active' : 'Banner ended' }} · {{ entry.banner }}</p>
                </div>
                <div class="row-actions">
                    <button v-if="entry.endUrl" type="button" class="button secondary" :disabled="tools.processing" @click="tools.post(entry.endUrl, { preserveScroll: true })">End banner</button>
                    <button type="button" class="button secondary" :disabled="tools.processing" @click="remove(entry)">Delete</button>
                </div>
            </article>
            <PortalPagination :records="records" label="Message pages" />
        </section>
        <dialog ref="editor" class="surface editor" aria-labelledby="message-editor">
            <form @submit.prevent="send">
                <h2 id="message-editor">New message</h2>
                <label>Title<input v-model.trim="form.title" maxlength="120" required></label>
                <label>Message<textarea v-model.trim="form.body" :rows="announcementRows" maxlength="4000" required></textarea></label>
                <label>Audience<select v-model="form.media_server_id" aria-label="Audience"><option value="">All members</option><option v-for="server in servers" :key="server.id" :value="server.id">{{ server.name }}</option></select></label>
                <fieldset class="server-option">
                    <legend>Delivery channels</legend>
                    <label v-if="mail" class="checkbox-label"><input v-model="form.by_mail" type="checkbox"> Email</label>
                    <label v-if="discord" class="checkbox-label"><input v-model="form.by_discord" type="checkbox"> Discord message</label>
                    <label class="checkbox-label"><input v-model="form.as_banner" type="checkbox"> Member banner</label>
                </fieldset>
                <label v-if="form.as_banner">Banner ends (optional)<input v-model="form.banner_until" type="datetime-local"></label>
                <ul v-if="form.hasErrors" class="errors" role="alert"><li v-for="(error, name) in form.errors" :key="name">{{ error }}</li></ul>
                <div class="dialog-actions"><button type="button" class="button secondary" @click="editor.close()">Cancel</button><button class="button primary" :disabled="form.processing">{{ form.by_mail || form.by_discord ? 'Send message' : 'Publish banner' }}</button></div>
            </form>
        </dialog>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminAnnouncements.css"></style>
