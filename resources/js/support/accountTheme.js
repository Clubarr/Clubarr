import { router } from '@inertiajs/vue3';
import { onMounted, ref, watch } from 'vue';

const valid = mode => mode === 'light' || mode === 'dark';

export function resolveThemeMode(account, browser, system) {
    return valid(account) ? account : valid(browser) ? browser : system === 'dark' ? 'dark' : 'light';
}

// Keep admin and member choices independent. An explicit account choice
// never overwrites the anonymous browser preference on a shared device.
export function useAccountTheme(scope, page) {
    const key = scope === 'admin' ? 'cx-theme' : 'mx-theme';
    const attribute = scope === 'admin' ? 'cxTheme' : 'mxTheme';
    const preference = () => page.props?.themePreferences?.[scope];
    const theme = ref(resolveThemeMode(preference(), null, 'light'));
    const saving = ref(false);
    const failed = ref(false);

    function apply(mode) {
        theme.value = mode;
        if (typeof document !== 'undefined') document.documentElement.dataset[attribute] = mode;
    }

    function sync() {
        let local = null;
        try { local = localStorage.getItem(key); } catch { /* private mode / SSR */ }
        const system = typeof window !== 'undefined' && window.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        apply(resolveThemeMode(preference(), local, system));
    }

    onMounted(sync);
    watch([preference, () => page.props?.themePreferences?.saveUrl], sync);

    function switchTheme() {
        if (saving.value) return;
        const next = theme.value === 'dark' ? 'light' : 'dark';
        const url = page.props?.themePreferences?.saveUrl;
        failed.value = false;
        if (!url) {
            apply(next);
            try { localStorage.setItem(key, next); } catch { /* private mode */ }
            return;
        }
        saving.value = true;
        let saved = false;
        router.post(url, { scope, mode: next }, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: visit => {
                const mode = visit.props?.themePreferences?.[scope];
                if (valid(mode)) {
                    saved = true;
                    apply(mode);
                }
            },
            onFinish: () => {
                saving.value = false;
                failed.value = !saved;
            },
        });
    }

    return { theme, saving, failed, switchTheme };
}
