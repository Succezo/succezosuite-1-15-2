const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const { randomBytes } = require('node:crypto');
const { spawnSync } = require('node:child_process');
const path = require('node:path');
const base=process.env.BOOKME_TEST_URL;
assert(['127.0.0.1','localhost','::1'].includes(new URL(base).hostname));
const owner='auth-test-'+randomBytes(8).toString('hex'), password='OAuth-browser-only-934821!';
function fixture(action) {
  const result=spawnSync(process.env.BOOKME_PHP_BINARY || 'php',[path.join(__dirname,'auth-fixtures.php'),action],{input:JSON.stringify({id:owner,password,role:'admin'}),encoding:'utf8',env:process.env});
  assert.equal(result.status,0,result.stderr || result.stdout);
}
(async()=>{
  let browser;
  try {
    fixture('setup');
    browser=await chromium.launch({headless:true,...(process.env.BOOKME_BROWSER_CHANNEL ? {channel:process.env.BOOKME_BROWSER_CHANNEL} : {})});
    const page=await browser.newPage(); const errors=[], consoleErrors=[];
    const ip='198.18.'+randomBytes(1)[0]+'.'+(1+randomBytes(1)[0]%254);
    const captured={};
    page.on('pageerror',e=>errors.push(e.message));
    page.on('console',message=>{if(message.type()==='error') consoleErrors.push(message.text());});
    await page.route('**/*',async route=>{
      const url=new URL(route.request().url());
      if(url.origin!==new URL(base).origin) { await route.fulfill({status:204,body:''}); return; }
      const headers={...route.request().headers(),'X-Forwarded-For':ip};
      const provider=url.pathname.match(/^\/api\/(google|microsoft)\/auth\.php$/)?.[1];
      if(provider && route.request().method()==='POST' && url.searchParams.get('action')==='connect') {
        // Playwright routes only the first URL of a redirect chain. Capture the local
        // 303 without following it, so dummy credentials never reach a real provider.
        const response=await route.fetch({headers,maxRedirects:0});
        assert.equal(response.status(),303);
        captured[provider]=response.headers().location;
        await route.fulfill({status:200,contentType:'text/html',body:'<title>Captured redirect</title><p>Provider redirect captured</p>'});
        return;
      }
      await route.continue({headers});
    });
    await page.goto(base+'/login.php');
    await page.locator('[name=email]').fill(owner+'@example.test');
    await page.locator('[name=password]').fill(password);
    await Promise.all([page.waitForURL('**/admin.php'),page.getByRole('button',{name:'Sign In'}).click()]);
    const csrf=await page.locator('meta[name=csrf-token]').getAttribute('content');
    const saved=await page.request.put(base+'/api/settings',{headers:{'X-CSRF-Token':csrf},data:{google_client_id:'fixture-google-client',google_client_secret:'fixture-google-secret',ms_client_id:'fixture-ms-client',ms_client_secret:'fixture-ms-secret',ms_tenant_id:'common'}});
    assert.equal(saved.status(),200);
    const rootCsp=(await page.request.get(base+'/')).headers()['content-security-policy'];
    assert(!rootCsp.match(/form-action[^;]*/)?.[0].includes('accounts.google.com'));
    for (const provider of ['google','microsoft']) {
      const viewResponse=await page.goto(base+'/admin.php?view='+provider);
      assert(viewResponse.headers()['content-security-policy'].match(/form-action[^;]*/)?.[0].includes(provider==='google' ? 'https://accounts.google.com' : 'https://login.microsoftonline.com'));
      for (const module of ['mail','contacts','files']) await page.locator('[name="modules[]"][value="'+module+'"]').uncheck();
      try {
        await page.getByRole('button',{name:'Connect account',exact:true}).click();
        await page.getByText('Provider redirect captured',{exact:true}).waitFor();
      } catch (error) { throw new Error(error.message+'\n'+consoleErrors.join('\n')); }
      const authorization=new URL(captured[provider]);
      assert.equal(authorization.searchParams.get('code_challenge_method'),'S256',JSON.stringify({path:authorization.pathname,keys:[...authorization.searchParams.keys()],trace:consoleErrors}));
      assert.equal(authorization.searchParams.get('code_challenge').length,43);
      assert(!authorization.searchParams.has('client_secret') && !authorization.searchParams.has('code_verifier'));
      const scope=authorization.searchParams.get('scope');
      assert(scope.includes(provider==='google' ? '/auth/calendar' : 'Calendars.ReadWrite'));
      assert(!scope.includes('gmail') && !scope.includes('Mail.Send') && !scope.includes('Files.ReadWrite'));
      const callback=new URL(authorization.searchParams.get('redirect_uri'));
      assert.equal(callback.origin,new URL(base).origin);
      callback.searchParams.set('state',authorization.searchParams.get('state'));
      callback.searchParams.set('error','access_denied');
      await page.goto(callback.href);
      await page.getByRole('status').filter({hasText:'Connection cancelled.'}).waitFor();
      console.log('PASS '+provider+' browser form, scoped CSP, selected services, PKCE redirect and cancellation (redirect captured locally)');
      for (const checkbox of await page.locator('[name="modules[]"]').all()) await checkbox.uncheck();
      await page.getByRole('button',{name:'Connect account',exact:true}).click();
      await page.getByText('Provider redirect captured',{exact:true}).waitFor();
      const identityOnly=new URL(captured[provider]);
      const identityScopes=identityOnly.searchParams.get('scope').split(' ');
      assert.deepEqual(identityScopes,provider==='google' ? ['openid','email','profile'] : ['offline_access','User.Read']);
      const cancelled=new URL(identityOnly.searchParams.get('redirect_uri'));
      cancelled.searchParams.set('state',identityOnly.searchParams.get('state')); cancelled.searchParams.set('error','access_denied');
      await page.goto(cancelled.href);
      await page.getByRole('status').filter({hasText:'Connection cancelled.'}).waitFor();
      console.log('PASS '+provider+' respects an empty service selection');
    }
    assert.equal(errors.length,0,errors.join('\n'));
    console.log('PASS OAuth browser journeys have no JavaScript exceptions or real provider requests');
  } finally {
    if (browser) await browser.close();
    fixture('cleanup');
  }
})().catch(e=>{console.error(e.stack);process.exitCode=1;});
