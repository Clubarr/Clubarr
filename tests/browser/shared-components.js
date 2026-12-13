import BarChart from '../../resources/js/components/admin/BarChart.vue';
import AdminSettingFields from '../../resources/js/components/AdminSettingFields.vue';
import { createApp, h, nextTick, ref } from 'vue';
import '../../resources/theme/index.js';
import presets from '../../resources/theme/presets.json';
import componentTokens from '../../resources/theme/component-tokens.json';
import Panel from '../../resources/js/components/admin/Panel.vue';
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
    const open = ref(false);
    const selected = ref('first');
    const app = createApp({
        render() {
            const modal = { open: open.value, title: 'Review', onClose: () => { open.value = false; } };
            return h('section', { class: admin ? 'cx' : scope === 'public' ? 'mx mx-public' : 'mx' }, [
                h('main', { style: 'grid-column:1/-1;min-width:0' }, [
                    h('button', { id: 'open', onClick: () => { open.value = true; } }, 'Open'),
                    ...(admin ? [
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
    if (admin) {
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

async function run() {
    let count = 0;
    for (const name of ['default', ...Object.keys(presets), 'custom']) {
        for (const scope of ['admin', 'member', 'public']) {
            for (const mode of ['light', 'dark']) {
                await mount(scope, mode, name);
                count++;
            }
        }
    }
    result.dataset.result = 'passed';
    result.textContent = count + ' mounted Vue theme combinations passed';
}

run().catch(error => {
    result.dataset.result = 'failed';
    result.textContent = error.message;
});
