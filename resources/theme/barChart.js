import { computed } from 'vue';

export const barFrame = { initial: 600, minimum: 240, labelOffset: 6, baseline: 3, inset: 5 };

export function barLayout(props, width, scaleMax) {
    const W = computed(() => width.value);
    const pad = { top: 8, right: 4, bottom: 20, left: 30 };
    const plotH = computed(() => props.height - pad.top - pad.bottom);
    const totals = computed(() => props.data.map(d => props.series.reduce((sum, s) => sum + (Number(d.values?.[s.key]) || 0), 0)));
    const max = computed(() => scaleMax(Math.max(0, ...totals.value)));
    const ticks = computed(() => [0, 1, 2, 3, 4].map(i => (max.value / 4) * i));
    const slot = computed(() => (W.value - pad.left - pad.right) / Math.max(1, props.data.length));
    const barW = computed(() => Math.max(3, Math.min(28, slot.value * 0.56)));
    const y = v => pad.top + plotH.value - (v / max.value) * plotH.value;
    const labelEvery = computed(() => Math.ceil(props.data.length / Math.max(2, Math.floor((W.value - pad.left) / 56))));

    /** Rounded top only on the highest part of a stack, flat at the baseline. */
    function path(x, top, bottom, w, rounded) {
        const h = bottom - top;
        if (h <= 0) return '';
        const r = rounded ? Math.min(4, w / 2, h) : 0;
        return `M${x},${bottom}V${top + r}${r ? `Q${x},${top} ${x + r},${top}` : ''}H${x + w - r}${r ? `Q${x + w},${top} ${x + w},${top + r}` : ''}V${bottom}Z`;
    }

    const bars = computed(() => props.data.map((d, i) => {
        const x = pad.left + slot.value * i + (slot.value - barW.value) / 2;
        let base = 0;
        const parts = [];
        const present = props.series.filter(s => (Number(d.values?.[s.key]) || 0) > 0);
        present.forEach((s, index) => {
            const v = Number(d.values[s.key]);
            const bottom = y(base) - (index > 0 ? 2 : 0);
            base += v;
            const top = y(base);
            parts.push({ key: s.key, tone: s.tone, d: path(x, Math.min(top, bottom), bottom, barW.value, index === present.length - 1) });
        });
        return { i, x, label: d.label, total: totals.value[i], parts, cx: x + barW.value / 2 };
    }));
    return { W, pad, plotH, ticks, slot, y, labelEvery, bars };
}
