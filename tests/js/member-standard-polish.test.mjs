import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const css = path => readFileSync(new URL('../../resources/theme/' + path, import.meta.url), 'utf8');

test('member navigation keeps a non-colour active indicator on mobile and desktop', () => {
    const shell = css('member.css');
    assert.match(shell, /\.mx-nav-link\[aria-current="page"\][^}]*font-weight: 700/);
    assert.match(shell, /\.mx-tab\[aria-current="page"\]::before[^}]*background: currentColor/);
});

test('dashboard and server cards honour the existing component shadow and radius contract', () => {
    const home = css('pages/MemberHome.css');
    const server = css('components/member/ServerTile.css');
    assert.match(home, /\.portal-hero\s*\{[^}]*box-shadow: var\(--v3-shadow,/);
    assert.match(home, /\.portal-hero\s*\{[^}]*border-radius: var\(--mx-radius\)/);
    assert.match(server, /\.mx-server\s*\{[^}]*box-shadow: var\(--v3-shadow,/);
});

test('new hover motion is opt-in by device and respects reduced motion and effects off', () => {
    const home = css('pages/MemberHome.css');
    assert.match(home, /@media \(hover: hover\) and \(prefers-reduced-motion: no-preference\)/);
    assert.match(home, /:global\(\[data-theme-motion="off"\]\) \.home-action[^}]*transition: none[^}]*transform: none/);
});
