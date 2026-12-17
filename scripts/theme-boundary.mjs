import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { readFileSync, readdirSync } from 'node:fs';
import { dirname, join, relative, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import { babelParse, parse, walk } from 'vue/compiler-sfc';

const literal = /#[a-f\d]{3,8}\b|\b\d*\.?\d+(?:px|rem|em|vh|vw|dvh|vmin|vmax|fr|deg|pt|ch)\b|\b(?:rgba?|hsla?|color-mix|var|linear-gradient|radial-gradient|clamp)\s*\(|<style\b|@style\s*\(|<link\b[^>]*stylesheet|\bstyle\s*=(?!=)|@(?:media|keyframes)\b/i;
const visualProperty = /^(?:style|cssText|background\w*|color|border\w*|outline\w*|boxShadow|font\w*|textShadow|opacity|padding\w*|margin\w*|animation\w*|transition\w*|transform|itemStyle|lineStyle|stroke|fill|gap|gridTemplate\w*|zIndex|backdropFilter|--.+)$/;
const visualAttr = /^(?:style|size|width|height|color|bgcolor|align|fill|stroke|stroke-(?:width|linecap|linejoin|opacity|dasharray|dashoffset)|fill-opacity|text-anchor|dominant-baseline|vector-effect|paint-order|border|cellspacing|cellpadding|face|background|opacity|transform|font-size|font-weight|box-shadow|radius)$/i;
const utilities = /(?:^|[\s'"])(?:[\w-]+:)*(?:bg-|text-(?:red|blue|gray|white|black|sm|xs|lg|xl|\[)|[mp][xytrbl]?-(?:\d|\[)|rounded(?:-|\b)|shadow(?:-|\b)|(?:w|h|gap|grid-cols)-(?:\d|\[)|(?:flex|grid|absolute|relative|fixed|hidden|italic|underline)\b)/;
export const legacy = /^(?:resources\/js\/pages\/|resources\/views\/(?!components\/))/;
const engine = new Set([
    'app/Services/Theme.php', 'app/Services/ThemeContract.php', 'app/Services/ThemeSurfaces.php',
    'public/css/clubarr.css', 'public/css/member-tokens.css', 'public/css/motion-atmosphere.css',
    'public/css/portal-chrome.css', 'public/css/themes/foyer.css', 'public/css/themes/midnight.css',
    'public/css/themes/streaming.css', 'public/js/clubarr-motion.js',
]);

function propertyName(node) {
    if (!node.computed) return node.property?.name;
    const key = node.property;
    if (key.type === 'TemplateLiteral' && !key.expressions.length) return key.quasis[0].value.cooked;
    return key.value;
}

function inspectScript(source, line, report, file, expression = false) {
    const plugins = /[jt]sx$/.test(file) ? ['typescript', 'jsx'] : ['typescript'];
    const ast = babelParse(source, { sourceType: 'module', plugins, allowReturnOutsideFunction: expression });
    const imports = new Set();
    walk(ast, {
        enter(node, parent) {
            const flag = reason => report(reason, line + node.loc.start.line - 1, source.slice(node.start, node.end));
            if (node.type === 'ImportDeclaration') {
                const path = resolve(dirname(file), node.source.value);
                for (const spec of node.specifiers) {
                    if (spec.type !== 'ImportSpecifier' || spec.imported.name !== spec.local.name) continue;
                    const name = spec.local.name;
                    const module = name === 'swatchColor' ? 'swatch.js' : ['jobsChartHeight', 'policyMemberRows', 'registrationAnswerRows', 'registrationMessageRows', 'livePosterSize', 'stylesheetRows', 'invitationShortRows', 'ticketReplyRows', 'serverHealthChartHeight', 'announcementRows', 'adminNoteRows', 'wishPosterWidth', 'wishChoiceWidth', 'wishSelectedWidth', 'clubPosterWidth', 'fieldRows', 'newsletterRows', 'sitePageRows', 'maintenanceRows', 'memberNoteRows', 'wishNoteRows', 'memberStatsHeatmapHeight'].includes(name) ? 'geometry.js' : 'measurements.js';
                    if (path === resolve('resources/theme', module)) imports.add(name);
                }
            }
            const callee = ['CallExpression', 'OptionalCallExpression'].includes(node.type) && node.callee;
            const call = callee && (callee.name ?? propertyName(callee));
            if (call === 'matchMedia'
                && !(file.endsWith('/admin/AdminLayout.vue') && node.arguments[0]?.name === 'adminDrawer' && source.includes("import { adminDrawer } from '../../../theme/geometry.js'"))
                && !/^\((?:prefers-color-scheme|prefers-reduced-motion|forced-colors):/.test(node.arguments[0]?.value)) flag('local breakpoint');
            if (node.type === 'JSXAttribute' && visualAttr.test(node.name.name)) flag('JSX appearance');
            const name = node.key?.name ?? node.key?.value;
            if (node.type === 'ObjectProperty' && (visualProperty.test(name)
                || (['width','height','size','icon','display','position','left','top','bottom','right','alignItems','justifyContent','lineHeight'].includes(name)
                    && ['NumericLiteral','StringLiteral'].includes(node.value.type)))) {
                if (file === 'public/sw.js' && name === 'icon' && node.value.value === '/clubarr-icon.png') return;
                if (file === 'public/js/clubarr-share.js' && node.value.value === 3 && name === 'margin') return;
                if (file === 'resources/js/support/format.js' && name === 'style' && parent.properties.some(p => p.key?.name === 'numeric') && node.value.value === 'short') return;
                flag('visual property');
            }
            if (node.type === 'MemberExpression' || node.type === 'OptionalMemberExpression') {
                const prop = propertyName(node);
                if (['style','cssText','insertRule','addRule','setProperty','adoptedStyleSheets','animate'].includes(prop)) flag('runtime styling');
            }
            if ((['setAttribute', 'createElement'].includes(call) && visualAttr.test(node.arguments[0]?.value))
                || (['setAttributeNS', 'createElementNS'].includes(call) && visualAttr.test(node.arguments[1]?.value))) flag('DOM styling');
            if (node.type === 'StringLiteral' || node.type === 'TemplateElement') {
                const value = node.value.cooked ?? node.value.raw ?? node.value;
                if (/lucide-vue-next|\.(?:css|scss|less|sass)(?:\?|$)/i.test(value)) flag('visual dependency');
                if (literal.test(value) || (node.type === 'TemplateElement' && /^(?:px|rem|em|vw|vh)\b/.test(value))) flag('visual literal');
            }
        },
    });
    return imports;
}

// Expressions are deliberately small and closed. The helpers own units, clamping
// and property names. Arbitrary objects, style spreads and dynamic keys fail.
const measured = new Map([
    ['admin/ThemeColorSwatch.vue', ['swatchColor(value)']],
    ['../pages/MemberStart.vue', ['meter(o.percent)']],
    ['../pages/AdminManagement.vue', ['column(week.total / peak * 100)', 'column(week.joined / peak * 100)']],
    ['../pages/AdminStatistics.vue', ['column(value / chart.max * 100)']],
    ['../pages/MemberStats.vue', ['memberStatColumn(bar.hours, max)', 'memberStatMeter(item.hours, topHours)']],
    ['admin/Meter.vue', ['meter(percent)']],
    ['admin/MediaServerCard.vue', ['meter(percent)']],
    ['member/TitleRail.vue', ['meter(item.percent)']],
    ['member/requests/QuotaSummary.vue', ['meter(percent)']],
    ['member/requests/RequestEntry.vue', ['meter(percent)']],
    ['member/MemberLayout.vue', ['tabCount(tabs.length)']],
    ['analytics/EChart.vue', ['chartBox(height)']],
    ['admin/BarChart.vue', ['anchor(tip.left, tip.top)']],
    ['admin/RequestControlCenter.vue', ['meter((center.totals.requests ? stage.count / center.totals.requests * 100 : 0))']],
    ['AdminLivePlayback.vue', ['column(((row.count - row.transcodes) / peak * 100))', 'column((row.transcodes / peak * 100))', 'column((row.bitrate / peakBitrate * 100))']],
]);
const spreads = new Map([
    ['PublicShell.vue', 'brandMark'], ['member/MemberLayout.vue', 'brandMark'],
    ['automation/WorkflowCanvas.vue', 'workflow.zoom'], ['member/HomeRequest.vue', 'requestStatus(entry.status)'],
    ['member/TitleRail.vue', 'attrs(item)'],
    ['admin/DashboardAttention.vue', "link(row).external ? { target: '_blank', rel: 'noopener noreferrer' } : {}"],
]);
const unscoped = new Set(['PublicShell.vue', 'automation/WorkflowCanvas.vue', 'automation/FieldInput.vue',
    'automation/NodePalette.vue', 'automation/NodeConfigPanel.vue', 'automation/TestDialog.vue']);

function geometry(component, key, value) {
    if (!['width', 'height'].includes(key)) return false;
    if (component === 'admin/BarChart.vue') return value === (key === 'width' ? 'slot' : 'plotH');
    if (component === 'member/MxPoster.vue') return value === (key === 'width' ? 'width' : 'poster.height(width)');
    if (key === 'width') return /^poster\.(?:result|summary|detail)$/.test(value);
    return value === 'chartHeight.latency' || (value === 'height' && /^analytics\/(Donut|Heatmap|SeriesChart)\.vue$/.test(component));
}

// Migrated pages are explicitly registered and may reference only their matching scoped engine CSS.
const migratedPages = new Set(['AdminAlertSettings.vue', 'AdminDiscordSettings.vue', 'AdminMailLog.vue', 'AdminApiKeys.vue', 'AdminHome.vue', 'MemberHome.vue', 'AdminNewsletters.vue', 'AdminRequestDetail.vue', 'AdminRequestQueue.vue', 'AdminSitePages.vue', 'AdminSitePictures.vue', 'ClaimAccount.vue', 'PasswordReset.vue', 'PluginPage.vue', 'UnmanagedUsers.vue', 'AdminAlertCenter.vue', 'AdminMailSettings.vue', 'AdminNewsletter.vue', 'AdminSitePage.vue', 'AdminMaintenance.vue', 'MemberAccess.vue', 'MemberProfile.vue', 'MemberDevices.vue', 'MemberInvitations.vue', 'MemberSecurity.vue', 'MemberClub.vue', 'MemberStats.vue', 'MemberLibrary.vue', 'MemberWishes.vue', 'AdminMemberAnalytics.vue', 'AdminRequestAnalytics.vue', 'AdminAnnouncements.vue', 'AdminCommunity.vue', 'AdminDecisions.vue', 'AdminAnalytics.vue', 'AdminAutomationAnalytics.vue', 'AdminChecks.vue', 'AdminAdmissions.vue', 'AdminAudit.vue', 'AdminInvitation.vue', 'AdminLanguages.vue', 'AdminLiveActivity.vue', 'AdminMemberActivity.vue', 'AdminSecurityHistory.vue', 'AdminSecuritySettings.vue', 'AdminServerHealth.vue', 'AdminSystemHealth.vue', 'AdminTicket.vue', 'AdminTickets.vue', 'Directory.vue', 'GuestConversation.vue', 'MediaServerDashboard.vue', 'ServerLibraries.vue', 'SignIn.vue', 'AdminStatistics.vue', 'IntegrationSettings.vue', 'AdminAccessAutomation.vue', 'AdminReports.vue', 'AdminSecurity.vue', 'AdminSecurityMember.vue', 'AdminWebsiteLook.vue', 'AdminPlugin.vue', 'MediaServerSettings.vue', 'ServerUsers.vue', 'MediaServers.vue', 'AdminAutomation.vue', 'AdminBackups.vue', 'AdminJobs.vue', 'AdminManagement.vue', 'AdminMarketplace.vue', 'AdminMember.vue', 'AdminPolicies.vue', 'AdminRoles.vue', 'AdminWebhooks.vue', 'AdminWorkflowRun.vue', 'Invitations.vue', 'PublicRegistration.vue', 'AdminFrontPage.vue', 'AdminOnboarding.vue', 'AdminPlugins.vue', 'AdminWorkflowBuilder.vue', 'Join.vue', 'MemberHelp.vue', 'MemberStart.vue']);

const migratedServerViews = new Set(["resources/views/landing.blade.php","resources/views/newsletter-unsubscribe.blade.php","resources/views/plex-return.blade.php","resources/views/site/cinema-mark.blade.php","resources/views/site/layout.blade.php","resources/views/site/page.blade.php","resources/views/status.blade.php","resources/views/vendor/mail/html/button.blade.php","resources/views/vendor/mail/html/message.blade.php","resources/views/inertia.blade.php","resources/views/mail/invitation.blade.php"]);

function inspectVue(file, source, report) {
    const { descriptor, errors } = parse(source, { filename: file });
    if (errors.length) throw errors[0];
    const component = relative('resources/js/components', file);
    for (const style of descriptor.styles) {
        const page = relative('resources/js/pages', file);
        const isMigratedPage = file.startsWith('resources/js/pages/') && migratedPages.has(page);
        const isComponent = file.startsWith('resources/js/components/');
        const expected = isMigratedPage
            ? resolve('resources/theme/pages', page.replace(/\.vue$/, '.css'))
            : resolve('resources/theme/components', component.replace(/\.vue$/, '.css'));
        const scoped = isMigratedPage ? page !== 'AdminWorkflowBuilder.vue' : !unscoped.has(component);
        if ((isMigratedPage && Object.keys(style.attrs).some(key => !['scoped', 'src'].includes(key)))
            || Boolean(style.scoped) !== scoped || !style.src || style.content.trim()
            || (!isComponent && !isMigratedPage) || resolve(dirname(file), style.src) !== expected) {
            report('local stylesheet', style.loc.start.line, JSON.stringify([style.attrs, style.content]));
        }
    }
    const script = descriptor.scriptSetup?.content ?? '';
    const helpers = new Set();
    for (const block of [descriptor.scriptSetup, descriptor.script].filter(Boolean)) {
        if (block.src) report('external script', block.loc.start.line, block.src);
        for (const name of inspectScript(block.content, block.loc.start.line, report, file)) helpers.add(name);
    }
    function inspectExpression(exp, statements = false) {
        const code = exp.content;
        if (!code.trim() || /^[a-zA-Z_$][\w$]*$/.test(code)) return;
        inspectScript(statements ? code : '(' + code + ')', exp.loc.start.line, report, file, true);
    }
    function visit(node) {
        if (node.type === 5) inspectExpression(node.content);
        if (node.tag === 'style' || node.tag === 'link') report('stylesheet element', node.loc.start.line, node.loc.source);
        if (node.tag === 'GuideContent') {
            const allowed = ['Join.vue', 'MemberHelp.vue', 'MemberStart.vue'].some(name => file === 'resources/js/pages/' + name);
            const source = node.props?.find(attr => attr.name === 'bind' && attr.arg?.content === 'sanitized-html');
            if (!allowed || source?.exp?.content !== 'guide.html') report('unreviewed guide markup source', node.loc.start.line, node.loc.source);
        }
        for (const attr of node.props ?? []) {
            const flag = reason => report(reason, attr.loc.start.line, attr.loc.source);
            const binding = attr.name === 'bind';
            const key = binding ? attr.arg?.content : attr.name;
            const value = binding ? attr.exp?.content : attr.value?.content;
            if (attr.forParseResult?.source) inspectExpression(attr.forParseResult.source);
            if (attr.arg && !attr.arg.isStatic) inspectExpression(attr.arg);
            if (attr.exp && ['bind', 'on', 'show', 'if', 'else-if', 'model'].includes(attr.name)) {
                inspectExpression(attr.exp, attr.name === 'on');
            }
            if (binding && ((!attr.arg && spreads.get(component) !== value) || (attr.arg && !attr.arg.isStatic))) flag('unreviewed spread or dynamic attribute');
            const guideMarkup = file === 'resources/js/components/member/GuideContent.vue' && node.tag === 'div' && attr.exp?.content === 'sanitizedHtml';
            if (attr.name === 'html' && !guideMarkup && !(attr.exp?.content === 'qr' && ['InvitationShare.vue','member/MxInvitationShare.vue','member/TwoFactorPanel.vue'].includes(component))) flag('raw markup');
            if (key === 'class' && utilities.test(value) && !(component === 'member/requests/DiscoverRails.vue' && value === "{ 'discover-grid': layout === 'grid' }")) flag('visual utility');
            if (node.tag === 'textarea' && /^(rows|cols)$/i.test(key)) {
                const pageRows = { 'resources/js/pages/AdminNewsletter.vue': 'newsletterRows', 'resources/js/pages/AdminSitePage.vue': 'sitePageRows', 'resources/js/pages/AdminMaintenance.vue': 'maintenanceRows', 'resources/js/pages/MemberAccess.vue': 'memberNoteRows', 'resources/js/pages/MemberInvitations.vue': 'memberNoteRows', 'resources/js/pages/MemberWishes.vue': 'wishNoteRows', 'resources/js/pages/AdminAnnouncements.vue': 'announcementRows', 'resources/js/pages/AdminCommunity.vue': 'adminNoteRows', 'resources/js/pages/AdminDecisions.vue': 'adminNoteRows', 'resources/js/pages/AdminAdmissions.vue': 'adminNoteRows', 'resources/js/pages/AdminInvitation.vue': ['invitationShortRows', 'adminNoteRows'], 'resources/js/pages/AdminTicket.vue': 'ticketReplyRows', 'resources/js/pages/Directory.vue': 'ticketReplyRows', 'resources/js/pages/AdminSecurity.vue': 'adminNoteRows', 'resources/js/pages/AdminWebsiteLook.vue': 'stylesheetRows', 'resources/js/pages/AdminMember.vue': 'adminNoteRows', 'resources/js/pages/AdminPolicies.vue': 'adminNoteRows', 'resources/js/pages/Invitations.vue': ['invitationShortRows', 'ticketReplyRows'], 'resources/js/pages/PublicRegistration.vue': ['registrationAnswerRows', 'registrationMessageRows'], 'resources/js/pages/AdminFrontPage.vue': ['adminNoteRows', 'announcementRows'], 'resources/js/pages/AdminOnboarding.vue': 'announcementRows', 'resources/js/pages/Join.vue': 'invitationShortRows', 'resources/js/pages/MemberHelp.vue': ['memberNoteRows', 'fieldRows'] };
                const expectedRows = Object.hasOwn(pageRows, file) ? pageRows[file] : 'fieldRows';
                if (!(binding && key === 'rows' && (Array.isArray(expectedRows) ? expectedRows.includes(value) : value === expectedRows) && helpers.has(value))) flag('field geometry');
            }
            if (!visualAttr.test(key)) continue;
            if (binding && key === 'style') {
                if (component === 'admin/ThemePreview.vue' && value === 'styles' && script.includes('const styles = computed(() => previewStyle(')) continue;
                if (measured.get(component)?.includes(value) && helpers.has(value.split('(')[0])) continue;
            }
            if (binding && file === 'resources/js/pages/MemberStats.vue' && node.tag === 'Heatmap' && key === 'height' && value === 'memberStatsHeatmapHeight' && helpers.has(value)) continue;
            if (binding && file === 'resources/js/pages/MemberClub.vue' && node.tag === 'MxPoster' && key === 'width' && value === 'clubPosterWidth' && helpers.has(value)) continue;
            if (binding && file === 'resources/js/pages/MemberWishes.vue' && node.tag === 'MxPoster' && key === 'width' && ['wishPosterWidth', 'wishChoiceWidth', 'wishSelectedWidth'].includes(value) && helpers.has(value)) continue;
            if (binding && file === 'resources/js/pages/AdminServerHealth.vue' && node.tag === 'SeriesChart' && key === 'height' && value === 'serverHealthChartHeight' && helpers.has(value)) continue;
            if (binding && file === 'resources/js/pages/AdminLiveActivity.vue' && node.tag === 'Poster' && key === 'size' && value === 'livePosterSize' && helpers.has(value)) continue;
            if (binding && file === 'resources/js/pages/AdminJobs.vue' && node.tag === 'BarChart' && key === 'height' && value === 'jobsChartHeight' && helpers.has(value)) continue;
            if (binding && file === 'resources/js/pages/AdminPolicies.vue' && node.tag === 'select' && key === 'size' && value === 'policyMemberRows' && helpers.has(value)) continue;
            if (binding && geometry(component, key, value) && file.startsWith('resources/js/components/')) continue;
            flag('presentation attribute');
        }
        for (const child of node.children ?? []) visit(child);
    }
    if (descriptor.template?.src) report('external template', 1, descriptor.template.src);
    if (descriptor.template?.ast) visit(descriptor.template.ast);
}

export function inspect(file, source) {
    const findings = [];
    // The bundled QR encoder's fixed contrast and quiet zone must remain readable.
    if (file === 'public/js/qrcode.js' && createHash('sha256').update(source).digest('hex') === '18ae399f81182bc9de916e9c77b195df20cc58d6f2d55a62b085a299f1bf1780') return [];
    function report(reason, line, text) {
        findings.push({ file, line, reason, text: text.trim() });
    }
    if (file.endsWith('.vue')) inspectVue(file, source, report);
    else if (/\.[cm]?[jt]sx?$/.test(file)) inspectScript(source, 1, report, file);
    else if (file.endsWith('.php')) {
        const cleaned = source.replace(/style="\{\{ \\App\\Services\\ThemeSurfaces::(?:bar\(\$value \/ \$max\)|chart\(\$height\)|columns\(count\(\$items\)\)|meter\(\$percent\)) \}\}"/g, '');
        cleaned.split('\n').forEach((text, i) => {
            if (file === 'app/Support/Copy.php') {
                // A temporary offscreen copy target cannot take up document space.
                text = text.replace(String.raw`a.style.position = \'fixed\'; a.style.opacity = \'0\';`, '');
            }
            if (literal.test(text) || /['"]style['"]\s*=>|\[\s*['"]style['"]\s*\]\s*=(?!=)|\b(?:setProperty|insertRule)\s*\(/i.test(text) || /\b(?:fill|stroke|width|height|bgcolor|align)\s*=\s*["']|\.style\.|\bclass=["'][^"']*(?:bg-|p-\d)/i.test(text))
                report('server presentation', i + 1, text);
        });
    } else report('unowned stylesheet', 1, file);
    return findings;
}

export function inventory() {
    const files = [];
    function scan(dir) {
        for (const entry of readdirSync(dir, { withFileTypes: true })) {
            const file = join(dir, entry.name);
            if (['public/build','resources/theme','node_modules'].includes(file) || engine.has(file)) continue;
            if (entry.isSymbolicLink()) throw new Error('Review symbolic link in visual sources: ' + file);
            if (entry.isDirectory()) scan(file);
            else if (/\.(?:php|vue|[cm]?[jt]sx?|css|scss|sass|less)$/i.test(file)) files.push(file);
        }
    }
    for (const dir of ['app','resources','public']) scan(dir);
    if (!files.some(file => file.startsWith('resources/js/components/')) || !files.some(file => file.startsWith('app/'))) {
        throw new Error('Run the theme gate at the product repository root.');
    }
    return files.sort().flatMap(file => inspect(file, readFileSync(file, 'utf8')));
}

export function snapshot(rows) {
    const grouped = {};
    for (const row of rows) {
        if (!legacy.test(row.file)) continue;
        (grouped[row.file] ??= []).push([row.reason, row.text]);
    }
    return Object.fromEntries(Object.entries(grouped).map(([file, entries]) =>
        [file, { count: entries.length, digest: createHash('sha256').update(JSON.stringify(entries)).digest('hex') }]));
}

export function violations(rows, baseline) {
    const current = snapshot(rows);
    const errors = rows.filter(row => !legacy.test(row.file)).map(row => row.file + ':' + row.line + ' ' + row.reason + ' ' + row.text.slice(0, 100));
    for (const name of migratedPages) {
        const file = 'resources/js/pages/' + name;
        if (Object.hasOwn(baseline, file) || Object.hasOwn(current, file)) errors.push(file + ': migrated page cannot have legacy exemptions');
    }
    for (const file of migratedServerViews) {
        if (Object.hasOwn(baseline, file) || Object.hasOwn(current, file)) errors.push(file + ': migrated server view cannot have legacy exemptions');
    }
    for (const [file, entry] of Object.entries(current)) {
        if (entry.digest !== baseline[file]?.digest) errors.push(file + ': new or changed legacy visual declarations');
    }
    return errors;
}

// Compare exact declaration multisets, not just totals or hashes. Line numbers
// may change when functional code is edited, but visual exceptions cannot grow.
export function legacyAdditions(rows, previous) {
    const key = row => JSON.stringify([row.file, row.reason, row.text]);
    const counts = new Map();
    for (const row of previous.filter(row => legacy.test(row.file))) {
        const id = key(row);
        counts.set(id, (counts.get(id) ?? 0) + 1);
    }
    const errors = [];
    for (const row of rows.filter(row => legacy.test(row.file))) {
        const id = key(row);
        const count = counts.get(id) ?? 0;
        if (count === 0) errors.push(row.file + ':' + row.line + ' new legacy finding: ' + row.reason);
        else counts.set(id, count - 1);
    }
    return errors;
}

function previousFindings(base, rows) {
    // Use the current analyzer on base files so analyzer changes cannot create
    // artificial differences. Missing base paths have no allowed findings.
    const files = [...new Set(rows.filter(row => legacy.test(row.file)).map(row => row.file))];
    const tracked = new Set(execFileSync('git', ['ls-tree', '-r', '--name-only', base], { encoding: 'utf8', maxBuffer: 8 * 1024 * 1024 }).trimEnd().split('\n'));
    return files.flatMap(file => tracked.has(file)
        ? inspect(file, execFileSync('git', ['show', base + ':' + file], { encoding: 'utf8', maxBuffer: 8 * 1024 * 1024 }))
        : []);
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    const rows = inventory();
    if (process.argv.includes('--snapshot')) console.log(JSON.stringify(snapshot(rows), null, 2));
    else if (process.argv.includes('--inventory')) {
        for (const row of rows) console.log(JSON.stringify(row));
    } else {
        const baseline = JSON.parse(readFileSync(new URL('./theme-legacy.json', import.meta.url), 'utf8'));
        const errors = violations(rows, baseline);
        const baseIndex = process.argv.indexOf('--base');
        if (baseIndex !== -1) {
            const base = process.argv[baseIndex + 1];
            if (!/^[a-f0-9]{40}$/.test(base ?? '')) throw new Error('Expected full base commit SHA.');
            errors.push(...legacyAdditions(rows, previousFindings(base, rows)));
        }
        if (errors.length) {
            console.error(errors.join('\n'));
            process.exitCode = 1;
        } else console.log('No unauthorized shared styles or changes to the legacy visual inventory.');
    }
}
