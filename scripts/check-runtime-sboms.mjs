#!/usr/bin/env node

import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const root = new URL('../', import.meta.url);
const readJson = filename => JSON.parse(readFileSync(new URL(filename, root), 'utf8'));

function declaredLicenses(component) {
  return (component.licenses ?? [])
    .map(entry => entry.expression ?? entry.license?.id ?? entry.license?.name)
    .filter(Boolean)
    .sort();
}

function verify(name, expected) {
  const inventory = readJson(`docs/security/sbom/${name}.cdx.json`);
  assert.equal(inventory.bomFormat, 'CycloneDX', `${name} inventory format`);
  const components = new Map(inventory.components.map(component => [component.purl, component]));
  assert.equal(components.size, inventory.components.length, `${name} inventory contains duplicate package identifiers`);
  const required = new Map(expected.map(component => [component.purl, component]));
  assert.deepEqual([...components.keys()].sort(), [...required.keys()].sort(), `${name} resolved versions differ from the lockfile`);

  for (const [purl, component] of required) {
    const listed = components.get(purl);
    assert.equal(listed.version, component.version, `${name} version differs for ${purl}`);
    const expectedLicenses = declaredLicenses(component);
    if (expectedLicenses.length > 0) {
      assert.deepEqual(declaredLicenses(listed), expectedLicenses, `${name} license declarations differ for ${purl}`);
    }
  }

  console.log(`${name}: ${components.size} runtime components match the lockfile.`);
}

function npmComponents(directory) {
  const output = execFileSync('npm', ['sbom', '--package-lock-only', '--omit=dev', '--sbom-format=cyclonedx'], {
    cwd: fileURLToPath(new URL(directory, root)),
    encoding: 'utf8',
    timeout: 120000,
  });
  return JSON.parse(output).components;
}

verify('web', npmComponents('./'));
verify('rtc-bridge', npmComponents('rtc-bridge/'));
verify('php', readJson('composer.lock').packages.map(({ name, version, license }) => ({
  purl: `pkg:composer/${name}@${version}`,
  version,
  licenses: (license ?? []).map(id => ({ license: { id } })),
})));
