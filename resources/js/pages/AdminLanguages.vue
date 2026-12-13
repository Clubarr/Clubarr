<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { Download, Languages, Store } from '../../theme/icons.js';
import { computed } from 'vue';
import AppShell from '../components/AppShell.vue';
import EmptyState from '../components/admin/EmptyState.vue';
import Meter from '../components/admin/Meter.vue';
import Notice from '../components/admin/Notice.vue';
import PageHeader from '../components/admin/PageHeader.vue';
import Panel from '../components/admin/Panel.vue';
import { number } from '../support/format.js';
import { mark, t } from '../support/i18n.js';

const props = defineProps({
    site: Object, viewer: Object, urls: Object, current: String, languages: Array, siteLanguage: String, newMembers: String,
    packs: Array, bundledPacks: Array, installBundled: String,
});
const SOURCES = { core: mark('Built in'), pack: mark('Language pack') };
const form = useForm({ enabled: props.languages.filter(l => l.enabled).map(l => l.code), site: props.siteLanguage, newMembers: props.newMembers || '' });
const options = computed(() => props.languages.filter(l => form.enabled.includes(l.code)));
const save = () => form.post(props.urls.save, { preserveScroll: true });
const install = id => router.post(props.installBundled, { id }, { preserveScroll: true });
const marketplace = computed(() => (props.urls.plugins ? `${props.urls.plugins.replace(/\/$/, '')}/marketplace?type=language` : null));
</script>

<template>
    <AppShell :title="t('Languages')" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <div class="cx-auto">
            <PageHeader :eyebrow="t('Settings')" :title="t('Languages')" :description="t('Which languages members can choose, and which one Clubarr uses by default.')">
                <Link v-if="marketplace" class="cx-btn" :href="marketplace"><Store data-icon-role="inline" aria-hidden="true" /> {{ t('Find language packs') }}</Link>
            </PageHeader>
            <Notice />
            <form @submit.prevent="save">
                <Panel :title="t('Languages')" :icon="Languages" flush>
                    <div class="cx-table-wrap">
                        <table>
                            <thead><tr><th scope="col">{{ t('On') }}</th><th scope="col">{{ t('Language') }}</th><th scope="col">{{ t('Source') }}</th><th scope="col">{{ t('Translated') }}</th><th scope="col" class="is-num">{{ t('Members') }}</th></tr></thead>
                            <tbody>
                                <tr v-for="l in languages" :key="l.code">
                                    <td>
                                        <input v-model="form.enabled" type="checkbox" :value="l.code" :disabled="l.code === form.site" :aria-describedby="l.code === form.site ? 'site-lock' : undefined" :aria-label="t('Turn on :name', { name: l.name })">
                                    </td>
                                    <td><strong>{{ l.name }}</strong> <span class="cx-mono">{{ l.code }}</span></td>
                                    <td>{{ t(SOURCES[l.source] ?? l.source) }}</td>
                                    <td class="language-coverage"><span class="language-meter-row"><Meter :value="l.coverage" :label="t('Translated: :language', { language: l.name })" class="language-meter" /><span>{{ Math.round(l.coverage * 10) / 10 }}%</span></span></td>
                                    <td class="is-num">{{ number(l.members) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p id="site-lock" class="cx-hint language-lock">{{ t('The site language cannot be turned off. Choose another site language first.') }}</p>
                    <template #footer>
                        <div class="cx-form-grid language-form">
                            <label class="cx-field">{{ t('Site language') }}
                                <select v-model="form.site"><option v-for="l in options" :key="l.code" :value="l.code">{{ l.name }}</option></select>
                                <small v-if="form.errors.site" class="cx-error" role="alert">{{ form.errors.site }}</small>
                            </label>
                            <label class="cx-field">{{ t('Language for new members') }}
                                <select v-model="form.newMembers"><option value="">{{ t('Same as the site language') }}</option><option v-for="l in options" :key="l.code" :value="l.code">{{ l.name }}</option></select>
                                <small v-if="form.errors.newMembers" class="cx-error" role="alert">{{ form.errors.newMembers }}</small>
                            </label>
                            <small v-if="form.errors.enabled" class="cx-error" role="alert">{{ form.errors.enabled }}</small>
                            <div><button class="cx-btn is-primary" :disabled="form.processing || !form.enabled.length">{{ t('Save languages') }}</button></div>
                        </div>
                    </template>
                </Panel>
            </form>

            <Panel :title="t('Language packs')" :description="t('A language pack is data only: it contains translations and no code.')" :icon="Languages" flush>
                <ul v-if="packs.length || bundledPacks.length" class="cx-list">
                    <li v-for="p in packs" :key="p.id">
                        <div class="cx-list-main">
                            <Link v-if="p.url" class="cx-link" :href="p.url">{{ p.name }}</Link><strong v-else>{{ p.name }}</strong>
                            <span>{{ p.code }} · {{ t('version :version', { version: p.version }) }}</span>
                        </div>
                        <span class="cx-chip">{{ p.state === 'enabled' ? t('On') : t('Off') }}</span>
                    </li>
                    <li v-for="b in bundledPacks" :key="b.id">
                        <div class="cx-list-main"><strong>{{ b.name }}</strong><span>{{ b.code }} · {{ t('version :version', { version: b.version }) }} · {{ t('ships with Clubarr') }}</span></div>
                        <button type="button" class="cx-btn is-sm" :disabled="form.processing" @click="install(b.id)"><Download data-icon-role="hint" aria-hidden="true" /> {{ t('Install') }}<span class="sr-only"> {{ b.name }}</span></button>
                    </li>
                </ul>
                <EmptyState v-else :icon="Languages" :title="t('No language packs installed')" :text="t('Find more in the marketplace.')" />
            </Panel>
        </div>
    </AppShell>
</template>

<style scoped src="../../theme/pages/AdminLanguages.css"></style>
