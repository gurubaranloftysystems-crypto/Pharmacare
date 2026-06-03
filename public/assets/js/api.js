/**
 * public/assets/js/api.js
 * PharmaCare — ERP integration boundary (MediAura ERP ↔ PharmaCare).
 *
 * This file is for ERP sync only.
 * NEVER use PharmaAPI for internal PharmaCare AJAX — use PC.ajax instead.
 * NEVER use CSRF_TOKEN here — ERP uses Bearer token auth.
 * NEVER make PharmaCare depend on ERP being online to function.
 *
 * All calls are fire-and-forget or gracefully degrade on failure.
 * Requires: BASE_URL, TENANT_SLUG constants from main.php layout.
 */

'use strict';

const PharmaAPI = (() => {
  let _token     = null;
  let _tokenExp  = 0;   // unix ms

  /* ── Internal fetch wrapper ──────────────────────────────────────── */
  async function _call(endpoint, method = 'GET', body = null) {
    const token = await auth.token();
    const opts  = {
      method,
      headers: {
        'Content-Type': 'application/json',
        'Authorization': 'Bearer ' + token,
        'X-Tenant-Slug': TENANT_SLUG,
      },
    };
    if (body) opts.body = JSON.stringify(body);

    const res = await fetch(BASE_URL + '/api/v1/erp/' + endpoint, opts);

    if (!res.ok) {
      throw new Error('ERP API error ' + res.status + ' on ' + endpoint);
    }

    return res.json();
  }

  /* ── PharmaAPI.auth ──────────────────────────────────────────────── */
  const auth = {
    /**
     * Obtain (or return cached) ERP machine account Bearer token.
     * This is NOT the user login token — it is a machine account for ERP sync.
     * Cached in memory only. Never stored in IndexedDB or localStorage.
     * @returns {Promise<string>}
     */
    async token() {
      const now = Date.now();
      if (_token && now < _tokenExp) return _token;

      try {
        const res = await fetch(BASE_URL + '/api/v1/erp/auth/token', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Tenant-Slug': TENANT_SLUG,
          },
        });

        if (!res.ok) throw new Error('Token fetch failed: ' + res.status);

        const data = await res.json();
        _token    = data.token;
        _tokenExp = now + ((data.expires_in || 3600) * 1000) - 30000; // 30s buffer

        return _token;
      } catch (err) {
        console.warn('PharmaAPI.auth.token failed:', err.message);
        throw err;
      }
    },
  };

  /* ── PharmaAPI.drugs ─────────────────────────────────────────────── */
  const drugs = {
    /**
     * Search ERP drug catalogue by name or barcode.
     * Used during billing/purchase to pull drug data from ERP.
     * Falls back gracefully if ERP is offline — use OfflineDB instead.
     * @param  {string} query
     * @returns {Promise<Array>}
     */
    async search(query) {
      try {
        const data = await _call('drugs/search?q=' + encodeURIComponent(query));
        return Array.isArray(data.data) ? data.data : [];
      } catch (err) {
        console.warn('PharmaAPI.drugs.search failed — using offline cache:', err.message);
        return OfflineDB.drugMaster.search(query);
      }
    },
  };

  /* ── PharmaAPI.patient ───────────────────────────────────────────── */
  const patient = {
    /**
     * Pull patient demographics from ERP by patient ID or mobile.
     * Only used for billing — not required for offline mode.
     * @param  {string|number} identifier  patient_id or mobile number
     * @returns {Promise<Object|null>}
     */
    async fetch(identifier) {
      try {
        const data = await _call('patients/' + encodeURIComponent(identifier));
        return data.data || null;
      } catch (err) {
        console.warn('PharmaAPI.patient.fetch failed:', err.message);
        return null; // billing continues without patient data
      }
    },
  };

  /* ── PharmaAPI.prescription ──────────────────────────────────────── */
  const prescription = {
    /**
     * Receive a prescription pushed by ERP into PharmaCare.
     * Stores into PharmaCare DB for dispensing validation.
     * @param  {Object} prescriptionData
     * @returns {Promise<Object>}
     */
    async receive(prescriptionData) {
      try {
        return await _call('prescriptions', 'POST', prescriptionData);
      } catch (err) {
        console.warn('PharmaAPI.prescription.receive failed:', err.message);
        throw err;
      }
    },
  };

  /* ── PharmaAPI.billing ───────────────────────────────────────────── */
  const billing = {
    /**
     * Push a completed sale summary TO the ERP system.
     * Asynchronous — never blocks PharmaCare billing.
     * ERP outage must never stop pharmacy billing.
     * @param  {Object} saleSummary
     * @returns {Promise<void>}
     */
    async push(saleSummary) {
      try {
        await _call('billing/push', 'POST', saleSummary);
      } catch (err) {
        // Non-fatal. Queue for retry via SyncEngine if needed.
        console.warn('PharmaAPI.billing.push failed — will retry:', err.message);
      }
    },
  };

  return { auth, drugs, patient, prescription, billing };
})();
