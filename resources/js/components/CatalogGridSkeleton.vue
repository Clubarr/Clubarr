<script setup>
// Placeholder cards while the catalogue search runs, in the same grid and shape
// as the real results, so the section does not jump when they arrive.
defineProps({ count: { type: Number, default: 6 } });
</script>

<template>
    <div class="catalog-grid" role="status" aria-label="Searching the catalogue">
        <div v-for="n in count" :key="n" class="sk-card">
            <div class="skeleton sk-poster"></div>
            <div class="sk-body"><i class="skeleton"></i><i class="skeleton"></i></div>
        </div>
    </div>
</template>

<style scoped>
.catalog-grid { display: grid; gap: .9rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 11rem), 1fr)); }
.sk-card { border: 1px solid var(--line); border-radius: 1rem; overflow: hidden; }
.sk-poster { aspect-ratio: 2 / 3; }
.sk-body { padding: .8rem .85rem .9rem; display: grid; gap: .45rem; }
.sk-body i { display: block; height: .6rem; }
.sk-body i:first-child { width: 80%; }
.sk-body i:last-child { width: 45%; }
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
