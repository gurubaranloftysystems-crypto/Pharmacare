/**
 * public/assets/js/app.js
 * PharmaCare — core UI utilities, OfflineDB, SyncEngine.
 *
 * Depends on: jQuery 3.x, Bootstrap 4, and the JS constants
 * injected by app/Views/layouts/main.php:
 *   BASE_URL, OFFLINE_DB_NAME, OFFLINE_ENABLED,
 *   SYNC_INTERVAL_MS, TENANT_SLUG, CSRF_TOKEN
 *
 * Never read .env directly from JS.
 * Never use localStorage or sessionStorage.
 */

'use strict';

/* ── PC namespace ─────────────────────────────────────────────────────── */
const PC = (() => {

  /* ── PC.ajax ─────────────────────────────────────────────────────────── */
  const ajax = {
    /**
     * Build a full URL from a relative path.
     * Always use this — never hardcode BASE_URL in module JS.
     * @param  {string} path  e.g. 'drug/search'
     * @returns {string}
     */
    url(path) {
      return BASE_URL + '/' + path.replace(/^\//, '');
    },

    /**
     * CSRF-aware GET via jQuery AJAX.
     * @param  {string} path    Relative path (passed to ajax.url)
     * @param  {Object} data    Query params
     * @returns {jQuery.Deferred}
     */
    get(path, data = {}) {
      return $.ajax({
        url:      ajax.url(path),
        method:   'GET',
        data:     data,
        headers:  { 'X-Requested-With': 'XMLHttpRequest' },
        dataType: 'json',
      });
    },

    /**
     * CSRF-aware POST via jQuery AJAX.
     * @param  {string} path
     * @param  {Object|FormData} data
     * @returns {jQuery.Deferred}
     */
    post(path, data = {}) {
      const isFormData = data instanceof FormData;
      if (!isFormData) {
        data._csrf = CSRF_TOKEN;
      }
      return $.ajax({
        url:         ajax.url(path),
        method:      'POST',
        data:        data,
        headers:     { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': CSRF_TOKEN },
        dataType:    'json',
        contentType: isFormData ? false : 'application/x-www-form-urlencoded; charset=UTF-8',
        processData: !isFormData,
      });
    },
  };

  /* ── PC.toast ────────────────────────────────────────────────────────── */
  const toast = (() => {
    const AUTO_DISMISS_MS = 4000;

    function show(message, type = 'info') {
      const icons = { success: '✓', error: '✕', warning: '⚠', info: 'ℹ' };
      const $el = $('<div>')
        .addClass(`pc-toast ${type}`)
        .attr('role', 'alert')
        .html(`<span>${icons[type] || 'ℹ'}</span><span>${message}</span>`);

      $('#pc-toast-container').append($el);

      setTimeout(() => {
        $el.fadeOut(300, () => $el.remove());
      }, AUTO_DISMISS_MS);
    }

    return {
      success: (msg) => show(msg, 'success'),
      error:   (msg) => show(msg, 'error'),
      warning: (msg) => show(msg, 'warning'),
      info:    (msg) => show(msg, 'info'),
    };
  })();

  /* ── PC.form ─────────────────────────────────────────────────────────── */
  const form = {
    /**
     * Validate a form using HTML5 + Bootstrap 4 validation.
     * @param  {string} selector  jQuery selector e.g. '#myForm'
     * @returns {boolean}
     */
    validate(selector) {
      const $form = $(selector);
      if (!$form.length) return false;
      const el = $form[0];
      el.classList.add('was-validated');
      return el.checkValidity();
    },

    /**
     * Display server-side field errors under their inputs.
     * @param {Object} errorsObj  { fieldName: 'error message' }
     */
    showErrors(errorsObj) {
      Object.entries(errorsObj).forEach(([field, msg]) => {
        const $input = $(`[name="${field}"]`);
        $input.addClass('is-invalid');
        let $feedback = $input.siblings('.invalid-feedback');
        if (!$feedback.length) {
          $feedback = $('<div class="invalid-feedback">');
          $input.after($feedback);
        }
        $feedback.text(msg);
      });
    },

    /**
     * Populate a form with data object values.
     * Handles input, select, textarea.
     * @param {string} selector
     * @param {Object} dataObj
     */
    populate(selector, dataObj) {
      const $form = $(selector);
      Object.entries(dataObj).forEach(([key, val]) => {
        const $el = $form.find(`[name="${key}"]`);
        if ($el.is(':checkbox') || $el.is(':radio')) {
          $el.prop('checked', $el.val() == val);
        } else {
          $el.val(val);
        }
      });
    },

    /** Clear all validation state from a form. */
    reset(selector) {
      const $form = $(selector);
      $form[0].classList.remove('was-validated');
      $form.find('.is-invalid').removeClass('is-invalid');
      $form.find('.invalid-feedback').text('');
    },
  };

  /* ── PC.format ───────────────────────────────────────────────────────── */
  const format = {
    /**
     * Format a number as Indian currency ₹1,23,456.50
     * @param  {number} amount
     * @returns {string}
     */
    currency(amount) {
      const n = parseFloat(amount) || 0;
      return '₹' + n.toLocaleString('en-IN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      });
    },

    /**
     * Format ISO date string to DD-Mon-YYYY.
     * @param  {string} isoDate  e.g. '2025-12-31'
     * @returns {string}
     */
    date(isoDate) {
      if (!isoDate) return '—';
      const d = new Date(isoDate + 'T00:00:00');
      const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
      return `${String(d.getDate()).padStart(2,'0')}-${months[d.getMonth()]}-${d.getFullYear()}`;
    },

    /**
     * Return a CSS class string based on expiry date proximity.
     * @param  {string} isoDate
     * @returns {string}
     */
    expiryClass(isoDate) {
      if (!isoDate) return '';
      const today  = new Date();
      today.setHours(0, 0, 0, 0);
      const expiry = new Date(isoDate + 'T00:00:00');
      const days   = Math.floor((expiry - today) / 86400000);
      if (days < 0)  return 'pc-expiry-expired';
      if (days <= 30) return 'pc-expiry-danger';
      if (days <= 90) return 'pc-expiry-warn';
      return 'pc-expiry-ok';
    },

    /**
     * Return HTML badge string for a drug schedule type.
     * @param  {string} schedule  'OTC' | 'H' | 'H1' | 'X'
     * @returns {string}
     */
    scheduleBadge(schedule) {
      const map = {
        'OTC': ['badge-otc', 'OTC'],
        'H':   ['badge-h',  'Sch H'],
        'H1':  ['badge-h1', 'Sch H1'],
        'X':   ['badge-x',  'Sch X'],
      };
      const [cls, label] = map[schedule] || ['pc-badge-muted', schedule || '—'];
      return `<span class="pc-badge ${cls}">${label}</span>`;
    },
  };

  /* ── PC.confirm ──────────────────────────────────────────────────────── */
  const confirm = {
    /**
     * Show the Bootstrap 4 confirm modal.
     * @param {string}   message
     * @param {Function} callback  Called when user clicks Confirm
     */
    show(message, callback) {
      const $modal = $('#pcConfirmModal');
      $('#pcConfirmBody').text(message);
      $('#pcConfirmOkBtn').off('click').on('click', () => {
        $modal.modal('hide');
        if (typeof callback === 'function') callback();
      });
      $modal.modal('show');
    },

    /**
     * Pre-wired deactivate confirm with standard message.
     * @param {string}   name      Item name shown in message
     * @param {Function} callback
     */
    deactivate(name, callback) {
      confirm.show(
        `Are you sure you want to deactivate "${name}"? This cannot be undone without reactivating.`,
        callback
      );
    },
  };

  /* ── PC.loading ──────────────────────────────────────────────────────── */
  const loading = {
    show() { $('#pcLoadingOverlay').show(); },
    hide() { $('#pcLoadingOverlay').hide(); },
  };

  /* ── Sidebar toggle ──────────────────────────────────────────────────── */
  function initSidebar() {
    const $sidebar  = $('#pcSidebar');
    const $overlay  = $('<div class="pc-sidebar-overlay">').appendTo('body');

    $('#sidebarToggle').on('click', () => {
      $sidebar.toggleClass('open');
      $overlay.toggleClass('visible');
    });
    $overlay.on('click', () => {
      $sidebar.removeClass('open');
      $overlay.removeClass('visible');
    });
  }

  /* ── Public PC API ───────────────────────────────────────────────────── */
  return { ajax, toast, form, format, confirm, loading };
})();


/* ── OfflineDB ────────────────────────────────────────────────────────── */
const OfflineDB = (() => {
  let _db = null;
  const DB_VERSION = 1;

  /** All IndexedDB object store definitions */
  const STORES = [
    // Cache stores (read-only offline, pulled from server)
    { name: 'offline_drug_master',         keyPath: 'drug_id',    indexes: [
        { name: 'drug_name',    keyPath: 'drug_name',    unique: false },
        { name: 'generic_name', keyPath: 'generic_name', unique: false },
        { name: 'barcode',      keyPath: 'barcode',      unique: false },
    ]},
    { name: 'offline_batch_inventory',     keyPath: 'batch_id',   indexes: [
        { name: 'drug_id',     keyPath: 'drug_id',     unique: false },
        { name: 'expiry_date', keyPath: 'expiry_date', unique: false },
    ]},
    { name: 'offline_gst_config',          keyPath: 'id' },
    { name: 'offline_pharmacy_settings',   keyPath: 'id' },

    // Transaction stores (created offline, pushed to server)
    { name: 'offline_bills',               keyPath: 'local_uuid', indexes: [
        { name: 'sync_status', keyPath: 'sync_status', unique: false },
    ]},
    { name: 'offline_bill_items',          keyPath: 'local_uuid', indexes: [
        { name: 'bill_uuid',   keyPath: 'bill_uuid',   unique: false },
    ]},
    { name: 'offline_inventory_adjustments', keyPath: 'local_uuid' },

    // Sync engine stores (managed by SyncEngine only)
    { name: 'sync_queue',      keyPath: 'local_uuid', indexes: [
        { name: 'sync_status', keyPath: 'sync_status', unique: false },
        { name: 'priority',    keyPath: 'priority',    unique: false },
    ]},
    { name: 'sync_conflicts',  keyPath: 'id',    autoIncrement: true },
    { name: 'sync_sessions',   keyPath: 'id',    autoIncrement: true },
    { name: 'sync_audit',      keyPath: 'id',    autoIncrement: true },
    { name: 'sync_log',        keyPath: 'id',    autoIncrement: true },

    // Metadata stores
    { name: 'cache_metadata',         keyPath: 'store_name' },
    { name: 'data_freshness',         keyPath: 'key' },
    { name: 'offline_online_mapping', keyPath: 'local_uuid' },

    // Config stores
    { name: 'offline_config',  keyPath: 'key' },
    { name: 'offline_devices', keyPath: 'device_id' },
  ];

  /**
   * Open (or create) the IndexedDB database.
   * Creates all object stores if missing.
   * Must be called once on PWA startup before anything else.
   * @returns {Promise<IDBDatabase>}
   */
  function open() {
    if (_db) return Promise.resolve(_db);

    return new Promise((resolve, reject) => {
      const req = indexedDB.open(OFFLINE_DB_NAME, DB_VERSION);

      req.onupgradeneeded = (event) => {
        const db = event.target.result;
        STORES.forEach((storeDef) => {
          if (!db.objectStoreNames.contains(storeDef.name)) {
            const store = db.createObjectStore(storeDef.name, {
              keyPath:       storeDef.keyPath,
              autoIncrement: storeDef.autoIncrement || false,
            });
            (storeDef.indexes || []).forEach((idx) => {
              store.createIndex(idx.name, idx.keyPath, { unique: idx.unique });
            });
          }
        });
      };

      req.onsuccess = (event) => {
        _db = event.target.result;
        resolve(_db);
      };

      req.onerror = (event) => {
        console.error('OfflineDB open failed:', event.target.error);
        reject(event.target.error);
      };
    });
  }

  /** Internal helper: run an IDB transaction action. */
  function _tx(storeName, mode, action) {
    return open().then((db) => {
      return new Promise((resolve, reject) => {
        const tx    = db.transaction(storeName, mode);
        const store = tx.objectStore(storeName);
        const req   = action(store);
        if (req) {
          req.onsuccess = () => resolve(req.result);
          req.onerror   = () => reject(req.error);
        } else {
          tx.oncomplete = () => resolve();
          tx.onerror    = () => reject(tx.error);
        }
      });
    });
  }

  /* ── Drug Master ───────────────────────────────────────────────────── */
  const drugMaster = {
    /**
     * Search offline_drug_master by drug_name or generic_name.
     * Returns array, max 20 results.
     * @param  {string} query
     * @returns {Promise<Array>}
     */
    search(query) {
      const q = query.toLowerCase().trim();
      return open().then((db) => {
        return new Promise((resolve) => {
          const results = [];
          const tx      = db.transaction('offline_drug_master', 'readonly');
          const store   = tx.objectStore('offline_drug_master');
          const req     = store.openCursor();

          req.onsuccess = (event) => {
            const cursor = event.target.result;
            if (!cursor || results.length >= 20) {
              resolve(results);
              return;
            }
            const r = cursor.value;
            if (
              (r.drug_name    && r.drug_name.toLowerCase().includes(q)) ||
              (r.generic_name && r.generic_name.toLowerCase().includes(q))
            ) {
              results.push(r);
            }
            cursor.continue();
          };
          req.onerror = () => resolve([]);
        });
      });
    },

    /**
     * Lookup a drug by barcode.
     * @param  {string} barcode
     * @returns {Promise<Object|null>}
     */
    getByBarcode(barcode) {
      return open().then((db) => {
        return new Promise((resolve, reject) => {
          const tx    = db.transaction('offline_drug_master', 'readonly');
          const store = tx.objectStore('offline_drug_master');
          const idx   = store.index('barcode');
          const req   = idx.get(barcode);
          req.onsuccess = () => resolve(req.result || null);
          req.onerror   = () => reject(req.error);
        });
      });
    },
  };

  /* ── Stock ─────────────────────────────────────────────────────────── */
  const stock = {
    /**
     * Return the FEFO batch for a drug.
     * FEFO = earliest expiry_date with quantity > 0.
     * Never returns expired batches (expiry_date < today).
     * @param  {number} drugId
     * @returns {Promise<Object|null>}
     */
    getBatch(drugId) {
      const today = new Date().toISOString().split('T')[0];
      return open().then((db) => {
        return new Promise((resolve) => {
          const tx      = db.transaction('offline_batch_inventory', 'readonly');
          const store   = tx.objectStore('offline_batch_inventory');
          const idx     = store.index('drug_id');
          const req     = idx.openCursor(IDBKeyRange.only(drugId));
          let   best    = null;

          req.onsuccess = (event) => {
            const cursor = event.target.result;
            if (!cursor) {
              resolve(best);
              return;
            }
            const b = cursor.value;
            if (b.quantity > 0 && b.expiry_date >= today) {
              if (!best || b.expiry_date < best.expiry_date) {
                best = b;
              }
            }
            cursor.continue();
          };
          req.onerror = () => resolve(null);
        });
      });
    },

    /**
     * Decrement stock locally when item is added to an offline bill.
     * @param  {string|number} batchId
     * @param  {number}        qty
     * @returns {Promise<void>}
     */
    deduct(batchId, qty) {
      return open().then((db) => {
        return new Promise((resolve, reject) => {
          const tx    = db.transaction('offline_batch_inventory', 'readwrite');
          const store = tx.objectStore('offline_batch_inventory');
          const req   = store.get(batchId);

          req.onsuccess = () => {
            const batch = req.result;
            if (!batch) { reject(new Error('Batch not found: ' + batchId)); return; }
            batch.quantity = Math.max(0, batch.quantity - qty);
            const upd = store.put(batch);
            upd.onsuccess = () => resolve();
            upd.onerror   = () => reject(upd.error);
          };
          req.onerror = () => reject(req.error);
        });
      });
    },
  };

  /* ── Bills ─────────────────────────────────────────────────────────── */
  const bills = {
    /**
     * Save a bill to offline_bills with sync_status = 'pending'.
     * @param  {Object} billObj  Must include local_uuid
     * @returns {Promise<string>} local_uuid
     */
    save(billObj) {
      billObj.sync_status       = 'pending';
      billObj.created_offline_at = new Date().toISOString();
      billObj.synced_at          = null;
      return _tx('offline_bills', 'readwrite', (store) => store.put(billObj))
        .then(() => billObj.local_uuid);
    },

    /**
     * Save an array of bill items to offline_bill_items.
     * @param  {Array} items  Each must include local_uuid, bill_uuid
     * @returns {Promise<void>}
     */
    saveItems(items) {
      return open().then((db) => {
        return new Promise((resolve, reject) => {
          const tx    = db.transaction('offline_bill_items', 'readwrite');
          const store = tx.objectStore('offline_bill_items');
          items.forEach((item) => {
            item.created_offline_at = item.created_offline_at || new Date().toISOString();
            store.put(item);
          });
          tx.oncomplete = () => resolve();
          tx.onerror    = () => reject(tx.error);
        });
      });
    },

    /**
     * Return all bills where sync_status = 'pending'.
     * @returns {Promise<Array>}
     */
    pending() {
      return open().then((db) => {
        return new Promise((resolve, reject) => {
          const tx    = db.transaction('offline_bills', 'readonly');
          const store = tx.objectStore('offline_bills');
          const idx   = store.index('sync_status');
          const req   = idx.getAll('pending');
          req.onsuccess = () => resolve(req.result || []);
          req.onerror   = () => reject(req.error);
        });
      });
    },
  };

  /* ── Settings ──────────────────────────────────────────────────────── */
  const settings = {
    /**
     * Return the single pharmacy settings row.
     * @returns {Promise<Object|null>}
     */
    get() {
      return open().then((db) => {
        return new Promise((resolve, reject) => {
          const tx    = db.transaction('offline_pharmacy_settings', 'readonly');
          const store = tx.objectStore('offline_pharmacy_settings');
          const req   = store.get(1);
          req.onsuccess = () => resolve(req.result || null);
          req.onerror   = () => reject(req.error);
        });
      });
    },
  };

  /* ── Crypto ────────────────────────────────────────────────────────── */
  const crypto = (() => {
    let _key = null;

    async function _deriveKey() {
      if (_key) return _key;
      const deviceUuid  = (await _getDeviceUuid());
      const rawMaterial = new TextEncoder().encode(TENANT_SLUG + ':' + deviceUuid);
      const salt        = new TextEncoder().encode('pharmacare-salt-v1');
      const baseKey     = await window.crypto.subtle.importKey(
        'raw', rawMaterial, { name: 'PBKDF2' }, false, ['deriveKey']
      );
      _key = await window.crypto.subtle.deriveKey(
        { name: 'PBKDF2', salt, iterations: 100000, hash: 'SHA-256' },
        baseKey,
        { name: 'AES-GCM', length: 256 },
        false,
        ['encrypt', 'decrypt']
      );
      return _key;
    }

    async function _getDeviceUuid() {
      // Stored only in IndexedDB (not localStorage)
      const existing = await _tx('offline_devices', 'readonly', (s) => s.get('self'));
      if (existing && existing.device_uuid) return existing.device_uuid;
      const uuid = ([1e7] + -1e3 + -4e3 + -8e3 + -1e11).replace(/[018]/g, (c) =>
        (c ^ window.crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16)
      );
      await _tx('offline_devices', 'readwrite', (s) => s.put({ device_id: 'self', device_uuid: uuid }));
      return uuid;
    }

    /**
     * Encrypt plaintext string using AES-GCM 256-bit.
     * Key derived from TENANT_SLUG + device_uuid via PBKDF2.
     * Key lives in memory only — never stored.
     * @param  {string} plaintext
     * @returns {Promise<string>}  base64-encoded ciphertext (iv + data)
     */
    async function encrypt(plaintext) {
      const key = await _deriveKey();
      const iv  = window.crypto.getRandomValues(new Uint8Array(12));
      const enc = await window.crypto.subtle.encrypt(
        { name: 'AES-GCM', iv },
        key,
        new TextEncoder().encode(plaintext)
      );
      const combined = new Uint8Array(iv.byteLength + enc.byteLength);
      combined.set(iv, 0);
      combined.set(new Uint8Array(enc), iv.byteLength);
      return btoa(String.fromCharCode(...combined));
    }

    /**
     * Decrypt a previously encrypted ciphertext string.
     * @param  {string} ciphertext  base64-encoded (iv + data)
     * @returns {Promise<string>}
     */
    async function decrypt(ciphertext) {
      const key      = await _deriveKey();
      const combined = Uint8Array.from(atob(ciphertext), (c) => c.charCodeAt(0));
      const iv       = combined.slice(0, 12);
      const data     = combined.slice(12);
      const dec      = await window.crypto.subtle.decrypt(
        { name: 'AES-GCM', iv },
        key,
        data
      );
      return new TextDecoder().decode(dec);
    }

    return { encrypt, decrypt };
  })();

  return { open, drugMaster, stock, bills, settings, crypto };
})();


/* ── SyncEngine ───────────────────────────────────────────────────────── */
const SyncEngine = (() => {
  const RETRY_DELAYS_MS = [30000, 60000, 120000, 300000]; // exponential backoff

  /**
   * Add an item to the sync queue.
   * @param {string} type         'bill' | 'adjustment'
   * @param {string} referenceId  local_uuid of the source record
   * @param {Object} payload      Full data to push to server
   * @returns {Promise<void>}
   */
  async function queue(type, referenceId, payload) {
    const priority = _priority(type, payload);
    const item = {
      local_uuid:         _uuid(),
      type:               type,
      reference_id:       referenceId,
      payload:            await OfflineDB.crypto.encrypt(JSON.stringify(payload)),
      sync_status:        'pending',
      priority:           priority,
      retry_count:        0,
      created_offline_at: new Date().toISOString(),
      synced_at:          null,
    };
    await OfflineDB.open();
    return new Promise((resolve, reject) => {
      const req = indexedDB.open(OFFLINE_DB_NAME);
      req.onsuccess = (e) => {
        const db    = e.target.result;
        const tx    = db.transaction('sync_queue', 'readwrite');
        const store = tx.objectStore('sync_queue');
        const put   = store.put(item);
        put.onsuccess = () => resolve();
        put.onerror   = () => reject(put.error);
      };
    });
  }

  /**
   * Process all pending sync_queue items — push to server.
   * On success: updates sync_status = 'synced', writes online_id.
   * On failure: increments retry_count, sets sync_status = 'failed'.
   * @returns {Promise<void>}
   */
  async function flush() {
    if (!navigator.onLine) return;

    const db = await OfflineDB.open();
    const pending = await _getPendingQueue(db);

    for (const item of pending) {
      try {
        const payload = JSON.parse(await OfflineDB.crypto.decrypt(item.payload));
        const res     = await fetch(BASE_URL + '/api/v1/sync/' + item.type, {
          method:  'POST',
          headers: {
            'Content-Type':    'application/json',
            'X-Tenant-Slug':   TENANT_SLUG,
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: JSON.stringify({ reference_id: item.reference_id, payload }),
        });

        if (!res.ok) throw new Error('HTTP ' + res.status);

        const data = await res.json();
        await _updateQueueItem(db, item.local_uuid, {
          sync_status: 'synced',
          synced_at:   new Date().toISOString(),
          online_id:   data.data && data.data.id ? data.data.id : null,
        });
      } catch (err) {
        const retryCount = (item.retry_count || 0) + 1;
        await _updateQueueItem(db, item.local_uuid, {
          sync_status: 'failed',
          retry_count: retryCount,
          last_error:  err.message,
        });
      }
    }

    _updateSyncPanel();
  }

  /**
   * Return current sync status.
   * @returns {Promise<{pending: number, failed: number, lastSync: string|null, isOnline: boolean}>}
   */
  async function status() {
    const db = await OfflineDB.open();
    const [pending, failed] = await Promise.all([
      _countByStatus(db, 'pending'),
      _countByStatus(db, 'failed'),
    ]);
    return {
      pending,
      failed,
      lastSync: localStorage ? null : null, // lastSync tracked in cache_metadata
      isOnline: navigator.onLine,
    };
  }

  /**
   * Pull drug master, inventory, and settings from server into IndexedDB.
   * @returns {Promise<void>}
   */
  async function pullCache() {
    if (!navigator.onLine) return;

    const endpoints = [
      { url: '/api/v1/sync/drugs',     store: 'offline_drug_master',       key: 'drug_id'   },
      { url: '/api/v1/sync/inventory', store: 'offline_batch_inventory',    key: 'batch_id'  },
      { url: '/api/v1/sync/settings',  store: 'offline_pharmacy_settings',  key: 'id'        },
    ];

    const db = await OfflineDB.open();

    for (const ep of endpoints) {
      try {
        const res  = await fetch(BASE_URL + ep.url, {
          headers: { 'X-Tenant-Slug': TENANT_SLUG, 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!res.ok) continue;
        const data = await res.json();
        if (!data.success || !Array.isArray(data.data)) continue;

        const tx    = db.transaction(ep.store, 'readwrite');
        const store = tx.objectStore(ep.store);
        data.data.forEach((row) => store.put(row));
        await new Promise((r, j) => { tx.oncomplete = r; tx.onerror = j; });
      } catch (e) {
        console.warn('pullCache failed for', ep.url, e);
      }
    }
  }

  /* ── Internal helpers ──────────────────────────────────────────────── */
  function _priority(type, payload) {
    if (type === 'bill' && payload && payload.schedule === 'H') return 1;
    if (type === 'bill')       return 2;
    if (type === 'adjustment') return 3;
    return 4;
  }

  function _uuid() {
    return ([1e7] + -1e3 + -4e3 + -8e3 + -1e11).replace(/[018]/g, (c) =>
      (c ^ window.crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16)
    );
  }

  function _getPendingQueue(db) {
    return new Promise((resolve, reject) => {
      const tx    = db.transaction('sync_queue', 'readonly');
      const store = tx.objectStore('sync_queue');
      const idx   = store.index('sync_status');
      const req   = idx.getAll('pending');
      req.onsuccess = () => resolve((req.result || []).sort((a, b) => a.priority - b.priority));
      req.onerror   = () => reject(req.error);
    });
  }

  function _countByStatus(db, statusVal) {
    return new Promise((resolve) => {
      const tx    = db.transaction('sync_queue', 'readonly');
      const store = tx.objectStore('sync_queue');
      const idx   = store.index('sync_status');
      const req   = idx.count(statusVal);
      req.onsuccess = () => resolve(req.result || 0);
      req.onerror   = () => resolve(0);
    });
  }

  function _updateQueueItem(db, localUuid, changes) {
    return new Promise((resolve, reject) => {
      const tx    = db.transaction('sync_queue', 'readwrite');
      const store = tx.objectStore('sync_queue');
      const req   = store.get(localUuid);
      req.onsuccess = () => {
        const item = Object.assign(req.result || {}, changes);
        const upd  = store.put(item);
        upd.onsuccess = () => resolve();
        upd.onerror   = () => reject(upd.error);
      };
      req.onerror = () => reject(req.error);
    });
  }

  async function _updateSyncPanel() {
    const s = await status();
    $('#pcSyncPending').text(s.pending);
    $('#pcSyncFailed').text(s.failed || '—');
    $('#pcSyncLast').text(new Date().toLocaleTimeString());
    $('#pc-sync-queue-count').text(s.pending > 0 ? s.pending + ' pending' : '');
  }

  return { queue, flush, status, pullCache };
})();


/* ── Online / Offline event listeners ─────────────────────────────────── */
(function initNetworkListeners() {
  function setOnline() {
    $('#pc-offline-bar').hide();
    $('#pcOnlineIndicator').removeClass('offline').attr('title', 'Online');
    SyncEngine.flush();
  }

  function setOffline() {
    $('#pc-offline-bar').show();
    $('#pcOnlineIndicator').addClass('offline').attr('title', 'Offline');
  }

  window.addEventListener('online',  setOnline);
  window.addEventListener('offline', setOffline);

  // Set initial state on page load
  if (!navigator.onLine) setOffline();
})();


/* ── App init on DOM ready ────────────────────────────────────────────── */
$(function () {
  // Sidebar toggle (mobile)
  const $sidebar  = $('#pcSidebar');
  const $overlay  = $('<div class="pc-sidebar-overlay">').appendTo('body');
  $('#sidebarToggle').on('click', () => {
    $sidebar.toggleClass('open');
    $overlay.toggleClass('visible');
  });
  $overlay.on('click', () => {
    $sidebar.removeClass('open');
    $overlay.removeClass('visible');
  });

  // Init OfflineDB + SyncEngine if enabled
  if (OFFLINE_ENABLED) {
    OfflineDB.open()
      .then(() => SyncEngine.pullCache())
      .catch((err) => console.warn('OfflineDB init failed:', err));

    setInterval(() => SyncEngine.flush(), SYNC_INTERVAL_MS);
  }
});
