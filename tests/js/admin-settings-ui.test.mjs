import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import AdminSectionNav from '../../resources/js/components/AdminSectionNav.vue';
import AdminWebsiteNav from '../../resources/js/components/AdminWebsiteNav.vue';
import AdminSettingFields from '../../resources/js/components/AdminSettingFields.vue';
import SettingsActions from '../../resources/js/components/admin/SettingsActions.vue';
import { render } from './stubs.mjs';

test('settings and website navigation use the same accessible admin tabs', async () => {
    const links = [{ id: 'one', key: 'one', label: 'One', url: '/one' }, { id: 'two', key: 'two', label: 'Two', url: '/two' }];
    for (const html of [
        await render(AdminSectionNav, { links, current: 'one', label: 'Settings sections' }),
        await render(AdminWebsiteNav, { sections: links, current: 'one' }),
    ]) {
        assert.match(html, /class="cx-tabs/);
        assert.equal((html.match(/aria-current="page"/g) ?? []).length, 1);
        assert.match(html, /href="\/two"/);
    }
});

test('settings fields associate help and errors with inputs of every type', async () => {
    const fields = [
        { id: 'enabled', label: 'Enabled', type: 'checkbox', help: 'Enable this' },
        { id: 'body', label: 'Text', type: 'textarea', help: 'Write text' },
        { id: 'mode', label: 'Mode', type: 'select', options: { one: 'One' } },
        { id: 'secret', label: 'Password', type: 'text', secret: true, stored: true },
    ];
    const html = await render(AdminSettingFields, { fields, form: { enabled: true, body: '', mode: 'one', secret: '', errors: { enabled: 'Invalid', body: 'Too long', mode: 'Choose a mode' } }, disabled: true });
    assert.match(html, /aria-describedby="enabled-help enabled-error"/);
    assert.match(html, /aria-describedby="body-help body-error"/);
    assert.match(html, /aria-describedby="mode-error"/);
    assert.match(html, /type="password"/);
    assert.match(html, /autocomplete="new-password"/);
    assert.match(html, /Leave empty to keep the current value/);
    assert.equal((html.match(/aria-invalid="true"/g) ?? []).length, 3);
    assert.equal((html.match(/ disabled(?:[ >])/g) ?? []).length, 4);
});

test('shared save controls show progress and validation errors without an extra form', async () => {
    const html = await render(SettingsActions, { label: 'Save settings', processing: true, errors: { title: 'Title is required' } });
    assert.match(html, /role="alert"/);
    assert.match(html, /Title is required/);
    assert.match(html, /Saving/);
    assert.match(html, /type="submit"/);
    assert.match(html, /disabled/);
    assert.doesNotMatch(html, /<form/);
});

test('all targeted legacy pages use the established admin page header and panel', () => {
    for (const name of ['AdminSettings', 'AdminMailSettings', 'AdminMailLog', 'AdminWebsiteLook', 'AdminFrontPage', 'AdminSitePage', 'AdminSitePages', 'AdminSitePictures']) {
        const source = readFileSync(new URL('../../resources/js/pages/' + name + '.vue', import.meta.url), 'utf8');
        assert.match(source, /<PageHeader\b/, name);
        assert.match(source, /<Panel\b/, name);
    }
});
