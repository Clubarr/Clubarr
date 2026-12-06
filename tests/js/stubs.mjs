// What the components need from Inertia, without a browser or a server.
import { createSSRApp, defineComponent, h } from 'vue';
import { renderToString } from 'vue/server-renderer';

export const page = { props: { csrfToken: 't', navigationBadges: {} }, flash: {} };

export async function render(component, props = {}, slots = {}) {
    const app = createSSRApp({ render: () => h(component, props, slots) });
    app.component('Link', defineComponent({ props: ['href'], setup: (p, { slots: s }) => () => h('a', { href: p.href }, s.default?.()) }));
    return renderToString(app);
}
