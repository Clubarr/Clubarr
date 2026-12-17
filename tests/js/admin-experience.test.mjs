import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

const read = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('admin shell exposes the existing global motion preference', () => {
    const shell = read('resources/js/components/admin/AdminLayout.vue');
    assert.match(shell, /:data-theme-motion="page\.props\.themeMotionEnabled === false \? 'off' : undefined"/);
});

test('the theme engine loads the shared admin experience and motion is opt-out safe', () => {
    const entry = read('resources/theme/index.js');
    assert.match(entry, /import '\.\/admin-experience\.css'/);
    const css = read('resources/theme/admin-experience.css');
    assert.match(css, /@media \(prefers-reduced-motion: no-preference\)/);
    assert.match(css, /\.cx:not\(\[data-theme-motion="off"\]\)/);
    assert.match(css, /@media \(forced-colors: active\)/);
    assert.match(css, /\.cx\[data-theme-motion="off"\]/);
    assert.doesNotMatch(css, /animation:[^;{}]*infinite/);
    assert.doesNotMatch(css, /pointer-events:\s*none/);
});

test('charts follow the global motion switch as well as reduced motion', () => {
    const chart = read('resources/js/components/analytics/EChart.vue');
    assert.match(chart, /themeMotionEnabled/);
    assert.match(chart, /motion\?\.matches \|\| page\?\.props\?\.themeMotionEnabled === false/);
    assert.match(chart, /watch\(\(\) => \[props\.option, props\.table, page\?\.props\?\.themeMotionEnabled\]/);
});

test('request navigation has a dedicated group and uses permission-filtered tabs', () => {
    const shell = read('resources/js/components/admin/AdminLayout.vue');
    assert.match(shell, /group: 'Requests', items:/);
    assert.match(read('app/Support/AdminNavigation.php'), /'requests'/);
    const tabs = read('resources/js/components/admin/RequestNav.vue');
    assert.match(tabs, /filter\(/);
    assert.match(tabs, /requestSettings/);
    assert.match(tabs, /requestQueue/);
    assert.match(tabs, /analytics-requests/);
    assert.equal(shell.match(/key: 'analytics-requests'/g)?.length, 1);
});

test('request analytics renders one section navigation and plugin sections have stable anchors', () => {
    const requests = read('resources/js/pages/AdminRequestAnalytics.vue');
    assert.equal(requests.match(/<RequestNav\s/g)?.length, 1);
    const plugins = read('resources/js/pages/AdminPlugins.vue');
    for (const id of ['installed-plugins', 'official-plugins', 'plugin-upload', 'plugin-themes', 'theme-studio', 'plugin-widgets', 'plugin-recovery']) {
        assert.match(plugins, new RegExp('id="' + id + '"'));
    }
    assert.match(plugins, /<SectionLinks /);
});

test('integration editor success feedback is inside the native dialog', () => {
    const source = read('resources/js/pages/IntegrationSettings.vue');
    assert.match(source, /<Notice v-if="!editorOpen && !modalTestNotice"\s*\/>/);
    const dialog = source.split('<dialog ref="editorDialog"')[1].split('</dialog>')[0];
    assert.match(dialog, /<p v-if="editorTestSucceeded"[^>]*role="status"/);
    assert.match(source, /!editorTest\.current\(attempt\)/);
    assert.match(source, /editorTestSucceeded\.value = true/);
});

test('request settings uses the shared panel and header system', () => {
    const source = read('resources/js/pages/RequestSettings.vue');
    assert.match(source, /<PageHeader /);
    for (const id of ['request-source', 'request-quota', 'request-connection']) {
        assert.match(source, new RegExp('<Panel id="' + id + '"'));
    }
    assert.match(source, /<SectionLinks /);
    assert.match(source, /@submit.prevent="saveConnection"/);
});

test('Arr edit links preserve the selected provider and target the connection form', () => {
    const overview = read('app/Integrations/IntegrationOverview.php');
    assert.match(overview, /'server' => \$server->id, 'type' => \$kind/);
    const settings = read('resources/js/pages/RequestSettings.vue');
    assert.match(settings, /ref\(props\.selectedType === 'tv' \? 'tv' : 'movie'\)/);
    assert.match(read('app/Http/Controllers/StudioConnectionsController.php'), /'selectedType' =>/);
});

test('Insights and Requests use the authoritative permission map on every page', () => {
    for (const path of ['resources/js/components/analytics/AnalyticsNav.vue', 'resources/js/components/admin/RequestNav.vue']) {
        const nav = read(path);
        assert.match(nav, /page\.props\.adminNavigation/);
        assert.match(nav, /\.links\?\./);
    }
    assert.doesNotMatch(read('resources/js/components/analytics/AnalyticsNav.vue'), /\['analytics-requests', 'Requests',/);
});

test('connection tests provide local pending feedback and cannot submit the same test twice', () => {
    const source = read('resources/js/pages/IntegrationSettings.vue');
    const dialog = source.split('<dialog ref="editorDialog"')[1].split('</dialog>')[0];
    assert.match(dialog, /form\.processing && form\.test/);
    assert.match(dialog, /role="status"/);
    assert.match(dialog, /:disabled="!form\.url \|\| busy"/);
});

test('request tabs replace duplicate header links', () => {
    assert.doesNotMatch(read('resources/js/pages/AdminRequestQueue.vue'), /<Link v-if="center.links.settings"/);
    assert.doesNotMatch(read('resources/js/pages/RequestSettings.vue'), /<Link :href="queueUrl"/);
    assert.match(read('resources/js/components/admin/RequestNav.vue'), /request-settings/);
});
