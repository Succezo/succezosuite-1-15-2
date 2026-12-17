const {chromium}=require('playwright');
const AxeBuilder=require('@axe-core/playwright').default;
const {execFileSync}=require('node:child_process');
const assert=require('node:assert/strict');
(async()=>{
  const php=process.env.BOOKME_PHP_BINARY;
  const base=process.env.BOOKME_TEST_URL;
  assert(php&&base,'Set BOOKME_PHP_BINARY, BOOKME_TEST_URL and disposable DB environment');
  const original=execFileSync(php,['tests/home-state.php','empty']);
  let browser;
  try {
    browser=await chromium.launch({channel:process.env.BOOKME_BROWSER_CHANNEL || 'msedge',headless:true});
    const context=await browser.newContext();
    const page=await context.newPage();
    await page.goto(base+'/');
    assert.equal(await page.locator('h1').count(),1);
    assert.equal(await page.locator('main').count(),1);
    for(const width of [320,360,375,390,412,768,1440]) {
      await page.setViewportSize({width,height:900});
      assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow '+width);
    }
    const axe=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa']).analyze();
    assert.equal(axe.violations.length,0,JSON.stringify(axe.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>n.target)})),null,2));
    console.log('PASS fallback homepage, mobile widths, landmarks and axe accessibility');
  }finally{
    execFileSync(php,['tests/home-state.php','restore'],{input:original});
    if(browser)await browser.close();
  }
})().catch(e=>{console.error(e);process.exitCode=1});
