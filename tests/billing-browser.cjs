const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {randomBytes}=require('node:crypto');
const {spawnSync}=require('node:child_process');
const path=require('node:path');
const base=process.env.BOOKME_TEST_URL;
assert(['127.0.0.1','localhost','::1'].includes(new URL(base).hostname));
const owner='auth-test-'+randomBytes(8).toString('hex'),password='Billing-browser-only-934821!',token=randomBytes(32).toString('hex');
function fixture(script,action) {
  const result=spawnSync(process.env.BOOKME_PHP_BINARY,[path.join(__dirname,script),action],{input:JSON.stringify({id:owner,password,role:'admin',token,currency:'INR'}),encoding:'utf8',env:process.env});
  assert.equal(result.status,0,result.stderr||result.stdout); return result.stdout;
}
(async()=>{
  let browser;
  try {
    fixture('auth-fixtures.php','setup'); fixture('tenant-fixtures.php','setup');
    browser=await chromium.launch({headless:true,...(process.env.BOOKME_BROWSER_CHANNEL?{channel:process.env.BOOKME_BROWSER_CHANNEL}:{})});
    const page=await browser.newPage(),errors=[];
    page.on('pageerror',error=>errors.push(error.message));
    const ip='198.18.'+randomBytes(1)[0]+'.'+(1+randomBytes(1)[0]%254);
    await page.route('**/*',route=>new URL(route.request().url()).origin===new URL(base).origin?route.continue({headers:{...route.request().headers(),'X-Forwarded-For':ip}}):route.abort());
    await page.goto(base+'/login.php');
    await page.locator('[name=email]').fill(owner+'@example.test'); await page.locator('[name=password]').fill(password);
    await Promise.all([page.waitForURL('**/admin.php'),page.getByRole('button',{name:'Sign In'}).click()]);
    await page.goto(base+'/admin.php?view=billing');
    assert(!(await page.locator('#invoiceModal').isVisible()));
    await page.getByRole('button',{name:'New Invoice'}).click();
    assert(await page.locator('#invoiceModal').isVisible());
    await page.locator('#invoiceModal').getByRole('button',{name:'Cancel',exact:true}).click();
    assert(!(await page.locator('#invoiceModal').isVisible()));
    const form=page.locator('form').filter({has:page.locator('[name=action][value=record_payment]')});
    const fields=await form.locator('input').evaluateAll(inputs=>Object.fromEntries(inputs.map(input=>[input.name,input.value])));
    assert(fields.idempotency_key.length>=16);
    await form.getByTitle('Mark Paid').click();
    await page.getByText('Payment recorded',{exact:true}).waitFor({timeout:8000});
    assert((await page.locator('body').innerText()).includes('Payment recorded'));
    assert.equal(await page.locator('[name=action][value=record_payment]').count(),0);
    const replay=await page.request.post(base+'/admin.php?view=billing',{form:fields,maxRedirects:0});
    assert.equal(replay.status(),303);
    await page.reload();
    const saved=JSON.parse(fixture('tenant-fixtures.php','snapshot'));
    assert.equal(Number(saved.paid_amount),100); assert.equal(saved.ledger_count,1);
    console.log('PASS real billing form records payment and replay persists one ledger entry');
    for (const view of ['billing','reports']) {
      await page.goto(base+'/admin.php?view='+view);
      const totals=page.getByRole('region',{name:'Billing totals by currency'});
      assert((await totals.innerText()).includes('INR'));
      assert((await totals.innerText()).includes('100.00'));
    }
    console.log('PASS billing and reports display saved collection in its own currency');
    await page.goto(base+'/billing/view.php?id='+owner+'-invoice&token='+token);
    assert((await page.locator('body').innerText()).includes('₹100.00'));
    assert.deepEqual(errors,[]);
    console.log('PASS public invoice retains INR and billing journeys have no JavaScript exceptions');
  } finally {
    if (browser) await browser.close();
    fixture('tenant-fixtures.php','cleanup'); fixture('auth-fixtures.php','cleanup');
  }
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
