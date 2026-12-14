import AdminTabs from '../../resources/js/components/admin/Tabs.vue';
import BarChart from '../../resources/js/components/admin/BarChart.vue';
import AdminSettingFields from '../../resources/js/components/AdminSettingFields.vue';
import { createApp, h, nextTick, ref } from 'vue';
import '../../resources/theme/index.js';
import presets from '../../resources/theme/presets.json';
import componentTokens from '../../resources/theme/component-tokens.json';
import Panel from '../../resources/js/components/admin/Panel.vue';
import SeasonsStudio from '../../resources/js/components/admin/SeasonsStudio.vue';
import SectionLinks from '../../resources/js/components/admin/SectionLinks.vue';
import { seasonDefaults } from '../../resources/js/support/seasonsStudio.js';
import ThemeStudioDraft from '../../resources/js/components/admin/ThemeStudioDraft.vue';
import Meter from '../../resources/js/components/admin/Meter.vue';
import StatusBadge from '../../resources/js/components/admin/StatusBadge.vue';
import ConfirmDialog from '../../resources/js/components/admin/ConfirmDialog.vue';
import Skeleton from '../../resources/js/components/admin/Skeleton.vue';
import MxStatus from '../../resources/js/components/member/MxStatus.vue';
import MxNotice from '../../resources/js/components/member/MxNotice.vue';
import MxEmpty from '../../resources/js/components/member/MxEmpty.vue';
import MxDialog from '../../resources/js/components/member/MxDialog.vue';
import MxToggle from '../../resources/js/components/member/MxToggle.vue';
import MxTabs from '../../resources/js/components/member/MxTabs.vue';
import MxJoinProgress from '../../resources/js/components/member/MxJoinProgress.vue';

const result = document.getElementById('result');
const root = document.documentElement;
const tabs = [{ key: 'first', label: 'First' }, { key: 'last', label: 'Last' }];
const get = selector => document.querySelector(selector);
const style = selector => getComputedStyle(get(selector));

async function mount(scope, mode, name) {
    const tag = [scope, mode, name].join('/');
    const check = (ok, detail) => { if (!ok) throw Error(tag + ' ' + detail); };
    const admin = scope === 'admin';
    const customValues = { 'component-padding': '2rem', 'component-empty-icon': '40px', 'component-gap': '1.25rem', 'component-icon-stroke': '2.5' };
    const custom = Object.fromEntries(Object.entries(customValues).map(([key, value]) => [componentTokens[key].key, value]));
    const preset = name === 'custom' ? { ...presets.compact, ...custom } : presets[name];
    root.dataset.mxTheme = root.dataset.cxTheme = mode;
    root.removeAttribute('style');
    for (const [key, value] of Object.entries(preset ?? {})) root.style.setProperty('--v3-' + key, value);
    if (name === 'custom') {
        root.style.setProperty('--v3-success-glyph-circle', 'none');
        root.style.setProperty('--v3-success-glyph-plain', 'inline-block');
    }
    const open = ref(false);
    const selected = ref('first');
    const app = createApp({
        render() {
            const modal = { open: open.value, title: 'Review', onClose: () => { open.value = false; } };
            return h('section', { class: admin ? 'cx' : scope === 'public' ? 'mx mx-public' : 'mx' }, [
                h('main', { style: 'grid-column:1/-1;min-width:0' }, [
                    h('button', { id: 'open', onClick: () => { open.value = true; } }, 'Open'),
                    ...(admin ? [
                        h('div', { style: 'width: 280px; max-width: 100%' }, [
                            h(AdminTabs, { active: 'Overview', tabs: ['Overview', 'Live', 'Members', 'Statistics', 'Automation', 'Requests', 'Reports']
                                .map(key => ({ key, label: key, url: 'https://clubarr.invalid/' + key })) }),
                        ]),
                        h(Panel, { title: 'Accounts' }, () => [
                            h(StatusBadge, { status: 'ok', label: 'Ready' }),
                            h(Meter, { value: 37, label: 'Capacity' }), h(Skeleton),
                        ]),
                        h(BarChart, { title: 'Usage', data: [{ label: 'Day', values: { value: 3 } }] }),
                        h(AdminSettingFields, { fields: [{ type: 'textarea', id: 'notes', label: 'Notes' }], form: { notes: '', errors: {} } }),
                        h(ConfirmDialog, { ...modal, danger: true, acknowledge: 'I understand' }),
                    ] : [
                        h(MxStatus, { status: 'ok', label: 'Ready' }),
                        h(MxNotice, { tone: 'fail', title: 'Unavailable' }),
                        h(MxEmpty, { title: 'No entries' }), h(MxJoinProgress, { current: 0 }),
                        h(MxToggle, { label: 'Updates', disabled: true }),
                        h(MxTabs, { label: 'Sections', tabs, modelValue: selected.value,
                            'onUpdate:modelValue': key => { selected.value = key; } }),
                        h(MxDialog, modal),
                    ]),
                ]),
            ]);
        },
    });
    app.mount('#app');
    await nextTick();
    const status = get(admin ? '.cx-status' : '.mx-status');
    check(status.textContent.includes('Ready') && status.querySelector('svg[aria-hidden=true]'), 'status label and decorative icon');
    const circle = status.querySelector('[data-glyph-variant="circle"]');
    const plain = status.querySelector('[data-glyph-variant="plain"]');
    check(circle && plain && circle.getAttribute('aria-hidden') === 'true' && plain.getAttribute('aria-hidden') === 'true', 'both glyph alternatives are decorative');
    check((getComputedStyle(circle).display === 'none') === (name === 'custom') && (getComputedStyle(plain).display === 'none') === (name !== 'custom'), 'exactly one semantic glyph displayed');
    if (admin) {
        const nav = get('.cx-tabs');
        check(nav.querySelector('[aria-current="page"]').textContent.trim() === 'Overview', 'active analytics tab');
        check(nav.scrollWidth <= nav.clientWidth && [...nav.children].every(tab => tab.scrollWidth <= tab.clientWidth + 1), 'tabs fit narrow panels');
        check(style('.cx-axis-value').textAnchor === 'end' && style('.cx-axis-category').textAnchor === 'middle', 'axis alignment');
        check(get('#notes').rows === 4 && get('#notes').labels[0].textContent === 'Notes', 'textarea geometry and label');
        check(style('.cx-panel-body').paddingLeft === (preset ? parseFloat(preset.padding) * 16 : 16) + 'px', 'panel padding');
        check(get('[role=meter]').ariaValueNow === '37' && get('.cx-meter span').style.width === '37%', 'meter');
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) check(style('.cx-skeleton').animationName === 'none', 'reduced motion');
    } else {
        check(get('[role=alert]') && get('[role=switch]').disabled, 'feedback and switch');
        check(style('.mx-empty > svg').width === (preset?.['empty-icon'] ?? '28px'), 'empty icon');
        if (name === 'custom') check(parseFloat(style('.mx-empty > svg').strokeWidth) === 2.5, 'custom icon stroke');
        check(style('.join-stage-icon').display === 'grid', 'scoped CSS');
        const first = get('#tab-first');
        first.focus();
        first.dispatchEvent(new KeyboardEvent('keydown', { key: 'End', bubbles: true }));
        await nextTick();
        check(document.activeElement.id === 'tab-last' && get('#tab-last').ariaSelected === 'true', 'tab focus');
    }
    get('#open').focus();
    get('#open').click();
    await nextTick();
    await nextTick();
    const dialog = get('dialog');
    check(dialog.open && dialog.contains(document.activeElement), 'modal focus');
    if (admin) {
        check(get('.cx-btn.is-danger').disabled, 'destructive acknowledgement');
        get('dialog input').click();
        await nextTick();
        check(!get('.cx-btn.is-danger').disabled, 'acknowledgement state');
    }
    dialog.dispatchEvent(new Event('cancel', { cancelable: true }));
    await nextTick();
    await nextTick();
    check(!dialog.open && document.activeElement.id === 'open', 'cancel and focus restoration');
    app.unmount();
}

async function studio() {
    root.removeAttribute('style');
    root.style.setProperty('--v3-gap', '1.5rem');
    root.style.setProperty('--v3-dialog-width', '1px');
    const app = createApp({ render: () => h('section', { class: 'cx' }, [h(ThemeStudioDraft)]) });
    app.mount('#app');
    await nextTick();
    const check = (ok, detail) => { if (!ok) throw Error('studio ' + detail); };
    const click = label => [...document.querySelectorAll('.studio-draft button')].find(button => button.textContent.trim() === label).click();
    const input = get('.studio-draft textarea');
    const set = value => { input.value = value; input.dispatchEvent(new Event('input', { bubbles: true })); };
    check(![...document.querySelectorAll('.studio-draft button')].some(button => button.textContent.trim() === 'Apply theme'), 'must not activate');
    check(Math.abs(parseFloat(style('.tp-body').gap) - 11.2) < 0.1, 'inheritance isolation');
    set(JSON.stringify({ engine: 3, base: 'classic', tokens: { light: { 'component-gap': '1rem', 'component-corner-radius': '16px', 'component-status-success-glyph': 'plain', 'component-notice-icon': '28px', 'component-skeleton-height': '1.25rem', 'component-dialog-width': '24rem' }, dark: {} } }));
    await nextTick();
    click('Import draft');
    await nextTick();
    check(style('.tp-body').gap === '16px' && style('.tp-stage').borderTopLeftRadius === '16px', 'live preview of imported draft');
    check(style('.tp-sample-status [data-theme-glyph="success"][data-glyph-variant="circle"]').display === 'none' && style('.tp-sample-status [data-theme-glyph="success"][data-glyph-variant="plain"]').display !== 'none', 'live glyph preview');
    check(style('.tp-sample-notice svg').width === '28px', 'notice icon preview');
    check(style('.tp-sample-skeleton').height === '20px', 'skeleton height preview');
    check(style('.tp-sample-dialog').maxWidth === '384px', 'dialog width preview');
    const width = get('.tp-width-select');
    width.value = 'phone';
    width.dispatchEvent(new Event('change', { bubbles: true }));
    await nextTick();
    check(get('.tp-stage').getAttribute('data-preview-width') === 'phone' && get('.tp-stage').getBoundingClientRect().width <= 375.1, 'phone width preview');
    check(get('.tp-contrast') && get('.tp-contrast').textContent.includes('4.5'), 'contrast diagnostics');
    // The dependency upgrade must render real SVG charts, not merely mount
    // placeholder figures or silently display the accessible fallback.
    const chartsRendered = () => {
        const boxes = [...document.querySelectorAll('.tp-sample-charts .ca-chart [role="img"]')];
        return boxes.length === 3 && boxes.every(box => box.querySelector('svg path, svg rect, svg text'));
    };
    for (let attempt = 0; attempt < 200 && !chartsRendered(); attempt++) {
        if (get('.tp-sample-charts .ca-chart [role="status"]')) throw Error('studio chart fallback activated');
        await new Promise(resolve => setTimeout(resolve, 25));
    }
    check(chartsRendered(), 'all three actual SVG chart previews render');
    click('Export draft');
    await nextTick();
    check(JSON.parse(input.value).tokens.light['component-gap'] === '1rem', 'export');
    set('{"engine":3,"base":"classic","tokens":{"light":{"component-gap":"url(unsafe)"},"dark":{}}}');
    await nextTick();
    click('Import draft');
    await nextTick();
    check(style('.tp-body').gap === '16px' && get('.studio-draft [role=status]').textContent.includes('Invalid'), 'invalid import retains draft');
    click('Reset draft');
    await nextTick();
    check(input.value === '' && style('.tp-body').gap !== '16px', 'reset');
    app.unmount();
    root.removeAttribute('style');
}


async function seasonalControls() {
    const values = ref({ ...seasonDefaults });
    let saves = 0;
    const app = createApp({
        render() {
            return h('section', { class: 'cx' }, [
                h(SectionLinks, { label: 'Plugin sections', sections: [{ id: 'season-settings', label: 'Season settings' }] }),
                h('div', { id: 'season-settings' }, [
                    h(SeasonsStudio, {
                        values: values.value, fields: Object.keys(seasonDefaults).map(name => ({ name })), errors: {}, enabled: true, dirty: true,
                        onChange: (key, value) => { values.value[key] = value; },
                        onSave: () => { saves++; },
                        onReset: () => { values.value = { ...seasonDefaults }; },
                    }),
                ]),
            ]);
        },
    });
    app.mount('#app');
    await nextTick();
    const check = (ok, message) => { if (!ok) throw Error('Seasons controls: ' + message); };
    check(get('.cx-section-links a').getAttribute('href') === '#season-settings' && get('#season-settings'), 'section link target exists');
    for (const season of ['halloween', 'new-year', 'christmas']) {
        get('[data-season="' + season + '"]').click();
        await nextTick();
        check(values.value.preset === season && values.value.mode === 'manual', 'select ' + season);
        check(get('[data-season="' + season + '"]').getAttribute('aria-pressed') === 'true', 'selected state ' + season);
        check(document.querySelectorAll('.visual-preview-stage canvas').length === 1, 'one live preview canvas');
    }
    const previewButton = label => [...document.querySelectorAll('.visual-preview button')].find(button => button.textContent.trim() === label);
    previewButton('Stop preview').click();
    await nextTick();
    check(!get('.visual-preview-stage canvas'), 'stop preview');
    previewButton('Play preview').click();
    await nextTick();
    check(document.querySelectorAll('.visual-preview-stage canvas').length === 1, 'restart preview');
    const save = get('.seasons-save button.is-primary');
    save.click();
    await nextTick();
    check(saves === 1, 'save emits one submission');
    app.unmount();
    check(!get('.clubarr-visual-effects'), 'preview renderer removed on unmount');
}

async function run() {
    let count = 0;
    for (const name of ['default', ...Object.keys(presets), 'custom']) {
        for (const scope of ['admin', 'member', 'public']) {
            for (const mode of ['light', 'dark']) {
                result.textContent = 'running ' + [scope, mode, name].join('/');
                await mount(scope, mode, name);
                count++;
            }
        }
    }
    result.textContent = 'running studio';
    await studio();
    result.textContent = 'running seasonal controls';
    await seasonalControls();
    result.dataset.result = 'passed';
    result.textContent = count + ' mounted Vue theme combinations and studio draft checks passed';
}

run().catch(error => {
    result.dataset.result = 'failed';
    result.textContent = error.message;
});
