/* Architex onboarding walkthrough: the Architex logo bird guides each role through
 * creating a project and every stage of that role's workflow. Progress is stored per
 * user in localStorage. The overlay never blocks clicks on the element it points at. */
(function (global) {
  'use strict';

  const VERSION = 1;
  const KEY_PREFIX = 'architex.onboarding.v' + VERSION + '.';
  const PENDING_KEY = KEY_PREFIX + 'pending';
  const PENDING_MAX_AGE_MS = 3 * 60 * 60 * 1000;
  const BIRD_SRC = '/assets/img/onboarding-bird.png';

  // Each stage points at a toolbox tool (tool) or a dashboard workspace (ws) that the role has.
  const ROLE_TOURS = {
    architect: { label: 'Architect', stages: [
      { tool: 'technical_brief', title: 'Take the client brief', hint: 'Start with the Technical brief. It records scope, deliverables, assumptions and exclusions for sign-off.' },
      { tool: 'professional_fee_calculator', title: 'Issue your fee proposal', hint: 'The Professional fee calculator works out the fee, discount, disbursements, statutory fees and VAT.' },
      { tool: 'sans_forms_checklist_builder', title: 'Check SANS 10400 compliance', hint: 'The SANS forms checklist lists the forms and evidence your submission needs.' },
      { tool: 'sa_council_drawing_compliance_navigator', title: 'Submit to council', hint: 'The council navigator checks your drawing register and cross-references before submission.' },
      { tool: 'rfi_response', title: 'Answer RFIs and issue instructions', hint: 'Answer site questions with the RFI response tool, tied to the RFI number.' },
      { tool: 'snag_creator', title: 'Close out snags', hint: 'Log snags at handover and keep the full snag list in one place.' }
    ] },
    bep: { label: 'Built Environment Professional', stages: [
      { tool: 'professional_fee_calculator', title: 'Accept your appointment', hint: 'Price the appointment with the Professional fee calculator.' },
      { tool: 'drawing_compliance_precheck', title: 'Run compliance checks', hint: 'The Drawing pre-check gives findings sheet by sheet for a drawing set.' },
      { tool: 'technical_brief', title: 'Coordinate specifications', hint: 'Capture scope and deliverables in the Technical brief.' },
      { tool: 'rfi_response', title: 'Respond to RFIs', hint: 'Answer RFIs against their RFI number with the RFI response tool.' }
    ] },
    client: { label: 'Client', stages: [
      { tool: 'brief_wizard', title: 'Write your brief', hint: 'The Brief wizard walks you through what you want built.' },
      { tool: 'proposal_comparison', title: 'Compare fee proposals', hint: 'Put proposals side by side and see which is cheaper and by how much.' },
      { tool: 'progress_viewer', title: 'Approve stage decisions', hint: 'The Progress viewer shows where your project is before you approve a stage.' },
      { tool: 'payment_dashboard', title: 'Release payments', hint: 'Track what is due and what has been paid on the Payment dashboard.' },
      { tool: 'snag_creator', title: 'Sign off snags at handover', hint: 'Log anything that is not finished and track it to sign-off.' }
    ] },
    contractor: { label: 'Contractor', stages: [
      { tool: 'tender_rate_build_up_calculator', title: 'Price the tender', hint: 'Build up rates from costs plus overheads, profit and risk.' },
      { tool: 'site_diary_entry', title: 'Run the site diary', hint: 'Record each day on site: weather, labour, plant and events.' },
      { tool: 'rfi_generator', title: 'Raise RFIs', hint: 'Raise an RFI and see how many days are left for a response.' },
      { tool: 'payment_claim_builder', title: 'Claim payment', hint: 'Build your payment claim with retention worked out for you.' },
      { tool: 'warranty_upload', title: 'Hand over warranties', hint: 'Upload warranties at handover so the client has them on record.' }
    ] },
    cpm: { label: 'Construction Project Manager', stages: [
      { ws: 'contract_admin', title: 'Set programme and contract', hint: 'Contract administration holds the programme and contract terms.' },
      { ws: 'meetings', title: 'Chair site meetings', hint: 'Run site meetings and keep minutes and actions in Architex Meetings.' },
      { tool: 'rfi_generator', title: 'Track RFIs and NCRs', hint: 'Raise and track RFIs with response deadlines.' },
      { ws: 'valuations', title: 'Recommend valuations', hint: 'Review work done and recommend valuations for payment.' },
      { tool: 'snag_creator', title: 'Run practical completion', hint: 'Log snags and track them to practical completion.' }
    ] },
    developer: { label: 'Developer', stages: [
      { tool: 'soft_cost_estimator', title: 'Test viability and soft costs', hint: 'The Soft cost estimator adds up professional fees and other soft costs.' },
      { tool: 'proposal_comparison', title: 'Appoint professionals', hint: 'Compare professional proposals before you appoint.' },
      { ws: 'municipal_tracker', title: 'Track municipal approval', hint: 'Follow your submission through council on the municipal tracker.' },
      { tool: 'payment_dashboard', title: 'Approve valuations and payments', hint: 'See what is due and approve payments on the Payment dashboard.' },
      { ws: 'fm_bridge', title: 'Hand over to facilities', hint: 'Pass the finished building over to facilities management.' }
    ] },
    energy_professional: { label: 'Energy Professional', stages: [
      { tool: 'fenestration_xa_calculator', title: 'Run fenestration checks', hint: 'Check glazing for SANS 10400-XA with the fenestration tool.' },
      { tool: 'r_value_thermal_calculator', title: 'Run R-value checks', hint: 'Add wall and roof layers and get total R against the zone minimum.' },
      { tool: 'sans_forms_checklist_builder', title: 'Complete XA forms', hint: 'Get the forms you need and an evidence checklist.' },
      { ws: 'compliance_hub', title: 'Sign off energy compliance', hint: 'Bring your checks together in the Compliance hub for sign-off.' }
    ] },
    engineer: { label: 'Engineer', stages: [
      { tool: 'beam_quick_check', title: 'Run design calculations', hint: 'The Beam quick check gives moment, bending stress and deflection.' },
      { ws: 'itp', title: 'Set inspection and test plans', hint: 'Set hold and witness points in Inspection Test Plans.' },
      { ws: 'ncr_manager', title: 'Inspect and raise NCRs', hint: 'Raise and close non-conformances in the NCR manager.' },
      { tool: 'rfi_response', title: 'Answer RFIs', hint: 'Answer site questions against their RFI number.' }
    ] },
    fire_engineer: { label: 'Fire Engineer', stages: [
      { ws: 'compliance_hub', title: 'Prepare rational fire design', hint: 'Keep your rational design and compliance evidence in the Compliance hub.' },
      { tool: 'drawing_compliance_precheck', title: 'Check drawings for SANS 10400-T', hint: 'Run the Drawing pre-check across the drawing set.' },
      { ws: 'itp', title: 'Inspect installations', hint: 'Plan and record inspections in Inspection Test Plans.' },
      { tool: 'rfi_response', title: 'Answer RFIs', hint: 'Answer fire-related RFIs against their RFI number.' }
    ] },
    firm_admin: { label: 'Firm Admin', stages: [
      { ws: 'team_workspace', title: 'Manage the team and invitations', hint: 'Invite people and manage your team in the Team workspace.' },
      { tool: 'professional_fee_calculator', title: 'Issue fee proposals', hint: 'Work out fees with the Professional fee calculator.' },
      { tool: 'payment_dashboard', title: 'Track payments', hint: 'See what has been invoiced and paid on the Payment dashboard.' },
      { tool: 'audit_trail_viewer', title: 'Review the firm audit trail', hint: 'The Audit trail viewer shows who did what and when.' }
    ] },
    freelancer: { label: 'Freelancer', stages: [
      { tool: 'cad_upload_check', title: 'Check CAD files', hint: 'Upload a CAD file and check it before you hand it over.' },
      { tool: 'freelancer_timesheet', title: 'Log your time', hint: 'Log hours against your engagement on the Freelancer timesheet.' },
      { tool: 'deliverable_submission', title: 'Submit deliverables', hint: 'Submit finished work for review.' },
      { tool: 'payment_claim_builder', title: 'Claim payment', hint: 'Build a payment claim for the work you delivered.' }
    ] },
    health_safety: { label: 'Health & Safety Officer', stages: [
      { ws: 'contractor_compliance', title: 'Approve safety files', hint: 'Review contractor safety files in Contractor compliance.' },
      { ws: 'safety', title: 'Issue work permits', hint: 'Issue and track permits in Health & Safety.' },
      { tool: 'plant_register', title: 'Inspect plant', hint: 'Keep plant on the Plant register with its inspections.' },
      { ws: 'ncr_manager', title: 'Raise safety NCRs', hint: 'Raise safety non-conformances in the NCR manager.' }
    ] },
    land_surveyor: { label: 'Land Surveyor', stages: [
      { tool: 'professional_fee_calculator', title: 'Accept the survey job', hint: 'Price the survey with the Professional fee calculator.' },
      { ws: 'survey_geomatics', title: 'Capture and issue survey data', hint: 'Capture and issue survey data in Survey & Geomatics.' },
      { ws: 'issues_rfis', title: 'Answer setting-out RFIs', hint: 'Answer setting-out questions in Issues & RFIs.' }
    ] },
    organisation_admin: { label: 'Organisation Admin', stages: [
      { ws: 'team_workspace', title: 'Manage members and roles', hint: 'Add people and set their roles in the Team workspace.' },
      { ws: 'approvals_queue', title: 'Clear the approvals queue', hint: 'Approve or decline what is waiting on you.' },
      { ws: 'insurance_register', title: 'Keep insurance current', hint: 'Track policies and expiry dates on the Insurance register.' },
      { tool: 'audit_trail_viewer', title: 'Review the audit trail', hint: 'The Audit trail viewer shows who did what and when.' }
    ] },
    quantity_surveyor: { label: 'Quantity Surveyor', stages: [
      { tool: 'boq_takeoff', title: 'Build the BOQ', hint: 'Take off quantities and build the bill of quantities.' },
      { ws: 'rfq_marketplace', title: 'Run tenders and RFQs', hint: 'Send RFQs and collect quotes in the RFQ marketplace.' },
      { ws: 'valuations', title: 'Value work done', hint: 'Value work done on site for each payment cycle.' },
      { tool: 'payment_dashboard', title: 'Certify payments', hint: 'Track certified and paid amounts on the Payment dashboard.' },
      { ws: 'dispute_resolution', title: 'Manage variations and disputes', hint: 'Keep variations and disputes on record in Dispute resolution.' }
    ] },
    site_manager: { label: 'Site Manager', stages: [
      { tool: 'site_diary_entry', title: 'Open the site diary', hint: 'Record the day on site: weather, labour, plant and events.' },
      { tool: 'workforce_timesheet', title: 'Record labour and plant', hint: 'Log hours and overtime on the Workforce timesheet.' },
      { ws: 'itp', title: 'Book inspections', hint: 'Book hold and witness points in Inspection Test Plans.' },
      { tool: 'rfi_generator', title: 'Raise RFIs', hint: 'Raise an RFI and track the days left for a response.' },
      { tool: 'snag_creator', title: 'Log snags', hint: 'Log snags and keep the full snag list up to date.' }
    ] },
    subcontractor: { label: 'Subcontractor', stages: [
      { tool: 'package_scope_viewer', title: 'Confirm package scope', hint: 'Check exactly what your package covers.' },
      { tool: 'shop_drawing_submission', title: 'Submit shop drawings', hint: 'Submit shop drawings for review.' },
      { ws: 'itp', title: 'Work safely to the ITP', hint: 'Follow the hold and witness points in Inspection Test Plans.' },
      { tool: 'snag_evidence_upload', title: 'Clear snags', hint: 'Upload evidence that a snag is fixed.' },
      { tool: 'payment_claim_builder', title: 'Claim payment', hint: 'Build your payment claim with retention worked out.' }
    ] },
    supplier: { label: 'Supplier', stages: [
      { tool: 'catalogue_manager', title: 'Keep your catalogue current', hint: 'Add and update products and prices in the Catalogue manager.' },
      { tool: 'quote_response', title: 'Respond to RFQs', hint: 'Answer RFQs with your quote, VAT worked out.' },
      { tool: 'delivery_note', title: 'Deliver with delivery notes', hint: 'Issue a delivery note with every delivery.' },
      { tool: 'warranty_upload', title: 'Upload warranties', hint: 'Upload product warranties for the client.' }
    ] },
    town_planner: { label: 'Town Planner', stages: [
      { ws: 'planning', title: 'Check zoning and title conditions', hint: 'Start in the Town Planning tracker with zoning and title conditions.' },
      { ws: 'municipal', title: 'Prepare the land-use application', hint: 'Prepare the application in Municipal approval readiness.' },
      { ws: 'environmental_heritage', title: 'Run environmental and heritage screening', hint: 'Screen the site in Environmental & Heritage.' },
      { ws: 'municipal_tracker', title: 'Track the municipal decision', hint: 'Follow the decision on the municipal tracker.' }
    ] }
  };
  ROLE_TOURS.admin = ROLE_TOURS.organisation_admin;

  function roleLabel(role) {
    if (ROLE_TOURS[role]) return ROLE_TOURS[role].label;
    return String(role || 'Member').replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
  }

  // Stages for a role. A role without a written tour gets its first three toolbox tools.
  function tourFor(role, toolboxIds) {
    const known = ROLE_TOURS[role];
    if (known) return { role, label: known.label, stages: known.stages.slice() };
    const ids = Array.isArray(toolboxIds) ? toolboxIds.slice(0, 3) : [];
    return { role, label: roleLabel(role), stages: ids.map(id => ({ tool: id, title: 'Open ' + id.replace(/_/g, ' '), hint: 'This tool is on your toolbox for your role.' })) };
  }

  function freshState() { return { v: VERSION, phase: 'project', stage: 0, dismissed: false, completedAt: null, closed: false, firstToolAt: null }; }

  // Pure transition function, so progression is testable without a browser.
  function reduce(state, event, ctx) {
    const s = Object.assign(freshState(), state || {});
    const total = (ctx && ctx.total) || 0;
    switch (event.type) {
      case 'dialog-opened':
        if (s.phase === 'project') { s.phase = 'dialog'; s.baseCount = event.count; s.baseSelected = event.selected || null; }
        return s;
      case 'dialog-closed':
        if (s.phase !== 'dialog') return s;
        if (event.count > (s.baseCount || 0) || (event.selected && event.selected !== s.baseSelected)) { s.phase = total ? 'stage' : 'done'; s.stage = 0; s.projectCreatedAt = event.at || null; }
        else s.phase = 'project';
        return s;
      case 'project-selected':
        if ((s.phase === 'project' || s.phase === 'dialog') && event.selected) { s.phase = total ? 'stage' : 'done'; s.stage = 0; }
        return s;
      case 'stage-opened':
      case 'stage-skipped':
        if (s.phase !== 'stage') return s;
        if (event.type === 'stage-opened' && !s.firstToolAt) s.firstToolAt = event.at || null;
        s.stage += 1;
        if (s.stage >= total) { s.phase = 'done'; s.completedAt = event.at || null; }
        return s;
      case 'create-refused':
        // The server will not let this user create projects in the active organisation (for example a
        // project team member from another organisation). Remember it so the guide stops suggesting "New project…".
        s.createRefused = true; s.refusedCode = event.code || null;
        if (s.phase === 'dialog') s.phase = 'project';
        return s;
      case 'dismiss': s.dismissed = true; return s;
      case 'close': s.closed = true; s.dismissed = false; return s;
      case 'restart': return freshState();
      default: return s;
    }
  }

  function isActive(s) { return !!s && !s.dismissed && !s.closed; }

  // What the bird does on a tool page opened from the walkthrough. 'run': point at the tool's run button.
  // 'next': the tool was run, so offer the next step. 'quiet': the user put the bird away; only the corner button shows.
  function toolboxMode(pending) {
    if (!pending) return 'none';
    if (pending.submittedAt && pending.failed && !pending.quiet) return 'failed';
    if (pending.submittedAt && !pending.quiet) return 'next';
    if (pending.quiet) return 'quiet';
    return 'run';
  }

  function toolboxNextView(pending) {
    const kicker = 'Step ' + pending.step + ' of ' + pending.total + ' done \u00b7 ' + pending.role;
    if (pending.last || pending.step >= pending.total) return { kicker, title: 'That was your last step', text: 'Your result is on this page. Go back to the Command Centre to finish the walkthrough.', button: 'Finish' };
    const nextTitle = pending.nextTitle ? String(pending.nextTitle) : 'the next step';
    return { kicker, title: 'Done. Next: ' + nextTitle, text: 'Your result is on this page. When you\'re ready, I\'ll take you back to the Command Centre for step ' + (pending.step + 1) + ' of ' + pending.total + '.', button: 'Next step' };
  }

  const api = { VERSION, KEY_PREFIX, PENDING_KEY, ROLE_TOURS, tourFor, reduce, freshState, isActive, roleLabel, toolboxMode, toolboxNextView };
  if (typeof module === 'object' && module.exports) module.exports = api;
  if (!global || !global.document || global.ArchitexBird) return;

  // ---------------------------------------------------------------- browser part
  const doc = global.document;
  const store = (() => { try { const k = '__axb'; global.localStorage.setItem(k, '1'); global.localStorage.removeItem(k); return global.localStorage; } catch (e) { return null; } })();
  const readJSON = key => { try { return store ? JSON.parse(store.getItem(key) || 'null') : null; } catch (e) { return null; } };
  const writeJSON = (key, value) => { try { if (store) { if (value === null) store.removeItem(key); else store.setItem(key, JSON.stringify(value)); } } catch (e) { /* storage full or blocked */ } };
  const reducedMotion = () => !!(global.matchMedia && global.matchMedia('(prefers-reduced-motion: reduce)').matches);
  const now = () => new Date().toISOString();

  const CSS = `
#axb-root{position:fixed;inset:0;pointer-events:none;z-index:12100;font-family:inherit}
#axb-root *{box-sizing:border-box}
.axb-ring{position:fixed;left:0;top:0;border-radius:14px;pointer-events:none;opacity:0;box-shadow:0 0 0 3px rgba(31,157,128,.95),0 0 0 8px rgba(31,157,128,.22);transition:transform .7s cubic-bezier(.45,.05,.25,1),width .7s cubic-bezier(.45,.05,.25,1),height .7s cubic-bezier(.45,.05,.25,1),opacity .35s ease}
.axb-ring.on{opacity:1;animation:axb-pulse 1.8s ease-in-out infinite}
@keyframes axb-pulse{0%,100%{box-shadow:0 0 0 3px rgba(31,157,128,.95),0 0 0 7px rgba(31,157,128,.25)}50%{box-shadow:0 0 0 3px rgba(31,157,128,.95),0 0 0 13px rgba(31,157,128,0)}}
.axb-bird{position:fixed;left:0;top:0;width:var(--axb-size,64px);height:calc(var(--axb-size,64px)*.852);pointer-events:none;transition:transform 1.15s cubic-bezier(.45,.05,.25,1),opacity .4s ease;will-change:transform;opacity:0}
.axb-bird.on{opacity:1}
.axb-hop{width:100%;height:100%;transition:transform .5s ease}
.axb-bird.flying .axb-hop{animation:axb-arc 1.15s ease-in-out}
@keyframes axb-arc{0%{transform:translateY(0)}50%{transform:translateY(-34px)}100%{transform:translateY(0)}}
.axb-face{width:100%;height:100%;transition:transform .45s ease}
.axb-face.left{transform:scaleX(-1)}
.axb-tilt{width:100%;height:100%;transition:transform .5s ease}
.axb-bob{position:relative;width:100%;height:100%;animation:axb-bob 2.6s ease-in-out infinite;filter:drop-shadow(0 6px 8px rgba(15,60,50,.28))}
.axb-bird.flying .axb-bob{animation-duration:.9s}
@keyframes axb-bob{0%,100%{transform:translateY(0) rotate(0)}50%{transform:translateY(-6px) rotate(-2deg)}}
.axb-bob img{position:absolute;inset:0;width:100%;height:100%;display:block;user-select:none;-webkit-user-drag:none}
.axb-body{clip-path:polygon(62% 0,100% 0,100% 100%,0 100%,0 30%,56% 50%)}
.axb-wing{clip-path:polygon(0 0,62% 0,56% 50%,0 30%);transform-origin:58% 30%;animation:axb-flap 3.2s ease-in-out infinite}
.axb-bird.flying .axb-wing{animation:axb-flap-fast .26s ease-in-out infinite}
@keyframes axb-flap{0%,70%,100%{transform:rotate(0) scaleY(1)}78%{transform:rotate(-16deg) scaleY(.92)}86%{transform:rotate(6deg) scaleY(1.04)}93%{transform:rotate(-8deg)}}
@keyframes axb-flap-fast{0%,100%{transform:rotate(-22deg) scaleY(.86)}50%{transform:rotate(12deg) scaleY(1.06)}}
.axb-shadow{position:absolute;left:18%;right:18%;bottom:-10px;height:7px;border-radius:50%;background:rgba(10,50,40,.18);filter:blur(2px);animation:axb-shadow 2.6s ease-in-out infinite}
@keyframes axb-shadow{0%,100%{transform:scaleX(1);opacity:.8}50%{transform:scaleX(.8);opacity:.5}}
.axb-bubble{position:fixed;left:0;top:0;width:var(--axb-bw,300px);max-width:calc(100vw - 24px);pointer-events:auto;background:#fff;color:#12322b;border:1px solid rgba(31,157,128,.28);border-radius:18px;box-shadow:0 18px 40px rgba(12,40,34,.22);padding:14px 16px 12px;opacity:0;transform:translateY(6px) scale(.97);transition:opacity .3s ease,transform .35s cubic-bezier(.2,.9,.3,1.2);font-size:14px;line-height:1.42}
.axb-bubble.on{opacity:1;transform:none}
.axb-kicker{font-size:11.5px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#1f9d80;margin:0 0 4px}
.axb-title{font-size:15.5px;font-weight:700;margin:0 0 4px;color:#0f2a24}
.axb-text{margin:0;color:#2c4a43}
.axb-dots{display:flex;gap:4px;margin:10px 0 0}
.axb-dots i{height:5px;flex:1;border-radius:3px;background:#dcebe7}
.axb-dots i.done{background:#1f9d80}
.axb-dots i.now{background:#7fd0bd}
.axb-actions{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;margin-top:10px}
.axb-btn{font:inherit;font-size:12.5px;font-weight:600;border-radius:999px;padding:6px 12px;border:1px solid #cfe3de;background:#fff;color:#1a4d42;cursor:pointer}
.axb-btn.primary{background:#1f9d80;border-color:#1f9d80;color:#fff}
.axb-btn:focus-visible{outline:2px solid #1f9d80;outline-offset:2px}
.axb-launch{position:fixed;right:22px;bottom:92px;width:46px;height:46px;border-radius:50%;border:1px solid rgba(31,157,128,.35);background:#fff;box-shadow:0 8px 20px rgba(12,40,34,.18);pointer-events:auto;cursor:pointer;padding:7px;opacity:0;transform:scale(.6);transition:opacity .3s ease,transform .3s ease}
.axb-launch.on{opacity:.92;transform:none}
.axb-launch:hover{opacity:1;transform:translateY(-2px)}
.axb-launch img{width:100%;height:100%;object-fit:contain;display:block}
@media (max-width:640px){.axb-bubble{font-size:13.5px;padding:12px 14px 10px;border-radius:16px}.axb-launch{right:16px;bottom:84px;width:42px;height:42px}}
@media (prefers-reduced-motion:reduce){.axb-bird,.axb-ring,.axb-bubble{transition:none}.axb-bob,.axb-wing,.axb-shadow,.axb-ring.on,.axb-bird.flying .axb-hop{animation:none}}
`;

  let root, ring, bird, face, tilt, bubble, launcher;
  let rescrolls = 0, lastRescroll = 0;
  let toolboxWaits = 0, lastViewKey = '', lastBird = null, lastBubbleKey = '', scrolledFor = '', missCount = 0, lastTarget = null;

  function el(tag, cls, parent) { const n = doc.createElement(tag); if (cls) n.className = cls; if (parent) parent.append(n); return n; }

  function mount() {
    if (root && root.isConnected) return;
    if (!doc.getElementById('axb-style')) { const st = el('style'); st.id = 'axb-style'; st.textContent = CSS; doc.head.append(st); }
    root = el('div'); root.id = 'axb-root'; root.setAttribute('aria-live', 'polite');
    ring = el('div', 'axb-ring', root);
    bird = el('div', 'axb-bird', root); bird.setAttribute('aria-hidden', 'true'); bird.dataset.onboardingBird = '';
    const hop = el('div', 'axb-hop', bird); face = el('div', 'axb-face', hop); tilt = el('div', 'axb-tilt', face);
    const bob = el('div', 'axb-bob', tilt); el('div', 'axb-shadow', bob);
    const body = el('img', 'axb-body', bob); body.src = BIRD_SRC; body.alt = ''; body.draggable = false;
    const wing = el('img', 'axb-wing', bob); wing.src = BIRD_SRC; wing.alt = ''; wing.draggable = false;
    bubble = el('div', 'axb-bubble', root); bubble.setAttribute('role', 'note'); bubble.setAttribute('aria-label', 'Architex walkthrough');
    launcher = el('button', 'axb-launch', root); launcher.type = 'button'; launcher.title = 'Restart the walkthrough'; launcher.setAttribute('aria-label', 'Restart the walkthrough');
    const li = el('img', '', launcher); li.src = BIRD_SRC; li.alt = '';
    bird.addEventListener('transitionend', e => { if (e.propertyName === 'transform') { bird.classList.remove('flying'); tilt.style.transform = ''; } });
    doc.body.append(root);
  }

  function visible(node) {
    if (!node || !node.isConnected) return false;
    const r = node.getBoundingClientRect();
    if (r.width < 2 || r.height < 2) return false;
    const cs = global.getComputedStyle(node);
    return cs.visibility !== 'hidden' && cs.display !== 'none';
  }

  function vp() { return { w: global.innerWidth || doc.documentElement.clientWidth, h: global.innerHeight || doc.documentElement.clientHeight }; }

  function clampRect(r) {
    const { w, h } = vp();
    const left = Math.max(4, Math.min(r.left, w - 8)), top = Math.max(4, Math.min(r.top, h - 8));
    const right = Math.max(left + 4, Math.min(r.right, w - 4)), bottom = Math.max(top + 4, Math.min(r.bottom, h - 4));
    return { left, top, right, bottom, width: right - left, height: bottom - top };
  }

  function overlaps(a, b) { return !(a.right <= b.left || a.left >= b.right || a.bottom <= b.top || a.top >= b.bottom); }

  function layout(target) {
    const { w, h } = vp();
    const mobile = w < 640;
    const size = mobile ? 54 : 70, bh = Math.round(size * 0.852);
    root.style.setProperty('--axb-size', size + 'px');
    const bw = mobile ? Math.min(w - 24, 360) : 300;
    root.style.setProperty('--axb-bw', bw + 'px');
    const r = clampRect(target.getBoundingClientRect());
    ring.style.transform = `translate3d(${r.left - 4}px,${r.top - 4}px,0)`; ring.style.width = (r.width + 8) + 'px'; ring.style.height = (r.height + 8) + 'px';
    ring.classList.add('on');
    // Bird beside the target, facing it.
    let bx, by, faceLeft = false;
    if (r.right + 10 + size <= w - 6) { bx = r.right + 10; faceLeft = true; }
    else if (r.left - 10 - size >= 6) { bx = r.left - 10 - size; }
    else { bx = Math.min(w - size - 6, Math.max(6, r.left + r.width / 2 - size / 2)); }
    by = Math.round(r.top + r.height / 2 - bh / 2);
    if (bx >= r.left - size && bx <= r.right && !(r.right + 10 + size <= w - 6) && !(r.left - 10 - size >= 6)) by = r.bottom + 12 + bh <= h ? r.bottom + 12 : r.top - 12 - bh;
    by = Math.max(6, Math.min(h - bh - 6, by));
    const birdRect = { left: bx, top: by, right: bx + size, bottom: by + bh };
    // Bubble: next to the bird, never over the target.
    const bubH = bubble.offsetHeight || 150;
    const avoid = { left: r.left - 6, top: r.top - 6, right: r.right + 6, bottom: r.bottom + 6 };
    let pos = null;
    const cands = mobile ? [
      { x: (w - bw) / 2, y: r.bottom + 14 + (by > r.bottom ? bh + 4 : 0) },
      { x: (w - bw) / 2, y: r.top - 14 - bubH - (by + bh < r.top ? bh + 4 : 0) },
      { x: (w - bw) / 2, y: h - bubH - 12 },
      { x: (w - bw) / 2, y: 12 }
    ] : [
      { x: faceLeft ? bx + size + 8 : bx - bw - 8, y: by + bh / 2 - 40 },
      { x: faceLeft ? bx - bw - 8 : bx + size + 8, y: by + bh / 2 - 40 },
      { x: r.left, y: r.bottom + 14 }, { x: r.left, y: r.top - 14 - bubH },
      { x: w - bw - 16, y: h - bubH - 16 }
    ];
    for (const c of cands) {
      const x = Math.max(12, Math.min(w - bw - 12, c.x)), y = Math.max(12, Math.min(h - bubH - 12, c.y));
      const rect = { left: x, top: y, right: x + bw, bottom: y + bubH };
      if (!overlaps(rect, avoid) && (mobile || !overlaps(rect, birdRect))) { pos = { x, y }; break; }
    }
    if (!pos) { const x = Math.max(12, w - bw - 12); pos = { x, y: r.top > h / 2 ? 12 : h - bubH - 12 }; }
    bubble.style.transform = '';
    bubble.style.left = Math.round(pos.x) + 'px'; bubble.style.top = Math.round(pos.y) + 'px';
    moveBird(bx, by, faceLeft);
  }

  function moveBird(x, y, faceLeft) {
    x = Math.round(x); y = Math.round(y);
    if (lastBird && Math.abs(lastBird.x - x) < 2 && Math.abs(lastBird.y - y) < 2 && lastBird.faceLeft === faceLeft) return;
    const far = !lastBird || Math.hypot(lastBird.x - x, lastBird.y - y) > 60;
    if (!lastBird) {
      // Enter from the top right corner.
      const { w } = vp();
      bird.style.transition = 'none'; bird.style.transform = `translate3d(${w + 40}px,-60px,0)`;
      void bird.offsetWidth; bird.style.transition = '';
    }
    if (far && !reducedMotion()) {
      bird.classList.add('flying');
      const dx = lastBird ? x - lastBird.x : -1;
      tilt.style.transform = `rotate(${dx < 0 ? -8 : 8}deg)`;
    }
    face.classList.toggle('left', !!faceLeft);
    bird.style.transform = `translate3d(${x}px,${y}px,0)`;
    bird.classList.add('on');
    lastBird = { x, y, faceLeft };
  }

  function hideGuide() {
    if (!root) return;
    ring.classList.remove('on'); bubble.classList.remove('on'); bird.classList.remove('on');
    lastBird = null; lastViewKey = ''; lastBubbleKey = '';
  }

  function renderBubble(view) {
    const key = JSON.stringify([view.kicker, view.title, view.text, (view.actions || []).map(a => a.label), view.dots]);
    if (key === lastBubbleKey) return;
    lastBubbleKey = key;
    bubble.classList.remove('on');
    bubble.replaceChildren();
    if (view.kicker) el('p', 'axb-kicker', bubble).textContent = view.kicker;
    el('p', 'axb-title', bubble).textContent = view.title;
    el('p', 'axb-text', bubble).textContent = view.text;
    if (view.dots) { const d = el('div', 'axb-dots', bubble); for (let i = 0; i < view.dots.total; i++) el('i', i < view.dots.done ? 'done' : i === view.dots.done ? 'now' : '', d); }
    const acts = el('div', 'axb-actions', bubble);
    for (const a of view.actions || []) { const b = el('button', 'axb-btn' + (a.primary ? ' primary' : ''), acts); b.type = 'button'; b.textContent = a.label; b.dataset.axbAction = a.id; b.onclick = e => { e.preventDefault(); e.stopPropagation(); a.run(); }; }
    global.setTimeout(() => bubble.classList.add('on'), lastBird ? 420 : 900);
  }

  function show(view) {
    mount();
    launcher.classList.remove('on');
    renderBubble(view);
    const key = view.key;
    if (view.target !== lastTarget || key !== lastViewKey) { lastViewKey = key; lastTarget = view.target; }
    // Scroll the target into view when the step starts, and again (a few times at most, spaced out) if late-loading
    // content pushes it off screen, so the bird never points at something the user can't see.
    // On a phone the speech bubble needs the lower part of the screen, so the target is kept in the upper part.
    const phone = (global.innerWidth || 1024) < 640;
    // A form that is still filling in or growing (prefilled text areas) can leave the target below the screen after the
    // first smooth scroll, so keep checking while the step runs and jump straight to it (no animation) when it is hidden.
    const hidden = () => { try { const r = view.target.getBoundingClientRect(); const h = global.innerHeight || doc.documentElement.clientHeight; return r.bottom > h - 8 || r.top < (phone ? 56 : 0); } catch (e) { return false; } };
    const offscreen = () => { try { const r = view.target.getBoundingClientRect(); const h = global.innerHeight || doc.documentElement.clientHeight; return r.bottom > (phone ? h * 0.58 : h - 8) || r.top < (phone ? 56 : 0); } catch (e) { return false; } };
    if (scrolledFor !== key) { rescrolls = 0; lastRescroll = 0; }
    const now = Date.now();
    const isHidden = scrolledFor === key && hidden();
    if (view.scroll && (scrolledFor !== key || (isHidden && rescrolls < 20 && now - lastRescroll > 700) || (offscreen() && rescrolls < 3 && now - lastRescroll > 1500))) {
      if (scrolledFor === key) rescrolls++;
      const jump = scrolledFor === key && isHidden;
      scrolledFor = key; lastRescroll = now;
      try {
        if (phone) { view.target.style.scrollMarginTop = Math.round((global.innerHeight || 700) * 0.22) + 'px'; view.target.scrollIntoView({ block: 'start', inline: 'nearest', behavior: (reducedMotion() || jump) ? 'auto' : 'smooth' }); }
        else view.target.scrollIntoView({ block: 'center', inline: 'nearest', behavior: reducedMotion() ? 'auto' : 'smooth' });
      } catch (e) { view.target.scrollIntoView(); }
    }
    layout(view.target);
  }

  function showLauncher(onClick) { mount(); hideGuide(); launcher.onclick = e => { e.preventDefault(); onClick(); }; launcher.classList.add('on'); }

  // ------------------------------------------------------------ shell (/) part
  function runtimeState() {
    const ctx = global.V1CloneRuntime && global.V1CloneRuntime.context;
    if (!ctx || typeof ctx.getState !== 'function') return null;
    try { return ctx.getState(); } catch (e) { return null; }
  }

  function membershipRole(s) {
    const m = (s.session && s.session.memberships || []).find(x => x.organisationId === s.organisationId) || (s.session && s.session.memberships || [])[0];
    return m ? (m.profileRole || m.role || '') : '';
  }

  let shellState = null, shellUid = null;
  const keyFor = uid => KEY_PREFIX + uid;
  function save(uid, s) { shellState = s; writeJSON(keyFor(uid), s); }

  function dispatch(event, total) {
    if (!shellUid) return;
    const next = reduce(shellState, Object.assign({ at: now() }, event), { total });
    save(shellUid, next);
    lastBubbleKey = '';
  }

  function projectDialog() {
    const host = doc.getElementById('v1NewProjectDialog');
    if (!host || !visible(host)) return null;
    const box = host.querySelector('[role=dialog]');
    if (!box || box.getAttribute('aria-label') !== 'Create a new project') return null;
    return box;
  }

  function visibleProjectSelect() { return Array.from(doc.querySelectorAll('.project-select')).find(visible) || null; }

  function dashboardRoot() { return doc.querySelector('#main [data-role-dashboard]'); }

  // True when something other than the guide itself sits on top of el's centre (only checked when el is on screen).
  function coveredBy(el) {
    try {
      const r = el.getBoundingClientRect(); const h = global.innerHeight || doc.documentElement.clientHeight; const w = global.innerWidth || doc.documentElement.clientWidth;
      const x = r.left + r.width / 2, y = r.top + r.height / 2;
      if (x < 0 || y < 0 || x > w || y > h || !doc.elementsFromPoint) return false;
      const top = doc.elementsFromPoint(x, y).find(n => !(n.closest && n.closest('[class^="axb"],[class*=" axb"]')));
      return !!top && top !== el && !el.contains(top);
    } catch (e) { return false; }
  }

  function stageTarget(stage, dash) {
    if (!dash) return null;
    if (stage.tool) return dash.querySelector('a[data-tool="' + stage.tool + '"][href]');
    if (stage.ws) return dash.querySelector('button[data-workspace="' + stage.ws + '"]');
    return null;
  }

  function toolboxIds(dash) { return dash ? Array.from(dash.querySelectorAll('a[data-tool][href]')).map(a => a.dataset.tool) : []; }

  let currentStageEl = null, currentTour = null;

  // Mark the icon-led workflow row on the Command Centre with the guide's progress (done / now), so the row and the bird agree.
  function syncIconFlow() {
    const row = doc.querySelector('.icf-steps'); if (!row) return;
    const items = row.querySelectorAll('.icf-step'); if (!items.length) return;
    const st = shellState; const total = items.length;
    const done = !st ? -1 : st.phase === 'done' ? total : st.phase === 'stage' ? Number(st.stage) || 0 : -1;
    items.forEach((li, i) => {
      const want = done < 0 ? '' : i < done ? 'done' : i === done ? 'now' : '';
      if ((li.dataset.state || '') !== want) { if (want) li.dataset.state = want; else delete li.dataset.state; }
      const n = li.querySelector('.icf-step-n'); const label = want === 'done' ? '\u2713' : String(i + 1);
      if (n && n.textContent !== label) n.textContent = label;
    });
  }

  function shellTick() {
    try { syncIconFlow(); } catch (e) { /* the row is decoration for the guide */ }
    const s = runtimeState();
    if (!s || !s.ready || !s.session || !s.session.userId) { hideGuide(); return; }
    const uid = s.session.userId;
    if (uid !== shellUid) { shellUid = uid; shellState = readJSON(keyFor(uid)) || freshState(); lastBubbleKey = ''; }
    const role = membershipRole(s);
    const dash = dashboardRoot();
    const tour = currentTour = tourFor(role, toolboxIds(dash));
    const total = tour.stages.length;
    const st = shellState;
    if (!isActive(st)) { currentStageEl = null; showLauncher(() => { dispatch({ type: 'restart' }, total); }); return; }
    const projects = Array.isArray(s.projects) ? s.projects.length : 0;
    const selected = s.selectedProjectId || null;
    const dialog = projectDialog();
    const dismiss = { id: 'skip', label: 'Skip tour', run: () => dispatch({ type: 'dismiss' }, total) };
    const kicker = 'Architex guide · ' + tour.label;
    currentStageEl = null;

    if (st.phase === 'project' && dialog && st.createRefused) {
      // Already refused once: explain again inside the dialog instead of walking the fields.
      const cancel = dialog.querySelector('[data-action=cancel]');
      if (cancel && visible(cancel)) return show({ key: 'refused-again', target: cancel, kicker, title: 'This one isn\'t yours to create', text: refusalText(st.refusedCode) + ' Press Cancel and I\'ll show you where to pick the project you were invited to.', actions: [{ id: 'refused-cancel', label: 'Cancel and pick a project', primary: true, run: () => cancel.click() }, dismiss] });
    }
    if (st.phase === 'project' && dialog && !st.createRefused) { dispatch({ type: 'dialog-opened', count: projects, selected }, total); return shellTick(); }
    if (st.phase === 'dialog' && !dialog) { dispatch({ type: 'dialog-closed', count: projects, selected }, total); return shellTick(); }

    if (st.phase === 'project') {
      const sel = visibleProjectSelect();
      const toggle = doc.getElementById('navToggle');
      const current = selected && (s.projects || []).find(p => p.id === selected);
      const actions = [];
      if (current) actions.push({ id: 'use-current', label: 'Use ' + String(current.name || 'this project').slice(0, 28), run: () => dispatch({ type: 'project-selected', selected }, total) });
      actions.push(dismiss);
      // No project in this organisation, but the user also belongs to project teams in other organisations: their
      // invited projects live there, so point at the organisation switcher first.
      const orgSwitch = doc.getElementById('organisationSwitcherSelect');
      if (!(s.projects || []).length && orgSwitch && visible(orgSwitch) && orgSwitch.options.length > 1) {
        return show({ key: 'project-switch-org', target: orgSwitch, scroll: true, kicker, title: 'Your projects might be in another organisation', text: 'This organisation has no projects yet. Projects you were invited to sit under their own organisation: pick one marked "project team" here. Or open the project list and choose "New project…" to start one in your own.', actions });
      }
      if (st.createRefused) {
        const has = (s.projects || []).length > 0;
        if (sel) return show({ key: 'project-refused-' + (has ? 'pick' : 'none'), target: sel, scroll: true, kicker, title: has ? 'Pick the project you were invited to' : 'Waiting for a project invitation', text: has ? 'Open this list and choose the project you work on. Your tools and workflow are set up for it.' : 'You can\'t create projects in this organisation and you aren\'t on a project team yet. Ask the project lead to invite you; I\'ll carry on once the project shows in this list.', actions });
      }
      if (sel) return show({ key: 'project', target: sel, scroll: true, kicker, title: 'Hi! Every job starts with a project', text: current ? 'Open this list and choose "New project…" to start one, or pick the project you want to work on.' : 'Open this list and choose "New project…". I\'ll show you the rest as you go.', actions });
      if (toggle && visible(toggle)) return show({ key: 'project-nav', target: toggle, kicker, title: 'Hi! Let\'s start your first project', text: 'Tap here to open the project panel. Your project list is inside.', actions });
      hideGuide(); return;
    }

    if (st.phase === 'dialog' && dialog) {
      const status = dialog.querySelector('form [role=status]');
      const msg = status ? String(status.textContent || '').trim() : '';
      const cancelBtn = dialog.querySelector('[data-action=cancel]');
      if (msg && /cannot create projects/i.test(msg)) { dispatch({ type: 'create-refused', code: 'project_team_guest_cannot_create_projects' }, total); return shellTick(); }
      const saveBtnEarly = dialog.querySelector('[data-action=save]');
      if (msg && !/^Saving project/i.test(msg) && saveBtnEarly && !saveBtnEarly.disabled && !/created/i.test(msg)) {
        return show({ key: 'dialog-error-' + msg.slice(0, 40), target: saveBtnEarly, scroll: true, kicker, title: 'That didn\'t save', text: 'The server said: "' + msg.slice(0, 140) + '" Fix that detail and press "Create project" again, or press Cancel.', actions: [dismiss] });
      }
      const fields = Array.from(dialog.querySelectorAll('input,select,textarea')).filter(visible);
      const empty = fields.find(f => f.required && !String(f.value || '').trim());
      const saveBtn = dialog.querySelector('[data-action=save]');
      if (empty) {
        const label = (empty.closest('label') && empty.closest('label').textContent.trim().split('\n')[0]) || empty.getAttribute('aria-label') || empty.name || 'this field';
        return show({ key: 'dialog-field-' + (empty.name || fields.indexOf(empty)), target: empty, scroll: true, kicker, title: 'Fill in your project details', text: 'Start with ' + label.replace(/\s*\*$/, '').slice(0, 40) + '. Required fields come first, the rest can wait.', actions: [dismiss] });
      }
      if (saveBtn && visible(saveBtn)) return show({ key: 'dialog-save', target: saveBtn, scroll: true, kicker, title: 'Looks good', text: 'Press "Create project" to save it. It becomes your active project.', actions: [dismiss] });
      hideGuide(); return;
    }

    if (st.phase === 'stage') {
      if (!selected) {
        const sel = visibleProjectSelect();
        if (sel) return show({ key: 'stage-pick-project', target: sel, scroll: true, kicker, title: 'Pick your project', text: 'Choose a project here so your work is saved to it.', actions: [dismiss] });
      }
      const stage = tour.stages[st.stage];
      if (!stage) { dispatch({ type: 'stage-skipped' }, total); return; }
      const dots = { total, done: st.stage };
      const stageKicker = 'Step ' + (st.stage + 1) + ' of ' + total + ' · ' + tour.label;
      const skipStage = { id: 'skip-step', label: 'Skip this step', run: () => dispatch({ type: 'stage-skipped' }, total) };
      if (!dash) {
        const cmd = doc.querySelector('[onclick*="openGlobal(\'command\')"]');
        if (cmd && visible(cmd)) return show({ key: 'stage-cmd-' + st.stage, target: cmd, kicker: stageKicker, title: st.stage === 0 ? 'Project ready. Now your tools' : 'Next: ' + stage.title, text: 'Open your Command Centre. Your workflow and tools for ' + tour.label + ' live there.', actions: [skipStage, dismiss], dots });
        hideGuide(); return;
      }
      const target = stageTarget(stage, dash);
      if (!target) {
        const loaded = !!dash.querySelector('[data-role-toolbox]') || dash.dataset.roleDashboard !== 'none';
        if (loaded && ++missCount > 12) { missCount = 0; dispatch({ type: 'stage-skipped' }, total); }
        return;
      }
      missCount = 0;
      // On a phone the project panel slides over the dashboard. If it hides the next tool, point at the panel button first.
      const navBtn = doc.getElementById('navToggle');
      if ((global.innerWidth || 1024) < 640 && navBtn && visible(navBtn) && coveredBy(target)) {
        return show({ key: 'stage-close-panel-' + st.stage, target: navBtn, kicker: stageKicker, title: 'Your tools are under this panel', text: 'Tap here to slide the project panel away. Your next step, ' + stage.title.toLowerCase() + ', is on the dashboard behind it.', actions: [skipStage, dismiss], dots });
      }
      currentStageEl = target;
      return show({ key: 'stage-' + st.stage, target, scroll: true, kicker: stageKicker, title: stage.title, text: stage.hint + (stage.tool ? ' Open it to try it.' : ' Open it to have a look.'), actions: [skipStage, dismiss], dots });
    }

    if (st.phase === 'done') {
      const anchor = dash && dash.querySelector('.role-workflow') || doc.querySelector('[onclick*="openGlobal(\'command\')"]');
      if (anchor && visible(anchor)) return show({ key: 'done', target: anchor, kicker: 'All done · ' + tour.label, title: 'That\'s your whole workflow', text: 'You\'ve opened every step. Tap the little bird at the bottom right any time to run this again.', actions: [{ id: 'finish', label: 'Finish', primary: true, run: () => dispatch({ type: 'close' }, total) }], dots: { total, done: total } });
      hideGuide();
    }
  }

  function refusalText(code) {
    if (code === 'project_team_guest_cannot_create_projects') return 'You joined this organisation as a member of someone else\'s project team. Only the organisation\'s own staff can start new projects here.';
    return 'This account isn\'t allowed to create projects in this organisation.';
  }

  function onShellClick(e) {
    if (!shellState || shellState.phase !== 'stage' || !currentStageEl || !isActive(shellState)) return;
    if (!(e.target instanceof Element) || !currentStageEl.contains(e.target)) return;
    const tour = currentTour; const stage = tour && tour.stages[shellState.stage];
    if (!stage) return;
    const total = tour.stages.length;
    const index = shellState.stage;
    dispatch({ type: 'stage-opened' }, total);
    if (stage.tool && currentStageEl.tagName === 'A') writeJSON(PENDING_KEY, { uid: shellUid, tool: stage.tool, title: stage.title, nextTitle: tour.stages[index + 1] ? tour.stages[index + 1].title : null, role: tour.label, step: index + 1, total, last: index + 1 >= total, at: Date.now() });
    currentStageEl = null;
  }

  function onShellChange(e) {
    const t = e.target;
    if (!shellState || !(t instanceof Element) || !t.classList.contains('project-select')) return;
    const v = t.value;
    if (v && !/^__v1_/.test(v) && (shellState.phase === 'project')) global.setTimeout(() => dispatch({ type: 'project-selected', selected: v }, currentTour ? currentTour.stages.length : 0), 50);
  }

  // -------------------------------------------------- standalone toolbox page
  function goHome() { global.location.href = '/'; }

  // Watch the tool's own save calls after the user presses its button, so the bird only says "Done" when the server accepted the run.
  function watchToolRuns() {
    const base = global.fetch; if (typeof base !== 'function' || base.axbWrapped) return;
    const wrapped = function (input, init) {
      const method = String((init && init.method) || (input && input.method) || 'GET').toUpperCase();
      const url = String((input && input.url) || input || '');
      const promise = base.apply(this, arguments);
      const pending = readJSON(PENDING_KEY);
      if (method === 'GET' || !/\/api\//.test(url) || !pending || !pending.awaiting) return promise;
      promise.then(res => {
        const cur = readJSON(PENDING_KEY); if (!cur || !cur.awaiting) return;
        if (res.ok) { if (!cur.failed) writeJSON(PENDING_KEY, Object.assign({}, cur, { awaiting: null })); lastBubbleKey = ''; return; }
        res.clone().json().catch(() => null).then(body => {
          const err = body && (body.error && (body.error.message || body.error) || body.message);
          writeJSON(PENDING_KEY, Object.assign({}, readJSON(PENDING_KEY) || cur, { awaiting: null, failed: true, failMsg: typeof err === 'string' ? err : 'The server refused the request (' + res.status + ').' }));
          lastBubbleKey = '';
        });
      }, () => { const cur = readJSON(PENDING_KEY); if (cur) writeJSON(PENDING_KEY, Object.assign({}, cur, { awaiting: null, failed: true, failMsg: 'The request did not reach the server.' })); lastBubbleKey = ''; });
      return promise;
    };
    wrapped.axbWrapped = true; global.fetch = wrapped;
  }

  function toolboxTick() {
    const pending = readJSON(PENDING_KEY);
    if (!pending || !pending.at || Date.now() - pending.at > PENDING_MAX_AGE_MS) { if (pending) writeJSON(PENDING_KEY, null); hideGuide(); return false; }
    const mode = toolboxMode(pending);
    const kickerBase = 'Step ' + pending.step + ' of ' + pending.total + ' \u00b7 ' + pending.role;
    const update = patch => { writeJSON(PENDING_KEY, Object.assign({}, readJSON(PENDING_KEY) || pending, patch)); lastBubbleKey = ''; };
    // Leaving the tool to carry on: the shell already moved the tour to the next step when the tool was opened.
    const next = () => { writeJSON(PENDING_KEY, null); hideGuide(); goHome(); };
    // The user wants to work on: put the bird away, but keep a button in the corner that takes them to the next step.
    const quiet = () => update({ quiet: true });
    const scope = doc.querySelector('main') || doc.body;
    // Pages that hold several tools (the XA compliance page) point at the form of the tool this step is about.
    const TOOL_FORMS = { sans_forms_checklist_builder: '#complianceFormsForm', fenestration_xa_calculator: '#complianceFenestrationForm', r_value_thermal_calculator: '#complianceThermalForm', drawing_compliance_precheck: '#complianceDrawingForm' };
    const toolForm = pending && TOOL_FORMS[pending.tool] ? scope.querySelector(TOOL_FORMS[pending.tool]) : null;
    if (toolForm && visible(toolForm) && !toolForm.dataset.axbScrolled && !pending.submittedAt) { toolForm.dataset.axbScrolled = '1'; try { toolForm.scrollIntoView({ block: 'start' }); } catch (e) { /* older browsers */ } }
    const submitSel = 'button:not([type=button]):not([type=reset]), input[type=submit]';
    const submit = (toolForm && Array.from(toolForm.querySelectorAll(submitSel)).find(visible)) || Array.from(scope.querySelectorAll('form button:not([type=button]):not([type=reset]), form input[type=submit]')).find(visible);
    // Watch every form on the tool page: some tools have a setup form above the one that runs them (the fee calculator).
    // The run is remembered in storage, so the next-step hint also shows when the tool reloads the page to show its result,
    // and also when the user had put the bird away before running the tool.
    scope.querySelectorAll('form').forEach(form => {
      if (form.dataset.axbBound) return;
      form.dataset.axbBound = '1';
      form.addEventListener('submit', () => update({ submittedAt: Date.now(), awaiting: Date.now(), failed: false, failMsg: null, quiet: false }), true);
    });
    if (mode === 'quiet') {
      showLauncher(next);
      launcher.title = pending.last ? 'Finish the walkthrough' : 'Continue the walkthrough: step ' + (pending.step + 1) + ' of ' + pending.total;
      launcher.setAttribute('aria-label', launcher.title);
      return true;
    }
    if (mode === 'failed') {
      // The server refused the run: say so and keep the user on this step instead of calling it done.
      const target = submit || Array.from(scope.querySelectorAll('h1,h2')).find(visible);
      if (!target) return true;
      const why = pending.failMsg ? String(pending.failMsg).slice(0, 180) : 'The tool did not save your inputs.';
      show({ key: 'toolbox-failed-' + pending.tool + '-' + pending.submittedAt, target, scroll: true, kicker: kickerBase, title: 'That did not save', text: why + ' Fix the inputs and press the button again.', actions: [{ id: 'got-it', label: 'Got it', run: quiet }, { id: 'next', label: pending.last ? 'Finish anyway' : 'Skip this step', run: next }], dots: { total: pending.total, done: pending.step - 1 } });
      return true;
    }
    if (mode === 'next' && pending.awaiting && Date.now() - pending.awaiting < 15000) return true;
    if (mode === 'next') {
      // The tool has been run. Keep the bird on the page and hand the user on to the next step instead of vanishing.
      const target = submit || Array.from(scope.querySelectorAll('h1,h2')).find(visible);
      if (!target) return true;
      const view = toolboxNextView(pending);
      show({ key: 'toolbox-next-' + pending.tool, target, kicker: view.kicker, title: view.title, text: view.text, actions: [{ id: 'stay', label: 'Stay on this tool', run: quiet }, { id: 'next', label: view.button, primary: true, run: next }], dots: { total: pending.total, done: pending.step } });
      return true;
    }
    if (!submit) {
      // No form on this tool page (yet): after a few seconds point at the page heading instead of waiting forever.
      toolboxWaits += 1;
      const heading = toolboxWaits > 12 && Array.from(scope.querySelectorAll('h1,h2')).find(visible);
      if (!heading) return true;
      show({ key: 'toolbox-heading-' + pending.tool, target: heading, kicker: kickerBase, title: pending.title, text: 'This is the tool. Work through it, then go on to the next step.', actions: [{ id: 'got-it', label: 'Got it', run: quiet }, { id: 'next', label: pending.last ? 'Finish' : 'Next step', primary: true, run: next }], dots: { total: pending.total, done: pending.step - 1 } });
      return true;
    }
    const label = (submit.textContent || submit.value || 'the button').trim().slice(0, 30);
    show({ key: 'toolbox-' + pending.tool, target: submit, scroll: true, kicker: kickerBase, title: pending.title, text: 'Fill in your inputs, then press "' + label + '". I\'ll show you the next step after that.', actions: [{ id: 'got-it', label: 'Got it', run: quiet }, { id: 'next', label: pending.last ? 'Finish' : 'Skip to next step', run: next }], dots: { total: pending.total, done: pending.step - 1 } });
    return true;
  }

  // ---------------------------------------------------------------- boot
  function restart() { if (shellUid) { save(shellUid, freshState()); lastBubbleKey = ''; scrolledFor = ''; } }
  global.ArchitexBird = Object.assign({}, api, { restart, state: () => shellState, tick: () => (isToolbox ? toolboxTick() : shellTick()) });

  const isToolbox = /^\/toolbox\/standalone\//.test(global.location.pathname);
  let timer = null;
  // Local builds and test harnesses (loopback, file: pages, or reserved test domains such as *.test) do not auto-start the guide, so it cannot
  // cover controls under automated UI checks. Set localStorage 'architex.onboarding.force' = '1' to try it locally.
  const localHost = global.location.protocol === 'file:' || (/^(localhost|127\.\d+\.\d+\.\d+|\[::1\]|0\.0\.0\.0)$/.test(global.location.hostname) || /\.(test|example|invalid|localhost)$/.test(global.location.hostname));
  const forced = (() => { try { return store && store.getItem('architex.onboarding.force') === '1'; } catch (e) { return false; } })();
  function start() {
    if (localHost && !forced) return;
    if (isToolbox) {
      if (!readJSON(PENDING_KEY)) return;
      watchToolRuns();
      timer = global.setInterval(() => { if (toolboxTick() === false) { global.clearInterval(timer); } }, 500);
      return;
    }
    if (!doc.getElementById('main') && !global.V1CloneRuntime) return;
    doc.addEventListener('click', onShellClick, true);
    doc.addEventListener('change', onShellChange, true);
    timer = global.setInterval(() => { try { shellTick(); } catch (e) { /* keep the app usable if the guide fails */ } }, 400);
    global.addEventListener('resize', () => { lastBird = lastBird && Object.assign({}, lastBird, { x: -999 }); }, { passive: true });
  }
  if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', start); else start();
})(typeof window !== 'undefined' ? window : globalThis);
