<?php
// app/Views/dashboard/index.php
declare(strict_types=1);
$title  = $title  ?? 'Dashboard';
$module = $module ?? 'dashboard';
ob_start();

// Helpers
function fmtCurrency(mixed $v): string { return '₹' . number_format((float)($v ?? 0), 0, '.', ','); }
function fmtNum(mixed $v): string      { return number_format((int)($v ?? 0)); }
function statusBadge(string $s): string {
    return match($s) {
        '1'      => '<span class="ast ci">Done</span>',
        'partial' => '<span class="ast ip">Partial</span>',
        'returned'=> '<span class="ast cx">Returned</span>',
        default   => '<span class="ast cd">Cancelled</span>',
    };
}
function stockBadge(string $s): string {
    return match($s) {
        'expiring'=> '<span class="stk stkout">Expiring</span>',
        'expired' => '<span class="stk stkout">Expired</span>',
        'low'     => '<span class="stk stklo">Low</span>',
        default   => '<span class="stk stkok">OK</span>',
    };
}
function expiryClass(string $date): string {
    $d = (strtotime($date) - time()) / 86400;
    if ($d < 0)   return 'style="color:var(--err);font-weight:700"';
    if ($d <= 30) return 'style="color:var(--err)"';
    if ($d <= 90) return 'style="color:var(--warn)"';
    return 'style="color:var(--ok)"';
}
// ── Inventory totals (from DashboardController via getInventoryTotals()) ─────
$invTotals       = $invTotals       ?? [];
$invLowCount     = (int)   ($invTotals['low_stock_count']   ?? 0);
$invExpiredCount = (int)   ($invTotals['expired_count']     ?? 0);
$invNearExpiry   = (int)   ($invTotals['near_expiry_count'] ?? 0);
$invExpiredVal   = (float) ($invTotals['expired_value']     ?? 0);
$invNearVal      = (float) ($invTotals['near_expiry_value'] ?? 0);
$invTotalSkus    = (int)   ($invTotals['total_skus']        ?? 0);

$hour = (int)date('G');
$greeting = $hour < 12 ? 'Good Morning' : ($hour < 17 ? 'Good Afternoon' : 'Good Evening');
$userName     = htmlspecialchars($userName ?? 'User');
$userInitials = implode('', array_map(fn($w) => strtoupper($w[0] ?? ''), array_slice(explode(' ', $userName), 0, 2)));
$clinicName   = htmlspecialchars($clinicName ?? 'Clinic Pharma');
$today = date('l, j M Y');
?>

<!-- ── DOCK items injected by main.php ───────────────────────────────
     index.php only provides $content for #cnt; shell/dock/ws = main.php
     ─────────────────────────────────────────────────────────────────── -->
<?php /* DOCK_PLACEHOLDER — kept so diff is clear; outputs nothing */ ?>
    <!-- GREETING ROW -->
    <div class="ani" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px">
      <div>
        <div style="font-family:'Instrument Sans',sans-serif;font-size:16px;font-weight:700"><?= $greeting ?>, <?= $userName ?> 👋</div>
        <div style="font-size:10.5px;color:var(--tx3)"><?= $today ?> · <?= $clinicName ?></div>
      </div>
      <!-- ERP Sync status -->
      <div id="erp-sync-indicator" style="display:flex;align-items:center;gap:6px;background:var(--sur);border:1px solid var(--bdl);border-radius:8px;padding:6px 10px;cursor:pointer" onclick="window.location.href='<?= $baseUrl ?>/erp/sync'">
        <span style="font-size:11px">🔗</span>
        <span id="erp-sync-label" style="font-size:11px;font-weight:600;color:<?= $erpSync['class'] === 'ok' ? 'var(--ok)' : 'var(--warn)' ?>">
          <?= htmlspecialchars($erpSync['label']) ?>
        </span>
      </div>
    </div>

    <!-- ALERT STRIP -->
    <div class="astrip ani">
      <div class="acard" onclick="openP('alerts')">
        <div class="acttl">⏰ Expiring Soon</div>
        <div class="acval" style="color:var(--warn)"><?= fmtNum($alertCounts['expiring_30']) ?></div>
        <div class="acsub">within 30 days</div>
      </div>
      <a class="acard" href="<?= $baseUrl ?>/inventory?filter=low" style="text-decoration:none">
        <div class="acttl">📉 Low Stock</div>
        <div class="acval" style="color:var(--err)"><?= fmtNum($invLowCount ?: $alertCounts['low_stock']) ?></div>
        <div class="acsub">below reorder level</div>
      </a>
      <div class="acard" onclick="openP('prescRx')">
        <div class="acttl">📋 Rx Pending</div>
        <div class="acval" style="color:var(--ph)"><?= fmtNum($alertCounts['rx_pending']) ?></div>
        <div class="acsub">from Mediaura ERP</div>
      </div>
      <div class="acard" onclick="PC.toast.info('🔐 Schedule H/H1/X dispensed today: <?= $alertCounts['schedule_h_today'] ?>')">
        <div class="acttl">🔐 Schedule H</div>
        <div class="acval" style="color:var(--inf)"><?= fmtNum($alertCounts['schedule_h_today']) ?></div>
        <div class="acsub">dispensed today</div>
      </div>
      <div class="acard" onclick="PC.toast.success('💬 <?= $alertCounts['wa_sent_today'] ?> refill reminders sent via WhatsApp')">
        <div class="acttl">💬 WA Reminders</div>
        <div class="acval" style="color:var(--ok)"><?= fmtNum($alertCounts['wa_sent_today']) ?></div>
        <div class="acsub">sent today</div>
      </div>
      <?php /* ── Inventory: near-expiry + expired — shown only when non-zero ── */ ?>
      <?php if ($invNearExpiry > 0): ?>
      <a class="acard" href="<?= $baseUrl ?>/inventory?filter=near_expiry" style="text-decoration:none">
        <div class="acttl">⏰ Near Expiry</div>
        <div class="acval" style="color:var(--warn)"><?= fmtNum($invNearExpiry) ?></div>
        <div class="acsub">batches expiring ≤30d</div>
      </a>
      <?php endif; ?>
      <?php if ($invExpiredCount > 0): ?>
      <a class="acard" href="<?= $baseUrl ?>/inventory?filter=expired" style="text-decoration:none">
        <div class="acttl">🚫 Expired Stock</div>
        <div class="acval" style="color:var(--err)"><?= fmtNum($invExpiredCount) ?></div>
        <div class="acsub">₹<?= number_format($invExpiredVal, 0) ?> write-off</div>
      </a>
      <?php endif; ?>
    </div>

    <!-- KPI CARDS -->
    <div class="krow ani">
      <!-- Today Sales — hidden from purchase_manager -->
      <?php if($kpis['today_sales'] !== null): ?>
      <div class="kcard" onclick="window.location.href='<?= $baseUrl ?>/billing/daily'">
        <div class="ktop"><div class="kico kb">💊</div><div class="ktrend up" id="k-sales-trend">—</div></div>
        <div class="kval" id="k-sales"><?= fmtCurrency($kpis['today_sales']) ?></div>
        <div class="klbl">Today's Sales</div>
      </div>
      <?php endif; ?>

      <div class="kcard" onclick="window.location.href='<?= $baseUrl ?>/billing/daily'">
        <div class="ktop"><div class="kico ks">🧾</div><div class="ktrend up" id="k-bills-trend">—</div></div>
        <div class="kval" id="k-bills"><?= fmtNum($kpis['today_bills']) ?></div>
        <div class="klbl">Bills Today</div>
      </div>

      <div class="kcard" onclick="window.location.href='<?= $baseUrl ?>/inventory'">
        <div class="ktop">
          <div class="kico kg">📦</div>
          <?php if($invLowCount > 0): ?>
          <div class="ktrend dn"><?= $invLowCount ?> low</div>
          <?php else: ?>
          <div class="ktrend up">OK</div>
          <?php endif; ?>
        </div>
        <div class="kval" id="k-skus"><?= fmtNum($kpis['active_skus']) ?></div>
        <div class="klbl">Active Drug SKUs</div>
      </div>

      <div class="kcard" onclick="window.location.href='<?= $baseUrl ?>/inventory/expiring'">
        <div class="ktop">
          <div class="kico ka">⏰</div>
          <div class="ktrend dn"><?= $alertCounts['expiring_30'] ?> items</div>
        </div>
        <div class="kval" id="k-expiry"><?= fmtCurrency($kpis['expiry_value']) ?></div>
        <div class="klbl">Near-Expiry Value</div>
      </div>

      <?php if($kpis['gross_profit'] !== null && $canReportFinancial): ?>
      <div class="kcard" onclick="window.location.href='<?= $baseUrl ?>/reports/sales'">
        <div class="ktop"><div class="kico ke">💰</div><div class="ktrend up" id="k-profit-trend">—</div></div>
        <div class="kval" id="k-profit"><?= fmtCurrency($kpis['gross_profit']) ?></div>
        <div class="klbl">Today's Gross Profit</div>
      </div>
      <?php endif; ?>
    </div>

    <!-- MAIN GRID -->
    <div class="mgrid ani" style="animation-delay:.1s">

      <!-- ── LEFT COLUMN ── -->
      <div style="display:flex;flex-direction:column;gap:13px;min-width:0">

        <!-- RECENT BILLS -->
        <div class="mcard">
          <div class="mchd">
            <span class="mcttl">Recent Bills</span>
            <span class="mccnt" id="bills-count"><?= $kpis['today_bills'] ?> today</span>
            <span class="mcsp"></span>
            <div class="fps" id="bills-filter">
              <div class="pill on" data-filter="all">All</div>
              <div class="pill" data-filter="walk-in">Walk-in</div>
              <div class="pill" data-filter="rx">Rx-based</div>
              <div class="pill" data-filter="return">Returns</div>
            </div>
            <a href="<?= $baseUrl ?>/billing/index" class="btn btns btn-xs" style="margin-left:6px">View All</a>
          </div>
          <div class="mcbd">
            <?php if(empty($recentBills)): ?>
            <div class="empty-state"><div class="empty-state-ico">🧾</div><div class="empty-state-ttl">No bills yet today</div><div class="empty-state-sub">Bills will appear here after dispensing</div></div>
            <?php else: ?>
            <table class="btbl" id="bills-table">
              <thead><tr>
                <th>Bill #</th>
                <th>Patient</th>
                <th>Items</th>
                <th>Amount</th>
                <th>Mode</th>
                <th>Type</th>
                <th>Status</th>
              </tr></thead>
              <tbody>
              <?php foreach($recentBills as $b): ?>
                <tr onclick="openBillDetail(<?= $b['nId'] ?>)" style="cursor:pointer"
                    data-type="<?= strtolower($b['vBillType'] ?? 'walk-in') ?>">
                  <td data-label="Bill #"><span style="font-weight:700;color:var(--ph)"><?= htmlspecialchars($b['vBillNo']) ?></span></td>
                  <td data-label="Patient">
                    <?= htmlspecialchars($b['vPatientName']) ?>
                    <?php if(!empty($b['vErpPatientId'])): ?><span style="font-size:10px;color:var(--tx3);margin-left:3px">ERP</span><?php endif; ?>
                  </td>
                  <td data-label="Items" class="td-center"><?= (int)$b['nItemCount'] ?></td>
                  <td data-label="Amount" class="td-num"><?= fmtCurrency($b['nGrandTotal']) ?></td>
                  <td data-label="Mode"><span class="ast sc"><?= htmlspecialchars($b['vPaymentMode'] ?? '—') ?></span></td>
                  <td data-label="Type"><span class="ast ph2"><?= htmlspecialchars($b['vBillType'] ?? 'Walk-in') ?></span></td>
                  <td data-label="Status"><?= statusBadge((string)$b['nStatus']) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
            <?php endif; ?>
          </div>
        </div>

        <!-- DRUG STOCK STATUS — connected to PM-04 Inventory module -->
        <div class="mcard">
          <div class="mchd">
            <span class="mcttl">Drug Stock Status</span>
            <span class="mccnt" id="inv-widget-count"><?= fmtNum($invTotalSkus ?: $kpis['active_skus']) ?> SKUs</span>
            <span class="mcsp"></span>
            <div class="fps" id="stock-filter">
              <div class="pill on"  data-f="low">📉 Low Stock<?php if($invLowCount>0): ?> <span style="background:var(--warnb);color:var(--warn);border-radius:3px;padding:0 4px;font-size:9px"><?= $invLowCount ?></span><?php endif; ?></div>
              <div class="pill"     data-f="near_expiry">⏰ Near Expiry<?php if($invNearExpiry>0): ?> <span style="background:var(--warnb);color:var(--warn);border-radius:3px;padding:0 4px;font-size:9px"><?= $invNearExpiry ?></span><?php endif; ?></div>
              <div class="pill"     data-f="expired">🚫 Expired<?php if($invExpiredCount>0): ?> <span style="background:var(--errb);color:var(--err);border-radius:3px;padding:0 4px;font-size:9px"><?= $invExpiredCount ?></span><?php endif; ?></div>
              <div class="pill"     data-f="all">All</div>
            </div>
            <a href="<?= $baseUrl ?>/inventory" class="btn btns btn-xs" style="margin-left:6px">View All Stock →</a>
          </div>
          <div class="mcbd" id="inv-widget-body" style="overflow-x:auto;max-height:320px;overflow-y:auto">
            <?php if(empty($stockAlerts)): ?>
            <div class="empty-state"><div class="empty-state-ico">📦</div><div class="empty-state-ttl">Stock data loading</div></div>
            <?php else: ?>
            <table class="btbl" id="stock-table">
              <thead><tr>
                <th>Drug</th>
                <th>Batch</th>
                <th>Expiry</th>
                <th class="td-num">Stock</th>
                <th class="td-num">MRP</th>
                <th>Status</th>
                <th class="td-center">Actions</th>
              </tr></thead>
              <tbody id="inv-widget-tbody">
              <?php foreach($stockAlerts as $b): ?>
                <tr data-status="<?= $b['vStockStatus'] ?>">
                  <td data-label="Drug">
                    <div class="dn"><?= htmlspecialchars($b['vGenericName']) ?></div>
                    <div class="ds"><?= htmlspecialchars($b['vDosageForm']) ?> · <?= htmlspecialchars($b['vStrength']) ?></div>
                  </td>
                  <td data-label="Batch" class="td-nowrap">
                    <code style="font-size:11px;background:var(--sur2);border:1px solid var(--bdl);padding:2px 6px;border-radius:5px"><?= htmlspecialchars($b['vBatchNo']) ?></code>
                  </td>
                  <td data-label="Expiry" class="td-nowrap" <?= expiryClass($b['dExpiryDate']) ?>><?= date('M Y', strtotime($b['dExpiryDate'])) ?></td>
                  <td data-label="Stock" class="td-num"><?= fmtNum((int)$b['nQtyAvailable']) ?></td>
                  <td data-label="MRP" class="td-num"><?= fmtCurrency($b['nMrp']) ?></td>
                  <td data-label="Status"><?= stockBadge($b['vStockStatus']) ?></td>
                  <td data-label="Actions" class="td-center td-nowrap">
                    <a href="<?= $baseUrl ?>/inventory/<?= (int)$b['nId'] ?>/view"
                       class="btn btns btn-xs" title="View batch detail" aria-label="View">👁</a>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
            <?php endif; ?>
          </div>
          <div class="pg-foot" style="justify-content:space-between">
            <span class="pg-info" id="inv-widget-pginfo"></span>
            <div style="display:flex;gap:6px">
              <a href="<?= $baseUrl ?>/inventory?filter=low"     class="btn btns btn-xs">📉 Low Stock</a>
              <a href="<?= $baseUrl ?>/inventory?filter=expired" class="btn btns btn-xs">🚫 Expired</a>
              <a href="<?= $baseUrl ?>/inventory"                class="btn btnp btn-xs">📦 All Batches</a>
            </div>
          </div>
        </div>
      </div><!-- /left col -->

      <!-- ── RIGHT PANEL ── -->
      <div class="rp">

        <?php if($canBillingCreate): ?>
        <button class="fab" onclick="openP('pos')">
          <div class="fabico">🛒</div>
          <div>
            <div style="font-family:'Instrument Sans',sans-serif;font-size:13px;font-weight:700">New Bill / POS</div>
            <div style="font-size:10px;opacity:.75">Walk-in or Rx billing</div>
          </div>
        </button>
        <?php endif; ?>

        <div class="qg">
          <div class="qb" onclick="openP('prescRx')"><div class="qbi">📋</div><div class="qbl">Rx Queue</div></div>
          <?php if($canPurchaseCreate): ?>
          <div class="qb" onclick="openP('purchase')"><div class="qbi">🚚</div><div class="qbl">Purchase</div></div>
          <?php endif; ?>
		  <?php if($canSupplierView): ?>
			<div class="qb" onclick="window.location.href='<?= $baseUrl ?>/supplier'"><div class="qbi">🏭</div><div class="qbl">Suppliers</div></div>
			<?php endif; ?>
          <?php if($canDrugView): ?>
          <div class="qb" onclick="openP('drugMaster')"><div class="qbi">💊</div><div class="qbl">Drug Master</div></div>
          <?php endif; ?>
          <div class="qb" onclick="openP('alerts')"><div class="qbi">⚠️</div><div class="qbl">Alerts</div></div>
          <?php if($canReportView): ?>
          <div class="qb" onclick="window.location.href='<?= $baseUrl ?>/reports/dashboard'"><div class="qbi">📈</div><div class="qbl">Reports</div></div>
          <?php endif; ?>
          <div class="qb" onclick="PC.ajax.post(PC.ajax.url('wa/sendReminders'),{}).then(r=>PC.toast.success('💬 Refill reminders sent'))">
            <div class="qbi">💬</div><div class="qbl">WA Remind</div>
          </div>
        </div>

        <!-- LIVE ACTIVITY FEED -->
        <div class="mcard actcard">
          <div class="mchd">
            <span class="mcttl">Live Activity</span>
            <span class="mcsp"></span>
            <button class="btn btns btn-xs" onclick="refreshActivity()">↻</button>
          </div>
          <div class="mcbd">
            <ul class="actlist" id="activity-feed">
            <?php if(empty($activityFeed)): ?>
              <li style="text-align:center;padding:20px;font-size:12px;color:var(--tx3)">No recent activity</li>
            <?php else: ?>
              <?php foreach($activityFeed as $a): ?>
              <li class="actrow" data-entity-type="<?= htmlspecialchars($a['vEntityType'] ?? '') ?>" data-entity-id="<?= (int)($a['nEntityId'] ?? 0) ?>">
                <div class="dott <?= $a['dot_class'] ?>"></div>
                <div>
                  <div style="font-size:11px"><?= htmlspecialchars($a['vDescription']) ?></div>
                  <div class="actt"><?= htmlspecialchars($a['time_ago']) ?></div>
                </div>
              </li>
              <?php endforeach; ?>
            <?php endif; ?>
            </ul>
          </div>
        </div>
      </div><!-- /right panel -->

    </div><!-- /.mgrid -->


<!-- ═══════════════════════════════════════════════════════════
     SIDE PANELS
     ═══════════════════════════════════════════════════════════ -->

<!-- POS BILLING PANEL -->
<div class="ov" id="ov-pos">
  <div class="pan" style="width:480px">
    <div class="panhd"><span style="font-size:17px">🛒</span><span class="panttl">POS / New Bill</span><div class="panx" onclick="closeP()">✕</div></div>
    <div class="panbd">
      <div class="infobx">💡 Rx-linked: Search patient to auto-load prescription from ERP</div>
      <div class="fg"><label class="fl">Patient / Phone</label><input class="fi" id="pos-patient" placeholder="Name, phone or patient ID..." oninput="debounce(posPatientSearch,400)()"/></div>
      <div class="fg"><label class="fl">Prescription (from ERP)</label>
        <select class="fi fsel" id="pos-rx">
          <option value="">-- Walk-in (no Rx) --</option>
        </select>
      </div>
      <div class="sectlbl">Add Medicines</div>
      <div class="fg" style="position:relative">
        <label class="fl">Search Drug / Barcode</label>
        <input class="fi" id="pos-drug-search" placeholder="Type drug name or scan barcode..." oninput="debounce(posDrugSearch,300)()"/>
        <div id="pos-drug-results" style="display:none;position:absolute;z-index:10;left:0;right:0;top:100%;background:var(--sur);border:1px solid var(--bdl);border-radius:0 0 8px 8px;box-shadow:0 4px 12px rgba(24,36,58,.1);max-height:180px;overflow-y:auto"></div>
      </div>
      <div style="background:var(--sur2);border-radius:9px;border:1px solid var(--bdl);overflow:hidden;margin-bottom:11px">
        <table class="btbl">
          <thead><tr><th>Drug</th><th>Batch</th><th>Qty</th><th>Rate</th><th>Total</th><th></th></tr></thead>
          <tbody id="pos-cart">
            <tr id="pos-empty-cart"><td colspan="6" style="text-align:center;padding:16px;color:var(--tx3);font-size:12px">No items added yet</td></tr>
          </tbody>
        </table>
      </div>
      <div class="frow">
        <div class="fg"><label class="fl">Discount (%)</label><input class="fi" id="pos-discount" type="number" value="0" min="0" max="100" oninput="calcTotal()"/></div>
        <div class="fg"><label class="fl">Payment Mode</label><select class="fi fsel" id="pos-payment"><option>Cash</option><option>UPI</option><option>Card</option><option>Credit</option></select></div>
      </div>
      <div style="background:var(--sur2);border-radius:9px;border:1px solid var(--bdl);padding:10px 14px">
        <div class="dtrow"><span class="dtlbl">Subtotal</span><span class="dtval" id="pos-subtotal">₹0.00</span></div>
        <div class="dtrow"><span class="dtlbl">GST</span><span class="dtval" id="pos-gst">₹0.00</span></div>
        <div class="dtrow"><span class="dtlbl">Discount</span><span class="dtval" id="pos-disc-val">₹0.00</span></div>
        <div class="dtrow" style="font-size:14px"><span class="dtlbl" style="font-weight:700">Total</span><span class="dtval" id="pos-total" style="color:var(--ph);font-size:16px">₹0.00</span></div>
      </div>
    </div>
    <div class="panft">
      <button class="btn btns" onclick="closeP()">Cancel</button>
      <button class="btn btns" onclick="saveDraft()">Save Draft</button>
      <?php if($canBillingCreate): ?>
      <button class="btn btnp btnw" onclick="generateBill()">✓ Generate Bill</button>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- RX QUEUE PANEL -->
<div class="ov" id="ov-prescRx">
  <div class="pan">
    <div class="panhd"><span style="font-size:17px">📋</span><span class="panttl">Rx Queue — From ERP</span><div class="panx" onclick="closeP()">✕</div></div>
    <div class="panbd">
      <div class="infobx">🔗 Prescriptions pushed from Mediaura ERP doctors in real-time</div>
      <div id="rx-queue-list" style="display:flex;flex-direction:column;gap:9px">
        <div style="text-align:center;padding:20px;color:var(--tx3);font-size:12px">Loading Rx queue...</div>
      </div>
    </div>
  </div>
</div>

<!-- PURCHASE ENTRY PANEL -->
<div class="ov" id="ov-purchase">
  <div class="pan">
    <div class="panhd"><span style="font-size:17px">🚚</span><span class="panttl">New Purchase Entry</span><div class="panx" onclick="closeP()">✕</div></div>
    <div class="panbd">
      <div class="fg"><label class="fl">Supplier *</label><select class="fi fsel" id="pur-supplier"><option value="">Select supplier...</option></select></div>
      <div class="frow">
        <div class="fg"><label class="fl">Invoice No. *</label><input class="fi" id="pur-invno" placeholder="INV-..."/></div>
        <div class="fg"><label class="fl">Invoice Date *</label><input class="fi" id="pur-invdate" type="date" value="<?= date('Y-m-d') ?>"/></div>
      </div>
      <div class="sectlbl">Add Drug Batches</div>
      <div class="fg"><label class="fl">Drug *</label><input class="fi" id="pur-drug" placeholder="Search drug name..."/></div>
      <div class="frow">
        <div class="fg"><label class="fl">Batch No. *</label><input class="fi" id="pur-batch" placeholder="B2XXXX"/></div>
        <div class="fg"><label class="fl">Expiry *</label><input class="fi" id="pur-expiry" type="month"/></div>
      </div>
      <div class="frow">
        <div class="fg"><label class="fl">Qty (strips) *</label><input class="fi" id="pur-qty" type="number" min="1" oninput="calcPurchaseTotal()"/></div>
        <div class="fg"><label class="fl">Purchase Rate *</label><input class="fi" id="pur-rate" type="number" step="0.01" oninput="calcPurchaseTotal()"/></div>
      </div>
      <div class="frow">
        <div class="fg"><label class="fl">MRP *</label><input class="fi" id="pur-mrp" type="number" step="0.01"/></div>
        <div class="fg"><label class="fl">GST %</label><select class="fi fsel" id="pur-gst" onchange="calcPurchaseTotal()"><option value="0">0%</option><option value="5" selected>5%</option><option value="12">12%</option><option value="18">18%</option></select></div>
      </div>
      <button class="btn btns btn-full" style="margin-bottom:11px" onclick="addPurchaseBatch()">+ Add Another Batch</button>
      <div id="pur-batches-list" style="display:none;margin-bottom:11px"></div>
      <div style="background:var(--sur2);border-radius:9px;border:1px solid var(--bdl);padding:10px 14px">
        <div class="dtrow"><span class="dtlbl">Total Items</span><span class="dtval" id="pur-items-count">1 drug, 1 batch</span></div>
        <div class="dtrow"><span class="dtlbl">Net Amount</span><span class="dtval" id="pur-net">₹0.00</span></div>
        <div class="dtrow"><span class="dtlbl">GST</span><span class="dtval" id="pur-gst-val">₹0.00</span></div>
        <div class="dtrow"><span class="dtlbl" style="font-weight:700">Grand Total</span><span class="dtval" id="pur-grand" style="color:var(--ph)">₹0.00</span></div>
      </div>
    </div>
    <div class="panft">
      <button class="btn btns" onclick="closeP()">Cancel</button>
      <?php if($canPurchaseCreate): ?>
      <button class="btn btnok btnw" onclick="savePurchase()">Save Purchase &amp; Update Stock</button>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- DRUG MASTER QUICK-ADD PANEL -->
<div class="ov" id="ov-drugMaster">
  <div class="pan">
    <div class="panhd"><span style="font-size:17px">💊</span><span class="panttl">Add Drug to Master</span><div class="panx" onclick="closeP()">✕</div></div>
    <div class="panbd">
      <div class="infobx">Quick-add for common drugs. <a href="<?= $baseUrl ?>/drug/create" style="color:var(--ph);font-weight:600">Full Form →</a></div>
      <div class="fg"><label class="fl">Brand Name *</label><input class="fi" id="dm-brand" placeholder="e.g., Augmentin"/></div>
      <div class="fg"><label class="fl">Generic Name *</label><input class="fi" id="dm-generic" placeholder="e.g., Amoxicillin + Clavulanic Acid"/></div>
      <div class="frow">
        <div class="fg"><label class="fl">Form *</label><select class="fi fsel" id="dm-form"><option>Tablet</option><option>Capsule</option><option>Syrup</option><option>Injection</option><option>Ointment</option><option>Drop</option></select></div>
        <div class="fg"><label class="fl">Strength *</label><input class="fi" id="dm-strength" placeholder="e.g., 625mg"/></div>
      </div>
      <div class="frow">
        <div class="fg"><label class="fl">Pack Size</label><input class="fi" id="dm-pack" placeholder="10 tabs/strip"/></div>
        <div class="fg"><label class="fl">HSN Code *</label><input class="fi" id="dm-hsn" placeholder="30049099" maxlength="8"/></div>
      </div>
      <div class="frow">
        <div class="fg"><label class="fl">GST %</label><select class="fi fsel" id="dm-gst"><option value="0">0%</option><option value="5" selected>5%</option><option value="12">12%</option><option value="18">18%</option></select></div>
        <div class="fg"><label class="fl">Schedule</label><select class="fi fsel" id="dm-schedule"><option value="">None (OTC)</option><option value="H">Schedule H</option><option value="H1">Schedule H1</option><option value="X">Schedule X</option></select></div>
      </div>
      <div class="fg"><label class="fl">Manufacturer</label><input class="fi" id="dm-mfr" placeholder="e.g., Cipla Ltd."/></div>
      <div class="fg"><label class="fl">Reorder Level (strips)</label><input class="fi" id="dm-reorder" type="number" placeholder="e.g., 10"/></div>
      <div id="dm-licence-row" class="fg" style="display:none">
        <label class="fl">Drug Licence No. * <small style="color:var(--err)">(Required for H1/X)</small></label>
        <input class="fi" id="dm-licence" placeholder="DL-..."/>
      </div>
      <div class="fg"><label class="fl">MRP (per unit) *</label><input class="fi" id="dm-mrp" type="number" step="0.01" placeholder="e.g., 12.50"/></div>
    </div>
    <div class="panft">
      <button class="btn btns" onclick="closeP()">Cancel</button>
      <?php if($canDrugCreate): ?>
      <button class="btn btnp btnw" onclick="saveDrug()">Save Drug</button>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ALERTS PANEL -->
<div class="ov" id="ov-alerts">
  <div class="pan">
    <div class="panhd"><span style="font-size:17px">⚠️</span><span class="panttl">Alerts &amp; Notifications</span><div class="panx" onclick="closeP()">✕</div></div>
    <div class="panbd">
      <!-- Expiry alerts -->
      <div class="sectlbl">Expiring Soon (≤30 days)</div>
      <div id="alerts-expiry" style="display:flex;flex-direction:column;gap:5px;margin-bottom:14px">
        <div style="text-align:center;padding:12px;color:var(--tx3);font-size:12px">Loading...</div>
      </div>
      <!-- Low stock alerts -->
      <div class="sectlbl">Low Stock</div>
      <div id="alerts-stock" style="display:flex;flex-direction:column;gap:5px;margin-bottom:14px">
        <div style="text-align:center;padding:12px;color:var(--tx3);font-size:12px">Loading...</div>
      </div>
      <!-- Compliance -->
      <div class="sectlbl">Schedule H / Compliance Today</div>
      <div id="alerts-compliance" style="display:flex;flex-direction:column;gap:5px">
        <?php if($alertCounts['schedule_h_today'] > 0): ?>
        <div class="infobx" style="margin:0">🔐 <?= $alertCounts['schedule_h_today'] ?> Schedule H/H1/X bill(s) dispensed today — all logged</div>
        <?php else: ?>
        <div style="text-align:center;padding:10px;font-size:12px;color:var(--tx3)">No schedule drug dispensing today</div>
        <?php endif; ?>
      </div>
    </div>
    <div class="panft">
      <button class="btn btns" onclick="closeP()">Close</button>
      <?php if($canPurchaseCreate): ?>
      <button class="btn btnp" onclick="closeP();autoPO()">Auto Raise PO</button>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- BILL DETAIL PANEL -->
<div class="ov" id="ov-billDetail">
  <div class="pan" style="width:420px">
    <div class="panhd"><span style="font-size:17px">🧾</span><span class="panttl" id="bill-detail-title">Bill Detail</span><div class="panx" onclick="closeP()">✕</div></div>
    <div class="panbd" id="bill-detail-body">
      <div style="text-align:center;padding:30px;color:var(--tx3);font-size:12px">Loading...</div>
    </div>
    <div class="panft" id="bill-detail-footer">
      <button class="btn btns" onclick="closeP()">Close</button>
      <button class="btn btns" onclick="printBill()">🖨️ Print</button>
      <button class="btn btns" onclick="waBill()">📤 WhatsApp</button>
      <button class="btn btnp" onclick="initReturn()">↩️ Return</button>
    </div>
  </div>
</div>

<div id="toast"><span id="tmsg"></span></div>


<!-- ═══════════════════════════════════════════════════════════
     INLINE JS — Dashboard
     ═══════════════════════════════════════════════════════════ -->
<script>
// ── Dock engine ───────────────────────────────────────────────────────
const D = (function(){
  const dock=document.getElementById('dock'),da=document.getElementById('da'),
        db=document.getElementById('db'),ws=document.getElementById('ws'),
        cnt=document.getElementById('cnt'),dh=document.getElementById('dh'),
        sep1=document.getElementById('asep1'),sep2=document.getElementById('asep2');
  const DA=48, DBW=210;
  let pos='left', navOpen=true, dragging=false, ox=0, oy=0, fx=0, fy=60;

  // Persist dock position
  const savedPos = localStorage.getItem('pc_dock_pos') || 'left';
  const savedNav = localStorage.getItem('pc_nav_open') !== 'false';

  function toggleNav(){ navOpen=!navOpen; localStorage.setItem('pc_nav_open',navOpen); render(); }
  function snap(p){
    pos=p; localStorage.setItem('pc_dock_pos',p);
    ['l','t','b','r','f'].forEach(k=>{const el=document.getElementById('pb-'+k);if(el)el.classList.remove('on')});
    const m={left:'l',top:'t',bottom:'b',right:'r',float:'f'};
    const btn=document.getElementById('pb-'+m[p]); if(btn)btn.classList.add('on');
    render();
  }
  function render(){
    const wsW=ws.clientWidth, wsH=ws.clientHeight;
    const isH=(pos==='top'||pos==='bottom');
    if(isH){
      Object.assign(da.style,{flexDirection:'row',alignItems:'center',width:'100%',height:DA+'px',padding:'0 8px',gap:'2px'});
      sep1.style.cssText='width:1px;height:26px;background:rgba(255,255,255,.12);margin:0 4px;flex-shrink:0';
      sep2.style.cssText='width:1px;height:26px;background:rgba(255,255,255,.12);margin:0 4px;flex-shrink:0';
    } else {
      Object.assign(da.style,{flexDirection:'column',alignItems:'center',width:DA+'px',height:'100%',padding:'8px 0',gap:'2px'});
      sep1.style.cssText='width:28px;height:1px;background:rgba(255,255,255,.12);margin:3px 0;flex-shrink:0';
      sep2.style.cssText='width:28px;height:1px;background:rgba(255,255,255,.12);margin:3px 0;flex-shrink:0';
    }
    document.querySelectorAll('#da .ai,#da .auav').forEach(el=>{el.style.width='36px';el.style.height='36px'});
    dh.style.cssText='width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;cursor:grab;background:linear-gradient(135deg,#7C3AED,#4A7EC4);color:#fff;font-weight:800;font-size:13px;margin:'+(isH?'0 6px 0 2px':'0 0 8px 0');
    if(!navOpen){ db.style.display='none'; } else {
      db.style.display='flex';
      Object.assign(db.style,{flexDirection:'column',width:DBW+'px',height:'100%',borderLeft:'1px solid var(--bdl)',overflow:'hidden'});
    }
    dock.style.cssText='position:absolute;z-index:100;display:flex;box-shadow:0 6px 28px rgba(24,36,58,.2);overflow:hidden;border-radius:14px;';
    if(pos==='left')  {dock.style.flexDirection='row';dock.style.top='0';dock.style.left='0';dock.style.bottom='0';dock.style.width='auto';dock.style.height='100%';dock.style.borderRadius='0 14px 14px 0';setTips('tt-r')}
    else if(pos==='right') {dock.style.flexDirection='row-reverse';dock.style.top='0';dock.style.right='0';dock.style.bottom='0';dock.style.width='auto';dock.style.height='100%';dock.style.borderRadius='14px 0 0 14px';setTips('tt-l')}
    else if(pos==='top')   {dock.style.flexDirection='column';dock.style.top='0';dock.style.left='0';dock.style.right='0';dock.style.width='100%';dock.style.height='auto';dock.style.borderRadius='0 0 14px 14px';setTips('tt-d')}
    else if(pos==='bottom'){dock.style.flexDirection='column-reverse';dock.style.bottom='0';dock.style.left='0';dock.style.right='0';dock.style.width='100%';dock.style.height='auto';dock.style.borderRadius='14px 14px 0 0';setTips('tt-u')}
    else {dock.style.flexDirection='row';dock.style.left=fx+'px';dock.style.top=fy+'px';dock.style.right='auto';dock.style.bottom='auto';dock.style.width='auto';dock.style.height='auto';dock.style.maxHeight=(wsH-20)+'px';dock.style.borderRadius='14px';setTips('tt-r')}
    cnt.style.marginLeft='0';cnt.style.marginRight='0';cnt.style.marginTop='0';cnt.style.marginBottom='0';
    requestAnimationFrame(()=>{
      if(pos==='float')return;
      const r=dock.getBoundingClientRect(),w=ws.getBoundingClientRect();
      if(pos==='left')   cnt.style.marginLeft  =(r.right-w.left+4)+'px';
      if(pos==='right')  cnt.style.marginRight =(w.right-r.left+4)+'px';
      if(pos==='top')    cnt.style.marginTop   =(r.bottom-w.top+4)+'px';
      if(pos==='bottom') cnt.style.marginBottom=(w.bottom-r.top+4)+'px';
    });
  }
  function setTips(cls){ document.querySelectorAll('#da .tt').forEach(t=>{ t.className='tt '+cls; }); }

  // Drag to float
  dh.addEventListener('mousedown',e=>{
    e.preventDefault(); e.stopPropagation(); dragging=true;
    if(pos!=='float'){ const r=dock.getBoundingClientRect(),wr=ws.getBoundingClientRect(); fx=r.left-wr.left; fy=r.top-wr.top; snap('float'); }
    const r=dock.getBoundingClientRect(); ox=e.clientX-r.left; oy=e.clientY-r.top;
    dock.style.transition='none'; document.body.style.cursor='grabbing'; document.body.style.userSelect='none';
    ['sg-l','sg-r','sg-t','sg-b'].forEach(id=>document.getElementById(id).classList.add('show'));
  });
  document.addEventListener('mousemove',e=>{
    if(!dragging)return;
    const wr=ws.getBoundingClientRect();
    fx=e.clientX-wr.left-ox; fy=e.clientY-wr.top-oy;
    fx=Math.max(0,Math.min(fx,wr.width-dock.offsetWidth));
    fy=Math.max(0,Math.min(fy,wr.height-dock.offsetHeight));
    dock.style.left=fx+'px'; dock.style.top=fy+'px';
    const cx=e.clientX-wr.left, cy=e.clientY-wr.top, edge=getEdge(cx,cy,wr.width,wr.height);
    ['sg-l','sg-r','sg-t','sg-b'].forEach(id=>{
      const el=document.getElementById(id), k=id.replace('sg-',''), m={l:'left',r:'right',t:'top',b:'bottom'};
      el.classList.toggle('show', m[k]===edge);
    });
  });
  document.addEventListener('mouseup',e=>{
    if(!dragging)return;
    dragging=false; document.body.style.cursor=''; document.body.style.userSelect='';
    ['sg-l','sg-r','sg-t','sg-b'].forEach(id=>document.getElementById(id).classList.remove('show'));
    dock.style.transition='';
    const wr=ws.getBoundingClientRect(), cx=e.clientX-wr.left, cy=e.clientY-wr.top, edge=getEdge(cx,cy,wr.width,wr.height);
    if(edge){ snap(edge); PC.toast.success('📌 Docked to '+edge); }
  });
  function getEdge(cx,cy,w,h){ const t=72; if(cx<t)return'left'; if(cx>w-t)return'right'; if(cy<t)return'top'; if(cy>h-t)return'bottom'; return null; }
  window.addEventListener('resize',()=>{ if(pos!=='float')render(); });

  navOpen = savedNav;
  snap(savedPos);

  return { snap, toggleNav };
})();

// ── Panel management ──────────────────────────────────────────────────
function openP(id){
  closeP();
  const el=document.getElementById('ov-'+id);
  if(el) setTimeout(()=>{ el.classList.add('open'); onPanelOpen(id); },10);
}
function closeP(){ document.querySelectorAll('.ov').forEach(o=>o.classList.remove('open')); }
document.querySelectorAll('.ov').forEach(el=>el.addEventListener('click',e=>{ if(e.target===el)closeP(); }));
document.addEventListener('keydown',e=>{ if(e.key==='Escape')closeP(); });

function onPanelOpen(id){
  if(id==='alerts')    loadAlerts();
  if(id==='prescRx')   loadRxQueue();
  if(id==='purchase')  loadSuppliers();
}

// ── Toast (PC.toast adapter) ──────────────────────────────────────────
let _tt;
function _toast(msg, type='info'){
  clearTimeout(_tt);
  const el=document.getElementById('toast');
  document.getElementById('tmsg').textContent=msg;
  el.style.background = type==='success'?'var(--ok)':type==='error'?'var(--err)':type==='warning'?'var(--warn)':'var(--tx)';
  el.classList.add('show');
  _tt=setTimeout(()=>el.classList.remove('show'),3500);
}
// Polyfill PC.toast if app.js not yet loaded
if(typeof PC === 'undefined') {
  window.PC = {
    toast: { success: m=>_toast(m,'success'), error: m=>_toast(m,'error'), warning: m=>_toast(m,'warning'), info: m=>_toast(m,'info') },
    ajax: {
      url: p => BASE_URL+'/'+p,
      get: (url,d={})=>fetch(url,{headers:{'X-Requested-With':'XMLHttpRequest'}}).then(r=>r.json()),
      post: (url,d={})=>fetch(url,{method:'POST',headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':document.querySelector('meta[name=csrf-token]')?.content||''},body:JSON.stringify(d)}).then(r=>r.json()),
    },
    loading:{ show:()=>{}, hide:()=>{} },
    confirm:{ show:(msg,cb)=>{ if(confirm(msg))cb(); } }
  };
}

// ── Pill filter ───────────────────────────────────────────────────────
document.querySelectorAll('.fps').forEach(g=>{
  g.querySelectorAll('.pill').forEach(p=>{
    p.addEventListener('click',()=>{
      g.querySelectorAll('.pill').forEach(x=>x.classList.remove('on'));
      p.classList.add('on');
      filterTable(g.id, p.dataset.filter);
    });
  });
});
function filterTable(filterId, val){
  if(filterId==='bills-filter'){
    document.querySelectorAll('#bills-table tbody tr').forEach(r=>{
      const t=(r.dataset.type||'').toLowerCase();
      r.style.display = val==='all'||t===val ? '' : 'none';
    });
  }
  if(filterId==='stock-filter'){
    document.querySelectorAll('#stock-table tbody tr').forEach(r=>{
      const s=r.dataset.status||'';
      r.style.display = val==='all'||s===val ? '' : 'none';
    });
  }
}

// ── Nav active ────────────────────────────────────────────────────────
function navActive(el){ document.querySelectorAll('.ni').forEach(x=>x.classList.remove('on')); el.classList.add('on'); }

// ── Debounce ──────────────────────────────────────────────────────────
function debounce(fn, ms){ let t; return ()=>{ clearTimeout(t); t=setTimeout(fn,ms); }; }

// ── POS Cart ──────────────────────────────────────────────────────────
const posCart = [];

function posDrugSearch(){
  const q = document.getElementById('pos-drug-search').value.trim();
  if(q.length < 2) return;
  PC.ajax.get(PC.ajax.url('drug/searchJson'), {q}).then(r=>{
    const box = document.getElementById('pos-drug-results');
    if(!r.success||!r.data.length){ box.style.display='none'; return; }
    box.innerHTML = r.data.map(d=>`<div style="padding:8px 12px;cursor:pointer;font-size:12px;border-bottom:1px solid var(--bdl)" onclick="addToCart(${JSON.stringify(d).replace(/"/g,'&quot;')})">${d.vBrandName} <span style="color:var(--tx3)">${d.vGenericName} · ${d.vDosageForm} ${d.vStrength}</span> <span class="stk ${d.nQtyAvailable>10?'stkok':'stklo'}">${d.nQtyAvailable}</span></div>`).join('');
    box.style.display='block';
  });
}

function addToCart(drug){
  document.getElementById('pos-drug-results').style.display='none';
  document.getElementById('pos-drug-search').value='';
  posCart.push({...drug, qty:1, total: drug.nSellingPrice});
  renderCart();
}

function renderCart(){
  const tbody = document.getElementById('pos-cart');
  if(!posCart.length){ tbody.innerHTML='<tr id="pos-empty-cart"><td colspan="6" style="text-align:center;padding:16px;color:var(--tx3);font-size:12px">No items added yet</td></tr>'; calcTotal(); return; }
  tbody.innerHTML = posCart.map((i,idx)=>`
    <tr>
      <td>${i.vBrandName}</td>
      <td>${i.vBatchNo||'—'}</td>
      <td><input type="number" class="fi" value="${i.qty}" min="1" max="${i.nQtyAvailable}" style="width:52px;padding:3px 6px;font-size:11px" onchange="setQty(${idx},this.value)"/></td>
      <td>₹${parseFloat(i.nSellingPrice).toFixed(2)}</td>
      <td>₹${(i.qty*i.nSellingPrice).toFixed(2)}</td>
      <td><span style="cursor:pointer;color:var(--err);font-size:14px" onclick="removeItem(${idx})">✕</span></td>
    </tr>`).join('');
  calcTotal();
}

function setQty(idx, val){ posCart[idx].qty = Math.max(1, parseInt(val)||1); renderCart(); }
function removeItem(idx){ posCart.splice(idx,1); renderCart(); }

function calcTotal(){
  const disc = parseFloat(document.getElementById('pos-discount').value)||0;
  const sub  = posCart.reduce((s,i)=>s + i.qty*i.nSellingPrice, 0);
  const gst  = posCart.reduce((s,i)=>s + i.qty*i.nSellingPrice*(i.nGstPct/100), 0);
  const discAmt = sub * disc/100;
  const total = sub + gst - discAmt;
  document.getElementById('pos-subtotal').textContent = '₹'+sub.toFixed(2);
  document.getElementById('pos-gst').textContent      = '₹'+gst.toFixed(2);
  document.getElementById('pos-disc-val').textContent = '₹'+discAmt.toFixed(2);
  document.getElementById('pos-total').textContent    = '₹'+total.toFixed(2);
}

function posPatientSearch(){
  const q = document.getElementById('pos-patient').value.trim();
  if(q.length < 3) return;
  PC.ajax.get(PC.ajax.url('patient/searchJson'), {q}).then(r=>{
    const sel = document.getElementById('pos-rx');
    if(!r.success||!r.data) return;
    sel.innerHTML = '<option value="">-- Walk-in (no Rx) --</option>' +
      r.data.map(p=>`<option value="${p.nId}">${p.vName} · ${p.vPhone}</option>`).join('');
  });
}

function saveDraft(){
  PC.ajax.post(PC.ajax.url('billing/saveDraft'), {items:posCart}).then(r=>{
    r.success ? PC.toast.success('🖊️ Draft saved') : PC.toast.error(r.message);
  });
}

function generateBill(){
  if(!posCart.length){ PC.toast.warning('Add at least one item'); return; }
  PC.loading.show();
  const payload = {
    nPatientId  : document.getElementById('pos-rx').value || null,
    vPaymentMode: document.getElementById('pos-payment').value,
    nDiscount   : document.getElementById('pos-discount').value,
    items       : posCart.map(i=>({nBatchId:i.nBatchId, nDrugId:i.nDrugId, nQty:i.qty, nRate:i.nSellingPrice, nGstPct:i.nGstPct}))
  };
  PC.ajax.post(PC.ajax.url('billing/store'), payload).then(r=>{
    PC.loading.hide();
    if(r.success){ closeP(); PC.toast.success('✅ Bill '+r.data.vBillNo+' generated'); posCart.length=0; renderCart(); }
    else PC.toast.error(r.message);
  });
}

// ── Rx Queue loader ───────────────────────────────────────────────────
function loadRxQueue(){
  PC.ajax.get(PC.ajax.url('prescriptions/pending')).then(r=>{
    const box = document.getElementById('rx-queue-list');
    if(!r.success||!r.data.length){ box.innerHTML='<div style="text-align:center;padding:20px;color:var(--tx3);font-size:12px">No pending prescriptions</div>'; return; }
    box.innerHTML = r.data.map(p=>`
      <div style="background:var(--sur2);border-radius:9px;border:1px solid var(--bdl);padding:12px">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
          <div style="font-weight:700;font-size:13px">${p.vPatientName}</div>
          <span class="ast ip">Pending</span>
        </div>
        <div style="font-size:11px;color:var(--tx3)">Rx #${p.nId} · Dr. ${p.vDoctorName} · ${p.dDate}</div>
        <div style="margin-top:7px;display:flex;flex-direction:column;gap:3px">
          ${p.items.map(i=>`<div style="font-size:11.5px">• ${i.vDrugName} — ${i.vInstructions}</div>`).join('')}
        </div>
        <div style="margin-top:8px;display:flex;gap:5px">
          <button class="btn btnp btn-xs" onclick="dispenseRx(${p.nId})">Dispense</button>
          <button class="btn btns btn-xs">Print Label</button>
        </div>
      </div>`).join('');
  });
}

function dispenseRx(rxId){
  closeP();
  PC.ajax.post(PC.ajax.url('prescriptions/dispense/'+rxId),{}).then(r=>{
    r.success ? PC.toast.success('✅ Rx #'+rxId+' dispensed') : PC.toast.error(r.message);
  });
}

// ── Alerts loader ─────────────────────────────────────────────────────
function loadAlerts(){
  PC.ajax.get(PC.ajax.url('inventory/expiringJson'), {days:30}).then(r=>{
    const box = document.getElementById('alerts-expiry');
    if(!r.success||!r.data.length){ box.innerHTML='<div class="empty-state-sub" style="text-align:center;padding:10px;font-size:12px;color:var(--tx3)">No expiring batches</div>'; return; }
    box.innerHTML = r.data.map(b=>`<div class="warnbx" style="margin:0">⏰ <b>${b.vBrandName}</b> — Batch ${b.vBatchNo} — Exp: ${b.dExpiryDate} — ${b.nQtyAvailable} units</div>`).join('');
  });
  PC.ajax.get(PC.ajax.url('inventory/lowStockJson')).then(r=>{
    const box = document.getElementById('alerts-stock');
    if(!r.success||!r.data.length){ box.innerHTML='<div style="text-align:center;padding:10px;font-size:12px;color:var(--tx3)">All stock levels OK</div>'; return; }
    box.innerHTML = r.data.map(d=>`<div class="errbx" style="margin:0">📉 <b>${d.vBrandName}</b> — ${d.nTotal} units (reorder: ${d.nReorderLevel})</div>`).join('');
  });
}

function autoPO(){
  PC.ajax.post(PC.ajax.url('purchase/autoPO'),{}).then(r=>{
    r.success ? PC.toast.success('🚚 Auto PO raised for '+r.data.count+' drugs') : PC.toast.error(r.message);
  });
}

// ── Suppliers loader ──────────────────────────────────────────────────
function loadSuppliers(){
  PC.ajax.get(PC.ajax.url('supplier/listJson')).then(r=>{
    if(!r.success) return;
    const sel = document.getElementById('pur-supplier');
    sel.innerHTML = '<option value="">Select supplier...</option>' +
      r.data.map(s=>`<option value="${s.nId}">${s.vName}</option>`).join('');
  });
}

// ── Purchase calc ─────────────────────────────────────────────────────
function calcPurchaseTotal(){
  const qty  = parseFloat(document.getElementById('pur-qty').value)||0;
  const rate = parseFloat(document.getElementById('pur-rate').value)||0;
  const gstP = parseFloat(document.getElementById('pur-gst').value)||0;
  const net  = qty * rate;
  const gst  = net * gstP / 100;
  document.getElementById('pur-net').textContent    = '₹'+net.toFixed(2);
  document.getElementById('pur-gst-val').textContent= '₹'+gst.toFixed(2);
  document.getElementById('pur-grand').textContent  = '₹'+(net+gst).toFixed(2);
}

function addPurchaseBatch(){
  PC.toast.info('➕ Batch added to list');
}

function savePurchase(){
  const supplier = document.getElementById('pur-supplier').value;
  const invno    = document.getElementById('pur-invno').value.trim();
  if(!supplier){ PC.toast.warning('Please select a supplier'); return; }
  if(!invno)   { PC.toast.warning('Invoice number is required'); return; }
  const payload = {
    nSupplierId : supplier,
    vInvoiceNo  : invno,
    dInvoiceDate: document.getElementById('pur-invdate').value,
    nDrugId     : null, // extend for multi-batch
    vBatchNo    : document.getElementById('pur-batch').value,
    dExpiry     : document.getElementById('pur-expiry').value,
    nQty        : document.getElementById('pur-qty').value,
    nPurchaseRate:document.getElementById('pur-rate').value,
    nMrp        : document.getElementById('pur-mrp').value,
    nGstPct     : document.getElementById('pur-gst').value,
  };
  PC.loading.show();
  PC.ajax.post(PC.ajax.url('purchase/store'), payload).then(r=>{
    PC.loading.hide();
    if(r.success){ closeP(); PC.toast.success('✅ Purchase saved — stock updated'); }
    else PC.toast.error(r.message||'Save failed');
  });
}

// ── Drug Master quick-add ─────────────────────────────────────────────
document.getElementById('dm-schedule')?.addEventListener('change',function(){
  const row = document.getElementById('dm-licence-row');
  row.style.display = ['H1','X'].includes(this.value) ? '' : 'none';
});

function saveDrug(){
  const schedule = document.getElementById('dm-schedule').value;
  const brand    = document.getElementById('dm-brand').value.trim();
  const generic  = document.getElementById('dm-generic').value.trim();
  const hsn      = document.getElementById('dm-hsn').value.trim();
  const mrp      = document.getElementById('dm-mrp').value;
  const licence  = document.getElementById('dm-licence')?.value.trim();
  if(!brand||!generic){ PC.toast.warning('Brand and generic names are required'); return; }
  if(!hsn||hsn.length<8){ PC.toast.warning('Valid 8-digit HSN code required'); return; }
  if(!mrp||parseFloat(mrp)<=0){ PC.toast.warning('MRP cannot be zero'); return; }
  if(['H1','X'].includes(schedule) && !licence){ PC.toast.warning('Drug licence number required for Schedule '+schedule); return; }
  const payload = {
    vBrandName:brand, vGenericName:generic, vDosageForm:document.getElementById('dm-form').value,
    vStrength:document.getElementById('dm-strength').value, vPackSize:document.getElementById('dm-pack').value,
    vHsnCode:hsn, nGstPct:document.getElementById('dm-gst').value, vSchedule:schedule,
    vManufacturer:document.getElementById('dm-mfr').value, nReorderLevel:document.getElementById('dm-reorder').value,
    nMrp:mrp, vDrugLicenceNo:licence||null
  };
  PC.loading.show();
  PC.ajax.post(PC.ajax.url('drug/store'), payload).then(r=>{
    PC.loading.hide();
    if(r.success){ closeP(); PC.toast.success('✅ Drug added to master database'); }
    else PC.toast.error(r.message||'Save failed');
  });
}

// ── Bill Detail ───────────────────────────────────────────────────────
let _currentBillId = null;
function openBillDetail(billId){
  _currentBillId = billId;
  document.getElementById('bill-detail-title').textContent = 'Loading...';
  document.getElementById('bill-detail-body').innerHTML = '<div style="text-align:center;padding:30px;color:var(--tx3);font-size:12px">Loading...</div>';
  openP('billDetail');
  PC.ajax.get(PC.ajax.url('billing/view/'+billId)).then(r=>{
    if(!r.success){ PC.toast.error(r.message); return; }
    const b = r.data;
    document.getElementById('bill-detail-title').textContent = 'Bill #'+b.vBillNo;
    document.getElementById('bill-detail-body').innerHTML = `
      <div style="background:var(--sur2);border-radius:9px;border:1px solid var(--bdl);padding:11px;margin-bottom:11px">
        <div style="font-size:10px;color:var(--tx3)">Patient</div>
        <div style="font-size:13px;font-weight:700">${b.vPatientName||'Walk-In Customer'}</div>
        ${b.vErpPatientId?`<div style="font-size:11px;color:var(--tx3)">${b.vErpPatientId} · ERP patient · Rx #${b.nRxId||'—'}</div>`:''}
      </div>
      <div class="sectlbl">Items</div>
      <table class="btbl" style="margin-bottom:11px">
        <thead><tr><th>Drug</th><th>Qty</th><th>Rate</th><th>Total</th></tr></thead>
        <tbody>${b.items.map(i=>`<tr><td>${i.vDrugName}</td><td>${i.nQty} units</td><td>₹${parseFloat(i.nRate).toFixed(2)}</td><td>₹${(i.nQty*i.nRate).toFixed(2)}</td></tr>`).join('')}</tbody>
      </table>
      <div style="background:var(--sur2);border-radius:9px;border:1px solid var(--bdl);padding:10px 14px">
        <div class="dtrow"><span class="dtlbl">Subtotal</span><span class="dtval">₹${parseFloat(b.nSubtotal).toFixed(2)}</span></div>
        <div class="dtrow"><span class="dtlbl">GST</span><span class="dtval">₹${parseFloat(b.nGstAmount).toFixed(2)}</span></div>
        <div class="dtrow" style="font-size:14px"><span class="dtlbl" style="font-weight:700">Total Paid (${b.vPaymentMode})</span><span class="dtval" style="color:var(--ok)">₹${parseFloat(b.nGrandTotal).toFixed(2)}</span></div>
      </div>
      ${b.erpSynced?'<div class="sectlbl" style="margin-top:11px">ERP Sync</div><div class="infobx" style="margin:0">🔗 Billing summary sent to Mediaura ERP for accounts reporting</div>':''}
    `;
  });
}
function printBill(){ if(_currentBillId) window.open(PC.ajax.url('billing/print/'+_currentBillId),'_blank'); }
function waBill(){ if(_currentBillId) PC.ajax.post(PC.ajax.url('billing/sendWa/'+_currentBillId),{}).then(r=>r.success?PC.toast.success('📤 Bill sent via WhatsApp'):PC.toast.error(r.message)); }
function initReturn(){ if(_currentBillId){ closeP(); window.location.href=PC.ajax.url('returns/create/'+_currentBillId); } }

// ── Activity feed refresh ─────────────────────────────────────────────
function refreshActivity(){
  PC.ajax.get(PC.ajax.url('dashboard/activityFeed')).then(r=>{
    if(!r.success)return;
    const ul = document.getElementById('activity-feed');
    ul.innerHTML = r.data.map(a=>`
      <li class="actrow">
        <div class="dott ${a.dot_class}"></div>
        <div><div style="font-size:11px">${a.vDescription}</div><div class="actt">${a.time_ago}</div></div>
      </li>`).join('') || '<li style="text-align:center;padding:20px;font-size:12px;color:var(--tx3)">No recent activity</li>';
  });
}

// ── Auto-refresh KPIs every 90s ───────────────────────────────────────
setInterval(()=>{
  PC.ajax.get(PC.ajax.url('dashboard/kpiData')).then(r=>{
    if(!r.success)return;
    const d = r.data;
    if(d.today_sales   !== null) document.getElementById('k-sales')  && (document.getElementById('k-sales').textContent   = '₹'+Number(d.today_sales).toLocaleString('en-IN'));
    if(d.today_bills   !== null) document.getElementById('k-bills')  && (document.getElementById('k-bills').textContent   = d.today_bills);
    if(d.active_skus   !== null) document.getElementById('k-skus')   && (document.getElementById('k-skus').textContent    = d.active_skus);
    if(d.expiry_value  !== null) document.getElementById('k-expiry') && (document.getElementById('k-expiry').textContent  = '₹'+Number(d.expiry_value).toLocaleString('en-IN'));
    if(d.gross_profit  !== null) document.getElementById('k-profit') && (document.getElementById('k-profit').textContent  = '₹'+Number(d.gross_profit).toLocaleString('en-IN'));
  });
  PC.ajax.get(PC.ajax.url('dashboard/alertCounts')).then(r=>{
    if(!r.success)return;
    const c=r.data;
    const bellBadge = document.getElementById('bell-count');
    if(bellBadge) bellBadge.textContent = (c.expiring_30||0)+(c.low_stock||0);
  });
}, 90000);

// ── Inventory widget — filter pills + AJAX reload ────────────────────
(function () {
  var pills   = document.querySelectorAll('#stock-filter .pill');
  var tbody   = document.getElementById('inv-widget-tbody');
  var pgInfo  = document.getElementById('inv-widget-pginfo');
  var countEl = document.getElementById('inv-widget-count');
  if (!pills.length || !tbody) return;

  var lastReqId = 0;
  var curFilter = 'low'; // default matches first active pill

  var STATE_CLS = { ok:'stkok', low:'stklo', near_expiry:'stkout', expired:'stkout', expiring:'stkout' };
  var STATE_LBL = { ok:'OK', low:'Low', near_expiry:'Expiring', expired:'Expired', expiring:'Expiring' };

  function expiryStyle(dateStr) {
    var d = (new Date(dateStr) - Date.now()) / 86400000;
    if (d < 0)   return 'style="color:var(--err);font-weight:700"';
    if (d <= 30) return 'style="color:var(--err)"';
    if (d <= 90) return 'style="color:var(--warn)"';
    return 'style="color:var(--ok)"';
  }

  function renderRows(rows) {
    while (tbody.firstChild) tbody.removeChild(tbody.firstChild);
    if (!rows.length) {
      var tr = document.createElement('tr');
      var td = document.createElement('td'); td.colSpan = 7;
      td.innerHTML = '<div class="empty-state" style="padding:18px">'
        + '<div class="empty-state-ico">✅</div>'
        + '<div class="empty-state-ttl">No alerts in this category</div></div>';
      tr.appendChild(td); tbody.appendChild(tr); return;
    }
    rows.forEach(function (row) {
      var tr   = document.createElement('tr');
      var expD = new Date(row.expiryDate);
      var dLeft= Math.ceil((expD - Date.now()) / 86400000);

      // Drug
      var tdD = document.createElement('td'); tdD.setAttribute('data-label','Drug');
      var dn = document.createElement('div'); dn.className = 'dn'; dn.textContent = row.genericName;
      var ds = document.createElement('div'); ds.className = 'ds';
      ds.textContent = row.dosageForm + (row.strength ? ' · ' + row.strength : '');
      tdD.appendChild(dn); tdD.appendChild(ds); tr.appendChild(tdD);

      // Batch
      var tdB = document.createElement('td'); tdB.className = 'td-nowrap'; tdB.setAttribute('data-label','Batch');
      var code = document.createElement('code');
      code.style.cssText = 'font-size:11px;background:var(--sur2);border:1px solid var(--bdl);padding:2px 6px;border-radius:5px';
      code.textContent = row.batchNo; tdB.appendChild(code); tr.appendChild(tdB);

      // Expiry
      var tdE = document.createElement('td'); tdE.className = 'td-nowrap'; tdE.setAttribute('data-label','Expiry');
      tdE.setAttribute('style', (dLeft < 0 ? 'color:var(--err);font-weight:700' : dLeft <= 30 ? 'color:var(--err)' : dLeft <= 90 ? 'color:var(--warn)' : 'color:var(--ok)'));
      tdE.textContent = expD.toLocaleDateString('en-IN',{month:'short',year:'numeric'}); tr.appendChild(tdE);

      // Stock
      var tdQ = document.createElement('td'); tdQ.className = 'td-num'; tdQ.setAttribute('data-label','Stock');
      tdQ.textContent = Number(row.qtyAvailable).toLocaleString(); tr.appendChild(tdQ);

      // MRP
      var tdM = document.createElement('td'); tdM.className = 'td-num'; tdM.setAttribute('data-label','MRP');
      tdM.textContent = '₹' + Number(row.mrp).toLocaleString('en-IN',{minimumFractionDigits:0}); tr.appendChild(tdM);

      // Status badge
      var tdS = document.createElement('td'); tdS.setAttribute('data-label','Status');
      var stk = document.createElement('span');
      stk.className   = 'stk ' + (STATE_CLS[row.state] || 'stkok');
      stk.textContent = STATE_LBL[row.state] || 'OK';
      tdS.appendChild(stk); tr.appendChild(tdS);

      // Actions
      var tdA = document.createElement('td'); tdA.className = 'td-center td-nowrap'; tdA.setAttribute('data-label','Actions');
      var vA = document.createElement('a');
      vA.href = BASE_URL + '/inventory/' + row.id + '/view';
      vA.className = 'btn btns btn-xs'; vA.textContent = '👁'; vA.title = 'View batch';
      tdA.appendChild(vA); tr.appendChild(tdA);

      tbody.appendChild(tr);
    });
  }

  function loadFilter(filter) {
    curFilter = filter;
    var reqId = ++lastReqId;
    // Show loading state
    while(tbody.firstChild) tbody.removeChild(tbody.firstChild);
    var tr = document.createElement('tr'); var td = document.createElement('td'); td.colSpan = 7;
    td.style.cssText = 'text-align:center;padding:20px;color:var(--tx3);font-size:12px';
    td.textContent = 'Loading…'; tr.appendChild(td); tbody.appendChild(tr);

    fetch(BASE_URL + '/inventory/list-json?filter=' + encodeURIComponent(filter) + '&page=1', {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function(r){ return r.json(); })
    .then(function(res){
      if (reqId !== lastReqId) return;
      if (!res || !res.success) { PC.toast.error('Could not load stock data'); return; }
      renderRows(res.rows || []);
      if (countEl) countEl.textContent = Number(res.total).toLocaleString() + ' SKUs';
      if (pgInfo) {
        var s = (res.page-1)*res.perPage+1, e = Math.min(res.page*res.perPage, res.total);
        pgInfo.textContent = res.total > 0 ? 'Showing '+s+'–'+e+' of '+Number(res.total).toLocaleString() : '';
      }
    })
    .catch(function(){ if(reqId===lastReqId) PC.toast.error('Network error loading stock'); });
  }

  pills.forEach(function(pill){
    pill.addEventListener('click', function(){
      pills.forEach(function(p){ p.classList.remove('on'); });
      pill.classList.add('on');
      loadFilter(pill.dataset.f);
    });
  });

  // Initial load on page ready
  loadFilter('low');
}());

// ── Mobile: snap dock to bottom on narrow screen ──────────────────────
if(window.innerWidth <= 768 && !localStorage.getItem('pc_dock_pos')) D.snap('bottom');
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';