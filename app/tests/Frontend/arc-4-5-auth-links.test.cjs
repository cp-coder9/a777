'use strict';
// ARC-4 / ARC-5: behaviour of the email links (verify, reset), resend, recovery and the post-sign-in destination.
// Runs the real public-access.js in Chromium against a fixture transport; no live API is contacted.
// ARCHITEX_PLAYWRIGHT / ARCHITEX_BROWSER_CHANNEL override the default Windows workstation paths.
const test=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require(process.env.ARCHITEX_PLAYWRIGHT||require('node:path').resolve(__dirname,'../../../tools/v1-clone/node_modules/playwright'));
const channel=process.env.ARCHITEX_BROWSER_CHANNEL===undefined?(process.platform==='win32'?'msedge':undefined):(process.env.ARCHITEX_BROWSER_CHANNEL||undefined);
const pub=path.resolve(__dirname,'../../public');
const shellHtml='<html data-access-state="checking-session"><head></head><body><section id="publicAccess" class="public-access"><div id="publicAuthMount" class="public-auth-mount" hidden></div></section><div id="app" inert></div></body></html>';

async function fixture(t,url,responses={}){
 const browser=await chromium.launch({headless:true,channel});t.after(()=>browser.close());
 const page=await browser.newPage({reducedMotion:'reduce'});page.setDefaultTimeout(10000);
 const errors=[];page.on('pageerror',error=>errors.push(error.message));t.after(()=>assert.deepEqual(errors,[]));
 await page.route('http://access-fixture.test/**',route=>route.fulfill({body:shellHtml,contentType:'text/html'}));
 await page.goto(url);
 await page.evaluate(responses=>{
  window.posts=[];
  window.ArchitexApi={ApiClient:class{
   setCsrf(token){window.csrf=token||null;}
   get(){return Promise.reject(new Error('Fixture: legal notice service not connected'));}
   async post(url,payload){window.posts.push({url,payload});window.postCsrf=(window.postCsrf||[]).concat([window.csrf??null]);const r=responses[url];if(r&&r.error){const e=new Error(r.error);e.status=r.status||400;throw e;}return r||{};}
  }};
 },responses);
 await page.addScriptTag({content:fs.readFileSync(path.join(pub,'assets/js/public-access.js'),'utf8')});
 return page;
}
const status=page=>page.locator('#v8AuthenticationStatus').textContent();

test('verification link activates the account, strips the token and offers sign-in',async t=>{
 const page=await fixture(t,'http://access-fixture.test/app?verify=fixture-verify-token-0001',{'/registrations/verify-email':{id:'a'.repeat(32)}});
 assert.equal(await page.evaluate(()=>window.ArchitexPublicAccess.handleSignedOut()),'verify');
 assert.deepEqual(await page.evaluate(()=>window.posts),[{url:'/registrations/verify-email',payload:{token:'fixture-verify-token-0001'}}]);
 assert.equal(new URL(page.url()).search,'');
 assert.match(await status(page),/Email verified/);
 assert.equal(await page.locator('input[name=password]').getAttribute('autocomplete'),'current-password');
});

test('an expired verification link explains itself and resend posts the typed email',async t=>{
 const page=await fixture(t,'http://access-fixture.test/app?verify=expired-token-value-000',{'/registrations/verify-email':{error:'Verification link is invalid or expired.'},'/registrations/resend-verification':{status:'accepted'}});
 await page.evaluate(()=>window.ArchitexPublicAccess.handleSignedOut());
 assert.match(await status(page),/invalid or expired.*request a new verification email/);
 await page.locator('[data-resend-verification]').click();
 assert.match(await status(page),/Enter your email address/);
 await page.locator('input[name=email]').fill('owner@example.test');
 await page.locator('[data-resend-verification]').click();
 await page.waitForFunction(()=>window.posts.length===2);
 assert.deepEqual(await page.evaluate(()=>window.posts[1]),{url:'/registrations/resend-verification',payload:{email:'owner@example.test'}});
 assert.match(await status(page),/new link is on its way/);
});

test('reset link sets a new password through the API and returns to sign-in',async t=>{
 const page=await fixture(t,'http://access-fixture.test/app?reset=fixture-reset-token-000000000001',{'/password-resets/complete':{status:'completed'}});
 assert.equal(await page.evaluate(()=>window.ArchitexPublicAccess.handleSignedOut()),'reset');
 assert.equal(new URL(page.url()).search,'');
 await page.waitForFunction(()=>document.querySelector('.is-auth-ready'));
 await page.locator('input[name=password]').fill('new-password-123456');
 await page.locator('input[name=passwordConfirm]').fill('different-password-1');
 await page.locator('.v8-enter-button').click();
 assert.match(await status(page),/do not match/);
 assert.equal(await page.evaluate(()=>window.posts.length),0);
 await page.locator('input[name=passwordConfirm]').fill('new-password-123456');
 await page.locator('.v8-enter-button').click();
 await page.waitForFunction(()=>window.posts.length===1);
 assert.deepEqual(await page.evaluate(()=>window.posts[0]),{url:'/password-resets/complete',payload:{token:'fixture-reset-token-000000000001',password:'new-password-123456'}});
 assert.match(await status(page),/Password changed/);
});

test('signed-in browser: reset link still opens the new-password form and sends the session CSRF token',async t=>{
 const page=await fixture(t,'http://access-fixture.test/app?reset=fixture-reset-token-000000000002',{'/password-resets/complete':{status:'completed'}});
 assert.equal(await page.evaluate(()=>window.ArchitexPublicAccess.hasEmailLink()),true);
 assert.equal(await page.evaluate(()=>window.ArchitexPublicAccess.handleEmailLink('session-csrf-token')),'reset');
 assert.equal(new URL(page.url()).search,'');
 await page.waitForFunction(()=>document.querySelector('.is-auth-ready'));
 await page.locator('input[name=password]').fill('new-password-123456');
 await page.locator('input[name=passwordConfirm]').fill('new-password-123456');
 await page.locator('.v8-enter-button').click();
 await page.waitForFunction(()=>window.posts.length===1);
 assert.deepEqual(await page.evaluate(()=>window.posts[0]),{url:'/password-resets/complete',payload:{token:'fixture-reset-token-000000000002',password:'new-password-123456'}});
 assert.deepEqual(await page.evaluate(()=>window.postCsrf),['session-csrf-token']);
 assert.match(await status(page),/Password changed/);
});

test('signed-in browser: verification link for another account is still processed with the session CSRF token',async t=>{
 const page=await fixture(t,'http://access-fixture.test/app?verify=fixture-verify-token-0002',{'/registrations/verify-email':{id:'b'.repeat(32)}});
 assert.equal(await page.evaluate(()=>window.ArchitexPublicAccess.handleEmailLink('session-csrf-token')),'verify');
 assert.deepEqual(await page.evaluate(()=>window.posts),[{url:'/registrations/verify-email',payload:{token:'fixture-verify-token-0002'}}]);
 assert.deepEqual(await page.evaluate(()=>window.postCsrf),['session-csrf-token']);
 assert.match(await status(page),/Email verified/);
});

test('no email link: handleEmailLink leaves the session flow alone',async t=>{
 const page=await fixture(t,'http://access-fixture.test/app?next=%2Fv1');
 assert.equal(await page.evaluate(()=>window.ArchitexPublicAccess.hasEmailLink()),false);
 assert.equal(await page.evaluate(()=>window.ArchitexPublicAccess.handleEmailLink('session-csrf-token')),null);
 assert.equal(await page.evaluate(()=>window.posts.length),0);
 assert.equal(new URL(page.url()).search,'?next=%2Fv1');
});

test('signed-out verification link sends no CSRF token',async t=>{
 const page=await fixture(t,'http://access-fixture.test/app?verify=fixture-verify-token-0003',{'/registrations/verify-email':{id:'c'.repeat(32)}});
 assert.equal(await page.evaluate(()=>window.ArchitexPublicAccess.handleSignedOut()),'verify');
 assert.deepEqual(await page.evaluate(()=>window.postCsrf),[null]);
});

test('recover access requests a reset email without revealing whether the account exists',async t=>{
 const page=await fixture(t,'http://access-fixture.test/app',{'/password-resets':{status:'accepted'}});
 assert.equal(await page.evaluate(()=>window.ArchitexPublicAccess.handleSignedOut()),'landing');
 await page.evaluate(()=>window.ArchitexPublicAccess.showAuth('signin'));
 await page.waitForFunction(()=>document.querySelector('.is-auth-ready'));
 await page.locator('[data-auth-mode=recover]').click();
 await page.locator('input[name=email]').fill('owner@example.test');
 await page.locator('.v8-enter-button').click();
 await page.waitForFunction(()=>window.posts.length===1);
 assert.deepEqual(await page.evaluate(()=>window.posts[0]),{url:'/password-resets',payload:{email:'owner@example.test'}});
 assert.match(await status(page),/If that email has an active account/);
});

for(const [start,expected] of [['http://access-fixture.test/app','/'],['http://access-fixture.test/app?next=%2Fv1','/v1'],['http://access-fixture.test/app?next=https%3A%2F%2Fevil.example','/'],['http://access-fixture.test/app?next=%2F%2Fevil.example','/']]){
 test(`sign-in from ${new URL(start).search||'/app'} lands on ${expected}`,async t=>{
  const page=await fixture(t,start,{'/sessions':{csrfToken:'x'}});
  await page.evaluate(()=>window.ArchitexPublicAccess.showAuth('signin'));
  await page.waitForFunction(()=>document.querySelector('.is-auth-ready'));
  await page.locator('input[name=email]').fill('owner@example.test');
  await page.locator('input[name=password]').fill('fixture-password');
  await Promise.all([page.waitForURL(url=>new URL(url).pathname===expected&&new URL(url).host==='access-fixture.test'),page.locator('.v8-enter-button').click()]);
  assert.equal(new URL(page.url()).pathname,expected);
 });
}
