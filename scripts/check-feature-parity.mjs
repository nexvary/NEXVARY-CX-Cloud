import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// These audited counts preserve the stable identifiers and denominator.
const baseline = [18, 25, 15, 17, 9, 12, 19, 16, 13, 26, 13, 18, 25];
const statuses = ['Missing', 'Partial', 'Implemented', 'Verified', 'Blocked'];
const matrix = readFileSync(new URL('../docs/FEATURE-PARITY.md', import.meta.url), 'utf8');
const lines = matrix.split('\n');
const requirements = new Map();
const groups = new Set();
const counts = new Map(statuses.map(status => [status, 0]));

for (const line of lines.filter(line => /^\| CX\d{2} \|/.test(line))) {
    const [group, ...columns] = line.split('|').slice(1, -1).map(column => column.trim());
    assert.equal(columns.length, statuses.length, `Incomplete status columns for ${group}`);
    assert.ok(/^CX(0[1-9]|1[0-3])$/.test(group) && !groups.has(group), `Invalid or duplicate group ${group}`);
    groups.add(group);

    for (const [index, column] of columns.entries()) {
        if (column === '—') continue;
        const status = statuses[index];
        for (const entry of column.split(',')) {
            const id = entry.trim();
            assert.ok(/^CX\d{2}-\d{3}$/.test(id) && id.startsWith(group + '-'), `Invalid identifier ${id} in ${group}`);
            assert.ok(!requirements.has(id), `Duplicate requirement identifier ${id}`);
            requirements.set(id, status);
            counts.set(status, counts.get(status) + 1);
        }
    }
}

for (const [index, size] of baseline.entries()) {
    const group = `CX${String(index + 1).padStart(2, '0')}`;
    for (let ordinal = 1; ordinal <= size; ordinal++) {
        const id = `${group}-${String(ordinal).padStart(3, '0')}`;
        assert.ok(requirements.has(id), `Missing baseline requirement ${id}`);
    }
}
assert.equal(requirements.size, baseline.reduce((total, size) => total + size, 0));
for (const [status, count] of counts) {
    assert.ok(lines.includes(`| ${status} | ${count} |`), `Incorrect count for ${status}`);
}
const verified = counts.get('Verified');
const result = `${verified} / ${requirements.size} = ${(verified * 100 / requirements.size).toFixed(2)}%`;
assert.ok(matrix.includes(`**${result}**`), 'The verification percentage does not match the register.');
console.log(`Feature parity checked. ${result}`);

const release = readFileSync(new URL('../docs/V1_RELEASE_SCOPE.md', import.meta.url), 'utf8');
const releaseCounts = { Verified: 0, Partial: 0 };
const releaseIds = new Set();
let implementationCount = 0;
let integrationCount = 0;
for (const line of release.split('\n').filter(line => /^\| CX\d{2}-\d{3} \|/.test(line))) {
    const columns = line.split('|').slice(1, -1).map(column => column.trim());
    const [id, , status, , , implementation, integration, verification, qualification, production] = columns;
    assert.ok(requirements.has(id) && !releaseIds.has(id), `Invalid or duplicate V1 requirement ${id}`);
    assert.ok(Object.hasOwn(releaseCounts, status), `Invalid V1 status for ${id}`);
    assert.equal(columns.length, 10, `Incomplete execution fields for ${id}`);
    assert.ok(['Implemented', 'Partial review'].includes(implementation), `Invalid implementation status for ${id}`);
    assert.ok(['Integrated', 'Scoped evidence', 'Review pending'].includes(integration), `Invalid integration status for ${id}`);
    assert.ok(['Verified', 'Scoped checks passed', 'Source and unit checks'].includes(verification), `Invalid engineering verification for ${id}`);
    assert.ok(qualification && production, `Missing qualification assessment for ${id}`);
    assert.equal(status === 'Verified', verification === 'Verified', `Original verification differs for ${id}`);
    if (implementation === 'Implemented') implementationCount++;
    if (integration === 'Integrated') integrationCount++;
    releaseIds.add(id);
    releaseCounts[status]++;
}
assert.equal(releaseIds.size, 75, 'The V1 matrix must preserve all 75 required rows.');
assert.ok(release.includes(`${releaseCounts.Verified} Verified and ${releaseCounts.Partial} Partial`), 'V1 summary counts differ from the required rows.');
for (const [label, total] of [['implementation completion', implementationCount], ['integration completion', integrationCount], ['engineering verification', releaseCounts.Verified]]) {
    const ratio = `${total}/${releaseIds.size} (${(total * 100 / releaseIds.size).toFixed(2)}%)`;
    assert.ok(release.includes(`| V1 ${label} | ${ratio}`), `V1 ${label} differs from the required rows.`);
}
console.log(`V1 matrix checked. ${releaseCounts.Verified} Verified and ${releaseCounts.Partial} Partial.`);

const deferredHeading = '\n## Deferred from the standalone V1 gate\n';
const deferredStart = release.indexOf(deferredHeading);
assert.ok(deferredStart !== -1, 'Missing the deferred V1 requirements section.');
const [deferredSection] = release.slice(deferredStart + deferredHeading.length).split('\n## ');
const deferredIds = new Set();
for (const line of deferredSection.split('\n').filter(row => /^\| CX\d{2} \|/.test(row))) {
    const [group, status, ids, ...execution] = line.split('|').slice(1, -1).map(column => column.trim());
    assert.ok(groups.has(group) && statuses.includes(status) && ids, `Invalid deferred row for ${group}`);
    assert.ok(execution.length === 5 && execution.every(Boolean), `Incomplete deferred execution fields for ${group}`);
    for (const entry of ids.split(',')) {
        const id = entry.trim();
        assert.ok(requirements.has(id) && id.startsWith(`${group}-`), `Invalid deferred identifier ${id} in ${group}`);
        assert.ok(!releaseIds.has(id) && !deferredIds.has(id), `Duplicate required or deferred identifier ${id}`);
        assert.equal(status, requirements.get(id), `Deferred status differs from the engineering register for ${id}`);
        deferredIds.add(id);
    }
}
assert.equal(deferredIds.size + releaseIds.size, requirements.size, 'The V1 scope must account for all engineering requirements.');
console.log(`Deferred V1 matrix checked. ${deferredIds.size} IDs match the engineering register.`);
