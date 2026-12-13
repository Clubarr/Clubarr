import { createInertiaApp, router } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import { progress } from '../theme/index.js';
import { setPortalEffects } from '../theme/visual-effects.js';

const pages = import.meta.glob('./pages/*.vue');

createInertiaApp({
    resolve: name => pages[`./pages/${name}.vue`](),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
        setPortalEffects(props.initialPage.props.visualEffects, props.initialPage.props.themePreferences?.visualEffects);
        router.on('navigate', event => setPortalEffects(event.detail.page.props.visualEffects, event.detail.page.props.themePreferences?.visualEffects));
    },
    progress,
});
