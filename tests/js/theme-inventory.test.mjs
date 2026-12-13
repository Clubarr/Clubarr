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
