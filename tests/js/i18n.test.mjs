import assert from 'node:assert/strict';
import test from 'node:test';
import { locale, setTranslations, t, tc } from '../../resources/js/support/i18n.js';

test('english text is its own key and placeholders are filled', () => {
    setTranslations({}, 'en');
    assert.equal(t('Hello :name', { name: 'Ana' }), 'Hello Ana');
    assert.equal(t('Nothing to replace'), 'Nothing to replace');
    assert.equal(locale(), 'en');
});

test('a danish line replaces the english text, unknown texts stay english', () => {
    setTranslations({ 'Hello :name': 'Hej :name', 'Ends :date': 'Slutter :date' }, 'da');
    assert.equal(t('Hello :name', { name: 'Ana' }), 'Hej Ana');
    assert.equal(t('Not translated yet'), 'Not translated yet');
    assert.equal(locale(), 'da');
});

test('placeholders are replaced whole, longest first, and capitalised forms follow', () => {
    setTranslations({}, 'en');
    assert.equal(t(':count of :counter', { count: 1, counter: 9 }), '1 of 9');
    assert.equal(t(':Name is here', { name: 'ana' }), 'Ana is here');
    assert.equal(t(':NAME', { name: 'ana' }), 'ANA');
});

test('choices pick the form for the count, like trans_choice', () => {
    setTranslations({ '{1} :count title|[2,*] :count titles': '{1} :count titel|[2,*] :count titler' }, 'da');
    assert.equal(tc('{1} :count title|[2,*] :count titles', 1), '1 titel');
    assert.equal(tc('{1} :count title|[2,*] :count titles', 4), '4 titler');
    setTranslations({}, 'en');
    assert.equal(tc('one request|:count requests', 1), 'one request');
    assert.equal(tc('one request|:count requests', 0), '0 requests');
    assert.equal(tc('{0} No requests|{1} One request|[2,*] :count requests', 0), 'No requests');
});
