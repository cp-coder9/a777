(function (root) {
  'use strict';
  // Production labels for the Workspace Tools registry.
  //
  // The immutable reference script still prints its prototype badges ("Live sample" /
  // "Scaffold") from the static TOOLS table. Those words are wrong in production: the
  // server decides each workspace's real status (GET /api/v1/tools: live, limited or
  // integration_required, with evidence) and which workspaces the signed-in role is
  // assigned. This module replaces every prototype badge with the server status, hides
  // workspaces that are not assigned to the role, and rewrites the prototype copy.
  const doc = root.document;
  const LABEL = { live: 'Live', limited: 'Limited', integration_required: 'Needs integration' };
  const ROLE_COPY = 'The workspaces assigned to your role. Status comes from the server: Live, Limited or Needs integration.';
  const COPY = [
    [/Every current and planned (?:capability|tool) is (?:listed|represented)\.[^\n]*/g, ROLE_COPY],
    [/Live modules and future integration scaffolds share one navigation, context and iconography contract\./g, 'Every workspace below is assigned to your role and uses the same navigation and project context.'],
    [/Complete workspace tool registry/g, 'Your workspace tools'],
    [/Functional sample integrated/g, 'Live'],
    [/Scaffold awaiting sample/g, 'Needs integration'],
    [/Awaiting functional sample integration/g, 'Needs integration']
  ];

  function install({ context }) {
    let catalogue = null, key = '', loading = null, disposed = false, applying = false;

    function scopeKey() {
      const s = context.getState();
      return JSON.stringify([s.organisationId || '', s.session && s.session.userId || '']);
    }

    async function load() {
      const s = context.getState();
      const k = scopeKey();
      if (!s.session || !s.organisationId) { catalogue = null; key = k; return; }
      if (k === key && catalogue) return;
      if (loading) return loading;
      loading = (async () => {
        try {
          const res = await root.fetch('/api/v1/tools', { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Organisation-Id': s.organisationId } });
          if (!res.ok) throw new Error('tools ' + res.status);
          const body = await res.json();
          const map = {};
          for (const t of (body.data || [])) map[t.id] = t;
          catalogue = map; key = k;
          if (typeof root.TOOLS === 'object') {
            for (const id of Object.keys(map)) if (root.TOOLS[id]) root.TOOLS[id].serverStatus = map[id].status;
          }
        } catch (e) { catalogue = null; }
        finally { loading = null; }
      })();
      return loading;
    }

    function toolIdOf(el) {
      const m = /openTool\('([a-z0-9_]+)'/.exec(el.getAttribute('onclick') || '');
      return m ? m[1] : null;
    }

    function apply() {
      if (disposed || applying || !catalogue) return;
      applying = true;
      try {
        for (const row of doc.querySelectorAll('[onclick*="openTool("]')) {
          const id = toolIdOf(row);
          if (!id) continue;
          const t = catalogue[id];
          if (!t || t.assigned === false) {
            if (row.style.display !== 'none') { row.style.display = 'none'; row.setAttribute('data-role-hidden', 'true'); }
            continue;
          }
          const label = LABEL[t.status] || 'Needs integration';
          row.classList.remove('scaffold');
          row.setAttribute('data-server-status', t.status);
          for (const badge of row.querySelectorAll('.registry-status, .badge')) {
            if (badge.textContent !== label) badge.textContent = label;
            badge.classList.remove('scaffold');
            badge.setAttribute('title', t.evidence || label);
            badge.setAttribute('data-server-status', t.status);
          }
          if (!row.querySelector('.registry-status, .badge') && t.status !== 'live' && row.classList.contains('nav-row')) {
            const b = doc.createElement('span'); b.className = 'badge'; b.textContent = label; b.title = t.evidence || label;
            b.setAttribute('data-server-status', t.status); row.appendChild(b);
          }
        }
        // Hide group headings and groups whose every workspace is hidden.
        for (const group of doc.querySelectorAll('.registry-group, .nav-group')) {
          const rows = group.querySelectorAll('[onclick*="openTool("]');
          if (rows.length && [...rows].every(r => r.style.display === 'none')) group.style.display = 'none';
        }
        // Keep each group's "N tools" count equal to what the role can see.
        for (const el of doc.querySelectorAll('#main *')) {
          if (el.children.length || !/^\d+ tools?$/.test(el.textContent.trim())) continue;
          let box = el.parentElement;
          while (box && box.id !== 'main' && !box.querySelector('[onclick*="openTool("]')) box = box.parentElement;
          if (!box || box.id === 'main') continue;
          const rows = [...box.querySelectorAll('[onclick*="openTool("]')];
          const visible = rows.filter(r => r.style.display !== 'none').length;
          const text = visible + (visible === 1 ? ' tool' : ' tools');
          if (el.textContent !== text) el.textContent = text;
          if (visible === 0) box.style.display = 'none';
        }
        const walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT);
        let n;
        while ((n = walker.nextNode())) {
          let v = n.nodeValue;
          if (!v || !/Live sample|Scaffold|scaffold|Functional sample|Every current and planned|Complete workspace tool registry/.test(v)) continue;
          for (const [re, to] of COPY) v = v.replace(re, to);
          v = v.replace(/\bLive samples?\b/g, 'Live').replace(/\bScaffold\b/g, 'Needs integration').replace(/\bscaffolds?\b/g, 'integration items');
          if (v !== n.nodeValue) n.nodeValue = v;
        }
      } finally { applying = false; }
    }

    let queued = false;
    function schedule() {
      if (queued || disposed) return; queued = true;
      root.requestAnimationFrame(async () => { queued = false; if (scopeKey() !== key || !catalogue) await load(); apply(); });
    }

    const observer = new MutationObserver(() => { if (!applying) schedule(); });
    observer.observe(doc.body, { childList: true, subtree: true, characterData: false });
    const unsubscribe = typeof context.subscribe === 'function' ? context.subscribe(schedule) : null;
    schedule();
    return {
      refresh: async () => { key = ''; catalogue = null; await load(); apply(); },
      status: () => ({ loaded: !!catalogue, count: catalogue ? Object.keys(catalogue).length : 0 }),
      restore() { disposed = true; observer.disconnect(); if (typeof unsubscribe === 'function') unsubscribe(); }
    };
  }

  root.V1CloneProductionLabels = { install };
})(typeof window !== 'undefined' ? window : globalThis);
