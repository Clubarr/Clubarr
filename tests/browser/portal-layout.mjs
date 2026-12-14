// Real browser layout smoke test of the shared CSS contract. This is a
// component fixture, not a substitute for end-to-end application/Safari QA.
import { build } from 'vite';
import vue from '@vitejs/plugin-vue';
import assert from 'node:assert/strict';
import { readFileSync, mkdtempSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { spawnSync } from 'node:child_process';
import { pathToFileURL } from 'node:url';
const engine = process.env.THEME_BROWSER || 'chromium';
assert.ok(['chromium', 'firefox', 'webkit'].includes(engine), 'Unknown browser engine: ' + engine);
const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
const css = ['resources/theme/icons.css', 'public/css/member-tokens.css', 'public/css/portal-chrome.css', 'resources/theme/components.css', 'resources/theme/member.css', 'public/css/motion-atmosphere.css'].map(source).join('\n');
const adminCss = ['resources/theme/clubarr.css', 'resources/theme/admin-actions.css', 'resources/theme/admin.css'].map(source).join('\n');
const cinema = JSON.parse(source('plugins/clubarr/theme-cinema/plugin.json')).theme.tokens;
const defaults = { foyer: '#e8b44c', streaming: '#e11d48', midnight: '#f43f5e', classic: '#7c3aed' };
const cases = [];
for (const name of [...Object.keys(defaults), 'cinema']) {
    for (const mode of ['light', 'dark']) {
        for (const width of [320, 375, 390, 430, 768, 1024, 1440, 1920]) {
            cases.push({ name, mode, width, accent: name === 'cinema' ? cinema[mode].accent : defaults[name], tokens: name === 'cinema' ? cinema[mode] : {} });
        }
    }
}
for (const mode of ['light', 'dark']) {
    for (const width of [320, 375, 390, 430, 768, 1024, 1440, 1920]) {
        cases.push({ name: 'custom-component-theme', mode, width, accent: '#7c3aed', tokens: { 'button-radius': mode === 'light' ? '0px' : '8px', 'button-height': '52px', 'button-padding': '20px' } });
    }
}
for (const style of ['filled', 'outlined']) {
    for (const mode of ['light', 'dark']) {
        for (const width of [320, 375, 1440]) cases.push({ name: 'style-' + style, mode, width, accent: '#e8b44c', tokens: {}, style });
    }
}
for (const [name, preset] of Object.entries(JSON.parse(source('resources/theme/presets.json')))) {
    for (const mode of ['light', 'dark']) {
        for (const width of [320, 375, 390, 430, 768, 1024, 1440, 1920]) {
            cases.push({ name, preset, mode, width, accent: defaults.classic, tokens: {} });
        }
    }
}
// Exercise the actual shipped V3 manifests, not just generic presets.
// Keep legacy fixture cases above to protect older installations.
const componentRegistry = JSON.parse(source('resources/theme/component-tokens.json'));
const shippedPresets = JSON.parse(source('resources/theme/presets.json'));
for (const name of ['cinema', 'nordic']) {
    const theme = JSON.parse(source('plugins/clubarr/theme-' + name + '/plugin.json')).theme;
    assert.equal(theme.engine, 3, name + ' engine');
    for (const mode of ['light', 'dark']) {
        const tokens = theme.tokens[mode];
        const preset = { ...shippedPresets[tokens['component-preset']] };
        assert.ok(Object.keys(preset).length, name + ' known preset');
        for (const [key, definition] of Object.entries(componentRegistry)) {
            if (Object.hasOwn(tokens, key)) {
                assert.ok(definition.values.includes(tokens[key]), name + ' ' + key);
                preset[definition.key] = tokens[key];
            }
        }
        for (const width of [320, 375, 390, 430, 768, 1024, 1440, 1920]) {
            cases.push({ name: 'shipped-v3-' + name, mode, width, accent: tokens.accent, tokens, preset, style: tokens['button-style'] });
        }
    }
}
assert.equal(cases.filter(c => c.name.startsWith('shipped-v3-')).length, 32);

const safeJson = value => JSON.stringify(value).replaceAll('<', '\\u003c');
const fixture = `<!doctype html><meta charset="utf-8"><output id="result">running</output><script>
const css = ${safeJson(css)};
const cases = ${safeJson(cases)};
const adminCss = ${safeJson(adminCss)};
const backupCss = ${safeJson(['resources/theme/admin-experience.css', 'resources/theme/pages/AdminBackups.css'].map(source).join('\n'))};
const mapping = { background:'bg', surface:'surface', raised:'raised', text:'text', muted:'muted', line:'line', radius:'radius', 'accent-text':'accent-text', 'button-radius':'button-radius', 'button-height':'button-height', 'button-padding':'button-padding' };
const result = document.getElementById('result');
function check(ok, message) { if (!ok) throw Error(message); }
async function run() {
    for (const c of cases) {
        const iframe = document.createElement('iframe');
        iframe.style.cssText = 'display:block;border:0;height:600px;width:' + c.width + 'px';
        const loaded = new Promise(resolve => iframe.onload = resolve);
        const styleVars = c.style ? ['primary', 'secondary', 'quiet'].map(v => '--mx-button-' + v + '-bg:' + (c.style === 'filled' ? 'var(--mx-accent)' : 'transparent') + ';--mx-button-' + v + '-text:' + (c.style === 'filled' ? 'var(--mx-on-accent)' : 'var(--mx-accent-text)') + ';--mx-button-' + v + '-border:' + (c.style === 'filled' ? 'transparent' : 'var(--mx-accent-text)')).join(';') : '';
        const appearance = Object.entries(c.preset ?? {}).map(([key,value]) => '--v3-' + key + ':' + value).join(';');
        const vars = Object.entries(c.tokens).filter(([k]) => mapping[k]).map(([k,v]) => '--mx-' + mapping[k] + ':' + v).join(';');
        iframe.srcdoc = '<!doctype html><html data-mx-theme="' + c.mode + '"><head><style>' + css + '\\n*{box-sizing:border-box}html,body{margin:0} :root{--accent:' + c.accent + ';' + vars + ';' + styleVars + ';' + appearance + '} .fixture{padding:1rem;min-width:0} @keyframes fixture-motion{from{transform:translateX(1px)}to{transform:none}}</style></head><body><section class="mx site-public" data-theme-motion="off"><header class="portal-header"><div class="portal-header-inner"><a class="portal-brand" href="#"><span class="portal-brand-mark">C</span><span class="portal-brand-name">Long-club-name-without-spaces</span></a><nav class="portal-actions"><button class="site-theme-toggle">T</button><a id="public" class="btn primary" href="#">Sign in</a></nav></div></header><main class="fixture"><div class="status-grid"><div class="row"><span class="status-name">Very-long-server-name-without-spaces</span><span class="status-state is-up">Online</span></div></div></main></section><section class="mx mx-public fixture" data-theme-motion="off"><button id="member" class="mx-btn mx-btn-primary" style="animation:fixture-motion 1s infinite;transition:opacity 1s">Sign in</button><div class="mx-empty"><svg aria-hidden="true" width="24" height="24"></svg><a id="secondary" href="#" class="mx-btn">Manage access</a><a id="quiet" href="#" class="mx-btn mx-btn-quiet">Check access</a><button id="danger" class="mx-btn mx-btn-danger">Delete</button></div><input class="mx-input" aria-label="Email"><div class="mx-card"><svg data-icon-role="action" width="24" height="24"></svg></div></section></body></html>';
        document.body.append(iframe);
        await loaded;
        const d = iframe.contentDocument, w = iframe.contentWindow;
        const tag = c.name + '/' + c.mode + '/' + c.width;
        const a = w.getComputedStyle(d.getElementById('public')), b = w.getComputedStyle(d.getElementById('member'));
        for (const key of ['backgroundColor','color','borderRadius','minHeight']) check(a[key] === b[key], tag + ' button parity ' + key + ': ' + a[key] + ' != ' + b[key]);
        if (c.name === 'custom-component-theme') {
            check(a.borderTopLeftRadius === c.tokens['button-radius'] && a.minHeight === '52px', tag + ' custom geometry');
            check(w.getComputedStyle(d.getElementById('secondary')).borderTopLeftRadius === c.tokens['button-radius'], tag + ' secondary shape');
        }
        if (c.preset) {
            const empty = d.querySelector('.mx-empty');
            const card = d.querySelector('.mx-card');
            // Explicit legacy radius controls the card, while V3 controls component geometry.
            check(w.getComputedStyle(card).borderTopLeftRadius === (c.tokens.radius ?? c.preset.radius), tag + ' card radius precedence');
            check(w.getComputedStyle(d.querySelector('.mx-input')).borderTopLeftRadius === c.preset.radius, tag + ' input radius');
            check(Math.abs(parseFloat(w.getComputedStyle(card.firstElementChild).width) - 16 * Number(c.preset['icon-scale'])) < 0.1, tag + ' action icon scale');
            check(w.getComputedStyle(empty).borderTopLeftRadius === c.preset.radius, tag + ' empty radius');
            check(w.getComputedStyle(empty.firstElementChild).width === c.preset['empty-icon'], tag + ' empty icon');
        }
        if (c.style) {
            for (const id of ['secondary', 'quiet']) {
                const x = w.getComputedStyle(d.getElementById(id));
                for (const key of ['backgroundColor', 'color', 'borderTopColor']) check(x[key] === b[key], tag + ' ' + id + ' ' + key);
            }
            check(w.getComputedStyle(d.getElementById('danger')).color !== b.color, tag + ' distinct danger');
        }
        check(w.getComputedStyle(d.getElementById('secondary')).borderTopWidth !== '0px', tag + ' secondary border');
        check(b.animationName === 'none' && b.transitionDuration === '0s', tag + ' motion opt-out');
        check(d.documentElement.scrollWidth <= c.width + 1, tag + ' horizontal overflow: ' + d.documentElement.scrollWidth);
        iframe.remove();
    }
    for (const mode of ['light', 'dark']) {
        const iframe = document.createElement('iframe');
        const loaded = new Promise(resolve => iframe.onload = resolve);
        iframe.srcdoc = '<!doctype html><html data-cx-theme="' + mode + '"><style>' + adminCss + '</style><body class="cx"><main><button class="cx-btn is-primary"><svg width="17" height="17"></svg>Save</button><button class="cx-btn">Cancel</button><button class="cx-btn is-ghost">More</button><button class="cx-btn is-danger">Delete</button><button class="cx-btn" disabled>Disabled</button></main></body></html>';
        document.body.append(iframe);
        await loaded;
        const d = iframe.contentDocument, w = iframe.contentWindow;
        const [primary, secondary, quiet, danger, disabled] = d.querySelectorAll('button');
        const style = element => w.getComputedStyle(element);
        const dangerText = style(danger).color;
        check(style(primary.firstElementChild).width === '17px', mode + ' legacy icon');
        for (const bg of ['transparent', '#333333']) {
            d.documentElement.style.cssText = '--cx-action-bg:' + bg + ';--cx-action-text:#ffffff;--cx-action-border:currentColor;--cx-button-icon-size:20px;--cx-button-height:48px';
            for (const action of [primary, secondary, quiet]) {
                check(style(action).backgroundColor === (bg === 'transparent' ? 'rgba(0, 0, 0, 0)' : 'rgb(51, 51, 51)'), mode + ' action surface');
                check(style(action).minHeight === '48px', mode + ' action height');
            }
            check(style(primary.firstElementChild).width === '20px', mode + ' V3 icon');
            check(style(danger).color === dangerText && style(disabled).cursor === 'not-allowed', mode + ' protected states');
        }
        iframe.remove();
    }
    // Populated history: cover real long filenames and both actions on narrow screens.
    for (const width of [320, 390, 768, 1024, 1440]) {
        const iframe = document.createElement('iframe');
        iframe.style.cssText = 'display:block;border:0;height:600px;width:' + width + 'px';
        const loaded = new Promise(resolve => iframe.onload = resolve);
        iframe.srcdoc = '<!doctype html><html data-cx-theme="dark"><style>' + adminCss + '\\n' + backupCss + '\\n*{box-sizing:border-box}body{margin:0}</style><body class="cx"><main style="grid-column:1/-1;min-width:0;padding:12px"><section class="cx-panel backup-history"><div class="cx-panel-body is-flush"><div class="cx-table-wrap backup-history-table"><table role="table"><thead><tr><th>Backup</th><th>Kind</th><th>Size</th><th>Check</th><th>Actions</th></tr></thead><tbody><tr><td class="backup-name"><span class="cx-mono">clubarr-before-update-1.1.0-dev-20261214-110200.sqlite</span></td><td class="backup-kind"><span class="backup-mobile-label">Kind</span>Before an update</td><td class="backup-size is-num"><span class="backup-mobile-label">Size</span>1.2 MB</td><td class="backup-check"><span class="backup-mobile-label">Check</span>Not checked</td><td class="backup-actions-cell"><div class="cx-actions backup-row-actions"><button class="cx-btn is-sm"><svg width="16" height="16"></svg>Verify</button><button class="cx-btn is-sm"><svg width="16" height="16"></svg>Restore…</button></div></td></tr></tbody></table></div></div></section></main></body></html>';
        document.body.append(iframe);
        await loaded;
        const d = iframe.contentDocument, w = iframe.contentWindow;
        check(d.documentElement.scrollWidth <= width + 1, 'backup history overflow at ' + width);
        const row = d.querySelector('tbody tr');
        check(w.getComputedStyle(row).display === (width <= 1100 ? 'grid' : 'table-row'), 'backup layout at ' + width);
        for (const button of d.querySelectorAll('button')) {
            const bounds = button.getBoundingClientRect();
            check(bounds.width >= 70 && bounds.height <= 64 && bounds.right <= width, 'readable backup action at ' + width);
        }
        iframe.remove();
    }
    result.dataset.result = 'passed';
    result.textContent = cases.length + ' theme/viewport combinations and admin action checks passed';
}
run().catch(error => { result.dataset.result = 'failed'; result.textContent = error.message; });
</script>`;
async function checkInBrowser(fixture) {
    if (engine !== 'chromium') {
        const module = process.env.THEME_PLAYWRIGHT_MODULE;
        assert.ok(module, 'Set THEME_PLAYWRIGHT_MODULE to the installed Playwright index.mjs');
        const playwright = await import(pathToFileURL(module).href);
        const dir = mkdtempSync(join(tmpdir(), 'clubarr-browser-'));
        let browser;
        try {
            const file = join(dir, 'fixture.html');
            writeFileSync(file, fixture);
            browser = await playwright[engine].launch({ headless: true });
            const page = await browser.newPage({ viewport: { width: 1920, height: 1080 }, reducedMotion: 'no-preference' });
            const errors = [];
            page.on('pageerror', error => { errors.push(error.message); console.error(engine + ' page error: ' + error.message); });
            page.on('console', message => { if (message.type() === 'error') console.error(engine + ' console: ' + message.text()); });
            await page.goto(pathToFileURL(file).href);
            try {
                await page.waitForFunction(() => ['passed', 'failed'].includes(document.querySelector('#result')?.dataset.result), null, { timeout: 90000, polling: 100 });
            } catch (error) {
                const state = await page.locator('#result').textContent().catch(() => 'missing marker');
                throw Error(engine + ': fixture did not finish; marker=' + state + '; page errors=' + errors.join('; '), { cause: error });
            }
            const result = await page.locator('#result').evaluate(element => ({ status: element.dataset.result, message: element.textContent }));
            assert.equal(result.status, 'passed', engine + ': ' + result.message);
            console.log(engine + ': ' + result.message);
        } finally {
            try { await browser?.close(); }
            finally { rmSync(dir, { recursive: true, force: true }); }
        }
        return;
    }
    const dir = mkdtempSync(join(tmpdir(), 'clubarr-browser-'));
    try {
        const file = join(dir, 'fixture.html');
        writeFileSync(file, fixture);
        const browser = process.env.CHROME_BIN || ['google-chrome', 'chromium', 'chromium-browser'].find(name => spawnSync(name, ['--version'], { stdio: 'ignore' }).status === 0);
        assert.ok(browser, 'Chromium/Chrome is required for the portal browser gate');
        const run = spawnSync(browser, ['--headless', '--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage', '--no-first-run', '--user-data-dir=' + join(dir, 'profile'), '--virtual-time-budget=30000', '--dump-dom', 'file://' + file], { encoding: 'utf8', timeout: 90000, maxBuffer: 8 * 1024 * 1024 });
        assert.equal(run.status, 0, String(run.error ?? run.stderr).slice(-2000));
        const marker = run.stdout.match(/<output id="result"(?: data-result="([^"]+)")?>([^<]*)<\/output>/);
        assert.equal(marker?.[1], 'passed', marker?.[2] ?? 'No browser result');
        console.log(marker[2]);
    } finally { rmSync(dir, { recursive: true, force: true }); }
}

await checkInBrowser(fixture);

// Build the real SFCs with the production Vue plugin. Keep the fixture in
// memory and outside the app entry graph so no test route ships.
const bundle = await build({
    configFile: false, publicDir: false, logLevel: 'error', plugins: [vue()],
    define: { 'process.env.NODE_ENV': JSON.stringify('production') },
    build: {
        write: false,
        target: 'es2022',
        lib: { entry: 'tests/browser/shared-components.js', name: 'SharedComponents', formats: ['iife'] },
    },
});
const { output } = Array.isArray(bundle) ? bundle[0] : bundle;
const js = output.find(asset => asset.type === 'chunk').code;
const builtCss = output.find(asset => asset.fileName.endsWith('.css')).source;
assert.match(builtCss, /prefers-reduced-motion: *reduce/);
const portalCss = ['public/css/member-tokens.css', 'public/css/portal-chrome.css'].map(source).join('\n');
await checkInBrowser(`<!doctype html><meta charset="utf-8"><style>${portalCss}\n${builtCss}</style>
    <output id="result">running</output><div id="app"></div>
    <script>${js.replaceAll('</script', '<\\/script')}</script>`);

// Exercise the native dialog in the WebKit job that already installs Playwright.
if (engine === 'webkit') await import('./invitation.mjs');
