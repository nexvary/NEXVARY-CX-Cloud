import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = file => readFileSync(new URL('../' + file, import.meta.url), 'utf8');
const source = read('resources/js/layouts/AppLayout.tsx');
const links = [...source.matchAll(/href: '(\/[^']+)'/g)].map(([, path]) => path);
assert.equal(links.length, new Set(links).size, 'Duplicate navigation destination');
assert(links.includes('/pbx/agents') && links.includes('/call-center/records') && links.includes('/billing/reports'));
assert(!links.includes('/reports'));
assert(read('routes/web.php').includes("Route::redirect('/reports', '/call-center/records')"));
console.log('Distinct destinations', links.length);

const groups = read('resources/js/layouts/sections.ts');
const paths = [...groups.matchAll(/'(\/[^']+)'/g)].map(([, path]) => path);
assert.deepEqual(paths.sort(), links.sort(), 'Every destination must have exactly one home');
const ids = [...groups.matchAll(/id: '([a-z]+)'/g)].map(([, id]) => id);
assert.equal(new Set(ids).size, 15);
for (const locale of ['ar', 'en']) {
    const labels = JSON.parse(read('lang/' + locale + '/messages.json')).workspace;
    for (const id of ids) assert(labels[id]?.trim(), 'Missing section label ' + id);
}
