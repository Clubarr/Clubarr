<script setup>
import AdminSectionNav from './AdminSectionNav.vue';

defineProps({ sections: Array, current: String });
</script>

<template>
    <AdminSectionNav :links="sections.map(section => ({ ...section, id: section.key }))" :current="current" label="Website administration" />
</template>
