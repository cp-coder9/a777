(function (global) {
  'use strict';
  class ApiError extends Error {
    constructor(status, payload) { super(payload?.error?.message || 'Request failed.'); this.status = status; this.code = payload?.error?.code || 'request_failed'; }
  }
  // A user can belong to several organisations: their own, and each project team they accepted an invitation to.
  // The active organisation is the one the shell works in; it is listed first in the session so every module that
  // reads memberships[0] follows it. Only an organisation the server lists for this user can be made active.
  const ACTIVE_ORG_KEY = 'architex.activeOrganisationId', SELECTED_PROJECT_KEY = 'architex.selectedProjectId';
  function store() { try { return global.localStorage || null; } catch (e) { return null; } }
  function preferActive(identity) {
    const id = store()?.getItem(ACTIVE_ORG_KEY);
    if (!id || !identity || !Array.isArray(identity.memberships)) return identity;
    const index = identity.memberships.findIndex(m => m && String(m.organisationId).toUpperCase() === String(id).toUpperCase());
    if (index <= 0) return identity;
    const memberships = identity.memberships.slice();
    memberships.unshift(memberships.splice(index, 1)[0]);
    return { ...identity, memberships };
  }
  function setActiveOrganisation(organisationId, projectId) {
    const s = store(); if (!s) return false;
    if (organisationId) s.setItem(ACTIVE_ORG_KEY, organisationId); else s.removeItem(ACTIVE_ORG_KEY);
    if (projectId) s.setItem(SELECTED_PROJECT_KEY, projectId); else s.removeItem(SELECTED_PROJECT_KEY);
    return true;
  }
  function preferredProject() { return store()?.getItem(SELECTED_PROJECT_KEY) || null; }
  class ApiClient {
    constructor(base = '/api/v1') { this.base = base; this.organisationId = null; this.csrfToken = null; }
    setOrganisation(id) { this.organisationId = id || null; }
    setCsrf(token) { this.csrfToken = token || null; }
    async request(method, path, body) {
      const headers = { Accept: 'application/json' };
      if (this.organisationId) headers['X-Organisation-Id'] = this.organisationId;
      if (body !== undefined) headers['Content-Type'] = 'application/json';
      if (!['GET', 'HEAD', 'OPTIONS'].includes(method) && this.csrfToken) headers['X-CSRF-Token'] = this.csrfToken;
      const response = await fetch(this.base + path, { method, headers, credentials: 'same-origin', body: body === undefined ? undefined : JSON.stringify(body) });
      const payload = await response.json().catch(() => null);
      if (!response.ok) throw new ApiError(response.status, payload);
      if (!payload || !Object.prototype.hasOwnProperty.call(payload, 'data')) {
        throw new ApiError(response.status, { error: { code: 'invalid_api_response', message: 'The server returned an invalid API response.' } });
      }
      if (method === 'GET' && path === '/session') return preferActive(payload.data);
      if (method === 'POST' && path === '/sessions' && payload.data && payload.data.identity) return { ...payload.data, identity: preferActive(payload.data.identity) };
      return payload.data;
    }
    get(path) { return this.request('GET', path); }
    post(path, body) { return this.request('POST', path, body); }
    put(path, body) { return this.request('PUT', path, body); }
    del(path, body) { return this.request('DELETE', path, body); }
  }
  global.ArchitexApi = Object.freeze({ ApiClient, ApiError, setActiveOrganisation, preferredProject });
})(window);
