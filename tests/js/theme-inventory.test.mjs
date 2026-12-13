import assert from 'node:assert/strict';
import test from 'node:test';
import { inventory } from '../../scripts/theme-inventory.mjs';

test('inventory keeps cascade order, duplicate declarations, conditions and priority', () => {
    const rows = inventory('a.vue', '<style scoped>\n@media (width < 30rem) { .a:hover { color:red; color:var(--x)!important } }</style>');
    const declarations = rows.filter(row => row.property);
    assert.deepEqual(declarations.map(row => row.value), ['red', 'var(--x)']);
    assert.equal(declarations[1].line, 2);
    assert.equal(declarations[1].important, true);
    assert.deepEqual(declarations[1].context, ['@media (width < 30rem)', '.a:hover']);
    assert.throws(() => inventory('a.css', '.a {'));
});

test('inventory flags bound geometry, runtime changes and dynamic Blade styles', () => {
    const rows = inventory('x.blade.php', '<x :size="n"/>\nel.style.width = w\n<style>.a {color:{{ $a }}}</style>');
    assert.ok(rows.some(row => row.signals?.includes('binding')));
    assert.ok(rows.some(row => row.signals?.includes('runtime')));
    assert.ok(rows.some(row => row.kind === 'template-css-review' || row.property === 'color'));
});

test('inline styles and conditional Blade declarations keep original values and lines', () => {
    const rows = inventory('a.blade.php', '<style>\n@if ($enabled)\n.a { color: {{ $color }}; }\n@endif\n</style>\n<div style="margin:0; width:50%" :style="dynamic">');
    assert.deepEqual(rows.filter(row => row.property).map(row => [row.line, row.property, row.value]), [
        [3, 'color', '{{ $color }}'], [6, 'margin', '0'], [6, 'width', '50%'],
    ]);
    assert.ok(rows.some(row => row.kind === 'review' && row.text.includes('dynamic')));
});

test('quotes inside Blade expressions do not truncate inline declarations', () => {
    const rows = inventory('mail.blade.php', `<body style="font-family:{{ $a ? $font : "Arial" }};color:red"><div style='padding:0'>`);
    assert.deepEqual(rows.filter(row => row.property).map(row => row.value), [
        '{{ $a ? $font : "Arial" }}', 'red', '0',
    ]);
});
