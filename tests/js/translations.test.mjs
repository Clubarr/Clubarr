// Every text the member side shows through t()/tc() has a Danish line with the
// same placeholders (Phase 4, decision D7). Admin pages keep the older rule
// (English is enough), so only member files are scanned.
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const danish = JSON.parse(readFileSync(join(root, 'lang/da.json'), 'utf8'));

// Member pages move to the new look one by one; each one that has is listed here.
export const MEMBER_PAGES = ['MemberHome', 'MemberProfile', 'MemberStart', 'Join', 'PublicRegistration', 'SignIn', 'PasswordReset', 'ClaimAccount', 'WaitlistReturn', 'MemberRequests', 'MemberStats', 'MemberClub', 'MemberWishes', 'MemberHelp', 'MemberDevices', 'MemberInvitations', 'MemberLibrary', 'MemberAccess', 'MemberSecurity'];
const COMMERCE_PAGES = ['Store', 'StoreProduct', 'StoreCheckout', 'StoreReturn', 'StoreFakePay', 'MemberBilling', 'GiftClaim'];

function files(dir) {
    return readdirSync(dir).flatMap(name => {
        const path = join(dir, name);
        return statSync(path).isDirectory() ? files(path) : path.endsWith('.vue') || path.endsWith('.js') ? [path] : [];
    });
}

function texts() {
    // Phase 5 (D11): the automation pages are translated too.
    const automation = [...files(join(root, 'resources/js/components/automation')), ...['AdminAutomation', 'AdminWorkflowBuilder', 'AdminWorkflowRun'].map(page => join(root, 'resources/js/pages', `${page}.vue`)),
        ...['automation', 'workflowGraph'].map(name => join(root, `resources/js/support/${name}.js`))];
    // Phase 6 (D12): the Insights pages and their charts are translated too.
    const insights = [...files(join(root, 'resources/js/components/analytics')), join(root, 'resources/js/support/analytics.js'),
        ...['AdminAnalytics', 'AdminLiveActivity', 'AdminMemberAnalytics', 'AdminMemberActivity', 'AdminServerHealth', 'AdminRequestAnalytics', 'AdminAutomationAnalytics', 'AdminAlertCenter', 'AdminReports'].map(page => join(root, 'resources/js/pages', `${page}.vue`))];
    // Phase 7 (D12): the plugin pages and the small admin pieces they use are translated too.
    const plugins = [...['AdminPlugins', 'AdminPlugin', 'AdminMarketplace', 'AdminLanguages', 'AdminWebhooks'].map(page => join(root, 'resources/js/pages', `${page}.vue`)),
        ...['TrustedCodeNotice', 'PluginBadges', 'ThemePreview'].map(name => join(root, `resources/js/components/admin/${name}.vue`))];
    // Phase 8: the Security Center, policies and their small pieces are translated too.
    const security = [...['AdminSecurity', 'AdminSecurityMember', 'AdminSecurityHistory', 'AdminSecuritySettings', 'AdminPolicies'].map(page => join(root, 'resources/js/pages', `${page}.vue`)),
        join(root, 'resources/js/components/admin/SecurityNav.vue'), join(root, 'resources/js/support/security.js')];
    const maintenance = ['AdminSystemHealth', 'AdminJobs', 'AdminBackups', 'AdminAudit', 'AdminMaintenance'].map(page => join(root, 'resources/js/pages', `${page}.vue`));
    const sources = [...automation, ...insights, ...plugins, ...security, ...maintenance, ...files(join(root, 'resources/js/components/member')), join(root, 'resources/js/components/AccessHighlights.vue'), ...['requestStatus', 'requestAvailability', 'requestFilters', 'communityV2'].map(name => join(root, `resources/js/support/${name}.js`)), ...COMMERCE_PAGES.map(page => join(root, 'resources/js/commerce', page + '.vue')), ...MEMBER_PAGES.map(page => join(root, 'resources/js/pages', `${page}.vue`))];
    const found = new Map();
    // t('…'), tc('…') and mark('…'), single-quoted, with escaped quotes allowed.
    const call = /\b(?:t|tc|mark)\(\s*'((?:[^'\\]|\\.)*)'/g;
    for (const file of sources) {
        for (const match of readFileSync(file, 'utf8').matchAll(call)) {
            found.set(match[1].replace(/\\'/g, "'"), file.slice(root.length));
        }
    }
    return found;
}

const placeholders = text => (text.match(/:[a-z_]+/gi) ?? []).map(p => p.toLowerCase()).sort();

test('member texts are found at all', () => {
    assert.ok(texts().size > 20);
});

test('every member text has a Danish line', () => {
    const missing = [...texts()].filter(([text]) => typeof danish[text] !== 'string' || danish[text] === '').map(([text, file]) => `${file}: ${text}`);
    assert.deepEqual(missing, []);
});

test('Danish lines keep the placeholders of the English text', () => {
    const wrong = [...texts().keys()].filter(text => danish[text] && placeholders(text).join() !== placeholders(danish[text]).join());
    assert.deepEqual(wrong, []);
});
