/* Keeps the signed-in professional role as the shell's role. Opening a native workspace (XA, fee proposal and others)
   or a project used to switch the shell to the project's role or the Architect default for every role.
   The server's role-dashboard for the active organisation is the source of truth. */
(function () {
  'use strict';
  if (typeof window.renderAll !== 'function' || typeof state === 'undefined') return;
  let serverRole = null;
  const original = window.renderAll;
  window.renderAll = function () {
    if (serverRole && state.role !== serverRole) state.role = serverRole;
    return original.apply(this, arguments);
  };
  const json = function (r) { return r && r.ok ? r.json() : null; };
  fetch('/api/v1/session', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then(json)
    .then(function (s) {
      const all = (s && (s.data || s).memberships) || [];
      let active = null; try { active = window.localStorage.getItem('architex.activeOrganisationId'); } catch (e) {}
      const m = all.find(function (x) { return x && x.organisationId === active; }) || all[0];
      if (!m || !m.organisationId) return null;
      return fetch('/api/v1/role-dashboard', { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Organisation-Id': m.organisationId } });
    })
    .then(json)
    .then(function (j) {
      const role = j && (j.data || j).profileRole;
      if (!role) return;
      serverRole = role;
      state.roleLockedBy = 'server-profile';
      if (state.role !== role) window.renderAll();
    })
    .catch(function () {});
})();
