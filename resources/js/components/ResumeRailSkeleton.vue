<script setup>
// The <Deferred> fallback for the rail: the same shape as a card, so nothing jumps when the data lands.
defineProps({ count: { type: Number, default: 3 } });
</script>

<template>
    <div class="rail" role="status" aria-label="Loading viewing progress">
        <div v-for="n in count" :key="n" class="sk-card">
            <div class="skeleton sk-thumb"></div>
            <div class="sk-lines"><i class="skeleton"></i><i class="skeleton"></i></div>
        </div>
    </div>
</template>

<style scoped>
.rail { display: flex; gap: .9rem; overflow: hidden; padding: .2rem .2rem 1rem; }
.sk-card { flex: 0 0 15.5rem; border: 1px solid var(--line); border-radius: 1rem; overflow: hidden; }
.sk-thumb { aspect-ratio: 16 / 9; }
.sk-lines { padding: .72rem .8rem .85rem; display: grid; gap: .45rem; }
.sk-lines i { display: block; height: .6rem; }
.sk-lines i:first-child { width: 76%; }
.sk-lines i:last-child { width: 44%; }
.skeleton {
    position: relative; overflow: hidden; border-radius: .35rem;
    background: color-mix(in srgb, var(--base), white 6%);
}
.skeleton::after {
    content: ""; position: absolute; inset: 0; transform: translateX(-100%);
    background: linear-gradient(90deg, transparent, color-mix(in srgb, var(--foreground) 7%, transparent), transparent);
    animation: sweep 1.5s infinite;
}
@keyframes sweep { to { transform: translateX(100%); } }

@media (prefers-reduced-motion: reduce) {
    .skeleton::after { animation: none; }
}
</style>
