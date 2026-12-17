const {chromium}=require('playwright');
const AxeBuilder=require('@axe-core/playwright').default;
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const base=process.env.BOOKME_TEST_URL;
assert(['127.0.0.1','localhost','::1'].includes(new URL(base).hostname));
const output=process.env.BOOKME_APPEARANCE_ARTIFACTS;
if(output) fs.mkdirSync(output,{recursive:true});
let checks=0;
function pass(message){checks++;console.log('PASS '+message);}
async function theme(page,value){await page.waitForFunction(value=>document.documentElement.dataset.theme===value,value);}
async function select(page,value){await page.getByRole('button',{name:'Use '+value+' theme',exact:true}).first().click();}
(async()=>{
 const browser=await chromium.launch({headless:true,channel:process.env.BOOKME_BROWSER_CHANNEL||'msedge'});
 const errors=[];
 try{
  const context=await browser.newContext({colorScheme:'dark',reducedMotion:'no-preference',viewport:{width:1440,height:1000}});
  const page=await context.newPage();page.on('pageerror',error=>errors.push(error.message));
  await page.goto(base+'/login.php');await theme(page,'dark');
  assert.equal(await page.locator('[data-appearance-controls]').count(),1);
  pass('login follows system dark preference and exposes one appearance control');
  await select(page,'light');await theme(page,'light');await page.reload();await theme(page,'light');
  pass('explicit theme persists through reload');
  await page.locator('[name=email]').fill(process.env.BOOKME_TEST_EMAIL);await page.locator('[name=password]').fill(process.env.BOOKME_TEST_PASSWORD);
  await Promise.all([page.waitForURL('**/admin.php'),page.getByRole('button',{name:'Sign In',exact:true}).click()]);
  assert(new URL(page.url()).pathname==='/admin.php','Login failed: '+(await page.locator('body').innerText()).slice(0,650));
  await theme(page,'light');
  for(const mode of ['light','dark']){
   await select(page,mode);await theme(page,mode);
   for(const view of ['dashboard','settings','bookings','billing','inventory','customers','reports','media','google','microsoft']){
    const response=await page.goto(base+'/admin.php?view='+view);assert.equal(response.status(),200,view);await theme(page,mode);
    const canvas=await page.locator('body').evaluate(element=>getComputedStyle(element).backgroundColor.match(/[\d.]+/g).slice(0,3).map(Number));
    assert(mode==='dark'?Math.max(...canvas)<80:Math.min(...canvas)>200,mode+' canvas must visibly change on '+view+': '+canvas.join(','));
    assert.equal(await page.locator('.appearance-floating').count(),0,'Admin must use its header controls');
    const input=page.locator('input:not([type=hidden]):not([type=checkbox]):not([type=color])').first();
    if(await input.count()) assert((await input.evaluate(element=>getComputedStyle(element).color))!=='rgba(0, 0, 0, 0)');
    if(output && ['settings','dashboard','bookings'].includes(view)) await page.screenshot({path:path.join(output,view+'-'+mode+'.png'),fullPage:true,animations:'disabled'});
   }
   pass(mode+' theme remains applied across ten admin modules');
   await page.goto(base+'/pos/index.php');await theme(page,mode);
   for(const publicPath of ['/','/p/seo-about','/shop']){
    const response=await page.goto(base+publicPath);assert.equal(response.status(),200,publicPath);await theme(page,mode);
    assert.equal(await page.locator('.appearance-floating').count(),1);
    const publicAudit=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa']).analyze();
    assert.deepEqual(publicAudit.violations.map(item=>({id:item.id,nodes:item.nodes.map(node=>({target:node.target,reason:node.failureSummary}))})),[],mode+' '+publicPath);
   }
   pass(mode+' theme covers POS and three public pages with full-page accessibility checks');
   await page.goto(base+'/admin.php?view=settings');
   const audit=await new AxeBuilder({page}).include('[data-appearance-controls]').include('.appearance-preferences').withTags(['wcag2a','wcag2aa','wcag21aa']).analyze();
   assert.deepEqual(audit.violations.map(item=>({id:item.id,nodes:item.nodes.map(node=>({target:node.target,reason:node.failureSummary}))})),[]);
   pass(mode+' appearance settings pass focused accessibility checks');
  }
  const other=await context.newPage();await other.goto(base+'/admin.php?view=settings');
  await select(page,'light');await theme(other,'light');
  await other.close();pass('theme changes synchronize to another browser tab');
  const keyboardButton=page.getByRole('button',{name:'Use dark theme',exact:true}).first();
  await keyboardButton.focus();await keyboardButton.press('Enter');await theme(page,'dark');
  assert.equal(await keyboardButton.getAttribute('aria-pressed'),'true');pass('keyboard activation updates the visible theme and pressed state');
  await select(page,'system');await page.emulateMedia({colorScheme:'light'});await theme(page,'light');
  await page.emulateMedia({colorScheme:'dark'});await theme(page,'dark');
  pass('system mode reacts to operating-system color changes');
  await page.goto(base+'/admin.php');
  assert.notEqual(await page.locator('.workspace-orbit').evaluate(element=>getComputedStyle(element).animationName),'none');
  await page.emulateMedia({reducedMotion:'reduce'});
  assert.equal(await page.locator('.workspace-orbit').evaluate(element=>getComputedStyle(element).animationName),'none');
  pass('reduced-motion preference disables decorative animation');
  await page.emulateMedia({media:'print'});assert(!(await page.locator('[data-appearance-controls]').first().isVisible()));
  await page.emulateMedia({media:'screen'});pass('print hides appearance controls');
  await page.setViewportSize({width:390,height:844});await page.goto(base+'/admin.php?view=settings');
  assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
  await page.getByRole('button',{name:'Toggle navigation'}).click();assert(await page.locator('#admin-navigation').isVisible());
  await select(page,'light');await theme(page,'light');
  await page.getByRole('button',{name:'Toggle navigation'}).click();assert(!(await page.locator('#admin-navigation').isVisible()));
  if(output) await page.screenshot({path:path.join(output,'settings-mobile.png'),fullPage:true,animations:'disabled'});
  pass('mobile theme controls and navigation remain usable without horizontal overflow');
  const blocked=await browser.newContext({colorScheme:'dark'});
  await blocked.addInitScript(()=>{Storage.prototype.getItem=function(){throw new Error('Storage disabled');};Storage.prototype.setItem=function(){throw new Error('Storage disabled');};});
  const privatePage=await blocked.newPage();privatePage.on('pageerror',error=>errors.push(error.message));
  await privatePage.goto(base+'/login.php');await theme(privatePage,'dark');await select(privatePage,'light');await theme(privatePage,'light');
  await blocked.close();pass('appearance works when local storage is unavailable');
  assert.deepEqual(errors,[]);pass('appearance journeys produce no JavaScript exceptions');
  console.log('PASS '+checks+' appearance browser checkpoints');
 }finally{await browser.close();}
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
