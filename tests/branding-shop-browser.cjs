const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {randomBytes}=require('node:crypto');
const {spawnSync}=require('node:child_process');
const path=require('node:path');
const fs=require('node:fs');
const AxeBuilder=require('@axe-core/playwright').default;
const base=process.env.BOOKME_TEST_URL;
assert(['127.0.0.1','localhost','::1'].includes(new URL(base).hostname));
assert(process.env.APP_ENV==='test' && process.env.MEDIA_STORAGE_PATH===process.env.BOOKME_TEST_MEDIA_DIR);
const owners=[0,1].map(()=> 'auth-test-'+randomBytes(8).toString('hex'));
const password='Brand-test-only-934821!';
function fixture(script,action,id) {
  const r=spawnSync(process.env.BOOKME_PHP_BINARY,[path.join(__dirname,script),action],{input:JSON.stringify({id,password,role:'admin'}),encoding:'utf8'});
  assert.equal(r.status,0,r.stderr || r.stdout);
}
const browserApi=async(page,action,data={})=>page.evaluate(async({action,data})=>{
  const token=document.querySelector('meta[name="csrf-token"]')?.content || window.BOOKME_CSRF;
  const response=await fetch('/api/shop.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':token},body:JSON.stringify({action,...data})});
  return {status:response.status,body:await response.json()};
},{action,data});
(async()=>{
  let browser; let checks=0;
  function check(name,condition) { assert(condition,name); console.log('PASS '+name); checks++; }
  try {
    for (const owner of owners) { fixture('auth-fixtures.php','setup',owner); fixture('branding-fixtures.php','setup',owner); }
    browser=await chromium.launch({headless:true,channel:process.env.BOOKME_BROWSER_CHANNEL || 'msedge'});
    const contexts=await Promise.all([browser.newContext(),browser.newContext(),browser.newContext()]);
    const [a,b,guest]=await Promise.all(contexts.map(c=>c.newPage()));
    const errors=[]; for (const p of [a,b,guest]) p.on('pageerror',e=>errors.push(e.message));
    for (const [i,p] of [a,b].entries()) {
      await p.goto(base+'/login.php');
      await p.locator('[name=email]').fill(owners[i]+'@example.test'); await p.locator('[name=password]').fill(password);
      await Promise.all([p.waitForURL('**/admin.php'),p.getByRole('button',{name:'Sign In'}).click()]);
    }
    await a.goto(base+'/admin.php?view=settings');
    await a.locator('[name=site_name]').fill('Violet Studio');
    await a.locator('[name=brand_tagline]').fill('Made for everyday moments');
    await a.locator('[name=shop_heading]').fill('The Violet collection');
    await a.locator('[name=shop_description]').fill('Discover thoughtful products from Violet Studio.');
    await a.locator('[name=seo_title]').fill('Violet Studio collection');
    await a.locator('[name=seo_description]').fill('Violet Studio business search description.');
    await a.locator('[name=brand_footer]').fill('Violet Studio · Thoughtfully made');
    await a.locator('[name=theme_color]').fill('#0f766e');
    const svg=Buffer.from('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40"><rect width="40" height="40" rx="8" fill="#0f766e"/><path d="M10 10L20 30L30 10" fill="none" stroke="white" stroke-width="4"/></svg>');
    await a.locator('[name=brand_logo]').setInputFiles({name:'logo.svg',mimeType:'image/svg+xml',buffer:svg});
    await a.locator('[name=brand_favicon]').setInputFiles({name:'icon.svg',mimeType:'image/svg+xml',buffer:svg});
    await Promise.all([a.waitForNavigation(),a.getByRole('button',{name:'Save settings',exact:true}).click()]);
    assert.equal(await a.locator('[role=alert]').count(),0,await a.locator('[role=alert]').allTextContents());
    check('multipart logo and branding settings save',await a.getByRole('status').textContent()==='Settings saved.');
    check('saved logo appears in workspace',await a.locator('.business-logo').count()===1);
    const logo=await a.locator('.business-logo').getAttribute('src');
    await b.goto(base+'/admin.php?view=settings');
    check('another business does not inherit brand or uploaded logo',await b.locator('[name=site_name]').inputValue()!=='Violet Studio' && await b.locator('.business-logo').count()===0);
    await b.goto(base+'/p/'+owners[0]);
    check('public identity ignores another administrator session',await b.locator('.business-logo').getAttribute('src')===logo && (await b.title()).includes('Violet Studio collection'));
    await b.goto(base+'/admin.php?view=settings');
    await a.goto(base+'/admin.php?view=shop&tab=settings');
    check('shop administration content renders exactly once',await a.locator('#shop-currency').count()===1 && await a.locator('html').count()===1);
    check('shop settings persist server side',(await browserApi(a,'save_shop_settings',{currency:'INR',tax_rate:10,shipping_cost:25})).body.saved);
    await a.reload(); await a.waitForFunction(()=>document.querySelector('#shop-currency')?.value==='INR');
    check('settings survive reload with actual shipping',await a.locator('#shop-shipping-cost').inputValue()==='25');
    check('invalid tax is rejected',(await browserApi(a,'save_shop_settings',{currency:'INR',tax_rate:-1,shipping_cost:25})).status===400);
    const product=(await browserApi(a,'create_product',{name:'Violet sample',price:100,stock:5,status:'published'})).body;
    const other=(await browserApi(b,'create_product',{name:'Other collection',price:80,stock:5,status:'published'})).body;
    assert(product.id && other.id);
    await guest.goto(base+'/shop?admin_id='+owners[0]);
    check('store uses owner heading, logo, introduction and footer',await guest.locator('h1').textContent()==='The Violet collection' && await guest.locator('.business-logo').getAttribute('src')===logo && (await guest.locator('footer').textContent()).includes('Thoughtfully made'));
    const a11y=await new AxeBuilder({page:guest}).withTags(['wcag2a','wcag2aa']).analyze();
    check('branded storefront passes accessibility scan',a11y.violations.length===0);
    if (process.env.BOOKME_BRAND_ARTIFACTS) {
      fs.mkdirSync(process.env.BOOKME_BRAND_ARTIFACTS,{recursive:true});
      await guest.screenshot({path:path.join(process.env.BOOKME_BRAND_ARTIFACTS,'shop-light.png'),fullPage:true});
      await guest.getByRole('button',{name:'Use dark theme',exact:true}).click();
      await guest.screenshot({path:path.join(process.env.BOOKME_BRAND_ARTIFACTS,'shop-dark.png'),fullPage:true});
      await guest.setViewportSize({width:390,height:844});
      check('mobile storefront has no horizontal overflow',await guest.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
      await guest.screenshot({path:path.join(process.env.BOOKME_BRAND_ARTIFACTS,'shop-mobile.png'),fullPage:true});
      await guest.setViewportSize({width:1280,height:900});
      await guest.getByRole('button',{name:'Use light theme',exact:true}).click();
    }
    check('metadata uses business identity and local noindex',(await guest.title()).includes('Violet Studio') && (await guest.locator('meta[name=robots]').getAttribute('content')).includes('noindex') && await guest.locator('link[rel=icon]').count()===1);
    await guest.locator('#search-input').fill('Other');
    await Promise.all([guest.waitForNavigation(),guest.getByRole('button',{name:'Search',exact:true}).click()]);
    check('search stays in selected business and has an empty state',(await guest.locator('main').textContent()).includes('No products found.') && guest.url().includes(owners[0]));
    await guest.goto(base+'/p/'+owners[0]);
    check('landing page uses owner logo and SEO defaults',await guest.locator('.business-logo').getAttribute('src')===logo && (await guest.title()).includes('Violet Studio collection'));
    check('landing page uses default search description',await guest.locator('meta[name=description]').getAttribute('content')==='Violet Studio business search description.');
    await guest.goto(base+'/shop?admin_id='+owners[0]);
    await guest.getByRole('button',{name:'Add to cart',exact:true}).click();
    await guest.waitForFunction(()=>document.querySelector('#toast')?.textContent.includes('cart'));
    check('cross-store cart is rejected early',(await browserApi(guest,'add_to_cart',{product_id:other.id})).status===400);
    const cart=(await browserApi(guest,'list_cart')).body;
    check('cart quote includes currency, server tax and shipping',cart.currency==='INR' && cart.subtotal===100 && cart.tax===10 && cart.shipping_cost===25 && cart.total===135);
    check('stock quantity overflow reports a failure',(await browserApi(guest,'update_cart',{id:cart.items[0].id,quantity:99})).status===400);
    await guest.goto(base+'/shop?admin_id='+owners[0]+'&view=checkout');
    await guest.locator('#ch-address').fill('12 Test Street'); await guest.locator('#ch-city').fill('Test city');
    await guest.locator('#ch-name').fill('Manual flow sample'); await guest.locator('#ch-email').fill('sample@example.test');
    check('checkout shows final total and supported payment only',(await guest.locator('#checkout-content').textContent()).includes('135.00') && await guest.locator('#ch-payment option').count()===1);
    check('unconnected payment methods are rejected',(await browserApi(guest,'create_order',{customer_name:'Test',customer_email:'test@example.test',payment_method:'stripe'})).status===400);
    check('physical checkout requires a usable shipping address',(await browserApi(guest,'create_order',{customer_name:'Test',customer_email:'test@example.test'})).status===400);
    await guest.getByRole('button',{name:'Place Order',exact:true}).click();
    await guest.waitForFunction(()=>document.querySelector('#checkout-content').textContent.includes('Payment is due on delivery'));
    check('actual order succeeds with quoted final total',(await guest.locator('#checkout-content').textContent()).includes('135.00'));
    await a.goto(base+'/admin.php?view=settings');
    await a.locator('[name=brand_logo]').setInputFiles({name:'unsafe.svg',mimeType:'image/svg+xml',buffer:Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')});
    await Promise.all([a.waitForNavigation(),a.getByRole('button',{name:'Save settings',exact:true}).click()]);
    check('unsafe logo rejected and existing logo preserved',(await a.getByRole('alert').textContent()).includes('unsupported') && await a.locator('.business-logo').getAttribute('src')===logo);
    await a.locator('[name=remove_brand_logo]').check();
    await Promise.all([a.waitForNavigation(),a.getByRole('button',{name:'Save settings',exact:true}).click()]);
    check('logo can be removed',await a.locator('.business-logo').count()===0);
    await a.locator('[name=seo_noindex]').selectOption('1');
    await Promise.all([a.waitForNavigation(),a.getByRole('button',{name:'Save settings',exact:true}).click()]);
    const discover=spawnSync(process.env.BOOKME_PHP_BINARY,[path.join(__dirname,'branding-fixtures.php'),'discovery'],{input:JSON.stringify({id:owners[0]}),encoding:'utf8'});
    assert.equal(discover.status,0,discover.stderr);
    check('hidden business content is excluded from discovery',!JSON.parse(discover.stdout).includes('/p/'+owners[0]));
    check('browser flows have no JavaScript errors',errors.length===0);
    console.log(`PASS ${checks} branding, landing, store and checkout checks`);
  } finally {
    if (browser) await browser.close();
    for (const owner of owners) { fixture('branding-fixtures.php','cleanup',owner); fixture('auth-fixtures.php','cleanup',owner); }
  }
})().catch(error=>{console.error(error);process.exit(1);});
