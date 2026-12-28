(function (global) {
  'use strict';
  const text = (node, value) => { if (node && node.textContent !== String(value)) node.textContent = String(value); };
  const all = selector => [...document.querySelectorAll(selector)];
  const one = selector => document.querySelector(selector);
  const field = (value, fallback = 'Not recorded') => typeof value === 'string' && value.trim() ? value : fallback;

  // Guidance mirrors WingmanRoleTutorials; workspace IDs come only from discovery.
  const priorities = Object.freeze({"architect": {"label": "Architect", "priority": "Brief & appointment"}, "client": {"label": "Client / Property Owner", "priority": "Brief"}, "bep": {"label": "Built Environment Professional", "priority": "Appointment"}, "engineer": {"label": "Engineer", "priority": "Brief & appointment"}, "quantity_surveyor": {"label": "Quantity Surveyor", "priority": "Cost planning"}, "town_planner": {"label": "Town Planner", "priority": "Property & zoning enquiry"}, "land_surveyor": {"label": "Land Surveyor", "priority": "Appointment"}, "energy_professional": {"label": "Energy Professional", "priority": "Appointment"}, "fire_engineer": {"label": "Fire Engineer", "priority": "Appointment & scope"}, "cpm": {"label": "Construction Project Manager", "priority": "Establish appointments & responsibilities"}, "contractor": {"label": "Principal Contractor", "priority": "Award & mobilisation"}, "subcontractor": {"label": "Trade Subcontractor", "priority": "Package award"}, "supplier": {"label": "Material Supplier", "priority": "Catalogue & product data"}, "site_manager": {"label": "Site Manager / Clerk of Works", "priority": "Site establishment"}, "health_safety": {"label": "Health & Safety Officer", "priority": "Safety file & appointment"}, "developer": {"label": "Property Developer", "priority": "Site & property"}, "freelancer": {"label": "Specialist Freelancer", "priority": "Task/package assignment"}, "firm_admin": {"label": "Practice Administrator", "priority": "Organisation setup"}, "organisation_admin": {"label": "Organisation Administrator", "priority": "Access & roles"}, "admin": {"label": "Practice Operations Admin", "priority": "Operations setup"}, "platform_admin": {"label": "Platform Administrator", "priority": "Platform health"}});
  function dashboardModel(current, discovery) {
    const member = current.session?.memberships?.find(m => m.organisationId === current.organisationId);
    const valid = current.ready && ['owner','admin','member','viewer'].includes(member?.role);
    const privileged = ['owner','admin'].includes(member?.role);
    const profile = Object.hasOwn(priorities, member?.profileRole) ? priorities[member.profileRole] : null;
    const safeProfile = valid && profile && (privileged || !/admin/.test(member?.profileRole));
    const tools = valid && discovery ? discovery.getCatalogue().filter(t => t.recommended === true && discovery.allowed(t.id)) : [];
    return { label: safeProfile ? profile.label : valid ? 'Project workspace' : 'Membership unavailable',
      priority: safeProfile ? profile.priority : 'Review the authorised project scope', tools,
      available: Boolean(valid && discovery), membership: valid ? member.role : 'Unavailable' };
  }

  // ---- Icon-led Command Centre (server role dashboard). Every value is written as text; icons are static shapes.
  const TOOL_ICONS = Object.freeze({ professional_fee_calculator: 'fee_proposal', fenestration_xa_calculator: 'xa', r_value_thermal_calculator: 'eng_heat', sans_forms_checklist_builder: 'forms', drawing_compliance_precheck: 'checklist', refuse_area_calculator: 'refuse_calculator', sa_council_drawing_compliance_navigator: 'council_navigator', boq_takeoff: 'boqGenerator', drawing_register: 'drawing', technical_brief: 'brief', doc_control_issue: 'documents_drawings', cpd_standalone: 'cpd_learning', rfi_generator: 'rfi', snag_creator: 'snag_manager', rfi_response: 'issues_rfis', freelancer_resource_centre: 'knowledge', inbox_action: 'action_centre', engineering_calc: 'engineering_hub', drawing_compliance_navigator: 'council_navigator', valuations: 'valuation', specforge: 'specification', practice: 'practice_management', supplier_catalog: 'supplierProfile' });
  const KEYWORD_ICONS = [[/beam|steel/, 'eng_steel'], [/concrete|masonry|brick/, 'eng_concrete'], [/timber/, 'eng_timber'], [/drain/, 'eng_drain'], [/storm/, 'eng_storm'], [/fire|escape/, 'eng_fire'], [/diary/, 'site_diary'], [/timesheet/, 'timesheet'], [/payment|invoice|claim/, 'finance'], [/tender|quote|rfq/, 'quoteComparison'], [/purchase|procure|supplier/, 'procurement'], [/plant|safety|permit/, 'safety'], [/warranty|handover/, 'fm_bridge'], [/audit/, 'reports'], [/verif|review/, 'admin_review'], [/cad|drawing/, 'drawing'], [/deliverable/, 'fileHandoff'], [/proposal/, 'quoteComparison'], [/progress/, 'progress'], [/cost|estimat|budget|paint/, 'budget'], [/programme|schedule/, 'programme'], [/meeting/, 'meetings'], [/team|engagement/, 'team'], [/risk/, 'risk'], [/rfi/, 'rfi'], [/snag/, 'snag_manager'], [/brief/, 'brief'], [/fee/, 'fee_proposal'], [/xa|energy|thermal/, 'xa'], [/council|municipal/, 'municipal'], [/form|checklist/, 'checklist'], [/approv/, 'approvals_queue'], [/ai|wingman/, 'wingman']];
  const CATEGORY_ICONS = Object.freeze({ compliance: 'compliance_hub', estimating: 'bom', document_control: 'documents_drawings', site_management: 'site_instructions', briefing: 'brief', cpd: 'cpd_learning', 'professional-fees': 'fee_proposal', finance: 'finance', engineering: 'engineering_hub', resource_centre: 'knowledge', procurement: 'procurement' });
  const CATEGORY_LABELS = Object.freeze({ compliance: 'Comply', estimating: 'Cost', document_control: 'Docs', site_management: 'Site', briefing: 'Brief', cpd: 'Learn', 'professional-fees': 'Fees', finance: 'Money', engineering: 'Calc', resource_centre: 'Guides', procurement: 'Buy' });
  const hasShape = name => { try { return typeof iconShapes === 'object' && !!iconShapes && Object.prototype.hasOwnProperty.call(iconShapes, name); } catch { return false; } };
  function iconName(id, category) {
    const key = String(id || '');
    if (TOOL_ICONS[key]) return TOOL_ICONS[key];
    if (hasShape(key)) return key;
    const hit = KEYWORD_ICONS.find(([re]) => re.test(key));
    if (hit) return hit[1];
    return CATEGORY_ICONS[category] || 'document';
  }
  function categoryLabel(category) {
    const key = String(category || 'other');
    return CATEGORY_LABELS[key] || key.replace(/[-_]+/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
  }
  function iconNode(name, size = 24) {
    if (typeof global.icon !== 'function') return null;
    try { const t = document.createElement('template'); t.innerHTML = global.icon(name, size); return t.content.firstElementChild; } catch { return null; }
  }
  function kpiIcon(key) { const k = String(key || ''); return /project/.test(k) ? 'projects' : /rfi/.test(k) ? 'rfi' : /inbox|notif|attention/.test(k) ? 'inbox' : /snag/.test(k) ? 'snag_manager' : /pay|claim|money|value/.test(k) ? 'finance' : /run|tool/.test(k) ? 'tools' : 'dashboard'; }
  function eventIcon(type) { const t = String(type || ''); return /rfi/.test(t) ? 'rfi' : /snag/.test(t) ? 'snag_manager' : /supplier|procure|purchase|rfq/.test(t) ? 'procurement' : /invit|team|member/.test(t) ? 'team' : /pay|claim|valuation/.test(t) ? 'finance' : /verif|approv/.test(t) ? 'approvals_queue' : /meeting/.test(t) ? 'meetings' : 'notification'; }
  const shortDate = value => { const s = String(value || ''); const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(s); if (!m) return s.slice(0, 16); const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']; return Number(m[3]) + ' ' + months[Number(m[2]) - 1] + ' · ' + m[4] + ':' + m[5]; };
  const initials = label => String(label || '?').split(/[\s/&]+/).filter(Boolean).slice(0, 2).map(w => w[0].toUpperCase()).join('');

  function install({ context }) {
    if (!context?.getState || !context?.subscribe) throw Error('Shell data requires an authorised context.');
    let disposed = false, selectionGeneration = 0;
    const handlers = new Map();
    const view = () => typeof state === 'object' ? state : {};
    const snapshot = () => {
      const current = context.getState();
           const membership = current.session?.memberships?.find(m => m.organisationId === current.organisationId);
           const projects = current.ready && current.session && current.organisationId && ['owner','admin','member','viewer'].includes(membership?.role)
        ? (current.projects || []).filter(p => p.id && (!p.organisationId || p.organisationId === current.organisationId)) : [];
      return { ...current, projects, selected: projects.find(p => p.id === current.selectedProjectId) };
    };
    const scopeKey = current => JSON.stringify([current.session?.userId, current.organisationId, current.session?.memberships, current.ready, current.mode, current.selectedProjectId]);
    // Options owned by the projects module ("New project…", "Edit current project…").
    const isAction = option => typeof option?.value === 'string' && option.value.startsWith('__v1_');
    function bindSelect(select, current) {
      const entries = current.projects.length ? current.projects.map(p => [p.id, p.name]) : [['', current.ready ? 'No authorised projects' : 'Projects not loaded']];
      const options = [...(select.options || [])];
      if (JSON.stringify(options.filter(o => !isAction(o)).map(o => [o.value, o.textContent])) !== JSON.stringify(entries)) {
        const actions = options.filter(isAction);
        select.replaceChildren(...entries.map(([id, name]) => { const option = document.createElement('option'); option.value = id; option.textContent = name; return option; }), ...actions);
      }
      select.value = current.selected?.id || '';
      // An account with no projects must still reach "New project…".
      select.disabled = !current.ready;
      if (handlers.has(select)) return;
      const previous = select.onchange;
      const handler = async event => {
        const start = snapshot(), token = ++selectionGeneration, id = select.value;
        if (disposed) return;
        if (!start.projects.some(p => p.id === id)) {
          // Not a project: hand New/Edit entries to the handler installed before ours.
          if (typeof previous === 'function' && id.startsWith('__v1_')) return previous.call(select, event);
          return;
        }
        try { await context.selectProject(id); }
        catch {
          if (!disposed && token === selectionGeneration && scopeKey(snapshot()) === scopeKey(start) && select.isConnected) {
            global.showToast?.('Project selection was not changed. Please retry.');
          }
        } finally {
          if (!disposed && token === selectionGeneration && scopeKey(snapshot()) === scopeKey(start)) reconcile();
        }
      };
      select.onchange = handler;
      handlers.set(select, { previous, handler });
    }
    let dashboardSignature = '', serverKey = '', serverDashboard = null, serverDefs = null, serverState = 'idle';
    function loadServerDashboard(current) {
      const key = scopeKey(current);
      if (key === serverKey) return;
      if (typeof context.read !== 'function') { serverKey = key; serverState = 'unavailable'; return; }
      serverKey = key; serverDashboard = null; serverDefs = null; serverState = 'loading';
      Promise.resolve().then(() => Promise.all([context.read('/role-dashboard'), context.read('/toolbox/definitions').catch(() => null)])).then(([dash, defs]) => {
        if (disposed || serverKey !== key) return;
        serverDashboard = dash?.data ?? dash; serverDefs = Array.isArray(defs?.data ?? defs) ? (defs?.data ?? defs) : null; serverState = 'ready'; dashboardSignature = ''; reconcile();
      }).catch(() => { if (disposed || serverKey !== key) return; serverState = 'failed'; dashboardSignature = ''; reconcile(); });
    }
    function renderIconFlow({ d, current, discovery, section, add, button, capturedScope }) {
      section.classList.add('icf');
      const el = (tag, cls, parent, value) => { const n = document.createElement(tag); if (cls) n.className = cls; if (value !== undefined && value !== null) n.textContent = String(value); if (parent) parent.append(n); return n; };
      const withIcon = (parent, name, size = 24, cls = 'icf-ic') => { const wrap = el('span', cls, null); const svg = iconNode(name, size); if (svg) wrap.append(svg); parent.prepend(wrap); return wrap; };
      const live = () => { const now = snapshot(); return !disposed && now.ready && capturedScope === scopeKey(now) ? now : null; };
      const defs = new Map((serverDefs || []).map(t => [t.id, t]));
      const bird = global.ArchitexBird;
      let tour = null; try { tour = bird && typeof bird.tourFor === 'function' ? bird.tourFor(d.profileRole, d.toolbox || []) : null; } catch { tour = null; }
      let birdState = null; try { birdState = bird && typeof bird.state === 'function' ? bird.state() : null; } catch { birdState = null; }

      // Hero: who you are and which project you are in.
      const hero = el('header', 'icf-hero', section);
      const who = el('div', 'icf-who', hero);
      el('h1', 'icf-kicker', who, 'Command Centre');
      const title = el('h2', 'icf-role', who, d.label); title.dataset.roleTitle = '';
      withIcon(title, iconName(d.profileRole === 'architect' ? 'drawing' : d.profileRole), 28, 'icf-ic icf-ic-role');
      el('p', 'icf-focus', who, d.focus);
      el('p', 'icf-member', who, 'Membership: ' + d.membershipRole + (d.platformAdmin ? ' · Platform administrator' : ''));
      const projectCard = el('div', 'icf-project', hero); projectCard.dataset.iconflowProject = '';
      const ptop = el('div', 'icf-project-top', projectCard);
      withIcon(ptop, 'projects', 22);
      const ptext = el('div', 'icf-project-text', ptop);
      el('h2', 'icf-label', ptext, 'Authorised project');
      const project = current.selected;
      el('p', 'icf-project-name', ptext, project ? field(project.name) : 'No authorised project selected');
      if (project) el('p', 'icf-project-meta', ptext, 'Phase: ' + field(project.phase) + ' · Municipality: ' + field(project.municipality));
      else el('p', 'icf-project-meta', ptext, 'Pick a project or start a new one. Tools save to the active project.');
      const pact = el('div', 'icf-project-actions', projectCard);
      const visibleSelect = () => all('.project-select').find(s => s.offsetParent !== null) || one('.project-select');
      const newBtn = button('New project', () => {
        const sel = visibleSelect(); if (!sel) return false;
        const opt = [...sel.options].find(o => o.value === '__v1_new_project__');
        if (!opt) { global.showToast?.('Creating projects is not available for your membership.'); return false; }
        sel.value = '__v1_new_project__'; sel.dispatchEvent(new Event('change', { bubbles: true })); return true;
      }, pact); newBtn.classList.add('icf-btn-primary'); newBtn.dataset.iconflowAction = 'new-project'; withIcon(newBtn, 'action', 18);
      const switchBtn = button(current.projects.length > 1 ? 'Switch project' : 'Project list', () => { const sel = visibleSelect(); if (!sel) return false; sel.scrollIntoView({ block: 'center' }); sel.focus(); try { sel.showPicker?.(); } catch {} return true; }, pact);
      switchBtn.dataset.iconflowAction = 'switch-project'; withIcon(switchBtn, 'menu', 18);

      // Number tiles.
      const kpis = el('div', 'role-dashboard-kpis icf-kpis', section);
      const kpiAction = key => /project/.test(key) ? () => global.openGlobal?.('projects') : /inbox/.test(key) ? () => global.openGlobal?.('inbox') : /rfi/.test(key) && discovery?.allowed?.('issues_rfis') ? now => global.openTool?.('issues_rfis', now.mode) : null;
      for (const k of d.kpis || []) {
        const act = kpiAction(String(k.key));
        const card = act ? button('', act, kpis) : el('div', '', kpis);
        card.className = 'role-kpi icf-kpi' + (act ? ' icf-kpi-link' : ''); card.dataset.kpi = k.key;
        const top = el('span', 'icf-kpi-top', card); withIcon(top, kpiIcon(k.key), 22);
        el('b', '', top, k.value === null ? '—' : String(k.value));
        el('span', 'icf-kpi-label', card, k.label);
      }

      // Workflow as numbered icon steps. A step opens its tool when the guide's step for this role lines up with it.
      const tourStages = tour && Array.isArray(tour.stages) ? tour.stages : [];
      // The guide's steps are the clickable flow; when the server's workflow lines up with them its wording is kept, else the guide's titles are used.
      const steps = tourStages.length && tourStages.length !== (d.workflow || []).length ? tourStages.map(st => st.title) : (d.workflow || []);
      const wfBlock = el('section', 'icf-block icf-flow', section);
      const wfHead = el('div', 'icf-head', wfBlock);
      el('h2', '', wfHead, 'Your workflow');
      el('p', 'icf-sub', wfHead, steps.length + ' steps. Tap a step to open the tool for it.');
      const ol = el('ol', 'role-workflow icf-steps', wfBlock);
      const stages = tour && Array.isArray(tour.stages) && tour.stages.length === steps.length ? tour.stages : null;
      const doneCount = birdState && birdState.phase === 'done' ? steps.length : birdState && birdState.phase === 'stage' ? Number(birdState.stage) || 0 : -1;
      steps.forEach((stepText, i) => {
        const li = el('li', 'icf-step', ol);
        const stage = stages ? stages[i] : null;
        const state = doneCount < 0 ? '' : i < doneCount ? 'done' : i === doneCount ? 'now' : '';
        if (state) li.dataset.state = state;
        const badge = el('span', 'icf-step-n', li, i + 1);
        const ic = el('span', 'icf-step-ic', li); const svg = iconNode(stage ? iconName(stage.tool || stage.ws) : 'workflow', 26); if (svg) ic.append(svg);
        el('span', 'icf-step-t', li, stepText);
        if (state === 'done') badge.textContent = '✓';
        if (stage) {
          li.dataset.stageTool = stage.tool || stage.ws;
          li.tabIndex = 0; li.setAttribute('role', 'button');
          const go = () => { if (!live()) return; const target = stage.tool ? section.querySelector('a[data-tool="' + stage.tool + '"][href]') : section.querySelector('button[data-workspace="' + stage.ws + '"]'); if (target) target.click(); else global.showToast?.('That tool is not available with your membership.'); };
          li.onclick = go; li.onkeydown = e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } };
        }
      });

      // Toolbox: icon tiles with filter chips.
      const ids = d.toolbox || [];
      const tbBlock = el('section', 'icf-block', section);
      const tbHead = el('div', 'icf-head', tbBlock);
      el('h2', '', tbHead, 'Your toolbox (' + ids.length + ')');
      el('p', 'icf-sub', tbHead, 'Calculators and documents for your role. Each opens on its own page and saves to the active project.');
      const cats = []; for (const id of ids) { const c = defs.get(id)?.category || 'other'; if (!cats.includes(c)) cats.push(c); }
      const chips = el('div', 'icf-chips', tbBlock); chips.setAttribute('role', 'toolbar'); chips.setAttribute('aria-label', 'Filter tools');
      const box = el('div', 'role-dashboard-group icf-tiles', tbBlock); box.dataset.roleToolbox = '';
      const setFilter = cat => { for (const c of chips.children) c.setAttribute('aria-pressed', String(c.dataset.cat === cat)); for (const a of box.querySelectorAll('[data-tool]')) a.hidden = cat !== 'all' && a.dataset.cat !== cat; };
      if (cats.length > 1) for (const cat of ['all', ...cats]) { const n = cat === 'all' ? ids.length : ids.filter(id => (defs.get(id)?.category || 'other') === cat).length; const chip = el('button', 'icf-chip', chips, (cat === 'all' ? 'All' : categoryLabel(cat)) + ' ' + n); chip.type = 'button'; chip.dataset.cat = cat; chip.setAttribute('aria-pressed', String(cat === 'all')); chip.onclick = () => setFilter(cat); }
      else chips.remove();
      for (const id of ids) {
        const def = defs.get(id); const a = el('a', 'btn icf-tile', box); a.dataset.tool = id; a.dataset.cat = def?.category || 'other';
        const ic = el('span', 'icf-tile-ic', a); const svg = iconNode(iconName(id, def?.category), 28); if (svg) ic.append(svg);
        el('span', 'icf-tile-name', a, def?.name || id);
        el('span', 'icf-tile-cat', a, categoryLabel(def?.category));
        if (def?.route) a.href = def.route; else { a.setAttribute('aria-disabled', 'true'); a.title = 'Not available with your membership'; }
      }
      if (!ids.length) el('p', '', box, 'No toolbox tools are assigned to this role.');

      // Workspaces grouped by stage, as icon tiles.
      const assigned = new Set(d.workspaces || []);
      const tools = discovery ? discovery.getCatalogue().filter(t => discovery.allowed(t.id) && assigned.has(t.id)) : [];
      const groups = new Map(); for (const tool of tools) { const stage = field(tool.stage, 'Other workspaces'); if (!groups.has(stage)) groups.set(stage, []); groups.get(stage).push(tool); }
      const wsBlock = el('section', 'icf-block', section);
      const wsHead = el('div', 'icf-head', wsBlock);
      el('h2', '', wsHead, 'Your workspaces (' + tools.length + ')');
      el('p', 'icf-sub', wsHead, 'Shared project areas: documents, RFIs, compliance, money and site.');
      const wsGrid = el('div', 'icf-ws', wsBlock);
      for (const [stage, list] of groups) {
        const group = el('div', 'role-dashboard-group icf-ws-group', wsGrid); el('h3', '', group, stage);
        for (const tool of list) { const b = button(field(tool.name, tool.id), now => discovery.allowed(tool.id) ? global.openTool?.(tool.id, now.mode) : false, group); b.dataset.workspace = tool.id; b.classList.add('icf-ws-btn'); withIcon(b, iconName(tool.id), 20); }
      }
      if (!groups.size) el('p', '', wsBlock, 'No authorised workspaces loaded.');

      // People, attention and recent runs side by side.
      const lower = el('div', 'icf-lower', section);
      if ((d.counterparts || []).length) {
        const blk = el('section', 'icf-block', lower); el('h2', '', el('div', 'icf-head', blk), 'Who you work with');
        const list = el('ul', 'role-counterparts icf-rows', blk);
        for (const c of d.counterparts) {
          const li = el('li', 'icf-row', list); li.dataset.counterpart = c.role;
          el('span', 'icf-avatar', li, initials(c.label));
          const t = el('span', 'icf-row-t', li); el('b', '', t, c.label); el('span', '', t, c.relation);
          if (c.onYourProjects !== null) el('span', 'icf-pill', li, c.onYourProjects + ' on your projects');
        }
      }
      const att = el('section', 'icf-block', lower); const attHead = el('div', 'icf-head', att); el('h2', '', attHead, 'Attention');
      if ((d.inbox || []).length) {
        const ul = el('ul', 'icf-rows', att);
        for (const item of d.inbox) {
          const li = el('li', 'icf-row icf-row-link', ul); li.tabIndex = 0; li.setAttribute('role', 'button');
          const ic = el('span', 'icf-row-ic', li); const svg = iconNode(eventIcon(item.eventType), 20); if (svg) ic.append(svg);
          const t = el('span', 'icf-row-t', li); el('b', '', t, item.title); el('span', '', t, shortDate(item.createdAt));
          el('span', 'icf-pill icf-pri-' + String(item.priority || '').replace(/[^a-z]/g, ''), li, item.priority);
          li.onclick = () => { if (live()) global.openGlobal?.('inbox'); }; li.onkeydown = e => { if (e.key === 'Enter') li.onclick(); };
        }
      } else el('p', 'icf-sub', att, 'No open inbox items assigned to you.');
      if ((d.recentRuns || []).length) {
        el('h3', 'icf-h3', att, 'Recent tool runs');
        const ul = el('ul', 'icf-rows', att);
        for (const r of d.recentRuns) {
          const def = defs.get(r.toolId); const li = el('li', 'icf-row', ul);
          const ic = el('span', 'icf-row-ic', li); const svg = iconNode(iconName(r.toolId, def?.category), 20); if (svg) ic.append(svg);
          const t = el('span', 'icf-row-t', li); el('b', '', t, def?.name || r.toolId); el('span', '', t, shortDate(r.createdAt));
          el('span', 'icf-pill icf-st-' + String(r.status || '').replace(/[^a-z]/g, ''), li, r.status);
          if (def?.route) { li.classList.add('icf-row-link'); li.tabIndex = 0; li.setAttribute('role', 'link'); li.onclick = () => { if (live()) global.location.assign(def.route); }; li.onkeydown = e => { if (e.key === 'Enter') li.onclick(); }; }
        }
      }
      const inboxBtn = button('Open native inbox', () => global.openGlobal?.('inbox'), att); inboxBtn.classList.add('icf-inbox-btn'); withIcon(inboxBtn, 'inbox', 18);
    }
    function renderDashboard(current) {
      const main = one('#main'); if (!main) return;
      const discovery = global.V1CloneRuntime?.controllers?.discovery;
      const model = dashboardModel(current, discovery);
      if (model.available) loadServerDashboard(current);
      const d = serverState === 'ready' && serverDashboard && !Array.isArray(serverDashboard) && typeof serverDashboard.profileRole === 'string' && Array.isArray(serverDashboard.workspaces) ? serverDashboard : null;
      const capturedScope = scopeKey(current);
      const signature = JSON.stringify([capturedScope, current.projects, model, serverState, d, serverDefs?.length]);
      if (main.querySelector('[data-role-dashboard]') && signature === dashboardSignature) return;
      dashboardSignature = signature;
      const section = document.createElement('section'); section.className = 'role-dashboard'; section.dataset.roleDashboard = d?.profileRole || 'none';
      const add = (tag, value, parent = section) => { const node = document.createElement(tag); node.textContent = value; parent.append(node); return node; };
      const button = (label, action, parent = section) => {
        const node = add('button', label, parent); node.type = 'button'; node.className = 'btn';
        node.onclick = () => { const now = snapshot(); if (disposed || !now.ready || !node.isConnected || capturedScope !== scopeKey(now)) return false; return action(now); };
        return node;
      };
      if (d) { renderIconFlow({ d, current, discovery, section, add, button, capturedScope }); main.replaceChildren(section); return; }
      add('h1', 'Command Centre');
      add('h2', d ? d.label : model.label).dataset.roleTitle = '';
      add('p', d ? d.focus : (serverState === 'failed' ? 'Your role dashboard could not be loaded. Showing membership guidance only.' : 'Guidance priority: ' + model.priority + '. Saved profile guidance does not grant authority.'));
      add('p', 'Membership: ' + model.membership + (d?.platformAdmin ? ' · Platform administrator' : ''));
      const project = current.selected;
      add('h2', 'Authorised project');
      add('p', project ? field(project.name) : current.ready ? 'No authorised project selected' : 'Projects not loaded');
      if (project) add('p', 'Phase: ' + field(project.phase) + ' · Municipality: ' + field(project.municipality));
      if (d) {
        const kpis = add('div', ''); kpis.className = 'role-dashboard-kpis';
        for (const k of d.kpis || []) { const card = add('div', '', kpis); card.className = 'role-kpi'; card.dataset.kpi = k.key; add('b', k.value === null ? '—' : String(k.value), card); add('span', k.label, card); }
        if ((d.workflow || []).length) { add('h2', 'Your workflow'); const ol = add('ol', ''); ol.className = 'role-workflow'; for (const step of d.workflow) add('li', step, ol); }
      }
      const assigned = d ? new Set(d.workspaces || []) : null;
      const tools = (discovery ? discovery.getCatalogue().filter(t => discovery.allowed(t.id) && (assigned ? assigned.has(t.id) : t.recommended === true)) : []);
      const groups = new Map(); for (const tool of tools) { const stage = field(tool.stage, 'Other workspaces'); if (!groups.has(stage)) groups.set(stage, []); groups.get(stage).push(tool); }
      if (!d) { const primary = tools[0]; add('h2', 'Primary available workspace'); if (primary) button('Open ' + field(primary.name, primary.id), now => discovery.allowed(primary.id) ? global.openTool?.(primary.id, now.mode) : false); else add('p', 'No recommended workspace is available in this scope. Discovery may be unavailable or no recommendation is authorised.'); }
      add('h2', d ? 'Your workspaces (' + tools.length + ')' : 'Recommended tool groups');
      for (const [stage, list] of groups) { const group = add('div', ''); group.className = 'role-dashboard-group'; add('h3', stage, group); for (const tool of list) button(field(tool.name, tool.id), now => discovery.allowed(tool.id) ? global.openTool?.(tool.id, now.mode) : false, group).dataset.workspace = tool.id; }
      if (!groups.size) add('p', d ? 'No authorised workspaces loaded.' : 'No authorised recommendations loaded.');
      if (d) {
        const defs = new Map((serverDefs || []).map(t => [t.id, t]));
        add('h2', 'Your toolbox (' + (d.toolbox || []).length + ')');
        const box = add('div', ''); box.className = 'role-dashboard-group'; box.dataset.roleToolbox = '';
        for (const id of d.toolbox || []) { const def = defs.get(id); const a = add('a', def?.name || id, box); a.className = 'btn'; a.dataset.tool = id; if (def?.route) a.href = def.route; else { a.setAttribute('aria-disabled', 'true'); a.title = 'Not available with your membership'; } }
        if (!(d.toolbox || []).length) add('p', 'No toolbox tools are assigned to this role.', box);
        if ((d.counterparts || []).length) {
          add('h2', 'Who you work with');
          const list = add('ul', ''); list.className = 'role-counterparts';
          for (const c of d.counterparts) add('li', c.label + ': ' + c.relation + (c.onYourProjects === null ? '' : ' (' + c.onYourProjects + ' on your projects)'), list).dataset.counterpart = c.role;
        }
        add('h2', 'Attention');
        if ((d.inbox || []).length) { const ul = add('ul', ''); for (const item of d.inbox) add('li', item.title + ' · ' + item.priority, ul); }
        else add('p', 'No open inbox items assigned to you.');
        if ((d.recentRuns || []).length) { add('h3', 'Recent tool runs'); const ul = add('ul', ''); for (const r of d.recentRuns) add('li', (defs.get(r.toolId)?.name || r.toolId) + ' · ' + r.status + ' · ' + r.createdAt.slice(0, 16), ul); }
      } else {
        add('h2', 'Attention'); add('p', 'Unavailable. Attention records are not loaded. No task, notification, payment or completion totals are inferred.');
      }
      button('Open native inbox', () => global.openGlobal?.('inbox'));
      main.replaceChildren(section);
    }
    function reconcile() {
      if (disposed) return;
      const current = snapshot(), route = view(), record = current.selected;
      const name = field(record?.name, current.ready ? 'Select a project' : 'Projects not loaded');
      const email = field(current.session?.email, 'Identity not loaded');
      const membership = current.session?.memberships?.find(m => m.organisationId === current.organisationId);
      text(one('.rail-user .user-copy b'), email);
      text(one('.rail-user .user-copy span'), field(membership?.role, 'Role not loaded'));
      text(one('.rail-user .avatar'), current.session?.email ? current.session.email.slice(0, 2).toUpperCase() : '—');
      for (const [node] of handlers) if (!node.isConnected) handlers.delete(node);
      all('.project-select').forEach(select => bindSelect(select, current));
      for (const item of all('#globalMenu .os-item')) {
        const action = item.getAttribute('onclick') || '';
        if (/openGlobal\(['"]projects['"]\)/.test(action)) text(item.querySelector('.os-meta'), current.ready ? current.projects.length : 'Not loaded');
        if (/openGlobal\(['"]tools['"]\)/.test(action)) {const discovery=global.V1CloneRuntime?.controllers?.discovery;text(item.querySelector('.os-meta'),discovery?discovery.getCatalogue().filter(t=>discovery.allowed(t.id)).length:'Unavailable');}
        if (/openGlobal\(['"](?:inbox|documents|finance)['"]\)/.test(action)) text(item.querySelector('.os-meta'), 'Not loaded');
      }
      if (route.mode === 'project') {
        text(one('#projectChip'), '● ' + name);
        text(one('#inspectSub'), name);
        // Preserve the breadcrumb's original bold node and hierarchy.
        const crumb = one('#breadcrumb');
        if (crumb && (route.global === 'projects' || route.tool)) {
          const lead = crumb.firstChild;
          if (lead?.nodeType === 3) lead.nodeValue = route.tool ? `Architex OS › Projects › ${name} › ` : 'Architex OS › Projects › ';
          if (!route.tool) text(crumb.querySelector('b'), name);
        }
        if (!route.tool) {
          text(one('#navigator .nav-title'), name);
          text(one('#navigator .nav-sub'), `${field(record?.municipality)} · Phase: ${field(record?.phase)}`);
          const mark = one('#navigator .nav-compact-mark'); if (mark) mark.title = name;
        }
      }
      // A mounted native RFI owns its records; the original registry still calls it a scaffold.
      // Only replace shell guidance once that actual workspace is present.
      if (current.ready && current.session && current.organisationId && record && route.mode === 'project' && route.tool === 'issues_rfis' && one('#main [data-rfi-tool]')) {
        text(one('#navigator .nav-note'), 'Review this project’s RFIs, responses and due dates. Creating, responding and closing require write permission and confirmation.');
        const body = one('#inspectBody');
        if (body && route.inspector === 'context') {
          if (!body.querySelector('[data-rfi-context]')) body.innerHTML = '<div class="inspect-note" data-rfi-context><b>Project RFI workspace</b><p>Review project questions and saved responses. The workspace shows the current loading and save status.</p></div><div class="inspect-block"><h4>Scope</h4><p data-rfi-scope></p></div><div class="inspect-block"><h4>Workflow boundary</h4><p>Create a question, record its response and close it with a reason. Write actions require authorised membership and explicit confirmation. These internal records do not constitute contractual notice or statutory approval.</p></div><div class="inspect-block"><h4>Feedback context</h4><p>Feedback includes this tool and the selected project.</p></div>';
          text(body.querySelector('[data-rfi-scope]'), name);
        } else if (body && route.inspector === 'activity') {
          if (!body.querySelector('[data-rfi-activity]')) body.innerHTML = '<div class="inspect-block" data-rfi-activity><h4>RFI activity</h4><p>Audit activity is not loaded in this inspector. Review recorded RFIs and responses in the workspace.</p></div>';
        }
      }
      // Other native module bodies and inspectors remain owned by their adapters.
      if (!route.tool) {
        all('#navigator .nav-row .badge').filter(n => /^\d+$/.test(n.textContent.trim()) && !n.parentElement.getAttribute('onclick')?.includes('openStandalone')).forEach(n => text(n, 'Not loaded'));
        if (route.global === 'projects') {
          text(one('#main .page-copy h1'), name);
          text(one('.project-hero h2'), name);
          text(one('.project-top p'), `${field(record?.location, 'Location not recorded')} · ${field(record?.clientName)} · ${field(record?.professionalName, 'Professional not recorded')}`);
          text(one('.project-top > .status'), 'Progress not loaded');
          const hero = one('.project-hero'); if (hero) hero.dataset.projectId = record?.id || '';
          all('.datum-card').forEach(card => {
            card.dataset.projectId = record?.id || '';
            allFrom(card, '.mini-row > span:first-child').forEach(n => text(n, 'Not loaded'));
          });
        }
        if (route.global === 'command') {
          renderDashboard(current);
        }
        if (route.global === 'inbox') all('#main .collab-card .mtg-badge').forEach(n => text(n, 'Not loaded'));
        if (['documents', 'finance'].includes(route.global)) text(one('#main .notice'), `${route.global === 'documents' ? 'Document records' : 'Finance and payment records'} are not loaded for this global scope.`);
        if (route.inspector === 'activity') {
          all('#inspectBody .activity-row').forEach(row => {
            text(row.querySelector('.activity-dot'), '—');
            text(row.querySelector('.activity-copy b'), 'Activity not loaded');
            text(row.querySelector('.activity-copy span'), 'No verified activity for this scope');
          });
        } else if (route.inspector === 'context' && route.mode === 'project') {
          all('#inspectBody .inspect-block').filter(block => block.querySelector('h4')?.textContent === 'Current scope').forEach(block => {
            const p = block.querySelector('p');
            if (!p) return;
            // Reuse the original line breaks; do not interpolate API values as HTML.
            const lines = [name, `Phase: ${field(record?.phase)} · Progress not loaded`, field(record?.municipality)];
            const nodes = [...p.childNodes].filter(n => n.nodeType === 3);
            if (nodes.length === 3) nodes.forEach((n, i) => { n.nodeValue = lines[i]; });
          });
        }
      }
    }
    const allFrom = (root, selector) => [...root.querySelectorAll(selector)];
    const unsubscribe = context.subscribe(reconcile);
    reconcile();
    return { reconcile, dispose() {
      if (disposed) return;
      disposed = true; selectionGeneration++; unsubscribe();
      for (const [node, { previous, handler }] of handlers) if (node.onchange === handler) node.onchange = previous;
      handlers.clear();
    } };
  }
  global.V1CloneShellData = { install, dashboardModel, priorities, iconName, categoryLabel };
})(window);
