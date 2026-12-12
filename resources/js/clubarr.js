import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import '../css/clubarr.css';
import '../css/admin.css';
import '../css/member.css';

const pages = import.meta.glob(['./pages/*.vue', './commerce/*.vue']);

createInertiaApp({
    resolve: name => (pages[`./pages/${name}.vue`] ?? pages[`./commerce/${name}.vue`])(),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
    progress: { color: '#b7f36a' },
});
