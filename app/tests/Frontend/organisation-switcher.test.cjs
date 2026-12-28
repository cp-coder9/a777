'use strict';
// Bug 1 (role@1 run, 28 Dec 2026): joining another organisation's project took over the user's own workspace.
// The server now lists the user's own organisation first; the shell shows a switcher for every organisation the user
// belongs to, and never moves an owner/admin out of their own organisation on its own.
// Runs the real switcher code from shell.js in Chromium against a fixture top bar; no live API is contacted.
const test=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require(process.env.ARCHITEX_PLAYWRIGHT||path.resolve(__dirname,'../../../tools/v1-clone/node_modules/playwright'));
const channel=process.env.ARCHITEX_BROWSER_CHANNEL===undefined?(process.platform==='win32'?'msedge':undefined):(process.env.ARCHITEX_BROWSER_CHANNEL||undefined);
const shell=fs.readFileSync(path.resolve(__dirname,'../../public/assets/js/shell.js'),'utf8');
const start=shell.indexOf('  function organisationLabel('),end=shell.indexOf('  window.ArchitexOrganisationSwitcher');
const switcherSource=shell.slice(start,end);

const own={organisationId:'a'.repeat(32),role:'owner',profileRole:'engineer',organisationName:'Engineer Own Practice'};
const project={organisationId:'b'.repeat(32),role:'member',organisationName:'Architect Practice'};

async function fixture(t){
 const browser=await chromium.launch({headless:true,channel});t.after(()=>browser.close());
 const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));t.after(()=>assert.deepEqual(errors,[]));
 await page.setContent('<header class="topbar"><div class="crumb"></div><span class="scope-pill" id="scopePill"></span></header>');
 await page.evaluate(src=>{window.reloads=0;window.active=[];window.ArchitexApi={setActiveOrganisation(o,p){window.active.push([o,p]);return true;}};
  window.__reload=()=>{window.reloads++;};
  window.eval('(function(){const location={reload:()=>window.__reload()};'+src+';window.syncSwitcher=syncOrganisationSwitcher;})()');},switcherSource);
 return page;
}

test('switcher source is present in shell.js',()=>{
 assert.ok(start>0&&end>start,'organisation switcher code not found in shell.js');
 assert.match(shell,/syncOrganisationSwitcher\(shell\.session\)/,'renderAll must mount the switcher');
});

test('a user in one organisation gets no switcher',async t=>{
 const page=await fixture(t);
 await page.evaluate(m=>window.syncSwitcher({memberships:[m]}),own);
 assert.equal(await page.locator('#organisationSwitcher').count(),0);
});

test('own organisation plus a project team shows both, own selected, placed before the scope pill',async t=>{
 const page=await fixture(t);
 await page.evaluate(([a,b])=>window.syncSwitcher({memberships:[a,b]}),[own,project]);
 const select=page.locator('#organisationSwitcherSelect');
 assert.equal(await select.inputValue(),own.organisationId);
 assert.deepEqual(await select.locator('option').allTextContents(),['Engineer Own Practice · your organisation','Architect Practice · project team']);
 assert.equal(await page.evaluate(()=>document.getElementById('organisationSwitcher').nextElementSibling.id),'scopePill');
 assert.equal(await select.getAttribute('aria-label'),'Switch organisation');
});

test('choosing the project organisation stores it, clears the project and reloads; choosing the active one does nothing',async t=>{
 const page=await fixture(t);
 await page.evaluate(([a,b])=>window.syncSwitcher({memberships:[a,b]}),[own,project]);
 await page.selectOption('#organisationSwitcherSelect',own.organisationId);
 assert.equal(await page.evaluate(()=>window.reloads),0);
 await page.selectOption('#organisationSwitcherSelect',project.organisationId);
 assert.deepEqual(await page.evaluate(()=>window.active),[[project.organisationId,null]]);
 assert.equal(await page.evaluate(()=>window.reloads),1);
});

test('re-rendering keeps one switcher and follows the active organisation',async t=>{
 const page=await fixture(t);
 await page.evaluate(([a,b])=>{window.syncSwitcher({memberships:[a,b]});window.syncSwitcher({memberships:[b,a]});},[own,project]);
 assert.equal(await page.locator('#organisationSwitcher').count(),1);
 assert.equal(await page.locator('#organisationSwitcherSelect').inputValue(),project.organisationId);
});

test('an organisation owner is never auto-moved into a project organisation',()=>{
 assert.match(shell,/const ownsAnOrganisation = \(session\.memberships \|\| \[\]\)\.some\(item => \['owner','admin'\]\.includes\(item\?\.role\)\);/);
 assert.match(shell,/!projects\.length && sharedProjects\.length && !ownsAnOrganisation && !localStorage\.getItem\('architex\.activeOrganisationId'\)/);
});
