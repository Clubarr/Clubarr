<script setup>
import { Link } from '@inertiajs/vue3';
import { CalendarDays, Play, Search, Sparkles, Tv } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps({
    viewer: Object, urls: Object, expires: String, expired: Boolean,
    accounts: { type: Array, default: () => [] }, requestQuota: Object, resumeTop: Object,
});

const words = computed(() => `Welcome back, ${props.viewer.name}`.split(' '));
const activeServers = computed(() => props.accounts.filter(account => account.status === 'active').length);
</script>

<template>
    <section class="hero">
        <div class="hero-art" aria-hidden="true"><i></i><i></i><i></i></div>
        <div class="hero-scrim" aria-hidden="true"></div>

        <p class="eyebrow">Your club</p>
        <h1>
            <span
                v-for="(word, index) in words" :key="index" class="word"
                :style="{ animationDelay: 0.06 + index * 0.07 + 's' }"
            >{{ word }}</span>
        </h1>

        <div class="hero-meta">
            <span v-if="expires" class="chip">
                <CalendarDays :size="14" /> {{ expired ? 'Access ended' : 'Access ends' }} {{ expires }}
            </span>
            <span v-if="activeServers" class="chip">
                <Tv :size="14" /> {{ activeServers }} {{ activeServers === 1 ? 'server' : 'servers' }}
            </span>
            <span v-if="requestQuota?.canSubmit && requestQuota.remaining !== null" class="chip">
                <Sparkles :size="14" /> {{ requestQuota.remaining }} {{ requestQuota.remaining === 1 ? 'request left' : 'requests left' }}
            </span>
        </div>

        <div class="hero-actions">
            <a v-if="resumeTop" class="button primary" :href="resumeTop.watch" target="_blank" rel="noopener noreferrer">
                <Play :size="16" /> Resume {{ resumeTop.title }}
            </a>
            <Link v-if="urls.find" class="button" :class="resumeTop ? 'secondary' : 'primary'" :href="urls.find">
                <Search :size="16" /> Where can I watch it?
            </Link>
        </div>
    </section>
</template>

<style scoped>
.hero {
    position: relative; overflow: hidden; isolation: isolate;
    border: 1px solid color-mix(in srgb, var(--accent) 26%, var(--line));
    border-radius: 1.1rem; padding: clamp(1.4rem, 3.4vw, 2.8rem);
    min-height: 15.5rem; display: flex; flex-direction: column; justify-content: flex-end; gap: 1rem;
}
.hero-art { position: absolute; inset: 0; z-index: -2; opacity: .92; }
.hero-art i { position: absolute; inset: -18%; display: block; filter: blur(54px) saturate(1.25); }
.hero-art i:nth-child(1) { background: radial-gradient(46% 64% at 80% 10%, color-mix(in srgb, var(--accent) 95%, transparent), transparent 68%); }
.hero-art i:nth-child(2) { background: radial-gradient(44% 58% at 12% 92%, color-mix(in srgb, var(--accent) 42%, var(--panel)), transparent 70%); }
.hero-art i:nth-child(3) { background: radial-gradient(30% 40% at 52% 30%, rgba(255, 255, 255, .13), transparent 70%); }
.hero-scrim {
    position: absolute; inset: 0; z-index: -1;
    background: linear-gradient(to top, var(--base) 4%, color-mix(in srgb, var(--base) 72%, transparent) 46%, transparent 92%),
        radial-gradient(120% 120% at 50% 0%, transparent 40%, color-mix(in srgb, var(--base) 65%, transparent));
}
.hero .eyebrow { margin: 0; }
.hero h1 { display: flex; flex-wrap: wrap; gap: 0 .28em; }
.word { display: inline-block; animation: rise .6s cubic-bezier(.16, 1, .3, 1) backwards; }
@keyframes rise { from { opacity: 0; translate: 0 .45em; } }
.hero-meta { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
.chip {
    display: inline-flex; align-items: center; gap: .42rem; padding: .34rem .64rem; border-radius: 99px;
    border: 1px solid var(--line); background: color-mix(in srgb, var(--base) 70%, transparent);
    font-size: .79rem; font-weight: 620;
}
.chip svg { color: var(--accent); flex: none; }
.hero-actions { display: flex; flex-wrap: wrap; gap: .6rem; margin-top: .15rem; }

@media (prefers-reduced-motion: reduce) {
    .word { animation: none; }
}
</style>
