<?php
// Views/expiry/near_expiry.php — PM-08 Near-Expiry Report
declare(strict_types=1);

$title  = 'Near-Expiry Report — PM-08';
$module = 'expiry';
ob_start();

$batches = $batches ?? [];
$summary = $summary ?? [];
$days    = (int) ($days ?? 90);
$search  = $search ?? '';

$count30 = (int)   ($summary['expiring_30d']       ?? 0);
$count60 = (int)   ($summary['expiring_60d']       ?? 0);
$count90 = (int)   ($summary['expiring_90d']       ?? 0);

use App\Modules\Expiry\ExpiryActionModel;
?>

<div class="pg-hd ani" style="margin-bottom:6px">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>/dashboard">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/expiry">Expiry Control</a>
      <span class="sep">›</span>
      <span>Near-Expiry Report</span>
    </div>
    <div class="pg-title">📋 Near-Expiry Report <span class="pg-tag">PM-08</span></div>
  </div>
  <div style="display:flex;gap:8px">
    <a href="<?= BASE_URL ?>/expiry/near-expiry?days=<?= $days ?>&q=<?= urlencode($search) ?>&export=csv"
       class="btn btns">📤 Export CSV</a>
    <a href="<?= BASE_URL ?>/expiry" class="btn btns">← Back</a>
  </div>
</div>

<!-- KPI cards -->
<div class="krow ani" style="grid-template-columns:repeat(3,1fr);animation-delay:.04s">
  <a href="<?= BASE_URL ?>/expiry/near-expiry?days=30" class="kcard <?= $days===30?'on':'' ?>"
     style="text-decoration:none;color:inherit;
            border-color:<?= $count30>0?'var(--orange)':'var(--bdl)' ?>">
    <div class="ktop">
      <div class="kico ka">🔴</div>
      <div class="ktrend dn">critical</div>
    </div>
    <div class="kval" style="color:<?= $count30>0?'var(--orange)':'inherit' ?>">
      <?= $count30 ?>
    </div>
    <div class="klbl">Expiring in 30 Days</div>
  </a>
  <a href="<?= BASE_URL ?>/expiry/near-expiry?days=60" class="kcard <?= $days===60?'on':'' ?>"
     style="text-decoration:none;color:inherit">
    <div class="ktop">
      <div class="kico ka">🟠</div>
      <div class="ktrend ntl">warning</div>
    </div>
    <div class="kval"><?= $count60 ?></div>
    <div class="klbl">Expiring in 60 Days</div>
  </a>
  <a href="<?= BASE_URL ?>/expiry/near-expiry?days=90" class="kcard <?= $days===90?'on':'' ?>"
     style="text-decoration:none;color:inherit">
    <div class="ktop">
      <div class="kico kb">🟡</div>
      <div class="ktrend up">monitor</div>
    </div>
    <div class="kval"><?= $count90 ?></div>
    <div class="klbl">Expiring in 90 Days</div>
  </a>
</div>

<!-- Filter bar -->
<div class="ani" style="animation-delay:.06s">
  <form method="GET" action="<?= BASE_URL ?>/expiry/near-expiry"
        style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">

    <!-- Day window pills -->
    <div style="display:flex;gap:4px">
      <?php foreach ([30, 60, 90] as $d): ?>
        <a href="<?= BASE_URL ?>/expiry/near-expiry?days=<?= $d ?>&q=<?= urlencode($search) ?>"
           class="pill <?= $days===$d?'on':'' ?>">
          <?= $d ?>-Day
        </a>
      <?php endforeach; ?>
    </div>

    <div style="flex:1;max-width:380px;display:flex;align-items:center;gap:6px;
                background:var(--sur);border:1px solid var(--bdl);
                border-radius:8px;padding:6px 12px">
      🔍
      <input type="text" name="q" value="<?= htmlspecialchars($search) ?>"
             id="js-ne-search"
             placeholder="Drug name, batch no, location…"
             style="border:none;outline:none;background:transparent;
                    width:100%;font-size:12px">
      <input type="hidden" name="days" value="<?= $days ?>">
    </div>
    <button type="submit" class="btn btnp">Search</button>
    <?php if ($search): ?>
      <a href="<?= BASE_URL ?>/expiry/near-expiry?days=<?= $days ?>"
         class="btn btns">✕ Clear</a>
    <?php endif; ?>
  </form>
</div>

<!-- Table -->
<div class="mgrid ani" style="animation-delay:.08s">
  <div class="mcard">
    <div class="mchd">
      <span class="mcttl">📋 Near-Expiry Batches</span>
      <span class="mccnt"><?= count($batches) ?> batch<?= count($batches)!==1?'es':'' ?></span>
      <span style="font-size:11px;color:var(--tx3);margin-left:4px">
        — within <?= $days ?> days
      </span>
    </div>

    <div style="overflow-x:auto">
      <table class="btbl">
        <thead>
          <tr>
            <th>Drug</th>
            <th>Batch No</th>
            <th>Mfg Date</th>
            <th>Expiry Date</th>
            <th style="text-align:center">Days Left</th>
            <th style="text-align:center">Qty Available</th>
            <th style="text-align:right">Stock Value</th>
            <th>Location</th>
            <th>Tier</th>
          </tr>
        </thead>
        <tbody id="js-ne-tbody">
          <?php if (empty($batches)): ?>
            <tr><td colspan="9">
              <div class="empty-state">
                <div class="empty-state-ico">✅</div>
                <div class="empty-state-ttl">No near-expiry batches found</div>
                <div class="empty-state-sub">
                  No batches expiring within <?= $days ?> days
                  <?= $search ? 'matching "'.htmlspecialchars($search).'"' : '' ?>
                </div>
              </div>
            </td></tr>
          <?php else:
            foreach ($batches as $b):
              $daysLeft = (int)   ($b['nDaysLeft']     ?? 0);
              $qty      = (float) ($b['nQtyAvailable'] ?? 0);
              $rate     = (float) ($b['nPurchaseRate'] ?? 0);
              $value    = (float) ($b['nStockValue']   ?? $qty * $rate);
              $tier     = ExpiryActionModel::expiryTier($daysLeft);
              $tierLbl  = ExpiryActionModel::tierLabel($tier);
              $tierCls  = ExpiryActionModel::tierBadgeClass($tier);
              $rowCls   = ExpiryActionModel::tierRowClass($tier);
              $daysCls  = ExpiryActionModel::daysClass($tier);
              $daysLbl  = ExpiryActionModel::daysLabel($daysLeft);
              $isNarc   = (int)($b['nIsNarcotic']  ?? 0) === 1;
              $isCold   = (int)($b['nColdChain']   ?? 0) === 1;
              $isLow    = $qty > 0 && $qty <= (float)($b['nReOrderLevel'] ?? 0);
              $valueStr = $value >= 100000
                  ? '₹'.number_format($value/100000,1).'L'
                  : '₹'.number_format($value,0);
          ?>
            <tr class="<?= $rowCls ?>">

              <!-- Drug -->
              <td>
                <div class="dnm">
                  <?= htmlspecialchars($b['vBrandName'] ?? $b['vGenericName'] ?? '—') ?>
                  <?php if ($isNarc): ?>
                    <span class="flag flag-narc">Narcotic</span>
                  <?php endif; ?>
                  <?php if ($isCold): ?>
                    <span class="flag flag-cold">Cold Chain</span>
                  <?php endif; ?>
                  <?php if ($isLow): ?>
                    <span class="flag flag-low">Low Stock</span>
                  <?php endif; ?>
                </div>
                <div class="dgen">
                  <?= htmlspecialchars($b['vGenericName'] ?? '') ?>
                  <?php if (!empty($b['vDosageForm'])): ?>
                    · <?= htmlspecialchars($b['vDosageForm']) ?>
                  <?php endif; ?>
                </div>
              </td>

              <!-- Batch No -->
              <td>
                <span class="bno"><?= htmlspecialchars($b['vBatchNo'] ?? '—') ?></span>
              </td>

              <!-- Mfg Date -->
              <td style="font-size:11px;color:var(--tx3)">
                <?= !empty($b['dMfgDate'])
                    ? date('d M Y', strtotime($b['dMfgDate']))
                    : '—' ?>
              </td>

              <!-- Expiry Date -->
              <td style="font-size:11px;white-space:nowrap;
                         <?= $tier==='30day'?'color:var(--orange);font-weight:600':'' ?>">
                <?= !empty($b['dExpiryDate'])
                    ? date('d M Y', strtotime($b['dExpiryDate']))
                    : '—' ?>
              </td>

              <!-- Days Left -->
              <td style="text-align:center">
                <span class="days <?= $daysCls ?>"><?= $daysLbl ?></span>
              </td>

              <!-- Qty -->
              <td style="text-align:center;font-family:monospace;font-weight:700">
                <?= number_format($qty, 2) ?>
              </td>

              <!-- Value -->
              <td style="text-align:right;font-family:monospace;
                         font-weight:700;color:var(--warn)">
                <?= $valueStr ?>
              </td>

              <!-- Location -->
              <td style="font-size:11px;color:var(--tx3)">
                <?= htmlspecialchars($b['vLocation'] ?? '—') ?>
              </td>

              <!-- Tier -->
              <td>
                <span class="tier <?= $tierCls ?>"><?= $tierLbl ?></span>
                <?php if ($isLow): ?>
                  <div style="font-size:9px;color:var(--warn);
                               margin-top:2px;font-weight:700">
                    ⚠ Near Expiry + Low Stock
                  </div>
                <?php endif; ?>
              </td>

            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <?php if (!empty($batches)):
      $totalVal = array_sum(array_map(fn($b) =>
          (float)($b['nStockValue'] ?? (float)$b['nQtyAvailable'] * (float)$b['nPurchaseRate']),
          $batches
      ));
      $totalStr = $totalVal >= 100000
          ? '₹'.number_format($totalVal/100000,1).'L'
          : '₹'.number_format($totalVal,0);
    ?>
      <div class="tfoot">
        <span>
          <?= count($batches) ?> batch<?= count($batches)!==1?'es':'' ?>
          &nbsp;·&nbsp;
          Total at-risk value:
          <strong style="color:var(--warn)"><?= $totalStr ?></strong>
        </span>
        <a href="<?= BASE_URL ?>/expiry/near-expiry?days=<?= $days ?>&q=<?= urlencode($search) ?>&export=csv"
           class="btn btns" style="font-size:10px;padding:3px 9px">
          📤 Export CSV
        </a>
      </div>
    <?php endif; ?>
  </div>

  <!-- Right panel -->
  <div class="rp">
    <div class="mcard">
      <div class="rphd active js-rp-toggle" data-target="rpbd-ne-qa">
        <span style="font-size:14px">⚡</span>
        <span class="rpttl">Actions</span>
        <span class="chev open">▾</span>
      </div>
      <div class="rpbd open" id="rpbd-ne-qa">
        <a href="<?= BASE_URL ?>/expiry/expired-stock" class="inv-qb"
           style="text-decoration:none">
          <div class="inv-qbi">🗑</div>
          <div>
            <div class="inv-qbl">Dispose Expired Stock</div>
            <div class="inv-qbs">View batches needing disposal</div>
          </div>
        </a>
        <a href="<?= BASE_URL ?>/expiry/near-expiry?days=<?= $days ?>&q=<?= urlencode($search) ?>&export=csv"
           class="inv-qb" style="text-decoration:none">
          <div class="inv-qbi">📤</div>
          <div>
            <div class="inv-qbl">Export CSV</div>
            <div class="inv-qbs">For supplier return planning</div>
          </div>
        </a>
        <a href="<?= BASE_URL ?>/expiry/action-log" class="inv-qb"
           style="text-decoration:none">
          <div class="inv-qbi">📜</div>
          <div>
            <div class="inv-qbl">Action Log</div>
            <div class="inv-qbs">View disposal history</div>
          </div>
        </a>
      </div>
    </div>

    <div class="mcard" style="background:var(--infb);border-color:var(--inf)">
      <div style="padding:12px 13px;font-size:11px;color:var(--inf);line-height:1.7">
        <div style="font-weight:700;margin-bottom:4px">ℹ️ Combined Alert</div>
        Batches marked <strong>Near Expiry + Low Stock</strong> have both
        an expiry risk and are below reorder level — prioritise these first
        for supplier return or early write-off.
      </div>
    </div>
  </div>
</div>

<style>
.dnm  { font-weight:600; color:var(--tx); font-size:12px; }
.dgen { font-size:10px; color:var(--tx3); }
.tier { font-size:9px; font-weight:700; padding:2px 7px;
        border-radius:20px; white-space:nowrap; }
.tier-30  { background:#FCEAEB; color:#C0353A; }
.tier-60  { background:var(--orangeb); color:var(--orange); }
.tier-90  { background:var(--amberb); color:var(--amber); }
.days     { font-family:monospace; font-size:11px; font-weight:700; }
.days.d30 { color:var(--orange); }
.days.d60 { color:var(--amber); }
.days.d90 { color:var(--tx3); }
.flag      { font-size:9px; font-weight:700; padding:1px 5px;
             border-radius:5px; border:1px solid; margin-left:3px; }
.flag-narc { background:var(--errb); color:var(--err); border-color:#F5C6C7; }
.flag-cold { background:var(--infb); color:var(--inf); border-color:#C4DCEF; }
.flag-low  { background:var(--warnb); color:var(--warn); border-color:#F0DABC; }
.rpbd      { display:none; padding:8px 10px; }
.rpbd.open { display:block; }
.btbl tbody tr.row-red       { background:#fff8f2; }
.btbl tbody tr.row-red:hover td { background:#fff0e6; }
.btbl tbody tr.row-amber     { background:#fffdf0; }
.btbl tbody tr.row-amber:hover td { background:#fff8e0; }
</style>

<script>
(function () {
  'use strict';

  // ── Client-side search filter ─────────────────────────────────────────────
  var searchInput = document.getElementById('js-ne-search');
  if (searchInput) {
    searchInput.addEventListener('input', function () {
      var val = this.value.toLowerCase().trim();
      document.querySelectorAll('#js-ne-tbody tr').forEach(function (tr) {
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