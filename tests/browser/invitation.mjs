import { build } from 'vite';
import vue from '@vitejs/plugin-vue';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';

const playwright = await import(pathToFileURL(process.env.THEME_PLAYWRIGHT_MODULE));
const engine = process.env.THEME_BROWSER || 'chromium';
const entry = process.cwd() + '/tests/browser/invitation-entry.js';
const bundle = await build({
    configFile: false, publicDir: false, logLevel: 'error',
    plugins: [vue(), {
        name: 'invitation-fixture', enforce: 'pre',
        resolveId(id) { if ([entry, '@inertiajs/vue3'].includes(id)) return id; },
        load(id) {
            if (id === '@inertiajs/vue3') return 'export const router = {}, usePage = () => ({props: window.fixture})';
            if (id === entry) return `
                import { createApp, h } from 'vue';
                import Invitation from '/resources/js/components/InvitationCelebration.vue';
                createApp({ render: () => h(Invitation, { celebration: { key: 'demo', motion: true, intensity: 'extreme' } }) }).mount('#app');
            `;
        },
    }],
    define: { 'process.env.NODE_ENV': JSON.stringify('production') },
    build: { write: false, lib: { entry, name: 'Invitation', formats: ['iife'] } },
});
const { output } = Array.isArray(bundle) ? bundle[0] : bundle;
const css = ['public/css/member-tokens.css', 'public/css/portal-chrome.css', 'resources/theme/visual-effects.css', 'resources/theme/member.css']
    .map(path => readFileSync(path, 'utf8')).join('\n') + output.find(x => x.fileName.endsWith('.css')).source;
const translations = JSON.parse(readFileSync('lang/da.json'));
const cinema = JSON.parse(readFileSync('plugins/clubarr/theme-cinema/plugin.json')).theme.tokens;
const browser = await playwright[engine].launch({ executablePath: process.env.BROWSER_PATH });
try {
    for (const width of [320, 375, 390, 430, 768, 1440]) {
        const mode = [375, 430, 768].includes(width) ? 'light' : 'dark';
        const page = await browser.newPage({ viewport: { width, height: width === 320 ? 568 : 850 }, reducedMotion: width === 375 ? 'reduce' : 'no-preference' });
        const tokens = [430, 1440].includes(width) ? cinema[mode] : {};
        const vars = Object.entries(tokens).map(([name, value]) => `--mx-${name}:${value}`).join(';');
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.on('console', msg => { if (msg.type() === 'error') errors.push(msg.text()); });
        await page.route('https://invitation.test/', route => route.fulfill({ contentType: 'text/html', body: `<html data-mx-theme="${mode}"><style>${css}
            body {margin:0;font:16px system-ui} * {box-sizing:border-box}
            :root {--accent:${mode === 'dark' ? '#e8b44c' : '#7c3aed'};--on-accent:${mode === 'dark' ? '#191522' : 'white'};${vars}}
            </style><main tabindex="-1" id="mx-content"><div class="mx mx-public" id="app"></div></main></html>` }));
        await page.goto('https://invitation.test/');
        await page.evaluate(props => { window.fixture = props; }, {
            themeMotionEnabled: width !== 430,
            locale: width < 390 ? 'da' : 'en', translations: width < 390 ? translations : {},
        });
        await page.addScriptTag({ content: output.find(x => x.type === 'chunk').code });
        assert.deepEqual(errors, []);
        const dialog = page.locator('dialog');
        await dialog.waitFor({ timeout: 15000 });
        if (process.env.SHOTS) {
            await page.waitForTimeout(1400);
            await page.screenshot({ path: `${process.env.SHOTS}/${width}.png` });
        }
        assert.deepEqual(errors, []);
        assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth));
        assert.equal(await dialog.locator('h2').textContent(), width < 390 ? 'Du er inviteret!' : 'You’re invited!');
        assert.equal(await dialog.locator('canvas').count(), [375, 430].includes(width) ? 0 : 1);
        if ([375, 430].includes(width)) assert.equal(await dialog.evaluate(el => el.getAnimations({ subtree: true }).length), 0);
        const buttons = dialog.locator('button');
        const boxes = await buttons.evaluateAll(nodes => nodes.map(node => node.getBoundingClientRect().toJSON()));
        assert.equal(boxes.length, 3);
        for (const [i, box] of boxes.entries()) {
            assert.ok(box.height >= 44 && box.width >= 44 && box.left >= 0 && box.right <= width);
            assert.ok(boxes.slice(i + 1).every(b => b.top >= box.bottom || b.left >= box.right));
        }
        await page.keyboard.press('Tab');
        assert.ok(await buttons.first().evaluate(el => el.matches(':focus-visible') && getComputedStyle(el).outlineStyle !== 'none'));
        if (width === 320) await page.keyboard.press('Enter');
        else if (width === 375) await page.keyboard.press('Escape');
        else if (width === 390) {
            await buttons.nth(1).click();
            assert.equal(await page.evaluate(() => localStorage.getItem('clubarr-visual-effects')), 'off');
        } else await buttons.last().click();
        await dialog.waitFor({ state: 'hidden' });
        assert.equal(await dialog.locator('canvas').count(), 0);
        assert.deepEqual(errors, []);
        await page.close();
    }
} finally {
    await browser.close();
}
