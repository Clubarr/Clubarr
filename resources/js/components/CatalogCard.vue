<script setup>
import { Clapperboard, Play, Plus } from 'lucide-vue-next';

defineProps({
    title: Object,
    label: String,
    state: String,
    stateGood: Boolean,
    showState: Boolean,
    inProgress: Boolean,
    watchLinks: { type: Array, default: () => [] },
    canRequest: Boolean,
    requestLabel: String,
    busy: Boolean,
});
defineEmits(['request']);
</script>

<template>
    <article class="catalog-card">
        <div class="poster">
            <Clapperboard class="poster-fallback" :size="26" aria-hidden="true" />
            <img v-if="title.poster" :key="title.poster" :src="title.poster" alt="" loading="lazy" decoding="async"
                @error="$event.target.hidden = true">
        </div>

        <div class="body">
            <h3>{{ title.title }}</h3>
            <p class="muted">{{ label }}<template v-if="title.year"> · {{ title.year }}</template></p>
            <span v-if="showState" class="pill state" :class="{ good: stateGood }">{{ state }}</span>
            <span v-if="inProgress" class="pill state">Episodes in progress</span>

            <ul v-if="watchLinks.length" class="destinations">
                <li v-for="server in watchLinks" :key="server.id">
                    <a class="text-link" :aria-label="`Watch ${title.title} on ${server.name}`"
                        :href="server.watch" target="_blank" rel="noopener noreferrer">
                        <Play :size="14" /> Watch on {{ server.name }}
                    </a>
                </li>
            </ul>

            <button v-if="canRequest" class="button secondary request" type="button" :disabled="busy"
                :aria-label="`Request ${title.title}`" @click="$emit('request')">
                <Plus :size="16" /> {{ requestLabel }}
            </button>
        </div>
    </article>
</template>

<style scoped>
.catalog-card {
    display: grid; grid-template-rows: auto 1fr; min-width: 0;
    border: 1px solid var(--line); border-radius: 1rem; overflow: hidden; background: var(--panel);
    transition: transform .26s cubic-bezier(.16, 1, .3, 1), border-color .26s ease, box-shadow .26s ease;
}
.catalog-card:hover, .catalog-card:focus-within {
    transform: translateY(-3px);
    border-color: color-mix(in srgb, var(--accent) 38%, var(--line));
    box-shadow: 0 18px 40px -24px rgba(0, 0, 0, .85);
}
.poster {
    position: relative; display: grid; place-items: center; aspect-ratio: 2 / 3; overflow: hidden;
    background: color-mix(in srgb, var(--accent) 9%, var(--panel));
}
.poster img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
/* Behind the image while it loads, and left in place when a poster cannot be fetched. */
.poster-fallback { position: absolute; color: color-mix(in srgb, var(--accent) 45%, transparent); }
.state { margin-top: .35rem; justify-self: start; white-space: normal; text-align: start; line-height: 1.35; }
.body { display: grid; align-content: start; gap: .3rem; padding: .8rem .85rem .9rem; min-width: 0; }
.body h3 { margin: 0; font-size: 1rem; overflow-wrap: anywhere; }
.body p { margin: 0; }
.destinations { display: grid; gap: .4rem; margin: .35rem 0 0; padding: .5rem 0 0; list-style: none; border-top: 1px solid var(--line); }
.destinations .text-link { justify-self: start; text-align: left; }
.request { margin-top: .55rem; justify-self: start; }

@media (prefers-reduced-motion: reduce) {
    .catalog-card { transition: none; }
}
</style>
