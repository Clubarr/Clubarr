<script setup>
import PluginActionForm from '../components/plugins/PluginActionForm.vue';
import AppShell from '../components/AppShell.vue';
defineProps({ site: Object, viewer: Object, urls: Object, current: String, area: String, title: String, content: Object, actions: { type: Array, default: () => [] } });
</script>

<template>
    <AppShell :area="area" :title="title" :site="site" :viewer="viewer" :urls="urls" :current="current">
        <section class="plugin-page">
            <h1>{{ title }}</h1>
            <p v-if="content.text" class="plugin-text">{{ content.text }}</p>
            <dl v-if="content.items.length" class="plugin-items">
                <div v-for="(item, index) in content.items" :key="index">
                    <dt>{{ item.label }}</dt>
                    <dd>{{ item.value }}</dd>
                </div>
            </dl>
            <PluginActionForm v-for="action in actions" :key="action.url" :action="action" />
        </section>
    </AppShell>
</template>

<style scoped src="../../theme/pages/PluginPage.css"></style>
