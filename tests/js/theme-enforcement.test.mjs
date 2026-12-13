import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { inspect, inventory, snapshot, violations, legacyAdditions } from '../../scripts/theme-boundary.mjs';
import { themedIcon } from '../../resources/theme/roles.js';
import { Info, Ticket } from '../../resources/theme/icons.js';

test('Core cannot introduce presentation outside Theme Engine', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    const errors = violations(inventory(), baseline);
    assert.deepEqual(errors, [], errors.slice(0, 20).join('\n'));
});

test('reject local CSS, inline overrides, library icons, runtime styling and disguised bindings', () => {
    const file = 'resources/js/components/Example.vue';
    const template = markup => '<template>' + markup + '</template>';
    for (const markup of [
        '<div style="padding: 1rem" />', '<div :style="computedStyle" />',
        '<div v-bind:style="{}" />', '<div v-bind="bag" />', '<div :[key]="value" />',
        '<div class="mx-card bg-blue-500" />', '<button @click="el.style.color = color" />',
        '<svg><text text-anchor="end" /></svg>', '<svg stroke-linecap="round" />',
        '<textarea rows="4" />', '<textarea :rows="fieldRows" />', '<textarea cols="40" />',
        '<svg fill="red" />', '<Icon :size="18" />', '<div v-html="html" />',
        '<div><input width="18" /></div>', '<span :style="meter(percent)" />',
    ]) assert.ok(inspect(file, template(markup)).length, markup);
    for (const block of [
        '<style>.x {color:red}</style>', '<style scoped src="./bad.css"></style>',
        '<style scoped src="../../theme/components/Other.css"></style>',
        '<style scoped>.a { margin: var(--local) }</style>',
    ]) assert.ok(inspect(file, template('<div />') + block).length, block);
    for (const code of [
        "import './override.css'", "import { Plus } from 'lucide-vue-next'",
        "const s = { color: 'red' }", "el['style'].display = 'flex'", "el.style.setProperty('--x', value)",
        "el.setAttribute('style', css)", "window.matchMedia('(max-width: 800px)')",
        "const color = '#ff00aa'", 'const size = `${value}px`', 'el.animate(frames, opts)',
    ]) assert.ok(inspect(file, '<script setup>' + code + '</script>').length, code);
    assert.ok(inspect('resources/css/new.css', '.x {}').length);
    assert.ok(inspect('resources/views/components/x.blade.php', '<div style="{{ $value }}">').length);
    assert.ok(inspect('app/Services/Test.php', 'return "<style>.x{color:red}</style>";').length);
    assert.deepEqual(inspect(file, template('<button :aria-busy="loading" :disabled="loading" class="mx-btn" />')), []);
});

test('legacy findings are file-specific and cannot be exchanged for new ones', () => {
    const file = 'resources/js/pages/Example.vue';
    const source = '<template><p style="color:red">Text</p></template>';
    const baseline = snapshot(inspect(file, source));
    assert.deepEqual(violations(inspect(file, source.replace('Text', 'Label')), baseline), []);
    assert.deepEqual(violations(inspect(file, source.replace(' style="color:red"', '')), baseline), []);
    assert.ok(violations(inspect(file, source.replace('red', 'blue')), baseline).length);
    assert.ok(violations(inspect(file.replace('Example', 'Other'), source), baseline).length);
    assert.ok(violations(inspect(file.replace('pages', 'components'), source), baseline).length);
});

test('navigation resolves only registered icon roles', () => {
    assert.equal(themedIcon('member', 'access'), Ticket);
    assert.equal(themedIcon('member', '__proto__'), Info);
    assert.equal(themedIcon('constructor', 'anything'), Info);
});

test('inspect computed access, event handlers and nested Vue expressions', () => {
    const file = 'resources/js/components/Example.vue';
    for (const expression of [
        '<button @click="el[\'style\'].color = value" />',
        '<button @click="el?.[\'setAttribute\']?.(\'style\', value)" />',
        '<span>{{ el[`style`].color }}</span>',
        '<span :data-info="matchMedia(query).matches" />',
        '<span v-for="row in el.style.items" />',
        '<span v-if="el.setAttributeNS(null, \'fill\', color)" />',
    ]) assert.ok(inspect(file, '<template>' + expression + '</template>').length, expression);
    assert.deepEqual(inspect(file, '<template><button @click="select(); close()" :title="label" /></template>'), []);
    assert.ok(inspect('resources/views/components/x.blade.php', "{{ $attributes->merge(['style' => $value]) }}").length);
});

test('migrated pages may reference only their own scoped engine stylesheet', () => {
    const file = 'resources/js/pages/AdminAlertSettings.vue';
    const template = '<template><section class="nc-rule" /></template>';
    const correct = '<style scoped src="../../theme/pages/AdminAlertSettings.css"></style>';
    assert.deepEqual(inspect(file, template + correct), []);
    for (const style of [
        '<style>.nc-rule { color:red }</style>',
        '<style src="../../theme/pages/AdminAlertSettings.css"></style>',
        '<style scoped src="../../theme/pages/AdminDiscordSettings.css"></style>',
        '<style scoped src="../../theme/pages/AdminAlertSettings.css">.nc-rule{color:red}</style>',
    ]) assert.ok(inspect(file, template + style).length, style);
    assert.ok(inspect('resources/js/pages/Example.vue', template + '<style scoped src="../../theme/pages/Example.css"></style>').length);
});

test('migrated admin settings and log pages have no grandfathered presentation', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    for (const name of ['AdminAlertSettings', 'AdminDiscordSettings', 'AdminMailLog', 'AdminApiKeys']) {
        const path = 'resources/js/pages/' + name + '.vue';
        const source = readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
        assert.equal(baseline[path], undefined, path);
        assert.deepEqual(inspect(path, source), [], path);
        assert.match(source, /<style scoped src="..\/..\/theme\/pages\//);
        assert.match(readFileSync(new URL('../../resources/theme/pages/' + name + '.css', import.meta.url), 'utf8'), /var\(--v3-/);
    }
});

test('dashboard pages have no grandfathered appearance and use theme-owned responsive layouts', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    for (const name of ['AdminHome', 'MemberHome']) {
        const path = 'resources/js/pages/' + name + '.vue';
        const source = readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
        assert.equal(baseline[path], undefined, path);
        assert.deepEqual(inspect(path, source), [], path);
        const css = readFileSync(new URL('../../resources/theme/pages/' + name + '.css', import.meta.url), 'utf8');
        assert.match(css, /var\(--v3-layout-/);
        assert.match(css, /@media/);
    }
    const admin = readFileSync(new URL('../../resources/theme/pages/AdminHome.css', import.meta.url), 'utf8');
    assert.match(admin, /min-height:\s*max\(44px, var\(--cx-button-height, 44px\)\)/);
    const member = readFileSync(new URL('../../resources/theme/pages/MemberHome.css', import.meta.url), 'utf8');
    assert.match(member, /--v3-layout-member-hero-columns/);
    assert.match(member, /--v3-layout-member-action-columns/);
});

test('migrated pages cannot regain legacy exemptions even with a matching fingerprint', () => {
    const file = 'resources/js/pages/MemberHome.vue';
    const rows = inspect(file, '<template><div style="color:red" /></template>');
    assert.ok(violations(rows, snapshot(rows)).length);
    assert.ok(violations([], { [file]: { count: 1, digest: 'stale' } }).length);
});

test('legacy findings may only be removed, not exchanged or duplicated', () => {
    const file = 'resources/js/pages/Example.vue';
    const original = inspect(file, '<template><div style="color:red" /><div style="padding:1rem" /></template>');
    const reduced = inspect(file, '<template><div style="padding:1rem" /></template>');
    const exchanged = inspect(file, '<template><div style="color:blue" /></template>');
    assert.deepEqual(legacyAdditions(reduced, original), []);
    assert.deepEqual(legacyAdditions(original.map(row => ({ ...row, line: row.line + 1 })), original), []);
    assert.ok(legacyAdditions(exchanged, original).length);
    assert.ok(legacyAdditions([...original, original[0]], original).length);
    assert.ok(legacyAdditions(reduced.map(row => ({ ...row, file: file.replace('Example', 'Other') })), original).length);
});

test('migrated page styles cannot add unsupported compiler options', () => {
    const file = 'resources/js/pages/MemberHome.vue';
    for (const attrs of ['module', 'lang="scss"', 'custom="x"']) {
        assert.ok(inspect(file, '<template><div /></template><style scoped src="../../theme/pages/MemberHome.css" ' + attrs + '></style>').length);
    }
});

test('additional migrated pages have no local visual exceptions', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    for (const name of ['AdminNewsletters', 'AdminRequestDetail', 'AdminRequestQueue', 'AdminSitePages', 'AdminSitePictures', 'ClaimAccount', 'PasswordReset', 'PluginPage', 'UnmanagedUsers']) {
        const path = 'resources/js/pages/' + name + '.vue';
        const source = readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
        assert.equal(baseline[path], undefined, path);
        assert.deepEqual(inspect(path, source), [], path);
        const css = readFileSync(new URL('../../resources/theme/pages/' + name + '.css', import.meta.url), 'utf8');
        assert.match(css, /var\(--v3-/);
    }
});

test('alert, mail and editor pages retire their local visual findings', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    for (const name of ['AdminAlertCenter', 'AdminMailSettings', 'AdminNewsletter', 'AdminSitePage', 'AdminMaintenance']) {
        const path = 'resources/js/pages/' + name + '.vue';
        const source = readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
        assert.equal(baseline[path], undefined, path);
        assert.deepEqual(inspect(path, source), [], path);
    }
    const css = readFileSync(new URL('../../resources/theme/pages/AdminAlertCenter.css', import.meta.url), 'utf8');
    assert.match(css, /min-height:\s*max\(44px, var\(--cx-button-height, 44px\)\)/);
    assert.ok(inspect('resources/js/pages/AdminNewsletter.vue', '<template><textarea :rows="newsletterRows" /></template>').length);
    assert.ok(inspect('resources/js/pages/Example.vue', '<script setup>import { newsletterRows } from "../../theme/geometry.js";</script><template><textarea :rows="newsletterRows" /></template>').length);
});

test('member account, access, security and community pages have no grandfathered presentation', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    for (const name of ['MemberAccess', 'MemberProfile', 'MemberDevices', 'MemberInvitations', 'MemberSecurity', 'MemberClub']) {
        const path = 'resources/js/pages/' + name + '.vue';
        const source = readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
        assert.equal(baseline[path], undefined, path);
        assert.deepEqual(inspect(path, source), [], path);
        const css = readFileSync(new URL('../../resources/theme/pages/' + name + '.css', import.meta.url), 'utf8');
        assert.match(css, /var\(--v3-/);
    }
    const security = readFileSync(new URL('../../resources/theme/pages/MemberSecurity.css', import.meta.url), 'utf8');
    assert.match(security, /min-height:\s*max\(2.75rem, var\(--mx-button-height\)\)/);
    assert.ok(inspect('resources/js/pages/MemberAccess.vue', '<template><textarea :rows="memberNoteRows" /></template>').length);
});

test('member statistics and discovery plus analytics pages have no grandfathered presentation', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    for (const name of ['MemberStats', 'MemberLibrary', 'MemberWishes', 'AdminMemberAnalytics', 'AdminRequestAnalytics']) {
        const path = 'resources/js/pages/' + name + '.vue';
        const source = readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
        assert.equal(baseline[path], undefined, path);
        assert.deepEqual(inspect(path, source), [], path);
    }
    const stats = readFileSync(new URL('../../resources/theme/pages/MemberStats.css', import.meta.url), 'utf8');
    assert.doesNotMatch(stats, /!important/);
    assert.match(stats, /--v3-component-stat-device-size|--v3-stat-device-size/);
    const invalid = '<script setup>import { memberStatColumn } from "../../theme/measurements.js";</script><template><span :style="memberStatColumn(value, max)" /></template>';
    assert.ok(inspect('resources/js/pages/Example.vue', invalid).length);
});

test('admin content, checks and analytics pages have no grandfathered presentation', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    for (const name of ['AdminAnnouncements', 'AdminCommunity', 'AdminDecisions', 'AdminAnalytics', 'AdminAutomationAnalytics', 'AdminChecks']) {
        const path = 'resources/js/pages/' + name + '.vue';
        const source = readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
        assert.equal(baseline[path], undefined, path);
        assert.deepEqual(inspect(path, source), [], path);
    }
    for (const name of ['AdminAnnouncements', 'AdminCommunity', 'AdminDecisions', 'AdminChecks']) {
        const css = readFileSync(new URL('../../resources/theme/pages/' + name + '.css', import.meta.url), 'utf8');
        assert.match(css, /var\(--v3-/);
    }
});

test('bulk admin, public account and server migrations retire all local findings', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    for (const name of ["AdminAdmissions","AdminAudit","AdminInvitation","AdminLanguages","AdminLiveActivity","AdminMemberActivity","AdminSecurityHistory","AdminSecuritySettings","AdminServerHealth","AdminSystemHealth","AdminTicket","AdminTickets","Directory","GuestConversation","MediaServerDashboard","ServerLibraries","SignIn","AdminStatistics","IntegrationSettings"]) {
        const path = 'resources/js/pages/' + name + '.vue';
        const source = readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
        assert.equal(baseline[path], undefined, path);
        assert.deepEqual(inspect(path, source), [], path);
        assert.match(source, /<style scoped src="..\/..\/theme\/pages\//);
        assert.ok(readFileSync(new URL('../../resources/theme/pages/' + name + '.css', import.meta.url), 'utf8').trim());
    }
    assert.ok(inspect('resources/js/pages/AdminInvitation.vue', '<template><textarea rows="2" /></template>').length);
    assert.ok(inspect('resources/js/pages/AdminStatistics.vue', '<template><span :style="{ height: value }" /></template>').length);
});

test('server, security, access and plugin pages retire their local visual findings', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    for (const name of ["AdminAccessAutomation","AdminReports","AdminSecurity","AdminSecurityMember","AdminWebsiteLook","AdminPlugin","MediaServerSettings","ServerUsers","MediaServers"]) {
        const path = 'resources/js/pages/' + name + '.vue';
        const source = readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
        assert.equal(baseline[path], undefined, path);
        assert.deepEqual(inspect(path, source), [], path);
        assert.match(source, /<style scoped src="..\/..\/theme\/pages\//);
        assert.ok(readFileSync(new URL('../../resources/theme/pages/' + name + '.css', import.meta.url), 'utf8').trim());
    }
});

test('remaining administrative and registration page batch is owned by Theme Engine', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    for (const name of ["AdminAutomation","AdminBackups","AdminJobs","AdminManagement","AdminMarketplace","AdminMember","AdminPolicies","AdminRoles","AdminWebhooks","AdminWorkflowRun","Invitations","PublicRegistration"]) {
        const path = 'resources/js/pages/' + name + '.vue';
        const source = readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
        assert.equal(baseline[path], undefined, path);
        assert.deepEqual(inspect(path, source), [], path);
        assert.match(source, /<style scoped src="..\/..\/theme\/pages\//);
        assert.ok(readFileSync(new URL('../../resources/theme/pages/' + name + '.css', import.meta.url), 'utf8').trim());
    }
});

test('last seven Vue pages have no grandfathered presentation', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    const findings = [];
    for (const name of ["AdminFrontPage","AdminOnboarding","AdminPlugins","AdminWorkflowBuilder","Join","MemberHelp","MemberStart"]) {
        const path = 'resources/js/pages/' + name + '.vue';
        const source = readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
        assert.equal(baseline[path], undefined, path);
        findings.push(...inspect(path, source));
    }
    assert.deepEqual(findings, []);
    assert.ok(inspect('resources/js/pages/MemberHelp.vue', '<template><div v-html="guide.html" /></template>').length);
    assert.ok(inspect('resources/js/components/member/GuideContent.vue', '<template><div v-html="untrusted" /></template>').length);
    assert.ok(inspect('resources/js/pages/Example.vue', '<template><div /></template><style src="../../theme/pages/Example.css"></style>').length);
});

test('server-rendered public and mail surfaces no longer carry local visual declarations', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    const findings = [];
    for (const name of ["landing.blade.php","newsletter-unsubscribe.blade.php","plex-return.blade.php","site/cinema-mark.blade.php","site/layout.blade.php","site/page.blade.php","status.blade.php","vendor/mail/html/button.blade.php","vendor/mail/html/message.blade.php"]) {
        const path = 'resources/views/' + name;
        const source = readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
        assert.equal(baseline[path], undefined, path);
        findings.push(...inspect(path, source));
    }
    assert.deepEqual(findings, []);
    assert.ok(inspect('resources/views/site/page.blade.php', '<h1 style="color:red">Text</h1>').length);
});

test('server surface exceptions cannot be revived with a matching snapshot', () => {
    const path = 'resources/views/site/page.blade.php';
    const rows = inspect(path, '<h1 style="color:red">Text</h1>');
    assert.ok(violations(rows, snapshot(rows)).length);
    assert.ok(violations([], snapshot(rows)).length);
});

test('all Core presentation debt is retired without grandfathered exceptions', () => {
    const baseline = JSON.parse(readFileSync(new URL('../../scripts/theme-legacy.json', import.meta.url), 'utf8'));
    assert.deepEqual(baseline, {});
    for (const path of ['resources/views/inertia.blade.php', 'resources/views/mail/invitation.blade.php']) {
        const source = readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
        assert.deepEqual(inspect(path, source), [], path);
        const rows = inspect(path, '<div style="color:red">Test</div>');
        assert.ok(violations(rows, snapshot(rows)).length);
        assert.ok(violations([], snapshot(rows)).length);
    }
});
