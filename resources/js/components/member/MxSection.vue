<script setup>
// A titled part of a page; the heading level follows the page (h2 by default).
defineProps({ title: { type: String, required: true }, intro: String, level: { type: Number, default: 2 }, id: String });
</script>

<template>
    <section class="mx-section" :id="id" :aria-labelledby="id ? `${id}-title` : undefined">
        <div class="mx-section-head">
            <div>
                <component :is="`h${level}`" :id="id ? `${id}-title` : undefined">{{ title }}</component>
                <p v-if="intro">{{ intro }}</p>
            </div>
            <slot name="actions" />
        </div>
        <slot />
    </section>
</template>
