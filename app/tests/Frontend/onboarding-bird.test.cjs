'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const bird = require(path.join(root, 'public/assets/js/onboarding-bird.js'));

const SIGNUP_ROLES = ['architect', 'bep', 'client', 'contractor', 'cpm', 'developer', 'energy_professional', 'engineer', 'fire_engineer', 'firm_admin', 'freelancer', 'health_safety', 'land_surveyor', 'organisation_admin', 'quantity_surveyor', 'site_manager', 'subcontractor', 'supplier', 'town_planner'];

test('every sign-up role has its own tour with at least three stages that each point at one tool or workspace', () => {
  for (const role of SIGNUP_ROLES) {
    const tour = bird.tourFor(role, []);
    assert.ok(tour.stages.length >= 3, role + ' has ' + tour.stages.length + ' stages');
    for (const stage of tour.stages) {
      assert.ok(!!stage.tool !== !!stage.ws, role + ' stage must name exactly one target');
      assert.ok(stage.title && stage.hint, role + ' stage needs a title and a hint');
    }
  }
  assert.equal(bird.tourFor('admin', []).label, 'Organisation Admin');
});

test('an unknown role falls back to its first three toolbox tools', () => {
  const tour = bird.tourFor('mystery_role', ['a_tool', 'b_tool', 'c_tool', 'd_tool']);
  assert.deepEqual(tour.stages.map(s => s.tool), ['a_tool', 'b_tool', 'c_tool']);
  assert.equal(tour.label, 'Mystery Role');
});

test('hints unlock in order: project dropdown, project form, then each stage, then done', () => {
  const ctx = { total: 3 };
  let s = bird.freshState();
  assert.equal(s.phase, 'project');
  s = bird.reduce(s, { type: 'stage-opened' }, ctx);
  assert.equal(s.phase, 'project', 'a stage cannot be completed before a project exists');
  s = bird.reduce(s, { type: 'dialog-opened', count: 0, selected: null }, ctx);
  assert.equal(s.phase, 'dialog');
  s = bird.reduce(s, { type: 'dialog-closed', count: 0, selected: null }, ctx);
  assert.equal(s.phase, 'project', 'cancelling the form goes back to the dropdown hint');
  s = bird.reduce(s, { type: 'dialog-opened', count: 0, selected: null }, ctx);
  s = bird.reduce(s, { type: 'dialog-closed', count: 1, selected: 'p1', at: 't0' }, ctx);
  assert.equal(s.phase, 'stage');
  assert.equal(s.stage, 0);
  s = bird.reduce(s, { type: 'stage-opened', at: 't1' }, ctx);
  assert.equal(s.stage, 1);
  assert.equal(s.firstToolAt, 't1');
  s = bird.reduce(s, { type: 'stage-skipped' }, ctx);
  s = bird.reduce(s, { type: 'stage-opened', at: 't3' }, ctx);
  assert.equal(s.phase, 'done');
  assert.equal(s.completedAt, 't3');
  assert.equal(s.firstToolAt, 't1');
});

test('choosing an existing project also unlocks the stages', () => {
  const s = bird.reduce(bird.freshState(), { type: 'project-selected', selected: 'p9' }, { total: 2 });
  assert.equal(s.phase, 'stage');
});

test('skip, finish and restart', () => {
  let s = bird.reduce(bird.freshState(), { type: 'dismiss' }, { total: 2 });
  assert.equal(bird.isActive(s), false);
  s = bird.reduce(s, { type: 'restart' }, { total: 2 });
  assert.equal(bird.isActive(s), true);
  assert.equal(s.phase, 'project');
  s = bird.reduce(s, { type: 'close' }, { total: 2 });
  assert.equal(bird.isActive(s), false);
});

test('the guide uses the Architex logo bird and is loaded on the shell and the toolbox pages', () => {
  const src = fs.readFileSync(path.join(root, 'public/assets/js/onboarding-bird.js'), 'utf8');
  assert.match(src, /\/assets\/img\/onboarding-bird\.png/);
  assert.ok(fs.existsSync(path.join(root, 'public/assets/img/onboarding-bird.png')));
  assert.match(src, /pointer-events:none/, 'the overlay must not block clicks');
  assert.match(src, /prefers-reduced-motion/);
  for (const file of ['views/v1-clone.php', 'public/app.php']) {
    assert.match(fs.readFileSync(path.join(root, file), 'utf8'), /onboarding-bird\.js/, file);
  }
});

test('a server refusal to create a project is remembered and sends the guide back to picking a project', () => {
  const ctx = { total: 3 };
  let s = bird.freshState();
  s = bird.reduce(s, { type: 'dialog-opened', count: 1, selected: 'p1' }, ctx);
  assert.equal(s.phase, 'dialog');
  s = bird.reduce(s, { type: 'create-refused', code: 'project_team_guest_cannot_create_projects' }, ctx);
  assert.equal(s.phase, 'project');
  assert.equal(s.createRefused, true);
  assert.equal(s.refusedCode, 'project_team_guest_cannot_create_projects');
  s = bird.reduce(s, { type: 'project-selected', selected: 'p1' }, ctx);
  assert.equal(s.phase, 'stage', 'picking the invited project carries the tour on');
  const src = fs.readFileSync(path.join(root, 'public/assets/js/onboarding-bird.js'), 'utf8');
  assert.match(src, /cannot create projects/i, 'the guide reads the server refusal from the project form');
  assert.match(src, /Only the organisation\\'s own staff can start new projects here/);
});

test('on a tool page the bird hands the user on to the next step after the tool is run, instead of vanishing', () => {
  const base = { tool: 'technical_brief', title: 'Run a technical brief', nextTitle: 'Check fire compliance', role: 'Architect', step: 3, total: 6, last: false, at: Date.now() };
  assert.equal(bird.toolboxMode(base), 'run');
  assert.equal(bird.toolboxMode(Object.assign({}, base, { submittedAt: Date.now() })), 'next', 'a run tool offers the next step');
  assert.equal(bird.toolboxMode(Object.assign({}, base, { quiet: true })), 'quiet', 'Got it parks the bird in the corner, it does not end the tour');
  assert.equal(bird.toolboxMode(Object.assign({}, base, { quiet: true, submittedAt: Date.now() })), 'quiet');
  const view = bird.toolboxNextView(base);
  assert.match(view.title, /Next: Check fire compliance/);
  assert.match(view.text, /step 4 of 6/);
  assert.equal(view.button, 'Next step');
  const last = bird.toolboxNextView(Object.assign({}, base, { step: 6, last: true }));
  assert.equal(last.button, 'Finish');
  const src = fs.readFileSync(path.join(root, 'public/assets/js/onboarding-bird.js'), 'utf8');
  assert.doesNotMatch(src, /addEventListener\('submit', \(\) => writeJSON\(PENDING_KEY, null\)/, 'running the tool must not end the walkthrough');
  assert.match(src, /nextTitle: tour\.stages\[index \+ 1\]/);
  assert.match(src, /scope\.querySelectorAll\('form'\)\.forEach/, 'every form on the tool page counts as running it, not only the first');
});
