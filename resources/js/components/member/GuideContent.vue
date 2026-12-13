<script setup>
// Only the escaped Markdown output of App\\Services\\WizardSteps::display is accepted here.
defineProps({ sanitizedHtml: { type: String, required: true } });
</script>

<template>
    <div class="mx-guide-content" v-html="sanitizedHtml"></div>
</template>

<style scoped src="../../../theme/components/member/GuideContent.css"></style>
