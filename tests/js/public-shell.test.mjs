import assert from 'node:assert/strict';
import test from 'node:test';
import PublicShell from '../../resources/js/components/PublicShell.vue';
import { render } from './stubs.mjs';

test('the sign-in layout has a branded welcome area and one page heading', async () => {
    const html = await render(PublicShell, { title: 'Sign in', showcase: true }, { default: () => 'Login form' });
    assert.match(html, /mx-public-showcase/);
    assert.match(html, /Welcome to Clubarr/);
    assert.equal((html.match(/<h1>/g) ?? []).length, 1);
    assert.match(html, /Login form/);
    assert.match(html, /href="#mx-content"/);
});
test('wide custom-body pages retain their own content without a showcase', async () => {
    const html = await render(PublicShell, { title: 'Apply', wide: true }, { body: () => 'Registration form' });
    assert.match(html, /has-body/);
    assert.match(html, /Registration form/);
    assert.doesNotMatch(html, /mx-public-showcase/);
});
