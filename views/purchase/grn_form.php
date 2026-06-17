<?php
// views/purchase/grn_form.php — Create / Edit GRN  (PM-03)
declare(strict_types=1);

$isEdit = $isEdit ?? false;
$grn    = $grn    ?? [];
$errors = $errors ?? [];
$old    = $old    ?? [];

$title  = $isEdit ? 'Edit GRN — PM-03' : 'New GRN — PM-03';
$module = 'purchase';
ob_start();

// Field value helper: old input → existing GRN → empty
$fld = static function (string $key) use ($grn, $old): string {
    if (isset($old[$key]) && $old[$key] !== '') return htmlspecialchars((string) $old[$key]);
    if (isset($grn[$key]) && $grn[$key] !== null) return htmlspecialchars((string) $grn[$key]);
    return '';
};

// Inline error helper
$err = static function (string $key) use ($errors): string {
    if (empty($errors[$key])) return '';
    return '<div class="fi-hint" style="color:var(--err)">⚠ ' . htmlspecialchars($errors[$key]) . '</div>';
};

$items     = $grn['items'] ?? [];
$formAction = $isEdit
    ? BASE_URL . '/purchase/grn/' . (int) $grn['nId'] . '/update'
    : BASE_URL . '/purchase/grn/store';
?>

<!-- ── Page header ───────────────────────────────────────────────────────── -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>/dashboard">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/purchase">Purchase Management</a>
      <span class="sep">›</span>
      <span><?= $isEdit ? 'Edit GRN' : 'New GRN' ?></span>
    </div>
    <div class="pg-title">
      🚚 <?= $isEdit ? 'Edit GRN' : 'New Goods Received Note' ?>
      <span class="pg-tag">PM-03</span>
      <?php if ($isEdit && !empty($grn['vGrnNumber'])): ?>
        <span class="ast cd"><?= htmlspecialchars($grn['vGrnNumber']) ?></span>
      <?php else: ?>
        <span class="ast cd">Draft</span>
      <?php endif; ?>
    </div>
  </div>
  <a href="<?= BASE_URL ?>/purchase?tab=grn-list" class="btn btns">← Back</a>
</div>

<!-- ── Error banner ─────────────────────────────────────────────────────── -->
<?php if (!empty($errors['_'])): ?>
  <div class="errbx ani">⚠ <?= htmlspecialchars($errors['_'], ENT_QUOTES) ?></div>
<?php elseif (!empty($errors)): ?>
  <div class="errbx ani">⚠ Please fix the <?= count($errors) ?> error<?= count($errors) !== 1 ? 's' : '' ?> below.</div>
<?php endif; ?>

<form method="POST" action="<?= $formAction ?>" id="grn-form" novalidate autocomplete="off">
  <input type="hidden" name="csrf_token" value="<?= CSRF_TOKEN ?>">

  <div class="pm-form-grid">

    <!-- ── LEFT COLUMN ──────────────────────────────────────────────────────── -->
    <div style="display:flex;flex-direction:column;gap:13px">

      <!-- GRN Header card -->
      <div class="mcard ani" style="animation-delay:.04s">
        <div class="mchd">
          <span class="mcttl">🚚 GRN Header</span>
        </div>
        <div class="card-body">
          <div class="frow3" style="margin-bottom:11px">
            <!-- Supplier -->
            <div class="fg fg-0">
              <label class="fl">Supplier <span class="req">*</span></label>
              <select name="nSupplierId" id="js-supplier"
                      class="fi fsel <?= !empty($errors['nSupplierId']) ? 'is-invalid' : '' ?>" required>
                <option value="">— Select supplier —</option>
                <?php foreach ($suppliers as $s):
                  $sel = (string) ($old['nSupplierId'] ?? $grn['nSupplierId'] ?? '') === (string) $s['nId']; ?>
                  <option value="<?= (int) $s['nId'] ?>"
                          data-credit="<?= (int) $s['nCreditDays'] ?>"
                          data-limit="<?= (float) $s['nCreditLimit'] ?>"
                          <?= $sel ? 'selected' : '' ?>>
                    <?= htmlspecialchars($s['vSupplierName']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <?= $err('nSupplierId') ?>
            </div>

            <!-- PO Ref (optional) -->
            <div class="fg fg-0">
              <label class="fl">Link to PO <span style="font-weight:400;color:var(--tx3)">(optional)</span></label>
              <div style="display:flex;gap:6px">
                <input type="text" id="js-po-id" class="fi" autocomplete="off"
                       placeholder="e.g. PO-202606-0003"
                       value="<?= htmlspecialchars($grn['vPoNumber'] ?? '') ?>">
                <button type="button" class="btn btns" id="js-po-load"
                        style="white-space:nowrap">Load PO</button>
              </div>
              <!-- Resolved internal id actually submitted with the GRN -->
              <input type="hidden" name="nPoId" id="js-po-id-hidden"
                     value="<?= (int)($old['nPoId'] ?? $grn['nPoId'] ?? 0) ?: '' ?>">
              <div class="fi-hint">Enter the PO number and click Load — or leave blank for ad-hoc GRN</div>
            </div>

            <!-- GRN Date -->
            <div class="fg fg-0">
              <label class="fl">GRN Date <span class="req">*</span></label>
              <input type="date" name="dGrnDate"
                     class="fi <?= !empty($errors['dGrnDate']) ? 'is-invalid' : '' ?>"
                     value="<?= $fld('dGrnDate') ?: date('Y-m-d') ?>" required>
              <?= $err('dGrnDate') ?>
            </div>
          </div>

          <div class="frow3">
            <!-- Supplier Invoice No -->
            <div class="fg fg-0">
              <label class="fl">Supplier Invoice No</label>
              <input type="text" name="vSupplierInvoiceNo" id="js-inv-no" class="fi"
                     placeholder="e.g. INV/2026/00123"
                     value="<?= $fld('vSupplierInvoiceNo') ?>">
              <div class="fi-hint" id="js-inv-dup" style="color:var(--warn);display:none"></div>
            </div>

            <!-- Supplier Invoice Date -->
            <div class="fg fg-0">
              <label class="fl">Supplier Invoice Date</label>
              <input type="date" name="dSupplierInvoiceDate" class="fi"
                     value="<?= $fld('dSupplierInvoiceDate') ?>">
            </div>
            <div></div>
          </div>
        </div>
      </div>

      <!-- PO details (populated when a PO is linked) -->
      <div class="mcard ani" id="js-po-panel" style="display:none;animation-delay:.05s"></div>

      <!-- Received Batches card -->
      <div class="mcard ani" style="animation-delay:.06s">
        <div class="mchd">
          <span class="mcttl">💊 Received Batches</span>
          <span class="mccnt" id="js-item-count">0 lines</span>
          <span class="mcsp"></span>
          <!-- Drug search inline in header -->
          <div style="position:relative">
            <input type="text" id="js-drug-q" class="fi" autocomplete="off"
                   placeholder="Search drug to add…"
                   style="height:30px;width:200px;font-size:11px">
            <div id="js-drug-results"
                 style="position:absolute;top:34px;right:0;width:320px;background:var(--sur);
                        border:1px solid var(--bdl);border-radius:8px;box-shadow:0 4px 16px rgba(24,36,58,.12);
                        z-index:100;display:none;max-height:240px;overflow-y:auto"></div>
          </div>
        </div>

        <div style="overflow-x:auto">
          <table class="btbl" id="js-items-tbl">
            <thead>
              <tr>
                <th>Drug</th>
                <th>Batch No <span class="req">*</span></th>
                <th>Expiry <span class="req">*</span></th>
                <th>Qty Rec <span class="req">*</span></th>
                <th>Free Qty</th>
                <th>Rate <span class="req">*</span></th>
                <th>MRP <span class="req">*</span></th>
                <th>GST %</th>
                <th>Line Total</th>
                <th></th>
              </tr>
            </thead>
            <tbody id="js-items-body">
              <?php if (empty($items)): ?>
                <tr id="js-empty-row">
                  <td colspan="10">
                    <div class="empty-state" style="padding:24px">
                      <div class="empty-state-ico">💊</div>
                      <div class="empty-state-sub">Search and add drugs above</div>
                    </div>
                  </td>
                </tr>
              <?php else:
                foreach ($items as $i => $item): ?>
                  <tr class="js-item-row">
                    <td>
                      <input type="hidden" name="nDrugId[]" value="<?= (int) $item['nDrugId'] ?>">
                      <div class="dn"><?= htmlspecialchars($item['vBrandName'] ?? '') ?></div>
                      <div class="ds"><?= htmlspecialchars($item['vGenericName'] ?? '') ?></div>
                    </td>
                    <td>
                      <input type="text" name="vBatchNo[]" class="fi"
                             value="<?= htmlspecialchars($item['vBatchNo'] ?? '') ?>"
                             placeholder="Batch No" required>
                      <?= $err("items.{$i}.vBatchNo") ?>
                    </td>
                    <td>
                      <input type="date" name="dExpiryDate[]" class="fi js-expiry"
                             value="<?= htmlspecialchars($item['dExpiryDate'] ?? '') ?>" required>
                      <?= $err("items.{$i}.dExpiryDate") ?>
                    </td>
                    <td><input type="number" name="nQtyReceived[]" class="fi js-calc" min="0.01" step="0.01"
                               value="<?= htmlspecialchars((string) ($item['nQtyReceived'] ?? '')) ?>" required></td>
                    <td><input type="number" name="nFreeQty[]" class="fi js-calc" min="0" step="0.01"
                               value="<?= htmlspecialchars((string) ($item['nFreeQty'] ?? '0')) ?>"></td>
                    <td><input type="number" name="nPurchaseRate[]" class="fi js-calc" min="0" step="0.01"
                               value="<?= htmlspecialchars((string) ($item['nPurchaseRate'] ?? '')) ?>" required></td>
                    <td><input type="number" name="nMrp[]" class="fi js-calc" min="0.01" step="0.01"
                               value="<?= htmlspecialchars((string) ($item['nMrp'] ?? '')) ?>" required></td>
                    <td><input type="number" name="nGstPct[]" class="fi js-calc" min="0" max="28" step="0.01"
                               value="<?= htmlspecialchars((string) ($item['nGstPct'] ?? '5')) ?>"></td>
                    <td>
                      <input type="hidden" name="nSellingPrice[]" value="<?= htmlspecialchars((string) ($item['nSellingPrice'] ?? '')) ?>">
                      <input type="hidden" name="vHsnCode[]" value="<?= htmlspecialchars($item['vHsnCode'] ?? '') ?>">
                      <input type="hidden" name="dMfgDate[]" value="<?= htmlspecialchars($item['dMfgDate'] ?? '') ?>">
                      <span class="js-line-total" style="font-family:monospace;font-weight:700;color:var(--ok)">₹0</span>
                    </td>
                    <td>
                      <button type="button" class="btn btns btn-xs js-remove-row"
                              style="color:var(--err);border-color:var(--errb)"
                              title="Remove row">✕</button>
                    </td>
                  </tr>
                <?php endforeach;
              endif; ?>
            </tbody>
          </table>
        </div>

        <?php if (!empty($errors['items'])): ?>
          <div class="errbx" style="margin:10px 14px">⚠ <?= htmlspecialchars($errors['items']) ?></div>
        <?php endif; ?>
      </div>
    </div>

    <!-- ── RIGHT COLUMN: summary + actions ──────────────────────────────────── -->
    <div style="display:flex;flex-direction:column;gap:13px">

      <!-- Order summary -->
      <div class="mcard ani" style="animation-delay:.08s">
        <div class="mchd"><span class="mcttl">📊 Summary</span></div>
        <div class="card-body">
          <div class="dtrow"><span class="dtlbl">Subtotal</span><span class="dtval" id="js-subtotal">₹0.00</span></div>
          <div class="dtrow"><span class="dtlbl">GST Amount</span><span class="dtval" id="js-gst">₹0.00</span></div>
          <div class="dtrow">
            <span class="dtlbl">Grand Total</span>
            <span class="dtval" id="js-grand" style="font-size:16px;color:var(--ok);font-weight:700">₹0.00</span>
          </div>
          <div class="dtrow"><span class="dtlbl">Items</span><span class="dtval" id="js-item-total">0 lines</span></div>
        </div>
      </div>

      <!-- Credit info (shown after supplier selected) -->
      <div class="mcard ani" id="js-credit-card" style="display:none;animation-delay:.1s">
        <div class="mchd"><span class="mcttl">💳 Supplier Credit</span></div>
        <div class="card-body" style="font-size:11px">
          <div class="dtrow"><span class="dtlbl">Credit Days</span><span class="dtval" id="js-credit-days">—</span></div>
          <div class="dtrow"><span class="dtlbl">Credit Limit</span><span class="dtval" id="js-credit-limit">—</span></div>
        </div>
      </div>

      <!-- Actions -->
      <div class="mcard ani" style="animation-delay:.12s">
        <div class="card-body" style="display:flex;flex-direction:column;gap:8px">
          <button type="submit" class="btn btnp btn-full">
            <?= $isEdit ? '💾 Update GRN' : '💾 Save as Draft' ?>
          </button>
          <a href="<?= BASE_URL ?>/purchase" class="btn btns btn-full" style="text-align:center">Cancel</a>
        </div>
      </div>

      <!-- Help note -->
      <div class="infobx ani" style="animation-delay:.14s;font-size:11px">
        <strong>Draft → Confirm</strong><br>
        Saving creates a <em>draft</em> GRN. Use the <strong>Confirm</strong> button on the list to update inventory and create an invoice.
      </div>
    </div>

  </div><!-- /grid -->
</form>

<!-- Row template (cloned by JS) -->
<template id="tpl-item-row">
  <tr class="js-item-row">
    <td>
      <input type="hidden" name="nDrugId[]" value="">
      <div class="dn js-drug-name"></div>
      <div class="ds js-drug-generic"></div>
    </td>
    <td><input type="text" name="vBatchNo[]" class="fi" placeholder="Batch No" required></td>
    <td><input type="date" name="dExpiryDate[]" class="fi js-expiry" required></td>
    <td><input type="number" name="nQtyReceived[]" class="fi js-calc" min="0.01" step="0.01" placeholder="0" required></td>
    <td><input type="number" name="nFreeQty[]" class="fi js-calc" min="0" step="0.01" value="0" placeholder="0"></td>
    <td><input type="number" name="nPurchaseRate[]" class="fi js-calc" min="0" step="0.01" placeholder="0.00" required></td>
    <td><input type="number" name="nMrp[]" class="fi js-calc" min="0.01" step="0.01" placeholder="0.00" required></td>
    <td><input type="number" name="nGstPct[]" class="fi js-calc" min="0" max="28" step="0.01" value="5"></td>
    <td>
      <input type="hidden" name="nSellingPrice[]" value="">
      <input type="hidden" name="vHsnCode[]" value="">
      <input type="hidden" name="dMfgDate[]" value="">
      <span class="js-line-total" style="font-family:monospace;font-weight:700;color:var(--ok)">₹0</span>
    </td>
    <td>
      <button type="button" class="btn btns btn-xs js-remove-row"
              style="color:var(--err);border-color:var(--errb)" title="Remove">✕</button>
    </td>
  </tr>
</template>

<script>
(function () {
  'use strict';

  var tbody    = document.getElementById('js-items-body');
  var tpl      = document.getElementById('tpl-item-row');
  var drugQ    = document.getElementById('js-drug-q');
  var drugRes  = document.getElementById('js-drug-results');
  var emptyRow = document.getElementById('js-empty-row');
  var drugTimer;

  // ── Drug search ───────────────────────────────────────────────────────────
  drugQ.addEventListener('input', function () {
    clearTimeout(drugTimer);
    var q = this.value.trim();
    if (q.length < 2) { drugRes.style.display = 'none'; return; }
    drugTimer = setTimeout(function () {
      fetch(BASE_URL + '/purchase/drug-search?q=' + encodeURIComponent(q))
        .then(function (r) { return r.json(); })
        .then(function (list) {
          if (!list.length) { drugRes.style.display = 'none'; return; }
          drugRes.innerHTML = list.map(function (d) {
            return '<div class="drug-result-item" data-id="' + d.nId + '" '
              + 'data-name="' + d.vBrandName + '" '
              + 'data-generic="' + (d.vGenericName || '') + '" '
              + 'data-mrp="' + (d.nMRP || d.nMrp || 0) + '" '
              + 'data-rate="' + (d.nPurchaseRate || 0) + '" '
              + 'data-gst="' + (d.nGstPct || 5) + '" '
              + 'data-hsn="' + (d.vHsnCode || '') + '" '
              + 'style="padding:8px 12px;cursor:pointer;border-bottom:1px solid var(--bdl);font-size:12px">'
              + '<div style="font-weight:600;color:var(--tx)">' + d.vBrandName + '</div>'
              + '<div style="font-size:10px;color:var(--tx3)">' + (d.vGenericName || '') + ' · GST ' + (d.nGstPct || 5) + '%</div>'
              + '</div>';
          }).join('');
          drugRes.style.display = 'block';
        });
    }, 280);
  });

  drugRes.addEventListener('click', function (e) {
    var item = e.target.closest('[data-id]');
    if (!item) return;
    addRow(item.dataset);
    drugQ.value           = '';
    drugRes.style.display = 'none';
  });

  document.addEventListener('click', function (e) {
    if (!drugRes.contains(e.target) && e.target !== drugQ) {
      drugRes.style.display = 'none';
    }
  });

  // ── Barcode scan support (TVS 2D wired scanner = HID keyboard-emulation) ──
  // A scan arrives as a fast burst of keystrokes terminated by Enter/Tab.
  // We buffer fast keystrokes, then on Enter/Tab try to parse it as a GS1
  // DataMatrix payload — (01)<14-digit GTIN>(10)<batch>(17)<YYMMDD expiry>
  // (21)<serial> — or fall back to a plain 1D numeric/EAN code. Either way
  // we look the GTIN up against tbl_drugs.vBarcode and auto-add the row,
  // pre-filling batch & expiry straight from the pack when available.
  (function () {
    var buf = '', lastTs = 0;
    var GAP_MS = 35, MIN_LEN = 6;
    drugQ.addEventListener('keydown', function (e) {
      var now = Date.now();
      if (e.key === 'Enter' || e.key === 'Tab') {
        var candidate = buf;
        buf = ''; lastTs = 0;
        if (candidate.length >= MIN_LEN) {
          e.preventDefault();
          _handleGrnScan(candidate);
        }
        return;
      }
      if (e.key.length === 1) {
        if (lastTs && (now - lastTs) > GAP_MS) buf = '';
        buf += e.key;
        lastTs = now;
      } else if (e.key !== 'Shift' && e.key !== 'CapsLock') {
        buf = ''; lastTs = 0;
      }
    });
  })();

  function _parseGs1Payload(raw) {
    // Strip GS1 FNC1 / ASCII group-separator control chars (codes 28-31),
    // replacing them with a single canonical GS (code 29) marker we can
    // reliably split variable-length AIs (like batch number) on.
    var GS = String.fromCharCode(29);
    var clean = '';
    for (var ci = 0; ci < raw.length; ci++) {
      var cc = raw.charCodeAt(ci);
      clean += (cc >= 28 && cc <= 31) ? GS : raw.charAt(ci);
    }
    var s = clean;
    var out = { gtin: null, batch: null, expiry: null, serial: null };
    var m = s.match(/^01(\d{14})/) || s.match(/\(01\)(\d{14})/);
    if (m) {
      out.gtin = m[1];
      var rest = s.slice(s.indexOf(m[1]) + 14);
      while (rest.charAt(0) === GS) rest = rest.slice(1);

      var bm = rest.match(/^10(.+)/) || rest.match(/\(10\)([^\(]+)/);
      if (bm) {
        var bRest  = bm[1];
        var endIdx = bRest.length;
        var gsIdx  = bRest.indexOf(GS);
        if (gsIdx >= 0) endIdx = Math.min(endIdx, gsIdx);
        var aiMatch = bRest.match(/(17\d{6}|21\d|\(17\)|\(21\))/);
        if (aiMatch && aiMatch.index > 0) endIdx = Math.min(endIdx, aiMatch.index);
        out.batch = bRest.slice(0, endIdx).trim();
      }

      var me = rest.match(/17(\d{6})/) || rest.match(/\(17\)(\d{6})/);
      if (me) {
        var yy = me[1].slice(0, 2), mo = me[1].slice(2, 4), dd = me[1].slice(4, 6);
        out.expiry = '20' + yy + '-' + mo + '-' + (dd === '00' ? '01' : dd);
      }

      var ms = rest.match(/21([^\(]+)/) || rest.match(/\(21\)([^\(]+)/);
      if (ms) {
        var sRest = ms[1];
        var sEnd  = sRest.indexOf(GS);
        out.serial = (sEnd >= 0 ? sRest.slice(0, sEnd) : sRest).trim();
      }
    } else {
      var m1 = s.match(/^(\d{8,14})$/);
      if (m1) out.gtin = m1[1];
    }
    return out;
  }

  function _handleGrnScan(raw) {
    var parsed = _parseGs1Payload(raw);
    var lookupCode = parsed.gtin || raw.trim();
    fetch(BASE_URL + '/purchase/drug-search?q=' + encodeURIComponent(lookupCode))
      .then(function (r) { return r.json(); })
      .then(function (list) {
        var hit = (list && list.length && list[0].vBarcode === lookupCode) ? list[0] : null;
        if (hit) {
          addRow({
            id: hit.nId, name: hit.vBrandName, generic: hit.vGenericName,
            mrp: hit.nMrp, rate: hit.nPurchaseRate, gst: hit.nGstPct, hsn: hit.vHsnCode
          }, null, parsed);
          var label = parsed.batch ? (' · Batch ' + parsed.batch) : '';
          if (window.toast) toast('📷 Scanned · ' + hit.vBrandName + ' added' + label, 'ok');
        } else {
          drugQ.value = lookupCode;
          if (window.toast) {
            toast('Barcode not linked to any drug yet — add it via Drug Master, or search by name', 'err');
          }
          drugQ.dispatchEvent(new Event('input'));
        }
      })
      .catch(function () {
        drugQ.value = lookupCode;
        drugQ.dispatchEvent(new Event('input'));
      });
  }

  // ── Add row ───────────────────────────────────────────────────────────────
  function addRow(d, qty, scan) {
    if (emptyRow) { emptyRow.remove(); emptyRow = null; }
    var clone = tpl.content.cloneNode(true);
    var tr    = clone.querySelector('tr');
    tr.querySelector('[name="nDrugId[]"]').value = d.id;
    tr.querySelector('.js-drug-name').textContent    = d.name || '';
    tr.querySelector('.js-drug-generic').textContent = d.generic || '';
    tr.querySelector('[name="nMrp[]"]').value         = d.mrp   || '';
    tr.querySelector('[name="nPurchaseRate[]"]').value = d.rate  || '';
    tr.querySelector('[name="nGstPct[]"]').value       = d.gst   || '5';
    tr.querySelector('[name="vHsnCode[]"]').value      = d.hsn   || '';
    if (qty != null && qty !== '') {
      tr.querySelector('[name="nQtyReceived[]"]').value = qty;
    }
    // Pre-fill batch / expiry parsed from a scanned GS1 2D code (AI 10 / AI 17)
    // so the operator only has to verify, not retype, pack-level details.
    if (scan) {
      if (scan.batch)  tr.querySelector('[name="vBatchNo[]"]').value     = scan.batch;
      if (scan.expiry) tr.querySelector('[name="dExpiryDate[]"]').value  = scan.expiry;
    }
    tbody.appendChild(clone);
    updateAll();
    if (scan && scan.expiry) checkExpiry(tr.querySelector('.js-expiry'));
  }

  // ── Remove row ────────────────────────────────────────────────────────────
  tbody.addEventListener('click', function (e) {
    var btn = e.target.closest('.js-remove-row');
    if (!btn) return;
    btn.closest('tr').remove();
    updateAll();
    if (!tbody.querySelector('.js-item-row')) {
      tbody.innerHTML = '<tr id="js-empty-row"><td colspan="10">'
        + '<div class="empty-state" style="padding:24px">'
        + '<div class="empty-state-ico">💊</div>'
        + '<div class="empty-state-sub">Search and add drugs above</div>'
        + '</div></td></tr>';
    }
  });

  // ── Live totals ───────────────────────────────────────────────────────────
  tbody.addEventListener('input', function (e) {
    if (e.target.classList.contains('js-calc')) {
      updateLineTotal(e.target.closest('tr'));
      updateSummary();
    }
    if (e.target.classList.contains('js-expiry')) {
      checkExpiry(e.target);
    }
  });

  function updateLineTotal(tr) {
    if (!tr) return;
    var qty  = parseFloat(tr.querySelector('[name="nQtyReceived[]"]').value) || 0;
    var rate = parseFloat(tr.querySelector('[name="nPurchaseRate[]"]').value) || 0;
    var gst  = parseFloat(tr.querySelector('[name="nGstPct[]"]').value) || 0;
    var sub  = qty * rate;
    var tot  = sub + (sub * gst / 100);
    var span = tr.querySelector('.js-line-total');
    if (span) span.textContent = '₹' + tot.toFixed(2);
  }

  function updateSummary() {
    var sub = 0, gstAmt = 0, lines = 0;
    tbody.querySelectorAll('.js-item-row').forEach(function (tr) {
      var qty  = parseFloat(tr.querySelector('[name="nQtyReceived[]"]').value) || 0;
      var rate = parseFloat(tr.querySelector('[name="nPurchaseRate[]"]').value) || 0;
      var gst  = parseFloat(tr.querySelector('[name="nGstPct[]"]').value) || 0;
      sub    += qty * rate;
      gstAmt += (qty * rate) * gst / 100;
      if (qty > 0) lines++;
    });
    document.getElementById('js-subtotal').textContent  = '₹' + sub.toFixed(2);
    document.getElementById('js-gst').textContent       = '₹' + gstAmt.toFixed(2);
    document.getElementById('js-grand').textContent     = '₹' + (sub + gstAmt).toFixed(2);
    var lbl = lines + ' line' + (lines !== 1 ? 's' : '');
    document.getElementById('js-item-count').textContent = lbl;
    document.getElementById('js-item-total').textContent  = lbl;
  }

  function updateAll() {
    tbody.querySelectorAll('.js-item-row').forEach(updateLineTotal);
    updateSummary();
  }

  function checkExpiry(input) {
    var v = input.value;
    if (!v) return;
    var today   = new Date(); today.setHours(0,0,0,0);
    var warn90  = new Date(); warn90.setDate(warn90.getDate() + 90);
    var expDate = new Date(v);
    input.style.borderColor = '';
    if (expDate < today) {
      input.style.borderColor = 'var(--err)';
      toast('Expiry date is in the past — will be blocked on confirm.', 'err');
    } else if (expDate < warn90) {
      input.style.borderColor = 'var(--warn)';
    }
  }

  // ── Supplier credit info ──────────────────────────────────────────────────
  var supplierSel = document.getElementById('js-supplier');
  var creditCard  = document.getElementById('js-credit-card');
  if (supplierSel) {
    supplierSel.addEventListener('change', function () {
      var opt = this.options[this.selectedIndex];
      var days  = opt.dataset.credit;
      var limit = parseFloat(opt.dataset.limit || '0');
      document.getElementById('js-credit-days').textContent  = days ? days + ' days' : '—';
      document.getElementById('js-credit-limit').textContent = limit > 0 ? '₹' + limit.toLocaleString('en-IN') : 'No limit';
      creditCard.style.display = this.value ? '' : 'none';
    });
  }

  // ── Invoice No duplicate check ────────────────────────────────────────────
  var invNo  = document.getElementById('js-inv-no');
  var invDup = document.getElementById('js-inv-dup');
  if (invNo) {
    invNo.addEventListener('blur', function () {
      var no  = this.value.trim();
      var sid = supplierSel ? supplierSel.value : '';
      if (!no || !sid) return;
      var exclude = <?= $isEdit ? (int) $grn['nId'] : 0 ?>;
      fetch(BASE_URL + '/purchase/check-invoice-no?nSupplierId=' + sid
            + '&vInvoiceNo=' + encodeURIComponent(no)
            + (exclude ? '&excludeGrnId=' + exclude : ''))
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res.duplicate) {
            invDup.textContent  = '⚠ Invoice no. already used in ' + (res.grnNumber || 'another GRN');
            invDup.style.display = '';
          } else {
            invDup.style.display = 'none';
          }
        });
    });
  }

  // ── Client-side validation before submit (prevents page reload on expiry error) ──
  document.getElementById('grn-form').addEventListener('submit', function (e) {
    var hasError = false;
    tbody.querySelectorAll('.js-item-row').forEach(function (tr) {
      var expiryInput = tr.querySelector('[name="dExpiryDate[]"]');
      var batchInput  = tr.querySelector('[name="vBatchNo[]"]');
      var qtyInput    = tr.querySelector('[name="nQtyReceived[]"]');
      var rateInput   = tr.querySelector('[name="nPurchaseRate[]"]');
      var mrpInput    = tr.querySelector('[name="nMrp[]"]');

      // Reset previous highlights
      [expiryInput, batchInput, qtyInput, rateInput, mrpInput].forEach(function (inp) {
        if (inp) inp.style.borderColor = '';
      });

      if (expiryInput && !expiryInput.value) {
        expiryInput.style.borderColor = 'var(--err)';
        expiryInput.focus();
        hasError = true;
      }
      if (batchInput && !batchInput.value.trim()) {
        batchInput.style.borderColor = 'var(--err)';
        if (!hasError) batchInput.focus();
        hasError = true;
      }
      if (qtyInput && (parseFloat(qtyInput.value) || 0) <= 0) {
        qtyInput.style.borderColor = 'var(--err)';
        hasError = true;
      }
      if (rateInput && (parseFloat(rateInput.value) || 0) <= 0) {
        rateInput.style.borderColor = 'var(--err)';
        hasError = true;
      }
      if (mrpInput && (parseFloat(mrpInput.value) || 0) <= 0) {
        mrpInput.style.borderColor = 'var(--err)';
        hasError = true;
      }
    });

    if (hasError) {
      e.preventDefault();
      if (typeof toast === 'function') toast('Please fill all required fields highlighted in red.', 'err');
      return false;
    }
  });

  // ── Link to PO: fetch details by PO number & optionally load items ────────
  var poInput  = document.getElementById('js-po-id');         // visible PO number
  var poHidden = document.getElementById('js-po-id-hidden');  // submitted nId
  var poLoad   = document.getElementById('js-po-load');
  var poPanel  = document.getElementById('js-po-panel');
  var poItems  = [];

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c];
    });
  }

  var PO_STATUS = { 1:'Draft', 2:'Sent', 3:'Partially Received', 4:'Fully Received', 0:'Cancelled' };

  function clearPo() {
    poPanel.style.display = 'none';
    poPanel.innerHTML = '';
    if (poHidden) poHidden.value = '';
    poItems = [];
  }

  function fetchPo() {
    var num = (poInput.value || '').trim();
    var id  = poHidden ? (poHidden.value || '').trim() : '';

    // Nothing to look up → ad-hoc GRN
    if (!num && !id) { clearPo(); return; }

    // Build the query: prefer the typed PO number, else the known id
    var qs = num
      ? 'vPoNumber=' + encodeURIComponent(num)
      : 'nPoId=' + encodeURIComponent(id);

    poPanel.style.display = '';
    poPanel.innerHTML = '<div style="padding:12px 14px;color:var(--tx3);font-size:12px">Loading PO ' + esc(num || ('#' + id)) + '…</div>';

    fetch(BASE_URL + '/purchase/po-lookup?' + qs, {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (!res || !res.found) {
        poPanel.innerHTML = '<div style="padding:12px 14px;color:var(--err);font-size:12px">⚠ PO ' + esc(num || ('#' + id)) + ' not found.</div>';
        if (poHidden) poHidden.value = '';
        poItems = [];
        return;
      }
      renderPo(res.po);
    })
    .catch(function () {
      poPanel.innerHTML = '<div style="padding:12px 14px;color:var(--err);font-size:12px">⚠ Could not load PO. Please try again.</div>';
      if (poHidden) poHidden.value = '';
      poItems = [];
    });
  }

  function renderPo(po) {
    poItems = po.items || [];

    // Lock in the resolved internal id (this is what the GRN actually submits)
    if (poHidden) poHidden.value = po.nId || '';
    // Normalise the visible box to the canonical PO number
    if (po.vPoNumber) poInput.value = po.vPoNumber;

    // Auto-select the supplier from the PO (also fires the credit-info panel)
    if (supplierSel && po.nSupplierId) {
      supplierSel.value = String(po.nSupplierId);
      supplierSel.dispatchEvent(new Event('change'));
    }

    var stLbl = PO_STATUS[parseInt(po.nStatus, 10)] || 'Unknown';
    var rows = poItems.map(function (it) {
      var ordered  = parseFloat(it.nQtyOrdered)  || 0;
      var received = parseFloat(it.nQtyReceived) || 0;
      var rem      = ordered - received;
      return '<tr>'
        + '<td><div style="font-weight:600">' + esc(it.vBrandName || '') + '</div>'
        + '<div style="font-size:10px;color:var(--tx3)">' + esc(it.vGenericName || '') + '</div></td>'
        + '<td style="text-align:center">' + ordered + '</td>'
        + '<td style="text-align:center">' + received + '</td>'
        + '<td style="text-align:center;font-weight:700;color:var(--ok)">' + (rem > 0 ? rem : 0) + '</td>'
        + '<td style="text-align:right;font-family:monospace">₹' + ((parseFloat(it.nPurchaseRate) || 0).toFixed(2)) + '</td>'
        + '</tr>';
    }).join('');

    poPanel.innerHTML =
        '<div class="mchd">'
      +   '<span class="mcttl">🔗 Linked PO — ' + esc(po.vPoNumber || ('#' + po.nId)) + '</span>'
      +   '<span class="ast cd" style="margin-left:8px">' + esc(stLbl) + '</span>'
      +   '<span class="mcsp"></span>'
      +   '<button type="button" class="btn btnp btn-xs" id="js-po-fill">⬇ Load items into GRN</button>'
      + '</div>'
      + '<div class="card-body">'
      +   '<div class="frow3" style="margin-bottom:11px">'
      +     '<div><div class="dt-lbl">Supplier</div><div class="dt-val" style="font-weight:600">' + esc(po.vSupplierName || '—') + '</div></div>'
      +     '<div><div class="dt-lbl">PO Date</div><div class="dt-val">' + esc(po.dPoDate || '—') + '</div></div>'
      +     '<div><div class="dt-lbl">Expected</div><div class="dt-val">' + esc(po.dExpectedDate || '—') + '</div></div>'
      +   '</div>'
      +   (po.vGstin
            ? '<div class="fi-hint" style="margin-bottom:8px">GSTIN: ' + esc(po.vGstin) + ' · Credit: ' + esc(po.nCreditDays || 0) + ' days</div>'
            : '')
      +   '<div style="overflow-x:auto"><table class="btbl">'
      +     '<thead><tr><th>Drug</th><th style="text-align:center">Ordered</th><th style="text-align:center">Received</th><th style="text-align:center">Remaining</th><th style="text-align:right">Rate</th></tr></thead>'
      +     '<tbody>' + (rows || '<tr><td colspan="5" style="text-align:center;color:var(--tx3);padding:14px">No items on this PO</td></tr>') + '</tbody>'
      +   '</table></div>'
      + '</div>';

    var fillBtn = document.getElementById('js-po-fill');
    if (fillBtn) fillBtn.addEventListener('click', loadPoItemsIntoGrn);
  }

  function loadPoItemsIntoGrn() {
    if (!poItems.length) return;
    poItems.forEach(function (it) {
      var rem = (parseFloat(it.nQtyOrdered) || 0) - (parseFloat(it.nQtyReceived) || 0);
      addRow({
        id:      it.nDrugId,
        name:    it.vBrandName,
        generic: it.vGenericName,
        mrp:     it.nMrp,
        rate:    it.nPurchaseRate,
        gst:     it.nGstPct,
        hsn:     it.vHsnCode || ''
      }, rem > 0 ? rem : '');
    });
    if (typeof toast === 'function') toast('PO items loaded — fill in batch & expiry.', 'ok');
  }

  if (poLoad)  poLoad.addEventListener('click', fetchPo);
  if (poInput) {
    poInput.addEventListener('blur', fetchPo);
    // If the operator clears the box, drop the link
    poInput.addEventListener('input', function () {
      if (!this.value.trim()) clearPo();
    });
  }
  // Auto-load if editing a PO-linked GRN, or re-rendering after a validation error
  if ((poInput && poInput.value.trim()) || (poHidden && poHidden.value.trim())) {
    fetchPo();
  }

  // ── Init (recalc existing items on edit) ──────────────────────────────────
  updateAll();

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>