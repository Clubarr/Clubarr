<script setup>
import { useForm } from '@inertiajs/vue3';
import { t } from '../../support/i18n.js';

// The member's own billing details (receipts and tax country). Saved encrypted on the server.
const props = defineProps({ profile: Object, countries: Array });
const p = props.profile ?? {};
const form = useForm({ name: p.name ?? '', company: p.company ?? '', line1: p.line1 ?? '', line2: p.line2 ?? '', postal_code: p.postal_code ?? '', city: p.city ?? '', country: p.country ?? '', vat_id: p.vat_id ?? '' });
const save = () => form.post('/store/billing-profile', { preserveScroll: true });
</script>

<template>
    <form class="bp-form" novalidate @submit.prevent="save">
        <label class="mx-field bp-wide"><span>{{ t('Full name') }}</span>
            <input v-model="form.name" class="mx-input" required maxlength="120" autocomplete="name" :aria-invalid="!!form.errors.name">
            <small v-if="form.errors.name" class="mx-error">{{ form.errors.name }}</small></label>
        <label class="mx-field bp-wide"><span>{{ t('Company (optional)') }}</span>
            <input v-model="form.company" class="mx-input" maxlength="120" autocomplete="organization"></label>
        <label class="mx-field bp-wide"><span>{{ t('Address') }}</span>
            <input v-model="form.line1" class="mx-input" required maxlength="120" autocomplete="address-line1" :aria-invalid="!!form.errors.line1">
            <small v-if="form.errors.line1" class="mx-error">{{ form.errors.line1 }}</small></label>
        <label class="mx-field bp-wide"><span>{{ t('Address line 2 (optional)') }}</span>
            <input v-model="form.line2" class="mx-input" maxlength="120" autocomplete="address-line2"></label>
        <label class="mx-field"><span>{{ t('Postal code') }}</span>
            <input v-model="form.postal_code" class="mx-input" required maxlength="20" autocomplete="postal-code" :aria-invalid="!!form.errors.postal_code">
            <small v-if="form.errors.postal_code" class="mx-error">{{ form.errors.postal_code }}</small></label>
        <label class="mx-field"><span>{{ t('City') }}</span>
            <input v-model="form.city" class="mx-input" required maxlength="80" autocomplete="address-level2" :aria-invalid="!!form.errors.city">
            <small v-if="form.errors.city" class="mx-error">{{ form.errors.city }}</small></label>
        <label class="mx-field"><span>{{ t('Country') }}</span>
            <select v-model="form.country" class="mx-input" required autocomplete="country" :aria-invalid="!!form.errors.country">
                <option value="" disabled>{{ t('Choose…') }}</option>
                <option v-for="c in countries" :key="c.code" :value="c.code">{{ c.name }}</option>
            </select>
            <small v-if="form.errors.country" class="mx-error">{{ form.errors.country }}</small></label>
        <label class="mx-field"><span>{{ t('VAT number (optional)') }}</span>
            <input v-model="form.vat_id" class="mx-input" maxlength="20" autocomplete="off" placeholder="DK12345678" :aria-invalid="!!form.errors.vat_id">
            <small v-if="form.errors.vat_id" class="mx-error">{{ form.errors.vat_id }}</small></label>
        <div class="bp-wide bp-actions">
            <button class="mx-btn mx-btn-primary" :disabled="form.processing">{{ t('Save billing details') }}</button>
            <span v-if="form.recentlySuccessful" class="mx-hint" role="status">{{ t('Saved.') }}</span>
        </div>
    </form>
</template>

<style scoped>
.bp-form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem 1rem; max-width: 44rem; }
.bp-wide { grid-column: 1 / -1; }
.bp-actions { display: flex; align-items: center; gap: .75rem; }
@media (max-width: 36rem) { .bp-form { grid-template-columns: minmax(0, 1fr); } }
</style>
