// Lets `node --test` import .vue files: each one is compiled with Vue's own
// compiler (shipped with vue, so no extra packages). Used by the admin tests.
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { compileScript, compileTemplate, parse } from 'vue/compiler-sfc';

const INERTIA_STUB = new URL('./inertia.mjs', import.meta.url).href;

export async function resolve(specifier, context, nextResolve) {
    if (specifier === '@inertiajs/vue3' && context.parentURL !== INERTIA_STUB) {
        return { url: INERTIA_STUB, shortCircuit: true };
    }
    return nextResolve(specifier, context);
}

export async function load(url, context, nextLoad) {
    if (!url.endsWith('.vue')) return nextLoad(url, context);
    const filename = fileURLToPath(url);
    const { descriptor, errors } = parse(await readFile(filename, 'utf8'), { filename });
    if (errors.length) throw errors[0];
    const id = Buffer.from(filename).toString('base64url').slice(-8);
    const script = compileScript(descriptor, { id, inlineTemplate: true, genDefaultAs: '__sfc', templateOptions: { ssr: true, ssrCssVars: [], compilerOptions: {} } });
    let code = script.content;
    if (!descriptor.scriptSetup) {
        const template = compileTemplate({ source: descriptor.template.content, filename, id, ssr: true });
        code += `\n${template.code}\n__sfc.ssrRender = ssrRender;`;
    }
    return { format: 'module', source: `${code}\nexport default __sfc;`, shortCircuit: true };
}
