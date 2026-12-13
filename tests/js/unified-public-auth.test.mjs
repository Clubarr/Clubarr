import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('public auth shell uses the same portal header and footer as landing', () => {
    const shell = source('resources/js/components/PublicShell.vue');
    const root = source('resources/views/inertia.blade.php');
    const head = source('resources/theme/server/inertia-head.blade.php');
    assert.match(root, /ThemeSurfaces::fragment\('inertia-head'/);
    assert.match(head, /css\/portal-chrome\.css/);
    assert.match(shell, /class="mx-public-top portal-header"/);
    assert.match(shell, /class="portal-header-inner"/);
    assert.match(shell, /class="mx-brand portal-brand"/);
    assert.match(shell, /class="mx-icon-btn portal-theme-toggle"/);
    assert.match(shell, /class="mx-public-foot portal-footer"/);
    for (const page of ['SignIn', 'PublicRegistration', 'Join', 'PasswordReset', 'ClaimAccount']) {
        assert.match(source('resources/js/pages/' + page + '.vue'), /<PublicShell\b/);
    }
});

test('sign-in keeps field errors associated with the inputs', () => {
    const view = source('resources/js/pages/SignIn.vue');
    for (const name of ['email', 'password']) {
        const input = view.match(new RegExp('<input id="signin-' + name + '"[^>]*>'))?.[0] ?? '';
        assert.ok(input.includes('credentials.errors.' + name));
        assert.match(input, /aria-invalid/);
        assert.match(input, /aria-describedby/);
    }
    assert.match(view, /id="signin-credentials-errors"/);
});

test('registration next steps are a member-style card and long option labels wrap', () => {
    const view = source('resources/js/pages/PublicRegistration.vue');
    assert.match(view, /class="mx-card registration-next"/);
    const css = source('resources/theme/pages/PublicRegistration.css');
    assert.match(css, /\.access-option\s*>\s*span\s*\{[^}]*min-width:\s*0[^}]*overflow-wrap:\s*anywhere/);
    assert.match(css, /\.registration-actions \.mx-btn\s*\{[^}]*white-space:\s*normal/);
});
