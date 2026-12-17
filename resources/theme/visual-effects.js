const presets = {
    christmas: { kind: 'snow', colors: ['#f5fbff', '#d2eaff', '#a8d9ff', '#fff0c1'], ambient: ['#1b67af', '#edb342', '#008b65'] },
    'new-year': { kind: 'burst', colors: ['#ffda67', '#ff489a', '#b978ff', '#35dfff', '#6affbb'], ambient: ['#5b28a5', '#e4a734', '#1d77bb'] },
    halloween: { kind: 'bat', colors: ['#9b69e6', '#ff8a28', '#614088', '#ffd188'], ambient: ['#51248c', '#d96b18', '#331b54'] },
    spring: { kind: 'petal', colors: ['#ffc4df', '#f082bd', '#fff0f8', '#b7e5a0'], ambient: ['#c667ac', '#8aca7c', '#ffc2e4'] },
    easter: { kind: 'egg', colors: ['#f2a0d4', '#a2d9fb', '#ffe6a4', '#c4e7a5'], ambient: ['#e1a3d8', '#83b9e8', '#f9d775'] },
    summer: { kind: 'spark', colors: ['#fff0a0', '#ffd062', '#fff9dc', '#a9eaff'], ambient: ['#ed9a2c', '#f8ce59', '#2aa7c7'] },
    autumn: { kind: 'leaf', colors: ['#d86632', '#e4a02e', '#f2bf57', '#a64730'], ambient: ['#ce6320', '#dba231', '#994629'] },
    valentine: { kind: 'heart', colors: ['#ff739e', '#ffbccf', '#df3d70', '#ffe0e8'], ambient: ['#c12a69', '#e782a5', '#ad4d9d'] },
    invitation: { kind: 'confetti', colors: ['--mx-accent', '--mx-accent-text', '--mx-muted'], ambient: [] },
};

export function visualPreset(name) {
    return Object.hasOwn(presets, name) ? presets[name] : null;
}

export function effectBudget(intensity, density = 85, compact = false) {
    const cap = ({ subtle: 65, celebration: 155, extreme: 320 })[intensity] ?? 155;
    const value = Number(density);
    return Math.max(12, Math.round(cap * Math.min(100, Math.max(10, Number.isFinite(value) ? value : 85)) / 100 * (compact ? .55 : 1)));
}

const clamp = (value, fallback, min = 0) => {
    const n = value === '' || value == null ? fallback : Number(value);
    return Math.max(min, Math.min(100, Number.isFinite(n) ? n : fallback));
};
function customColors(config) {
    const colors = Array.isArray(config.colors) ? config.colors : [config.color_primary, config.color_secondary];
    return colors.length === 2 && colors.every(color => typeof color === 'string' && /^#[0-9a-f]{6}$/i.test(color))
        ? colors.map(color => color.toLowerCase()) : null;
}

function paletteOptions(config) {
    if (config.preset === 'invitation') return {};
    if (config.palette === 'theme') return { palette: 'theme' };
    const colors = config.palette === 'custom' ? customColors(config) : null;
    return colors ? { palette: 'custom', colors } : {};
}

export function resolveEffectPalette(config, readTheme = () => '') {
    const preset = visualPreset(config.preset) ?? visualPreset('christmas');
    if (config.preset === 'invitation' || config.palette === 'theme') {
        const accent = readTheme('accent') || preset.colors[0];
        const text = readTheme('accent-text') || accent;
        const muted = readTheme('muted') || text;
        return { colors: [accent, text, muted], ambient: config.preset === 'invitation' ? [] : [accent, text] };
    }
    const colors = config.palette === 'custom' ? customColors(config) : null;
    return colors ? { colors, ambient: colors } : { colors: preset.colors, ambient: preset.ambient };
}

function themeReader(host) {
    const shell = host.closest?.('.cx, .mx') ?? (host === document.body ? document.querySelector('.cx, .mx') : null) ?? host;
    const prefix = shell.classList?.contains('cx') ? 'cx' : 'mx';
    const style = getComputedStyle(shell);
    return key => style.getPropertyValue('--' + prefix + '-' + key).trim() || style.color;
}

export function previewOptions(config = {}) {
    return {
        preset: visualPreset(config.preset) ? config.preset : 'christmas',
        intensity: ['subtle', 'celebration', 'extreme'].includes(config.intensity) ? config.intensity : 'extreme',
        density: clamp(config.density, 85, 10), speed: clamp(config.speed, 65, 10),
        glow: clamp(config.glow, 90), depth: clamp(config.depth, 100),
        decorations: ![false, 'no'].includes(config.decorations),
        wind: ![false, 'no'].includes(config.wind),
        ...paletteOptions(config),
    };
}

// Keep full-resolution effects in the available content area, not on navigation.
export function effectViewport(height, headers = [], footers = []) {
    const top = Math.min(height, Math.max(0, ...headers.filter(r => r.bottom > 0 && r.top < height).map(r => r.bottom)));
    const bottom = Math.max(top, Math.min(height, ...footers.filter(r => r.bottom > r.top && r.bottom > 0 && r.top < height).map(r => Math.max(0, r.top))));
    return { top, bottom };
}
export function showEffectsToggle(effects, celebration = null) {
    return (Array.isArray(effects) && effects.length > 0) || Boolean(celebration?.key);
}

const rand = (a, b) => a + Math.random() * (b - a);
const choose = a => a[Math.floor(Math.random() * a.length)];

export function mountVisualEffects(host, options = [], { celebration = false } = {}) {
    const configs = options.filter(x => x && visualPreset(x.preset)).slice(0, 3).map(previewOptions);
    if (!configs.length || typeof window === 'undefined') return () => {};
    const motion = window.matchMedia('(prefers-reduced-motion: reduce), (forced-colors: active)');
    if (celebration && motion.matches) return () => {};
    const readTheme = themeReader(host);
    const palettes = new Map(configs.map(config => [config, resolveEffectPalette(config, readTheme)]));
    const canvas = document.createElement('canvas');
    canvas.className = 'clubarr-visual-effects';
    canvas.setAttribute('aria-hidden', 'true');
    const ctx = canvas.getContext('2d');
    if (!ctx) return () => {};
    host.append(canvas);
    let w = 0, h = 0, frame = 0, last = 0, elapsed = 0, nextBurst = 0, stopped = false;
    let particles = [];
    let contentTop = 0;
    let contentBottom = 0;
    function measureContent() {
        if (host !== document.body) return { top: 0, bottom: h };
        const rects = selector => [...document.querySelectorAll(selector)].map(el => el.getBoundingClientRect());
        return effectViewport(h, rects('.mx-bar, header.portal-header, .cx-topbar'), rects('.mx-tabbar'));
    }
    let quality = 1, slowFrames = 0;
    const resize = () => {
        const bounds = host === document.body ? { width: window.innerWidth, height: window.innerHeight } : host.getBoundingClientRect();
        w = Math.max(1, bounds.width); h = Math.max(1, bounds.height);
        const ratio = Math.min(window.devicePixelRatio || 1, celebration ? 1.25 : 1.75);
        canvas.width = Math.ceil(w * ratio); canvas.height = Math.ceil(h * ratio);
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    };
    const observer = typeof ResizeObserver === 'function' ? new ResizeObserver(resize) : null;
    observer?.observe(host);
    window.addEventListener('resize', resize);
    resize();
    const make = (config, burst = false, x = rand(0, w), y = rand(-h, 0)) => {
        const preset = visualPreset(config.preset), z = 1 - rand(0, .8) * config.depth / 100, a = rand(0, Math.PI * 2), v = rand(45, 230);
        const speed = Number(config.speed) || 65;
        const scale = .4 + Math.max(10, Math.min(100, speed)) / 100;
        return { config, kind: burst ? 'firework' : preset.kind === 'burst' ? 'confetti' : preset.kind,
            x, y, z, size: rand(2, 9) * z + 1, angle: rand(0, Math.PI * 2), spin: rand(-2, 2),
            vx: burst ? Math.cos(a) * v : rand(-12, 12) * scale, vy: burst ? Math.sin(a) * v : rand(18, 68) * z * scale,
            color: choose(palettes.get(config).colors), life: burst ? rand(.8, 2.2) : Infinity, max: burst ? 2.2 : Infinity };
    };
    function burst(config, x, y, count) {
        for (let i = 0; i < count; i++) particles.push(make(config, true, x, y));
    }
    function ambient(config) {
        const palette = palettes.get(config), strong = config.intensity === 'extreme';
        const opacity = (strong ? .085 : .035) * config.glow / 100;
        for (let i = 0; i < palette.ambient.length; i++) {
            const x = w * (.15 + i * .35) + Math.sin(elapsed * .45 + i) * w * .08;
            const y = h * (.10 + .14 * (i % 2));
            const r = Math.max(w, h) * .55;
            const g = ctx.createRadialGradient(x, y, 0, x, y, r);
            g.addColorStop(0, palette.ambient[i]); g.addColorStop(1, 'transparent');
            ctx.globalAlpha = opacity; ctx.fillStyle = g; ctx.fillRect(0, 0, w, h);
        }
        ctx.globalAlpha = 1;
        if (config.decorations && config.preset === 'christmas' && config.intensity !== 'subtle') {
            ctx.lineWidth = 1; ctx.strokeStyle = '#778b79'; ctx.beginPath();
            ctx.moveTo(0, contentTop + 7); ctx.quadraticCurveTo(w / 2, contentTop + 42, w, contentTop + 7); ctx.stroke();
            const count = Math.max(8, Math.floor(w / 32));
            for (let i = 0; i < count; i++) {
                const f = i / (count - 1), x = f * w, y = contentTop + 7 + 70 * f * (1 - f);
                const lights = config.palette ? palette.colors : ['#ffcc64', '#ff526e', '#70efbb', '#7edcff'];
                const color = lights[i % lights.length];
                ctx.globalAlpha = .65 + Math.sin(elapsed * 1.2 + i * 1.7) * .18;
                ctx.shadowColor = color; ctx.shadowBlur = 12; ctx.fillStyle = color;
                ctx.beginPath(); ctx.ellipse(x, y + 5, 3, 5, 0, 0, Math.PI * 2); ctx.fill();
            }
            ctx.shadowBlur = 0; ctx.globalAlpha = 1;
        }
    }
    function draw(p) {
        ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.angle);
        ctx.fillStyle = p.color; ctx.strokeStyle = p.color;
        const s = p.size;
        ctx.globalAlpha = Math.min(.95, p.z + .25) * (Number.isFinite(p.life) ? Math.min(1, p.life / .35) : 1);
        if (celebration) {
            ctx.globalAlpha *= .75 * Math.min(1, elapsed / .5, (5 - elapsed) / 1.2);
            ctx.scale(1, Math.cos(p.angle * 2));
        }
        if (p.kind === 'firework') {
            ctx.rotate(Math.atan2(p.vy, p.vx) - p.angle);
            ctx.shadowBlur = 7; ctx.shadowColor = p.color;
            ctx.fillRect(-s * 2.2, -s * .16, s * 2.5, Math.max(1, s * .32));
        } else if (p.kind === 'snow') {
            if (s > 6 && p.z > .7) {
                ctx.lineWidth = .8;
                for (let i = 0; i < 6; i++) {
                    ctx.rotate(Math.PI / 3); ctx.beginPath(); ctx.moveTo(0, 0); ctx.lineTo(0, -s);
                    ctx.moveTo(0, -s * .65); ctx.lineTo(s * .32, -s * .9);
                    ctx.moveTo(0, -s * .65); ctx.lineTo(-s * .32, -s * .9); ctx.stroke();
                }
            } else {
                ctx.beginPath(); ctx.arc(0, 0, s * .42, 0, Math.PI * 2); ctx.fill();
            }
        } else if (p.kind === 'bat') {
            ctx.scale(s / 6, s / 6);
            const flap = Math.sin(elapsed * 8 + p.z * 20) * 3;
            ctx.beginPath(); ctx.moveTo(0, 2); ctx.quadraticCurveTo(-3, -5 - flap, -10, -3);
            ctx.quadraticCurveTo(-8, 2, -5, 1); ctx.quadraticCurveTo(-3, 4, 0, 2);
            ctx.quadraticCurveTo(3, 4, 5, 1); ctx.quadraticCurveTo(8, 2, 10, -3);
            ctx.quadraticCurveTo(3, -5 - flap, 0, 2); ctx.fill();
        } else if (p.kind === 'heart') {
            ctx.beginPath(); ctx.moveTo(0, s); ctx.bezierCurveTo(-2*s, -s*.4, -s, -2*s, 0, -s*.5);
            ctx.bezierCurveTo(s, -2*s, 2*s, -s*.4, 0, s); ctx.fill();
        } else if (p.kind === 'leaf' || p.kind === 'petal' || p.kind === 'egg') {
            ctx.beginPath(); ctx.ellipse(0, 0, s * .62, s * 1.2, 0, 0, Math.PI * 2); ctx.fill();
            if (p.kind === 'leaf') { ctx.strokeStyle = '#713a20'; ctx.lineWidth = .65; ctx.beginPath(); ctx.moveTo(0,-s); ctx.lineTo(0,s); ctx.stroke(); }
            if (p.kind === 'egg') { ctx.strokeStyle = '#fff8'; ctx.lineWidth = 1.5; ctx.beginPath(); ctx.moveTo(-s*.5,0); ctx.lineTo(s*.5,0); ctx.stroke(); }
        } else if (p.kind === 'spark') {
            ctx.shadowBlur = 9; ctx.shadowColor = p.color; ctx.beginPath(); ctx.arc(0,0,s*.4,0,Math.PI*2); ctx.fill();
        } else {
            ctx.fillRect(-s / 2, -s / 4, s, s / 2);
        }
        ctx.restore();
    }
    function tick(now) {
        frame = 0;
        if (stopped || motion.matches || document.hidden) return;
        if (!celebration && document.querySelector('dialog.clubarr-celebration[open]')) {
            ctx.clearRect(0,0,w,h); last = 0; frame = requestAnimationFrame(tick); return;
        }
        const raw = last ? (now - last) / 1000 : .016;
        last = now;
        if (raw > .045) slowFrames++; else slowFrames = Math.max(0, slowFrames - 1);
        if (slowFrames > 25) { quality = Math.max(.45, quality * .8); slowFrames = 0; }
        const dt = Math.min(.04, raw); elapsed += dt;
        ctx.clearRect(0,0,w,h);
        if (celebration && elapsed >= 5) return;
        const bounds = measureContent();
        contentTop = bounds.top; contentBottom = bounds.bottom;
        ctx.save();
        ctx.beginPath();
        ctx.rect(0, contentTop, w, contentBottom - contentTop);
        ctx.clip();
        for (const config of configs) ambient(config);
        const budget = Math.floor(Math.max(...configs.map(c => effectBudget(c.intensity,c.density,w < 650))) * quality);
        particles = particles.filter(p => p.life > 0 && p.y < h + 40 && p.x > -80 && p.x < w + 80);
        if (particles.length > budget) particles.length = budget;
        const activeBursts = configs.filter(c => visualPreset(c.preset).kind === 'burst');
        if (activeBursts.length && elapsed >= nextBurst) {
            const count = Math.max(1, Math.floor(budget * .30 / activeBursts.length));
            const reserve = count * activeBursts.length;
            particles = particles.slice(0, Math.max(0, budget - reserve));
            for (const c of activeBursts) burst(c, w * rand(.15,.85), contentTop + (contentBottom - contentTop) * rand(.12,.45), count);
            nextBurst = elapsed + 3.2;
        }
        for (let i = particles.length; i < budget; i++) {
            const c = configs[i % configs.length];
            particles.push(make(c, false, rand(0,w), elapsed < .1 ? rand(contentTop,contentBottom) : contentTop + rand(-60,-8)));
        }
        for (const p of particles) {
            const wind = p.config.wind ? Math.sin(elapsed * .85 + p.z * 4) * 22 : 0;
            p.x += (p.vx + (p.kind === 'firework' ? 0 : wind)) * dt;
            p.y += p.vy * dt; p.angle += p.spin * dt; p.life -= dt;
            if (p.kind === 'firework') { p.vy += 70 * dt; p.vx *= .994; }
            draw(p);
        }
        ctx.restore();
        frame = requestAnimationFrame(tick);
    }
    function sync() {
        if (frame) cancelAnimationFrame(frame);
        frame = 0; last = 0;
        ctx.clearRect(0,0,w,h);
        if (!stopped && !motion.matches && !document.hidden) frame = requestAnimationFrame(tick);
    }
    document.addEventListener('visibilitychange', sync);
    motion.addEventListener('change', sync);
    sync();
    return () => {
        stopped = true;
        if (frame) cancelAnimationFrame(frame);
        observer?.disconnect(); window.removeEventListener('resize', resize);
        document.removeEventListener('visibilitychange', sync); motion.removeEventListener('change', sync);
        canvas.remove(); particles = [];
    };
}

let portalStop = () => {};
let previous = '';
let currentEffects = [];
let accountPreference;
let browserPreference = true;
const preferenceKey = 'clubarr-visual-effects';
export function effectsAllowed(account) {
    if (typeof account === 'boolean') return account;
    try { return (localStorage.getItem(preferenceKey) ?? (browserPreference ? 'on' : 'off')) !== 'off'; }
    catch { return browserPreference; }
}
export function setBrowserEffects(enabled) {
    browserPreference = enabled;
    try { localStorage.setItem(preferenceKey, enabled ? 'on' : 'off'); } catch { /* private browsing */ }
    setPortalEffects(currentEffects, accountPreference);
    window.dispatchEvent(new Event('clubarr:visual-effects'));
}
export function getPortalEffects() { return currentEffects; }
export function setPortalEffects(effects, account) {
    const next = Array.isArray(effects) ? effects : [];
    const changed = JSON.stringify(next) !== JSON.stringify(currentEffects);
    currentEffects = next;
    accountPreference = account;
    const enabled = effectsAllowed(account);
    document.documentElement.toggleAttribute('data-effects-off', !enabled);
    const data = enabled && !document.querySelector('.mx[data-theme-motion="off"]') ? currentEffects : [];
    const themeColors = data.some(config => config.palette === 'theme')
        ? ['accent', 'accent-text', 'muted'].map(themeReader(document.body)) : null;
    const key = JSON.stringify([data, themeColors]);
    if (key !== previous) {
        previous = key; portalStop();
        portalStop = mountVisualEffects(document.body, data);
    }
    if (changed) window.dispatchEvent(new Event('clubarr:visual-effects'));
}

/* Refresh only the sanitized effects, never an Inertia page or its forms. */
export function createEffectsRefresh({ request, apply }) {
    let pending;
    return {
        async run() {
            if (pending) return;
            const controller = new AbortController();
            pending = controller;
            const timeout = setTimeout(() => controller.abort(), 15000);
            try {
                const snapshot = await request(controller.signal);
                if (pending === controller && !controller.signal.aborted && Array.isArray(snapshot?.effects)) apply(snapshot.effects);
            } catch {
                // Keep the last working configuration during a temporary failure.
            } finally {
                clearTimeout(timeout);
                if (pending === controller) pending = null;
            }
        },
        cancel() { pending?.abort(); pending = null; },
    };
}

const effectsRevision = 'clubarr-seasonal-revision';
export function nextEffectsRevision(previous, now = Date.now()) {
    const last = Number(previous);
    return String(Math.max(now, Number.isSafeInteger(last) && last >= 0 && last < Number.MAX_SAFE_INTEGER ? last + 1 : 0));
}
export function announceEffectsChange() {
    window.dispatchEvent(new Event('clubarr:seasonal-settings-changed'));
    try { localStorage.setItem(effectsRevision, nextEffectsRevision(localStorage.getItem(effectsRevision))); } catch { /* private browsing */ }
}
export function startPortalEffectsSync(url) {
    if (!url || typeof window === 'undefined') return () => {};
    const refresh = createEffectsRefresh({
        request: async signal => {
            const response = await fetch(url, { signal, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
            if (!response.ok || response.redirected) throw Error('Unavailable');
            return response.json();
        },
        apply: effects => setPortalEffects(effects, accountPreference),
    });
    const check = () => { if (!document.hidden) refresh.run(); };
    const invalidate = () => { refresh.cancel(); check(); };
    const storage = event => { if (event.key === effectsRevision) invalidate(); };
    const visibility = () => { if (document.hidden) refresh.cancel(); else check(); };
    const restored = event => { if (event.persisted) invalidate(); };
    const timer = setInterval(check, 30000);
    window.addEventListener('storage', storage);
    window.addEventListener('clubarr:seasonal-settings-changed', invalidate);
    document.addEventListener('visibilitychange', visibility);
    window.addEventListener('focus', check);
    window.addEventListener('pageshow', restored);
    return () => {
        clearInterval(timer);
        refresh.cancel();
        window.removeEventListener('storage', storage);
        window.removeEventListener('clubarr:seasonal-settings-changed', invalidate);
        document.removeEventListener('visibilitychange', visibility);
        window.removeEventListener('focus', check);
        window.removeEventListener('pageshow', restored);
    };
}
