<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import MxNotice from './MxNotice.vue';
import { t } from '../../support/i18n.js';

const props = defineProps({ announcement: { type: Object, required: true }, preview: Boolean });
const form = useForm({});
const tone = computed(() => ({ warning: 'warn', critical: 'fail' })[props.announcement.type] ?? 'info');
const kind = computed(() => {
    switch (props.announcement.type) {
        case 'news': return t('News');
        case 'warning': return t('Warning');
        case 'critical': return t('Critical');
        default: return t('Information');
    }
});
</script>

<template>
    <MxNotice :tone="tone" :title="announcement.title">
        <p class="mx-small">{{ kind }}</p>
        <p class="announcement-body">{{ announcement.body }}</p>
        <template v-if="announcement.dismissUrl && !preview" #actions>
            <button type="button" class="mx-btn mx-btn-small" :disabled="form.processing" @click="form.post(announcement.dismissUrl, { preserveScroll: true })">{{ t('Dismiss announcement') }}</button>
        </template>
    </MxNotice>
</template>

<style scoped src="../../../theme/components/member/AnnouncementBanner.css"></style>
