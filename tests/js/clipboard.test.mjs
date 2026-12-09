import assert from 'node:assert/strict';
import test from 'node:test';
import { copyInvitationLink } from '../../resources/js/support/clipboard.js';

function setup(result = true) {
    const calls = [];
    const input = { focus() { calls.push('focus'); }, select() { calls.push('select'); } };
    const doc = { execCommand(command) { calls.push(command); return result; } };
    return { input, doc, calls };
}

test('modern clipboard copies without selecting the field', async () => {
    const { input, doc, calls } = setup();
    assert.equal(await copyInvitationLink('test-link', input, { clipboard: { async writeText(value) { assert.equal(value, 'test-link'); calls.push('modern'); } } }, doc), true);
    assert.deepEqual(calls, ['modern']);
});

test('plain HTTP without clipboard uses the selected input and legacy copy', async () => {
    const { input, doc, calls } = setup();
    assert.equal(await copyInvitationLink('test-link', input, {}, doc), true);
    assert.deepEqual(calls, ['focus', 'select', 'copy']);
});

test('a rejected modern clipboard falls back to legacy copy', async () => {
    const { input, doc, calls } = setup();
    assert.equal(await copyInvitationLink('test-link', input, { clipboard: { async writeText() { throw new Error('denied'); } } }, doc), true);
    assert.deepEqual(calls, ['focus', 'select', 'copy']);
});

test('blocked or unsupported copy leaves text selected and reports failure', async () => {
    const { input, doc, calls } = setup(false);
    assert.equal(await copyInvitationLink('test-link', input, {}, doc), false);
    assert.deepEqual(calls, ['focus', 'select', 'copy']);
    assert.equal(await copyInvitationLink('test-link', input, {}, {}), false);
    assert.equal(await copyInvitationLink('test-link', input, {}, { execCommand() { throw new Error('denied'); } }), false);
    assert.equal(await copyInvitationLink('test-link', null, {}, doc), false);
});

test('empty links do not overwrite the clipboard', async () => {
    const { input, doc, calls } = setup();
    assert.equal(await copyInvitationLink('', input, {}, doc), false);
    assert.deepEqual(calls, []);
});
