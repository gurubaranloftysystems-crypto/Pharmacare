<?php
// Views/expiry/disposal_form.php — PM-08 Disposal / Action Form
declare(strict_types=1);

$title  = 'Disposal Action — PM-08';
$module = 'expiry';
ob_start();

$batch  = $batch  ?? [];
$errors = $errors ?? [];
$old    = $old    ?? [];

use App\Modules\Expiry\ExpiryActionModel;

$daysLeft  = (int)   ($batch['nDaysLeft']     ?? 0);
$qty       = (float) ($batch['nQtyAvailable'] ?? 0);
$rate      = (float) ($batch['nPurchaseRate'] ?? 0);
$value     = (float) ($batch['nStockValue']   ?? $qty * $rate);
$isNarc    = (int)   ($batch['nIsNarcotic']   ?? 0) === 1;
$isCold    = (int)   ($batch['nColdChain']    ?? 0) === 1;
$isExpired = $daysLeft < 0;
$tier      = ExpiryActionModel::expiryTier($daysLeft);
$tierLbl   = ExpiryActionModel::tierLabel($tier);
$tierCls   = ExpiryActionModel::tierBadgeClass($tier);
$daysLbl   = ExpiryActionModel::daysLabel($daysLeft);

$oldAction = $old['vActionType']     ?? '';
$oldQty    = $old['nQtyActioned']    ?? '';
$oldMethod = $old['vDisposalMethod'] ?? '';
$oldNotes  = $old['vNotes']          ?? '';

$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);
?>

<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>/dashboard">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/expiry">Expiry Control</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/expiry/expired-stock">Expired Stock</a>
      <span class="sep">›</span>
      <span>Disposal Action</span>
    </div>
    <div class="pg-title">
      🗑 Disposal Action
      <span class="pg-tag">PM-08</span>
      <span class="tier <?= $tierCls ?>"><?= $tierLbl ?></span>
    </div>
  </div>
  <a href="<?= BASE_URL ?>/expiry/expired-stock" class="btn btns">← Back</a>
</div>

<?php if ($flashError): ?>
  <div class="errbx ani">⚠️ <?= htmlspecialchars($flashError, ENT_QUOTES) ?></div>
<?php endif; ?>
<?php if (!empty($errors['_'])): ?>
  <div class="errbx ani">⚠ <?= htmlspecialchars($errors['_'], ENT_QUOTES) ?></div>
<?php elseif (!empty($errors)): ?>
  <div class="errbx ani">⚠ Please fix the errors below.</div>
<?php endif; ?>

<form method="POST" action="<?= BASE_URL ?>/expiry/action"
      id="disposal-form" novalidate>
  <input type="hidden" name="csrf_token" value="<?= CSRF_TOKEN ?>">
  <input type="hidden" name="nBatchId"   value="<?= (int)$batch['nId'] ?>">
  <input type="hidden" name="nDrugId"    value="<?= (int)$batch['nDrugId'] ?>">

  <div class="pm-form-grid">

    <!-- Left column -->
    <div style="display:flex;flex-direction:column;gap:13px">

      <!-- Batch details card (read-only) -->
      <div class="mcard ani" style="animation-delay:.04s">
        <div class="mchd">
          <span class="mcttl">📦 Batch Details</span>
          <span class="tier <?= $tierCls ?>" style="margin-left:4px"><?= $tierLbl ?></span>
          <?php if ($isNarc): ?>
            <span class="flag flag-narc">Narcotic</span>
          <?php endif; ?>
          <?php if ($isCold): ?>
            <span class="flag flag-cold">Cold Chain</span>
          <?php endif; ?>
        </div>
        <div class="card-body">
          <div class="frow3" style="margin-bottom:11px">
            <div>
              <div class="dt-lbl">Drug (Brand)</div>
              <div class="dt-val" style="font-weight:700">
                <?= htmlspecialchars($batch['vBrandName'] ?? $batch['vGenericName'] ?? '—') ?>
              </div>
            </div>
            <div>
              <div class="dt-lbl">Generic Name</div>
              <div class="dt-val">
                <?= htmlspecialchars($batch['vGenericName'] ?? '—') ?>
              </div>
            </div>
            <div>
              <div class="dt-lbl">Dosage Form</div>
              <div class="dt-val">
                <?= htmlspecialchars($batch['vDosageForm'] ?? '—') ?>
              </div>
            </div>
          </div>
          <div class="frow3" style="margin-bottom:11px">
            <div>
              <div class="dt-lbl">Batch No</div>
              <div class="dt-val">
                <span class="bno"><?= htmlspecialchars($batch['vBatchNo'] ?? '—') ?></span>
              </div>
            </div>
            <div>
              <div class="dt-lbl">Expiry Date</div>
              <div class="dt-val"
                   style="font-weight:700;color:<?= $isExpired?'var(--err)':'var(--warn)' ?>">
                <?= !empty($batch['dExpiryDate'])
                    ? date('d M Y', strtotime($batch['dExpiryDate']))
                    : '—' ?>
              </div>
            </div>
            <div>
              <div class="dt-lbl">Days</div>
              <div class="dt-val">
                <span class="days <?= ExpiryActionModel::daysClass($tier) ?>">
                  <?= $daysLbl ?>
                </span>
              </div>
            </div>
          </div>
          <div class="frow3">
            <div>
              <div class="dt-lbl">Qty Available</div>
              <div class="dt-val" style="font-weight:700">
                <?= number_format($qty, 2) ?>
              </div>
            </div>
            <div>
              <div class="dt-lbl">Purchase Rate</div>
              <div class="dt-val">₹<?= number_format($rate, 2) ?></div>
            </div>
            <div>
              <div class="dt-lbl">Write-off Value</div>
              <div class="dt-val" style="font-weight:700;color:var(--err)">
                <?= $value >= 100000
                    ? '₹'.number_format($value/100000,1).'L'
                    : '₹'.number_format($value,0) ?>
              </div>
            </div>
          </div>
          <?php if (!empty($batch['vLocation'])): ?>
            <div style="margin-top:10px">
              <div class="dt-lbl">Storage Location</div>
              <div class="dt-val">📍 <?= htmlspecialchars($batch['vLocation']) ?></div>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Narcotic warning -->
      <?php if ($isNarc): ?>
      <div class="mcard ani" style="background:var(--errb);border-color:var(--err);animation-delay:.05s">
        <div style="padding:12px 14px;font-size:11px;color:var(--err);line-height:1.7">
          <div style="font-weight:700;margin-bottom:4px">🔒 Narcotic — Approval Required</div>
          This batch contains a narcotic drug. The disposal will be saved as
          <strong>Pending</strong> and must be approved by a pharmacyAdmin
          before the stock write-off is finalised.<br>
          A compliance notification will be sent automatically.
        </div>
      </div>
      <?php endif; ?>

      <!-- Cold-chain warning -->
      <?php if ($isCold): ?>
      <div class="mcard ani" style="background:var(--infb);border-color:var(--inf);animation-delay:.055s">
        <div style="padding:12px 14px;font-size:11px;color:var(--inf);line-height:1.7">
          <div style="font-weight:700;margin-bottom:4px">🌡 Cold-Chain — Temperature Log Required</div>
          This is a cold-chain item. The <strong>Notes</strong> field below must
          include the temperature log reference or disposal temperature record.
          The form will be rejected if Notes is left blank.
        </div>
      </div>
      <?php endif; ?>

      <!-- Action form -->
      <div class="mcard ani" style="animation-delay:.06s">
        <div class="mchd"><span class="mcttl">⚙️ Disposal Action</span></div>
        <div class="card-body" style="display:flex;flex-direction:column;gap:13px">

          <!-- Action Type -->
          <div>
            <label class="fl">
              Action Type <span class="req">*</span>
            </label>
            <div style="display:flex;flex-direction:column;gap:8px;margin-top:5px">

              <label class="radio-opt <?= $oldAction==='write_off'?'selected':'' ?>"
                     id="lbl-write-off">
                <input type="radio" name="vActionType" value="write_off"
                       <?= $oldAction==='write_off'?'checked':'' ?>
                       <?= empty($oldAction)?'':''; ?> required>
                <div>
                  <div style="font-weight:600;font-size:12px">🗑 Write Off</div>
                  <div style="font-size:10px;color:var(--tx3)">
                    Permanently removes stock — posts to tbl_stock_adjustments
                  </div>
                </div>
              </label>

              <label class="radio-opt <?= $oldAction==='supplier_return'?'selected':'' ?>"
                     id="lbl-supplier-return">
                <input type="radio" name="vActionType" value="supplier_return"
                       <?= $oldAction==='supplier_return'?'checked':'' ?>>
                <div>
                  <div style="font-weight:600;font-size:12px">📦 Return to Supplier</div>
                  <div style="font-size:10px;color:var(--tx3)">
                    Logs the return — use for credit note reconciliation
                  </div>
                </div>
              </label>

              <label class="radio-opt <?= $oldAction==='quarantine'?'selected':'' ?>"
                     id="lbl-quarantine">
                <input type="radio" name="vActionType" value="quarantine"
                       <?= $oldAction==='quarantine'?'checked':'' ?>>
                <div>
                  <div style="font-weight:600;font-size:12px">🔒 Quarantine</div>
                  <div style="font-size:10px;color:var(--tx3)">
                    Marks batch as non-sellable — stock quantity unchanged
                  </div>
                </div>
              </label>

            </div>
            <?php if (!empty($errors['vActionType'])): ?>
              <div class="fi-err">⚠ <?= htmlspecialchars($errors['vActionType']) ?></div>
            <?php endif; ?>
          </div>

          <!-- Qty -->
          <div>
            <label class="fl">
              Quantity to Action <span class="req">*</span>
              <span style="font-weight:400;color:var(--tx3)">
                (max: <?= number_format($qty, 2) ?>)
              </span>
            </label>
            <input type="number" name="nQtyActioned"
                   class="fi <?= !empty($errors['nQtyActioned'])?'is-invalid':'' ?>"
                   min="0.01" max="<?= $qty ?>" step="0.01"
                   value="<?= htmlspecialchars((string)$oldQty) ?>"
                   placeholder="Enter quantity" required>
            <?php if (!empty($errors['nQtyActioned'])): ?>
              <div class="fi-err">⚠ <?= htmlspecialchars($errors['nQtyActioned']) ?></div>
            <?php endif; ?>
          </div>

          <!-- Disposal Method (shown for write_off and supplier_return) -->
          <div id="method-row"
               style="<?= $oldAction==='quarantine'?'display:none':'' ?>">
            <label class="fl">
              Disposal Method
              <span class="req" id="method-req">*</span>
            </label>
            <select name="vDisposalMethod"
                    class="fi <?= !empty($errors['vDisposalMethod'])?'is-invalid':'' ?>">
              <option value="">— Select disposal method —</option>
              <?php foreach (ExpiryActionModel::disposalMethods() as $m): ?>
                <option value="<?= htmlspecialchars($m) ?>"
                        <?= $oldMethod===$m?'selected':'' ?>>
                  <?= htmlspecialchars($m) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if (!empty($errors['vDisposalMethod'])): ?>
              <div class="fi-err">⚠ <?= htmlspecialchars($errors['vDisposalMethod']) ?></div>
            <?php endif; ?>
          </div>

          <!-- Notes -->
          <div>
            <label class="fl">
              Notes
              <?php if ($isCold): ?>
                <span class="req">* (Cold-chain mandatory)</span>
              <?php endif; ?>
            </label>
            <textarea name="vNotes"
                      class="fi <?= !empty($errors['vNotes'])?'is-invalid':'' ?>"
                      rows="3"
                      placeholder="<?= $isCold
                          ? 'Temperature log reference, disposal temperature, date/time of disposal…'
                          : 'Reason for disposal, reference numbers, supplier contact details…' ?>">
              <?= htmlspecialchars($oldNotes) ?>
            </textarea>
            <?php if (!empty($errors['vNotes'])): ?>
              <div class="fi-err">⚠ <?= htmlspecialchars($errors['vNotes']) ?></div>
            <?php endif; ?>
          </div>

        </div>
      </div>

    </div>

    <!-- Right column -->
    <div style="display:flex;flex-direction:column;gap:13px">

      <!-- Summary -->
      <div class="mcard ani" style="animation-delay:.08s">
        <div class="mchd"><span class="mcttl">📋 Action Summary</span></div>
        <div class="card-body">
          <div class="dtrow">
            <span class="dtlbl">Batch</span>
            <span class="dtval">
              <span class="bno"><?= htmlspecialchars($batch['vBatchNo'] ?? '—') ?></span>
            </span>
          </div>
          <div class="dtrow">
            <span class="dtlbl">Drug</span>
            <span class="dtval" style="font-weight:600;text-align:right;max-width:140px;
                                        overflow:hidden;text-overflow:ellipsis;
                                        white-space:nowrap">
              <?= htmlspecialchars($batch['vBrandName'] ?? $batch['vGenericName'] ?? '—') ?>
            </span>
          </div>
          <div class="dtrow">
            <span class="dtlbl">Available Qty</span>
            <span class="dtval" style="font-weight:700">
              <?= number_format($qty, 2) ?>
            </span>
          </div>
          <div class="dtrow">
            <span class="dtlbl">Write-off Value</span>
            <span class="dtval" style="color:var(--err);font-weight:700">
              <?= $value >= 100000
                  ? '₹'.number_format($value/100000,1).'L'
                  : '₹'.number_format($value,0) ?>
            </span>
          </div>
          <div class="dtrow" id="js-calc-row" style="display:none">
            <span class="dtlbl">Action Value</span>
            <span class="dtval" id="js-calc-val"
                  style="color:var(--err);font-weight:700">₹0</span>
          </div>
          <?php if ($isNarc): ?>
          <div class="dtrow">
            <span class="dtlbl">Approval</span>
            <span class="dtval">
              <span class="ast cd">Pending</span>
            </span>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Submit -->
      <div class="mcard ani" style="animation-delay:.1s">
        <div class="card-body" style="display:flex;flex-direction:column;gap:8px">
          <button type="submit" class="btn btnp btn-full"
                  style="background:var(--err);border-color:var(--err)">
            🗑 Confirm Disposal Action
          </button>
          <a href="<?= BASE_URL ?>/expiry/expired-stock"
             class="btn btns btn-full" style="text-align:center">
            Cancel
          </a>
        </div>
      </div>

      <!-- Info -->
      <div class="mcard" style="background:var(--infb);border-color:var(--inf)">
        <div style="padding:12px 13px;font-size:11px;color:var(--inf);line-height:1.7">
          <div style="font-weight:700;margin-bottom:4px">ℹ️ What Happens on Submit</div>
          <strong>Write Off</strong> — Inserts <code>tbl_stock_adjustments</code>
          (expired_disposal) + <code>tbl_stock_ledger</code>. Decrements
          <code>nQtyAvailable</code> immediately.<br><br>
          <strong>Return to Supplier</strong> — Logs the action. Use for
          credit note reconciliation with the supplier.<br><br>
          <strong>Quarantine</strong> — Sets <code>nStatus = 2</code>.
          Stock quantity unchanged. Batch blocked from sale.
        </div>
      </div>

    </div>
  </div>
</form>

<style>
.radio-opt {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 10px 12px;
  border: 1px solid var(--bdl);
  border-radius: 8px;
  cursor: pointer;
  transition: all .15s;
}
.radio-opt:hover   { border-color: var(--ph); background: var(--phb); }
.radio-opt.selected { border-color: var(--ph); background: var(--phb); }
.radio-opt input[type="radio"] { margin-top: 2px; flex-shrink: 0; }
.fi-err { font-size: 10px; color: var(--err); margin-top: 3px; }
.card-body { padding: 13px 14px; }
</style>

<script>
(function () {
  'use strict';

  var form       = document.getElementById('disposal-form');
  var methodRow  = document.getElementById('method-row');
  var methodReq  = document.getElementById('method-req');
  var calcRow    = document.getElementById('js-calc-row');
  var calcVal    = document.getElementById('js-calc-val');
  var qtyInput   = form.querySelector('[name="nQtyActioned"]');
  var rate       = <?= $rate ?>;

  // ── Radio option visual highlight ────────────────────────────────────────
  document.querySelectorAll('.radio-opt input[type="radio"]').forEach(function (r) {
    r.addEventListener('change', function () {
      document.querySelectorAll('.radio-opt').forEach(function (l) {
        l.classList.remove('selected');
      });
      this.closest('.radio-opt').classList.add('selected');
      updateMethodRow(this.value);
    });
  });

  function updateMethodRow(actionType) {
    if (!methodRow) return;
    var show = (actionType === 'write_off' || actionType === 'supplier_return');
    methodRow.style.display = show ? '' : 'none';
    if (methodReq) methodReq.style.display = (actionType === 'write_off') ? '' : 'none';
  }

  // Init on page load (handles validation re-render)
  var checked = form.querySelector('[name="vActionType"]:checked');
  if (checked) {
    checked.closest('.radio-opt').classList.add('selected');
    updateMethodRow(checked.value);
  }

  // ── Live write-off value calculation ─────────────────────────────────────
  if (qtyInput) {
    qtyInput.addEventListener('input', function () {
      var qty = parseFloat(this.value) || 0;
      if (qty > 0 && rate > 0) {
        calcRow.style.display = '';
        calcVal.textContent   = '₹' + (qty * rate).toLocaleString('en-IN',
          { minimumFractionDigits: 0, maximumFractionDigits: 0 });
      } else {
        calcRow.style.display = 'none';
      }
    });
  }

  // ── Client-side validation before submit ─────────────────────────────────
  form.addEventListener('submit', function (e) {
    var actionType = (form.querySelector('[name="vActionType"]:checked') || {}).value || '';
    var qty        = parseFloat(qtyInput ? qtyInput.value : 0) || 0;
    var method     = (form.querySelector('[name="vDisposalMethod"]') || {}).value || '';
    var notes      = (form.querySelector('[name="vNotes"]') || {}).value.trim();
    var isCold     = <?= $isCold ? 'true' : 'false' ?>;
    var maxQty     = <?= $qty ?>;
    var errs       = [];

    if (!actionType)      errs.push('Please select an action type.');
    if (qty <= 0)         errs.push('Quantity must be greater than zero.');
    if (qty > maxQty)     errs.push('Quantity exceeds available stock (' + maxQty + ').');
    if (actionType === 'write_off' && !method) {
      errs.push('Disposal method is required for write-off.');
    }
    if (isCold && !notes) {
      errs.push('Temperature log note is mandatory for cold-chain items.');
    }

    if (errs.length) {
      e.preventDefault();
      if (typeof toast === 'function') toast(errs[0], 'err');
    }
  });

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>