<?php
// views/purchase/invoices.php — PM-03 Purchase Invoices
declare(strict_types=1);

$title  = 'Purchase Invoices — PM-03';
$module = 'purchase';
ob_start();

$invoices     = $invoices     ?? [];
$total        = (int) ($total ?? 0);
$page         = (int) ($page  ?? 1);
$perPage      = (int) ($perPage ?? 25);
$kpi          = $kpi          ?? [];
$canInvoice   = $canInvoice   ?? false;
$canFinancial = $canFinancial ?? false;
$status       = $_GET['status'] ?? 'all';

$flashSuccess = $flashSuccess ?? '';
$flashError   = $flashError   ?? '';

$kpi += ['unpaid_invoices' => 0, 'overdue_invoices' => 0, 'total_payable' => 0.0];

$today = date('Y-m-d');

// Status classifier
$stLabel = static function (array $inv) use ($today): array {
    if ((int) $inv['nStatus'] === 3)  return ['Paid',      'ci'];
    if ((int) $inv['nStatus'] === 0)  return ['Cancelled', 'cx'];
    if (!empty($inv['dDueDate']) && $inv['dDueDate'] < $today)
                                       return ['Overdue',   'cx'];
    return ['Unpaid', 'ip'];
};

$inr = static function (float $v): string {
    if ($v >= 100_000) return '₹' . number_format($v / 100_000, 1) . 'L';
    return '₹' . number_format($v, 0);
};
?>

<!-- Page header -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>/dashboard">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/purchase">Purchase Management</a>
      <span class="sep">›</span>
      <span>Invoices</span>
    </div>
    <div class="pg-title">🧾 Purchase Invoices <span class="pg-tag">PM-03</span></div>
  </div>
  <a href="<?= BASE_URL ?>/purchase" class="btn btns">← Back</a>
</div>

<?php if ($flashSuccess): ?><div class="okbx ani">✅ <?= htmlspecialchars($flashSuccess, ENT_QUOTES) ?></div><?php endif; ?>
<?php if ($flashError):   ?><div class="errbx ani">⚠️ <?= htmlspecialchars($flashError, ENT_QUOTES) ?></div><?php endif; ?>

<!-- KPI cards -->
<div class="krow ani" style="animation-delay:.04s">
  <a href="<?= BASE_URL ?>/purchase/invoices" class="kcard <?= $status === 'all' ? 'on' : '' ?>" style="text-decoration:none;color:inherit">
    <div class="ktop"><div class="kico ks">🧾</div><span class="ast ci">all open</span></div>
    <div class="kval"><?= (int) $kpi['unpaid_invoices'] + (int) $kpi['overdue_invoices'] ?></div>
    <div class="klbl">Open Invoices</div>
  </a>
  <a href="<?= BASE_URL ?>/purchase/invoices?status=unpaid" class="kcard <?= $status === 'unpaid' ? 'on' : '' ?>" style="text-decoration:none;color:inherit">
    <div class="ktop"><div class="kico ke">💸</div><span class="ast cd">unpaid</span></div>
    <div class="kval"><?= (int) $kpi['unpaid_invoices'] ?></div>
    <div class="klbl">Unpaid</div>
  </a>
  <a href="<?= BASE_URL ?>/purchase/invoices?status=overdue" class="kcard <?= $status === 'overdue' ? 'on' : '' ?>" style="text-decoration:none;color:inherit">
    <div class="ktop"><div class="kico ka">⚠️</div><span class="ast cx">overdue</span></div>
    <div class="kval"><?= (int) $kpi['overdue_invoices'] ?></div>
    <div class="klbl">Overdue</div>
  </a>
  <a href="<?= BASE_URL ?>/purchase/invoices?status=paid" class="kcard <?= $status === 'paid' ? 'on' : '' ?>" style="text-decoration:none;color:inherit">
    <div class="ktop"><div class="kico kg">✅</div><span class="ast ci">paid</span></div>
    <div class="kval"><?php
        // Count paid invoices in the current loaded set; if filter is 'paid', use $total
        if ($status === 'paid') {
            echo (int) $total;
        } else {
            $paidCount = 0;
            foreach ($invoices as $iv) { if ((int) $iv['nStatus'] === 3) $paidCount++; }
            echo $paidCount;
        }
    ?></div>
    <div class="klbl">Paid</div>
  </a>
  <div class="kcard" style="cursor:default">
    <div class="ktop"><div class="kico kb">💰</div><span class="ast cd">payable</span></div>
    <div class="kval" style="font-size:16px"><?= $inr((float) $kpi['total_payable']) ?></div>
    <div class="klbl">Total Payable</div>
  </div>
</div>

<!-- Main grid -->
<div class="mgrid ani" style="animation-delay:.08s">

  <div class="mcard">
    <div class="mchd" id="js-inv-hd" style="cursor:pointer;user-select:none">
      <span class="mcttl">🧾 Purchase Invoices</span>
      <span class="mccnt"><?= number_format($total) ?> invoice<?= $total !== 1 ? 's' : '' ?></span>
      <span class="mcsp"></span>
      <span class="chev open" id="js-inv-chev">▾</span>
    </div>

    <div id="js-inv-body">
      <div class="tbar">
        <div class="ftabs">
          <a href="<?= BASE_URL ?>/purchase/invoices" class="pill <?= $status === 'all' ? 'on' : '' ?>">All</a>
          <a href="<?= BASE_URL ?>/purchase/invoices?status=unpaid"
             class="pill <?= $status === 'unpaid' ? 'on' : '' ?>" style="<?= $status !== 'unpaid' ? 'color:var(--warn)' : '' ?>">Unpaid</a>
          <a href="<?= BASE_URL ?>/purchase/invoices?status=overdue"
             class="pill <?= $status === 'overdue' ? 'on' : '' ?>" style="<?= $status !== 'overdue' ? 'color:var(--err)' : '' ?>">Overdue</a>
          <a href="<?= BASE_URL ?>/purchase/invoices?status=paid"
             class="pill <?= $status === 'paid' ? 'on' : '' ?>" style="<?= $status !== 'paid' ? 'color:var(--ok)' : '' ?>">Paid</a>
        </div>
        <div class="tsrch">🔍<input type="text" id="js-inv-q" placeholder="GRN, supplier, invoice…"></div>
      </div>

      <div style="overflow-x:auto">
        <table class="btbl">
          <thead>
            <tr>
              <th>Invoice No</th>
              <th>GRN</th>
              <th>Supplier</th>
              <th>Invoice Date</th>
              <th>Due Date</th>
              <th style="text-align:right">Amount</th>
              <th>Status</th>
              <th></th>
            </tr>
          </thead>
          <tbody id="js-inv-tbody">
            <?php if (empty($invoices)): ?>
              <tr><td colspan="8">
                <div class="empty-state">
                  <div class="empty-state-ico">🧾</div>
                  <div class="empty-state-ttl">No invoices found</div>
                  <div class="empty-state-sub">Invoices are created automatically when a GRN is confirmed</div>
                </div>
              </td></tr>
            <?php else:
              foreach ($invoices as $inv):
                [$stLbl, $stCls] = $stLabel($inv);
                $isOverdue = ($stLbl === 'Overdue');
                $rowCls = match($stLbl) {
                    'Overdue' => 'row-overdue',
                    'Paid'    => 'row-confirmed',
                    default   => '',
                };
            ?>
              <tr class="<?= $rowCls ?>">
                <td>
                  <?php if (!empty($inv['vInvoiceNo'])): ?>
                    <span class="bno"><?= htmlspecialchars($inv['vInvoiceNo']) ?></span>
                  <?php else: ?>
                    <span style="color:var(--tx3);font-size:10px">No invoice no.</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span style="font-size:11px;font-family:'Instrument Sans',sans-serif;font-weight:700;color:var(--inf)">
                    <?= htmlspecialchars($inv['vGrnNumber'] ?? '—') ?>
                  </span>
                </td>
                <td style="font-weight:600;color:var(--tx)"><?= htmlspecialchars($inv['vSupplierName'] ?? '—') ?></td>
                <td style="font-size:11px"><?= !empty($inv['dInvoiceDate']) ? date('d M Y', strtotime($inv['dInvoiceDate'])) : '—' ?></td>
                <td style="font-size:11px;<?= $isOverdue ? 'color:var(--err);font-weight:700' : '' ?>">
                  <?= !empty($inv['dDueDate']) ? date('d M Y', strtotime($inv['dDueDate'])) : '—' ?>
                  <?php if ($isOverdue): ?> ⚠<?php endif; ?>
                </td>
                <td style="text-align:right;font-family:monospace;font-weight:700;color:var(--tx)">
                  ₹<?= number_format((float) $inv['nTotalAmt'], 0) ?>
                </td>
                <td><span class="ast <?= $stCls ?>"><?= $stLbl ?></span></td>
                <td>
                  <?php if ((int) $inv['nStatus'] === 1): ?>
                    <button class="btn btnok btn-xs js-mark-paid"
                            data-id="<?= (int) $inv['nId'] ?>"
                            data-amt="₹<?= number_format((float) $inv['nTotalAmt'], 0) ?>">
                      Mark Paid
                    </button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>

      <?php if ($total > $perPage):
        $ps   = max(1, ($page - 1) * $perPage + 1);
        $pe   = min($page * $perPage, $total);
        $tp   = (int) ceil($total / $perPage);
        $base = BASE_URL . '/purchase/invoices?status=' . urlencode($status) . '&page=';
      ?>
        <div class="tfoot">
          <span>Showing <?= $ps ?>–<?= $pe ?> of <?= number_format($total) ?></span>
          <div class="pgn">
            <?php if ($page > 1): ?><a class="pgb" href="<?= $base . ($page - 1) ?>">‹</a><?php endif; ?>
            <?php for ($pg = max(1, $page - 2); $pg <= min($tp, $page + 2); $pg++): ?>
              <a class="pgb <?= $pg === $page ? 'on' : '' ?>" href="<?= $base . $pg ?>"><?= $pg ?></a>
            <?php endfor; ?>
            <?php if ($page < $tp): ?><a class="pgb" href="<?= $base . ($page + 1) ?>">›</a><?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Right panel -->
  <div class="rp">
    <div class="mcard">
      <div class="rphd js-rp-toggle active" data-target="rpbd-qa">
        <span style="font-size:14px">⚡</span>
        <span class="rpttl">Actions</span>
        <span class="chev open">▾</span>
      </div>
      <div class="rpbd open" id="rpbd-qa">
        <button class="inv-qb" onclick="toast && toast('💳 Select an invoice to mark paid', 'ok')">
          <div class="inv-qbi">💳</div>
          <div><div class="inv-qbl">Mark Invoice Paid</div><div class="inv-qbs">Phase 1: full payment only</div></div>
        </button>
        <button class="inv-qb" onclick="toast && toast('📤 Export — coming soon', 'ok')">
          <div class="inv-qbi">📤</div>
          <div><div class="inv-qbl">Export List</div><div class="inv-qbs">CSV / PDF for accountant</div></div>
        </button>
        <a href="<?= BASE_URL ?>/purchase/invoices?status=overdue" class="inv-qb" style="text-decoration:none">
          <div class="inv-qbi">📊</div>
          <div><div class="inv-qbl">GST Input Credit</div><div class="inv-qbs">Tax credit summary</div></div>
        </a>
      </div>
    </div>

    <div class="mcard" style="background:var(--infb);border-color:var(--inf)">
      <div style="padding:12px 13px;font-size:11px;color:var(--inf)">
        <div style="font-weight:700;margin-bottom:5px">ℹ️ Payment — Phase 1</div>
        Phase 1 supports <strong>full payment</strong> only (unpaid → paid).<br><br>
        Partial payment tracking requires a schema migration (add <code>nAmountPaid</code>) — planned for Phase 2.
      </div>
    </div>
  </div>

</div>

<script>
(function () {
  'use strict';

  // Collapse
  document.querySelectorAll('.js-rp-toggle').forEach(function (hd) {
    hd.addEventListener('click', function () {
      var bd = document.getElementById(this.dataset.target);
      if (!bd) return;
      bd.classList.toggle('open');
      var chev = this.querySelector('.chev');
      if (chev) chev.classList.toggle('open', bd.classList.contains('open'));
    });
  });

  var hd   = document.getElementById('js-inv-hd');
  var body = document.getElementById('js-inv-body');
  var chev = document.getElementById('js-inv-chev');
  if (hd) {
    hd.addEventListener('click', function (e) {
      if (e.target.closest('a,button')) return;
      var hidden = body.style.display === 'none';
      body.style.display = hidden ? '' : 'none';
      if (chev) chev.classList.toggle('open', hidden);
    });
  }

  // Search filter
  var q = document.getElementById('js-inv-q');
  if (q) {
    q.addEventListener('input', function () {
      var val = this.value.toLowerCase();
      document.querySelectorAll('#js-inv-tbody tr').forEach(function (tr) {
        tr.style.display = (!val || tr.textContent.toLowerCase().includes(val)) ? '' : 'none';
      });
    });
  }

  // Mark Paid
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.js-mark-paid');
    if (!btn) return;
    if (!confirm('Mark invoice as PAID (' + btn.dataset.amt + ')?\n\nThis action cannot be undone.')) return;
    btn.disabled = true; btn.textContent = '…';

    fetch(BASE_URL + '/purchase/invoice/' + btn.dataset.id + '/pay', {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'csrf_token=' + encodeURIComponent(CSRF_TOKEN)
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.success) {
        toast('Invoice marked as paid ✅', 'ok');
        setTimeout(function () { window.location.reload(); }, 1000);
      } else {
        toast(res.message || 'Failed.', 'err');
        btn.disabled    = false;
        btn.textContent = 'Mark Paid';
      }
    })
    .catch(function () {
      toast('Network error.', 'err');
      btn.disabled    = false;
      btn.textContent = 'Mark Paid';
    });
  });

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>