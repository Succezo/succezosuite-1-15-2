const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const { randomBytes } = require('node:crypto');
const { spawnSync } = require('node:child_process');
const path = require('node:path');
const base = process.env.BOOKME_TEST_URL;
assert(['127.0.0.1','localhost','::1'].includes(new URL(base).hostname));
const owner = 'auth-test-' + randomBytes(8).toString('hex');
const password = 'Chat-browser-only-941832!';
function fixture(script, action, values={}) {
  const result = spawnSync(process.env.BOOKME_PHP_BINARY || 'php',[path.join(__dirname,script),action],{
    input:JSON.stringify({id:owner,password,...values}),encoding:'utf8',env:process.env
  });
  assert.equal(result.status,0,result.stderr || result.stdout);
}
(async()=>{
  let browser;
  try {
    fixture('auth-fixtures.php','setup',{role:'admin'});
    fixture('chat-fixtures.php','setup');
    browser=await chromium.launch({headless:true,...(process.env.BOOKME_BROWSER_CHANNEL ? {channel:process.env.BOOKME_BROWSER_CHANNEL} : {})});
    const first=await browser.newContext(), second=await browser.newContext(), operator=await browser.newContext();
    const visitor=await first.newPage(), stranger=await second.newPage(), staff=await operator.newPage();
    const errors=[];
    for (const page of [visitor,stranger,staff]) page.on('pageerror',e=>errors.push(e.message));
    const chatUrl=base+'/public/chat.php?page='+owner+'-page';
    await visitor.goto(chatUrl);
    await visitor.locator('[name=name]').fill('Private browser visitor');
    await visitor.locator('[name=message]').fill('Private browser question');
    await Promise.all([visitor.waitForNavigation(),visitor.getByRole('button',{name:'Send',exact:true}).click()]);
    await visitor.getByText('Private browser question',{exact:true}).waitFor();
    console.log('PASS browser visitor submits and reads a persisted chat message');
    await stranger.goto(chatUrl);
    assert(!await stranger.getByText('Private browser question',{exact:true}).count());
    console.log('PASS separate browser context cannot see another visitor history');
    await staff.goto(base+'/login.php');
    await staff.locator('[name=email]').fill(owner+'@example.test');
    await staff.locator('[name=password]').fill(password);
    await Promise.all([staff.waitForURL('**/admin.php'),staff.getByRole('button',{name:'Sign In'}).click()]);
    const response=await operator.request.get(base+'/api/chat.php?action=sessions');
    assert.equal(response.status(),200);
    const sessions=(await response.json()).sessions;
    const session=sessions.find(s=>s.visitor_name==='Private browser visitor');
    assert(session);
    await staff.goto(base+'/admin.php?view=chat_wizard&session='+session.id);
    await staff.locator('#operator-reply').fill('Actual browser operator response');
    await Promise.all([staff.waitForNavigation(),staff.getByRole('button',{name:'Send reply',exact:true}).click()]);
    await staff.getByText('Reply sent.',{exact:true}).waitFor();
    await visitor.getByText('Actual browser operator response',{exact:true}).waitFor({timeout:10000});
    console.log('PASS operator replies through the real form and visitor receives the response');
    await stranger.reload();
    assert(!await stranger.getByText('Actual browser operator response',{exact:true}).count());
    await visitor.goto(base+'/page/'+owner+'-page');
    await visitor.locator('#chat-btn').click();
    await visitor.getByText('Actual browser operator response',{exact:true}).waitFor();
    await visitor.locator('#chat-input').fill('Embedded widget question');
    await visitor.locator('.chat-input button').click();
    await visitor.getByText('Embedded widget question',{exact:true}).waitFor();
    console.log('PASS embedded page chat restores its visitor history and sends real messages');
    await visitor.route('**/api/chat.php',route=>route.request().method()==='POST' ? route.fulfill({status:503,contentType:'application/json',body:JSON.stringify({error:'Chat is temporarily unavailable'})}) : route.continue());
    await visitor.locator('#chat-input').fill('Unsent widget question');
    await visitor.locator('.chat-input button').click();
    await visitor.getByRole('alert').filter({hasText:'Chat is temporarily unavailable'}).waitFor();
    assert.equal(await visitor.locator('#chat-input').inputValue(),'Unsent widget question');
    assert(!await visitor.locator('.chat-message').getByText('Unsent widget question',{exact:true}).count());
    console.log('PASS failed widget delivery keeps the message and displays an error');
    assert.equal(errors.length,0,errors.join('\n'));
    console.log('PASS reply isolation and no browser JavaScript exceptions');
  } finally {
    if (browser) await browser.close();
    fixture('chat-fixtures.php','cleanup');
    fixture('auth-fixtures.php','cleanup');
  }
})().catch(e=>{console.error(e.stack);process.exitCode=1;});
