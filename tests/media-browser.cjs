const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const { randomBytes } = require('node:crypto');
const { spawnSync } = require('node:child_process');
const path = require('node:path');
const base=process.env.BOOKME_TEST_URL;
assert(['127.0.0.1','localhost','::1'].includes(new URL(base).hostname));
assert(process.env.MEDIA_STORAGE_PATH && process.env.MEDIA_STORAGE_PATH===process.env.BOOKME_TEST_MEDIA_DIR);
const owner='auth-test-'+randomBytes(8).toString('hex'), password='Media-browser-only-934821!';
function fixture(script,action) {
  const result=spawnSync(process.env.BOOKME_PHP_BINARY || 'php',[path.join(__dirname,script),action],{input:JSON.stringify({id:owner,password,role:'admin'}),encoding:'utf8',env:process.env});
  assert.equal(result.status,0,result.stderr || result.stdout);
}
(async()=>{
  let browser;
  try {
    fixture('auth-fixtures.php','setup');
    browser=await chromium.launch({headless:true,...(process.env.BOOKME_BROWSER_CHANNEL ? {channel:process.env.BOOKME_BROWSER_CHANNEL} : {})});
    const page=await browser.newPage(); const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    await page.goto(base+'/login.php');
    await page.locator('[name=email]').fill(owner+'@example.test');
    await page.locator('[name=password]').fill(password);
    await Promise.all([page.waitForURL('**/admin.php'),page.getByRole('button',{name:'Sign In'}).click()]);
    await page.goto(base+'/admin.php?view=media');
    await page.locator('#media-file').setInputFiles({name:'browser-safe.svg',mimeType:'image/svg+xml',buffer:Buffer.from('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><rect width="20" height="20" fill="#123456"/></svg>')});
    await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Upload',exact:true}).click()]);
    await page.getByRole('status').filter({hasText:'File uploaded.'}).waitFor();
    await page.waitForFunction(()=>{const image=document.querySelector('img[alt="browser-safe.svg"]');return image?.complete && image.naturalWidth>0;});
    console.log('PASS media form persists an upload and renders the validated image');
    const record=page.locator('article').filter({hasText:'browser-safe.svg'});
    const fileUrl=await record.getByRole('link',{name:'Open file'}).getAttribute('href');
    const publicContext=await browser.newContext();
    assert.equal((await publicContext.request.get(base+fileUrl)).status(),200);
    await Promise.all([page.waitForNavigation(),record.getByRole('button',{name:'Delete',exact:true}).click()]);
    await page.getByRole('status').filter({hasText:'File deleted.'}).waitFor();
    assert.equal((await publicContext.request.get(base+fileUrl)).status(),404);
    assert.equal(errors.length,0,errors.join('\n'));
    console.log('PASS media deletion removes public access with no browser JavaScript errors');
  } finally {
    if (browser) await browser.close();
    fixture('media-cleanup.php','cleanup');
    fixture('auth-fixtures.php','cleanup');
  }
})().catch(e=>{console.error(e.stack);process.exitCode=1;});
