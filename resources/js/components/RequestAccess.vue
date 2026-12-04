<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ access: Object, url: String, settingsUrl: String, showServers: { type: Boolean, default: true } });

const states = {
    enabled: 'Enabled',
    not_allowed: 'Not enabled for this account',
    inactive: 'Membership is inactive',
    no_access: 'Waiting for active media access',
    no_destination: 'No request destination available',
    quota_exhausted: 'No requests remaining',
};
const serverStates = {
    pending: 'Waiting for the member to finish setup',
    disabled: 'Media access disabled',
    unavailable: 'Media server disabled',
};
const types = { movie: 'Films', tv: 'Series' };
</script>

<template>
    <section class="surface section" aria-labelledby="request-access">
        <div class="section-heading">
            <h2 id="request-access" tabindex="-1">Request access</h2>
            <span class="pill" :class="{ good: access.state === 'enabled' }">{{ states[access.state] }}</span>
        </div>
        <dl v-if="access.allowed" class="access-details">
            <dt>Shared weekly quota</dt>
            <dd>{{ access.limit ?? 'Unlimited' }}</dd>
            <template v-if="access.allowed && access.limit !== null">
                <dt>Remaining</dt><dd>{{ access.remaining }}</dd>
            </template>
        </dl>
        <slot />
        <ul v-if="showServers && access.servers.length" class="lines request-servers">
            <li v-for="server in access.servers" :key="server.id">
                <div>
                    <strong>{{ server.name }}</strong>
                    <span v-if="serverStates[server.state]">{{ serverStates[server.state] }}</span>
                    <span v-if="server.types.length">{{ server.types.map(type => types[type]).join(' · ') }}</span>
                    <span v-else>No direct requests configured</span>
                </div>
            </li>
        </ul>
        <p v-if="access.seerr" class="muted">Seerr is configured separately and checks the linked account when a request is sent.</p>
        <div v-if="url || settingsUrl" class="row-actions request-links">
            <Link v-if="url" class="button secondary" :href="url">Open requests</Link>
            <Link v-if="settingsUrl" class="text-link" :href="settingsUrl">Request settings</Link>
        </div>
    </section>
</template>

<style scoped>
.section-heading { flex-wrap: wrap; }
.request-servers, .request-links { margin-top: .85rem; }
</style>
