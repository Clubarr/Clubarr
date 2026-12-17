import { createInertiaApp, router } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import { progress } from '../theme/index.js';
import { setPortalEffects, startPortalEffectsSync } from '../theme/visual-effects.js';

const pages = import.meta.glob('./pages/*.vue');

createInertiaApp({
    resolve: name => pages[`./pages/${name}.vue`](),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
        let stopEffectsSync = () => {};
        const syncEffects = page => {
            stopEffectsSync();
            setPortalEffects(page.props.visualEffects, page.props.themePreferences?.visualEffects);
            stopEffectsSync = startPortalEffectsSync(page.props.visualEffectsUrl);
        };
        syncEffects(props.initialPage);
        router.on('navigate', event => syncEffects(event.detail.page));
    },
    progress,
});
