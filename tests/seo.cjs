const {chromium} = require('playwright');
const AxeBuilder = require('@axe-core/playwright').default;
const assert = require('node:assert/strict');
const fs = require('node:fs');

(async () => {
  const base = process.env.BOOKME_TEST_URL;
  assert(base, 'Set BOOKME_TEST_URL to a disposable app');
  const browser = await chromium.launch({headless:true, channel:process.env.BOOKME_BROWSER_CHANNEL || 'msedge'});
  const findings = [], metrics = [];
  try {
    const context = await browser.newContext();
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const sitemap = await context.request.get(base + '/sitemap.xml');
    assert.equal(sitemap.status(), 200);
    const xml = await sitemap.text();
    assert(!xml.includes('seo-draft') && !xml.includes('admin.php'));
    const sitemapUrls = [...xml.matchAll(/<loc>(.*?)<\/loc>/g)].map(m => m[1].replaceAll('&amp;', '&'));
    assert.equal(sitemapUrls.length,0,'Local noindex URLs must stay out of sitemap');
    const robots = await context.request.get(base+'/robots.txt');
    assert((await robots.text()).includes('Disallow: /'),'Local robots policy');
    const paths = fs.existsSync('tests/seo-routes.json') ? JSON.parse(fs.readFileSync('tests/seo-routes.json')) : ['/', '/p/seo-about', '/shop', '/shop/product/consultation-package', '/shop/category/consultations'];
    const urls = [...new Set(paths)].map(p=>base+p);
    const titles = new Set(), descriptions = new Set();
    for (const url of urls) {
      const response = await page.goto(url);
      assert.equal(response.status(), 200, url);
      assert(response.headers()['cache-control'].includes('private') && response.headers()['cache-control'].includes('no-store'), 'Session HTML must not be publicly cached');
      for (const header of ['content-security-policy','x-content-type-options','referrer-policy','permissions-policy']) assert(response.headers()[header],header);
      assert.equal(page.url(), url, 'Sitemap URL must not redirect');
      assert.equal(await page.locator('link[rel=canonical]').count(), 1, url);
      assert.equal(await page.locator('link[rel=canonical]').getAttribute('href'), url);
      assert.equal(await page.locator('title').count(), 1);
      const title = (await page.title()).trim(); assert(title);
      assert(!titles.has(title),'Duplicate title: '+title); titles.add(title);
      assert.equal(await page.locator('meta[name=description]').count(), 1);
      const description = await page.locator('meta[name=description]').getAttribute('content'); assert(description);
      assert(!descriptions.has(description),'Duplicate description: '+description); descriptions.add(description);
      for (const property of ['og:title','og:description','og:url','og:type','og:site_name']) assert.equal(await page.locator(`meta[property="${property}"]`).count(),1,property);
      for (const property of ['twitter:card','twitter:title','twitter:description']) assert.equal(await page.locator(`meta[name="${property}"]`).count(),1,property);
      assert.equal(await page.locator('h1').count(), 1, url + ' must have one main heading');
      assert(!(await page.content()).includes('cdn.tailwindcss.com'));
      assert((await page.locator('meta[name=robots]').getAttribute('content')).includes('noindex'), 'Local sites stay out of search');
      for (const data of await page.locator('script[type="application/ld+json"]').allTextContents()) JSON.parse(data);
      const anchors = await page.locator('a[href^="#"]').evaluateAll(nodes=>nodes.map(n=>n.getAttribute('href')).filter(h=>h.length>1));
      for (const anchor of anchors) assert(await page.locator('[id]').evaluateAll((nodes,id)=>nodes.some(n=>n.id===id),decodeURIComponent(anchor.slice(1))),'Broken anchor: '+anchor);
      const links = await page.locator('a[href]').evaluateAll(nodes => nodes.map(n => n.getAttribute('href')).filter(h => h.startsWith('/')));
      for (const path of [...new Set(links)]) {
        const target = await context.request.get(base + path);
        assert(target.status() < 400, 'Broken link ' + url + ' -> ' + path + ': ' + target.status());
      }
      for (const width of [320,360,375,390,412,768,1440]) {
        await page.setViewportSize({width,height:900});
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${url} overflows at ${width}px`);
      }
      const result = await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa']).analyze();
      for (const v of result.violations) findings.push({url,id:v.id,impact:v.impact,nodes:v.nodes.map(n=>n.target)});
      metrics.push({url,...await page.evaluate(() => ({ttfb:performance.getEntriesByType('navigation')[0].responseStart,domContentLoaded:performance.getEntriesByType('navigation')[0].domContentLoadedEventEnd}))});
      console.log('PASS metadata, sitemap, links, responsive widths: ' + url);
    }
    for (const path of ['/p/seo-draft','/public/index.php?p=seo-draft','/p/index.php?page=seo-draft','/p/missing-page','/shop/product/missing-product','/shop/category/missing-category','/shop?page=9999']) assert.equal((await context.request.get(base+path)).status(),404,path);
    for (const path of ['/login.php','/reset.php','/booking/','/shop?view=cart','/shop?search=consultation']) assert((await context.request.get(base+path)).headers()['x-robots-tag'].includes('noindex'), path);
    const alias = await context.request.get(base+'/public/index.php?p=seo-about',{maxRedirects:0});
    assert.equal(alias.status(),301); assert.equal(alias.headers().location,base+'/p/seo-about');
    for (const [from,to] of [['/P/SEO-HOME/','/'],['/P/SEO-ABOUT/','/p/seo-about'],['/SHOP/PRODUCT/CONSULTATION-PACKAGE/','/shop/product/consultation-package']]) {
      const redirect = await context.request.get(base+from,{maxRedirects:0});
      assert.equal(redirect.status(),301); assert.equal(redirect.headers().location,base+to);
      assert.equal((await context.request.get(base+to,{maxRedirects:0})).status(),200,'Redirect chain');
    }
    const noJS = await browser.newContext({javaScriptEnabled:false});
    const crawler = await noJS.newPage();
    await crawler.goto(base+'/shop/product/consultation-package');
    assert(await crawler.getByRole('heading',{name:'Consultation package',exact:true}).count());
    await crawler.goto(base+'/shop');
    assert(await crawler.getByRole('link',{name:'Consultation package',exact:true}).count());
    assert.equal(errors.length,0,errors.join('\n'));
    fs.writeFileSync('tests/seo-results.json',JSON.stringify({date:new Date().toISOString(),urls:urls.length,metrics,accessibility:findings},null,2));
    assert.equal(findings.length,0,JSON.stringify(findings,null,2));
    console.log('PASS drafts, 404s, private routes, redirects, SSR, JavaScript and axe accessibility');
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
