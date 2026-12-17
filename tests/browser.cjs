// Requires Playwright and a disposable installed app. This test creates a page.
const { chromium } = require('playwright');

(async () => {
  const base = process.env.BOOKME_TEST_URL;
  const email = process.env.BOOKME_TEST_EMAIL;
  const password = process.env.BOOKME_TEST_PASSWORD;
  if (!base || !email || !password) throw new Error('Set BOOKME_TEST_URL, BOOKME_TEST_EMAIL and BOOKME_TEST_PASSWORD');
  const browser = await chromium.launch({ headless: true, ...(process.env.BOOKME_BROWSER_CHANNEL ? { channel: process.env.BOOKME_BROWSER_CHANNEL } : {}) });
  try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(base + '/login.php');
    await page.locator('[name=email]').fill(email);
    await page.locator('[name=password]').fill(password);
    await Promise.all([page.waitForURL('**/admin.php'), page.getByRole('button', { name: 'Sign In' }).click()]);
    console.log('PASS browser login');
    await page.goto(base + '/admin.php?view=bookings');
    await page.locator('.fc').waitFor();
    console.log('PASS booking calendar renders');
    await page.goto(base + '/admin.php?view=landing_builder');
    await page.evaluate(() => addBlock('hero'));
    if (!await page.locator('#prop-fields input,#prop-fields textarea').count()) throw new Error('Editor properties missing');
    const slug = 'browser-' + Date.now();
    await page.locator('#page-title').fill('Browser test page ' + slug);
    await page.locator('#page-slug').fill(slug);
    if (!await page.evaluate(() => savePage())) throw new Error('Editor save failed');
    console.log('PASS browser add block, edit properties and save');
    await page.evaluate(() => publishPage());
    await page.goto(base + '/p/' + slug);
    if (!await page.locator('h1').count()) throw new Error('Published hero missing');
    console.log('PASS browser publication');
    await page.goto(base + '/admin.php');
    await Promise.all([page.waitForURL('**/login.php'), page.locator('form[action="/logout.php"] button').click()]);
    await page.goto(base + '/admin.php');
    if (!page.url().includes('/login.php')) throw new Error('Logout left an authenticated session');
    console.log('PASS browser logout revokes session');
    if (errors.length) throw new Error(errors.join('\n'));
    console.log('PASS no browser JavaScript exceptions');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error.stack); process.exitCode = 1; });
