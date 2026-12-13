import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const rail = readFileSync(new URL('../../resources/theme/components/member/TitleRail.css', import.meta.url), 'utf8');

test('scrolling poster rails reserve space for the outer focus ring and theme hover lift', () => {
    const rule = rail.match(/\.mx-rail\s*\{([^}]+)\}/)?.[1] ?? '';
    // A wide poster is 11rem by 16.5rem. At 1.04 scale, with a 4px lift
    // and a 2px outline plus 2px offset, the top needs over 13px at 16px/rem.
    assert.match(rule, /padding:\s*1rem\s+\.75rem\s+\.5rem\s*;/);
    assert.match(rule, /scroll-padding-inline:\s*\.75rem\s*;/);
});
