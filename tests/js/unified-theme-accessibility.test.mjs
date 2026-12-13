import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('landing honors the same administrator motion opt-out as member and public auth shells', () => {
    const landing = source('resources/views/site/layout.blade.php');
    assert.match(landing, /Theme::motionAllowed\(\)[^\n]*data-theme-motion="off"/);
    const css = source('public/css/motion-atmosphere.css');
    assert.match(css, /\.mx\[data-theme-motion="off"\],\s*\.mx\[data-theme-motion="off"\] \*/);
    assert.match(css, /animation:\s*none !important;\s*transition:\s*none !important/);
    const theme = source('app/Services/Theme.php');
    assert.match(theme, /\$motion = self::current\(\$scope\) === 'foyer' && self::motionAllowed\(\)/);
});

test('portal controls honor high contrast and reduced motion even without atmospheric effects', () => {
    const css = source('public/css/portal-chrome.css');
    assert.match(css, /@media \(prefers-reduced-motion: reduce\)/);
    assert.match(css, /@media \(forced-colors: active\)[\s\S]*outline-color:\s*Highlight/);
});
