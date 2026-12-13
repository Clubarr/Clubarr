import assert from 'node:assert/strict';
import test from 'node:test';
import { seasonSettings, isSeasonsStudio } from '../../resources/js/support/seasonsStudio.js';

test('new installations show the same effective defaults as the renderer', () => {
    assert.deepEqual(seasonSettings([]), {
        mode: 'auto', preset: 'christmas', intensity: 'extreme', timezone: '', density: 85, speed: 65,
        public: 'yes', member: 'yes', admin: 'no', schedule: '', glow: 90, depth: 100, decorations: 'yes', wind: 'yes',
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
