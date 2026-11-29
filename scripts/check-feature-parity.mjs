import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// These audited counts preserve the stable identifiers and denominator.
const baseline = [18, 25, 15, 17, 9, 12, 19, 16, 13, 26, 13, 18, 25];
const statuses = ['Missing', 'Partial', 'Implemented', 'Verified', 'Blocked'];
const matrix = readFileSync(new URL('../docs/FEATURE-PARITY.md', import.meta.url), 'utf8');
const lines = matrix.split('\n');
const rows = new Map();
const counts = new Map(statuses.map(status => [status, 0]));
const references = new Set([...matrix.matchAll(/^\[([A-Z][A-Z0-9]*)\]: #[a-z0-9]+$/gm)].map(match => match[1]));

for (const line of lines.filter(line => /^\|\s*CX\d/.test(line))) {
    const columns = line.split('|').slice(1, -1).map(column => column.trim());
    assert.equal(columns.length, 6, line);
    const [id, requirement, status, implementation, evidence, remaining] = columns;
    assert.ok(/^CX(0[1-9]|1[0-3])-\d{3}$/.test(id), `Invalid requirement identifier ${id}`);
    assert.ok(!rows.has(id), `Duplicate requirement identifier ${id}`);
    assert.ok(requirement && implementation && evidence && remaining, `Incomplete row ${id}`);
    assert.ok(counts.has(status), `Invalid status for ${id}`);
    assert.ok(status !== 'Blocked' || remaining !== '—', `Missing external prerequisite for ${id}`);
    const cited = [...evidence.matchAll(/\[([A-Z][A-Z0-9]*)\]/g)].map(match => match[1]);
    assert.ok(cited.length && cited.every(ref => references.has(ref)), `Missing evidence reference for ${id}`);
    if (status === 'Verified') {
        assert.notEqual(implementation, '—', `Missing implementation path for ${id}`);
        assert.ok(cited.some(ref => ref !== 'T'), `Missing executed acceptance evidence for ${id}`);
    }
    rows.set(id, requirement);
    counts.set(status, counts.get(status) + 1);
}

for (const [index, size] of baseline.entries()) {
    const group = `CX${String(index + 1).padStart(2, '0')}`;
    for (let ordinal = 1; ordinal <= size; ordinal++) {
        const id = `${group}-${String(ordinal).padStart(3, '0')}`;
        assert.ok(rows.has(id), `Missing baseline requirement ${id}`);
    }
}
assert.equal(rows.size, baseline.reduce((total, size) => total + size, 0));
for (const [status, count] of counts) {
    assert.ok(matrix.includes(`| ${status} | ${count} |`), `Incorrect count for ${status}`);
}
const verified = counts.get('Verified');
const result = `${verified} / ${rows.size} = ${(verified * 100 / rows.size).toFixed(2)}%`;
assert.ok(matrix.includes(`**${result}**`), 'The verification percentage does not match the register.');
console.log(`Feature parity checked. ${result}`);
