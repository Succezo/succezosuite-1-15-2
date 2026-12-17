const {chromium} = require('playwright');
const assert = require('node:assert/strict');
(async()=>{
  const base=process.env.BOOKME_RUM_TEST_URL;
  assert(base,'Run a disposable app with RUM_ENABLED=true and set BOOKME_RUM_TEST_URL');
  const browser=await chromium.launch({channel:process.env.BOOKME_BROWSER_CHANNEL || 'msedge',headless:true});
  try {
    const context=await browser.newContext(); const page=await context.newPage();
    const errors=[]; page.on('pageerror',e=>errors.push(e.message));
    await page.goto(base+'/');
    await page.locator('script[src="/js/observability.js"]').waitFor({state:'attached'});
    const csrf=await page.locator('script[src="/js/observability.js"]').getAttribute('data-csrf');
    await page.waitForFunction(()=>performance.getEntriesByType('resource').some(e=>e.name.endsWith('/js/vendor/web-vitals.js')));
    const result=await context.request.post(base+'/api/vitals.php',{data:{name:'LCP',value:123,path:'/',csrf_token:csrf}});
    assert.equal(result.status(),204);
    assert.equal((await context.request.post(base+'/api/vitals.php',{data:{name:'JS_ERROR',value:1,path:'/manage/private-token',csrf_token:csrf}})).status(),400);
    assert.equal((await context.request.post(base+'/api/vitals.php',{data:{name:'LCP',value:123,path:'/',csrf_token:'invalid'}})).status(),403);
    await Promise.all([page.waitForResponse(r=>r.url().endsWith('/api/vitals.php')&&r.status()===204),page.evaluate(()=>dispatchEvent(new Event('unhandledrejection')))]);
    assert.equal(errors.length,0,errors.join('\n'));
    console.log('PASS Web Vitals module, metric collection, error beacon, CSRF and private-path rejection');
  }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
