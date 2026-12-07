import assert from 'node:assert/strict';
import test from 'node:test';
import { bandwidth, changePct, clock, decisionLabel, heatmapMatrix, progress, resolutionLabel, totalBandwidth, weekdays, withId } from '../../resources/js/support/analytics.js';

test('resolution reads as the names people know', () => {
    assert.equal(resolutionLabel(2160), '4K');
    assert.equal(resolutionLabel(1080), '1080p');
    assert.equal(resolutionLabel(800), '720p');
    assert.equal(resolutionLabel(480), 'SD');
    assert.equal(resolutionLabel(null), null);
    assert.equal(resolutionLabel(0), null);
});

test('an unknown decision reads Unknown', () => {
    assert.equal(decisionLabel('transcode'), 'Transcode');
    assert.equal(decisionLabel(null), 'Unknown');
    assert.equal(decisionLabel('x'), 'Unknown');
});

test('change is null, not 0, when it cannot be told', () => {
    assert.equal(changePct(150, 100), 50);
    assert.equal(changePct(50, 100), -50);
    assert.equal(changePct(5, 0), null);
    assert.equal(changePct(null, 10), null);
    assert.equal(changePct(10, null), null);
    assert.equal(changePct(0, 10), -100);
});

test('bandwidth switches to Mbps and a missing value is a dash', () => {
    assert.equal(bandwidth(850, 'en'), '850 kbps');
    assert.equal(bandwidth(4200, 'en'), '4.2 Mbps');
    assert.equal(bandwidth(null), '—');
});

test('total bandwidth falls back to bitrate and says so', () => {
    assert.deepEqual(totalBandwidth([{ bandwidthKbps: 1000, bitrateKbps: 5 }, { bandwidthKbps: null, bitrateKbps: 2000 }]), { kbps: 3000, estimated: true });
    assert.deepEqual(totalBandwidth([{ bandwidthKbps: 1000 }]), { kbps: 1000, estimated: false });
    assert.deepEqual(totalBandwidth([]), { kbps: 0, estimated: false });
});

test('progress is clamped and needs a duration', () => {
    assert.equal(progress(30, 120), 25);
    assert.equal(progress(500, 100), 100);
    assert.equal(progress(10, null), null);
    assert.equal(progress(10, 0), null);
    assert.equal(clock(3725000), '1:02:05');
    assert.equal(clock(95000), '1:35');
});

test('heatmap becomes 7 x 24 and ignores bad cells', () => {
    const { rows, max } = heatmapMatrix([[0, 20, 3], [6, 23, 9], [7, 1, 5], [1, 24, 5]]);
    assert.equal(rows.length, 7);
    assert.equal(rows[0].length, 24);
    assert.equal(rows[0][20], 3);
    assert.equal(rows[6][23], 9);
    assert.equal(max, 9);
    assert.equal(heatmapMatrix(null).max, 0);
});

test('weekdays start on Sunday; ids go into link templates', () => {
    assert.match(weekdays('en')[0], /Sun/);
    assert.equal(withId('/m/__ID__', 5), '/m/5');
    assert.equal(withId(null, 5), null);
});
