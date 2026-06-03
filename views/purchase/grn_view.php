<?php
// Views/purchase/grn_view.php
// GRN detail page — reached via 👁 View button on GRN list
// Route: GET /purchase/grn/{id}/view → PurchaseController::grnView()
// Variables in scope:
//   $grn          (array)  — GRN header + items from PurchaseService::findGrnById()
//   $canFinancial (bool)   — can see invoice / financial data
//   $canCancel    (bool)   — can cancel GRN
//   $canReturn    (bool)   — can raise purchase return
declare(strict_types=1);

$title  = 'GRN Detail';
$module = 'purchase';
ob_start();

// ── Status helpers ────────────────────────────────────────────────────────
$statusLabel = [0 => 'Cancelled', 1 => 'Draft', 2 => 'Verified', 3 => 'Confirmed'];
$statusCls   = [0 => 'cx',        1 => 'ip',    2 => 'ph2',      3 => 'ci'];

$grnStatus    = (int) ($grn['nStatus'] ?? 1);
$statusTxt    = $statusLabel[$grnStatus] ?? 'Unknown';
$statusBadge  = $statusCls[$grnStatus]   ?? 'ci';
$isConfirmed  = $grnStatus === 3;
$isDraft      = $grnStatus === 1;
$isCancelled  = $grnStatus === 0;

// ── Totals calculated from items ──────────────────────────────────────────
$subtotal = 0.0;
$gstAmt   = 0.0;
foreach (($grn['items'] ?? []) as $item) {
    $lineSub   = (float) $item['nQtyReceived'] * (float) $item['nPurchaseRate'];
    $subtotal += $lineSub;
    $gstAmt   += $lineSub * ((float) $item['nGstPct'] / 100);
}
$grandTotal = $subtotal + $gstAmt;
?>

<!-- ── Page header ──────────────────────────────────────────────────────── -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/purchase?tab=grn-list">Purchase</a>
      <span class="sep">›</span>
      <span>GRN Detail</span>
    </div>
    <div class="pg-title">
      🚚 <?= htmlspecialchars($grn['vGrnNumber'] ?? 'GRN') ?>
      <span class="pg-tag">PM-03</span>
      <span class="ast <?= $statusBadge ?>"><?= $statusTxt ?></span>
    </div>
  </div>
  <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:flex-end">
    <?php if ($isDraft): ?>
      <a href="<?= BASE_URL ?>/purchase/grn/<?= (int) $grn['nId'] ?>/edit"
         class="btn btns">✏️ Edit GRN</a>
      <button class="btn btnp" id="btn-confirm">✅ Confirm GRN</button>
    <?php endif; ?>
    <?php if (!$isCancelled && $canCancel && !$isConfirmed): ?>
      <button class="btn btn-danger" id="btn-cancel">✕ Cancel GRN</button>
    <?php endif; ?>
    <?php if ($isConfirmed && $canReturn): ?>
      <a href="<?= BASE_URL ?>/purchase/return/create?nGrnId=<?= (int) $grn['nId'] ?>"
         class="btn btns">↩️ Purchase Return</a>
    <?php endif; ?>
    <a href="<?= BASE_URL ?>/purchase?tab=grn-list" class="btn btns">← Back</a>
  </div>
</div>

<!-- ── Main grid ────────────────────────────────────────────────────────── -->
<div class="mgrid ani" style="animation-delay:.05s;align-items:start">

  <!-- ═══ LEFT COLUMN ══════════════════════════════════════════════════ -->
  <div style="display:flex;flex-direction:column;gap:13px">

    <!-- GRN Header card -->
    <div class="mcard">
      <div class="mchd">
        <span class="mcttl">📋 GRN Header</span>
      </div>
      <div class="card-body">
        <p class="sectlbl">Reference</p>
        <div class="dg2" style="margin-bottom:14px">
          <div>
            <div class="dt-lbl">GRN Number</div>
            <div class="dt-val">
              <code style="font-size:12px;background:var(--sur2);border:1px solid var(--bdl);
                           padding:3px 8px;border-radius:5px">
                <?= htmlspecialchars($grn['vGrnNumber'] ?? '—') ?>
              </code>
            </div>
          </div>
          <div>
            <div class="dt-lbl">GRN Date</div>
            <div class="dt-val"><?= htmlspecialchars($grn['dGrnDate'] ?? '—') ?></div>
          </div>
          <div>
            <div class="dt-lbl">Linked PO</div>
            <div class="dt-val">
              <?php if (!empty($grn['nPoId'])): ?>
                <a href="<?= BASE_URL ?>/purchase/orders/<?= (int) $grn['nPoId'] ?>/view"
                   class="btn btns btn-xs">🔗 PO #<?= (int) $grn['nPoId'] ?></a>
              <?php else: ?>
                <span style="color:var(--tx3);font-size:12px">Ad-hoc (no PO)</span>
              <?php endif; ?>
            </div>
          </div>
          <div>
            <div class="dt-lbl">Status</div>
            <div class="dt-val">
              <span class="ast <?= $statusBadge ?>"><?= $statusTxt ?></span>
            </div>
          </div>
        </div>

        <hr class="divider">
        <p class="sectlbl">Supplier</p>
        <div class="dg2" style="margin-bottom:14px">
          <div>
            <div class="dt-lbl">Supplier Name</div>
            <div class="dt-val"><?= htmlspecialchars($grn['vSupplierName'] ?? '—') ?></div>
          </div>
          <div>
            <div class="dt-lbl">Supplier Invoice No</div>
            <div class="dt-val"><?= htmlspecialchars($grn['vSupplierInvoiceNo'] ?? '—') ?></div>
          </div>
          <div>
            <div class="dt-lbl">Invoice Date</div>
            <div class="dt-val"><?= htmlspecialchars($grn['dSupplierInvoiceDate'] ?? '—') ?></div>
          </div>
        </div>

        <?php if (!$isConfirmed && $isDraft): ?>
          <div class="infobx" style="margin-top:8px">
            ℹ️ Stock is <strong>not updated</strong> until this GRN is confirmed.
          </div>
        <?php endif; ?>
        <?php if ($isCancelled): ?>
          <div class="errbx" style="margin-top:8px">
            🚫 This GRN has been cancelled. No inventory changes were made.
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Invoice summary (confirmed only, financial users) -->
    <?php if ($isConfirmed && $canFinancial && !empty($grn['invoice'])): ?>
    <div class="mcard">
      <div class="mchd">
        <span class="mcttl">🧾 Purchase Invoice</span>
        <?php
          $invStatus    = (int) ($grn['invoice']['nStatus'] ?? 1);
          $invStatusLbl = [1 => 'Unpaid', 2 => 'Partial', 3 => 'Paid', 0 => 'Cancelled'];
          $invStatusCls = [1 => 'ip',     2 => 'ph2',     3 => 'ci',   0 => 'cx'];
        ?>
        <span class="ast <?= $invStatusCls[$invStatus] ?? 'ip' ?>">
          <?= $invStatusLbl[$invStatus] ?? 'Unknown' ?>
        </span>
      </div>
      <div class="card-body">
        <div class="dg2">
          <div>
            <div class="dt-lbl">Invoice ID</div>
            <div class="dt-val">#<?= (int) $grn['invoice']['nId'] ?></div>
          </div>
          <div>
            <div class="dt-lbl">Invoice No</div>
            <div class="dt-val"><?= htmlspecialchars($grn['invoice']['vInvoiceNo'] ?? '—') ?></div>
          </div>
          <div>
            <div class="dt-lbl">Subtotal</div>
            <div class="dt-val">₹<?= number_format((float) $grn['invoice']['nSubtotal'], 2) ?></div>
          </div>
          <div>
            <div class="dt-lbl">GST Amount</div>
            <div class="dt-val">₹<?= number_format((float) $grn['invoice']['nGstAmt'], 2) ?></div>
          </div>
          <div>
            <div class="dt-lbl">Discount</div>
            <div class="dt-val">₹<?= number_format((float) $grn['invoice']['nDiscountAmt'], 2) ?></div>
          </div>
          <div>
            <div class="dt-lbl">Total Payable</div>
            <div class="dt-val-big" style="color:var(--ok)">
              ₹<?= number_format((float) $grn['invoice']['nTotalAmt'], 2) ?>
            </div>
          </div>
        </div>
        <?php if ($invStatus === 1): ?>
          <button class="btn btnp" id="btn-pay-invoice" data-id="<?= (int) $grn['invoice']['nId'] ?>"
                  style="margin-top:12px">💰 Mark as Paid</button>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

  </div><!-- /LEFT -->

  <!-- ═══ RIGHT COLUMN ══════════════════════════════════════════════════ -->
  <div style="display:flex;flex-direction:column;gap:13px">

    <!-- Line items table -->
    <div class="mcard">
      <div class="mchd">
        <span class="mcttl">💊 Line Items</span>
        <span class="mccnt"><?= count($grn['items'] ?? []) ?></span>
      </div>

      <?php if (empty($grn['items'])): ?>
        <div class="empty-state" style="padding:24px">
          <div class="empty-state-ico">📦</div>
          <div class="empty-state-ttl">No items</div>
          <div class="empty-state-sub">This GRN has no line items.</div>
        </div>
      <?php else: ?>
        <div style="overflow-x:auto">
          <table class="btbl" role="table" aria-label="GRN line items">
            <thead>
              <tr>
                <th>#</th>
                <th>Drug</th>
                <th>Batch No</th>
                <th>Expiry</th>
                <th class="td-num">Qty Recd</th>
                <th class="td-num">Free Qty</th>
                <th class="td-num">Rate (₹)</th>
                <th class="td-num">MRP (₹)</th>
                <th class="td-num">GST %</th>
                <th class="td-num">Line Total</th>
                <th>Batch ID</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach (($grn['items'] ?? []) as $i => $item):
                $lineTotal = (float) $item['nQtyReceived'] * (float) $item['nPurchaseRate'];
                $expiry    = $item['dExpiryDate'] ?? '';
                $today     = date('Y-m-d');
                $expCls    = $expiry < $today ? 'color:var(--err)' : ($expiry <= date('Y-m-d', strtotime('+90 days')) ? 'color:var(--warn)' : '');
              ?>
              <tr>
                <td><?= $i + 1 ?></td>
                <td>
                  <div class="dn"><?= htmlspecialchars($item['vBrandName'] ?? $item['vGenericName'] ?? ('Drug #'.$item['nDrugId'])) ?></div>
                </td>
                <td><span class="bno"><?= htmlspecialchars($item['vBatchNo'] ?? '—') ?></span></td>
                <td style="<?= $expCls ?>;font-size:12px"><?= htmlspecialchars($expiry ?: '—') ?></td>
                <td class="td-num"><?= number_format((float) $item['nQtyReceived'], 2) ?></td>
                <td class="td-num" style="color:var(--tx3)"><?= number_format((float) ($item['nFreeQty'] ?? 0), 2) ?></td>
                <td class="td-num">₹<?= number_format((float) $item['nPurchaseRate'], 2) ?></td>
                <td class="td-num">₹<?= number_format((float) $item['nMrp'], 2) ?></td>
                <td class="td-num"><?= number_format((float) $item['nGstPct'], 1) ?>%</td>
                <td class="td-num" style="font-weight:600">₹<?= number_format($lineTotal, 2) ?></td>
                <td>
                  <?php if (!empty($item['nBatchId'])): ?>
                    <a href="<?= BASE_URL ?>/inventory/<?= (int) $item['nBatchId'] ?>/view"
                       class="btn btns btn-xs" title="View batch in stock">
                      📦 #<?= (int) $item['nBatchId'] ?>
                    </a>
                  <?php else: ?>
                    <span style="color:var(--tx3);font-size:11px">Not in stock yet</span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <!-- Totals footer -->
        <div style="padding:12px 16px;border-top:1px solid var(--bdl);
                    display:flex;justify-content:flex-end">
          <div style="min-width:220px;display:flex;flex-direction:column;gap:4px">
            <div class="dtrow">
              <span class="dtlbl">Subtotal</span>
              <span class="dtval">₹<?= number_format($subtotal, 2) ?></span>
            </div>
            <div class="dtrow">
              <span class="dtlbl">GST (calculated)</span>
              <span class="dtval">₹<?= number_format($gstAmt, 2) ?></span>
            </div>
            <div class="dtrow" style="border-top:2px solid var(--bdl);padding-top:6px;margin-top:2px">
              <span class="dtlbl" style="font-weight:700;color:var(--tx)">Grand Total</span>
              <span class="dtval" style="font-size:14px;font-weight:700;color:var(--ok)">
                ₹<?= number_format($grandTotal, 2) ?>
              </span>
            </div>
          </div>
        </div>
      <?php endif; ?>
    </div><!-- /line items -->

  </div><!-- /RIGHT -->
</div><!-- /mgrid -->

<!-- ── Confirm modal ─────────────────────────────────────────────────────── -->
<?php if ($isDraft): ?>
<div class="ov" id="confirm-ov" role="dialog" aria-modal="true" aria-labelledby="confirm-ttl">
  <div class="pan" style="max-width:420px">
    <div class="panhd">
      <span class="panttl" id="confirm-ttl">✅ Confirm GRN</span>
      <button class="panx" onclick="document.getElementById('confirm-ov').classList.remove('open')"
              aria-label="Close">✕</button>
    </div>
    <div class="panbd">
      <div class="infobx" style="margin-bottom:14px">
        Confirming <strong><?= htmlspecialchars($grn['vGrnNumber'] ?? '') ?></strong> will:
        <ul style="margin:8px 0 0 16px;line-height:1.8">
          <li>Create stock batches in inventory</li>
          <li>Update PO received quantities (if linked)</li>
          <li>Generate a purchase invoice</li>
        </ul>
        <strong style="display:block;margin-top:8px">This action cannot be undone.</strong>
      </div>
      <div class="fg">
        <label class="fl">Trade Discount (₹) <span style="font-size:10px;color:var(--tx3)">optional</span></label>
        <input type="number" id="confirm-discount" class="fi" step="0.01" min="0" value="0"
               placeholder="0.00">
      </div>
      <div id="confirm-err"  class="errbx"  style="display:none"></div>
      <div id="confirm-warn" class="warnbx" style="display:none"></div>
    </div>
    <div class="panft">
      <button class="btn btnp" id="confirm-submit">✅ Confirm Now</button>
      <button class="btn btns"
              onclick="document.getElementById('confirm-ov').classList.remove('open')">Cancel</button>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
(function () {

  /* ── Confirm GRN ──────────────────────────────────────────────────────── */
  var btnConfirm = document.getElementById('btn-confirm');
  if (btnConfirm) {
    btnConfirm.addEventListener('click', function () {
      document.getElementById('confirm-ov').classList.add('open');
    });
  }

  var confirmSubmit = document.getElementById('confirm-submit');
  if (confirmSubmit) {
    confirmSubmit.addEventListener('click', function () {
      var errEl  = document.getElementById('confirm-err');
      var warnEl = document.getElementById('confirm-warn');
      errEl.style.display = warnEl.style.display = 'none';

      var discount = document.getElementById('confirm-discount').value || '0';
      var body = new URLSearchParams({
        nDiscountAmt: discount,
        csrf_token:   CSRF_TOKEN
      });

      confirmSubmit.disabled = true;
      confirmSubmit.textContent = '…';

      fetch(BASE_URL + '/purchase/grn/<?= (int) $grn['nId'] ?>/confirm', {
        method: 'POST', body: body,
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Content-Type': 'application/x-www-form-urlencoded'
        }
      })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        confirmSubmit.disabled = false;
        confirmSubmit.textContent = '✅ Confirm Now';
        if (!res.success) {
          errEl.textContent = res.message || 'Confirmation failed.';
          errEl.style.display = '';
          return;
        }
        if (res.warning) {
          warnEl.textContent = res.warning;
          warnEl.style.display = '';
        }
        toast('✅ GRN confirmed. Stock updated.', 'ok');
        setTimeout(function () { window.location.reload(); }, 1000);
      })
      .catch(function () {
        confirmSubmit.disabled = false;
        confirmSubmit.textContent = '✅ Confirm Now';
        errEl.textContent = 'Network error — please try again.';
        errEl.style.display = '';
      });
    });
  }

  /* ── Cancel GRN ───────────────────────────────────────────────────────── */
  var btnCancel = document.getElementById('btn-cancel');
  if (btnCancel) {
    btnCancel.addEventListener('click', function () {
      if (!confirm('Cancel this GRN? This cannot be undone.')) return;
      var body = new URLSearchParams({ csrf_token: CSRF_TOKEN });
      fetch(BASE_URL + '/purchase/grn/<?= (int) $grn['nId'] ?>/cancel', {
        method: 'POST', body: body,
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Content-Type': 'application/x-www-form-urlencoded'
        }
      })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.success) { alert(res.message || 'Cancel failed.'); return; }
        toast('GRN cancelled.', 'ok');
        setTimeout(function () { window.location.reload(); }, 800);
      })
      .catch(function () { alert('Network error.'); });
    });
  }

  /* ── Mark Invoice Paid ────────────────────────────────────────────────── */
  var btnPay = document.getElementById('btn-pay-invoice');
  if (btnPay) {
    btnPay.addEventListener('click', function () {
      if (!confirm('Mark this invoice as fully paid?')) return;
      var invoiceId = this.dataset.id;
      var body = new URLSearchParams({ csrf_token: CSRF_TOKEN });
      btnPay.disabled = true; btnPay.textContent = '…';
      fetch(BASE_URL + '/purchase/invoices/' + invoiceId + '/pay', {
        method: 'POST', body: body,
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Content-Type': 'application/x-www-form-urlencoded'
        }
      })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        btnPay.disabled = false; btnPay.textContent = '💰 Mark as Paid';
        if (!res.success) { alert(res.message || 'Failed.'); return; }
        toast('✅ Invoice marked as paid.', 'ok');
        setTimeout(function () { window.location.reload(); }, 800);
      })
      .catch(function () {
        btnPay.disabled = false; btnPay.textContent = '💰 Mark as Paid';
        alert('Network error.');
      });
    });
  }

  /* ── Toast ────────────────────────────────────────────────────────────── */
  window.toast = window.toast || function (msg) {
    var el = document.getElementById('toast');
    if (!el) return;
    document.getElementById('tmsg').textContent = msg;
    el.classList.add('show');
    clearTimeout(window._toastT);
    window._toastT = setTimeout(function () { el.classList.remove('show'); }, 3200);
  };

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>