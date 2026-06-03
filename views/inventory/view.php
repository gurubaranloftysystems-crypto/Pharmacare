<?php
// Views/inventory/view.php
// Batch detail page — reached via 👁 button in inventory/index.php
// Route: GET /inventory/{id}/view  → InventoryController::view()
// Variables in scope: $batch (array), $movements (array from tbl_stock_ledger)
declare(strict_types=1);
use App\Modules\Inventory\BatchModel;

$title  = 'Batch Detail';
$module = 'inventory';
ob_start();

// ── Derived display values ────────────────────────────────────────────────
$today    = date('Y-m-d');
$expiry   = $batch['dExpiryDate'] ?? '';
$daysLeft = $expiry ? (int) ceil((strtotime($expiry) - strtotime($today)) / 86400) : 0;

$state    = BatchModel::stockState(
    (float) ($batch['nQtyAvailable'] ?? 0),
    (float) ($batch['nReOrderLevel'] ?? 10),
    $expiry
);
$badgeCls = BatchModel::stateBadgeClass($state);
$badgeLbl = BatchModel::stateLabel($state);

if ($expiry < $today) {
    $expiryDisplay = '<span class="ast cx">Expired (' . htmlspecialchars($expiry) . ')</span>';
} elseif ($daysLeft <= 30) {
    $expiryDisplay = '<span class="ast ip">' . $daysLeft . 'd left (' . htmlspecialchars($expiry) . ')</span>';
} else {
    $expiryDisplay = '<span class="ast ci">' . htmlspecialchars($expiry) . '</span>';
}

// Movement type labels + badge classes
$moveLabel = [
    'purchase'     => ['📥 Purchase',      'ci'],
    'sale'         => ['🛒 Sale',           'cx'],
    'return'       => ['↩️ Return',         'ph2'],
    'adjustment'   => ['✏️ Adjustment',     'ip'],
    'transfer_in'  => ['📦 Transfer In',    'ci'],
    'transfer_out' => ['📤 Transfer Out',   'cd'],
];
?>

<!-- ── Page header ─────────────────────────────────────────────────────── -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/inventory">Stock / Batches</a>
      <span class="sep">›</span>
      <span>Batch Detail</span>
    </div>
    <div class="pg-title">
      📦 <?= htmlspecialchars($batch['vBrandName'] ?? $batch['vGenericName']) ?>
      <span style="font-size:13px;font-weight:400;color:var(--tx3);margin-left:6px"><?= htmlspecialchars($batch['vGenericName']) ?></span>
      <span class="pg-tag">PM-04</span>
      <span class="ast <?= $badgeCls ?>"><?= $badgeLbl ?></span>
    </div>
  </div>
  <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:flex-end">
    <button class="btn btns" id="btn-adjust" aria-label="Adjust this batch">✏️ Adjust Stock</button>
    <a href="<?= BASE_URL ?>/inventory" class="btn btns" aria-label="Back to list">← Back to List</a>
  </div>
</div>

<!-- ── Two-column layout: detail left, ledger right ─────────────────────── -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:13px;align-items:start" class="ani" style="animation-delay:.05s">

  <!-- LEFT: Batch details ───────────────────────────────────────────────── -->
  <div style="display:flex;flex-direction:column;gap:13px">

    <!-- Drug info card -->
    <div class="mcard">
      <div class="mchd">
        <span class="mcttl">💊 Drug Information</span>
      </div>
      <div class="card-body">
        <p class="sectlbl">Identity</p>
        <div class="dg2" style="margin-bottom:14px">
          <div>
            <div class="dt-lbl">Generic Name</div>
            <div class="dt-val"><?= htmlspecialchars($batch['vGenericName']) ?></div>
          </div>
          <div>
            <div class="dt-lbl">Brand Name</div>
            <div class="dt-val"><?= htmlspecialchars($batch['vBrandName'] ?? '—') ?></div>
          </div>
          <div>
            <div class="dt-lbl">Dosage Form</div>
            <div class="dt-val"><?= htmlspecialchars($batch['vDosageForm'] ?? '—') ?></div>
          </div>
          <div>
            <div class="dt-lbl">Strength</div>
            <div class="dt-val"><?= htmlspecialchars($batch['vStrength'] ?? '—') ?></div>
          </div>
        </div>

        <hr class="divider">
        <p class="sectlbl">Batch Identity</p>
        <div class="dg2">
          <div>
            <div class="dt-lbl">Batch Number</div>
            <div class="dt-val">
              <code style="font-size:12px;background:var(--sur2);border:1px solid var(--bdl);
                           padding:3px 8px;border-radius:5px">
                <?= htmlspecialchars($batch['vBatchNo']) ?>
              </code>
            </div>
          </div>
          <div>
            <div class="dt-lbl">Supplier</div>
            <div class="dt-val"><?= htmlspecialchars($batch['vSupplierName'] ?? '—') ?></div>
          </div>
          <div>
            <div class="dt-lbl">Mfg Date</div>
            <div class="dt-val"><?= htmlspecialchars($batch['dMfgDate'] ?? '—') ?></div>
          </div>
          <div>
            <div class="dt-lbl">Expiry Date</div>
            <div class="dt-val"><?= $expiryDisplay ?></div>
          </div>
          <div>
            <div class="dt-lbl">Location</div>
            <div class="dt-val"><?= '—' ?></div>
          </div>
          <div>
            <div class="dt-lbl">GRN Item ID</div>
            <div class="dt-val">
              <?php if (!empty($batch['nGrnItemId'])): ?>
                <a href="<?= BASE_URL ?>/purchase/grn/<?= (int) $batch['nGrnItemId'] ?>"
                   class="btn btns btn-xs">🔗 GRN-<?= (int) $batch['nGrnItemId'] ?></a>
              <?php else: ?>
                —
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Pricing card -->
    <div class="mcard">
      <div class="mchd">
        <span class="mcttl">💰 Pricing & Tax</span>
      </div>
      <div class="card-body">
        <div class="dg3">
          <div>
            <div class="dt-lbl">Purchase Rate</div>
            <div class="dt-val-big">₹<?= number_format((float) $batch['nPurchaseRate'], 2) ?></div>
          </div>
          <div>
            <div class="dt-lbl">MRP</div>
            <div class="dt-val-big">₹<?= number_format((float) $batch['nMrp'], 2) ?></div>
          </div>
          <div>
            <div class="dt-lbl">Selling Price</div>
            <div class="dt-val-big">₹<?= number_format((float) $batch['nSellingPrice'], 2) ?></div>
          </div>
        </div>
        <hr class="divider">
        <div class="dg2">
          <div>
            <div class="dt-lbl">GST %</div>
            <div class="dt-val"><?= htmlspecialchars((string) $batch['nGstPct']) ?>%</div>
          </div>
          <div>
            <div class="dt-lbl">HSN Code</div>
            <div class="dt-val"><?= htmlspecialchars($batch['vHsnCode'] ?? '—') ?></div>
          </div>
        </div>
      </div>
    </div>

    <!-- Flags card -->
    <?php if ((int)($batch['nIsNarcotic'] ?? 0) || (int)($batch['nColdChain'] ?? 0)): ?>
    <div class="mcard">
      <div class="mchd">
        <span class="mcttl">⚠️ Drug Flags</span>
      </div>
      <div class="card-body" style="display:flex;gap:8px;flex-wrap:wrap">
        <?php if ((int) $batch['nIsNarcotic']): ?>
          <span class="ast cx">🔐 Narcotic / Controlled</span>
        <?php endif; ?>
        <?php if ((int) $batch['nColdChain']): ?>
          <span class="ast ph2">❄️ Cold Chain Required</span>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

  </div><!-- /LEFT -->

  <!-- RIGHT: Stock counters + movement ledger ──────────────────────────── -->
  <div style="display:flex;flex-direction:column;gap:13px">

    <!-- Stock counter card -->
    <div class="mcard">
      <div class="mchd">
        <span class="mcttl">📊 Stock Counters</span>
        <span class="mcsp"></span>
        <span class="ast <?= $badgeCls ?>"><?= $badgeLbl ?></span>
      </div>
      <div class="card-body">

        <!-- Live available qty — prominent -->
        <div style="text-align:center;padding:12px 0 16px">
          <div class="dt-lbl" style="text-align:center;margin-bottom:6px">Qty Available (Live)</div>
          <div style="font-family:'Instrument Sans',sans-serif;font-size:36px;font-weight:700;
                      color:<?= $state==='expired' ? 'var(--err)' : ($state==='low' ? 'var(--warn)' : 'var(--ok)') ?>">
            <?= number_format((float) $batch['nQtyAvailable'], 0) ?>
          </div>
          <div style="font-size:11px;color:var(--tx3);margin-top:3px">units</div>
          <?php if ($state === 'low'): ?>
            <div class="warnbx" style="margin-top:10px;font-size:11px">
              ⚠️ Below reorder level of <?= (int) $batch['nReOrderLevel'] ?> units
            </div>
          <?php endif; ?>
          <?php if ($state === 'expired'): ?>
            <div class="errbx" style="margin-top:10px;font-size:11px">
              🚫 Batch expired — write-off adjustment required
            </div>
          <?php endif; ?>
        </div>

        <hr class="divider">
        <p class="sectlbl">Component Breakdown</p>
        <div style="display:flex;flex-direction:column;gap:2px">

          <div class="dtrow">
            <span class="dtlbl">📥 Qty Received</span>
            <span class="dtval"><?= number_format((float) $batch['nQtyReceived'], 2) ?></span>
          </div>
          <div class="dtrow">
            <span class="dtlbl">🛒 Qty Sold</span>
            <span class="dtval" style="color:var(--err)">− <?= number_format((float) $batch['nQtySold'], 2) ?></span>
          </div>
          <div class="dtrow">
            <span class="dtlbl">↩️ Qty Returned</span>
            <span class="dtval" style="color:var(--ok)">+ <?= number_format((float) $batch['nQtyReturned'], 2) ?></span>
          </div>
          <div class="dtrow">
            <span class="dtlbl">✏️ Qty Adjusted (net)</span>
            <span class="dtval"><?= number_format((float) $batch['nQtyAdjusted'], 2) ?></span>
          </div>
          <div class="dtrow" style="border-top:2px solid var(--bdl);margin-top:4px;padding-top:8px">
            <span class="dtlbl" style="font-weight:700;color:var(--tx)">= Qty Available</span>
            <span class="dtval" style="font-size:14px;color:<?= $state==='ok' ? 'var(--ok)' : 'var(--warn)' ?>">
              <?= number_format((float) $batch['nQtyAvailable'], 2) ?>
            </span>
          </div>
        </div>

        <hr class="divider">
        <div class="dg2" style="margin-top:4px">
          <div>
            <div class="dt-lbl">Stock Value (cost)</div>
            <div class="dt-val">₹<?= number_format((float)$batch['nQtyAvailable'] * (float)$batch['nPurchaseRate'], 2) ?></div>
          </div>
          <div>
            <div class="dt-lbl">Reorder Level</div>
            <div class="dt-val"><?= (int) $batch['nReOrderLevel'] ?> units</div>
          </div>
        </div>

      </div>
    </div><!-- /stock counters card -->

    <!-- Movement history (stock ledger) ──────────────────────────────────── -->
    <div class="mcard">
      <div class="mchd">
        <span class="mcttl">📋 Movement History</span>
        <span class="mccnt"><?= count($movements) ?></span>
      </div>

      <?php if (empty($movements)): ?>
        <div class="empty-state" style="padding:24px">
          <div class="empty-state-ico">📋</div>
          <div class="empty-state-ttl">No ledger entries yet</div>
          <div class="empty-state-sub">Movements are recorded after the first purchase, sale, or adjustment</div>
        </div>
      <?php else: ?>
        <div style="overflow-x:auto;max-height:480px;overflow-y:auto">
          <table class="btbl" role="table" aria-label="Movement history">
            <thead>
              <tr>
                <th>Date / Time</th>
                <th>Type</th>
                <th class="td-num">Qty Change</th>
                <th class="td-num">Qty After</th>
                <th>Reference</th>
                <th>By</th>
                <th>Notes</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($movements as $m):
                $mt     = $m['vMovementType'] ?? 'adjustment';
                $mlabel = $moveLabel[$mt][0] ?? ucfirst($mt);
                $mcls   = $moveLabel[$mt][1] ?? 'ci';
                $qty    = (float) $m['nQtyChange'];
                $qtyCls = $qty >= 0 ? 'color:var(--ok)' : 'color:var(--err)';
                $qtyPfx = $qty >= 0 ? '+' : '';
              ?>
              <tr>
                <td data-label="Date" class="td-nowrap" style="font-size:11px;color:var(--tx2)">
                  <?= htmlspecialchars(date('d M Y H:i', strtotime($m['dCreatedAt']))) ?>
                </td>
                <td data-label="Type">
                  <span class="ast <?= $mcls ?>"><?= $mlabel ?></span>
                </td>
                <td class="td-num" data-label="Qty Change">
                  <span style="font-weight:700;<?= $qtyCls ?>">
                    <?= $qtyPfx . number_format($qty, 2) ?>
                  </span>
                </td>
                <td class="td-num" data-label="Qty After">
                  <?= number_format((float) $m['nQtyAfter'], 2) ?>
                </td>
                <td data-label="Reference" style="font-size:11px">
                  <?php if ($m['nReferenceId']): ?>
                    <span style="color:var(--tx3)"><?= htmlspecialchars($m['vReferenceType'] ?? '') ?></span>
                    <span style="font-family:monospace">#<?= (int) $m['nReferenceId'] ?></span>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
                <td data-label="By" style="font-size:11px">
                  <?= htmlspecialchars($m['vUserName'] ?? '—') ?>
                </td>
                <td data-label="Notes" style="font-size:11px;color:var(--tx3);max-width:140px">
                  <?= htmlspecialchars($m['vNotes'] ?? '—') ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

    </div><!-- /movement history card -->

  </div><!-- /RIGHT -->
</div><!-- /grid -->

<!-- ── Adjustment slide-over (same panel, re-used from index.php) ─────── -->
<div class="ov" id="adj-ov" role="dialog" aria-modal="true" aria-labelledby="adj-ttl">
  <div class="pan">
    <div class="panhd">
      <span class="panttl" id="adj-ttl">✏️ Stock Adjustment</span>
      <button class="panx" onclick="document.getElementById('adj-ov').classList.remove('open')" aria-label="Close">✕</button>
    </div>
    <div class="panbd">

      <input type="hidden" id="adj-batch-id" value="<?= (int) $batch['nId'] ?>">
      <input type="hidden" id="adj-drug-id"  value="<?= (int) $batch['nDrugId'] ?>">

      <div class="fg">
        <label class="fl">Batch</label>
        <input type="text" class="fi" readonly
               value="<?= htmlspecialchars($batch['vBatchNo'] . ' — ' . ($batch['vBrandName'] ?? $batch['vGenericName'])) ?>">
      </div>

      <div class="frow">
        <div class="fg">
          <label class="fl">Current Qty</label>
          <input type="number" id="adj-qty-before" class="fi" readonly
                 value="<?= (float) $batch['nQtyAvailable'] ?>">
        </div>
        <div class="fg">
          <label class="fl">Adjustment Delta <span class="req">*</span>
            <span style="font-size:10px;color:var(--tx3)">(+ in / − out)</span>
          </label>
          <input type="number" id="adj-delta" class="fi" step="0.01"
                 placeholder="e.g. -5 or +10" aria-required="true">
        </div>
      </div>

      <div class="fg">
        <label class="fl">Qty After (preview)</label>
        <input type="number" id="adj-qty-after" class="fi" readonly
               value="<?= (float) $batch['nQtyAvailable'] ?>">
      </div>

      <div class="fg">
        <label class="fl">Adjustment Type <span class="req">*</span></label>
        <select id="adj-type" class="fi fsel" aria-required="true">
          <option value="">— Select type —</option>
          <option value="damage">Damage / Breakage</option>
          <option value="expired_disposal">Expired Disposal</option>
          <option value="opening_stock">Opening Stock Entry</option>
          <option value="counting_error">Counting Error</option>
          <option value="theft">Theft</option>
        </select>
      </div>

      <div class="fg">
        <label class="fl">Reason <span class="req">*</span></label>
        <textarea id="adj-reason" class="fi" rows="3"
                  placeholder="Mandatory — describe why this adjustment is needed"
                  aria-required="true"></textarea>
      </div>

      <div id="adj-err"  class="errbx"  style="display:none"></div>
      <div id="adj-warn" class="warnbx" style="display:none"></div>
    </div>
    <div class="panft">
      <button class="btn btnp" id="adj-submit" aria-label="Submit adjustment">✅ Submit</button>
      <button class="btn btns"
              onclick="document.getElementById('adj-ov').classList.remove('open')">Cancel</button>
    </div>
  </div>
</div>

<script>
(function () {

  // ── Open adjustment panel ──────────────────────────────────────────────
  document.getElementById('btn-adjust').addEventListener('click', function () {
    document.getElementById('adj-delta').value = '';
    document.getElementById('adj-qty-after').value =
      document.getElementById('adj-qty-before').value;
    document.getElementById('adj-type').value   = '';
    document.getElementById('adj-reason').value = '';
    document.getElementById('adj-err').style.display  = 'none';
    document.getElementById('adj-warn').style.display = 'none';
    document.getElementById('adj-ov').classList.add('open');
    document.getElementById('adj-delta').focus();
  });

  // ── Live qty-after preview ────────────────────────────────────────────
  document.getElementById('adj-delta').addEventListener('input', function () {
    var delta  = parseFloat(this.value)  || 0;
    var before = parseFloat(document.getElementById('adj-qty-before').value) || 0;
    document.getElementById('adj-qty-after').value = Math.max(0, before + delta).toFixed(2);
  });

  // ── Submit adjustment ─────────────────────────────────────────────────
  document.getElementById('adj-submit').addEventListener('click', function () {
    var errEl  = document.getElementById('adj-err');
    var warnEl = document.getElementById('adj-warn');
    errEl.style.display = warnEl.style.display = 'none';

    var body = new URLSearchParams({
      nBatchId:        document.getElementById('adj-batch-id').value,
      nDrugId:         document.getElementById('adj-drug-id').value,
      nQtyAdjusted:    document.getElementById('adj-delta').value,
      vAdjustmentType: document.getElementById('adj-type').value,
      vReason:         document.getElementById('adj-reason').value,
      csrf_token:      CSRF_TOKEN
    });

    var btn = this;
    btn.disabled = true; btn.textContent = '…';

    fetch(BASE_URL + '/inventory/adjust', {
      method: 'POST', body: body,
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Content-Type': 'application/x-www-form-urlencoded'
      }
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      btn.disabled = false; btn.textContent = '✅ Submit';
      if (!res.success) {
        errEl.textContent = (res.errors || ['Unknown error']).join(' ');
        errEl.style.display = '';
        return;
      }
      if (res.warnings && res.warnings.length) {
        warnEl.textContent = res.warnings.join(' ');
        warnEl.style.display = '';
      }
      var msg = res.status === 'pending'
              ? '⏳ Submitted — awaiting supervisor approval'
              : '✅ Adjustment posted successfully';
      toast(msg, 'ok');
      // Reload page after short delay so counters refresh
      setTimeout(function () { window.location.reload(); }, 1000);
    })
    .catch(function () {
      btn.disabled = false; btn.textContent = '✅ Submit';
      errEl.textContent = 'Network error — please try again.';
      errEl.style.display = '';
    });
  });

  // ── Toast (uses global from main.php) ─────────────────────────────────
  window.toast = window.toast || function (msg) {
    var el = document.getElementById('toast');
    if (!el) return;
    document.getElementById('tmsg').textContent = msg;
    el.classList.add('show');
    clearTimeout(window._toastT);
    window._toastT = setTimeout(function () { el.classList.remove('show'); }, 3500);
  };

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>