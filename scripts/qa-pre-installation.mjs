import { readFileSync, writeFileSync } from 'node:fs';
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { currentTotp } from './qa-totp.mjs';

const { QA_BASE_URL: baseURL, QA_ACTORS_FILE, QA_ROUTES_FILE, QA_REPORT_FILE, QA_CHROMIUM_PATH } = process.env;
assert(baseURL && QA_ACTORS_FILE && QA_ROUTES_FILE && QA_REPORT_FILE, 'Set the isolated target and fixture files.');
const origin = new URL(baseURL).origin;
assert(['127.0.0.1', 'localhost', '[::1]'].includes(new URL(origin).hostname), 'Use an isolated loopback instance.');
const routes = JSON.parse(readFileSync(QA_ROUTES_FILE, 'utf8'));
const actors = JSON.parse(readFileSync(QA_ACTORS_FILE, 'utf8'));
const testRoutes = routes.filter(route => route.method.split('|').includes('GET') &&
  !route.uri.includes('{') && !/^(api\/|sanctum\/|storage\/|up$|healthz$|setup|mfa$|forgot-password$|login$)/.test(route.uri) &&
  !/\.(stream|download|inventory|metrics|status|readiness|search|data|health|preview|recordings)$/i.test(route.name ?? ''));
const browser = await chromium.launch({ executablePath: QA_CHROMIUM_PATH, args: ['--no-sandbox'] });
const data = [], external = new Set(), internal = new Map();
try {
  for (const { actor, email, password, locale, width, totpSecret, privacyScenario } of actors) {
    const context = await browser.newContext({baseURL, viewport: {width, height: 900}, colorScheme: locale === 'ar' ? 'dark' : 'light'});
    const page = await context.newPage();
    await page.goto('/login');
    await page.locator('input[name=email]').fill(email);
    await page.locator('input[name=password]').fill(password);
    await page.locator('form button').first().click();
    if (totpSecret) {
      await page.waitForURL('**/mfa');
      await page.locator('form input').first().fill(currentTotp(totpSecret));
      await page.locator('form button').first().click();
    }
    await page.waitForURL('**/dashboard', {timeout: 10000});
    let errors;
    page.on('pageerror', error => errors?.push('js: ' + error.message.slice(0, 130)));
    page.on('console', message => { if (message.type() === 'error' && !message.text().includes('Failed to load resource')) errors?.push('console: ' + message.text().slice(0, 110)); });
    page.on('response', response => {
      if (response.status() >= 400 && ['fetch', 'xhr'].includes(response.request().resourceType())) {
        errors?.push('api: ' + response.status() + ' ' + new URL(response.url()).pathname);
      }
    });
    const visitedPages = [];
    const actorLinks = new Set();
    const pages = new Map(testRoutes.map(r => ['/' + (r.uri === '/' ? '' : r.uri), r]));
    for (const [path, route] of pages) {
      errors = [];
      const result = { actor, locale, width, path, route: route.name || null, linkedFrom: route.linkedFrom ?? null, errors };
      data.push(result);
      visitedPages.push(result);
      try {
        const response = await page.goto(path, { waitUntil: 'domcontentloaded', timeout: 10000 });
        result.status = response?.status();
        result.final = new URL(page.url()).pathname;
        const contentType = response?.headers()['content-type'] ?? '';
        if (!contentType.includes('text/html') || result.status !== 200) continue;
        const init = await page.locator('#app').getAttribute('data-page', { timeout: 3000 });
        result.component = JSON.parse(init).component;
        await page.locator('#app > *').first().waitFor({ timeout: 3000 });
        result.heading = (await page.locator('h1').allTextContents()).join(' ').trim();
        result.dir = await page.locator('html').getAttribute('dir');
        result.overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
        result.blank = (await page.locator('main').first().count()) === 0 || !(await page.locator('body').innerText()).trim();
        for (const url of await page.locator('a[href]').evaluateAll(links => links.map(a => a.href))) {
          if (new URL(url).origin === origin) {
            const target = new URL(url);
            if (!target.hash && !/(logout|token|reset-password)/.test(target.pathname)) {
              const paths = internal.get(target.pathname) ?? new Set();
              paths.add(path); internal.set(target.pathname, paths);
              actorLinks.add(target.pathname);
              if (!pages.has(target.pathname) && pages.size < 200) pages.set(target.pathname, { name: null, linkedFrom: path });
            }
          } else if (/^https?:/.test(url)) external.add(url);
        }
      } catch (error) {
        if (error.message.includes('Download is starting')) result.download = true;
        else errors.push('browser: ' + error.message.split('\n')[0]);
      }
    }
    for (const result of visitedPages) result.linked = actorLinks.has(result.path);
    writeFileSync(QA_REPORT_FILE, JSON.stringify({ pages: data, external: [...external],
      internal: [...internal.entries()].map(([url, sources]) => [url, [...sources]]) }, null, 2));
    if (privacyScenario) {
      const name = locale === 'ar' ? 'تدقيق إخفاء رقم المتصل' : 'Audit caller ID privacy';
      await page.goto('/pbx/number-translations/create');
      await page.locator('#numbertranslations-name').fill(name);
      await page.locator('#numbertranslations-pattern').fill('990[0-9]+');
      const privacy = page.locator('#numbertranslations-privacy');
      await privacy.check();
      await page.locator('main form button[type=submit]').click();
      await page.waitForURL('**/pbx/number-translations');
      const row = page.getByRole('row').filter({ hasText: name });
      await row.waitFor();
      await page.reload();
      await row.waitFor();
      const edit = row.locator('a[href$="/edit"]');
      await edit.click();
      await page.waitForURL('**/edit');
      assert(await privacy.isChecked(), 'Caller ID privacy did not persist after reload.');
      console.log(`${actor} ${locale} caller ID privacy saved and reloaded`);
    }
    await context.close();
    writeFileSync(QA_REPORT_FILE, JSON.stringify({pages: data, external: [...external], internal: [...internal.entries()].map(([url,sources]) => [url,[...sources]])}, null, 2));
    console.log(actor, locale, data.filter(row => row.actor === actor && row.locale === locale).length);
  }
} finally { await browser.close(); }
