// Organisation switcher and pending project-invitation strip for the main workspace (/).
// Bug 1 (role@1 run, 28 Dec 2026): joining another organisation's project took over the user's own workspace and
// there was no way to switch. The server now lists the user's own organisation first; this adds the switcher.
// Bug 2: invited users had no on-screen way to accept. This adds Accept invitation on every screen.
// /app (shell.js) carries the same two features in its own top bar.
(function (global) {
  'use strict';
  const doc = global.document;
  const ACTIVE_ORG_KEY = 'architex.activeOrganisationId';
  const esc = value => String(value ?? '').replace(/[&<>'"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[c]));
  const reload = () => global.ArchitexOrgSwitcher.reload();

  function toast(message) {
    if (typeof global.showToast === 'function') { global.showToast(message); return; }
    const node = doc.createElement('div');
    node.className = 'org-switcher-toast'; node.setAttribute('role', 'status'); node.textContent = message;
    doc.body.append(node); setTimeout(() => node.remove(), 4000);
  }

  function label(member) {
    const name = member.organisationName || `Organisation ${String(member.organisationId).slice(0, 6)}`;
    return `${name} · ${['owner', 'admin'].includes(member.role) ? 'your organisation' : 'project team'}`;
  }

  function renderSwitcher(session) {
    const memberships = (session?.memberships || []).filter(item => item?.organisationId);
    const topbar = doc.querySelector('.topbar');
    let wrap = doc.getElementById('organisationSwitcher');
    if (!topbar || memberships.length < 2) { wrap?.remove(); return; }
    if (!wrap) {
      wrap = doc.createElement('label');
      wrap.id = 'organisationSwitcher'; wrap.className = 'organisation-switcher';
      wrap.innerHTML = '<span class="sr-only">Organisation</span><select id="organisationSwitcherSelect" name="activeOrganisationId" aria-label="Switch organisation"></select>';
      const anchor = doc.getElementById('scopePill');
      if (anchor && anchor.parentElement === topbar) topbar.insertBefore(wrap, anchor); else topbar.append(wrap);
    }
    const select = wrap.querySelector('select');
    const active = memberships[0].organisationId;
    select.replaceChildren(...memberships.map(member => Object.assign(doc.createElement('option'), { value: member.organisationId, textContent: label(member) })));
    select.value = active;
    select.onchange = () => {
      if (!select.value || select.value === active) return;
      global.ArchitexApi?.setActiveOrganisation?.(select.value, null);
      reload();
    };
  }

  // The workspace re-renders #main on every navigation; put the strip back at the top each time it is wiped.
  let keeper = null, kept = null;
  function keepAttached(strip) {
    kept = strip;
    const host = doc.getElementById('main');
    if (keeper || !host || typeof MutationObserver !== 'function') return;
    keeper = new MutationObserver(() => { if (kept && !kept.isConnected && kept.dataset.closed !== '1') host.prepend(kept); });
    keeper.observe(host, { childList: true });
  }
  function renderInvitations(api, pending, accepted) {
    const host = doc.getElementById('main');
    let strip = doc.getElementById('invitationBanner');
    const items = Array.isArray(pending) ? pending : [];
    const done = Array.isArray(accepted) ? accepted : [];
    if (!host || (!items.length && !done.length)) { if (strip) { strip.dataset.closed = '1'; strip.remove(); } kept = null; return; }
    if (!strip) { strip = doc.createElement('section'); strip.id = 'invitationBanner'; strip.className = 'invitation-banner'; strip.setAttribute('aria-label', 'Project invitations'); }
    if (strip.parentElement !== host) host.prepend(strip);
    keepAttached(strip);
    strip.innerHTML = items.map(item => `<div class="invitation-row"><span><b>${esc(item.inviterEmail)}</b> invited you to <b>${esc(item.projectName)}</b> (${esc(item.organisationName)}) as ${esc(item.roleLabel)}.</span><button class="btn dark" type="button" data-accept-invitation="${esc(item.id)}">Accept invitation</button></div>`).join('')
      + done.map(item => `<div class="invitation-row accepted"><span>You joined <b>${esc(item.projectName)}</b>. Your own organisation stays your default; switch any time from the organisation menu.</span><button class="btn" type="button" data-open-invited-project="${esc(item.id)}">Open project</button><button class="btn ghost" type="button" data-dismiss-invitation="${esc(item.id)}">Dismiss</button></div>`).join('');
    strip.querySelectorAll('[data-accept-invitation]').forEach(button => button.onclick = async () => {
      const item = items.find(entry => entry.id === button.dataset.acceptInvitation); if (!item) return;
      button.disabled = true; button.textContent = 'Accepting…';
      try {
        await api.post(`/team-invitations/${encodeURIComponent(item.id)}/accept`);
        toast(`Invitation to ${item.projectName} accepted.`);
        renderInvitations(api, items.filter(entry => entry.id !== item.id), [...done, item]);
      } catch (error) { button.disabled = false; button.textContent = 'Accept invitation'; toast(error.message); }
    });
    strip.querySelectorAll('[data-open-invited-project]').forEach(button => button.onclick = () => {
      const item = done.find(entry => entry.id === button.dataset.openInvitedProject); if (!item) return;
      global.ArchitexApi?.setActiveOrganisation?.(String(item.organisationId).toUpperCase(), item.projectId);
      reload();
    });
    strip.querySelectorAll('[data-dismiss-invitation]').forEach(button => button.onclick = () => renderInvitations(api, items, done.filter(entry => entry.id !== button.dataset.dismissInvitation)));
  }

  async function boot() {
    if (!global.ArchitexApi?.ApiClient) return;
    const api = new global.ArchitexApi.ApiClient();
    let session;
    try { session = await api.get('/session'); } catch (error) { return; }
    const active = session?.memberships?.[0]?.organisationId;
    if (!active) return;
    api.setOrganisation(active); if (session.csrfToken) api.setCsrf(session.csrfToken);
    renderSwitcher(session);
    try { renderInvitations(api, await api.get('/team-invitations'), []); } catch (error) { /* no strip when the list cannot load */ }
  }

  global.ArchitexOrgSwitcher = { boot, renderSwitcher, renderInvitations, label, reload: () => global.location.reload(), ACTIVE_ORG_KEY };
  if (global.location?.pathname?.startsWith('/app')) return; // /app has its own copy in shell.js
  if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', () => setTimeout(boot, 0), { once: true }); else setTimeout(boot, 0);
})(window);
