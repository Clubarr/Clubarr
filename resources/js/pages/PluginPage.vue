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

<style scoped>
.plugin-page { min-width: 0; overflow-wrap: anywhere; }
.plugin-text { white-space: pre-wrap; }
.plugin-items { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: .75rem; }
.plugin-items > div { min-width: 0; padding: 1rem; border: 1px solid currentColor; border-radius: .6rem; }
.plugin-items dt { font-weight: 600; }
.plugin-items dd { margin: .4rem 0 0; white-space: pre-wrap; }
</style>
