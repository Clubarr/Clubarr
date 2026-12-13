import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import postcss from 'postcss';

const candidates = {
    binding: /(?:^|\s)(?:v-bind:|:)?(?:style|class|width|height|size|stroke(?:-width)?|fill|color|viewBox|align|bgcolor)\s*=|v-bind=|<svg\b/i,
    icon: /lucide|\bicon\b|<path\b/i,
    literal: /#[\da-f]{3,8}\b|\b\d*\.?\d+(?:px|rem|em|vh|vw|ms|fr|s)\b|(?:rgb|hsl|var|calc|clamp|color-mix)\(|--[\w-]+:/i,
    runtime: /\.style\b|classList|setProperty|matchMedia|innerWidth|ResizeObserver|animate\(|keyframes|transition|breakpoint|canvas|fontSize|borderRadius|lineStyle|itemStyle|\b(?:color|background|padding|margin|width|height|gap|style|shadow|opacity|radius|font|animation)\s*['"]?\s*(?:=>|:)/i,
};

export function inventory(file, source) {
    const rows = [];
    function css(body, offset, kind) {
        const expressions = [];
        if (file.endsWith('.blade.php')) {
            // Keep the source lines of conditions even though both branches are inventoried.
            body = body.replace(/^[ \t]*@(?:if|else|endif)\b[^\n]*|\{\{--.*?--\}\}/gm, (text, index) => {
                rows.push({ file, line: offset + body.slice(0, index).split('\n').length, kind: 'template-css-review', text });
                return text.replace(/[^\n]/g, ' ');
            }).replace(/\{\{[^\n]*?\}\}|\{!![^\n]*?!!\}/g, text => {
                expressions.push(text);
                return 'CLUBARR_EXPR_' + expressions.length;
            });
        }
        const restore = text => text.replace(/CLUBARR_EXPR_(\d+)/g, (match, id) => expressions[id - 1] ?? match);
        try {
            const root = postcss.parse(body, { from: file });
            root.walk(node => {
                if (node.type !== 'decl' && node.type !== 'atrule') return;
                const context = [];
                for (let parent = node.parent; parent.type !== 'root'; parent = parent.parent) {
                    context.unshift(parent.selector ?? '@' + parent.name + ' ' + parent.params);
                }
                const entry = node.type === 'decl'
                    ? { property: node.prop, value: restore(node.value), important: !!node.important }
                    : { rule: node.name, params: node.params };
                rows.push({ file, line: offset + node.source.start.line, column: node.source.start.column,
                    kind, context: context.map(restore), ...entry });
            });
        } catch (error) {
            if ((kind !== 'inline' && !file.endsWith('.php')) || error.name !== 'CssSyntaxError') throw error;
            body.split('\n').forEach((text, i) => {
                if (text.trim()) rows.push({ file, line: offset + i + 1, kind: 'template-css-review', text: restore(text) });
            });
        }
    }
    if (file.endsWith('.css')) {
        css(source, 0, 'stylesheet');
        return rows;
    }
    for (const match of source.matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/gi)) {
        const start = source.indexOf('>', match.index) + 1;
        css(match[1], source.slice(0, start).split('\n').length - 1, 'embedded');
    }
    // Mask quotes within Blade output without shifting source offsets.
    const attributes = file.endsWith('.blade.php')
        ? source.replace(/\{\{[^\n]*?\}\}|\{!![^\n]*?!!\}/g, expr => expr.replace(/["']/g, '_'))
        : source;
    for (const match of attributes.matchAll(/\sstyle\s*=\s*(["'])(.*?)\1/gis)) {
        const start = match.index + match[0].indexOf(match[1]) + 1;
        css(source.slice(start, start + match[2].length), source.slice(0, start).split('\n').length - 1, 'inline');
    }
    source.split('\n').forEach((text, i) => {
        const signals = Object.keys(candidates).filter(key => candidates[key].test(text));
        if (signals.length) rows.push({ file, line: i + 1, kind: 'review', signals, text: text.trim() });
    });
    return rows;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    const files = readFileSync(0, 'utf8').split('\0');
    for (const file of files) {
        if (!/\.(css|vue|js|mjs|php|svg|html|json)$/.test(file) || /^(tests|scripts|lang|docs)\/|^package-lock.json$/.test(file)) continue;
        const rows = inventory(file, readFileSync(file, 'utf8'));
        console.log(JSON.stringify({ kind: 'file', file, count: rows.length }));
        for (const row of rows) console.log(JSON.stringify(row));
    }
}
