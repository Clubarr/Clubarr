import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('wrapped admin pages retain the same vertical section spacing as the admin content layout', () => {
    for (const page of ['AdminPlugins', 'AdminSecurity', 'AdminAnalytics']) {
        assert.match(source('resources/js/pages/' + page + '.vue'), /class="cx-auto"/);
    }
    const css = source('resources/theme/admin.css');
    const rule = css.match(/\.cx-content\s*>\s*\.cx-auto\s*\{([^}]+)\}/);
    assert.ok(rule, 'wrapped page sections need an explicit layout rule');
    assert.match(rule[1], /display:\s*flex\s*;/);
    assert.match(rule[1], /flex-direction:\s*column\s*;/);
    assert.match(rule[1], /gap:\s*1\.25rem\s*;/);
    assert.match(rule[1], /min-width:\s*0\s*;/);
});

test('panel actions and installation paths can wrap at narrow widths', () => {
    const css = source('resources/theme/admin.css');
    assert.match(css, /\.cx-hint\s*\{[^}]*overflow-wrap: anywhere/);
    assert.match(css, /\.cx-panel-body > \.cx-btn\s*\{[^}]*max-width: 100%[^}]*white-space: normal/);
});
