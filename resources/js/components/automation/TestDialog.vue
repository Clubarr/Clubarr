<script setup>
import { FlaskConical, Play, Search, X } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { t } from '../../support/i18n.js';

// Test a workflow: pick a member (optional) and dry-run, or run for real when it is on.
const props = defineProps({ open: Boolean, membersUrl: String, enabled: Boolean, dirty: Boolean, busy: Boolean, error: String });
const emit = defineEmits(['run', 'close']);
const dialog = ref(null);
const query = ref('');
const members = ref([]);
const member = ref(null);
const searching = ref(false);
let timer;
let pending;

watch(() => props.open, open => {
    if (!dialog.value) return;
    if (open && !dialog.value.open) dialog.value.showModal?.();
    if (!open && dialog.value.open) dialog.value.close();
}, { flush: 'post' });

watch(query, value => {
    clearTimeout(timer);
    timer = setTimeout(async () => {
        pending?.abort();
        if (value.trim().length < 2) { members.value = []; return; }
        const request = pending = new AbortController();
        searching.value = true;
        try {
            const response = await fetch(`${props.membersUrl}?${new URLSearchParams({ q: value.trim() })}`, { headers: { Accept: 'application/json' }, signal: request.signal });
            if (response.ok) members.value = (await response.json()).members ?? [];
        } catch { /* a newer search replaced this one, or offline */ } finally {
            if (pending === request) searching.value = false;
        }
    }, 300);
});
const go = dry => emit('run', { dry, member: member.value });
</script>

<template>
    <dialog ref="dialog" class="cx-dialog" :aria-label="t('Test this workflow')" @close="emit('close')" @cancel.prevent="emit('close')">
        <div class="cx-dialog-head"><h2>{{ t('Test this workflow') }}</h2><button type="button" class="cx-icon-btn" :aria-label="t('Close')" @click="emit('close')"><X :size="17" /></button></div>
        <div class="cx-dialog-body">
            <p v-if="dirty" class="cx-notice is-warn" role="note">{{ t('The test uses the saved version. Save your changes first to test them.') }}</p>
            <p class="cx-hint">{{ t('A dry-run shows what each step would do without changing anything.') }}</p>
            <div class="wb-field">
                <label class="cx-field" for="wb-member-q">{{ t('Member (optional)') }}</label>
                <div class="wb-search"><Search :size="15" aria-hidden="true" /><input id="wb-member-q" v-model="query" type="search" :placeholder="t('Search by name or email')" autocomplete="off"></div>
            </div>
            <p v-if="member" class="cx-hint" role="status">{{ t('Testing with :name', { name: member.name }) }} <button type="button" class="cx-btn is-sm is-ghost" @click="member = null">{{ t('Clear') }}</button></p>
            <p v-if="searching" class="cx-hint" role="status">{{ t('Searching…') }}</p>
            <fieldset v-if="members.length" class="wb-fieldset wb-members">
                <legend class="sr-only">{{ t('Members found') }}</legend>
                <label v-for="m in members" :key="m.id" class="cx-check"><input v-model="member" type="radio" name="wb-member" :value="m"><span>{{ m.name }}<small v-if="m.email" class="cx-hint"> · {{ m.email }}</small></span></label>
            </fieldset>
            <p v-if="error" class="cx-notice is-fail" role="alert">{{ error }}</p>
        </div>
        <div class="cx-dialog-foot">
            <button type="button" class="cx-btn" @click="emit('close')">{{ t('Cancel') }}</button>
            <button type="button" class="cx-btn" :class="{ 'is-primary': !enabled }" :disabled="busy" @click="go(true)"><FlaskConical :size="15" /> {{ t('Dry-run') }}</button>
            <button v-if="enabled" type="button" class="cx-btn is-primary" :disabled="busy" @click="go(false)"><Play :size="15" /> {{ t('Run for real') }}</button>
        </div>
    </dialog>
</template>

<style>
.wb-members { display: grid; gap: .1rem; max-height: 12rem; overflow: auto; }
.wb-members .cx-check { min-height: 2.75rem; align-items: center; }
</style>
