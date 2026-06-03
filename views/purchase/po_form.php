<?php
// Views/purchase/po_form.php — PM-03 Purchase Order Create / Edit
declare(strict_types=1);

$isEdit     = $isEdit     ?? false;
$po         = $po         ?? [];
$errors     = $errors     ?? [];
$old        = $old        ?? [];
$suppliers  = $suppliers  ?? [];

$title     = $isEdit ? 'Edit Purchase Order — PM-03' : 'New Purchase Order — PM-03';
$module    = 'purchase';
ob_start();

/* helpers */
$fld = static function (string $key) use ($po, $old): string {
    if (isset($old[$key]) && $old[$key] !== '') return htmlspecialchars((string) $old[$key]);
    if (isset($po[$key])  && $po[$key]  !== null) return htmlspecialchars((string) $po[$key]);
    return '';
};
$err = static function (string $key) use ($errors): string {
    if (empty($errors[$key])) return '';
    return '<div class="fi-hint" style="color:var(--err)">⚠ ' . htmlspecialchars($errors[$key]) . '</div>';
};

$formAction = $isEdit
    ? BASE_URL . '/purchase/orders/' . (int)$po['nId'] . '/update'
    : BASE_URL . '/purchase/orders/store';

$items = $po['items'] ?? [];
?>

<!-- Page header -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>/dashboard">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/purchase">Purchase Management</a>
      <span class="sep">›</span>
      <span><?= $isEdit ? 'Edit PO' : 'New Purchase Order' ?></span>
    </div>
    <div class="pg-title">
      📋 <?= $isEdit ? 'Edit Purchase Order' : 'New Purchase Order' ?>
      <span class="pg-tag">PM-03</span>
      <?php if ($isEdit && !empty($po['vPoNumber'])): ?>
        <span class="ast cd"><?= htmlspecialchars($po['vPoNumber']) ?></span>
      <?php else: ?>
        <span class="ast cd">Draft</span>
      <?php endif; ?>
    </div>
  </div>
  <a href="<?= BASE_URL ?>/purchase?tab=po-list" class="btn btns">← Back</a>
</div>

<!-- Error banner -->
<?php if (!empty($errors['_'])): ?>
  <div class="errbx ani">⚠ <?= htmlspecialchars($errors['_'], ENT_QUOTES) ?></div>
<?php elseif (!empty($errors)): ?>
  <div class="errbx ani">⚠ Please fix the <?= count($errors) ?> error<?= count($errors) !== 1 ? 's' : '' ?> below.</div>
<?php endif; ?>

<form method="POST" action="<?= $formAction ?>" id="po-form" novalidate autocomplete="off">
  <input type="hidden" name="csrf_token" value="<?= CSRF_TOKEN ?>">

  <div class="pm-form-grid">

    <!-- ── LEFT COLUMN ──────────────────────────────────────────── -->
    <div style="display:flex;flex-direction:column;gap:13px">

      <!-- PO Header -->
      <div class="mcard ani" style="animation-delay:.04s">
        <div class="mchd"><span class="mcttl">📋 PO Header</span></div>
        <div class="card-body">
          <div class="frow3" style="margin-bottom:11px">

            <!-- Supplier -->
            <div class="fg fg-0">
              <label class="fl">Supplier <span class="req">*</span></label>
              <select name="nSupplierId" id="js-supplier"
                      class="fi fsel <?= !empty($errors['nSupplierId']) ? 'is-invalid' : '' ?>" required>
                <option value="">— Select supplier —</option>
                <?php foreach ($suppliers as $s):
                  $sel = (string)($old['nSupplierId'] ?? $po['nSupplierId'] ?? '') === (string)$s['nId'];
                ?>
                  <option value="<?= (int)$s['nId'] ?>"
                          data-credit="<?= (int)($s['nCreditDays'] ?? 0) ?>"
                          data-limit="<?= (float)($s['nCreditLimit'] ?? 0) ?>"
                          data-contact="<?= htmlspecialchars($s['vContactPerson'] ?? '', ENT_QUOTES) ?>"
                          data-phone="<?= htmlspecialchars($s['vPhone'] ?? '', ENT_QUOTES) ?>"
                          data-gstin="<?= htmlspecialchars($s['vGstin'] ?? '', ENT_QUOTES) ?>"
                          <?= $sel ? 'selected' : '' ?>>
                    <?= htmlspecialchars($s['vSupplierName']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <?= $err('nSupplierId') ?>
              <div class="fi-hint">Active suppliers only</div>
            </div>

            <!-- PO Date -->
            <div class="fg fg-0">
              <label class="fl">PO Date <span class="req">*</span></label>
              <input type="date" name="dPoDate"
                     class="fi <?= !empty($errors['dPoDate']) ? 'is-invalid' : '' ?>"
                     value="<?= $fld('dPoDate') ?: date('Y-m-d') ?>" required>
              <?= $err('dPoDate') ?>
            </div>

            <!-- Expected Delivery -->
            <div class="fg fg-0">
              <label class="fl">Expected Delivery</label>
              <input type="date" name="dExpectedDate"
                     class="fi <?= !empty($errors['dExpectedDate']) ? 'is-invalid' : '' ?>"
                     value="<?= $fld('dExpectedDate') ?>">
              <?= $err('dExpectedDate') ?>
              <div class="fi-hint">Optional — for supplier follow-up</div>
            </div>
          </div>

          <!-- Notes -->
          <div>
            <label class="fl">Notes</label>
            <textarea name="tNotes" class="fi" rows="2"
                      placeholder="Delivery instructions, special requirements…"><?= $fld('tNotes') ?></textarea>
          </div>
        </div>
      </div>

      <!-- Order Items -->
      <div class="mcard ani" style="animation-delay:.06s">
        <div class="mchd">
          <span class="mcttl">💊 Order Items</span>
          <span class="mccnt" id="js-item-count">0 lines</span>
          <span class="mcsp"></span>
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
                <th>Qty <span class="req">*</span></th>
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
                  <td colspan="7">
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
                      <input type="hidden" name="nDrugId[]" value="<?= (int)$item['nDrugId'] ?>">
                      <div class="dn"><?= htmlspecialchars($item['vBrandName'] ?? '') ?></div>
                      <div class="ds"><?= htmlspecialchars($item['vGenericName'] ?? '') ?></div>
                    </td>
                    <td><input type="number" name="nQtyOrdered[]" class="fi js-calc" min="1" step="1" value="<?= htmlspecialchars((string)($item['nQtyOrdered'] ?? '')) ?>" required></td>
                    <td><input type="number" name="nPurchaseRate[]" class="fi js-calc" min="0" step="0.01" value="<?= htmlspecialchars((string)($item['nPurchaseRate'] ?? '')) ?>" required></td>
                    <td><input type="number" name="nMrp[]" class="fi js-calc" min="0.01" step="0.01" value="<?= htmlspecialchars((string)($item['nMrp'] ?? '')) ?>" required></td>
                    <td><input type="number" name="nGstPct[]" class="fi js-calc" min="0" max="28" step="0.01" value="<?= htmlspecialchars((string)($item['nGstPct'] ?? '5')) ?>"></td>
                    <td><span class="js-line-total" style="font-family:monospace;font-weight:700;color:var(--ok)">₹0</span></td>
                    <td>
                      <button type="button" class="btn btns btn-xs js-remove-row"
                              style="color:var(--err);border-color:var(--errb)" title="Remove">✕</button>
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

    <!-- ── RIGHT COLUMN ──────────────────────────────────────────── -->
    <div style="display:flex;flex-direction:column;gap:13px">

      <!-- Order Summary -->
      <div class="mcard ani" style="animation-delay:.08s">
        <div class="mchd"><span class="mcttl">💰 Order Summary</span></div>
        <div class="card-body">
          <div class="dtrow"><span class="dtlbl">Subtotal</span><span class="dtval" id="js-subtotal">₹0.00</span></div>
          <div class="dtrow"><span class="dtlbl">Total GST</span><span class="dtval" id="js-gst">₹0.00</span></div>
          <div class="dtrow"><span class="dtlbl">Total Order Value</span><span class="dtval" id="js-grand" style="font-size:16px;color:var(--ok);font-weight:700">₹0.00</span></div>
          <div class="dtrow"><span class="dtlbl">Items</span><span class="dtval" id="js-item-total">0 lines</span></div>
        </div>
      </div>

      <!-- Supplier Info (populated on select) -->
      <div class="mcard ani" id="js-supplier-card" style="display:none;animation-delay:.1s">
        <div class="mchd"><span class="mcttl">🏭 Supplier Info</span></div>
        <div class="card-body" style="font-size:11px">
          <div class="dtrow"><span class="dtlbl">Contact</span><span class="dtval" id="js-sup-contact">—</span></div>
          <div class="dtrow"><span class="dtlbl">Phone</span><span class="dtval" id="js-sup-phone">—</span></div>
          <div class="dtrow"><span class="dtlbl">GSTIN</span><span class="dtval" id="js-sup-gstin">—</span></div>
          <div class="dtrow"><span class="dtlbl">Credit Days</span><span class="dtval" id="js-sup-credit">—</span></div>
          <div class="dtrow"><span class="dtlbl">Credit Limit</span><span class="dtval" id="js-sup-limit">—</span></div>
        </div>
      </div>

      <!-- Actions -->
      <div class="mcard ani" style="animation-delay:.12s">
        <div class="card-body" style="display:flex;flex-direction:column;gap:8px">
          <button type="submit" name="nAction" value="draft" class="btn btnp btn-full">
            💾 <?= $isEdit ? 'Update PO' : 'Save as Draft' ?>
          </button>
          <?php if (!$isEdit): ?>
            <button type="submit" name="nAction" value="send" class="btn btn-full"
                    style="background:var(--ok);color:#fff;border-color:var(--ok)">
              📨 Save &amp; Send PO
            </button>
          <?php endif; ?>
          <a href="<?= BASE_URL ?>/purchase" class="btn btns btn-full" style="text-align:center">Cancel</a>
        </div>
      </div>

      <!-- Help note -->
      <div class="mcard" style="background:var(--infb);border-color:var(--inf);animation-delay:.14s" class="ani">
        <div style="padding:12px 13px;font-size:11px;color:var(--inf);line-height:1.6">
          <strong>Draft → Send</strong><br>
          Saving as Draft does not notify the supplier. Use "Save &amp; Send PO" to email the PDF to the supplier's registered address.
        </div>
      </div>
    </div>

  </div><!-- /grid -->
</form>

<!-- Row template -->
<template id="tpl-item-row">
  <tr class="js-item-row">
    <td>
      <input type="hidden" name="nDrugId[]" value="">
      <div class="dn js-drug-name"></div>
      <div class="ds js-drug-generic"></div>
    </td>
    <td><input type="number" name="nQtyOrdered[]" class="fi js-calc" min="1" step="1" placeholder="0" required></td>
    <td><input type="number" name="nPurchaseRate[]" class="fi js-calc" min="0" step="0.01" placeholder="0.00" required></td>
    <td><input type="number" name="nMrp[]" class="fi js-calc" min="0.01" step="0.01" placeholder="0.00" required></td>
    <td><input type="number" name="nGstPct[]" class="fi js-calc" min="0" max="28" step="0.01" value="5"></td>
    <td><span class="js-line-total" style="font-family:monospace;font-weight:700;color:var(--ok)">₹0</span></td>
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
  var timer;

  /* ── Drug search ─────────────────────────────── */
  drugQ.addEventListener('input', function () {
    clearTimeout(timer);
    var q = this.value.trim();
    if (q.length < 2) { drugRes.style.display = 'none'; return; }
    timer = setTimeout(function () {
      fetch(BASE_URL + '/purchase/drug-search?q=' + encodeURIComponent(q))
        .then(function (r) { return r.json(); })
        .then(function (list) {
          if (!list.length) { drugRes.style.display = 'none'; return; }
          drugRes.innerHTML = list.map(function (d) {
            return '<div class="drug-result-item" data-id="' + d.nId + '"'
              + ' data-name="' + d.vBrandName + '"'
              + ' data-generic="' + (d.vGenericName || '') + '"'
              + ' data-mrp="' + (d.nMRP || d.nMrp || 0) + '"'
              + ' data-rate="' + (d.nPurchaseRate || 0) + '"'
              + ' data-gst="' + (d.nGstPct || 5) + '"'
              + ' style="padding:8px 12px;cursor:pointer;border-bottom:1px solid var(--bdl);font-size:12px">'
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
    drugQ.value = '';
    drugRes.style.display = 'none';
  });

  document.addEventListener('click', function (e) {
    if (!drugRes.contains(e.target) && e.target !== drugQ) drugRes.style.display = 'none';
  });

  /* ── Add row ─────────────────────────────────── */
  function addRow(d) {
    if (emptyRow) { emptyRow.remove(); emptyRow = null; }
    var clone = tpl.content.cloneNode(true);
    var tr    = clone.querySelector('tr');
    tr.querySelector('[name="nDrugId[]"]').value       = d.id    || '';
    tr.querySelector('.js-drug-name').textContent      = d.name  || '';
    tr.querySelector('.js-drug-generic').textContent   = d.generic || '';
    tr.querySelector('[name="nPurchaseRate[]"]').value = d.rate  || '';
    tr.querySelector('[name="nMrp[]"]').value          = d.mrp   || '';
    tr.querySelector('[name="nGstPct[]"]').value       = d.gst   || '5';
    tbody.appendChild(clone);
    updateAll();
  }

  /* ── Remove row ──────────────────────────────── */
  tbody.addEventListener('click', function (e) {
    var btn = e.target.closest('.js-remove-row');
    if (!btn) return;
    btn.closest('tr').remove();
    updateAll();
    if (!tbody.querySelector('.js-item-row')) {
      tbody.innerHTML = '<tr id="js-empty-row"><td colspan="7">'
        + '<div class="empty-state" style="padding:24px">'
        + '<div class="empty-state-ico">💊</div>'
        + '<div class="empty-state-sub">Search and add drugs above</div>'
        + '</div></td></tr>';
    }
  });

  /* ── Live totals ─────────────────────────────── */
  tbody.addEventListener('input', function (e) {
    if (e.target.classList.contains('js-calc')) {
      updateLineTotal(e.target.closest('tr'));
      updateSummary();
    }
  });

  function updateLineTotal(tr) {
    if (!tr) return;
    var qty  = parseFloat(tr.querySelector('[name="nQtyOrdered[]"]').value) || 0;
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
      var qty  = parseFloat(tr.querySelector('[name="nQtyOrdered[]"]').value) || 0;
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

  /* ── Supplier info panel ─────────────────────── */
  var supplierSel  = document.getElementById('js-supplier');
  var supplierCard = document.getElementById('js-supplier-card');
  if (supplierSel) {
    supplierSel.addEventListener('change', function () {
      var opt = this.options[this.selectedIndex];
      if (!this.value) { supplierCard.style.display = 'none'; return; }
      document.getElementById('js-sup-contact').textContent = opt.dataset.contact || '—';
      document.getElementById('js-sup-phone').textContent   = opt.dataset.phone   || '—';
      document.getElementById('js-sup-gstin').textContent   = opt.dataset.gstin   || '—';
      var days  = opt.dataset.credit;
      var limit = parseFloat(opt.dataset.limit || '0');
      document.getElementById('js-sup-credit').textContent = days  ? days + ' days' : '—';
      document.getElementById('js-sup-limit').textContent  = limit > 0 ? '₹' + limit.toLocaleString('en-IN') : 'No limit';
      supplierCard.style.display = '';
    });
    // Trigger on page load if editing
    if (supplierSel.value) supplierSel.dispatchEvent(new Event('change'));
  }

  // ── Expected date must be >= PO date ─────────────
  var poDateEl  = document.querySelector('[name="dPoDate"]');
  var expDateEl = document.querySelector('[name="dExpectedDate"]');
  if (poDateEl && expDateEl) {
    function checkExpectedDate() {
      if (expDateEl.value && poDateEl.value && expDateEl.value < poDateEl.value) {
        expDateEl.setCustomValidity('Expected delivery date cannot be before PO date.');
        expDateEl.style.borderColor = 'var(--err)';
      } else {
        expDateEl.setCustomValidity('');
        expDateEl.style.borderColor = '';
      }
    }
    expDateEl.addEventListener('change', checkExpectedDate);
    poDateEl.addEventListener('change', checkExpectedDate);
  }

  // Init
  updateAll();
}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>
