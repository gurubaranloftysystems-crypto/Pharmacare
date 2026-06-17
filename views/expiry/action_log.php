<?php
// Views/expiry/action_log.php — PM-08 Expiry Action History
declare(strict_types=1);

$title   = 'Expiry Action Log — PM-08';
$module  = 'expiry';
ob_start();

$actions = $actions ?? [];
$filters = $filters ?? [];

$dateFrom   = $filters['dDateFrom']   ?? '';
$dateTo     = $filters['dDateTo']     ?? '';
$actionType = $filters['vActionType'] ?? '';

use App\Modules\Expiry\ExpiryActionModel;

// Totals for summary bar
$totalQty   = 0.0;
$writeOffs  = 0;
$returns    = 0;
$quarantine = 0;
foreach ($actions as $a) {
    $totalQty += (float) ($a['nQtyActioned'] ?? 0);
    $t = $a['vActionType'] ?? '';
    if ($t === 'write_off')       $writeOffs++;
    if ($t === 'supplier_return') $returns++;
    if ($t === 'quarantine')      $quarantine++;
}
?>

<div class="pg-hd ani" style="margin-bottom:6px">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>/dashboard">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/expiry">Expiry Control</a>
      <span class="sep">›</span>
      <span>Action Log</span>
    </div>
    <div class="pg-title">
      📜 Expiry Action Log
      <span class="pg-tag">PM-08</span>
    </div>
  </div>
  <div style="display:flex;gap:8px">
    <button class="btn btns" onclick="window.print()">🖨 Print</button>
    <a href="<?= BASE_URL ?>/expiry" class="btn btns">← Back</a>
  </div>
</div>

<!-- Summary bar -->
<div class="krow ani" style="grid-template-columns:repeat(4,1fr);animation-delay:.04s">
  <div class="kcard" style="cursor:default">
    <div class="ktop">
      <div class="kico ks">📜</div>
      <div class="ktrend up">total</div>
    </div>
    <div class="kval"><?= count($actions) ?></div>
    <div class="klbl">Total Actions</div>
  </div>
  <div class="kcard" style="cursor:default">
    <div class="ktop">
      <div class="kico ke">🗑</div>
      <div class="ktrend dn">written off</div>
    </div>
    <div class="kval" style="color:var(--err)"><?= $writeOffs ?></div>
    <div class="klbl">Write-offs</div>
  </div>
  <div class="kcard" style="cursor:default">
    <div class="ktop">
      <div class="kico kb">📦</div>
      <div class="ktrend up">returned</div>
    </div>
    <div class="kval"><?= $returns ?></div>
    <div class="klbl">Supplier Returns</div>
  </div>
  <div class="kcard" style="cursor:default">
    <div class="ktop">
      <div class="kico ka">🔒</div>
      <div class="ktrend ntl">held</div>
    </div>
    <div class="kval"><?= $quarantine ?></div>
    <div class="klbl">Quarantined</div>
  </div>
</div>

<!-- Filter bar -->
<div class="ani" style="animation-delay:.06s">
  <form method="GET" action="<?= BASE_URL ?>/expiry/action-log"
        style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap">

    <div>
      <label class="fl">From Date</label>
      <input type="date" name="dDateFrom" class="fi"
             value="<?= htmlspecialchars($dateFrom) ?>"
             style="width:150px">
    </div>
    <div>
      <label class="fl">To Date</label>
      <input type="date" name="dDateTo" class="fi"
             value="<?= htmlspecialchars($dateTo) ?>"
             style="width:150px">
    </div>
    <div>
      <label class="fl">Action Type</label>
      <select name="vActionType" class="fi" style="width:170px">
        <option value="">All Types</option>
        <option value="write_off"
                <?= $actionType==='write_off'?'selected':'' ?>>
          Write Off
        </option>
        <option value="supplier_return"
                <?= $actionType==='supplier_return'?'selected':'' ?>>
          Return to Supplier
        </option>
        <option value="quarantine"
                <?= $actionType==='quarantine'?'selected':'' ?>>
          Quarantine
        </option>
      </select>
    </div>

    <button type="submit" class="btn btnp">Filter</button>

    <?php if ($dateFrom || $dateTo || $actionType): ?>
      <a href="<?= BASE_URL ?>/expiry/action-log" class="btn btns">✕ Clear</a>
    <?php endif; ?>

    <span style="flex:1"></span>

    <!-- Client-side search -->
    <div style="display:flex;align-items:center;gap:6px;
                background:var(--sur);border:1px solid var(--bdl);
                border-radius:8px;padding:6px 12px">
      🔍
      <input type="text" id="js-log-search"
             placeholder="Drug, batch, user…"
             style="border:none;outline:none;background:transparent;
                    width:160px;font-size:12px">
    </div>

  </form>
</div>

<!-- Main grid -->
<div class="mgrid ani" style="animation-delay:.08s">
  <div class="mcard">
    <div class="mchd">
      <span class="mcttl">📜 Action History</span>
      <span class="mccnt">
        <?= count($actions) ?> record<?= count($actions)!==1?'s':'' ?>
      </span>
      <?php if ($dateFrom || $dateTo): ?>
        <span style="font-size:10px;color:var(--tx3);margin-left:4px">
          <?= $dateFrom ? date('d M Y', strtotime($dateFrom)) : '…' ?>
          →
          <?= $dateTo   ? date('d M Y', strtotime($dateTo))   : 'today' ?>
        </span>
      <?php endif; ?>
    </div>

    <div style="overflow-x:auto">
      <table class="btbl">
        <thead>
          <tr>
            <th>Date & Time</th>
            <th>Drug</th>
            <th>Batch No</th>
            <th>Expiry Date</th>
            <th>Action</th>
            <th style="text-align:center">Qty Actioned</th>
            <th>Disposal Method</th>
            <th>Notes</th>
            <th>By</th>
            <th>Adj Ref</th>
          </tr>
        </thead>
        <tbody id="js-log-tbody">
          <?php if (empty($actions)): ?>
            <tr><td colspan="10">
              <div class="empty-state">
                <div class="empty-state-ico">📜</div>
                <div class="empty-state-ttl">No actions recorded</div>
                <div class="empty-state-sub">
                  Disposal, supplier return, and quarantine actions will
                  appear here
                  <?php if ($dateFrom || $dateTo || $actionType): ?>
                    — try clearing the filters
                  <?php endif; ?>
                </div>
              </div>
            </td></tr>
          <?php else:
            foreach ($actions as $a):
              $aType  = ExpiryActionModel::actionLabel($a['vActionType'] ?? '');
              $aCls   = ExpiryActionModel::actionBadgeClass($a['vActionType'] ?? '');
              $isNarc = (int)($a['nIsNarcotic'] ?? 0) === 1;
          ?>
            <tr>
              <!-- Date & Time -->
              <td style="font-size:11px;white-space:nowrap;color:var(--tx3)">
                <?php
                  $ts = strtotime($a['dCreatedAt'] ?? '');
                  echo $ts ? date('d M Y', $ts) . '<br><span style="font-size:10px">'
                           . date('H:i', $ts) . '</span>' : '—';
                ?>
              </td>

              <!-- Drug -->
              <td>
                <div class="dnm">
                  <?= htmlspecialchars($a['vBrandName'] ?? $a['vGenericName'] ?? '—') ?>
                  <?php if ($isNarc): ?>
                    <span class="flag flag-narc">Narcotic</span>
                  <?php endif; ?>
                </div>
                <div class="dgen">
                  <?= htmlspecialchars($a['vGenericName'] ?? '') ?>
                </div>
              </td>

              <!-- Batch No -->
              <td>
                <span class="bno">
                  <?= htmlspecialchars($a['vBatchNo'] ?? '—') ?>
                </span>
              </td>

              <!-- Expiry Date -->
              <td style="font-size:11px;white-space:nowrap">
                <?= !empty($a['dExpiryDate'])
                    ? date('d M Y', strtotime($a['dExpiryDate']))
                    : '—' ?>
              </td>

              <!-- Action type badge -->
              <td>
                <span class="ast <?= $aCls ?>"><?= $aType ?></span>
              </td>

              <!-- Qty Actioned -->
              <td style="text-align:center;font-family:monospace;font-weight:700">
                <?= number_format((float)($a['nQtyActioned'] ?? 0), 2) ?>
              </td>

              <!-- Disposal Method -->
              <td style="font-size:11px;color:var(--tx3)">
                <?= htmlspecialchars($a['vDisposalMethod'] ?? '—') ?>
              </td>

              <!-- Notes -->
              <td style="font-size:11px;max-width:180px;
                         white-space:nowrap;overflow:hidden;text-overflow:ellipsis"
                  title="<?= htmlspecialchars($a['vNotes'] ?? '') ?>">
                <?= $a['vNotes']
                    ? htmlspecialchars($a['vNotes'])
                    : '<span style="color:var(--tx3)">—</span>' ?>
              </td>

              <!-- By -->
              <td style="font-size:11px">
                <?= htmlspecialchars($a['vUserName'] ?? '—') ?>
              </td>

              <!-- Adjustment Ref -->
              <td style="font-size:11px;font-family:monospace;color:var(--tx3)">
                <?= $a['nAdjustmentId']
                    ? '#' . (int)$a['nAdjustmentId']
                    : '—' ?>
              </td>

            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <?php if (!empty($actions)): ?>
      <div class="tfoot">
        <span>
          <?= count($actions) ?> record<?= count($actions)!==1?'s':'' ?>
          &nbsp;·&nbsp;
          Total qty actioned:
          <strong><?= number_format($totalQty, 2) ?></strong>
        </span>
      </div>
    <?php endif; ?>
  </div>

  <!-- Right panel -->
  <div class="rp">
    <div class="mcard">
      <div class="rphd active js-rp-toggle" data-target="rpbd-log-qa">
        <span style="font-size:14px">⚡</span>
        <span class="rpttl">Actions</span>
        <span class="chev open">▾</span>
      </div>
      <div class="rpbd open" id="rpbd-log-qa">
        <a href="<?= BASE_URL ?>/expiry/expired-stock"
           class="inv-qb" style="text-decoration:none">
          <div class="inv-qbi">🗑</div>
          <div>
            <div class="inv-qbl">Dispose Expired Stock</div>
            <div class="inv-qbs">Go to disposal queue</div>
          </div>
        </a>
        <a href="<?= BASE_URL ?>/expiry/near-expiry"
           class="inv-qb" style="text-decoration:none">
          <div class="inv-qbi">📋</div>
          <div>
            <div class="inv-qbl">Near-Expiry Report</div>
            <div class="inv-qbs">30 / 60 / 90-day view</div>
          </div>
        </a>
        <button class="inv-qb" onclick="window.print()">
          <div class="inv-qbi">🖨</div>
          <div>
            <div class="inv-qbl">Print Log</div>
            <div class="inv-qbs">For Drug Inspector audit</div>
          </div>
        </button>
      </div>
    </div>

    <!-- Filter summary -->
    <?php if ($dateFrom || $dateTo || $actionType): ?>
    <div class="mcard" style="background:var(--infb);border-color:var(--inf)">
      <div style="padding:12px 13px;font-size:11px;color:var(--inf);line-height:1.7">
        <div style="font-weight:700;margin-bottom:4px">🔍 Active Filters</div>
        <?php if ($dateFrom): ?>
          From: <strong><?= date('d M Y', strtotime($dateFrom)) ?></strong><br>
        <?php endif; ?>
        <?php if ($dateTo): ?>
          To: <strong><?= date('d M Y', strtotime($dateTo)) ?></strong><br>
        <?php endif; ?>
        <?php if ($actionType): ?>
          Type: <strong><?= ExpiryActionModel::actionLabel($actionType) ?></strong>
        <?php endif; ?>
        <div style="margin-top:6px">
          <a href="<?= BASE_URL ?>/expiry/action-log"
             style="color:var(--inf);font-weight:600">✕ Clear filters</a>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <div class="mcard" style="background:var(--sur2);border-color:var(--bdl)">
      <div style="padding:12px 13px;font-size:11px;color:var(--tx3);line-height:1.7">
        <div style="font-weight:700;color:var(--tx2);margin-bottom:4px">
          ℹ️ About This Log
        </div>
        Every disposal, supplier return, and quarantine action is recorded
        here with the user, timestamp, and quantity.<br><br>
        Use <strong>Print</strong> to produce a hard copy for Drug Inspector
        audit under the Drugs and Cosmetics Act.
        Narcotic disposal records are marked automatically.
      </div>
    </div>
  </div>
</div>

<style>
@media print {
  .rp, .pg-hd .btn, form, .tfoot a { display: none !important; }
  .mcard  { box-shadow: none !important; border: 1px solid #ccc !important; }
  .pg-hd  { margin-bottom: 12px; }
  body    { background: #fff !important; }
}
</style>

<script>
(function () {
  'use strict';

  // ── Client-side search ────────────────────────────────────────────────────
  var searchInput = document.getElementById('js-log-search');
  if (searchInput) {
    searchInput.addEventListener('input', function () {
      var val = this.value.toLowerCase().trim();
      document.querySelectorAll('#js-log-tbody tr').forEach(function (tr) {
        tr.style.display =
          (!val || tr.textContent.toLowerCase().includes(val)) ? '' : 'none';
      });
    });
  }

  // ── Right panel collapse ──────────────────────────────────────────────────
  document.querySelectorAll('.js-rp-toggle').forEach(function (hd) {
    hd.addEventListener('click', function () {
      var bd   = document.getElementById(this.dataset.target);
      var chev = this.querySelector('.chev');
      if (!bd) return;
      var open = bd.classList.toggle('open');
      if (chev) chev.classList.toggle('open', open);
      this.classList.toggle('active', open);
    });
  });

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>