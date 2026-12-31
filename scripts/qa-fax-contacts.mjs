import { chromium } from 'playwright-core';
import { build } from 'esbuild';
import assert from 'node:assert/strict';

const result = await build({
  stdin: {loader:'tsx', resolveDir:process.cwd(), contents:`
    import {createRoot} from 'react-dom/client';
    import {createInertiaApp} from '@inertiajs/react';
    import i18next from 'i18next';
    import {initReactI18next} from 'react-i18next';
    import Outbox from './resources/js/pages/PBX/Fax/Outbox';
    i18next.use(initReactI18next).init({lng:'ar',resources:{ar:{translation:{}}}});
    createInertiaApp({
      page:{component:'PBX/Fax/Outbox',url:'/pbx/fax/outbox',version:null,props:{
        errors:{},jobs:{data:[]},available:true,watchScope:'lab',
        extensions:[{id:'a',number:'100'},{id:'b',number:'101'}],
        contacts:[{id:'1',label:'Reception',extension_id:'a'},{id:'2',label:'المختبر',extension_id:'b'}],
      }},
      resolve:()=>Outbox,setup:({el,App,props})=>createRoot(el).render(<App {...props}/>)
    })`},
  define:{'process.env.NODE_ENV':'"production"'},bundle:true,write:false,jsx:'automatic',
  plugins:[{name:'shell',setup(builder) {
    builder.onResolve({filter:/^@\/layouts\/AppLayout$/}, () => ({path:'shell',namespace:'lab'}));
    builder.onLoad({filter:/.*/,namespace:'lab'}, () => ({contents:'export default ({children})=>children'}));
  }}],
});
const browser = await chromium.launch({executablePath:process.env.QA_CHROMIUM_PATH});
try {
  const page = await browser.newPage();
  page.setDefaultTimeout(6000);
  page.on('pageerror', error => console.error(error.message));
  await page.route('**/*', route => route.fulfill({contentType:'text/html',body:'<div id="app"></div>'}));
  await page.goto('https://fax.invalid/pbx/fax/outbox');
  await page.addScriptTag({content:result.outputFiles[0].text});
  await page.locator('summary').filter({hasText:'دفتر'}).click();
  const input = page.getByRole('searchbox');
  await input.fill('100');
  assert.equal(await page.getByText(/المختبر/).count(), 0);
  await input.fill('المختبر');
  assert.equal(await page.getByText(/Reception/).count(), 0);
  await page.getByRole('button',{name:/المختبر/}).click();
  assert.equal(await page.locator('#fax-destination').inputValue(),'b');
  console.log('PASS private outbox search by number and Arabic label, local line selection');
} finally { await browser.close(); }
