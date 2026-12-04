<script setup>
import { Clapperboard, Play } from 'lucide-vue-next';

defineProps({ items: { type: Array, default: () => [] } });
</script>

<template>
    <div class="rail">
        <article
            v-for="(item, index) in items" :key="item.key" class="card"
            :style="{ animationDelay: index * 0.07 + 's' }"
        >
            <a class="thumb" :href="item.watch" target="_blank" rel="noopener noreferrer"
                :aria-label="'Open ' + item.title + ' on ' + item.server">
                <Clapperboard class="thumb-fallback" :size="26" aria-hidden="true" />
                <img :src="item.poster" alt="" loading="lazy" decoding="async" @error="$event.target.remove()">
                <span class="play" aria-hidden="true"><Play :size="20" /></span>
                <span class="bar"><i :style="{ width: item.percent + '%' }"></i></span>
            </a>
            <div class="card-body">
                <strong>{{ item.title }}</strong>
                <span class="muted">{{ item.server }} · {{ item.percent }}% watched</span>
            </div>
        </article>
    </div>
</template>

<style scoped>
.rail { display: flex; gap: .9rem; overflow-x: auto; padding: .2rem .2rem 1rem; scroll-snap-type: x mandatory; scrollbar-width: thin; }
.rail::-webkit-scrollbar { height: 6px; }
.rail::-webkit-scrollbar-thumb { background: var(--line); border-radius: 99px; }
.card {
    animation: card-in .5s cubic-bezier(.16, 1, .3, 1) backwards;
    flex: 0 0 15.5rem; scroll-snap-align: start; border: 1px solid var(--line); border-radius: 1rem;
    overflow: hidden; background: var(--panel);
    transition: transform .3s cubic-bezier(.16, 1, .3, 1), border-color .3s ease, box-shadow .3s ease, opacity .3s ease;
}
.rail:hover .card { opacity: .62; }
.rail .card:hover, .rail .card:focus-within {
    opacity: 1; transform: translateY(-5px);
    border-color: color-mix(in srgb, var(--accent) 42%, var(--line));
    box-shadow: 0 18px 40px -22px rgba(0, 0, 0, .85);
}
.thumb {
    position: relative; display: grid; place-items: center; aspect-ratio: 16 / 9; overflow: hidden;
    background: color-mix(in srgb, var(--accent) 10%, var(--panel));
}
.thumb img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
/* Shown through the image while it loads, and left in place if the server cannot be reached. */
.thumb-fallback { position: absolute; color: color-mix(in srgb, var(--accent) 45%, transparent); }
.thumb::after { content: ""; position: absolute; inset: 0; background: linear-gradient(to top, rgba(0, 0, 0, .72), transparent 58%); }
.play {
    position: relative; z-index: 1; display: grid; place-items: center; width: 3rem; height: 3rem; border-radius: 50%;
    color: #fff; background: rgba(0, 0, 0, .45); border: 1px solid rgba(255, 255, 255, .26);
    opacity: 0; transform: scale(.82); transition: opacity .25s ease, transform .3s cubic-bezier(.16, 1, .3, 1);
}
.card:hover .play, .card:focus-within .play { opacity: 1; transform: scale(1); }
.bar { position: absolute; left: 0; right: 0; bottom: 0; z-index: 1; height: 3px; background: rgba(255, 255, 255, .18); }
.bar i { display: block; height: 100%; background: var(--accent); transition: width 1s cubic-bezier(.16, 1, .3, 1); }
.card-body { padding: .72rem .8rem .85rem; display: grid; gap: .18rem; }
.card-body strong { font-size: .93rem; font-weight: 680; overflow-wrap: anywhere; }

@keyframes card-in { from { opacity: 0; translate: 0 16px; scale: .97; } }

@media (prefers-reduced-motion: reduce) {
    .card, .play, .bar i { transition: none; }
    .card { animation: none; }
}
</style>
