import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { setTimeout } from 'node:timers/promises';
import { chromium } from 'playwright-core';

const {
  QA_BASE_URL: base = 'http://127.0.0.1:18081',
  QA_CHROMIUM_PATH: chromiumPath = '/usr/bin/chromium',
  QA_SESSION_ENV_FILE: envFile,
  QA_SESSION_CONTAINER: container,
  QA_SESSION_APP_DIR: appDir,
  QA_SESSION_IDLE_SECONDS: idleSeconds,
} = process.env;
assert.ok(envFile && container && appDir, 'Provide the isolated browser container, app path and environment file.');
assert.equal(new URL(base).hostname, '127.0.0.1');
const initialPassword = 'Synthetic-session-initial-50';
const replacementPassword = 'Synthetic-session-replacement-51';
const email = `qa-web-session-${process.pid}@example.test`;
const mfaEmail = `qa-web-session-mfa-${process.pid}@example.test`;
const fixtureSource = readFileSync(new URL('./qa-web-session-fixture.php', import.meta.url));
function fixture(action, identity = email) {
  return execFileSync('docker', [
    'exec', '--env-file', envFile, '-w', appDir, '-i', container, 'php', '/dev/stdin', action, identity,
  ], { input: fixtureSource, encoding: 'utf8' }).trim();
}

async function sessionCookie(context) {
  const cookie = (await context.cookies()).find(item => item.name.endsWith('_session'));
  assert.ok(cookie?.httpOnly);
  assert.equal(cookie.sameSite, 'Lax');
  return cookie;
}

async function signIn(page, identity, password, target = 'dashboard') {
  await page.goto(base + '/login');
  await page.locator('input[name=email]').fill(identity);
  await page.locator('input[name=password]').fill(password);
  await page.locator('button[type=submit]').click();
  await page.waitForURL(`**/${target}`);
}

fixture('create');
fixture('create', mfaEmail);
const browser = await chromium.launch({ executablePath: chromiumPath,
  args: ['--no-sandbox', '--disable-dev-shm-usage', '--no-zygote', '--disable-breakpad'] });
try {
  const contexts = await Promise.all([1, 2, 3].map(() => browser.newContext()));
  const [a, b, reset] = await Promise.all(contexts.map(context => context.newPage()));
  await a.goto(base + '/login');
  const anonymous = await sessionCookie(contexts[0]);
  await signIn(a, email, initialPassword);
  assert.notEqual((await sessionCookie(contexts[0])).value, anonymous.value);

  await signIn(b, email, initialPassword);
  assert.equal((await a.goto(base + '/settings/server')).status(), 200);
  fixture('downgrade');
  assert.equal((await a.goto(base + '/settings/server')).status(), 403);
  assert.equal((await a.goto(base + '/dashboard')).status(), 200);
  console.log('Chromium denied the existing browser session after role removal while preserving ordinary dashboard access.');

  const resetToken = fixture('reset');
  await reset.goto(`${base}/reset-password/${encodeURIComponent(resetToken)}?email=${encodeURIComponent(email)}`);
  await reset.locator('input[type=password]').nth(0).fill(replacementPassword);
  await reset.locator('input[type=password]').nth(1).fill(replacementPassword);
  await reset.locator('button[type=submit]').click();
  await reset.waitForURL('**/login');
  for (const page of [a, b]) {
    await page.goto(base + '/dashboard');
    await page.waitForURL('**/login');
  }
  await signIn(a, email, replacementPassword);
  fixture('suspend');
  await a.goto(base + '/dashboard');
  await a.waitForURL('**/login');
  console.log('Browser password reset invalidated two sessions. Reauthentication succeeded before suspension blocked the fresh session.');

  const mfa = await browser.newContext();
  const challenge = await mfa.newPage();
  await signIn(challenge, mfaEmail, initialPassword, 'mfa');
  const pending = await sessionCookie(mfa);
  await challenge.locator('input[name=code]').fill('1ABC-2345-6789');
  await challenge.locator('button[type=submit], form button').first().click();
  await challenge.waitForURL('**/dashboard');
  assert.notEqual((await sessionCookie(mfa)).value, pending.value);
  const old = await browser.newContext();
  await old.addCookies([pending]);
  const oldPage = await old.newPage();
  await oldPage.goto(base + '/dashboard');
  await oldPage.waitForURL('**/login');
  const beforeLogout = await sessionCookie(mfa);
  const csrf = (await mfa.cookies()).find(cookie => cookie.name === 'XSRF-TOKEN');
  assert.ok(csrf);
  const result = await mfa.request.post(base + '/logout', {
    headers: { 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) }, maxRedirects: 0,
  });
  assert.equal(result.status(), 302);
  await old.addCookies([beforeLogout]);
  await oldPage.goto(base + '/dashboard');
  await oldPage.waitForURL('**/login');
  console.log('MFA completion destroyed the pending browser session and logout invalidated the active session.');

  if (idleSeconds) {
    const idle = Number(idleSeconds);
    assert.ok(Number.isInteger(idle) && idle > 0 && idle <= 90);
    const idleContext = await browser.newContext();
    const idlePage = await idleContext.newPage();
    await signIn(idlePage, mfaEmail, initialPassword, 'mfa');
    await setTimeout(idle * 1000);
    await idlePage.goto(base + '/mfa');
    await idlePage.waitForURL('**/login');
    console.log(`An idle browser session expired after ${idle} seconds without activity.`);
  }
} finally {
  await browser.close();
  fixture('cleanup');
  fixture('cleanup', mfaEmail);
}
