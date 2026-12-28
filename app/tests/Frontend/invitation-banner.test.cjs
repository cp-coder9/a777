'use strict';
// Bug 2 (role@1 run, 28 Dec 2026): invited users had no on-screen way to accept a project invitation.
// Runs the real banner code from shell.js in Chromium with a stub API; no live API is contacted.
const test=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require(process.env.ARCHITEX_PLAYWRIGHT||path.resolve(__dirname,'../../../tools/v1-clone/node_modules/playwright'));
const channel=process.env.ARCHITEX_BROWSER_CHANNEL===undefined?(process.platform==='win32'?'msedge':undefined):(process.env.ARCHITEX_BROWSER_CHANNEL||undefined);
const shell=fs.readFileSync(path.resolve(__dirname,'../../public/assets/js/shell.js'),'utf8');
const start=shell.indexOf('  let invitationBannerBusy'),end=shell.indexOf('  window.ArchitexInvitationBanner');
const source=shell.slice(start,end);
const invite={id:'c1',organisationId:'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',organisationName:'Architect Practice',projectId:'p1',projectName:'Role@1 Test Project 28 Dec',discipline:'engineering',roleLabel:'Structural engineer',inviterEmail:'architect@1.com'};

async function fixture(t,{pending=[invite],failAccept=false}={}){
 const browser=await chromium.launch({headless:true,channel});t.after(()=>browser.close());
 const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));t.after(()=>assert.deepEqual(errors,[]));
 await page.setContent('<header class="topbar"></header><main id="main"></main>');
 await page.evaluate(([src,pending,failAccept])=>{window.calls=[];window.toasts=[];window.reloads=0;window.active=[];
  window.ArchitexApi={setActiveOrganisation(o,p){window.active.push([o,p]);return true;}};
  window.__api={get:async u=>{window.calls.push(['GET',u]);return pending;},post:async u=>{window.calls.push(['POST',u]);if(failAccept)throw new Error('Invitation expired');return {};}};
  window.__reload=()=>{window.reloads++;};
  const escapeHtml=v=>String(v??'').replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));
  window.eval('(function(escapeHtml){const api=window.__api;const showToast=m=>window.toasts.push(m);const location={reload:()=>window.__reload()};'+src+';window.refreshBanner=refreshInvitationBanner;})')(escapeHtml);
 },[source,pending,failAccept]);
 return page;
}

test('banner code is present and mounted from renderAll',()=>{
 assert.ok(start>0&&end>start,'invitation banner code not found in shell.js');
 assert.match(shell,/syncOrganisationSwitcher\(shell\.session\);\n\s*refreshInvitationBanner\(\);/);
});

test('no pending invitations shows nothing',async t=>{
 const page=await fixture(t,{pending:[]});
 await page.evaluate(()=>window.refreshBanner());
 assert.equal(await page.locator('#invitationBanner').count(),0);
});

test('pending invitation shows under the top bar and Accept posts to the accept endpoint',async t=>{
 const page=await fixture(t);
 await page.evaluate(()=>window.refreshBanner());
 const strip=page.locator('#invitationBanner');
 assert.equal(await strip.count(),1);
 assert.equal(await page.evaluate(()=>document.getElementById('main').firstElementChild.id),'invitationBanner');
 assert.match(await strip.textContent(),/architect@1\.com invited you to Role@1 Test Project 28 Dec \(Architect Practice\) as Structural engineer\./);
 await page.click('[data-accept-invitation="c1"]');
 await page.waitForSelector('[data-open-invited-project="c1"]');
 assert.deepEqual(await page.evaluate(()=>window.calls),[['GET','/team-invitations'],['POST','/team-invitations/c1/accept']]);
 assert.deepEqual(await page.evaluate(()=>window.toasts),['Invitation to Role@1 Test Project 28 Dec accepted.']);
 assert.equal(await page.locator('[data-accept-invitation]').count(),0);
});

test('Open project switches to the inviting organisation and project, Dismiss clears the strip',async t=>{
 const page=await fixture(t);
 await page.evaluate(()=>window.refreshBanner());
 await page.click('[data-accept-invitation="c1"]');
 await page.click('[data-open-invited-project="c1"]');
 assert.deepEqual(await page.evaluate(()=>window.active),[['BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB','p1']]);
 assert.equal(await page.evaluate(()=>window.reloads),1);
 await page.click('[data-dismiss-invitation="c1"]');
 assert.equal(await page.locator('#invitationBanner').count(),0);
});

test('a refused accept keeps the invitation and shows the server message',async t=>{
 const page=await fixture(t,{failAccept:true});
 await page.evaluate(()=>window.refreshBanner());
 await page.click('[data-accept-invitation="c1"]');
 await page.waitForFunction(()=>window.toasts.length===1);
 assert.deepEqual(await page.evaluate(()=>window.toasts),['Invitation expired']);
 assert.equal(await page.locator('[data-accept-invitation="c1"]').isEnabled(),true);
});

test('api-client matches the stored organisation regardless of hex case',()=>{
 const client=fs.readFileSync(path.resolve(__dirname,'../../public/assets/js/api-client.js'),'utf8');
 assert.match(client,/String\(m\.organisationId\)\.toUpperCase\(\) === String\(id\)\.toUpperCase\(\)/);
});
