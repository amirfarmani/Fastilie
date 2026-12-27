/**
 * Fastilie Admin API Client Facade & Safe DOM Builder (Zero-Dependency).
 *
 * Provides one shared interface (`window.FastilieAPI`) for all admin screens and
 * third-party modules so CSRF headers, JSON error decoding, Re-Auth retries
 * (via admin-reauth.js), and XSS-safe DOM node creation stay consistent.
 */
(() => {
  'use strict';
  if (window.FastilieAPI) return;

  const csrf = () => String(window.FASTILIE_CSRF || (window.__FI_VE_BOOT__ && window.__FI_VE_BOOT__.csrf) || '');

  const makeError = (message, status, body) => {
    const err = new Error(message || 'خطا در انجام عملیات');
    err.status = status;
    err.code = (body && body.error) ? String(body.error) : 'request_failed';
    err.violations = Array.isArray(body && body.violations) ? body.violations : [];
    err.body = body || null;
    return err;
  };

  const parseJson = async (res) => {
    let data = null;
    try { data = await res.json(); } catch (_) { data = null; }
    if (!res.ok || !data || data.ok === false) {
      const msg = (data && (data.message || data.error)) || `خطای سرور (HTTP ${res.status})`;
      throw makeError(msg, res.status, data);
    }
    return data;
  };

  const get = async (url, params = null) => {
    let target = String(url || '');
    if (params && typeof params === 'object') {
      const qs = new URLSearchParams();
      Object.entries(params).forEach(([k, v]) => {
        if (v !== undefined && v !== null) qs.append(k, String(v));
      });
      const q = qs.toString();
      if (q) target += (target.includes('?') ? '&' : '?') + q;
    }
    const res = await fetch(target, {
      method: 'GET',
      headers: { 'Accept': 'application/json' },
    });
    return parseJson(res);
  };

  const post = async (url, payload = {}) => {
    const res = await fetch(String(url || ''), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': csrf(),
      },
      body: JSON.stringify(payload),
    });
    return parseJson(res);
  };

  const upload = async (url, formData) => {
    const res = await fetch(String(url || ''), {
      method: 'POST',
      headers: {
        'Accept': 'application/json',
        'X-CSRF-Token': csrf(),
      },
      body: formData,
    });
    return parseJson(res);
  };

  /**
   * XSS-safe DOM element builder (never uses innerHTML).
   * Usage: FastilieAPI.el('div', { className: 'fi-card', text: '...' }, [child1, child2])
   */
  const el = (tag, attrs = {}, children = []) => {
    const node = document.createElement(tag);
    if (attrs && typeof attrs === 'object') {
      Object.entries(attrs).forEach(([k, v]) => {
        if (v === undefined || v === null || v === false) return;
        if (k === 'text') { node.textContent = String(v); return; }
        if (k === 'className') { node.className = String(v); return; }
        if (k === 'style' && typeof v === 'string') { node.style.cssText = v; return; }
        if (k === 'dataset' && typeof v === 'object') {
          Object.entries(v).forEach(([dk, dv]) => { node.dataset[dk] = String(dv); });
          return;
        }
        if (k.startsWith('on') && typeof v === 'function') {
          node.addEventListener(k.slice(2).toLowerCase(), v);
          return;
        }
        node.setAttribute(k, v === true ? '' : String(v));
      });
    }
    const list = Array.isArray(children) ? children : [children];
    list.forEach((c) => {
      if (c === undefined || c === null || c === false) return;
      node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
    });
    return node;
  };

  window.FastilieAPI = Object.freeze({ csrf, get, post, upload, el });
})();
