<script setup>
import { ref, computed } from 'vue';
import MxPoster from '../member/MxPoster.vue';
import MxSkeleton from '../member/MxSkeleton.vue';
import MxStatus from '../member/MxStatus.vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    item: { type: Object, default: null },
});

const emit = defineEmits(['close']);

const isMobile = computed(() => typeof window !== 'undefined' && window.innerWidth < 768);

function close() {
    emit('close');
}
</script>

<template>
    <Teleport to="body">
        <div v-if="open" class="cm-overlay" @click.self="close">
            <aside class="cm-panel" :class="{ 'cm-sheet': isMobile }" role="dialog" aria-modal="true">
                <header class="cm-header">
                    <h2>{{ item?.title ?? 'Media' }}</h2>
                    <button type="button" class="cm-close" @click="close" aria-label="Close">×</button>
                </header>

                <div v-if="loading" class="cm-body">
                    <MxSkeleton />
                </div>

                <div v-else-if="item" class="cm-body">
                    <MxPoster v-if="item.poster" :src="item.poster" :title="item.title" />
                    <p v-if="item.type" class="cm-type">{{ item.type }}</p>

                    <section v-if="item.availability?.length" class="cm-section">
                        <h3>Availability</h3>
                        <ul>
                            <li v-for="(server, i) in item.availability" :key="i">
                                {{ server.server }} <MxStatus v-if="server.status" :status="server.status" />
                            </li>
                        </ul>
                    </section>

                    <section v-if="item.request" class="cm-section">
                        <h3>Request</h3>
                        <p>Status: {{ item.request.status }}</p>
                    </section>

                    <section v-if="item.history" class="cm-section">
                        <h3>History</h3>
                        <p>{{ item.history.plays }} plays</p>
                        <p v-if="item.history.last_watched">Last: {{ item.history.last_watched }}</p>
                    </section>

                    <footer v-if="item.actions?.length" class="cm-actions">
                        <button v-for="action in item.actions" :key="action" type="button" class="cm-action">
                            {{ action }}
                        </button>
                    </footer>
                </div>

                <div v-else class="cm-body">
                    <p>No details available.</p>
                </div>
            </aside>
        </div>
    </Teleport>
</template>

<style scoped src="../../../theme/components/shared/ContextualMedia.css"></style>
