<script setup>
defineProps({ title: String, description: String, icon: [Object, Function], flush: Boolean, tag: { type: String, default: 'section' } });
</script>

<template>
    <component :is="tag" class="cx-panel" :aria-label="title">
        <header v-if="title || $slots.actions" class="cx-panel-head">
            <div>
                <h2><component :is="icon" v-if="icon" data-icon-role="feedback" aria-hidden="true" />{{ title }}</h2>
                <p v-if="description">{{ description }}</p>
            </div>
            <div v-if="$slots.actions" class="cx-actions"><slot name="actions" /></div>
        </header>
        <div class="cx-panel-body" :class="{ 'is-flush': flush }"><slot /></div>
        <footer v-if="$slots.footer" class="cx-panel-foot"><slot name="footer" /></footer>
    </component>
</template>
