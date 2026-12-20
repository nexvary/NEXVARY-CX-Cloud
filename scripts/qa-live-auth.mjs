import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { createHmac, randomBytes } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright-core';

const base = new URL(process.env.QA_AUTH_URL ?? 'https://localhost:8443');
assert.equal(base.protocol, 'https:');
assert.ok(['localhost', '127.0.0.1'].includes(base.hostname), 'Use an isolated loopback HTTPS endpoint.');
const scope = process.argv[2] ?? 'sessions';
assert.ok(['sessions', 'devices', 'auth'].includes(scope));
const fixtureSource = readFileSync(new URL('./qa-live-auth-fixture.php', import.meta.url));
const useAndroid = Boolean(process.env.QA_AUTH_ANDROID_CERT);
const fixtures = [];
const installationFixture = `ci-auth-${randomBytes(7).toString('hex')}`;
let phase = 'initializing lab';
const knownPaths = new Set(['/', '/login', '/mfa', '/dashboard', '/setup', '/settings/mfa/recovery']);

function safePath(value) {
  if (!value) return 'none';
  try {
    const url = new URL(value, base);
    const path = knownPaths.has(url.pathname) ? url.pathname : 'other';
    return url.origin === base.origin ? path : `cross-origin:${path}`;
  } catch {
    return 'invalid';
  }
}

function trace(check, fields) {
  console.log(`Authentication check ${check} ${JSON.stringify(fields)}`);
}

function fixture(action, slug) {
  const target = process.env.QA_AUTH_CONTAINER;
  const args = target ? ['exec', '-u', 'nexvary', '-i', target]
    : ['compose', '--env-file', 'deploy/.env', 'exec', '-T', 'app'];
  const result = execFileSync('docker', [...args, 'php', '/dev/stdin', action, slug], {
    input: fixtureSource, encoding: 'utf8', stdio: ['pipe', 'pipe', 'pipe'],
  }).trim();
  return result ? JSON.parse(result) : undefined;
}

function syntheticUser() {
  const slug = `ci-auth-${randomBytes(7).toString('hex')}`;
  fixtures.push(slug);
  return { ...fixture('create', slug), slug };
}

function otp(secret) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let pending = 0, bits = 0;
  const key = [];
  for (const digit of secret.replace(/=+$/, '')) {
    const value = alphabet.indexOf(digit);
    assert.ok(value >= 0, 'Expected a test authenticator secret in base32.');
    pending = (pending << 5) | value;
    bits += 5;
    if (bits >= 8) {
      key.push((pending >> (bits - 8)) & 255);
      bits -= 8;
    }
  }
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
  const digest = createHmac('sha1', Buffer.from(key)).update(counter).digest();
  return String((digest.readUInt32BE(digest.at(-1) & 15) & 0x7fffffff) % 1000000).padStart(6, '0');
}

function matches(response, code) {
  assert.equal(response.status(), code);
  return response;
}

function redirect(response, path) {
  matches(response, 302);
  assert.equal(new URL(response.headers().location, base).pathname, path);
}

async function sessionCookie(context, name) {
  const cookie = (await context.cookies()).find(item => item.name === name);
  assert.ok(cookie, 'The HTTPS session cookie is present.');
  return cookie;
}

async function verifyCookie(response, config) {
  const header = (await response.headersArray()).find(entry => entry.name.toLowerCase() === 'set-cookie'
    && entry.value.startsWith(`${config.cookie}=`));
  const attributes = new Map((header?.value ?? '').split(';').slice(1).map(attribute => {
    const [name, value] = attribute.trim().split('=', 2);
    return [name.toLowerCase(), value];
  }));
  const remaining = Number(attributes.get('max-age')) - config.lifetime * 60;
  trace('session-cookie policy', {
    present: Boolean(header), redis: config.driver === 'redis',
    secureConfigured: config.secure === true, secure: attributes.has('secure'),
    httpOnlyConfigured: config.http_only === true, httpOnly: attributes.has('httponly'),
    laxConfigured: String(config.same_site).toLowerCase() === 'lax',
    lax: attributes.get('samesite')?.toLowerCase() === 'lax',
    pathMatches: attributes.get('path') === config.path,
    domainMatches: (attributes.get('domain') ?? null) === config.domain,
    expiresMatches: attributes.has('expires') === !config.expire_on_close,
    maxAgeDifferenceSeconds: Number.isFinite(remaining) ? remaining : null,
  });
  assert.ok(header, 'Expected a Set-Cookie header on the real HTTPS response.');
  assert.equal(config.secure, true);
  assert.equal(config.driver, 'redis');
  assert.equal(config.http_only, true);
  assert.equal(String(config.same_site).toLowerCase(), 'lax');
  assert.equal(attributes.has('secure'), config.secure);
  assert.equal(attributes.has('httponly'), config.http_only);
  assert.equal(attributes.get('samesite')?.toLowerCase(), config.same_site.toLowerCase());
  assert.equal(attributes.get('path'), config.path);
  assert.equal(attributes.get('domain') ?? null, config.domain);
  assert.equal(attributes.has('expires'), !config.expire_on_close);
  if (!config.expire_on_close) {
    assert.ok(Math.abs(remaining) <= 2, 'The session lifetime matches the HTTPS response.');
  }
}

async function post(context, path, data, json = false) {
  const csrf = (await context.cookies()).find(cookie => cookie.name === 'XSRF-TOKEN');
  assert.ok(csrf, 'The browser context has a CSRF cookie.');
  return context.request.post(path, {
    data, maxRedirects: 0,
    headers: { 'X-XSRF-TOKEN': decodeURIComponent(csrf.value), ...(json ? { Accept: 'application/json' } : {}) },
  });
}

async function signIn(context, user, code, label) {
  phase = `${label} opens login`;
  const page = await context.newPage();
  const login = await page.goto('/login');
  trace(phase, { status: login?.status() ?? null, path: safePath(page.url()),
    account: fixture('state', user.slug),
    csrf: (await context.cookies()).some(cookie => cookie.name === 'XSRF-TOKEN') });
  assert.ok(login?.ok(), 'The real login page is available.');
  assert.equal(safePath(page.url()), '/login');
  phase = `${label} submits password`;
  const password = await post(context, '/login', { email: user.email, password: user.password });
  trace(phase, { status: password.status(), redirect: safePath(password.headers().location) });
  redirect(password, '/mfa');
  phase = `${label} submits MFA`;
  const mfa = await post(context, '/mfa', { code });
  trace(phase, { status: mfa.status(), redirect: safePath(mfa.headers().location),
    retryAfterSeconds: mfa.status() === 429 ? Number(mfa.headers()['retry-after']) || null : null });
  redirect(mfa, '/dashboard');
  phase = `${label} opens dashboard`;
  const dashboard = await page.goto('/dashboard');
  trace(phase, { status: dashboard?.status() ?? null, path: safePath(page.url()) });
  assert.ok(dashboard?.ok(), 'The authenticated dashboard is available.');
  assert.equal(new URL(page.url()).pathname, '/dashboard');
  return login;
}

async function grant(context, user, secret, managed = true) {
  const path = managed ? '/settings/devices/pair/devices' : '/settings/devices/pair';
  const data = managed ? { current_password: user.password, code: otp(secret) } : {};
  const response = matches(await post(context, path, data, true), 200);
  const body = await response.json();
  const token = managed ? JSON.parse(body.payload).pairing_token : body.pairing_token;
  assert.ok(typeof token === 'string' && token.includes('|'), 'A scoped pairing grant was issued.');
  return token;
}

async function mobile(context, path, token, options = {}) {
  return context.request.fetch(`/api/mobile/v1/${path}`, {
    ...options, maxRedirects: 0, headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
  });
}

async function exchange(context, token, name, code = 200) {
  const result = matches(await mobile(context, 'pair/exchange', token, {
    method: 'POST', data: { device_name: name, device_id: randomBytes(16).toString('hex') },
  }), code);
  return code === 200 ? (await result.json()).token : undefined;
}

function android(method, token = '') {
  const encoded = Buffer.from(token).toString('base64');
  if (token && process.env.GITHUB_ACTIONS === 'true') {
    console.log(`::add-mask::${token}`);
    console.log(`::add-mask::${encoded}`);
  }
  const result = spawnSync('adb', ['-s', process.env.ANDROID_SERIAL, 'shell', 'am', 'instrument',
    '--user', process.env.ANDROID_TEST_USER, '-w', '-r', '-e', 'class', `com.nexvary.cx.LiveAuthenticationTest#${method}`,
    '-e', 'pbxUrl', base.href, '-e', 'pbxCertificate', process.env.QA_AUTH_ANDROID_CERT,
    ...(token ? ['-e', 'pbxPairingToken', encoded] : []), 'com.nexvary.cx.test/androidx.test.runner.AndroidJUnitRunner'],
  { encoding: 'utf8', timeout: 120000 });
  const output = (result.stdout ?? '').replaceAll('\r', '');
  if (result.status !== 0 || /^INSTRUMENTATION_STATUS_CODE: -/m.test(output) || !/^OK \(1 test\)$/m.test(output) || !/^INSTRUMENTATION_CODE: -1$/m.test(output)) {
    // Retain test failure names and stack frames while excluding Android request data.
    for (const line of output.split('\n').filter(item => /^(FAILURES!!!|INSTRUMENTATION_STATUS: (test=|stack=)|\s+at )/.test(item))) {
      console.error(token ? line.replaceAll(token, '[fixture]').replaceAll(encoded, '[fixture]') : line);
    }
    trace('Android instrumentation failure', { method, status: result.status, outputPresent: Boolean(output) });
    throw new Error(`Android instrumentation did not pass ${method}.`);
  }
  console.log(`Android passed ${method} against the live HTTPS application.`);
}

async function verifySessions(browser, options) {
  const user = syntheticUser();
  const [owner, previous] = await Promise.all([browser.newContext(options), browser.newContext(options)]);
  const httpsLogin = await signIn(owner, user, user.recovery, 'replacement browser');
  phase = 'initial HTTPS cookie policy';
  await verifyCookie(httpsLogin, user.cookie);
  await signIn(previous, user, otp(user.secret), 'concurrent browser');
  phase = 'independent browser cookies';
  const ownerCookie = await sessionCookie(owner, user.cookie.cookie);
  const previousCookie = await sessionCookie(previous, user.cookie.cookie);
  assert.ok(ownerCookie.value !== previousCookie.value, 'The two browser sessions are distinct.');

  phase = 'enrollment before factor replacement';
  const standard = await exchange(owner, await grant(owner, user, user.secret, false), 'Synthetic ordinary device');
  const oldGrant = await grant(previous, user, user.secret);
  const enrollment = await grant(owner, user, user.secret);
  let managed;
  if (useAndroid) android('enrollManagedDevice', enrollment);
  else managed = await exchange(owner, enrollment, 'Synthetic managed device');
  assert.ok(fixture('abilities', user.slug).some(value => value.includes('mobile.devices.manage')));

  phase = 'replace factor using the authorized browser session';
  matches(await previous.request.get('/settings/mfa/enroll?replace=1', { maxRedirects: 0 }), 403);
  const replacementPage = await owner.newPage();
  matches(await replacementPage.goto('/settings/mfa/enroll?replace=1'), 200);
  const { props } = JSON.parse(await replacementPage.locator('#app').getAttribute('data-page'));
  assert.ok(props.replacing && typeof props.secret === 'string' && props.secret !== user.secret);
  const replacement = props.secret;
  const rotated = await post(owner, '/settings/mfa/enroll', { code: otp(replacement) });
  redirect(rotated, '/settings/mfa/recovery');
  await verifyCookie(rotated, user.cookie);
  assert.ok((await sessionCookie(owner, user.cookie.cookie)).value !== ownerCookie.value, 'The continuing session rotated.');
  matches(await owner.request.get('/dashboard', { maxRedirects: 0 }), 200);
  redirect(await previous.request.get('/dashboard', { maxRedirects: 0 }), '/login');
  const formerOwner = await browser.newContext(options);
  await formerOwner.addCookies([ownerCookie]);
  redirect(await formerOwner.request.get('/dashboard', { maxRedirects: 0 }), '/login');
  await formerOwner.close();

  phase = 'next mobile requests and recovery';
  matches(await mobile(owner, 'status', standard), 200);
  await exchange(owner, oldGrant, 'Invalidated pairing grant', 401);
  if (managed) matches(await mobile(owner, 'status', managed), 401);
  await signIn(previous, user, otp(replacement), 'recovery browser');
  const replacementGrant = await grant(previous, user, replacement);
  if (useAndroid) android('recoverRevokedManagedDevice', replacementGrant);
  else {
    const fresh = await exchange(previous, replacementGrant, 'Recovered managed device');
    matches(await mobile(previous, 'devices', fresh), 200);
  }
  console.log('HTTPS cookie policy, rotated owner session, expired concurrent browser and management access, retained ordinary mobile access, and authorized recovery passed.');
  await Promise.all([owner.close(), previous.close()]);
}

async function inventory(context, token) {
  return (await matches(await mobile(context, 'devices', token), 200).json()).data;
}

async function verifyDevices(browser, options) {
  phase = 'enroll devices in two organizations';
  const owner = syntheticUser();
  const other = syntheticUser();
  const [a, b] = await Promise.all([browser.newContext(options), browser.newContext(options)]);
  await signIn(a, owner, otp(owner.secret), 'owner browser');
  await signIn(b, other, otp(other.secret), 'other tenant browser');
  phase = 'enroll devices in two organizations';
  const regular = await exchange(a, await grant(a, owner, owner.secret, false), 'Synthetic ordinary phone');
  const manager = await exchange(a, await grant(a, owner, owner.secret), 'Synthetic inventory owner');
  const foreign = await exchange(b, await grant(b, other, other.secret), 'Synthetic other organization phone');
  const enrollment = await grant(a, owner, owner.secret);
  let active;
  if (useAndroid) android('enrollFromPairingScreen', enrollment);
  else active = await exchange(a, enrollment, 'NEXVARY CX Android');
  await exchange(a, enrollment, 'Already consumed grant', 401);

  phase = 'least privilege and cross-tenant device requests';
  const scopes = fixture('abilities', owner.slug).map(abilities => [...abilities].sort().join(','));
  assert.deepEqual(scopes.sort(), ['mobile', 'mobile,mobile.devices.manage', 'mobile,mobile.devices.manage']);
  assert.deepEqual(fixture('abilities', other.slug), [['mobile', 'mobile.devices.manage']]);
  matches(await mobile(a, 'devices', regular), 403);
  matches(await mobile(a, 'organizations', manager), 403);
  const aDevices = await inventory(a, manager);
  const bDevices = await inventory(b, foreign);
  assert.equal(aDevices.length, 3);
  assert.equal(bDevices.length, 1);
  const target = aDevices.find(device => device.label === 'NEXVARY CX Android');
  assert.ok(target);
  assert.ok(aDevices.every(device => device.id !== bDevices[0].id));
  assert.ok(bDevices.every(device => device.id !== target.id));
  matches(await mobile(a, `devices/${bDevices[0].id}`, manager), 405);
  matches(await mobile(a, `devices/${bDevices[0].id}`, manager, { method: 'DELETE' }), 404);

  phase = 'revoke active device and recover through enrollment';
  if (useAndroid) android('revokeCurrentDeviceFromInventory');
  else {
    matches(await mobile(a, `devices/${target.id}`, active, { method: 'DELETE' }), 200);
    matches(await mobile(a, 'status', active), 401);
  }
  assert.deepEqual((await inventory(a, manager)).map(device => device.id),
    aDevices.filter(device => device.id !== target.id).map(device => device.id));
  assert.deepEqual((await inventory(b, foreign)).map(device => device.id), bDevices.map(device => device.id));
  matches(await mobile(b, 'status', foreign), 200);
  matches(await mobile(a, 'status', regular), 200);
  matches(await b.request.get('/dashboard', { maxRedirects: 0 }), 200);
  matches(await a.request.get('/dashboard', { maxRedirects: 0 }), 200);
  const recovery = await grant(a, owner, owner.secret);
  if (useAndroid) android('recoverRevokedManagedDevice', recovery);
  else matches(await mobile(a, 'devices', await exchange(a, recovery, 'NEXVARY CX Android')), 200);
  const repaired = (await inventory(a, manager)).filter(device => device.label === 'NEXVARY CX Android');
  assert.equal(repaired.length, 1);
  assert.notEqual(repaired[0].id, target.id);
  console.log('Least-privilege enrollment, scoped inventory, foreign device denial, revocation on the next request, other organization continuity and authorized re-enrollment passed.');
  await Promise.all([a.close(), b.close()]);
}

function reportFailure(error) {
  console.error(`Authentication acceptance failed during ${phase} (${error.name}).`);
  if (error.code === 'ERR_ASSERTION' && typeof error.actual === 'number' && typeof error.expected === 'number') {
    console.error(`Expected ${error.expected}; received ${error.actual}.`);
  }
  process.exitCode = 1;
}

let browser;
try {
  fixture('prepare', installationFixture);
  console.log('Installed authentication lab prepared for live HTTPS requests.');
  browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH,
    args: ['--no-sandbox', '--disable-dev-shm-usage'] });
  const options = { baseURL: base.href, ignoreHTTPSErrors: true };
  const scenarios = { sessions: verifySessions, devices: verifyDevices };
  for (const name of scope === 'auth' ? Object.keys(scenarios) : [scope]) {
    phase = `${name} fixtures`;
    try {
      await scenarios[name](browser, options);
      trace('scenario result', { name, passed: true });
    } catch (error) {
      reportFailure(error);
      trace('scenario result', { name, passed: false });
    }
  }
} catch (error) {
  reportFailure(error);
} finally {
  try {
    await browser?.close();
    for (const slug of fixtures) fixture('delete', slug);
  } finally {
    fixture('restore', installationFixture);
  }
}
