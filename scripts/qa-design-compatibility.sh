#!/usr/bin/env bash
# Test prebuilt RC.4 packages outside the product's dependency tree.
set -euo pipefail
design=$(realpath "${1:?Pass the path to a trusted, built NEXVARY-Design checkout}")
revision=0cc5f2b665674cd1d7d92a9b48f250b927da72a9
if [[ $(git -C "$design" rev-parse HEAD) != "$revision" ]]; then
    echo 'Expected Design RC.4 at the documented revision' >&2
    exit 1
fi
root=$(cd "$(dirname "$0")/.." && pwd)
fixture=$(mktemp -d)
trap 'rm -rf -- "$fixture"' EXIT
cp "$root/package.json" "$root/package-lock.json" "$fixture/"
cd "$fixture"
npm ci --ignore-scripts --no-audit --no-fund
for module in i18n tokens; do
    test -s "$design/packages/$module/dist/index.js"
    npm pack --ignore-scripts --silent "$design/packages/$module"
done
npm install --ignore-scripts --no-audit --no-fund --no-save ./nexvary-{tokens,i18n}-1.0.0-rc.4.tgz

cat > index.html <<'HTML'
<!doctype html><meta charset="utf-8"><main></main><script type="module" src="/main.tsx"></script>
HTML
cat > main.tsx <<'TS'
import React from 'react'
import { createRoot } from 'react-dom/client'
import { asLocale, direction, normalizeSearch } from '@nexvary/i18n'
import { parseAppearance } from '@nexvary/tokens'

const locale = asLocale(location.hash.slice(1))
const { theme } = parseAppearance(JSON.stringify({theme: locale === 'ar' ? 'dark' : 'light'}))
createRoot(document.querySelector('main')!).render(
  <span dir={direction(locale)} data-theme={theme} data-react={React.version}>
    {normalizeSearch(locale === 'ar' ? 'طَـابور ١۲' : 'QUEUE 12', locale)}
  </span>
)
TS
node_modules/.bin/tsc --noEmit --strict --target es2022 --module esnext --moduleResolution bundler --jsx react main.tsx
cat > verify.mjs <<'JS'
import { build, preview } from 'vite'
import { chromium } from 'playwright-core'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const lock = JSON.parse(readFileSync('package-lock.json'))
const version = lock.packages['node_modules/react'].version
assert.equal(version.split('.')[0], '18')
await build()
const server = await preview({ preview: { host: '127.0.0.1', port: 0 } })
try {
  const browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH || '/usr/bin/chromium' })
  try {
    for (const [locale, dir, theme, text] of [['ar-EG','rtl','dark','طابور 12'], ['en-US','ltr','light','queue 12']]) {
      const page = await browser.newPage()
      await page.goto(server.resolvedUrls.local[0] + '#' + locale)
      const span = page.locator('main span')
      assert.equal(await span.textContent({timeout: 5000}), text)
      assert.equal(await span.getAttribute('dir'), dir)
      assert.equal(await span.getAttribute('data-theme'), theme)
      assert.equal(await span.getAttribute('data-react'), version)
      await page.close()
      console.log(locale, dir, theme, version, 'passed')
    }
  } finally { await browser.close() }
} finally { server.httpServer.close() }
JS
node verify.mjs
