import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import { progress } from '../theme/index.js';

const pages = import.meta.glob('./pages/*.vue');

createInertiaApp({
    resolve: name => pages[`./pages/${name}.vue`](),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
    progress,
});
