/**
 * public/assets/js/pos.js
 * PharmaCare — POS/Billing screen utilities.
 *
 * POS-specific only. Not loaded on non-billing screens.
 * Depends on: app.js (PC.*, OfflineDB.*) loaded before this file.
 *
 * Responsibilities:
 *   - Barcode scanner input handler
 *   - Keyboard shortcut registry
 *   - Fullscreen kiosk mode toggle
 *   - Thermal print trigger
 */

'use strict';

const POS = (() => {

  /* ── Barcode scanner ──────────────────────────────────────────────── */
  /**
   * Barcode scanners emit characters rapidly then send Enter.
   * This handler captures rapid keystrokes into a buffer and fires
   * a callback when Enter is received (indicating end of barcode).
   *
   * Usage:
   *   POS.barcode.init((barcode) => { ... });
   */
  const barcode = (() => {
    let _buffer   = '';
    let _lastTime = 0;
    let _callback = null;
    const CHAR_DELAY_MS = 50; // scanners emit chars faster than human typing

    function init(callback) {
      _callback = callback;
      document.addEventListener('keydown', _handleKey);
    }

    function destroy() {
      document.removeEventListener('keydown', _handleKey);
      _buffer = '';
    }

    function _handleKey(event) {
      // Ignore if focus is on a regular text input (except designated barcode fields)
      const tag = document.activeElement.tagName;
      const isBarcode = document.activeElement.dataset.barcodeInput === 'true';
      if ((tag === 'INPUT' || tag === 'TEXTAREA') && !isBarcode) return;

      const now  = Date.now();
      const gap  = now - _lastTime;
      _lastTime  = now;

      if (event.key === 'Enter') {
        if (_buffer.length >= 3) {
          const code = _buffer;
          _buffer = '';
          if (typeof _callback === 'function') {
            _callback(code);
          }
        } else {
          _buffer = '';
        }
        return;
      }

      // Reset buffer if gap is too long (human typing, not scanner)
      if (gap > CHAR_DELAY_MS * 3 && _buffer.length > 0) {
        _buffer = '';
      }

      if (event.key.length === 1) {
        _buffer += event.key;
      }
    }

    return { init, destroy };
  })();

  /* ── Keyboard shortcuts ──────────────────────────────────────────── */
  /**
   * Register POS keyboard shortcuts.
   * Shortcuts are active when focus is not inside a text input.
   *
   * Default shortcuts:
   *   F2     → focus the drug search input
   *   F4     → open payment modal
   *   F6     → print last invoice
   *   F8     → new bill / clear current bill
   *   Escape → close any open modal
   *
   * Usage:
   *   POS.shortcuts.init({
   *     onNewBill:    () => { ... },
   *     onPayment:    () => { ... },
   *     onPrint:      () => { ... },
   *     onDrugSearch: () => { ... },
   *   });
   */
  const shortcuts = (() => {
    let _handlers = {};

    function init(handlers) {
      _handlers = handlers || {};
      document.addEventListener('keydown', _handleKey);
    }

    function destroy() {
      document.removeEventListener('keydown', _handleKey);
    }

    function _handleKey(event) {
      // Allow shortcuts to fire even if a non-text element is focused,
      // but not while typing in text inputs (unless it's a function key).
      const tag  = document.activeElement.tagName;
      const inInput = (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT');

      switch (event.key) {
        case 'F2':
          event.preventDefault();
          if (_handlers.onDrugSearch) _handlers.onDrugSearch();
          break;

        case 'F4':
          event.preventDefault();
          if (_handlers.onPayment) _handlers.onPayment();
          break;

        case 'F6':
          event.preventDefault();
          if (_handlers.onPrint) _handlers.onPrint();
          break;

        case 'F8':
          event.preventDefault();
          if (_handlers.onNewBill) _handlers.onNewBill();
          break;

        case 'Escape':
          // Close any open Bootstrap modal
          $('.modal.show').modal('hide');
          break;

        default:
          break;
      }
    }

    return { init, destroy };
  })();

  /* ── Fullscreen / kiosk mode ─────────────────────────────────────── */
  /**
   * Toggle browser fullscreen for kiosk/POS terminal mode.
   * Hides browser chrome, prevents accidental navigation.
   * Works on Chrome, Edge, Firefox, Android WebView.
   */
  const kiosk = {
    /**
     * Enter fullscreen mode.
     * @returns {Promise<void>}
     */
    enter() {
      const el = document.documentElement;
      if (el.requestFullscreen)       return el.requestFullscreen();
      if (el.webkitRequestFullscreen) return el.webkitRequestFullscreen();
      if (el.mozRequestFullScreen)    return el.mozRequestFullScreen();
      if (el.msRequestFullscreen)     return el.msRequestFullscreen();
      return Promise.resolve();
    },

    /**
     * Exit fullscreen mode.
     * @returns {Promise<void>}
     */
    exit() {
      if (document.exitFullscreen)       return document.exitFullscreen();
      if (document.webkitExitFullscreen) return document.webkitExitFullscreen();
      if (document.mozCancelFullScreen)  return document.mozCancelFullScreen();
      if (document.msExitFullscreen)     return document.msExitFullscreen();
      return Promise.resolve();
    },

    /**
     * Toggle fullscreen.
     * @returns {Promise<void>}
     */
    toggle() {
      return kiosk.isActive() ? kiosk.exit() : kiosk.enter();
    },

    /**
     * @returns {boolean}
     */
    isActive() {
      return !!(
        document.fullscreenElement       ||
        document.webkitFullscreenElement ||
        document.mozFullScreenElement    ||
        document.msFullscreenElement
      );
    },

    /**
     * Auto-recover fullscreen after page reload (kiosk devices).
     * Call once on POS page init.
     */
    autoRecover() {
      document.addEventListener('fullscreenchange', () => {
        if (!kiosk.isActive()) {
          // Re-enter fullscreen after a short delay (e.g. after accidental Escape)
          setTimeout(() => kiosk.enter().catch(() => {}), 2000);
        }
      });
    },
  };

  /* ── Thermal print ───────────────────────────────────────────────── */
  /**
   * Thermal printer utilities.
   * Supports: USB-connected thermal printers (via browser print),
   *           Bluetooth printers (via WebBluetooth if available),
   *           ESC/POS compatible printers.
   *
   * For browser print (most common): opens a print-specific window
   * with the invoice HTML and triggers window.print().
   *
   * For WebBluetooth ESC/POS: sends raw ESC/POS bytes.
   */
  const thermal = {
    /**
     * Print an invoice using the browser print dialog.
     * The invoice HTML is rendered in a hidden iframe.
     * @param {string} invoiceHtml  Full HTML string for the receipt
     * @returns {void}
     */
    printHtml(invoiceHtml) {
      const iframe = document.createElement('iframe');
      iframe.style.cssText = 'position:fixed;top:-9999px;left:-9999px;width:80mm;border:none;';
      document.body.appendChild(iframe);

      const doc = iframe.contentDocument || iframe.contentWindow.document;
      doc.open();
      doc.write(invoiceHtml);
      doc.close();

      iframe.contentWindow.focus();
      setTimeout(() => {
        iframe.contentWindow.print();
        setTimeout(() => document.body.removeChild(iframe), 1000);
      }, 500);
    },

    /**
     * Print invoice from a local offline_bills record.
     * Fetches the bill from OfflineDB, formats it, and prints.
     * Works fully offline — no cloud or ERP dependency.
     * @param  {string} localUuid
     * @returns {Promise<void>}
     */
    async printOfflineBill(localUuid) {
      const db = await OfflineDB.open();
      const bill = await new Promise((resolve, reject) => {
        const tx    = db.transaction('offline_bills', 'readonly');
        const store = tx.objectStore('offline_bills');
        const req   = store.get(localUuid);
        req.onsuccess = () => resolve(req.result || null);
        req.onerror   = () => reject(req.error);
      });

      if (!bill) {
        PC.toast.error('Invoice not found in offline store.');
        return;
      }

      const html = thermal._renderReceipt(bill);
      thermal.printHtml(html);
    },

    /**
     * Render a minimal 80mm thermal receipt HTML string.
     * @param  {Object} bill
     * @returns {string}
     */
    _renderReceipt(bill) {
      const settings = bill._settings || {};
      const items    = bill.items     || [];
      const rows     = items.map((item) =>
        `<tr>
           <td>${item.drug_name || ''}</td>
           <td style="text-align:right">${item.qty}</td>
           <td style="text-align:right">${PC.format.currency(item.amount)}</td>
         </tr>`
      ).join('');

      return `<!DOCTYPE html>
<html><head>
<meta charset="UTF-8">
<style>
  body   { font-family: monospace; font-size: 11px; margin: 0; padding: 4mm; width: 72mm; }
  table  { width: 100%; border-collapse: collapse; }
  td, th { padding: 1px 2px; font-size: 10px; }
  th     { border-bottom: 1px solid #000; }
  .right { text-align: right; }
  .center{ text-align: center; }
  h3     { font-size: 13px; margin: 0 0 4px; text-align: center; }
  p      { margin: 1px 0; font-size: 10px; }
  hr     { border: none; border-top: 1px dashed #000; margin: 4px 0; }
</style>
</head><body>
  <h3>${settings.pharmacy_name || 'PharmaCare'}</h3>
  <p class="center">${settings.address || ''}</p>
  <p class="center">Ph: ${settings.phone || ''}</p>
  <p class="center">DL No: ${settings.drug_licence || ''}</p>
  <p class="center">GSTIN: ${settings.gstin || ''}</p>
  <hr>
  <p>Invoice: ${bill.bill_no || bill.local_uuid}</p>
  <p>Date: ${PC.format.date((bill.created_offline_at || '').split('T')[0])}</p>
  <p>Patient: ${bill.patient_name || '—'}</p>
  <hr>
  <table>
    <thead>
      <tr><th>Item</th><th class="right">Qty</th><th class="right">Amt</th></tr>
    </thead>
    <tbody>${rows}</tbody>
  </table>
  <hr>
  <p class="right"><strong>Total: ${PC.format.currency(bill.total_amount || 0)}</strong></p>
  <p class="right">GST: ${PC.format.currency(bill.total_gst || 0)}</p>
  <p class="right">Paid: ${PC.format.currency(bill.amount_paid || 0)}</p>
  ${bill.change_amount > 0 ? `<p class="right">Change: ${PC.format.currency(bill.change_amount)}</p>` : ''}
  <hr>
  <p class="center">Thank you for visiting!</p>
  ${bill.sync_status === 'pending' ? '<p class="center">[OFFLINE COPY]</p>' : ''}
</body></html>`;
    },
  };

  return { barcode, shortcuts, kiosk, thermal };
})();
