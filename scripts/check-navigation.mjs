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
