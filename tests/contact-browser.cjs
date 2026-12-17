const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const {randomBytes} = require('node:crypto');
const {spawnSync} = require('node:child_process');
const path = require('node:path');
const base = process.env.BOOKME_TEST_URL;
assert(['127.0.0.1','localhost','::1'].includes(new URL(base).hostname));
const owner = 'auth-test-'+randomBytes(8).toString('hex'), password = 'Contact-browser-only-349281!';
function run(script,args,input) {
  const result = spawnSync(process.env.BOOKME_PHP_BINARY,[path.join(__dirname,script),...args],{input,encoding:'utf8',env:process.env});
  assert.equal(result.status,0,result.stderr || result.stdout);
}
function auth(action) { run('auth-fixtures.php',[action],JSON.stringify({id:owner,password,role:'admin'})); }
(async()=>{
  let browser;
  try {
    auth('setup');
    browser = await chromium.launch({headless:true,...(process.env.BOOKME_BROWSER_CHANNEL ? {channel:process.env.BOOKME_BROWSER_CHANNEL} : {})});
    const page = await browser.newPage(); const errors = [];
    page.setDefaultTimeout(8000);
    page.on('pageerror',error=>errors.push(error.message));
    let failure = false, release, seen;
    const ip = '198.18.'+randomBytes(1)[0]+'.'+(1+randomBytes(1)[0]%254);
    await page.route('**/*',async route=>{
      const url = new URL(route.request().url());
      if (url.origin !== new URL(base).origin) { await route.abort(); return; }
      if ((url.pathname === '/api/google/workspace.php' && url.searchParams.get('action') === 'sync_contacts') || (url.pathname === '/api/microsoft/contacts.php' && url.searchParams.get('action') === 'sync')) {
        assert.equal(route.request().method(),'POST');
        assert(route.request().postData().includes('csrf_token'));
        if (seen) seen();
        if (release) await release;
        await route.fulfill({status:failure ? 502 : 200,contentType:'application/json',body:JSON.stringify(failure ? {success:false,error:'Provider request failed'} : {success:true,synced:2,created:1,updated:1,contacts:[{name:'<img src=x onerror=alert(1)>',email:'contact@example.test',phone:'+1 555 123 4567',company:'Fixture'}]})});
        return;
      }
      await route.continue({headers:{...route.request().headers(),'X-Forwarded-For':ip}});
    });
    await page.goto(base+'/login.php');
    await page.locator('[name=email]').fill(owner+'@example.test'); await page.locator('[name=password]').fill(password);
    await Promise.all([page.waitForURL('**/admin.php'),page.getByRole('button',{name:'Sign In'}).click()]);
    for (const provider of ['google','microsoft']) {
      await page.goto(base+'/admin.php?view='+provider);
      assert.equal(await page.getByRole('button',{name:'Import contacts',exact:true}).count(),0);
      run('contact-browser-fixtures.php',[owner,provider]);
      await page.reload();
      await page.getByRole('cell',{name:provider === 'google' ? 'Persisted Google contact' : 'Persisted Microsoft contact',exact:true}).waitFor();
      await page.reload();
      assert((await page.locator('[data-contact-rows]').textContent()).includes(provider === 'google' ? 'saved-google@example.test' : 'saved-microsoft@example.test'));
      let finish; release = new Promise(resolve=>{finish=resolve;});
      const received = new Promise(resolve=>{seen=resolve;});
      const button = page.getByRole('button',{name:'Import contacts',exact:true});
      await button.click(); await received;
      assert(await button.isDisabled(),'Import must disable duplicate submissions while pending');
      finish(); release = null; seen = null;
      await page.getByRole('status').filter({hasText:'2 contacts imported: 1 added, 1 updated.'}).waitFor();
      assert(!(await button.isDisabled()));
      assert.equal(await page.locator('[data-contact-rows] img').count(),0);
      assert((await page.locator('[data-contact-rows]').textContent()).includes('<img src=x onerror=alert(1)>'));
      console.log('PASS '+provider+' contact form sends POST/CSRF, prevents duplicate submissions and displays saved result counts');
      failure = true;
      await button.click();
      await page.getByRole('alert').filter({hasText:'Provider request failed'}).waitFor();
      assert.equal(await page.getByRole('status').filter({hasText:'2 contacts imported'}).count(),0,'A failed import must clear the earlier success message');
      assert(!(await button.isDisabled()));
      failure = false;
      console.log('PASS '+provider+' contact import failure is visible and can be retried');
    }
    assert.deepEqual(errors,[]);
    console.log('PASS contact import UI has no JavaScript exceptions (local response fixtures only)');
  } finally {
    if (browser) await browser.close();
    run('contact-browser-fixtures.php',[owner,'cleanup']);
    auth('cleanup');
  }
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
