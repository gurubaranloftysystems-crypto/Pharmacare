<?php
// Views/purchase/po_view.php — PM-03 Purchase Order Detail View
declare(strict_types=1);

$po           = $po           ?? [];
$canCreatePo  = $canCreatePo  ?? false;
$canCancel    = $canCancel    ?? false;
$canFinancial = $canFinancial ?? false;

$title  = 'Purchase Order — ' . htmlspecialchars($po['vPoNumber'] ?? '—');
$module = 'purchase';
ob_start();

if (empty($po)) {
    echo '<p style="color:var(--err);padding:30px">Purchase Order not found.</p>';
    $content = ob_get_clean();
    require ROOT_PATH . '/Views/layouts/main.php';
    return;
}

$nId     = (int) $po['nId'];
$nStatus = (int) ($po['nStatus'] ?? 1);
$items   = $po['items'] ?? [];

// Status map — matches Purchase.php constants
$stMap = [
    1 => ['Draft',              'cd'],
    2 => ['Sent',               'ip'],
    3 => ['Partially Received', 'sc'],
    4 => ['Fully Received',     'ci'],
    0 => ['Cancelled',          'cx'],
];
[$stLbl, $stCls] = $stMap[$nStatus] ?? ['Unknown', 'cd'];

// Totals
$subtotal = 0.0;
$gstTotal = 0.0;
foreach ($items as $item) {
    $lineBase = (float)($item['nQtyOrdered'] ?? 0) * (float)($item['nPurchaseRate'] ?? 0);
    $lineGst  = $lineBase * (float)($item['nGstPct'] ?? 0) / 100;
    $subtotal += $lineBase;
    $gstTotal += $lineGst;
}
$grandTotal = $subtotal + $gstTotal;

$isOverdue = !empty($po['dExpectedDate'])
    && $po['dExpectedDate'] < date('Y-m-d')
    && $nStatus < 4
    && $nStatus !== 0;
?>

<!-- ── Page header ─────────────────────────────────────────────────── -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>/dashboard">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/purchase">Purchase Management</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/purchase/orders">Purchase Orders</a>
      <span class="sep">›</span>
      <span><?= htmlspecialchars($po['vPoNumber'] ?? '—') ?></span>
    </div>
    <div class="pg-title">
      📋 <?= htmlspecialchars($po['vPoNumber'] ?? '—') ?>
      <span class="pg-tag">PM-03</span>
      <span class="ast <?= $stCls ?>"><?= $stLbl ?></span>
    </div>
  </div>
  <div style="display:flex;gap:6px;align-items:flex-end;flex-wrap:wrap">
    <a href="<?= BASE_URL ?>/purchase?tab=po-list" class="btn btns">← Back</a>
    <?php if ($nStatus === 1 && $canCreatePo): ?>
      <a href="<?= BASE_URL ?>/purchase/orders/<?= $nId ?>/edit" class="btn btns">✏️ Edit</a>
    <?php endif; ?>
    <?php if ($nStatus === 1 && $canCreatePo): ?>
      <button class="btn btns js-send-po" data-id="<?= $nId ?>"
              style="color:var(--ok);border-color:var(--ok)">
        📤 Send to Supplier
      </button>
    <?php endif; ?>
    <?php if (in_array($nStatus, [1,2], true) && $canCancel): ?>
      <button class="btn btns js-cancel-po" data-id="<?= $nId ?>"
              style="color:var(--err)">
        ✕ Cancel PO
      </button>
    <?php endif; ?>
  </div>
</div>

<!-- ── Stat strip ───────────────────────────────────────────────────── -->
<div class="astrip ani" style="animation-delay:.04s">

  <div class="acard">
    <div class="acttl">🏭 Supplier</div>
    <div class="acval" style="font-size:14px">
      <a href="<?= BASE_URL ?>/supplier/<?= (int)($po['nSupplierId'] ?? 0) ?>/view"
         style="color:var(--inf);text-decoration:none;font-size:14px">
        <?= htmlspecialchars($po['vSupplierName'] ?? '—') ?>
      </a>
    </div>
    <div class="acsub"><?= htmlspecialchars($po['vPhone'] ?? '') ?></div>
  </div>

  <div class="acard">
    <div class="acttl">📅 PO Date</div>
    <div class="acval">
      <?= !empty($po['dPoDate']) ? date('d M Y', strtotime($po['dPoDate'])) : '—' ?>
    </div>
    <div class="acsub">order raised</div>
  </div>

  <div class="acard">
    <div class="acttl">🚚 Expected By</div>
    <div class="acval" style="color:<?= $isOverdue ? 'var(--err)' : 'var(--tx)' ?>">
      <?= !empty($po['dExpectedDate']) ? date('d M Y', strtotime($po['dExpectedDate'])) : '—' ?>
      <?= $isOverdue ? ' ⚠' : '' ?>
    </div>
    <div class="acsub"><?= $isOverdue ? 'overdue' : 'delivery date' ?></div>
  </div>

  <div class="acard">
    <div class="acttl">💊 Items</div>
    <div class="acval"><?= count($items) ?></div>
    <div class="acsub">drug line<?= count($items) !== 1 ? 's' : '' ?></div>
  </div>

  <div class="acard">
    <div class="acttl">💰 Order Value</div>
    <div class="acval" style="font-size:15px">₹<?= number_format($grandTotal, 0) ?></div>
    <div class="acsub">incl. GST</div>
  </div>

</div>

<!-- ── Main content grid ────────────────────────────────────────────── -->
<div class="mgrid ani" style="animation-delay:.08s">

  <!-- Left: items table -->
  <div style="display:flex;flex-direction:column;gap:13px">

    <!-- PO Header card -->
    <div class="mcard">
      <div class="mchd">
        <span class="mcttl">📋 Order Details</span>
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:20px;padding:16px 18px">

        <div style="flex:1;min-width:220px;display:flex;flex-direction:column;gap:10px">
          <div style="display:flex;gap:8px">
            <span style="font-size:11px;color:var(--tx3);min-width:110px">PO Number</span>
            <span class="bno"><?= htmlspecialchars($po['vPoNumber'] ?? '—') ?></span>
          </div>
          <div style="display:flex;gap:8px">
            <span style="font-size:11px;color:var(--tx3);min-width:110px">Supplier</span>
            <span style="font-size:13px;font-weight:600">
              <a href="<?= BASE_URL ?>/supplier/<?= (int)($po['nSupplierId'] ?? 0) ?>/view"
                 style="color:var(--inf);text-decoration:none">
                <?= htmlspecialchars($po['vSupplierName'] ?? '—') ?>
              </a>
            </span>
          </div>
          <div style="display:flex;gap:8px">
            <span style="font-size:11px;color:var(--tx3);min-width:110px">GSTIN</span>
            <span style="font-size:12px"><?= htmlspecialchars($po['vGstin'] ?? '—') ?></span>
          </div>
          <div style="display:flex;gap:8px">
            <span style="font-size:11px;color:var(--tx3);min-width:110px">Credit Days</span>
            <span style="font-size:13px"><?= (int)($po['nCreditDays'] ?? 0) ?>d</span>
          </div>
        </div>

        <div style="flex:1;min-width:220px;display:flex;flex-direction:column;gap:10px">
          <div style="display:flex;gap:8px">
            <span style="font-size:11px;color:var(--tx3);min-width:110px">PO Date</span>
            <span style="font-size:13px">
              <?= !empty($po['dPoDate']) ? date('d M Y', strtotime($po['dPoDate'])) : '—' ?>
            </span>
          </div>
          <div style="display:flex;gap:8px">
            <span style="font-size:11px;color:var(--tx3);min-width:110px">Expected</span>
            <span style="font-size:13px;<?= $isOverdue ? 'color:var(--err);font-weight:700' : '' ?>">
              <?= !empty($po['dExpectedDate']) ? date('d M Y', strtotime($po['dExpectedDate'])) : '—' ?>
              <?= $isOverdue ? ' ⚠' : '' ?>
            </span>
          </div>
          <div style="display:flex;gap:8px">
            <span style="font-size:11px;color:var(--tx3);min-width:110px">Status</span>
            <span class="ast <?= $stCls ?>"><?= $stLbl ?></span>
          </div>
          <div style="display:flex;gap:8px">
            <span style="font-size:11px;color:var(--tx3);min-width:110px">Created</span>
            <span style="font-size:13px">
              <?= !empty($po['dCreatedAt']) ? date('d M Y', strtotime($po['dCreatedAt'])) : '—' ?>
            </span>
          </div>
        </div>

        <?php if (!empty($po['vNotes'])): ?>
        <div style="flex:100%;border-top:1px solid var(--bdl);padding-top:10px">
          <span style="font-size:11px;color:var(--tx3)">Notes</span>
          <p style="font-size:13px;margin:4px 0 0 0;color:var(--tx2)">
            <?= nl2br(htmlspecialchars($po['vNotes'])) ?>
          </p>
        </div>
        <?php endif; ?>

      </div>
    </div>

    <!-- Items table card -->
    <div class="mcard">
      <div class="mchd">
        <span class="mcttl">💊 Order Items</span>
        <span class="mccnt"><?= count($items) ?> line<?= count($items) !== 1 ? 's' : '' ?></span>
      </div>

      <?php if (empty($items)): ?>
        <div class="empty-state">
          <div class="empty-state-ico">💊</div>
          <div class="empty-state-ttl">No items on this order</div>
        </div>
      <?php else: ?>
      <div style="overflow-x:auto">
        <table class="btbl">
          <thead>
            <tr>
              <th>Drug</th>
              <th class="td-center">Qty Ordered</th>
              <th class="td-center">Qty Received</th>
              <th class="td-num">Rate</th>
              <th class="td-num">MRP</th>
              <th class="td-center">GST %</th>
              <th class="td-num">Line Total</th>
              <th class="td-center">Progress</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item):
              $qtyOrd = (float)($item['nQtyOrdered']  ?? 0);
              $qtyRcv = (float)($item['nQtyReceived'] ?? 0);
              $rate   = (float)($item['nPurchaseRate'] ?? 0);
              $gstPct = (float)($item['nGstPct'] ?? 0);
              $base   = $qtyOrd * $rate;
              $total  = $base + ($base * $gstPct / 100);
              $pct    = $qtyOrd > 0 ? min(100, round(($qtyRcv / $qtyOrd) * 100)) : 0;
              $rowCls = $pct >= 100 ? 'row-ok' : ($pct > 0 ? '' : '');
            ?>
            <tr class="<?= $rowCls ?>">
              <td data-label="Drug">
                <div class="dn"><?= htmlspecialchars($item['vBrandName'] ?? '—') ?></div>
                <div class="ds"><?= htmlspecialchars($item['vGenericName'] ?? '') ?></div>
              </td>
              <td class="td-center" data-label="Ordered">
                <?= number_format($qtyOrd, 0) ?>
              </td>
              <td class="td-center" data-label="Received">
                <span style="color:<?= $qtyRcv >= $qtyOrd ? 'var(--ok)' : ($qtyRcv > 0 ? 'var(--warn)' : 'var(--tx3)') ?>;font-weight:600">
                  <?= number_format($qtyRcv, 0) ?>
                </span>
              </td>
              <td class="td-num" data-label="Rate">₹<?= number_format($rate, 2) ?></td>
              <td class="td-num" data-label="MRP">₹<?= number_format((float)($item['nMrp'] ?? 0), 2) ?></td>
              <td class="td-center" data-label="GST"><?= $gstPct ?>%</td>
              <td class="td-num" data-label="Total" style="font-weight:700;color:var(--ok)">
                ₹<?= number_format($total, 2) ?>
              </td>
              <td class="td-center" data-label="Progress">
                <div style="display:flex;align-items:center;gap:5px;justify-content:center">
                  <div style="width:55px;height:5px;background:var(--sur2);border-radius:3px;overflow:hidden">
                    <div style="width:<?= $pct ?>%;height:100%;background:<?= $pct>=100?'var(--ok)':'var(--inf)' ?>;border-radius:3px"></div>
                  </div>
                  <span style="font-size:10px;color:var(--tx3)"><?= $pct ?>%</span>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Totals footer -->
      <div class="tfoot" style="flex-direction:column;align-items:flex-end;gap:4px;padding:12px 18px">
        <div style="display:flex;gap:16px;font-size:12px;color:var(--tx3)">
          <span>Subtotal</span>
          <span style="font-family:monospace;color:var(--tx)">₹<?= number_format($subtotal, 2) ?></span>
        </div>
        <div style="display:flex;gap:16px;font-size:12px;color:var(--tx3)">
          <span>Total GST</span>
          <span style="font-family:monospace;color:var(--tx)">₹<?= number_format($gstTotal, 2) ?></span>
        </div>
        <div style="display:flex;gap:16px;font-size:14px;font-weight:700;border-top:1px solid var(--bdl);padding-top:6px;margin-top:2px">
          <span style="color:var(--tx2)">Grand Total</span>
          <span style="font-family:monospace;color:var(--ok)">₹<?= number_format($grandTotal, 2) ?></span>
        </div>
      </div>
      <?php endif; ?>
    </div>

  </div><!-- /left col -->

  <!-- Right panel -->
  <div class="rp">

    <!-- Status & Actions -->
    <div class="mcard">
      <div class="rphd active js-collapse" data-target="rpbd-actions">
        <span style="font-size:14px">⚡</span>
        <span class="rpttl">Actions</span>
        <span class="chev open">▾</span>
      </div>
      <div class="rpbd open" id="rpbd-actions">

        <?php if ($nStatus === 1 && $canCreatePo): ?>
          <a href="<?= BASE_URL ?>/purchase/orders/<?= $nId ?>/edit" class="inv-qb" style="text-decoration:none">
            <div class="inv-qbi">✏️</div>
            <div><div class="inv-qbl">Edit PO</div><div class="inv-qbs">Modify items or dates</div></div>
          </a>
          <button class="inv-qb js-send-po" data-id="<?= $nId ?>">
            <div class="inv-qbi">📤</div>
            <div><div class="inv-qbl">Send to Supplier</div><div class="inv-qbs">Email PDF to supplier</div></div>
          </button>
        <?php endif; ?>

        <?php if ($nStatus === 2): ?>
          <a href="<?= BASE_URL ?>/purchase/grn/create?po_id=<?= $nId ?>" class="inv-qb" style="text-decoration:none">
            <div class="inv-qbi">📦</div>
            <div><div class="inv-qbl">Create GRN</div><div class="inv-qbs">Record goods received</div></div>
          </a>
        <?php endif; ?>

        <?php if (in_array($nStatus, [1,2], true) && $canCancel): ?>
          <button class="inv-qb js-cancel-po" data-id="<?= $nId ?>"
                  style="color:var(--err)">
            <div class="inv-qbi">✕</div>
            <div><div class="inv-qbl">Cancel PO</div><div class="inv-qbs">Cannot be undone</div></div>
          </button>
        <?php endif; ?>

        <a href="<?= BASE_URL ?>/purchase/orders" class="inv-qb" style="text-decoration:none">
          <div class="inv-qbi">📋</div>
          <div><div class="inv-qbl">All Purchase Orders</div><div class="inv-qbs">Back to PO list</div></div>
        </a>

      </div>
    </div>

    <!-- Supplier card -->
    <div class="mcard">
      <div class="rphd active js-collapse" data-target="rpbd-supplier">
        <span style="font-size:14px">🏭</span>
        <span class="rpttl">Supplier Info</span>
        <span class="chev open">▾</span>
      </div>
      <div class="rpbd open" id="rpbd-supplier" style="padding:12px 13px">
        <div style="display:flex;flex-direction:column;gap:8px;font-size:12px">
          <div style="display:flex;justify-content:space-between">
            <span style="color:var(--tx3)">Name</span>
            <span style="font-weight:600">
              <a href="<?= BASE_URL ?>/supplier/<?= (int)($po['nSupplierId'] ?? 0) ?>/view"
                 style="color:var(--inf);text-decoration:none">
                <?= htmlspecialchars($po['vSupplierName'] ?? '—') ?>
              </a>
            </span>
          </div>
          <div style="display:flex;justify-content:space-between">
            <span style="color:var(--tx3)">Phone</span>
            <span><?= htmlspecialchars($po['vPhone'] ?? '—') ?></span>
          </div>
          <?php if (!empty($po['vGstin'])): ?>
          <div style="display:flex;justify-content:space-between">
            <span style="color:var(--tx3)">GSTIN</span>
            <span class="bno"><?= htmlspecialchars($po['vGstin']) ?></span>
          </div>
          <?php endif; ?>
          <div style="display:flex;justify-content:space-between">
            <span style="color:var(--tx3)">Credit Days</span>
            <span><?= (int)($po['nCreditDays'] ?? 0) ?>d</span>
          </div>
          <?php if ((float)($po['nCreditLimit'] ?? 0) > 0): ?>
          <div style="display:flex;justify-content:space-between">
            <span style="color:var(--tx3)">Credit Limit</span>
            <span>₹<?= number_format((float)$po['nCreditLimit'], 0) ?></span>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Status info -->
    <?php if ($nStatus === 1): ?>
    <div class="mcard" style="background:var(--warnb);border-color:var(--warn)">
      <div style="padding:12px 13px;font-size:11px;color:var(--warn);line-height:1.7">
        <div style="font-weight:700;margin-bottom:4px">📝 Draft PO</div>
        This PO has not been sent to the supplier yet. Edit it or use "Send to Supplier" to confirm.
      </div>
    </div>
    <?php elseif ($nStatus === 2): ?>
    <div class="mcard" style="background:var(--infb);border-color:var(--inf)">
      <div style="padding:12px 13px;font-size:11px;color:var(--inf);line-height:1.7">
        <div style="font-weight:700;margin-bottom:4px">📤 PO Sent</div>
        Awaiting delivery. Create a GRN when goods arrive to start the receiving process.
      </div>
    </div>
    <?php elseif ($nStatus === 3): ?>
    <div class="mcard" style="background:var(--infb);border-color:var(--inf)">
      <div style="padding:12px 13px;font-size:11px;color:var(--inf);line-height:1.7">
        <div style="font-weight:700;margin-bottom:4px">📦 Partially Received</div>
        Some items have been received. Create another GRN for the remaining items.
      </div>
    </div>
    <?php elseif ($nStatus === 4): ?>
    <div class="mcard" style="background:var(--okb);border-color:var(--ok)">
      <div style="padding:12px 13px;font-size:11px;color:var(--ok);line-height:1.7">
        <div style="font-weight:700;margin-bottom:4px">✅ Fully Received</div>
        All items have been received and GRNs confirmed.
      </div>
    </div>
    <?php elseif ($nStatus === 0): ?>
    <div class="mcard" style="background:var(--errb);border-color:var(--err)">
      <div style="padding:12px 13px;font-size:11px;color:var(--err);line-height:1.7">
        <div style="font-weight:700;margin-bottom:4px">✕ Cancelled</div>
        This PO has been cancelled and cannot be modified.
      </div>
    </div>
    <?php endif; ?>

  </div><!-- /.rp -->

</div><!-- /.mgrid -->

<!-- ── Confirm modal ─────────────────────────────────────────────────── -->
<div id="confirm-ov" class="ov"
     style="display:flex;align-items:center;justify-content:center;background:rgba(24,36,58,.45);opacity:0;pointer-events:none">
  <div style="background:var(--sur);border-radius:13px;width:380px;max-width:95vw;overflow:hidden">
    <div class="panhd">
      <span class="panttl" id="confirm-title">Confirm Action</span>
      <button class="panx" onclick="closeConfirm()">✕</button>
    </div>
    <div class="panbd">
      <p id="confirm-msg" style="font-size:13px;margin:0 0 12px 0"></p>
      <div id="confirm-err" class="errbx" style="display:none"></div>
    </div>
    <div class="panft" style="justify-content:flex-end">
      <button class="btn btns" onclick="closeConfirm()">Cancel</button>
      <button class="btn btnp" id="confirm-ok-btn">Confirm</button>
    </div>
  </div>
</div>

<script>
(function () {
  'use strict';

  // ── Right panel collapse ───────────────────────────────────────────
  document.querySelectorAll('.js-collapse').forEach(function (hd) {
    hd.addEventListener('click', function () {
      var bd   = document.getElementById(this.dataset.target);
      var chev = this.querySelector('.chev');
      if (!bd) return;
      var open = bd.classList.toggle('open');
      if (chev) chev.classList.toggle('open', open);
      this.classList.toggle('active', open);
    });
  });

  // ── Confirm modal ──────────────────────────────────────────────────
  var ov  = document.getElementById('confirm-ov');
  var btn = document.getElementById('confirm-ok-btn');
  var err = document.getElementById('confirm-err');
  var cb  = null;

  window.closeConfirm = function () {
    ov.style.opacity = '0';
    ov.style.pointerEvents = 'none';
    err.style.display = 'none';
    cb = null;
  };

  function openConfirm(title, msg, onOk) {
    document.getElementById('confirm-title').textContent = title;
    document.getElementById('confirm-msg').textContent   = msg;
    err.style.display = 'none';
    cb = onOk;
    ov.style.opacity = '1';
    ov.style.pointerEvents = 'auto';
  }

  btn.addEventListener('click', function () { if (cb) cb(); });

  function postAction(url, onSuccess, onError) {
    btn.disabled = true; btn.textContent = '…';
    fetch(url, {
      method: 'POST',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Content-Type': 'application/x-www-form-urlencoded'
      },
      body: 'csrf_token=' + encodeURIComponent(CSRF_TOKEN)
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      btn.disabled = false; btn.textContent = 'Confirm';
      if (!res.success) { onError(res.message || 'Action failed.'); return; }
      closeConfirm();
      onSuccess(res.message || 'Done.');
    })
    .catch(function () {
      btn.disabled = false; btn.textContent = 'Confirm';
      onError('Network error — please try again.');
    });
  }

  // ── Send PO ────────────────────────────────────────────────────────
  document.querySelectorAll('.js-send-po').forEach(function (el) {
    el.addEventListener('click', function () {
      var id = this.dataset.id;
      openConfirm('Send Purchase Order',
        'Send this PO to the supplier? Status will change to "Sent".',
        function () {
          postAction(
            BASE_URL + '/purchase/orders/' + id + '/send',
            function (msg) {
              if (window.toast) toast(msg, 'ok');
              setTimeout(function () { window.location.reload(); }, 900);
            },
            function (e) { err.textContent = e; err.style.display = ''; }
          );
        }
      );
    });
  });

  // ── Cancel PO ──────────────────────────────────────────────────────
  document.querySelectorAll('.js-cancel-po').forEach(function (el) {
    el.addEventListener('click', function () {
      var id = this.dataset.id;
      openConfirm('Cancel Purchase Order',
        'Cancel this PO? This action cannot be undone.',
        function () {
          postAction(
            BASE_URL + '/purchase/orders/' + id + '/cancel',
            function (msg) {
              if (window.toast) toast(msg, 'ok');
              setTimeout(function () { window.location.href = BASE_URL + '/purchase/orders'; }, 900);
            },
            function (e) { err.textContent = e; err.style.display = ''; }
          );
        }
      );
    });
  });

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>