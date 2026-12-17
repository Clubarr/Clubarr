import assert from 'node:assert/strict';
import test from 'node:test';
import { seasonSettings, isSeasonsStudio, selectSeason } from '../../resources/js/support/seasonsStudio.js';

test('new installations show the same effective defaults as the renderer', () => {
    assert.deepEqual(seasonSettings([]), {
        mode: 'auto', preset: 'christmas', intensity: 'extreme', timezone: '', density: 85, speed: 65,
        public: 'yes', member: 'yes', admin: 'no', schedule: '', glow: 90, depth: 100, decorations: 'yes', wind: 'yes',
        palette: 'seasonal', color_primary: '', color_secondary: '',
    });
});

test('saved zero, off and no are not replaced with defaults', () => {
    const values = seasonSettings([{ name: 'glow', value: 0 }, { name: 'mode', value: 'off' },
        { name: 'wind', value: 'no' }, { name: 'density', value: null }]);
    assert.equal(values.glow, 0);
    assert.equal(values.mode, 'off');
    assert.equal(values.wind, 'no');
    assert.equal(values.density, 85);
});

test('only the official Seasons plugin receives this studio', () => {
    assert.equal(isSeasonsStudio({ id: 'clubarr/seasons', source: 'bundled' }), true);
    assert.equal(isSeasonsStudio({ id: 'acme/seasons', source: 'bundled' }), false);
});

test('choosing a season explicitly switches to manual and remains changeable', () => {
    const first = selectSeason(seasonSettings([]), 'halloween');
    assert.equal(first.mode, 'manual');
    assert.equal(first.preset, 'halloween');
    const next = selectSeason(first, 'new-year');
    assert.equal(next.preset, 'new-year');
    assert.equal(next.mode, 'manual');
    assert.equal(next.density, first.density);
    assert.deepEqual(selectSeason(next, 'unknown'), next);
});
