// @inertiajs/vue3 for the component tests: everything real, except <Head>
// (it needs the head manager of a running app) and <Link> (a plain <a>).
// vue-loader.mjs points imports of @inertiajs/vue3 here.
import { defineComponent, h } from 'vue';

export * from '@inertiajs/vue3';

export const Head = defineComponent({ name: 'Head', props: ['title'], setup: () => () => null });

export const Link = defineComponent({
    name: 'Link',
    props: ['href', 'method', 'as', 'data', 'preserveScroll', 'preserveState'],
    setup: (props, { slots, attrs }) => () => h('a', { ...attrs, href: props.href }, slots.default?.()),
});

// Pages inside AppShell read the shared props; tests that need none get an empty set.
export const usePage = () => ({ props: { navigationBadges: {} }, flash: {}, url: '/' });
