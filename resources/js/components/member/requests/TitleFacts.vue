<script setup>
import { Play, Plus } from 'lucide-vue-next';
import { computed } from 'vue';
import { t } from '../../../support/i18n.js';
import MxNotice from '../MxNotice.vue';
import MxPoster from '../MxPoster.vue';
import MxSkeleton from '../MxSkeleton.vue';
import MxStatus from '../MxStatus.vue';

// What the dialog shows about a title, in whichever state it is: loading, failed, or loaded.
const props = defineProps({
    detail: Object, loading: Boolean, error: String, watchLinks: { type: Array, default: () => [] },
    canSubmit: Boolean, remaining: { type: Number, default: null }, direct: Boolean,
});
const emit = defineEmits(['retry', 'request']);

const facts = computed(() => {
    const d = props.detail;
    return [
        d.type === 'tv' ? t('Series') : t('Film'),
        d.year || null,
        d.runtime ? t(':minutes min', { minutes: d.runtime }) : null,
    ].filter(Boolean).join(' · ');
});
const state = computed(() => props.detail?.status);
// Why a requestable title still has no request button.
const blocked = computed(() => !props.canSubmit ? t('Activate your media access to send requests.')
    : props.remaining === 0 ? t('You have no requests left this week.') : null);
const label = computed(() => props.direct && props.detail?.type === 'tv' ? t('Choose missing episodes') : t('Request'));
</script>

<template>
    <div class="facts" aria-live="polite">
        <MxSkeleton v-if="loading" :lines="4" :label="t('Loading details…')" />
        <MxNotice v-else-if="error" tone="fail" :title="error">
            <template #actions><button class="mx-btn mx-btn-small" type="button" @click="emit('retry')">{{ t('Try again') }}</button></template>
        </MxNotice>
        <div v-else-if="detail" class="facts-body">
            <MxPoster :src="detail.poster" :title="detail.name" :width="120" />
            <div class="facts-text">
                <p class="mx-hint">{{ facts }}</p>
                <p v-if="detail.genres?.length" class="mx-hint">{{ detail.genres.join(' · ') }}</p>
                <p v-if="detail.overview" class="overview">{{ detail.overview }}</p>
                <p v-else class="mx-hint">{{ t('No description available.') }}</p>

                <div class="state">
                    <template v-if="state === 'available' || state === 'partial'">
                        <MxStatus :status="state === 'partial' ? 'processing' : 'ready'" :label="state === 'partial' ? t('Partly available') : t('On the server')" />
                        <ul v-if="watchLinks.length" class="watch" role="list">
                            <li v-for="server in watchLinks" :key="server.id">
                                <a class="mx-btn mx-btn-primary mx-btn-small" :href="server.watch" target="_blank" rel="noopener noreferrer"
                                    :aria-label="t('Watch :title on :server', { title: detail.name, server: server.name })"><Play :size="14" aria-hidden="true" />{{ t('Watch on :server', { server: server.name }) }}</a>
                            </li>
                        </ul>
                    </template>
                    <template v-else-if="state === 'requested'">
                        <MxStatus status="waiting" :label="t('Requested')" />
                        <p>{{ detail.requested_by_me ? t('You have asked for this title. It shows under My requests.') : t('Someone in the club has asked for this title.') }}</p>
                    </template>
                    <template v-else-if="state === 'requestable'">
                        <MxStatus status="info" :label="t('Not on the server yet')" />
                        <p v-if="blocked" class="blocked">{{ blocked }}</p>
                        <button v-else class="mx-btn mx-btn-primary" type="button" @click="emit('request')"><Plus :size="16" aria-hidden="true" />{{ label }}</button>
                    </template>
                    <template v-else>
                        <MxStatus status="unavailable" :label="t('Cannot be requested right now')" />
                        <p>{{ t('This title is not out yet, or cannot be requested here.') }}</p>
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.facts-body { display: grid; grid-template-columns: minmax(0, 7.5rem) minmax(0, 1fr); gap: 1rem; align-items: start; }
.facts-text { display: grid; gap: .6rem; min-width: 0; }
.facts-text p { margin: 0; }
.overview { line-height: 1.55; }
.state { display: grid; gap: .5rem; justify-items: start; }
.watch { display: flex; gap: .4rem; flex-wrap: wrap; margin: 0; padding: 0; list-style: none; }
.blocked { color: var(--mx-muted); }
@media (max-width: 30rem) { .facts-body { grid-template-columns: 1fr; } .facts-body :deep(.mx-poster) { max-width: 7.5rem; } }
</style>
