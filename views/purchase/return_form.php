<?php
// Views/purchase/return_form.php — PM-03 Purchase Return Create
declare(strict_types=1);

$title  = 'New Purchase Return — PM-03';
$module = 'purchase';
ob_start();

$grn     = $grn     ?? [];
$errors  = $errors  ?? [];
$old     = $old     ?? [];
$items   = $grn['items'] ?? [];

$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);
?>

<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>/dashboard">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/purchase">Purchase Management</a>
      <span class="sep">›</span>
      <span>New Purchase Return</span>
    </div>
    <div class="pg-title">
      ↩️ New Purchase Return
      <span class="pg-tag">PM-03</span>
      <span class="ast cd">Pending</span>
    </div>
  </div>
  <a href="<?= BASE_URL ?>/purchase/grn/<?= (int)$grn['nId'] ?>/view" class="btn btns">← Back to GRN</a>
</div>

<?php if ($flashError): ?>
  <div class="errbx ani">⚠️ <?= htmlspecialchars($flashError, ENT_QUOTES) ?></div>
<?php endif; ?>
<?php if (!empty($errors['_'])): ?>
  <div class="errbx ani">⚠ <?= htmlspecialchars($errors['_'], ENT_QUOTES) ?></div>
<?php elseif (!empty($errors)): ?>
  <div class="errbx ani">⚠ Please fix the errors below.</div>
<?php endif; ?>
<?php if (!empty($errors['vReason'])): ?>
  <div class="errbx ani">⚠ <?= htmlspecialchars($errors['vReason'], ENT_QUOTES) ?></div>
<?php endif; ?>
<?php if (!empty($errors['items'])): ?>
  <div class="errbx ani">⚠ <?= htmlspecialchars($errors['items'], ENT_QUOTES) ?></div>
<?php endif; ?>

<form method="POST" action="<?= BASE_URL ?>/purchase/return/store" id="return-form" novalidate>
  <input type="hidden" name="csrf_token" value="<?= CSRF_TOKEN ?>">
  <input type="hidden" name="nGrnId" value="<?= (int)$grn['nId'] ?>">

  <div class="pm-form-grid">

    <div style="display:flex;flex-direction:column;gap:13px">

      <!-- GRN Reference card -->
      <div class="mcard ani" style="animation-delay:.04s">
        <div class="mchd"><span class="mcttl">🚚 GRN Reference</span></div>
        <div class="card-body">
          <div class="frow3">
            <div>
              <div class="dt-lbl">GRN Number</div>
              <div class="dt-val"><code style="background:var(--sur2);padding:3px 8px;border-radius:5px;font-size:12px"><?= htmlspecialchars($grn['vGrnNumber'] ?? '—') ?></code></div>
            </div>
            <div>
              <div class="dt-lbl">Supplier</div>
              <div class="dt-val" style="font-weight:600"><?= htmlspecialchars($grn['vSupplierName'] ?? '—') ?></div>
            </div>
            <div>
              <div class="dt-lbl">GRN Date</div>
              <div class="dt-val"><?= !empty($grn['dGrnDate']) ? date('d M Y', strtotime($grn['dGrnDate'])) : '—' ?></div>
            </div>
          </div>
        </div>
      </div>

      <!-- Reason -->
      <div class="mcard ani" style="animation-delay:.06s">
        <div class="mchd"><span class="mcttl">📝 Return Reason</span></div>
        <div class="card-body">
          <textarea name="vReason" class="fi <?= !empty($errors['vReason']) ? 'is-invalid' : '' ?>"
                    rows="3" placeholder="Mandatory — e.g. Damaged goods, wrong batch, near expiry…"
                    required><?= htmlspecialchars($old['vReason'] ?? '') ?></textarea>
        </div>
      </div>

      <!-- Items to return -->
      <div class="mcard ani" style="animation-delay:.08s">
        <div class="mchd">
          <span class="mcttl">💊 Items to Return</span>
          <span class="mccnt"><?= count($items) ?> item<?= count($items) !== 1 ? 's' : '' ?> on GRN</span>
        </div>
        <div style="overflow-x:auto">
          <table class="btbl">
            <thead>
              <tr>
                <th>Drug</th>
                <th>Batch No</th>
                <th>Qty Received</th>
                <th>Rate (₹)</th>
                <th>Qty to Return <span class="req">*</span></th>
                <th>Return Value</th>
              </tr>
            </thead>
            <tbody id="js-ret-tbody">
              <?php if (empty($items)): ?>
                <tr><td colspan="6">
                  <div class="empty-state" style="padding:24px">
                    <div class="empty-state-ico">📦</div>
                    <div class="empty-state-ttl">No items on this GRN</div>
                  </div>
                </td></tr>
              <?php else:
                foreach ($items as $i => $item):
                  $oldQty = (float)($old['nQtyReturned'][$i] ?? 0);
              ?>
                <tr class="js-ret-row">
                  <td>
                    <input type="hidden" name="nGrnItemId[]" value="<?= (int)$item['nId'] ?>">
                    <input type="hidden" name="nBatchId[]" value="<?= (int)($item['nBatchId'] ?? 0) ?>">
                    <input type="hidden" name="nDrugId[]" value="<?= (int)$item['nDrugId'] ?>">
                    <input type="hidden" name="nPurchaseRate[]" value="<?= (float)$item['nPurchaseRate'] ?>">
                    <div class="dn"><?= htmlspecialchars($item['vBrandName'] ?? '') ?></div>
                    <div class="ds"><?= htmlspecialchars($item['vGenericName'] ?? '') ?></div>
                  </td>
                  <td><span class="bno"><?= htmlspecialchars($item['vBatchNo'] ?? '—') ?></span></td>
                  <td style="text-align:center"><?= number_format((float)$item['nQtyReceived'], 2) ?></td>
                  <td>₹<?= number_format((float)$item['nPurchaseRate'], 2) ?></td>
                  <td>
                    <input type="number" name="nQtyReturned[]" class="fi js-ret-calc"
                           min="0" max="<?= (float)$item['nQtyReceived'] ?>" step="0.01"
                           value="<?= $oldQty ?>" placeholder="0">
                  </td>
                  <td>
                    <span class="js-ret-line" style="font-family:monospace;font-weight:700;color:var(--warn)">₹0</span>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>

    </div>

    <!-- Right column -->
    <div style="display:flex;flex-direction:column;gap:13px">

      <div class="mcard ani" style="animation-delay:.1s">
        <div class="mchd"><span class="mcttl">💰 Return Summary</span></div>
        <div class="card-body">
          <div class="dtrow"><span class="dtlbl">Items to Return</span><span class="dtval" id="js-ret-cnt">0</span></div>
          <div class="dtrow">
            <span class="dtlbl">Total Return Value</span>
            <span class="dtval" id="js-ret-total" style="font-size:16px;color:var(--warn);font-weight:700">₹0.00</span>
          </div>
        </div>
      </div>

      <div class="mcard ani" style="animation-delay:.12s">
        <div class="card-body" style="display:flex;flex-direction:column;gap:8px">
          <button type="submit" class="btn btnp btn-full">↩️ Create Return (Pending)</button>
          <a href="<?= BASE_URL ?>/purchase/grn/<?= (int)$grn['nId'] ?>/view"
             class="btn btns btn-full" style="text-align:center">Cancel</a>
        </div>
      </div>

      <div class="mcard" style="background:var(--infb);border-color:var(--inf)">
        <div style="padding:12px 13px;font-size:11px;color:var(--inf);line-height:1.7">
          <div style="font-weight:700;margin-bottom:4px">ℹ️ How Returns Work</div>
          Creating a return saves it as <strong>Pending</strong> (no stock change).<br>
          Use <strong>Confirm</strong> on the Returns list to decrement stock from batches.
        </div>
      </div>

    </div>
  </div>
</form>

<script>
(function () {
  'use strict';

  var tbody = document.getElementById('js-ret-tbody');

  tbody.addEventListener('input', function (e) {
    if (!e.target.classList.contains('js-ret-calc')) return;
    updateAll();
  });

  function updateAll() {
    var total = 0, cnt = 0;
    tbody.querySelectorAll('.js-ret-row').forEach(function (tr) {
      var qty  = parseFloat(tr.querySelector('[name="nQtyReturned[]"]').value) || 0;
      var rate = parseFloat(tr.querySelector('[name="nPurchaseRate[]"]').value) || 0;
      var line = qty * rate;
      tr.querySelector('.js-ret-line').textContent = '₹' + line.toFixed(2);
      if (qty > 0) { total += line; cnt++; }
    });
    document.getElementById('js-ret-total').textContent = '₹' + total.toFixed(2);
    document.getElementById('js-ret-cnt').textContent   = cnt + ' item' + (cnt !== 1 ? 's' : '');
  }

  updateAll();
}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>