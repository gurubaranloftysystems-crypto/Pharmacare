<?php
// Views/expiry/index.php — PM-08 Expiry Control Dashboard

$title  = 'Expiry Control — PM-08';
$module = 'expiry';
ob_start();

$summary        = $summary        ?? [];
$expiredBatches = $expiredBatches ?? [];
$near30         = $near30         ?? [];
$near60         = $near60         ?? [];
$near90         = $near90         ?? [];
$recentActions  = $recentActions  ?? [];
$canDispose     = $canDispose     ?? false;
$tab            = $tab            ?? 'expired';
$search         = $search         ?? '';

$expiredCount = (int)   ($summary['expired_with_stock'] ?? 0);
$count30      = (int)   ($summary['expiring_30d']       ?? 0);
$count60      = (int)   ($summary['expiring_60d']       ?? 0);
$count90      = (int)   ($summary['expiring_90d']       ?? 0);
$expiryValue  = (float) ($summary['total_expiry_value'] ?? 0.0);

$flashSuccess = $flashSuccess ?? '';
$flashError   = $flashError   ?? '';

use App\Modules\Expiry\ExpiryActionModel;

$inr = static fn(float $v): string =>
    $v >= 100000 ? '₹'.number_format($v/100000,1).'L' : '₹'.number_format($v,0);

// Count narcotics and cold chain in each list
$narcExpired = count(array_filter($expiredBatches, fn($b) => (int)($b['nIsNarcotic']??0)===1));
$coldExpired = count(array_filter($expiredBatches, fn($b) => (int)($b['nColdChain']??0)===1));
$allNear     = array_merge($near30, $near60, $near90);
$nearValue   = array_sum(array_map(fn($b) => (float)($b['nStockValue'] ?? 0), $allNear));
?>

<?php if ($flashSuccess): ?>
  <div class="alert-ok ani">✅ <?= htmlspecialchars($flashSuccess, ENT_QUOTES) ?></div>
<?php endif; ?>
<?php if ($flashError): ?>
  <div class="alert-err ani">⚠️ <?= htmlspecialchars($flashError, ENT_QUOTES) ?></div>
<?php endif; ?>

<!-- Page header -->
<div class="ani" style="margin-bottom:10px">
  <div class="pg-bc">
    <a href="<?= BASE_URL ?>/dashboard">Home</a>
    <span class="sep">›</span>
    <span>Expiry Control</span>
  </div>
  <div class="pg-title">⏰ Expiry Control <span class="pg-tag">PM-08</span></div>
</div>

<!-- KPI CARDS -->
<div class="krow ani" style="animation-delay:.04s">
  <div class="kcard <?= $tab==='expired'?'on':'' ?>" style="cursor:pointer"
       onclick="switchTab('expired',this)">
    <div class="ktop"><div class="kico ke">⚠️</div><div class="ktrend dn">needs disposal</div></div>
    <div class="kval" style="color:<?= $expiredCount>0?'var(--err)':'inherit' ?>"><?= $expiredCount ?></div>
    <div class="klbl">Expired with Stock</div>
  </div>
  <div class="kcard <?= $tab==='30day'?'on':'' ?>" style="cursor:pointer"
       onclick="switchTab('30day',this)">
    <div class="ktop"><div class="kico ke">🔴</div><div class="ktrend dn">alert sent</div></div>
    <div class="kval" style="color:<?= $count30>0?'var(--orange)':'inherit' ?>"><?= $count30 ?></div>
    <div class="klbl">Expiring in 30 Days</div>
  </div>
  <div class="kcard <?= $tab==='60day'?'on':'' ?>" style="cursor:pointer"
       onclick="switchTab('60day',this)">
    <div class="ktop"><div class="kico ka">🟠</div><div class="ktrend ntl">watch</div></div>
    <div class="kval"><?= $count60 ?></div>
    <div class="klbl">Expiring in 60 Days</div>
  </div>
  <div class="kcard <?= $tab==='90day'?'on':'' ?>" style="cursor:pointer"
       onclick="switchTab('90day',this)">
    <div class="ktop"><div class="kico ka">🟡</div><div class="ktrend ntl">informational</div></div>
    <div class="kval"><?= $count90 ?></div>
    <div class="klbl">Expiring in 90 Days</div>
  </div>
  <div class="kcard" style="cursor:default">
    <div class="ktop"><div class="kico kb">💸</div><div class="ktrend dn">at risk</div></div>
    <div class="kval" style="font-size:15px;color:var(--err)"><?= $inr($expiryValue) ?></div>
    <div class="klbl">Total Expiry Value</div>
  </div>
</div>

<!-- VALUE SUMMARY BAR -->
<div class="vbar ani" style="animation-delay:.08s">
  <div class="vi">
    <div class="vilbl">Expired Value (at cost)</div>
    <div class="vival" style="color:var(--err)"><?= $inr($expiryValue) ?></div>
    <div class="visub">SUM(nQtyAvailable × nPurchaseRate) for expired batches</div>
  </div>
  <div class="vi">
    <div class="vilbl">Near-Expiry Value</div>
    <div class="vival" style="color:var(--warn)"><?= $inr($nearValue) ?></div>
    <div class="visub">Batches expiring within 90 days with available stock</div>
  </div>
  <div class="vi">
    <div class="vilbl">Narcotics Expiring</div>
    <div class="vival" style="color:var(--err)"><?= $narcExpired ?> batch<?= $narcExpired!==1?'es':'' ?></div>
    <div class="visub">Require compliance notification on disposal</div>
  </div>
  <div class="vi">
    <div class="vilbl">Cold-Chain Expiring</div>
    <div class="vival" style="color:var(--inf)"><?= $coldExpired ?> batch<?= $coldExpired!==1?'es':'' ?></div>
    <div class="visub">Temperature-log note mandatory before write-off</div>
  </div>
</div>

<!-- MAIN GRID -->
<div class="mgrid ani" style="animation-delay:.14s">

  <!-- LEFT: EXPIRY TABLE CARD -->
  <div class="mcard">

    <div class="mchd" id="js-exp-hd" style="cursor:pointer;user-select:none">
      <span class="mcttl">⏰ Expiry Control</span>
      <span class="mccnt" id="js-exp-cnt"><?= $expiredCount + $count30 + $count60 + $count90 ?> batches</span>
      <span class="mcsp"></span>
      <span class="chev open" id="js-exp-chev">▾</span>
    </div>

    <div id="js-exp-body">

      <!-- TABS -->
      <div class="exp-tab-bar" id="js-tab-bar">
        <div class="exp-tab <?= $tab==='expired'?'on':'' ?>" data-tab="expired" onclick="switchTab('expired',null)">
          ⚠️ Expired
          <span class="exp-tab-bdg" style="background:var(--errb);color:var(--err)"><?= $expiredCount ?></span>
        </div>
        <div class="exp-tab <?= $tab==='30day'?'on':'' ?>" data-tab="30day" onclick="switchTab('30day',null)">
          🔴 30-Day
          <span class="exp-tab-bdg" style="background:#FCEAEB;color:var(--err)"><?= $count30 ?></span>
        </div>
        <div class="exp-tab <?= $tab==='60day'?'on':'' ?>" data-tab="60day" onclick="switchTab('60day',null)">
          🟠 60-Day
          <span class="exp-tab-bdg" style="background:var(--orangeb);color:var(--orange)"><?= $count60 ?></span>
        </div>
        <div class="exp-tab <?= $tab==='90day'?'on':'' ?>" data-tab="90day" onclick="switchTab('90day',null)">
          🟡 90-Day
          <span class="exp-tab-bdg" style="background:var(--amberb);color:var(--amber)"><?= $count90 ?></span>
        </div>
        <div class="exp-tab <?= $tab==='history'?'on':'' ?>" data-tab="history" onclick="switchTab('history',null)">
          📋 Action Log
        </div>
      </div>

      <!-- TOOLBAR -->
      <div class="tbar">
        <div class="ftabs" id="js-filter-tabs">
          <button type="button" class="pill on" onclick="applyFilter('all',this)">All</button>
          <button type="button" class="pill" onclick="applyFilter('narc',this)" style="color:var(--err)">🔐 Narcotics</button>
          <button type="button" class="pill" onclick="applyFilter('cold',this)" style="color:var(--inf)">❄️ Cold Chain</button>
          <button type="button" class="pill" onclick="applyFilter('lowstock',this)" style="color:var(--warn)">⚡ Low+Expiry</button>
        </div>
        <a href="<?= BASE_URL ?>/expiry/near-expiry?days=90&export=csv"
           class="addbtn" style="font-size:11px;padding:5px 10px;text-decoration:none">📤 Export CSV</a>
        <div class="tsrch" style="margin-left:auto">
          🔍<input type="text" id="js-exp-search" placeholder="Drug name, batch no…"
                   oninput="filterSearch(this.value)">
        </div>
      </div>

      <!-- TABLE PANELS (one per tab) -->

      <?php
      // Helper to render a batch table
      $renderTable = function(array $batches, string $tableId, bool $canDispose) use ($inr): void {
          echo '<div style="overflow-x:auto"><table class="btbl" id="'.$tableId.'">';
          echo '<thead><tr>';
          echo '<th style="padding:7px 8px;width:32px"><input type="checkbox" class="js-sel-all" data-table="'.$tableId.'" style="accent-color:var(--ph)"></th>';
          echo '<th>Drug Name</th><th>Batch No</th><th>Expiry Date</th>';
          echo '<th style="text-align:center">Days Left</th>';
          echo '<th style="text-align:center">Qty Avail</th>';
          echo '<th style="text-align:right">Stock Value</th>';
          echo '<th>Location</th>';
          if ($canDispose) echo '<th>Action</th>';
          echo '</tr></thead><tbody>';

          if (empty($batches)) {
              $cols = $canDispose ? 9 : 8;
              echo '<tr><td colspan="'.$cols.'"><div class="empty-state">';
              echo '<div class="empty-state-ico">✅</div>';
              echo '<div class="empty-state-ttl">No batches in this tier</div>';
              echo '<div class="empty-state-sub">Nothing to action here</div>';
              echo '</div></td></tr>';
          } else {
              foreach ($batches as $b) {
                  $daysLeft = (int)($b['nDaysLeft'] ?? 0);
                  $qty      = (float)($b['nQtyAvailable'] ?? 0);
                  $rate     = (float)($b['nPurchaseRate'] ?? 0);
                  $value    = (float)($b['nStockValue'] ?? $qty * $rate);
                  $tier     = ExpiryActionModel::expiryTier($daysLeft);
                  $rowCls   = ExpiryActionModel::tierRowClass($tier);
                  $tierCls  = ExpiryActionModel::tierBadgeClass($tier);
                  $tierLbl  = ExpiryActionModel::tierLabel($tier);
                  $daysCls  = ExpiryActionModel::daysClass($tier);
                  $daysLbl  = ExpiryActionModel::daysLabel($daysLeft);
                  $isNarc   = (int)($b['nIsNarcotic'] ?? 0) === 1;
                  $isCold   = (int)($b['nColdChain']  ?? 0) === 1;
                  $isLow    = $qty > 0 && $qty <= (float)($b['nReOrderLevel'] ?? 0);
                  $valueStr = $inr($value);
                  $bId      = (int)$b['nId'];
                  $dId      = (int)($b['nDrugId'] ?? 0);

                  $dataAttrs = 'data-id="'.$bId.'"'
                      .' data-drug="'.htmlspecialchars($b['vBrandName'] ?? $b['vGenericName'] ?? '', ENT_QUOTES).'"'
                      .' data-batch="'.htmlspecialchars($b['vBatchNo'] ?? '', ENT_QUOTES).'"'
                      .' data-expiry="'.htmlspecialchars($b['dExpiryDate'] ?? '', ENT_QUOTES).'"'
                      .' data-qty="'.$qty.'"'
                      .' data-rate="'.$rate.'"'
                      .' data-narc="'.(int)$isNarc.'"'
                      .' data-cold="'.(int)$isCold.'"'
                      .' data-low="'.(int)$isLow.'"'
                      .' data-drugid="'.$dId.'"';

                  echo '<tr class="'.$rowCls.'" '.$dataAttrs.'>';

                  // Checkbox — hidden on mobile, no label needed
                  echo '<td class="td-mob-hide" style="padding:7px 8px"><input type="checkbox" class="js-row-sel" data-id="'.$bId.'" style="accent-color:var(--ph)" onclick="toggleSel(this)"></td>';

                  // Drug name
                  echo '<td data-label="Drug"><div class="dnm">'.htmlspecialchars($b['vBrandName'] ?? $b['vGenericName'] ?? '—');
                  if ($isNarc) echo ' <span class="flag flag-narc">Narcotic</span>';
                  if ($isCold) echo ' <span class="flag flag-cold">Cold Chain</span>';
                  if ($isLow)  echo ' <span class="flag flag-low">Low Stock</span>';
                  echo '</div><div class="dgen">'.htmlspecialchars($b['vGenericName'] ?? '');
                  if (!empty($b['vDosageForm'])) echo ' · '.htmlspecialchars($b['vDosageForm']);
                  echo '</div></td>';

                  // Batch
                  echo '<td data-label="Batch No"><span class="bno">'.htmlspecialchars($b['vBatchNo'] ?? '—').'</span></td>';

                  // Expiry
                  $expColor = $tier === 'expired' ? 'color:var(--err);font-weight:700' : ($tier === '30day' ? 'color:var(--orange);font-weight:600' : '');
                  echo '<td data-label="Expiry Date" style="font-size:11px;white-space:nowrap;'.$expColor.'">';
                  echo !empty($b['dExpiryDate']) ? date('d M Y', strtotime($b['dExpiryDate'])) : '—';
                  echo '</td>';

                  // Days left
                  echo '<td data-label="Days Left" class="td-center"><span class="days '.$daysCls.'">'.$daysLbl.'</span></td>';

                  // Qty
                  echo '<td data-label="Qty Avail" class="td-center" style="font-family:monospace;font-weight:700">'.number_format($qty,2).'</td>';

                  // Value
                  echo '<td data-label="Stock Value" class="td-num" style="font-family:monospace;font-weight:700;color:var(--warn)">'.$valueStr.'</td>';

                  // Location
                  echo '<td data-label="Location" style="font-size:11px;color:var(--tx3)">'.htmlspecialchars($b['vLocation'] ?? '—').'</td>';

                  // Action buttons
                  if ($canDispose) {
                      echo '<td data-label="Action">';
                      echo '<div style="display:flex;gap:4px;flex-wrap:wrap">';
                      echo '<button class="abtn abtn-disp" onclick="openModal(this.closest(\'tr\'),\'write_off\')">🗑️ Dispose</button>';
                      echo '<button class="abtn abtn-ret"  onclick="openModal(this.closest(\'tr\'),\'supplier_return\')">↩️ Return</button>';
                      echo '<button class="abtn abtn-qua"  onclick="openModal(this.closest(\'tr\'),\'quarantine\')">🔒 Quarantine</button>';
                      echo '</div>';
                      echo '</td>';
                  }

                  echo '</tr>';
              }
          }

          echo '</tbody></table></div>';
      };
      ?>

      <!-- EXPIRED PANEL -->
      <div id="panel-expired" style="display:<?= $tab==='expired'?'block':'none' ?>">
        <?php $renderTable($expiredBatches, 'tbl-expired', $canDispose); ?>
      </div>

      <!-- 30-DAY PANEL -->
      <div id="panel-30day" style="display:<?= $tab==='30day'?'block':'none' ?>">
        <?php $renderTable($near30, 'tbl-30day', $canDispose); ?>
      </div>

      <!-- 60-DAY PANEL -->
      <div id="panel-60day" style="display:<?= $tab==='60day'?'block':'none' ?>">
        <?php $renderTable($near60, 'tbl-60day', $canDispose); ?>
      </div>

      <!-- 90-DAY PANEL -->
      <div id="panel-90day" style="display:<?= $tab==='90day'?'block':'none' ?>">
        <?php $renderTable($near90, 'tbl-90day', $canDispose); ?>
      </div>

      <!-- HISTORY PANEL -->
      <div id="panel-history" style="display:<?= $tab==='history'?'block':'none' ?>">
        <?php if (empty($recentActions)): ?>
          <div style="padding:30px;text-align:center">
            <div class="empty-state-ico">📋</div>
            <div class="empty-state-ttl" style="margin-top:8px">No action log entries yet</div>
            <div class="empty-state-sub">
              Disposal and return actions will appear here.
              <a href="<?= BASE_URL ?>/expiry/action-log" style="color:var(--ph)">View full log →</a>
            </div>
          </div>
        <?php else: ?>
          <div style="overflow-x:auto">
            <table class="btbl">
              <thead><tr>
                <th>Date</th><th>Drug</th><th>Batch</th>
                <th>Action</th><th>Qty</th><th>Disposal Method</th>
                <th>User</th><th>Adj ID</th>
              </tr></thead>
              <tbody>
                <?php foreach ($recentActions as $a):
                  $aType = ExpiryActionModel::actionLabel($a['vActionType'] ?? '');
                  $aCls  = ExpiryActionModel::actionBadgeClass($a['vActionType'] ?? '');
                ?>
                  <tr class="row-ok">
                    <td style="font-size:11px;color:var(--tx3)">
                      <?= !empty($a['dCreatedAt']) ? date('d M Y', strtotime($a['dCreatedAt'])) : '—' ?>
                    </td>
                    <td><span class="dnm"><?= htmlspecialchars($a['vBrandName'] ?? '—') ?></span></td>
                    <td style="font-family:monospace;font-size:11px"><?= htmlspecialchars($a['vBatchNo'] ?? '—') ?></td>
                    <td><span class="tier <?= $aCls ?>"><?= $aType ?></span></td>
                    <td style="font-weight:600"><?= number_format((float)($a['nQtyActioned'] ?? 0), 2) ?></td>
                    <td style="font-size:11px;color:var(--tx3)"><?= htmlspecialchars($a['vDisposalMethod'] ?? '—') ?></td>
                    <td style="font-size:11px"><?= htmlspecialchars($a['vUserName'] ?? '—') ?></td>
                    <td style="font-family:monospace;font-size:11px;color:var(--inf)">
                      <?= $a['nAdjustmentId'] ? '#'.(int)$a['nAdjustmentId'] : '—' ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
        <div class="tfoot">
          <a href="<?= BASE_URL ?>/expiry/action-log" class="btn btns" style="font-size:10px;padding:3px 9px">
            View Full Action Log →
          </a>
        </div>
      </div>

      <!-- BULK ACTION BAR -->
      <div id="js-bulk-bar" style="display:none;padding:9px 15px;background:rgba(124,58,237,.05);border-top:1px solid var(--bdl);gap:8px;align-items:center">
        <span id="js-bulk-count" style="font-size:11.5px;font-weight:600;color:var(--ph)"></span>
        <span style="flex:1"></span>
        <button class="abtn abtn-disp" onclick="bulkAction('dispose')">🗑️ Bulk Dispose</button>
        <button class="abtn abtn-ret"  onclick="bulkAction('return')">↩️ Bulk Return</button>
        <button style="font-size:10px;font-weight:600;padding:3px 9px;border-radius:6px;border:1px solid var(--bdl);background:var(--sur);cursor:pointer;color:var(--tx3)" onclick="clearSel()">✕ Clear</button>
      </div>

      <!-- TABLE FOOTER -->
      <div class="tfoot" id="js-exp-footer">
        <span id="js-row-count">
          Showing <?= $expiredCount ?> batch<?= $expiredCount!==1?'es':'' ?>
        </span>
        <a href="<?= BASE_URL ?>/expiry/near-expiry" class="btn btns" style="font-size:10px;padding:3px 9px">
          📋 Full Near-Expiry Report
        </a>
      </div>

    </div><!-- /js-exp-body -->
  </div><!-- /mcard -->

  <!-- RIGHT PANEL -->
  <div class="rp">

    <!-- QUICK ACTIONS -->
    <div class="mcard">
      <div class="rphd active js-collapse" data-target="rpbd-qa">
        <span style="font-size:14px">⚡</span>
        <span class="rpttl">Quick Actions</span>
        <span class="chev open">▾</span>
      </div>
      <div class="rpbd open" id="rpbd-qa">
        <a href="<?= BASE_URL ?>/expiry/expired-stock" class="inv-qb" style="text-decoration:none">
          <div class="inv-qbi">🗑️</div>
          <div><div class="inv-qbl">Dispose Expired Stock</div><div class="inv-qbs">Write-off expired batches</div></div>
        </a>
        <a href="<?= BASE_URL ?>/expiry/expired-stock" class="inv-qb" style="text-decoration:none">
          <div class="inv-qbi">↩️</div>
          <div><div class="inv-qbl">Return to Supplier</div><div class="inv-qbs">Credit note via PM-03</div></div>
        </a>
        <button class="inv-qb" onclick="toast && toast('🔒 Select a batch from the table to quarantine','ok')">
          <div class="inv-qbi">🔒</div>
          <div><div class="inv-qbl">Quarantine Batch</div><div class="inv-qbs">Pending inspection</div></div>
        </button>
        <a href="<?= BASE_URL ?>/expiry/near-expiry" class="inv-qb" style="text-decoration:none">
          <div class="inv-qbi">📋</div>
          <div><div class="inv-qbl">Near-Expiry Report</div><div class="inv-qbs">30 / 60 / 90 day export</div></div>
        </a>
        <a href="<?= BASE_URL ?>/expiry/action-log" class="inv-qb" style="text-decoration:none">
          <div class="inv-qbi">📜</div>
          <div><div class="inv-qbl">Disposal Log</div><div class="inv-qbs">Audit-ready export</div></div>
        </a>
      </div>
    </div>

    <!-- ACTIVE ALERTS -->
    <div class="mcard">
      <div class="rphd active js-collapse" data-target="rpbd-alerts">
        <span style="font-size:14px">🔔</span>
        <span class="rpttl">Active Alerts</span>
        <?php $alertTotal = $expiredCount + $count30; ?>
        <?php if ($alertTotal > 0): ?>
          <span class="rpbdg" style="background:var(--errb);color:var(--err)"><?= $alertTotal ?></span>
        <?php endif; ?>
        <span class="chev open" style="margin-left:4px">▾</span>
      </div>
      <div class="rpbd open" id="rpbd-alerts" style="padding-top:6px">
        <?php
        $shownAlerts = 0;
        foreach ($expiredBatches as $b):
          if ($shownAlerts >= 6) break;
          $isNarc = (int)($b['nIsNarcotic'] ?? 0) === 1;
          $isCold = (int)($b['nColdChain']  ?? 0) === 1;
          $daysAgo = abs((int)$b['nDaysLeft']);
        ?>
          <div class="aitem">
            <div class="aico err"><?= $isNarc ? '🔐' : ($isCold ? '❄️' : '⚠️') ?></div>
            <div>
              <div class="anm">
                <?= htmlspecialchars($b['vBrandName'] ?? $b['vGenericName'] ?? '—') ?>
                <?php if ($isNarc): ?><span class="flag flag-narc">Narcotic</span><?php endif; ?>
              </div>
              <div class="amt">
                Expired <?= $daysAgo ?> day<?= $daysAgo!==1?'s':'' ?> ago ·
                <?= number_format((float)$b['nQtyAvailable'],0) ?> units remaining
                <?php if ($isNarc): ?> — compliance notified<?php endif; ?>
                <?php if ($isCold): ?> — temp log required<?php endif; ?>
              </div>
            </div>
          </div>
          <?php $shownAlerts++; endforeach; ?>

        <?php foreach (array_slice($near30, 0, max(0, 6 - $shownAlerts)) as $b):
          $isLow = (float)$b['nQtyAvailable'] <= (float)($b['nReOrderLevel'] ?? 0);
        ?>
          <div class="aitem">
            <div class="aico warn">🔴</div>
            <div>
              <div class="anm"><?= htmlspecialchars($b['vBrandName'] ?? $b['vGenericName'] ?? '—') ?></div>
              <div class="amt">
                Expires in <?= (int)$b['nDaysLeft'] ?> days
                <?= $isLow ? ' · Near Expiry + Low Stock' : '' ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>

        <?php if ($expiredCount === 0 && $count30 === 0): ?>
          <div style="padding:10px 0;font-size:11px;color:var(--tx3);text-align:center">
            ✅ No critical alerts
          </div>
        <?php endif; ?>
      </div>
    </div>

    </div><!-- /rp -->
</div><!-- /mgrid -->

<!-- ═══ DISPOSAL MODAL ═══ -->
<div id="modal-overlay" style="display:none;position:fixed;inset:0;background:rgba(18,30,50,.45);z-index:500;display:none;align-items:center;justify-content:center">
  <div style="background:var(--sur);border-radius:16px;width:460px;max-width:95vw;box-shadow:0 20px 60px rgba(18,30,50,.3);display:flex;flex-direction:column;overflow:hidden;max-height:90vh">

    <!-- Modal header -->
    <div style="display:flex;align-items:center;gap:8px;padding:14px 18px;border-bottom:1px solid var(--bdl);flex-shrink:0">
      <span style="font-size:16px">🗑️</span>
      <span style="font-family:'Instrument Sans';font-size:14px;font-weight:700;flex:1">Dispose / Action Batch</span>
      <button onclick="closeModal()" style="width:26px;height:26px;border:none;background:var(--sur2);border-radius:6px;cursor:pointer;font-size:13px;color:var(--tx3)">✕</button>
    </div>

    <!-- Modal body -->
    <div style="padding:16px 18px;overflow-y:auto;display:flex;flex-direction:column;gap:13px">

      <!-- Batch info -->
      <div id="js-modal-batch-info" style="background:var(--sur2);border-radius:10px;padding:12px 14px;font-size:11.5px;display:grid;grid-template-columns:1fr 1fr;gap:6px"></div>

      <!-- Warnings -->
      <div id="js-narc-warn" style="display:none;background:var(--errb);border:1px solid #F5C6C7;border-radius:8px;padding:9px 12px;font-size:11px;color:var(--err);gap:6px;align-items:flex-start">
        🔐 <strong>Narcotic batch.</strong> Write-off requires Compliance role approval. Disposal will be posted as <em>pending</em>.
      </div>
      <div id="js-cold-warn" style="display:none;background:var(--infb);border:1px solid #C4DCEF;border-radius:8px;padding:9px 12px;font-size:11px;color:var(--inf);gap:6px;align-items:flex-start">
        ❄️ <strong>Cold-chain batch.</strong> Temperature log note is mandatory before write-off.
      </div>

      <!-- Action type -->
      <div>
        <div style="font-size:10px;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px">Action Type</div>
        <div style="display:flex;flex-direction:column;gap:5px" id="js-action-group">
          <label style="display:flex;align-items:center;gap:8px;padding:8px 11px;border:1px solid var(--bdl);border-radius:8px;cursor:pointer;font-size:12px;font-weight:500;transition:all .12s" class="radio-item sel" onclick="selectAction(this)">
            <input type="radio" name="js-action" value="write_off" checked style="accent-color:var(--ph)"> 🗑️ Write Off (Disposal)
          </label>
          <label style="display:flex;align-items:center;gap:8px;padding:8px 11px;border:1px solid var(--bdl);border-radius:8px;cursor:pointer;font-size:12px;font-weight:500;transition:all .12s" class="radio-item" onclick="selectAction(this)">
            <input type="radio" name="js-action" value="supplier_return" style="accent-color:var(--ph)"> ↩️ Return to Supplier
          </label>
          <label style="display:flex;align-items:center;gap:8px;padding:8px 11px;border:1px solid var(--bdl);border-radius:8px;cursor:pointer;font-size:12px;font-weight:500;transition:all .12s" class="radio-item" onclick="selectAction(this)">
            <input type="radio" name="js-action" value="quarantine" style="accent-color:var(--ph)"> 🔒 Quarantine (Pending Inspection)
          </label>
        </div>
      </div>

      <!-- Qty -->
      <div>
        <div style="font-size:10px;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px">
          Quantity to Action &nbsp;<span id="js-qty-max" style="font-size:9px;color:var(--tx3);font-weight:500;text-transform:none;letter-spacing:0"></span>
        </div>
        <input type="number" id="js-qty-input" class="fi" placeholder="Enter quantity" min="0.01" step="0.01">
      </div>

      <!-- Disposal method -->
      <div id="js-method-row">
        <div style="font-size:10px;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px">Disposal Method</div>
        <select id="js-method-select" class="fi">
          <option value="">— Select method —</option>
          <?php foreach (ExpiryActionModel::disposalMethods() as $m): ?>
            <option value="<?= htmlspecialchars($m, ENT_QUOTES) ?>"><?= htmlspecialchars($m) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Notes -->
      <div>
        <div style="font-size:10px;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px">
          Notes <span id="js-cold-note-req" style="color:var(--err);font-size:9px;font-weight:700;display:none">* Required for cold-chain</span>
        </div>
        <textarea id="js-notes-input" class="fi" rows="2" placeholder="Reason, reference numbers, temperature log…"></textarea>
      </div>

    </div><!-- /modal body -->

    <!-- Modal footer -->
    <div style="display:flex;justify-content:flex-end;gap:8px;padding:12px 18px;border-top:1px solid var(--bdl);flex-shrink:0">
      <button onclick="closeModal()" class="btn btns">Cancel</button>
      <button onclick="submitAction()" class="btn btnp">✓ Confirm Action</button>
    </div>

  </div>
</div>

<style>
.radio-item.sel { border-color:var(--ph) !important; background:var(--phb); color:var(--ph); }
.cronbtn {
  display:flex;align-items:center;gap:5px;background:var(--sur2);
  color:var(--tx2);border:1px solid var(--bdl);border-radius:7px;
  padding:5px 12px;font-family:'DM Sans',sans-serif;font-size:12px;
  font-weight:600;cursor:pointer;transition:all .12s;white-space:nowrap;
}
.cronbtn:hover { border-color:var(--ph);color:var(--ph);background:var(--phb); }
.abtn { font-size:10px;font-weight:700;padding:3px 9px;border-radius:6px;border:none;cursor:pointer;white-space:nowrap;transition:all .12s; }
.abtn-disp { background:var(--errb);color:var(--err); }
.abtn-disp:hover { background:var(--err);color:#fff; }
.abtn-ret  { background:var(--infb);color:var(--inf); }
.abtn-ret:hover  { background:var(--inf);color:#fff; }
.abtn-qua  { background:var(--warnb);color:var(--warn); }
.abtn-qua:hover  { background:var(--warn);color:#fff; }
.aitem { display:flex;align-items:flex-start;gap:9px;padding:7px 0;border-bottom:1px solid var(--bdl); }
.aitem:last-child { border-bottom:none;padding-bottom:0; }
.aico { width:26px;height:26px;border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:12px;flex-shrink:0; }
.aico.err  { background:var(--errb); }
.aico.warn { background:var(--warnb); }
.aico.inf  { background:var(--infb); }
.anm { font-size:11.5px;font-weight:600;color:var(--tx); }
.amt { font-size:10px;color:var(--tx3);margin-top:1px; }
#modal-overlay.show { display:flex !important; }
</style>

<script>
(function () {
  'use strict';

  // ── Tab switcher ─────────────────────────────────────────────────
  var curTab    = '<?= $tab ?>';
  var selectedIds = new Set();

  var tabCounts = {
    expired: <?= $expiredCount ?>,
    '30day': <?= $count30 ?>,
    '60day': <?= $count60 ?>,
    '90day': <?= $count90 ?>,
    history: <?= count($recentActions) ?>
  };

  window.switchTab = function (tab, kpiEl) {
    curTab = tab;
    activeFilter = 'all';
    document.querySelectorAll('#js-filter-tabs .pill').forEach(function(p){ p.classList.remove('on'); });
    var allPill = document.querySelector('#js-filter-tabs .pill');
    if (allPill) allPill.classList.add('on');
    selectedIds.clear();
    updateBulkBar();

    // Highlight KPI card if clicked from card
    if (kpiEl) {
      document.querySelectorAll('.kcard').forEach(function(c){ c.classList.remove('on'); });
      kpiEl.classList.add('on');
    }

    // Switch tab bar highlight
    document.querySelectorAll('.exp-tab').forEach(function (t) {
      t.classList.toggle('on', t.dataset.tab === tab);
    });

    // Show/hide panels
    ['expired','30day','60day','90day','history'].forEach(function (p) {
      var el = document.getElementById('panel-' + p);
      if (el) el.style.display = (p === tab) ? 'block' : 'none';
    });

    // Update footer count
    var cnt = document.getElementById('js-row-count');
    if (cnt) {
      var n = tabCounts[tab] || 0;
      cnt.textContent = 'Showing ' + n + ' batch' + (n !== 1 ? 'es' : '');
    }

    // Clear checkboxes
    document.querySelectorAll('.js-row-sel').forEach(function(cb){ cb.checked = false; });
    document.querySelectorAll('.js-sel-all').forEach(function(cb){ cb.checked = false; });

    // Re-apply filters so rows in new panel are visible
    applyBothFilters();
  };

  // ── Active filter state (pill + search work together with AND logic) ──
  var activeFilter = 'all';

  function applyBothFilters() {
    var searchVal   = (document.getElementById('js-exp-search') || {}).value || '';
    searchVal = searchVal.toLowerCase().trim();

    var activePanel = document.getElementById('panel-' + curTab);
    if (!activePanel) return;

    activePanel.querySelectorAll('tbody tr').forEach(function (tr) {
      // Pill filter
      var matchFilter = true;
      if (activeFilter === 'narc')     matchFilter = tr.dataset.narc  === '1';
      if (activeFilter === 'cold')     matchFilter = tr.dataset.cold  === '1';
      if (activeFilter === 'lowstock') matchFilter = tr.dataset.low   === '1';

      // Search filter
      var matchSearch = !searchVal || tr.textContent.toLowerCase().includes(searchVal);

      tr.style.display = (matchFilter && matchSearch) ? '' : 'none';
    });
  }

  // ── Filter pills ─────────────────────────────────────────────────
  window.applyFilter = function (filter, el) {
    document.querySelectorAll('#js-filter-tabs .pill').forEach(function(p){ p.classList.remove('on'); });
    if (el) el.classList.add('on');
    activeFilter = filter;
    applyBothFilters();
  };

  // ── Search filter ─────────────────────────────────────────────────
  window.filterSearch = function (val) {
    applyBothFilters();
  };

  // ── Checkbox selection ────────────────────────────────────────────
  window.toggleSel = function (cb) {
    var id = cb.dataset.id;
    if (cb.checked) selectedIds.add(id); else selectedIds.delete(id);
    updateBulkBar();
  };

  document.addEventListener('change', function (e) {
    if (!e.target.classList.contains('js-sel-all')) return;
    var tableId = e.target.dataset.table;
    var tbody = document.querySelector('#' + tableId + ' tbody');
    if (!tbody) return;
    tbody.querySelectorAll('.js-row-sel').forEach(function (cb) {
      cb.checked = e.target.checked;
      if (e.target.checked) selectedIds.add(cb.dataset.id);
      else selectedIds.delete(cb.dataset.id);
    });
    updateBulkBar();
  });

  function updateBulkBar() {
    var bar = document.getElementById('js-bulk-bar');
    var cnt = document.getElementById('js-bulk-count');
    if (selectedIds.size > 0) {
      bar.style.display = 'flex';
      cnt.textContent = selectedIds.size + ' batch' + (selectedIds.size > 1 ? 'es' : '') + ' selected';
    } else {
      bar.style.display = 'none';
    }
  }

  window.clearSel = function () {
    selectedIds.clear();
    document.querySelectorAll('.js-row-sel,.js-sel-all').forEach(function(cb){ cb.checked = false; });
    updateBulkBar();
  };

  window.bulkAction = function (type) {
    if (selectedIds.size === 0) return;
    var actionType = type === 'dispose' ? 'write_off' : 'supplier_return';
    var firstId = Array.from(selectedIds)[0];
    var tr = document.querySelector('tr[data-id="' + firstId + '"]');
    if (tr) {
        openModal(tr, actionType);
    } else {
        toast && toast('⚠️ Could not find selected batch row', 'err');
    }
  };

  // ── Collapsible header ────────────────────────────────────────────
  var expHd   = document.getElementById('js-exp-hd');
  var expBody = document.getElementById('js-exp-body');
  var expChev = document.getElementById('js-exp-chev');
  if (expHd) {
    expHd.addEventListener('click', function (e) {
      if (e.target.closest('button,a,input')) return;
      var hidden = expBody.style.display === 'none';
      expBody.style.display = hidden ? '' : 'none';
      if (expChev) expChev.classList.toggle('open', hidden);
    });
  }

  // ── Right panel collapse ──────────────────────────────────────────
  document.querySelectorAll('.js-collapse').forEach(function (hd) {
    hd.addEventListener('click', function () {
      var bd = document.getElementById(this.dataset.target);
      var chev = this.querySelector('.chev');
      if (!bd) return;
      var open = bd.classList.toggle('open');
      if (chev) chev.classList.toggle('open', open);
      this.classList.toggle('active', open);
    });
  });

  // ── Modal ─────────────────────────────────────────────────────────
  var _modalRow = null;

  window.openModal = function (tr, actionType) {
    _modalRow = tr;
    var drug   = tr.dataset.drug    || '—';
    var batch  = tr.dataset.batch   || '—';
    var expiry = tr.dataset.expiry  || '—';
    var qty    = parseFloat(tr.dataset.qty)  || 0;
    var rate   = parseFloat(tr.dataset.rate) || 0;
    var isNarc = tr.dataset.narc === '1';
    var isCold = tr.dataset.cold === '1';

    document.getElementById('js-modal-batch-info').innerHTML =
      '<div><span style="color:var(--tx3);font-size:10px">Drug</span><div style="font-weight:600">' + drug + '</div></div>' +
      '<div><span style="color:var(--tx3);font-size:10px">Batch No</span><div style="font-family:monospace">' + batch + '</div></div>' +
      '<div><span style="color:var(--tx3);font-size:10px">Expiry Date</span><div style="color:var(--err);font-weight:600">' + expiry + '</div></div>' +
      '<div><span style="color:var(--tx3);font-size:10px">Qty Available</span><div style="font-weight:600">' + qty + ' units</div></div>' +
      '<div><span style="color:var(--tx3);font-size:10px">Write-Off Value</span><div style="color:var(--warn);font-weight:700">₹' + (qty * rate).toLocaleString('en-IN') + '</div></div>';

    document.getElementById('js-narc-warn').style.display = isNarc ? 'flex' : 'none';
    document.getElementById('js-cold-warn').style.display = isCold ? 'flex' : 'none';
    document.getElementById('js-cold-note-req').style.display = isCold ? 'inline' : 'none';
    document.getElementById('js-qty-max').textContent = 'Max: ' + qty;
    document.getElementById('js-qty-input').max = qty;
    document.getElementById('js-qty-input').value = '';
    document.getElementById('js-notes-input').value = '';
    document.getElementById('js-method-select').value = '';

    // Reset action selection then pre-select based on button clicked
    document.querySelectorAll('#js-action-group .radio-item').forEach(function(i){ i.classList.remove('sel'); });
    var toSelect = null;
    if (actionType) {
      toSelect = document.querySelector('#js-action-group .radio-item input[value="' + actionType + '"]');
    }
    if (toSelect) {
      var item = toSelect.closest('.radio-item');
      item.classList.add('sel');
      toSelect.checked = true;
      // Show/hide disposal method row based on pre-selected action
      var isWriteOff = actionType === 'write_off';
      document.getElementById('js-method-row').style.display = isWriteOff ? 'block' : 'none';
    } else {
      var first = document.querySelector('#js-action-group .radio-item');
      if (first) { first.classList.add('sel'); first.querySelector('input').checked = true; }
    }

    document.getElementById('modal-overlay').classList.add('show');
    document.getElementById('modal-overlay').style.display = 'flex';
  };

  window.closeModal = function () {
    document.getElementById('modal-overlay').classList.remove('show');
    document.getElementById('modal-overlay').style.display = 'none';
  };

  window.selectAction = function (el) {
    document.querySelectorAll('#js-action-group .radio-item').forEach(function(i){ i.classList.remove('sel'); });
    el.classList.add('sel');
    var isWriteOff = el.querySelector('input').value === 'write_off';
    document.getElementById('js-method-row').style.display = isWriteOff ? 'block' : 'none';
  };

  document.getElementById('modal-overlay').addEventListener('click', function (e) {
    if (e.target === this) closeModal();
  });

  window.submitAction = function () {
    if (!_modalRow) return;
    var qty    = parseFloat(document.getElementById('js-qty-input').value);
    var action = document.querySelector('#js-action-group input[name="js-action"]:checked');
    var notes  = document.getElementById('js-notes-input').value.trim();
    var method = document.getElementById('js-method-select').value;
    var isCold = _modalRow.dataset.cold === '1';

    if (!qty || qty <= 0) { toast && toast('⚠️ Enter a valid quantity', 'err'); return; }
    if (isCold && !notes) { toast && toast('❄️ Temperature log note is required for cold-chain disposal', 'err'); return; }
    if (action && action.value === 'write_off' && !method) { toast && toast('⚠️ Select a disposal method', 'err'); return; }

    var batchId = _modalRow.dataset.id;
    var drugId  = _modalRow.dataset.drugid;

    var form = document.createElement('form');
    form.method = 'POST';
    form.action = BASE_URL + '/expiry/action';

    var fields = {
      csrf_token: CSRF_TOKEN,
      nBatchId: batchId,
      nDrugId: drugId,
      vActionType: action ? action.value : 'write_off',
      nQtyActioned: qty,
      vDisposalMethod: method,
      vNotes: notes
    };

    Object.keys(fields).forEach(function (k) {
      var inp = document.createElement('input');
      inp.type  = 'hidden';
      inp.name  = k;
      inp.value = fields[k];
      form.appendChild(inp);
    });

    var data = new URLSearchParams();
    Object.keys(fields).forEach(function (k) { data.append(k, fields[k]); });

    fetch(BASE_URL + '/expiry/action', {
      method: 'POST',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Content-Type': 'application/x-www-form-urlencoded'
      },
      body: data.toString()
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.success) {
        closeModal();
        toast && toast(res.message || 'Action completed successfully', 'ok');
        setTimeout(function () { window.location.reload(); }, 1200);
      } else {
        var msg = Array.isArray(res.errors) ? res.errors.join(' ') : (res.message || 'Action failed');
        toast && toast(msg, 'err');
      }
    })
    .catch(function () {
      toast && toast('Network error — please try again', 'err');
    });
  };


  // ── Search input bind ─────────────────────────────────────────────
  var searchEl = document.getElementById('js-exp-search');
  if (searchEl) {
    searchEl.addEventListener('input', function () {
      filterSearch(this.value);
    });
  }

  var activePanel = document.getElementById('panel-' + curTab);
  if (activePanel) {
    activePanel.querySelectorAll('tbody tr').forEach(function(tr) {
        tr.style.display = '';
    });
  }

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>