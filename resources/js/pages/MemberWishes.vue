<script setup>
import { Link, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { Check, Plus, Sparkles } from 'lucide-vue-next';
import { onMounted, ref, watch } from 'vue';
import AppShell from '../components/AppShell.vue';
import CommunityTabs from '../components/member/CommunityTabs.vue';
import MxDialog from '../components/member/MxDialog.vue';
import MxEmpty from '../components/member/MxEmpty.vue';
import MxNotice from '../components/member/MxNotice.vue';
import MxPoster from '../components/member/MxPoster.vue';
import MxSection from '../components/member/MxSection.vue';
import MxStatus from '../components/member/MxStatus.vue';
import { focusFragment } from '../support/focusFragment.js';
import { t, tc } from '../support/i18n.js';

const props = defineProps({ site: Object, viewer: Object, urls: Object, current: String, open: Array, decided: Array, storeUrl: String, catalogTypes: Array, lookupUrl: String, canRequest: Boolean });
const page = usePage();
const writing = ref(false);
const form = useForm({ title: '', note: '', catalog_key: null });
const query = ref('');
const type = ref(props.catalogTypes[0] ?? 'movie');
const choices = ref(null);
const chosen = ref(null);
const loading = ref(false);
const lookupError = ref('');
let lookupController;

async function lookup() {
    lookupController?.abort();
    lookupController = new AbortController();
    const { signal } = lookupController;
    loading.value = true;
    lookupError.value = '';
    choices.value = null;
    try {
        const url = new URL(props.lookupUrl);
        url.search = new URLSearchParams({ q: query.value.trim(), type: type.value });
        const response = await fetch(url, { signal, headers: { Accept: 'application/json' } });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message);
        choices.value = data.results;
    } catch (error) {
        if (!signal.aborted) lookupError.value = error.message || t('The catalogue is unavailable.');
    } finally {
        if (!signal.aborted) loading.value = false;
    }
}
function select(title) {
    chosen.value = title;
    form.catalog_key = title?.key ?? null;
    form.title = title?.title ?? '';
}
function clearLookup() {
    lookupController?.abort();
    choices.value = chosen.value = null;
    form.reset();
    query.value = lookupError.value = '';
    loading.value = false;
}
function closeEditor() {
    writing.value = false;
    clearLookup();
}
const vote = useForm({ on: false });

const polling = usePoll(30000, { only: ['open'] }, { autoStart: false });
onMounted(() => focusFragment(/^wish-\d+$/));
watch(() => props.open.some(wish => wish.request?.checking),
    active => active ? polling.start() : polling.stop(), { immediate: true });

function submit() {
    form.post(props.storeUrl, { onSuccess: closeEditor });
}
function toggle(entry) {
    vote.on = !entry.voted;
    vote.post(entry.voteUrl, { preserveScroll: true });
}
const votes = count => tc('{1} :count vote|[0,*] :count votes', count);
</script>

<template>
    <AppShell :title="t('Community')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <header class="mx-head">
            <div class="mx-head-text">
                <h1>{{ t('Community') }}</h1>
                <p>{{ t('Suggest a title for the club to vote on.') }}</p>
            </div>
            <div class="mx-head-actions">
                <Link v-if="canRequest" class="mx-btn" :href="urls.requests">{{ t('Make a request') }}</Link>
                <button type="button" class="mx-btn mx-btn-primary" @click="writing = true"><Plus :size="18" aria-hidden="true" />{{ t('Wish for a title') }}</button>
            </div>
        </header>
        <CommunityTabs :urls="urls" :portal="site?.portal" active="wishes" />
        <MxNotice v-if="page.flash.notice" tone="ok" :title="page.flash.notice" role="status" />

        <MxSection :title="t('Open wishes')">
            <ul v-if="open.length" class="mx-grid wish-grid" style="--mx-col: 26rem">
                <li v-for="entry in open" :id="'wish-' + entry.id" :key="entry.id" tabindex="-1" class="mx-card wish">
                    <MxPoster class="wish-poster" :src="entry.poster" :title="entry.title" :width="72" />
                    <div class="wish-body">
                        <strong class="wish-name">{{ entry.title }}<span v-if="entry.year" class="mx-muted"> · {{ entry.year }}</span></strong>
                        <p v-if="entry.note" class="mx-muted mx-small">{{ entry.note }}</p>
                        <p v-if="entry.request" class="mx-muted mx-small">{{ entry.request.server }} · {{ entry.request.label }}<template v-if="entry.request.season"> · {{ t('Season :number', { number: entry.request.season }) }} · {{ t(':imported/:total imported', { imported: entry.request.imported, total: entry.request.total }) }}</template></p>
                        <div class="wish-foot">
                            <span class="mx-status" :class="entry.voted ? 'is-ok' : 'is-off'"><Check v-if="entry.voted" :size="14" aria-hidden="true" />{{ votes(entry.votes) }}</span>
                            <Link v-if="entry.requestUrl" class="mx-btn mx-btn-small" :href="entry.requestUrl">{{ t('Request title') }}</Link>
                            <button class="mx-btn mx-btn-small" :class="{ 'mx-btn-primary': !entry.voted }" type="button" :aria-pressed="entry.voted" :disabled="vote.processing" @click="toggle(entry)">
                                {{ entry.voted ? t('Remove vote') : t('Vote') }}
                            </button>
                        </div>
                    </div>
                </li>
            </ul>
            <MxEmpty v-else :icon="Sparkles" :title="t('No wishes yet.')" :body="t('Be the first to suggest a title for the club.')">
                <button type="button" class="mx-btn mx-btn-primary" @click="writing = true">{{ t('Wish for a title') }}</button>
            </MxEmpty>
        </MxSection>

        <MxSection v-if="decided.length" :title="t('Recently decided')">
            <ul class="mx-grid wish-grid" style="--mx-col: 26rem">
                <li v-for="entry in decided" :id="'wish-' + entry.id" :key="entry.id" tabindex="-1" class="mx-card wish">
                    <MxPoster class="wish-poster" :src="entry.poster" :title="entry.title" :width="72" />
                    <div class="wish-body">
                        <strong class="wish-name">{{ entry.title }}<span v-if="entry.year" class="mx-muted"> · {{ entry.year }}</span></strong>
                        <p v-if="entry.answer" class="mx-muted mx-small">{{ entry.answer }}</p>
                        <p v-if="entry.request" class="mx-muted mx-small">{{ entry.request.server }} · {{ entry.request.label }}</p>
                        <div class="wish-foot"><MxStatus :status="entry.added ? 'active' : 'info'" :label="entry.status" /></div>
                    </div>
                </li>
            </ul>
        </MxSection>

        <MxDialog :open="writing" :title="t('Wish for a title')" @close="closeEditor">
            <form id="wish-form" class="mx-form wish-form" @submit.prevent="submit">
                <fieldset v-if="catalogTypes.length && !chosen" class="wish-find">
                    <legend>{{ t('Find a title') }}</legend>
                    <label v-if="catalogTypes.length > 1" class="mx-field"><span>{{ t('Type') }}</span><select v-model="type"><option value="movie">{{ t('Film') }}</option><option value="tv">{{ t('Series') }}</option></select></label>
                    <label class="mx-field"><span>{{ t('Search the catalogue') }}</span><input v-model="query" class="mx-input" type="search" maxlength="100" @keydown.enter.prevent="query.trim().length >= 2 && lookup()"></label>
                    <div><button class="mx-btn" type="button" :disabled="loading || query.trim().length < 2" @click="lookup">{{ loading ? t('Searching…') : t('Search') }}</button></div>
                    <p v-if="lookupError" class="mx-muted" role="status">{{ lookupError }}</p>
                    <p v-else-if="choices && !choices.length" class="mx-muted" role="status">{{ t('No matching titles.') }}</p>
                    <ul v-if="choices?.length" class="wish-choices">
                        <li v-for="title in choices" :key="title.key">
                            <button class="wish-choice" type="button" @click="select(title)">
                                <MxPoster :src="title.poster" :title="title.title" :width="40" />
                                <span>{{ title.title }}<template v-if="title.year"> · {{ title.year }}</template></span>
                            </button>
                        </li>
                    </ul>
                </fieldset>
                <div v-if="chosen" class="wish-chosen">
                    <MxPoster class="wish-poster" :src="chosen.poster" :title="chosen.title" :width="56" />
                    <strong>{{ chosen.title }}<template v-if="chosen.year"> · {{ chosen.year }}</template></strong>
                    <button type="button" class="mx-btn mx-btn-small" @click="select(null)">{{ t('Change title') }}</button>
                </div>
                <label v-else class="mx-field"><span>{{ catalogTypes.length ? t('Or enter the title manually') : t('Film or series') }}</span><input v-model.trim="form.title" class="mx-input" maxlength="150" required></label>
                <label class="mx-field"><span>{{ t('Note (optional)') }}</span><textarea v-model.trim="form.note" maxlength="500" rows="2"></textarea></label>
                <ul v-if="form.hasErrors" class="mx-error" role="alert"><li v-for="(error, field) in form.errors" :key="field">{{ error }}</li></ul>
            </form>
            <template #actions>
                <button type="button" class="mx-btn" @click="closeEditor">{{ t('Cancel') }}</button>
                <Link v-if="chosen?.requestUrl" class="mx-btn" :href="chosen.requestUrl">{{ t('Request instead') }}</Link>
                <button class="mx-btn mx-btn-primary" type="submit" form="wish-form" :disabled="form.processing">{{ t('Send wish') }}</button>
            </template>
        </MxDialog>
    </AppShell>
</template>

<style scoped>
.wish-grid { margin: 0; padding: 0; list-style: none; }
.wish { display: flex; gap: 1rem; align-items: flex-start; }
.wish-poster { flex: none; width: 4.5rem; }
.wish-body { display: grid; flex: 1; gap: .4rem; min-width: 0; align-content: start; }
.wish-body p { margin: 0; overflow-wrap: anywhere; }
.wish-name { overflow-wrap: anywhere; line-height: 1.3; }
.wish-foot { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-top: .25rem; }
.wish-foot .mx-btn-small { min-height: 2.75rem; }
.wish-form { max-width: none; }
.wish-find { display: grid; gap: .75rem; min-width: 0; margin: 0; padding: .9rem; border: 1px solid var(--mx-line); border-radius: var(--mx-radius-sm); }
.wish-find legend { padding: 0 .4rem; font-weight: 600; font-size: .875rem; }
.wish-choices { display: grid; gap: .25rem; max-height: 15rem; margin: 0; padding: 0; overflow: auto; list-style: none; }
.wish-choice { display: flex; align-items: center; gap: .75rem; width: 100%; min-height: 2.75rem; padding: .35rem; border: 1px solid transparent; border-radius: var(--mx-radius-sm); background: transparent; color: inherit; font: inherit; text-align: left; cursor: pointer; }
.wish-choice:hover { border-color: var(--mx-control); background: var(--mx-raised); }
.wish-choice :deep(.mx-poster) { flex: none; width: 2.5rem; }
.wish-chosen { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; }
.wish-chosen .wish-poster { width: 3.5rem; }
.wish-chosen strong { flex: 1; min-width: 8rem; overflow-wrap: anywhere; }
.wish li:focus-visible, .wish:focus-visible { outline: 2px solid var(--mx-accent-text); }
</style>
