<script setup>
import { Link } from '@inertiajs/vue3';
import { mark, t } from '../support/i18n.js';

defineProps({ access: Object, url: String, settingsUrl: String, showServers: { type: Boolean, default: true } });

const states = {
    enabled: mark('Enabled'),
    not_allowed: mark('Not enabled for this account'),
    inactive: mark('Membership is inactive'),
    no_access: mark('Waiting for active media access'),
    no_destination: mark('No request destination available'),
    quota_exhausted: mark('No requests remaining'),
};
const serverStates = {
    pending: mark('Waiting for the member to finish setup'),
    disabled: mark('Media access disabled'),
    unavailable: mark('Media server disabled'),
};
</script>

<template>
    <section class="surface section" aria-labelledby="request-access">
        <div class="section-heading">
            <h2 id="request-access" tabindex="-1">{{ t('Request access') }}</h2>
            <span class="pill" :class="{ good: access.state === 'enabled' }">{{ t(states[access.state]) }}</span>
        </div>
        <dl v-if="access.allowed" class="access-details">
            <dt>{{ t('Shared weekly quota') }}</dt>
            <dd>{{ access.limit ?? t('Unlimited') }}</dd>
            <template v-if="access.allowed && access.limit !== null">
                <dt>{{ t('Remaining') }}</dt><dd>{{ access.remaining }}</dd>
            </template>
        </dl>
        <slot />
        <ul v-if="showServers && access.servers.length" class="lines request-servers">
            <li v-for="server in access.servers" :key="server.id">
                <div>
                    <strong>{{ server.name }}</strong>
                    <span>{{ t(serverStates[server.state] ?? 'Active media access') }}</span>
                </div>
            </li>
        </ul>
        <p v-if="access.seerr" class="muted">{{ t('Seerr handles requests for the club and checks your linked account when you submit one.') }}</p>
        <div v-if="url || settingsUrl" class="row-actions request-links">
            <Link v-if="url" class="button secondary" :href="url">{{ t('Open requests') }}</Link>
            <Link v-if="settingsUrl" class="text-link" :href="settingsUrl">{{ t('Request settings') }}</Link>
        </div>
    </section>
</template>

<style scoped>
.section-heading { flex-wrap: wrap; }
.request-servers, .request-links { margin-top: .85rem; }
</style>
