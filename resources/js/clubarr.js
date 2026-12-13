import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import '../theme/components.css';
import '../theme/admin-actions.css';
import '../css/clubarr.css';
import '../css/admin.css';
import '../css/member.css';

const pages = import.meta.glob('./pages/*.vue');

createInertiaApp({
    resolve: name => pages[`./pages/${name}.vue`](),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
    progress: { color: '#b7f36a' },
});
