import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

// Only the approved JS entries are bundled. Never import a second React
// runtime, the Design showcase CSS or a sibling checkout implicitly.
const packages = {
    i18n: ['locale', 'f4f6370325d15f3927a31dbe72852b2807c072f266e48c3a81f053367af44302'],
    tokens: ['appearance', 'd69ccf0f572806ef21308dec7d2a298718def7f4f29afaac3ae398a6a4c39ab1'],
};
const designRoot = process.env.NEXVARY_DESIGN_ROOT;
const design = Object.fromEntries(Object.entries(packages).map(([name, [fallback, expected]]) => {
    const id = '@nexvary/' + name;
    if (!designRoot) return [id, resolve('resources/js/components/design', fallback + '.ts')];
    const dir = resolve(designRoot, 'packages', name);
    const pkg = JSON.parse(readFileSync(resolve(dir, 'package.json'), 'utf8'));
    const entry = resolve(dir, 'dist/index.js');
    if (pkg.name !== id || pkg.version !== '1.0.0-rc.4' ||
        createHash('sha256').update(readFileSync(entry)).digest('hex') !== expected) {
        throw new Error('Unapproved Design build for ' + id);
    }
    return [id, entry];
}));

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/nexvary.css', 'resources/js/app.tsx'],
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            ...design,
            '@': '/resources/js',
        },
    },
});
