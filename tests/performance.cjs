const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
(async()=>{
  const base=process.env.BOOKME_TEST_URL; assert(base,'Set BOOKME_TEST_URL');
  const browser=await chromium.launch({channel:process.env.BOOKME_BROWSER_CHANNEL || 'msedge',headless:true});
  const results=[];
  try {
    for(const path of ['/','/p/seo-about','/shop','/shop/product/consultation-package']) {
      console.log('Measuring local mobile route '+path);
      const context=await browser.newContext({viewport:{width:390,height:844},isMobile:true,deviceScaleFactor:1});
      const page=await context.newPage();
      const cdp=await context.newCDPSession(page);
      await cdp.send('Emulation.setCPUThrottlingRate',{rate:4});
      await page.goto(base+path);
      await page.evaluate(async()=>{
        window.lab={};
        window.rawLcp=[];
        new PerformanceObserver(list=>window.rawLcp.push(...list.getEntries().map(entry=>({time:entry.startTime,size:entry.size})))).observe({type:'largest-contentful-paint',buffered:true});
        const {onLCP,onCLS,onINP}=await import('/js/vendor/web-vitals.js');
        const save=m=>window.lab[m.name]=m.value;
        onLCP(save,{reportAllChanges:true}); onCLS(save,{reportAllChanges:true}); onINP(save,{reportAllChanges:true});
        await document.fonts.ready;
        await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
      });
      try { await page.waitForFunction(()=>typeof window.lab.LCP==='number'); }
      catch(error) { console.error('Missing LCP diagnostics',await page.evaluate(()=>({url:location.href,visibility:document.visibilityState,rawLcp:window.rawLcp,paints:performance.getEntriesByType('paint').map(entry=>({name:entry.name,time:entry.startTime})),fonts:document.fonts.status}))); throw error; }
      // A trusted keydown finalizes LCP collection. Wait for an actual paint sample first.
      await page.keyboard.press('Tab');
      const values=await page.evaluate(()=>({...window.lab,ttfb:performance.getEntriesByType('navigation')[0].responseStart}));
      results.push({path,...values});
      assert(values.LCP<=2500,'Local mobile lab LCP exceeded 2.5s: '+path);
      if(typeof values.CLS==='number')assert(values.CLS<=.1,'Local mobile lab CLS exceeded 0.1: '+path);
      await context.close();
    }
    fs.writeFileSync('tests/performance-results.json',JSON.stringify({date:new Date().toISOString(),environment:'Local Edge, 390px, 4x CPU slowdown; no network throttling. Single samples, not field p75.',results},null,2));
    console.log('PASS local mobile lab LCP/CLS budgets: '+JSON.stringify(results));
  }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
