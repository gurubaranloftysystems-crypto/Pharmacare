<?php
// Views/inventory/index.php
declare(strict_types=1);
use App\Modules\Inventory\BatchModel;

$title  = 'Stock / Batches';
$module = 'inventory';
ob_start();

// ── Safe defaults ────────────────────────────────────────────────────────
$sort            = $sort            ?? '';
$dir             = (($dir ?? 'asc') === 'desc') ? 'desc' : 'asc';
$filter          = $filter          ?? 'all';
$nearDays        = (int) ($nearDays ?? 30);
$query           = $query           ?? '';
$lowCount        = (int)   ($lowCount        ?? 0);
$expiredCount    = (int)   ($expiredCount    ?? 0);
$nearExpiryCount = (int)   ($nearExpiryCount ?? 0);
$totalSkus       = (int)   ($totalSkus       ?? 0);
$purchaseValue   = (float) ($purchaseValue   ?? 0);
$mrpValue        = (float) ($mrpValue        ?? 0);
$expiredValue    = (float) ($expiredValue    ?? 0);
$nearExpiryVal   = (float) ($nearExpiryVal   ?? 0);
$healthyCount    = (int)   ($healthyCount    ?? 0);
$alertBatches    = $alertBatches    ?? [];
$batches         = $batches         ?? [];
$total           = (int)   ($total           ?? 0);
$page            = (int)   ($page            ?? 1);
$perPage         = (int)   ($perPage         ?? 25);

// ── Sortable header helper ───────────────────────────────────────────────
$sortHead = static function(string $key, string $label, string $cls,
                             string $curSort, string $curDir): string {
    $isOn  = ($curSort === $key);
    $arrow = !$isOn ? '↕' : ($curDir === 'desc' ? '↓' : '↑');
    $thCls = 'th-sort' . ($isOn ? ' th-sort-on' : '') . ($cls ? ' '.$cls : '');
    return sprintf(
        '<th class="%s" data-sort="%s" role="button" tabindex="0">'
       .'<span class="th-inner">%s '
       .'<span class="th-sort-ico">%s</span></span></th>',
        htmlspecialchars($thCls), htmlspecialchars($key),
        htmlspecialchars($label), $arrow
    );
};
?>

<!-- ── Page header ────────────────────────────────────────────────────── -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>">Home</a>
      <span class="sep">›</span>
      <span>Stock / Batches</span>
    </div>
    <div class="pg-title">📦 Stock / Batches <span class="pg-tag">PM-04</span></div>
  </div>
  <div style="display:flex;gap:6px;align-items:flex-end;flex-wrap:wrap">
    <button class="btn btns" id="js-btn-transfer">🔄 Transfer</button>
    <button class="btn btns" id="js-btn-export">📤 Export</button>
    <button class="btn btnp" id="js-btn-adjust">✏️ Adjustment</button>
  </div>
</div>

<!-- ── KPI cards ──────────────────────────────────────────────────────── -->
<div class="krow ani" style="animation-delay:.04s">
  <div class="kcard" data-filter="all" role="button" tabindex="0">
    <div class="ktop"><div class="kico ks">📦</div>
      <div class="ktrend up"><?= number_format($totalSkus) ?> total</div></div>
    <div class="kval"><?= number_format($totalSkus) ?></div>
    <div class="klbl">Total SKUs</div>
  </div>
  <div class="kcard" data-filter="low" role="button" tabindex="0">
    <div class="ktop"><div class="kico ka">📉</div>
      <div class="ktrend <?= $lowCount > 0 ? 'dn' : 'up' ?>"><?= $lowCount > 0 ? 'needs PO' : 'healthy' ?></div></div>
    <div class="kval"><?= number_format($lowCount) ?></div>
    <div class="klbl">Low Stock</div>
  </div>
  <div class="kcard" data-filter="near_expiry" role="button" tabindex="0">
    <div class="ktop"><div class="kico ka">⏰</div>
      <div class="ktrend <?= $nearExpiryCount > 0 ? 'dn' : 'up' ?>">within 30d</div></div>
    <div class="kval"><?= number_format($nearExpiryCount) ?></div>
    <div class="klbl">Near Expiry</div>
  </div>
  <div class="kcard" data-filter="expired" role="button" tabindex="0">
    <div class="ktop"><div class="kico ke">🚫</div>
      <div class="ktrend <?= $expiredCount > 0 ? 'dn' : 'up' ?>">write-off</div></div>
    <div class="kval"><?= number_format($expiredCount) ?></div>
    <div class="klbl">Expired in Stock</div>
  </div>
  <div class="kcard" role="button" tabindex="0">
    <div class="ktop"><div class="kico kg">✅</div>
      <div class="ktrend up">healthy</div></div>
    <div class="kval"><?= number_format($healthyCount) ?></div>
    <div class="klbl">Healthy Stock</div>
  </div>
</div>

<!-- ── Value summary bar ──────────────────────────────────────────────── -->
<!--<div class="vbar ani" style="animation-delay:.07s">-->
 <div class="vbar-wrap"><div class="vbar">
  <div class="vi">
    <div class="vilbl">Total Purchase Value</div>
    <div class="vival">₹<?= number_format($purchaseValue, 0) ?></div>
    <div class="visub">at cost price (nPurchaseRate × nQtyAvailable)</div>
  </div>
  <div class="vi">
    <div class="vilbl">Total MRP Value</div>
    <div class="vival">₹<?= number_format($mrpValue, 0) ?></div>
    <div class="visub">at MRP (nMrp × nQtyAvailable)</div>
  </div>
  <div class="vi">
    <div class="vilbl">Near-Expiry Value</div>
    <div class="vival" style="color:var(--warn)">₹<?= number_format($nearExpiryVal, 0) ?></div>
    <div class="visub">batches expiring within 30 days</div>
  </div>
  <div class="vi">
    <div class="vilbl">Expired (in stock)</div>
    <div class="vival" style="color:var(--err)">₹<?= number_format($expiredValue, 0) ?></div>
    <div class="visub">write-off required</div>
  </div>
</div>

<!-- ── Main grid ──────────────────────────────────────────────────────── -->
<div class="mgrid ani" style="animation-delay:.11s;align-items:start">

  <!-- ═══ LEFT: stock table card ══════════════════════════════════════ -->
  <div class="mcard">

    <!-- Collapsible header -->
    <div class="mchd" id="stockHd" onclick="toggleStock()" style="cursor:pointer">
      <span class="mcttl">📦 Batch Inventory</span>
      <span class="mccnt" id="js-count"><?= number_format($total) ?></span>
      <span class="mcsp"></span>
      <span class="chev open" id="stockChev">▾</span>
    </div>

    <!-- Collapsible body -->
    <div id="stockBody">

      <!-- Filter toolbar -->
      <div class="tbar">
        <div class="ftabs" id="filterTabs" role="group" aria-label="Filter stock">

          <button class="pill <?= $filter==='all' ? 'on' : '' ?>" data-f="all">
            All <span style="font-size:9px;opacity:.7"><?= number_format($total) ?></span>
          </button>

          <button class="pill <?= $filter==='low' ? 'on' : '' ?>" data-f="low">
            Low Stock
            <?php if ($lowCount > 0): ?>
              <span style="background:var(--warnb);color:var(--warn);font-size:9px;padding:0 4px;border-radius:4px;margin-left:2px"><?= $lowCount ?></span>
            <?php endif; ?>
          </button>

          <button class="pill <?= $filter==='near_expiry' ? 'on' : '' ?>" data-f="near_expiry">
            Near Expiry
          </button>

          <button class="pill <?= $filter==='expired' ? 'on' : '' ?>" data-f="expired">
            Expired
            <?php if ($expiredCount > 0): ?>
              <span style="background:var(--errb);color:var(--err);font-size:9px;padding:0 4px;border-radius:4px;margin-left:2px"><?= $expiredCount ?></span>
            <?php endif; ?>
          </button>

        </div>

        <!-- 30/60/90 day chips -->
        <div class="expd <?= $filter==='near_expiry' ? 'show' : '' ?>" id="js-days-wrap">
          <button class="echip <?= $nearDays===30 ? 'on' : '' ?>" data-days="30">30d</button>
          <button class="echip <?= $nearDays===60 ? 'on' : '' ?>" data-days="60">60d</button>
          <button class="echip <?= $nearDays===90 ? 'on' : '' ?>" data-days="90">90d</button>
        </div>

        <!-- Inline search -->
        <div class="tsrch">
          <span style="color:var(--tx3);font-size:12px">🔍</span>
          <input type="text" id="js-q"
                 placeholder="Drug name, batch…"
                 value="<?= htmlspecialchars($query) ?>"
                 autocomplete="off"
                 aria-label="Search batches">
        </div>

        <span id="js-pginfo" style="font-size:11px;color:var(--tx3);white-space:nowrap">
          <?php if ($total > 0):
            $s = ($page-1)*$perPage+1; $e = min($page*$perPage,$total); ?>
            <?= $s ?>–<?= $e ?> of <?= number_format($total) ?>
          <?php endif; ?>
        </span>
      </div><!-- /.tbar -->

      <!-- Table -->
      <div id="js-table-wrap" style="overflow-x:auto">
        <table class="btbl" role="table" aria-label="Stock batch list">
          <thead>
            <tr>
              <th style="width:34px">#</th>
              <?= $sortHead('drug',   'Drug / Form',   '',       $sort, $dir) ?>
              <?= $sortHead('batch',  'Batch No',      '',       $sort, $dir) ?>
              <?= $sortHead('expiry', 'Expiry',        '',       $sort, $dir) ?>
              <?= $sortHead('qty',    'Qty Available', 'td-num', $sort, $dir) ?>
              <?= $sortHead('rate',   'Purchase Rate', 'td-num', $sort, $dir) ?>
              <?= $sortHead('mrp',    'MRP (₹)',       'td-num', $sort, $dir) ?>
              <?= $sortHead('loc',    'Location',     '',       $sort, $dir) ?>
              <th>Supplier</th>
              <th>Status</th>
              <th class="td-center">Actions</th>
            </tr>
          </thead>
          <tbody id="js-tbody">
            <?php if (empty($batches)): ?>
              <tr><td colspan="11">
                <div class="empty-state">
                  <div class="empty-state-ico">📦</div>
                  <div class="empty-state-ttl">No batches found</div>
                  <div class="empty-state-sub">
                    <?= ($query || $filter !== 'all')
                      ? 'Try adjusting your search or filter'
                      : 'No stock entries yet — add a purchase entry to begin' ?>
                  </div>
                </div>
              </td></tr>
            <?php else:
              $rowStart = ($page-1)*$perPage+1;
              foreach ($batches as $i => $b):
                $today    = date('Y-m-d');
                $expiry   = $b['dExpiryDate'];
                $daysLeft = (int) ceil((strtotime($expiry) - strtotime($today)) / 86400);
                $state    = BatchModel::stockState(
                    (float) $b['nQtyAvailable'],
                    (float) $b['nReOrderLevel'],
                    $expiry
                );
                $rowCls   = match($state) {
                    'low'         => 'row-low',
                    'near_expiry' => 'row-expiry',
                    'expired'     => 'row-expired',
                    default       => 'row-ok',
                };
                // Expiry badge
                if ($expiry < $today) {
                    $expBadge = '<span class="ebdg expired">Expired</span>';
                } elseif ($daysLeft <= 30) {
                    $expBadge = '<span class="ebdg near">'.$daysLeft.'d left</span>';
                } else {
                    $expBadge = '<span class="ebdg ok">'.htmlspecialchars($expiry).'</span>';
                }
                // Qty colour
                $qtyStyle = match($state) {
                    'expired' => 'color:var(--err);font-weight:700',
                    'low'     => 'color:var(--warn);font-weight:700',
                    default   => 'color:var(--ok);font-weight:700',
                };
                // Status badge
                $stBadge  = '<span class="ast '.BatchModel::stateBadgeClass($state).'">'.BatchModel::stateLabel($state).'</span>';
            ?>
              <tr class="<?= $rowCls ?>">
                <td><?= $rowStart + $i ?></td>
                <td>
                  <div class="dn"><?= htmlspecialchars($b['vBrandName']) ?></div>
                  <div class="ds"><?= htmlspecialchars($b['vGenericName'].' · '.$b['vDosageForm'].' · '.$b['vStrength']) ?></div>
                </td>
                <td><span class="bno"><?= htmlspecialchars($b['vBatchNo']) ?></span></td>
                <td><?= $expBadge ?></td>
                <td class="td-num">
                  <span style="<?= $qtyStyle ?>"><?= number_format((float)$b['nQtyAvailable'],0) ?></span>
                  <span style="font-size:10px;color:var(--tx3)"> units</span>
                </td>
                <td class="td-num">₹<?= number_format((float)$b['nPurchaseRate'],2) ?></td>
                <td class="td-num">₹<?= number_format((float)$b['nMrp'],2) ?></td>
                <td><?= htmlspecialchars($b['vLocation'] ?? '—') ?></td>
                <td style="font-size:12px"><?= htmlspecialchars($b['vSupplierName'] ?? '—') ?></td>
                <td><?= $stBadge ?></td>
                <td class="td-center td-nowrap">
                  <a href="<?= BASE_URL ?>/inventory/<?= (int)$b['nId'] ?>/view"
                     class="btn btns btn-xs" title="View batch">👁</a>
                  <button class="btn btns btn-xs js-adjust"
                          data-id="<?= (int)$b['nId'] ?>"
                          data-name="<?= htmlspecialchars($b['vBrandName']) ?>"
                          data-qty="<?= (float)$b['nQtyAvailable'] ?>"
                          data-drug="<?= (int)$b['nDrugId'] ?>"
                          title="Adjust stock">✏️</button>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div><!-- /overflow-x -->

      <!-- Footer — always shows row count; pagination when > perPage -->
      <?php
        $ps = max(1, ($page-1)*$perPage+1);
        $pe = min($page*$perPage, $total);
      ?>
      <div class="tfoot" id="js-pgfoot">
        <span id="js-rowcount" style="color:var(--tx3);font-size:11px">
          <?= $total > 0
              ? 'Showing '.$ps.'–'.$pe.' of '.number_format($total).' batches'
              : 'No batches found' ?>
        </span>
        <div class="pgn" id="js-pgn" role="navigation" aria-label="Pagination">
          <?php if ($total > $perPage):
            $tp  = (int) ceil($total / $perPage);
            $base = BASE_URL.'/inventory?q='.urlencode($query)
                  .'&filter='.urlencode($filter).'&days='.$nearDays
                  .'&sort='.urlencode($sort).'&dir='.urlencode($dir).'&page=';
          ?>
            <?php if ($page > 1): ?><a class="pgb" href="<?= $base.($page-1) ?>">‹</a><?php endif; ?>
            <?php for ($pg = max(1,$page-2); $pg <= min($tp,$page+2); $pg++): ?>
              <a class="pgb <?= $pg===$page?'on':'' ?>"
                 href="<?= $base.$pg ?>"
                 <?= $pg===$page?'aria-current="page"':'' ?>><?= $pg ?></a>
            <?php endfor; ?>
            <?php if ($page < $tp): ?><a class="pgb" href="<?= $base.($page+1) ?>">›</a><?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
      <div id="js-pgfoot-ajax"></div>

    </div><!-- /#stockBody -->
  </div><!-- /.mcard -->

  <!-- ═══ RIGHT PANEL ════════════════════════════════════════════════ -->
  <div class="rp">

    <!-- Quick Actions — collapsible -->
    <div class="mcard">
      <div class="rphd" id="qaHd" onclick="toggleRp('qaHd','qaBd','qaChev')">
        <span style="font-size:14px">⚡</span>
        <span class="rpttl">Quick Actions</span>
        <span class="chev open" id="qaChev">▾</span>
      </div>
      <div class="rpbd open" id="qaBd">

        <button class="inv-qb" onclick="document.getElementById('adj-ov').classList.add('open')">
          <div class="inv-qbi">✏️</div>
          <div><div class="inv-qbl">Stock Adjustment</div><div class="inv-qbs">Manual correction</div></div>
        </button>

        <button class="inv-qb" onclick="document.getElementById('xfr-ov').classList.add('open')">
          <div class="inv-qbi">🔄</div>
          <div><div class="inv-qbl">Stock Transfer</div><div class="inv-qbs">Between locations</div></div>
        </button>

        <button class="inv-qb" id="js-btn-po">
          <div class="inv-qbi">📋</div>
          <div>
            <div class="inv-qbl">Generate PO</div>
            <div class="inv-qbs"><?= $lowCount ?> drug<?= $lowCount!==1?'s':'' ?> below reorder</div>
          </div>
        </button>

        <button class="inv-qb" id="js-btn-export-rp">
          <div class="inv-qbi">📤</div>
          <div><div class="inv-qbl">Export Report</div><div class="inv-qbs">CSV / PDF</div></div>
        </button>

        <button class="inv-qb" onclick="toast('Physical Audit — Phase 2')">
          <div class="inv-qbi">📋</div>
          <div><div class="inv-qbl">Physical Audit</div><div class="inv-qbs">Phase 2 — stub</div></div>
        </button>

      </div>
    </div><!-- /quick actions -->

    <!-- Alerts — collapsible -->
    <div class="mcard">
      <div class="rphd" id="alHd" onclick="toggleRp('alHd','alBd','alChev')">
        <span style="font-size:14px">🔔</span>
        <span class="rpttl">Alerts</span>
        <?php $alertTotal = $expiredCount + $lowCount; if ($alertTotal > 0): ?>
          <span class="rpbdg" style="background:var(--errb);color:var(--err)"><?= $alertTotal ?></span>
        <?php endif; ?>
        <span class="chev open" id="alChev" style="margin-left:4px">▾</span>
      </div>
      <div class="rpbd open" id="alBd" style="padding-top:6px">

        <?php if (empty($alertBatches)): ?>
          <div class="empty-state" style="padding:16px">
            <div class="empty-state-ico">✅</div>
            <div class="empty-state-ttl">All stock healthy</div>
          </div>
        <?php else:
          foreach ($alertBatches as $a):
            $today    = date('Y-m-d');
            $daysLeft = (int) ceil((strtotime($a['dExpiryDate']) - strtotime($today)) / 86400);
            $aState   = $a['vState'];
            [$aIco, $aCls] = match($aState) {
                'expired'     => ['🚫','err'],
                'low'         => ['📉','warn'],
                'near_expiry' => ['⏰','inf'],
                default       => ['✅','inf'],
            };
            $aMeta = match($aState) {
                'expired'     => 'Expired · '.(int)$a['nQtyAvailable'].' units in stock',
                'low'         => 'Low stock · '.(int)$a['nQtyAvailable'].' units remaining',
                'near_expiry' => 'Expires '.($daysLeft > 0 ? "in {$daysLeft}d" : 'today').' · '.(int)$a['nQtyAvailable'].' units',
                default       => '',
            };
        ?>
          <div class="aitem">
            <div class="aico <?= $aCls ?>"><?= $aIco ?></div>
            <div style="flex:1;min-width:0">
              <div class="anm" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                <?= htmlspecialchars($a['vBrandName'] ?? $a['vGenericName']) ?>
              </div>
              <div class="amt"><?= htmlspecialchars($a['vGenericName']) ?> · <?= htmlspecialchars($aMeta) ?></div>
            </div>
            <a href="<?= BASE_URL ?>/inventory/<?= (int)$a['nId'] ?>/view"
               class="btn btns btn-xs" style="flex-shrink:0">👁</a>
          </div>
        <?php endforeach; endif; ?>

        <?php if ($alertTotal > 8): ?>
          <div style="padding-top:8px;border-top:1px solid var(--bdl);margin-top:4px">
            <a href="<?= BASE_URL ?>/inventory?filter=low"
               class="btn btns btn-xs btn-full">View all <?= $alertTotal ?> alerts →</a>
          </div>
        <?php endif; ?>

      </div>
    </div><!-- /alerts -->

  </div><!-- /.rp -->

</div><!-- /.mgrid -->

<!-- ── Adjustment slide-over ──────────────────────────────────────────── -->
<div class="ov" id="adj-ov" role="dialog" aria-modal="true" aria-labelledby="adj-title">
  <div class="pan">
    <div class="panhd">
      <span class="panttl" id="adj-title">✏️ Stock Adjustment</span>
      <button class="panx" onclick="document.getElementById('adj-ov').classList.remove('open')" aria-label="Close">✕</button>
    </div>
    <div class="panbd">
      <div class="infobx" id="adj-info">Select a batch from the table to adjust its stock.</div>
      <input type="hidden" id="adj-batch-id">
      <input type="hidden" id="adj-drug-id">
      <div class="fg">
        <label class="fl">Batch <span id="adj-batch-lbl" style="color:var(--ph)"></span></label>
        <input type="text" id="adj-batch-name" class="fi" readonly>
      </div>
      <div class="frow">
        <div class="fg">
          <label class="fl">Current Qty</label>
          <input type="number" id="adj-qty-before" class="fi" readonly>
        </div>
        <div class="fg">
          <label class="fl">Delta <span class="req">*</span> <span style="font-size:10px;color:var(--tx3)">(+ in / − out)</span></label>
          <input type="number" id="adj-delta" class="fi" step="0.01" placeholder="e.g. -5 or +10">
        </div>
      </div>
      <div class="fg">
        <label class="fl">Qty After (preview)</label>
        <input type="number" id="adj-qty-after" class="fi" readonly>
      </div>
      <div class="fg">
        <label class="fl">Adjustment Type <span class="req">*</span></label>
        <select id="adj-type" class="fi fsel">
          <option value="">— Select —</option>
          <option value="damage">Damage / Breakage</option>
          <option value="expired_disposal">Expired Disposal</option>
          <option value="opening_stock">Opening Stock Entry</option>
          <option value="counting_error">Counting Error</option>
          <option value="theft">Theft</option>
        </select>
      </div>
      <div class="fg">
        <label class="fl">Reason <span class="req">*</span></label>
        <textarea id="adj-reason" class="fi" rows="3" placeholder="Mandatory — describe why"></textarea>
      </div>
      <div id="adj-err"  class="errbx"  style="display:none"></div>
      <div id="adj-warn" class="warnbx" style="display:none"></div>
    </div>
    <div class="panft">
      <button class="btn btnp" id="adj-submit-btn">✅ Submit</button>
      <button class="btn btns" onclick="document.getElementById('adj-ov').classList.remove('open')">Cancel</button>
    </div>
  </div>
</div>

<!-- ── Transfer slide-over ────────────────────────────────────────────── -->
<div class="ov" id="xfr-ov" role="dialog" aria-modal="true" aria-labelledby="xfr-title">
  <div class="pan">
    <div class="panhd">
      <span class="panttl" id="xfr-title">🔄 Stock Transfer</span>
      <button class="panx" onclick="document.getElementById('xfr-ov').classList.remove('open')" aria-label="Close">✕</button>
    </div>
    <div class="panbd">
      <div class="infobx">Atomic transfer — both sides post or neither does.</div>
      <input type="hidden" id="xfr-batch-id">
      <input type="hidden" id="xfr-drug-id">
      <div class="fg">
        <label class="fl">Batch</label>
        <input type="text" id="xfr-batch-name" class="fi" readonly>
      </div>
      <div class="fg">
        <label class="fl">Available Qty</label>
        <input type="number" id="xfr-qty-avail" class="fi" readonly>
      </div>
      <div class="frow">
        <div class="fg">
          <label class="fl">From Location <span class="req">*</span></label>
          <input type="text" id="xfr-from" class="fi" placeholder="e.g. Shelf A2">
        </div>
        <div class="fg">
          <label class="fl">To Location <span class="req">*</span></label>
          <input type="text" id="xfr-to" class="fi" placeholder="e.g. Cold Room">
        </div>
      </div>
      <div class="fg">
        <label class="fl">Qty to Transfer <span class="req">*</span></label>
        <input type="number" id="xfr-qty" class="fi" step="0.01" min="0.01">
      </div>
      <div class="fg">
        <label class="fl">Notes</label>
        <textarea id="xfr-notes" class="fi" rows="2" placeholder="Optional"></textarea>
      </div>
      <div id="xfr-err" class="errbx" style="display:none"></div>
    </div>
    <div class="panft">
      <button class="btn btnp" id="xfr-submit-btn">🔄 Transfer</button>
      <button class="btn btns" onclick="document.getElementById('xfr-ov').classList.remove('open')">Cancel</button>
    </div>
  </div>
</div>

<script>
(function () {
  /* ── State ──────────────────────────────────────────────────────── */
  var state = {
    q:       <?= json_encode($query) ?>,
    filter:  <?= json_encode($filter) ?>,
    days:    <?= (int)$nearDays ?>,
    sort:    <?= json_encode($sort) ?>,
    dir:     <?= json_encode($dir) ?>,
    page:    <?= (int)$page ?>,
    perPage: <?= (int)$perPage ?>
  };
  var tbody    = document.getElementById('js-tbody');
  var countEl  = document.getElementById('js-count');
  var pgInfo   = document.querySelector('#filterTabs')
                   ? document.getElementById('js-pginfo') : null;
  var pgAjax   = document.getElementById('js-pgfoot-ajax');
  var qInput   = document.getElementById('js-q');
  var debT     = null;
  var lastReq  = 0;

  /* ── Collapsible stock body ─────────────────────────────────────── */
  window.toggleStock = function () {
    var body = document.getElementById('stockBody');
    var chev = document.getElementById('stockChev');
    var open = body.style.display !== 'none';
    body.style.display = open ? 'none' : '';
    chev.classList.toggle('open', !open);
  };

  /* ── Collapsible right panel sections ───────────────────────────── */
  window.toggleRp = function (hdId, bdId, chevId) {
    var bd   = document.getElementById(bdId);
    var chev = document.getElementById(chevId);
    var open = bd.classList.contains('open');
    bd.classList.toggle('open', !open);
    chev.classList.toggle('open', !open);
  };

  /* ── URL sync ───────────────────────────────────────────────────── */
  function syncUrl() {
    var p = new URLSearchParams();
    if (state.q)                              p.set('q',      state.q);
    if (state.filter && state.filter!=='all') p.set('filter', state.filter);
    if (state.filter==='near_expiry')         p.set('days',   String(state.days));
    if (state.sort)                           p.set('sort',   state.sort);
    if (state.sort && state.dir!=='asc')      p.set('dir',    state.dir);
    if (state.page > 1)                       p.set('page',   String(state.page));
    history.replaceState(null,'', BASE_URL+'/inventory'+(p.toString()?'?'+p:''));
  }

  /* ── Pagination builder ─────────────────────────────────────────── */
  function buildPgn(total, page, perPage) {
    if (total <= perPage) return '';
    var totalPages = Math.ceil(total / perPage);
    var s = (page-1)*perPage+1, e = Math.min(page*perPage, total);
    function href(pg) {
      var p = new URLSearchParams();
      if (state.q)     p.set('q', state.q);
      if (state.filter && state.filter!=='all') p.set('filter', state.filter);
      if (state.filter==='near_expiry') p.set('days', String(state.days));
      if (state.sort)  p.set('sort', state.sort);
      if (state.sort && state.dir!=='asc') p.set('dir', state.dir);
      p.set('page', String(pg));
      return BASE_URL+'/inventory?'+p;
    }
    var h = '<div class="tfoot"><span>Showing '+s+'–'+e+' of '+total.toLocaleString()+' batches</span>'
          + '<div class="pgn">';
    if (page > 1) h += '<a class="pgb" href="'+href(page-1)+'">‹</a>';
    for (var pg = Math.max(1,page-2); pg <= Math.min(totalPages,page+2); pg++) {
      h += '<a class="pgb'+(pg===page?' on':'')+'" href="'+href(pg)+'">'+pg+'</a>';
    }
    if (page < totalPages) h += '<a class="pgb" href="'+href(page+1)+'">›</a>';
    h += '</div></div>';
    return h;
  }

  /* ── Row renderer — DOM only, no innerHTML on user data ─────────── */
  function renderRow(row, idx) {
    var today    = new Date().toISOString().slice(0,10);
    var daysLeft = Math.ceil((new Date(row.expiryDate) - new Date(today)) / 86400000);
    var rowCls   = {ok:'row-ok',low:'row-low',near_expiry:'row-expiry',expired:'row-expired'}[row.state]||'row-ok';
    var tr = document.createElement('tr'); tr.className = rowCls;

    // #
    var tdN = document.createElement('td');
    tdN.textContent = String((state.page-1)*state.perPage+idx+1); tr.appendChild(tdN);

    // Drug
    var tdD = document.createElement('td');
    var dn = document.createElement('div'); dn.className='dn'; dn.textContent=row.brandName || row.genericName;
    var ds = document.createElement('div'); ds.className='ds';
    ds.textContent = (row.genericName ? row.genericName+' · ' : '') + row.dosageForm+(row.strength?' · '+row.strength:'');
    tdD.appendChild(dn); tdD.appendChild(ds); tr.appendChild(tdD);

    // Batch No — .bno class
    var tdB = document.createElement('td');
    var bno = document.createElement('span'); bno.className='bno'; bno.textContent=row.batchNo;
    tdB.appendChild(bno); tr.appendChild(tdB);

    // Expiry — .ebdg classes
    var tdE = document.createElement('td');
    var ebdg = document.createElement('span');
    if      (daysLeft < 0)   { ebdg.className='ebdg expired'; ebdg.textContent='Expired'; }
    else if (daysLeft <= 30) { ebdg.className='ebdg near';    ebdg.textContent=daysLeft+'d left'; }
    else                     { ebdg.className='ebdg ok';      ebdg.textContent=row.expiryDate; }
    tdE.appendChild(ebdg); tr.appendChild(tdE);

    // Qty
    var tdQ = document.createElement('td'); tdQ.className='td-num';
    var qsp = document.createElement('span');
    qsp.style.fontWeight='700';
    qsp.style.color = row.state==='expired' ? 'var(--err)' : row.state==='low' ? 'var(--warn)' : 'var(--ok)';
    qsp.textContent = Number(row.qtyAvailable).toLocaleString();
    var usp = document.createElement('span'); usp.style.cssText='font-size:10px;color:var(--tx3)';
    usp.textContent=' units';
    tdQ.appendChild(qsp); tdQ.appendChild(usp); tr.appendChild(tdQ);

    // Rate
    var tdR = document.createElement('td'); tdR.className='td-num';
    tdR.textContent='₹'+Number(row.purchaseRate).toFixed(2); tr.appendChild(tdR);

    // MRP
    var tdM = document.createElement('td'); tdM.className='td-num';
    tdM.textContent='₹'+Number(row.mrp).toFixed(2); tr.appendChild(tdM);

    // Location
    var tdLoc = document.createElement('td');
    tdLoc.textContent = row.location || '—'; tr.appendChild(tdLoc);

    // Supplier
    var tdSup = document.createElement('td');
    tdSup.style.fontSize = '12px';
    tdSup.textContent = row.supplierName || '—'; tr.appendChild(tdSup);

    // Status — .ast classes
    var STATE_CLS = {ok:'ci',low:'ip',near_expiry:'ip',expired:'cx'};
    var STATE_LBL = {ok:'Active',low:'Low Stock',near_expiry:'Near Expiry',expired:'Expired'};
    var tdS = document.createElement('td');
    var asp = document.createElement('span');
    asp.className='ast '+(STATE_CLS[row.state]||'ci');
    asp.textContent = STATE_LBL[row.state]||'Active';
    tdS.appendChild(asp); tr.appendChild(tdS);

    // Actions
    var tdA = document.createElement('td'); tdA.className='td-center td-nowrap';
    var va = document.createElement('a'); va.href=BASE_URL+'/inventory/'+row.id+'/view';
    va.className='btn btns btn-xs'; va.textContent='👁'; va.title='View batch';
    tdA.appendChild(va); tdA.appendChild(document.createTextNode(' '));
    var ab = document.createElement('button');
    ab.className='btn btns btn-xs js-adjust';
    ab.setAttribute('data-id', String(row.id));
    ab.setAttribute('data-name', row.brandName || row.genericName);
    ab.setAttribute('data-qty',  String(row.qtyAvailable));
    ab.setAttribute('data-drug', String(row.drugId));
    ab.title='Adjust stock'; ab.textContent='✏️';
    tdA.appendChild(ab); tr.appendChild(tdA);

    return tr;
  }

  function renderEmpty() {
    var tr = document.createElement('tr');
    var td = document.createElement('td'); td.colSpan=11;
    td.innerHTML='<div class="empty-state"><div class="empty-state-ico">📦</div>'
      +'<div class="empty-state-ttl">No batches found</div>'
      +'<div class="empty-state-sub">'+(state.q||state.filter!=='all'
        ?'Try adjusting your search or filter'
        :'No stock entries yet — add a purchase entry to begin')+'</div></div>';
    tr.appendChild(td); return tr;
  }

  /* ── Fetch + render ─────────────────────────────────────────────── */
  function reload() {
    var rid = ++lastReq;
    var p = new URLSearchParams();
    p.set('q',      state.q);
    p.set('filter', state.filter);
    p.set('days',   String(state.days));
    if (state.sort) { p.set('sort', state.sort); p.set('dir', state.dir); }
    p.set('page',   String(state.page));

    fetch(BASE_URL+'/inventory/list-json?'+p, { headers:{'X-Requested-With':'XMLHttpRequest'} })
      .then(function(r){ return r.json(); })
      .then(function(res){
        if (rid!==lastReq) return;
        while (tbody.firstChild) tbody.removeChild(tbody.firstChild);
        if (!res||!res.success||!res.rows.length) { tbody.appendChild(renderEmpty()); }
        else { res.rows.forEach(function(row,i){ tbody.appendChild(renderRow(row,i)); }); }
        bindAdjBtn();
        if (countEl) { countEl.textContent=Number(res.total).toLocaleString(); }
        if (pgInfo)  {
          var s=(res.page-1)*res.perPage+1, e=Math.min(res.page*res.perPage,res.total);
          pgInfo.textContent = res.total>0 ? s+'–'+e+' of '+Number(res.total).toLocaleString() : '';
        }
        if (pgAjax) pgAjax.innerHTML = buildPgn(res.total, res.page, res.perPage);
        // Sync pills
        document.querySelectorAll('#filterTabs .pill').forEach(function(p){
          var on = (p.dataset.f===state.filter);
          p.classList.toggle('on', on);
        });
        // Days wrap
        var dw = document.getElementById('js-days-wrap');
        if (dw) dw.classList.toggle('show', state.filter==='near_expiry');
        syncUrl(); updateSortIndicators();
      })
      .catch(function(){ if(rid===lastReq) toast('Network error loading stock','err'); });
  }

  function schedReload(ms){ clearTimeout(debT); debT=setTimeout(reload, ms); }

  /* ── Inputs ─────────────────────────────────────────────────────── */
  if (qInput) {
    qInput.addEventListener('input', function(){
      state.q=this.value; state.page=1; schedReload(300);
    });
    qInput.addEventListener('keydown', function(e){
      if (e.key==='Enter') { clearTimeout(debT); reload(); }
    });
  }

  /* ── Filter pills ───────────────────────────────────────────────── */
  document.querySelectorAll('#filterTabs .pill').forEach(function(pill){
    pill.addEventListener('click', function(){
      document.querySelectorAll('#filterTabs .pill').forEach(function(p){ p.classList.remove('on'); });
      this.classList.add('on');
      state.filter=this.dataset.f; state.page=1;
      var dw=document.getElementById('js-days-wrap');
      if (dw) dw.classList.toggle('show', this.dataset.f==='near_expiry');
      reload();
    });
  });

  /* ── Day chips ──────────────────────────────────────────────────── */
  document.querySelectorAll('[data-days]').forEach(function(btn){
    btn.addEventListener('click', function(){
      document.querySelectorAll('[data-days]').forEach(function(b){ b.classList.remove('on'); });
      this.classList.add('on');
      state.days=parseInt(this.dataset.days,10); state.page=1; reload();
    });
  });

  /* ── KPI cards → filter ─────────────────────────────────────────── */
  document.querySelectorAll('.kcard[data-filter]').forEach(function(card){
    card.addEventListener('click', function(){
      state.filter=this.dataset.filter; state.page=1;
      var sel=document.querySelector('#filterTabs .pill[data-f="'+state.filter+'"]');
      document.querySelectorAll('#filterTabs .pill').forEach(function(p){ p.classList.remove('on'); });
      if (sel) sel.classList.add('on');
      var dw=document.getElementById('js-days-wrap');
      if (dw) dw.classList.toggle('show', state.filter==='near_expiry');
      reload();
    });
  });

  /* ── Sort ───────────────────────────────────────────────────────── */
  function updateSortIndicators() {
    document.querySelectorAll('th.th-sort').forEach(function(th){
      var on = (th.dataset.sort===state.sort);
      th.classList.toggle('th-sort-on', on);
      var ico=th.querySelector('.th-sort-ico');
      if (ico) ico.textContent = !on ? '↕' : (state.dir==='desc'?'↓':'↑');
    });
  }
  document.querySelectorAll('th.th-sort').forEach(function(th){
    th.addEventListener('click', function(){
      if (state.sort===this.dataset.sort) { state.dir=state.dir==='asc'?'desc':'asc'; }
      else { state.sort=this.dataset.sort; state.dir='asc'; }
      state.page=1; reload();
    });
  });

  /* ── Adjustment panel ───────────────────────────────────────────── */
  var adjOv  = document.getElementById('adj-ov');
  var adjBtn = document.getElementById('adj-submit-btn');

  function openAdj(id, name, qty, drugId) {
    document.getElementById('adj-batch-id').value  = id;
    document.getElementById('adj-drug-id').value   = drugId;
    document.getElementById('adj-batch-name').value= name;
    document.getElementById('adj-qty-before').value= qty;
    document.getElementById('adj-qty-after').value = qty;
    document.getElementById('adj-delta').value     = '';
    document.getElementById('adj-type').value      = '';
    document.getElementById('adj-reason').value    = '';
    document.getElementById('adj-err').style.display  = 'none';
    document.getElementById('adj-warn').style.display = 'none';
    document.getElementById('adj-batch-lbl').textContent = '#'+id;
    adjOv.classList.add('open');
    document.getElementById('adj-delta').focus();
  }

  document.getElementById('adj-delta').addEventListener('input', function(){
    var d=parseFloat(this.value)||0, b=parseFloat(document.getElementById('adj-qty-before').value)||0;
    document.getElementById('adj-qty-after').value=Math.max(0,b+d).toFixed(2);
  });

  adjBtn.addEventListener('click', function(){
    var errEl=document.getElementById('adj-err');
    var wrnEl=document.getElementById('adj-warn');
    errEl.style.display=wrnEl.style.display='none';
    var body=new URLSearchParams({
      nBatchId:        document.getElementById('adj-batch-id').value,
      nDrugId:         document.getElementById('adj-drug-id').value,
      nQtyAdjusted:    document.getElementById('adj-delta').value,
      vAdjustmentType: document.getElementById('adj-type').value,
      vReason:         document.getElementById('adj-reason').value,
      csrf_token:      CSRF_TOKEN
    });
    adjBtn.disabled=true; adjBtn.textContent='…';
    fetch(BASE_URL+'/inventory/adjust',{method:'POST',body:body,headers:{'X-Requested-With':'XMLHttpRequest','Content-Type':'application/x-www-form-urlencoded'}})
      .then(function(r){return r.json();})
      .then(function(res){
        adjBtn.disabled=false; adjBtn.textContent='✅ Submit';
        if (!res.success){errEl.textContent=(res.errors||[]).join(' ');errEl.style.display='';return;}
        if (res.warnings&&res.warnings.length){wrnEl.textContent=res.warnings.join(' ');wrnEl.style.display='';}
        toast(res.status==='pending'?'⏳ Submitted — awaiting approval':'✅ Adjustment posted','ok');
        setTimeout(function(){adjOv.classList.remove('open');reload();},800);
      })
      .catch(function(){adjBtn.disabled=false;adjBtn.textContent='✅ Submit';errEl.textContent='Network error';errEl.style.display='';});
  });

  /* ── Transfer panel ─────────────────────────────────────────────── */
  var xfrBtn = document.getElementById('xfr-submit-btn');
  xfrBtn.addEventListener('click', function(){
    var errEl=document.getElementById('xfr-err'); errEl.style.display='none';
    var body=new URLSearchParams({
      nBatchId:        document.getElementById('xfr-batch-id').value,
      nDrugId:         document.getElementById('xfr-drug-id').value,
      vFromLocation:   document.getElementById('xfr-from').value,
      vToLocation:     document.getElementById('xfr-to').value,
      nQtyTransferred: document.getElementById('xfr-qty').value,
      vNotes:          document.getElementById('xfr-notes').value,
      csrf_token:      CSRF_TOKEN
    });
    xfrBtn.disabled=true; xfrBtn.textContent='…';
    fetch(BASE_URL+'/inventory/transfer',{method:'POST',body:body,headers:{'X-Requested-With':'XMLHttpRequest','Content-Type':'application/x-www-form-urlencoded'}})
      .then(function(r){return r.json();})
      .then(function(res){
        xfrBtn.disabled=false; xfrBtn.textContent='🔄 Transfer';
        if (!res.success){errEl.textContent=(res.errors||[]).join(' ');errEl.style.display='';return;}
        toast('✅ Transfer posted','ok');
        setTimeout(function(){document.getElementById('xfr-ov').classList.remove('open');reload();},800);
      })
      .catch(function(){xfrBtn.disabled=false;xfrBtn.textContent='🔄 Transfer';errEl.textContent='Network error';errEl.style.display='';});
  });

  /* ── Top bar buttons ────────────────────────────────────────────── */
  document.getElementById('js-btn-adjust').addEventListener('click',function(){
    toast('Select a batch row and click ✏️ to adjust','ok');
  });
  document.getElementById('js-btn-transfer').addEventListener('click',function(){
    document.getElementById('xfr-ov').classList.add('open');
  });
  document.getElementById('js-btn-export').addEventListener('click',function(){
    var p=new URLSearchParams({q:state.q,filter:state.filter,days:state.days});
    window.open(BASE_URL+'/inventory/export?'+p,'_blank');
  });
  document.getElementById('js-btn-export-rp').addEventListener('click',function(){
    document.getElementById('js-btn-export').click();
  });
  document.getElementById('js-btn-po').addEventListener('click',function(){
    toast('📋 Generating PO for low stock drugs…','ok');
    window.location.href=BASE_URL+'/purchase/orders/create?from=low_stock';
  });

  /* ── Bind row adjust buttons ────────────────────────────────────── */
  function bindAdjBtn(){
    tbody.querySelectorAll('.js-adjust').forEach(function(btn){
      btn.addEventListener('click',function(){
        openAdj(parseInt(this.dataset.id,10),this.dataset.name,
                parseFloat(this.dataset.qty),parseInt(this.dataset.drug,10));
      });
    });
  }

  /* ── Toast ──────────────────────────────────────────────────────── */
  window.toast = window.toast || function(msg){
    var el=document.getElementById('toast'); if(!el)return;
    document.getElementById('tmsg').textContent=msg;
    el.classList.add('show'); clearTimeout(window._toastT);
    window._toastT=setTimeout(function(){el.classList.remove('show');},3200);
  };

  /* ── Init ───────────────────────────────────────────────────────── */
  bindAdjBtn();
  updateSortIndicators();

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>