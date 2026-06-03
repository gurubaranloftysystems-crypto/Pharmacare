<?php
// Views/purchase/index.php — PM-03 Purchase Management Hub
// This is the SINGLE entry point for the purchase module.
// PO list, GRN list, Invoices, Returns all render as "screens" inside this
// page via show/hide, exactly matching the PM-03 wireframe layout.
declare(strict_types=1);

$title  = 'Purchase Management — PM-03';
$module = 'purchase';
ob_start();

/* ── KPI data (passed from PurchaseController::index()) ── */
$kpi        = $kpi        ?? [];
$recentPos  = $recentPos  ?? [];
$recentGrns = $recentGrns ?? [];
$recentInvs = $recentInvs ?? [];

/* ── Per-screen list data ── */
$pos      = $pos      ?? [];
$grns     = $grns     ?? [];
$invoices = $invoices ?? [];
$returns  = $returns  ?? [];

/* ── Counters ── */
$totalPos  = (int)($kpi['total_pos']       ?? 0);
$draftPos  = (int)($kpi['draft_pos']       ?? 0);
$sentPos   = (int)($kpi['sent_pos']        ?? 0);
$partPos   = (int)($kpi['partial_pos']     ?? 0);
$rcvdPos   = (int)($kpi['received_pos']    ?? 0);

$totalGrns  = (int)($kpi['total_grns']     ?? 0);
$draftGrns  = (int)($kpi['draft_grns']     ?? 0);
$cnfmGrns   = (int)($kpi['confirmed_grns'] ?? 0);
$stockMtd   = (float)($kpi['stock_mtd']    ?? 0);

$unpaidInv  = (int)($kpi['unpaid_invoices']  ?? 0);
$overdueInv = (int)($kpi['overdue_invoices'] ?? 0);
$totalPay   = (float)($kpi['total_payable']  ?? 0);

$pendRet    = (int)($kpi['pending_returns']  ?? 0);
$cnfmRet    = (int)($kpi['confirmed_returns']?? 0);
$totalRets  = (int)($kpi['total_returns']    ?? 0);
$retValue   = (float)($kpi['return_value']   ?? 0);

/* ── RBAC flags (passed from controller) ── */
$canCreatePo  = $canCreatePo  ?? false;
$canCreateGrn = $canCreateGrn ?? false;
$canInvoice   = $canInvoice   ?? false;
$canReturn    = $canReturn    ?? false;
$canFinancial = $canFinancial ?? false;

/* ── Active screen (driven by ?tab= query param so back-nav & links work) ── */
$allowedTabs = ['dashboard','po-list','grn-list','invoices','returns'];
$activeTab   = in_array($_GET['tab'] ?? '', $allowedTabs, true)
               ? $_GET['tab']
               : 'dashboard';

/* ── Status maps ── */
$poStMap = [
    1 => ['Draft',              'cd'],
    2 => ['Sent',               'ip'],
    3 => ['Partially Received', 'sc'],
    4 => ['Fully Received',     'ci'],
    0 => ['Cancelled',          'cx'],
];
$grnStMap = [
    1 => ['Draft',     'cd'],
    2 => ['Verified',  'ph2'],
    3 => ['Confirmed', 'ci'],
    0 => ['Cancelled', 'cx'],
];
$invToday = date('Y-m-d');
$stLabel  = static function (array $inv) use ($invToday): array {
    if ((int)$inv['nStatus'] === 3) return ['Paid',      'ci'];
    if ((int)$inv['nStatus'] === 0) return ['Cancelled', 'cx'];
    if (!empty($inv['dDueDate']) && $inv['dDueDate'] < $invToday)
                                    return ['Overdue',   'cx'];
    return ['Unpaid', 'ip'];
};

$inr = static fn(float $v): string =>
    $v >= 100_000 ? '₹'.number_format($v/100_000,1).'L' : '₹'.number_format($v,0);

$flashSuccess = $flashSuccess ?? '';
$flashError   = $flashError   ?? '';
?>

<?php if ($flashSuccess): ?>
  <div class="okbx ani">✅ <?= htmlspecialchars($flashSuccess, ENT_QUOTES) ?></div>
<?php endif; ?>
<?php if ($flashError): ?>
  <div class="errbx ani">⚠️ <?= htmlspecialchars($flashError, ENT_QUOTES) ?></div>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════════════════
     MODULE HEADER (row 1) — breadcrumb + title only
     ═══════════════════════════════════════════════════════════ -->
<div class="ani" style="margin-bottom:10px">
  <div class="pg-bc">
    <a href="<?= BASE_URL ?>/dashboard">Home</a>
    <span class="sep">›</span>
    <span>Purchase Management</span>
  </div>
  <div class="pg-title">🚚 Purchase Management <span class="pg-tag">PM-03</span></div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     TAB SWITCHER (row 2) — tabs on the left, action buttons on the right
     ═══════════════════════════════════════════════════════════ -->
<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px;opacity:1;">

  <div class="modetabs" id="js-modetabs" style="flex-shrink:0">
    <button class="modetab <?= $activeTab==='dashboard'?'on':'' ?>"
            onclick="pmSwitch('dashboard',this)">
      📊 Dashboard
    </button>
    <button class="modetab <?= $activeTab==='po-list'?'on':'' ?>"
            onclick="pmSwitch('po-list',this)">
      📋 Purchase Orders
      <?php if ($totalPos): ?><span class="tbdg"><?= $totalPos ?></span><?php endif; ?>
    </button>
    <button class="modetab <?= $activeTab==='grn-list'?'on':'' ?>"
            onclick="pmSwitch('grn-list',this)">
      🚚 GRN
      <?php if ($totalGrns): ?><span class="tbdg"><?= $totalGrns ?></span><?php endif; ?>
    </button>
    <button class="modetab <?= $activeTab==='invoices'?'on':'' ?>"
            onclick="pmSwitch('invoices',this)">
      🧾 Invoices
      <?php if ($unpaidInv+$overdueInv): ?><span class="tbdg"><?= $unpaidInv+$overdueInv ?></span><?php endif; ?>
    </button>
    <button class="modetab <?= $activeTab==='returns'?'on':'' ?>"
            onclick="pmSwitch('returns',this)">
      ↩️ Returns
      <?php if ($pendRet): ?><span class="tbdg"><?= $pendRet ?></span><?php endif; ?>
    </button>
  </div>

  <div style="display:flex;gap:8px;align-items:center;flex-shrink:0">
    <?php if ($canCreateGrn): ?>
      <a href="<?= BASE_URL ?>/purchase/grn/create" class="addbtn">+ New GRN</a>
    <?php endif; ?>
    <?php if ($canCreatePo): ?>
      <a href="<?= BASE_URL ?>/purchase/orders/create" class="addbtn"
         style="background:var(--sur);color:var(--p);border:1px solid var(--p)">
        + New PO
      </a>
    <?php endif; ?>
  </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     SCREEN: DASHBOARD
     ═══════════════════════════════════════════════════════════ -->
<div class="pm-screen <?= $activeTab==='dashboard'?'pm-active':'' ?>" id="screen-dashboard">

  <!-- KPI row -->
  <div class="krow ani" style="animation-delay:.04s">
    <div class="kcard" onclick="pmSwitch('po-list',null)" style="cursor:pointer">
      <div class="ktop"><div class="kico ks">📋</div><div class="ktrend up"><?= $totalPos ?> total</div></div>
      <div class="kval"><?= $totalPos ?></div><div class="klbl">Purchase Orders</div>
    </div>
    <div class="kcard" onclick="pmSwitch('grn-list',null)" style="cursor:pointer">
      <div class="ktop"><div class="kico kg">🚚</div><div class="ktrend up">this month</div></div>
      <div class="kval"><?= $totalGrns ?></div><div class="klbl">GRNs This Month</div>
    </div>
    <div class="kcard" onclick="pmSwitch('invoices',null)" style="cursor:pointer">
      <div class="ktop"><div class="kico ke">⚠️</div><div class="ktrend dn">action needed</div></div>
      <div class="kval"><?= $unpaidInv ?></div><div class="klbl">Unpaid Invoices</div>
    </div>
    <div class="kcard" onclick="pmSwitch('invoices',null)" style="cursor:pointer">
      <div class="ktop"><div class="kico ka">🔴</div><div class="ktrend dn">overdue</div></div>
      <div class="kval"><?= $overdueInv ?></div><div class="klbl">Overdue Invoices</div>
    </div>
    <div class="kcard" style="cursor:default">
      <div class="ktop"><div class="kico kb">💰</div><div class="ktrend dn">payable</div></div>
      <div class="kval" style="font-size:16px"><?= $inr($totalPay) ?></div><div class="klbl">Total Payable</div>
    </div>
  </div>

  <!-- Value bar -->
  <div class="vbar ani" style="animation-delay:.08s">
    <div class="vi">
      <div class="vilbl">Total Payable</div>
      <div class="vival"><?= $inr($totalPay) ?></div>
      <div class="visub">unpaid + overdue invoices</div>
    </div>
    <div class="vi">
      <div class="vilbl">Overdue Amount</div>
      <div class="vival" style="color:var(--err)"><?= $inr((float)($kpi['overdue_amount']??0)) ?></div>
      <div class="visub">invoices past credit days</div>
    </div>
    <div class="vi">
      <div class="vilbl">Pending GRNs</div>
      <div class="vival" style="color:var(--warn)"><?= $draftGrns ?> draft<?= $draftGrns!==1?'s':'' ?></div>
      <div class="visub">saved but not yet confirmed — no stock update</div>
    </div>
    <div class="vi">
      <div class="vilbl">Stock Added (MTD)</div>
      <div class="vival" style="color:var(--ok)"><?= $inr($stockMtd) ?></div>
      <div class="visub">total value of confirmed GRNs this month</div>
    </div>
  </div>

  <!-- Recent activity + Quick actions + Alerts -->
  <div class="mgrid ani" style="animation-delay:.12s">
    <div class="mcard">
      <div class="mchd" id="js-dash-hd" style="cursor:pointer;user-select:none">
        <span class="mcttl">📋 Recent Activity</span>
        <span class="mccnt">Last 10 records</span>
        <span class="mcsp"></span>
        <span class="chev open" id="js-dash-chev">▾</span>
      </div>
      <div id="js-dash-body">
        <div class="tbar">
          <div class="ftabs" id="js-dash-tabs">
            <button type="button" class="pill on" onclick="dashTab('pos',this)">Purchase Orders</button>
            <button type="button" class="pill" onclick="dashTab('grns',this)">GRNs</button>
            <button type="button" class="pill" onclick="dashTab('invoices',this)">Invoices</button>
          </div>
        </div>
        <div style="overflow-x:auto">
          <!-- POs tab -->
          <table class="btbl" id="dash-pos-tbl">
            <thead><tr>
              <th>PO Number</th><th>Supplier</th><th>Date</th>
              <th>Items</th><th>Value</th><th>Status</th>
            </tr></thead>
            <tbody>
              <?php if (empty($recentPos)): ?>
                <tr><td colspan="6"><div class="empty-state">
                  <div class="empty-state-ico">📋</div>
                  <div class="empty-state-ttl">No recent purchase orders</div>
                </div></td></tr>
              <?php else: foreach ($recentPos as $po):
                $nSt = (int)($po['nStatus']??1);
                [$stL,$stC] = $poStMap[$nSt] ?? ['Unknown',''];
              ?>
                <tr onclick="pmSwitch('po-list',null)" style="cursor:pointer">
                  <td><span class="pono"><?= htmlspecialchars($po['vPoNumber']??'—') ?></span></td>
                  <td style="font-weight:600"><?= htmlspecialchars($po['vSupplierName']??'—') ?></td>
                  <td style="font-size:11px"><?= !empty($po['dPoDate'])?date('d M Y',strtotime($po['dPoDate'])):'—' ?></td>
                  <td style="text-align:center"><?= (int)($po['nItemCount']??0) ?></td>
                  <td><span style="font-family:monospace;font-weight:700">₹<?= number_format((float)($po['nTotalAmt']??0),0) ?></span></td>
                  <td><span class="ast <?= $stC ?>"><?= $stL ?></span></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
          <!-- GRNs tab -->
          <table class="btbl" id="dash-grns-tbl" style="display:none">
            <thead><tr>
              <th>GRN Number</th><th>Supplier</th><th>Date</th>
              <th>PO Ref</th><th>Value</th><th>Status</th>
            </tr></thead>
            <tbody>
              <?php if (empty($recentGrns)): ?>
                <tr><td colspan="6"><div class="empty-state">
                  <div class="empty-state-ico">🚚</div>
                  <div class="empty-state-ttl">No recent GRNs</div>
                </div></td></tr>
              <?php else: foreach ($recentGrns as $g):
                $nSt = (int)($g['nStatus']??1);
                [$stL,$stC] = $grnStMap[$nSt] ?? ['Unknown',''];
              ?>
                <tr class="<?= $nSt===3?'row-confirmed':'' ?>" onclick="pmSwitch('grn-list',null)" style="cursor:pointer">
                  <td><span class="pono"><?= htmlspecialchars($g['vGrnNumber']??'—') ?></span></td>
                  <td style="font-weight:600"><?= htmlspecialchars($g['vSupplierName']??'—') ?></td>
                  <td style="font-size:11px"><?= !empty($g['dGrnDate'])?date('d M Y',strtotime($g['dGrnDate'])):'—' ?></td>
                  <td><?= !empty($g['vPoNumber'])?'<span class="bno">'.htmlspecialchars($g['vPoNumber']).'</span>':'<span style="color:var(--tx3);font-size:10px">Ad-hoc</span>' ?></td>
                  <td><span style="font-family:monospace;font-weight:700">₹<?= number_format((float)($g['nTotalAmt']??0),0) ?></span></td>
                  <td><span class="ast <?= $stC ?>"><?= $stL ?></span></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
          <!-- Invoices tab -->
          <table class="btbl" id="dash-invs-tbl" style="display:none">
            <thead><tr>
              <th>Invoice No</th><th>Supplier</th><th>Invoice Date</th>
              <th>Due Date</th><th>Amount</th><th>Status</th>
            </tr></thead>
            <tbody>
              <?php if (empty($recentInvs)): ?>
                <tr><td colspan="6"><div class="empty-state">
                  <div class="empty-state-ico">🧾</div>
                  <div class="empty-state-ttl">No recent invoices</div>
                </div></td></tr>
              <?php else: foreach ($recentInvs as $inv):
                [$stL,$stC] = $stLabel($inv);
                $isOvd = ($stL==='Overdue');
              ?>
                <tr class="<?= $isOvd?'row-overdue':($stL==='Paid'?'row-confirmed':'') ?>" onclick="pmSwitch('invoices',null)" style="cursor:pointer">
                  <td><span class="pono" style="font-size:11px"><?= htmlspecialchars($inv['vInvoiceNo']??'—') ?></span></td>
                  <td style="font-weight:600"><?= htmlspecialchars($inv['vSupplierName']??'—') ?></td>
                  <td style="font-size:11px"><?= !empty($inv['dInvoiceDate'])?date('d M Y',strtotime($inv['dInvoiceDate'])):'—' ?></td>
                  <td style="font-size:11px;<?= $isOvd?'color:var(--err);font-weight:700':'' ?>"><?= !empty($inv['dDueDate'])?date('d M Y',strtotime($inv['dDueDate'])):'—' ?><?= $isOvd?' ⚠':'' ?></td>
                  <td><span style="font-family:monospace;font-weight:700;<?= $isOvd?'color:var(--err)':'' ?>">₹<?= number_format((float)($inv['nTotalAmt']??0),0) ?></span></td>
                  <td><span class="ast <?= $stC ?>"><?= $stL ?></span></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
        <div class="tfoot">
          <span id="js-dash-cnt">Showing <?= count($recentPos) ?> records</span>
          <div class="pgn"><button class="pgb on">1</button></div>
        </div>
      </div>
    </div>

    <!-- RIGHT PANEL: Dashboard Quick Actions + Alerts -->
    <div class="rp">
      <div class="mcard">
        <div class="rphd active js-collapse" data-target="rpbd-dash-qa">
          <span style="font-size:14px">⚡</span>
          <span class="rpttl">Quick Actions</span>
          <span class="chev open">▾</span>
        </div>
        <div class="rpbd open" id="rpbd-dash-qa">
          <?php if ($canCreateGrn): ?>
          <a href="<?= BASE_URL ?>/purchase/grn/create" class="inv-qb" style="text-decoration:none">
            <div class="inv-qbi">🚚</div>
            <div><div class="inv-qbl">New GRN</div><div class="inv-qbs">Receive goods from supplier</div></div>
          </a>
          <?php endif; ?>
          <?php if ($canCreatePo): ?>
          <a href="<?= BASE_URL ?>/purchase/orders/create" class="inv-qb" style="text-decoration:none">
            <div class="inv-qbi">📋</div>
            <div><div class="inv-qbl">New Purchase Order</div><div class="inv-qbs">Raise PO with supplier</div></div>
          </a>
          <?php endif; ?>
          <button class="inv-qb" onclick="pmSwitch('invoices',null);invFilter('unpaid',null)">
            <div class="inv-qbi">🧾</div>
            <div>
              <div class="inv-qbl">View Unpaid Invoices</div>
              <div class="inv-qbs"><?= $unpaidInv ?> invoice<?= $unpaidInv!==1?'s':'' ?> pending</div>
            </div>
          </button>
          <button class="inv-qb" onclick="toast && toast('📤 Export purchase report — coming soon','ok')">
            <div class="inv-qbi">📤</div>
            <div><div class="inv-qbl">Export Report</div><div class="inv-qbs">CSV / PDF</div></div>
          </button>
          <button class="inv-qb" onclick="pmSwitch('returns',null)">
            <div class="inv-qbi">↩️</div>
            <div>
              <div class="inv-qbl">Purchase Returns</div>
              <div class="inv-qbs"><?= $pendRet ?> return<?= $pendRet!==1?'s':'' ?> pending</div>
            </div>
          </button>
        </div>
      </div>

      <div class="mcard">
        <div class="rphd active js-collapse" data-target="rpbd-alerts">
          <span style="font-size:14px">🔔</span>
          <span class="rpttl">Alerts</span>
          <?php $alertCount = $overdueInv + $draftGrns + $pendRet; ?>
          <?php if ($alertCount): ?>
            <span class="rpbdg" style="background:var(--errb);color:var(--err)"><?= $alertCount ?></span>
          <?php endif; ?>
          <span class="chev open" style="margin-left:4px">▾</span>
        </div>
        <div class="rpbd open" id="rpbd-alerts" style="padding-top:6px">
          <?php if ($overdueInv > 0): ?>
            <div class="aitem">
              <div class="aico err">⚠️</div>
              <div>
                <div class="anm"><?= $overdueInv ?> invoice<?= $overdueInv!==1?'s':'' ?> overdue</div>
                <div class="amt"><?= $inr((float)($kpi['overdue_amount']??0)) ?> past due</div>
              </div>
            </div>
          <?php endif; ?>
          <?php if ($draftGrns > 0): ?>
            <div class="aitem">
              <div class="aico warn">📦</div>
              <div>
                <div class="anm"><?= $draftGrns ?> GRN draft<?= $draftGrns!==1?'s':'' ?> pending confirm</div>
                <div class="amt">Inventory not updated until confirmed</div>
              </div>
            </div>
          <?php endif; ?>
          <?php if ($pendRet > 0): ?>
            <div class="aitem">
              <div class="aico inf">ℹ️</div>
              <div>
                <div class="anm"><?= $pendRet ?> purchase return<?= $pendRet!==1?'s':'' ?> pending</div>
                <div class="amt">Confirm to decrement stock</div>
              </div>
            </div>
          <?php endif; ?>
          <?php if (!$overdueInv && !$draftGrns && !$pendRet): ?>
            <div style="padding:10px 0;font-size:11px;color:var(--tx3);text-align:center">
              ✅ No active alerts
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div><!-- /screen-dashboard -->

<!-- ═══════════════════════════════════════════════════════════
     SCREEN: PURCHASE ORDERS
     ═══════════════════════════════════════════════════════════ -->
<div class="pm-screen <?= $activeTab==='po-list'?'pm-active':'' ?>" id="screen-po-list">

  <!-- KPI cards -->
  <div class="krow ani" style="grid-template-columns:repeat(5,1fr)">
    <div class="kcard on" style="cursor:pointer" onclick="poFilter('all',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico ks">📋</div><span class="ast ci">all</span></div>
      <div class="kval"><?= $totalPos ?></div><div class="klbl">All POs</div>
    </div>
    <div class="kcard" style="cursor:pointer" onclick="poFilter('draft',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico ka">📝</div><span class="ast cd">draft</span></div>
      <div class="kval"><?= $draftPos ?></div><div class="klbl">Draft</div>
    </div>
    <div class="kcard" style="cursor:pointer" onclick="poFilter('sent',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico kb">📤</div><span class="ast ip">sent</span></div>
      <div class="kval"><?= $sentPos ?></div><div class="klbl">Sent</div>
    </div>
    <div class="kcard" style="cursor:pointer" onclick="poFilter('partial',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico ke">📦</div><span class="ast sc">partial</span></div>
      <div class="kval"><?= $partPos ?></div><div class="klbl">Partial</div>
    </div>
    <div class="kcard" style="cursor:pointer" onclick="poFilter('received',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico kg">✅</div><span class="ast ci">done</span></div>
      <div class="kval"><?= $rcvdPos ?></div><div class="klbl">Received</div>
    </div>
  </div>

  <div class="mgrid ani" style="animation-delay:.06s">
    <div class="mcard">
      <div class="mchd" id="js-po-hd" style="cursor:pointer;user-select:none">
        <span class="mcttl">📋 Purchase Orders</span>
        <span class="mccnt"><?= $totalPos ?> PO<?= $totalPos!==1?'s':'' ?></span>
        <span class="mcsp"></span>
        <?php if ($canCreatePo): ?>
          <a href="<?= BASE_URL ?>/purchase/orders/create" class="addbtn" style="font-size:10px;padding:3px 9px;margin-right:4px;text-decoration:none" onclick="event.stopPropagation()">+ New PO</a>
        <?php endif; ?>
        <span class="chev open" id="js-po-chev">▾</span>
      </div>
      <div id="js-po-body">
        <div class="tbar">
          <div class="ftabs" id="js-po-filter-tabs">
            <button type="button" class="pill on" onclick="poFilter('all',this)">All <span style="font-size:9px;opacity:.7"><?= $totalPos ?></span></button>
            <button type="button" class="pill" onclick="poFilter('draft',this)">Draft <span style="font-size:9px;background:var(--sur2);color:var(--tx3);padding:0 4px;border-radius:4px"><?= $draftPos ?></span></button>
            <button type="button" class="pill" onclick="poFilter('sent',this)" style="<?= $sentPos?'color:var(--inf)':'' ?>">Sent <span style="font-size:9px;background:var(--infb);color:var(--inf);padding:0 4px;border-radius:4px"><?= $sentPos ?></span></button>
            <button type="button" class="pill" onclick="poFilter('partial',this)" style="<?= $partPos?'color:var(--warn)':'' ?>">Partial <span style="font-size:9px;background:var(--warnb);color:var(--warn);padding:0 4px;border-radius:4px"><?= $partPos ?></span></button>
            <button type="button" class="pill" onclick="poFilter('received',this)" style="<?= $rcvdPos?'color:var(--ok)':'' ?>">Received <span style="font-size:9px;background:var(--okb);color:var(--ok);padding:0 4px;border-radius:4px"><?= $rcvdPos ?></span></button>
          </div>
          <div class="tsrch">🔍<input type="text" id="js-po-q" placeholder="PO number, supplier…"></div>
        </div>
        <div style="overflow-x:auto">
          <table class="btbl">
            <thead><tr>
              <th>PO Number</th><th>Supplier</th><th>PO Date</th><th>Expected</th><th>Status</th><th></th>
            </tr></thead>
            <tbody id="js-po-tbody">
              <?php if (empty($pos)): ?>
                <tr><td colspan="6">
                  <div class="empty-state">
                    <div class="empty-state-ico">📋</div>
                    <div class="empty-state-ttl">No Purchase Orders yet</div>
                    <div class="empty-state-sub">Click "+ New PO" to raise your first order</div>
                  </div>
                </td></tr>
              <?php else: foreach ($pos as $po):
                $nSt = (int)($po['nStatus']??1);
                [$stL,$stC] = $poStMap[$nSt] ?? ['Unknown',''];
              ?>
                <tr data-status="<?= $nSt ?>">
                  <td><span class="bno"><?= htmlspecialchars($po['vPoNumber']??'—') ?></span></td>
                  <td style="font-weight:600"><?= htmlspecialchars($po['vSupplierName']??'—') ?></td>
                  <td style="font-size:11px"><?= !empty($po['dPoDate'])?date('d M Y',strtotime($po['dPoDate'])):'—' ?></td>
                  <td style="font-size:11px"><?= !empty($po['dExpectedDate'])?date('d M Y',strtotime($po['dExpectedDate'])):'—' ?></td>
                  <td><span class="ast <?= $stC ?>"><?= $stL ?></span></td>
                  <td>
                    <?php if ($nSt === 1 && $canCreatePo): ?>
                      <a href="<?= BASE_URL ?>/purchase/orders/<?= (int)$po['nId'] ?>/edit" class="btn btns btn-xs">✏️ Edit</a>
                    <?php else: ?>
                      <a href="<?= BASE_URL ?>/purchase/orders/<?= (int)$po['nId'] ?>/view" class="btn btns btn-xs">👁 View</a>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- RIGHT PANEL: PO-specific actions -->
    <div class="rp">
      <div class="mcard">
        <div class="rphd active js-collapse" data-target="rpbd-po-qa">
          <span style="font-size:14px">⚡</span>
          <span class="rpttl">PO Actions</span>
          <span class="chev open">▾</span>
        </div>
        <div class="rpbd open" id="rpbd-po-qa">
          <?php if ($canCreatePo): ?>
          <a href="<?= BASE_URL ?>/purchase/orders/create" class="inv-qb" style="text-decoration:none">
            <div class="inv-qbi">📋</div>
            <div><div class="inv-qbl">New Purchase Order</div><div class="inv-qbs">Raise PO with a supplier</div></div>
          </a>
          <?php endif; ?>
          <button class="inv-qb" onclick="toast && toast('📧 Select a PO first to send by email','ok')">
            <div class="inv-qbi">📧</div>
            <div><div class="inv-qbl">Send PO by Email</div><div class="inv-qbs">Email PDF to supplier</div></div>
          </button>
          <?php if ($canCreateGrn): ?>
          <a href="<?= BASE_URL ?>/purchase/grn/create" class="inv-qb" style="text-decoration:none">
            <div class="inv-qbi">🚚</div>
            <div><div class="inv-qbl">Create GRN from PO</div><div class="inv-qbs">Receive goods against a PO</div></div>
          </a>
          <?php endif; ?>
          <button class="inv-qb" onclick="toast && toast('📤 Export PO list — coming soon','ok')">
            <div class="inv-qbi">📤</div>
            <div><div class="inv-qbl">Export List</div><div class="inv-qbs">CSV / PDF</div></div>
          </button>
        </div>
      </div>

      <?php if ($draftPos > 0): ?>
      <div class="mcard" style="background:var(--warnb);border-color:var(--warn)">
        <div style="padding:12px 13px;font-size:11px;color:var(--warn)">
          <div style="font-weight:700;margin-bottom:5px">⚠️ <?= $draftPos ?> Draft PO<?= $draftPos!==1?'s':'' ?></div>
          Draft POs have not been sent to suppliers. Use "Send PO by Email" to notify them.
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div><!-- /screen-po-list -->

<!-- ═══════════════════════════════════════════════════════════
     SCREEN: GRN LIST
     ═══════════════════════════════════════════════════════════ -->
<div class="pm-screen <?= $activeTab==='grn-list'?'pm-active':'' ?>" id="screen-grn-list">

  <div class="krow ani">
    <div class="kcard on" style="cursor:pointer" onclick="grnFilter('all',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico ks">🚚</div><div class="ktrend up">all</div></div>
      <div class="kval"><?= $totalGrns ?></div><div class="klbl">All GRNs</div>
    </div>
    <div class="kcard" style="cursor:pointer" onclick="grnFilter('draft',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico kb">✏️</div><div class="ktrend dn">pending</div></div>
      <div class="kval"><?= $draftGrns ?></div><div class="klbl">Draft GRNs</div>
    </div>
    <div class="kcard" style="cursor:pointer" onclick="grnFilter('confirmed',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico kg">✅</div><div class="ktrend up">done</div></div>
      <div class="kval"><?= $cnfmGrns ?></div><div class="klbl">Confirmed</div>
    </div>
    <div class="kcard" style="cursor:default">
      <div class="ktop"><div class="kico kb">💰</div><div class="ktrend up">MTD</div></div>
      <div class="kval" style="font-size:16px"><?= $inr($stockMtd) ?></div><div class="klbl">Stock Value (MTD)</div>
    </div>
  </div>

  <div class="mgrid ani" style="animation-delay:.06s">
    <div class="mcard">
      <div class="mchd" id="js-grn-hd" style="cursor:pointer;user-select:none">
        <span class="mcttl">🚚 Goods Received Notes</span>
        <span class="mccnt"><?= $totalGrns ?> GRN<?= $totalGrns!==1?'s':'' ?></span>
        <span class="mcsp"></span>
        <?php if ($canCreateGrn): ?>
          <a href="<?= BASE_URL ?>/purchase/grn/create" class="addbtn" style="font-size:10px;padding:3px 9px;margin-right:4px;text-decoration:none" onclick="event.stopPropagation()">+ New GRN</a>
        <?php endif; ?>
        <span class="chev open" id="js-grn-chev">▾</span>
      </div>
      <div id="js-grn-body">
        <div class="tbar">
          <div class="ftabs">
            <button type="button" class="pill on" onclick="grnFilter('all',this)">All <span style="font-size:9px;opacity:.7"><?= $totalGrns ?></span></button>
            <button type="button" class="pill" onclick="grnFilter('draft',this)">Draft <span style="font-size:9px;background:var(--sur2);color:var(--tx3);padding:0 4px;border-radius:4px"><?= $draftGrns ?></span></button>
            <button type="button" class="pill" onclick="grnFilter('confirmed',this)" style="color:var(--ok)">Confirmed <span style="font-size:9px;background:var(--okb);color:var(--ok);padding:0 4px;border-radius:4px"><?= $cnfmGrns ?></span></button>
          </div>
          <div class="tsrch">🔍<input type="text" id="js-grn-q" placeholder="GRN number, supplier…"></div>
        </div>
        <div style="overflow-x:auto">
          <table class="btbl">
            <thead><tr>
              <th>GRN Number</th><th>Supplier</th><th>GRN Date</th>
              <th>PO Ref</th><th>Items</th><th>Total Value</th>
              <th>Supplier Invoice</th><th>Status</th><th></th>
            </tr></thead>
            <tbody id="js-grn-tbody">
              <?php if (empty($grns)): ?>
                <tr><td colspan="9">
                  <div class="empty-state">
                    <div class="empty-state-ico">🚚</div>
                    <div class="empty-state-ttl">No GRNs yet</div>
                    <div class="empty-state-sub">Click "+ New GRN" to record goods received</div>
                  </div>
                </td></tr>
              <?php else: foreach ($grns as $g):
                $nSt = (int)($g['nStatus']??1);
                [$stL,$stC] = $grnStMap[$nSt] ?? ['Unknown',''];
                $rowCls = $nSt===3?'row-confirmed':'';
              ?>
                <tr class="<?= $rowCls ?>" data-status="<?= $nSt ?>">
                  <td><span class="pono"><?= htmlspecialchars($g['vGrnNumber']??'—') ?></span></td>
                  <td style="font-weight:600"><?= htmlspecialchars($g['vSupplierName']??'—') ?></td>
                  <td style="font-size:11px"><?= !empty($g['dGrnDate'])?date('d M Y',strtotime($g['dGrnDate'])):'—' ?></td>
                  <td><?= !empty($g['vPoNumber'])?'<a href="'.BASE_URL.'/purchase/orders/'.((int)$g['nPoId']).'/view" class="bno" style="text-decoration:none">'.htmlspecialchars($g['vPoNumber']).'</a>':'<span style="color:var(--tx3);font-size:10px">Ad-hoc</span>' ?></td>
                  <td style="text-align:center"><?= (int)($g['nItemCount']??0) ?></td>
                  <td><span style="font-family:monospace;font-weight:700">₹<?= number_format((float)($g['nTotalAmt']??0),0) ?></span></td>
                  <td style="font-size:11px;color:var(--tx3)"><?= htmlspecialchars($g['vSupplierInvoiceNo']??'—') ?></td>
                  <td><span class="ast <?= $stC ?>"><?= $stL ?></span></td>
                  <td>
                    <?php if ($nSt === 1 && $canCreateGrn): ?>
                      <div style="display:flex;gap:4px">
                        <a href="<?= BASE_URL ?>/purchase/grn/<?= (int)$g['nId'] ?>/edit" class="btn btns btn-xs">✏️</a>
                        <button class="btn btn-xs js-confirm-grn"
                                data-id="<?= (int)$g['nId'] ?>"
                                data-no="<?= htmlspecialchars($g['vGrnNumber']??'', ENT_QUOTES) ?>"
                                style="background:var(--ok);color:#fff;border-color:var(--ok)">✅ Confirm</button>
                      </div>
                    <?php else: ?>
                      <a href="<?= BASE_URL ?>/purchase/grn/<?= (int)$g['nId'] ?>/view" class="btn btns btn-xs">👁 View</a>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- RIGHT PANEL: GRN-specific actions -->
    <div class="rp">
      <div class="mcard">
        <div class="rphd active js-collapse" data-target="rpbd-grn-qa">
          <span style="font-size:14px">⚡</span>
          <span class="rpttl">GRN Actions</span>
          <span class="chev open">▾</span>
        </div>
        <div class="rpbd open" id="rpbd-grn-qa">
          <?php if ($canCreateGrn): ?>
          <a href="<?= BASE_URL ?>/purchase/grn/create" class="inv-qb" style="text-decoration:none">
            <div class="inv-qbi">🚚</div>
            <div><div class="inv-qbl">New GRN</div><div class="inv-qbs">Receive goods from supplier</div></div>
          </a>
          <?php endif; ?>
          <button class="inv-qb" onclick="pmSwitch('grn-list',null); grnFilter('draft',null);"
                  <?= $draftGrns === 0 ? 'disabled style="opacity:.5;cursor:not-allowed"' : '' ?>>
            <div class="inv-qbi">✅</div>
            <div>
              <div class="inv-qbl">Confirm Draft GRNs</div>
              <div class="inv-qbs">
                <?php if ($draftGrns > 0): ?>
                  <?= $draftGrns ?> draft<?= $draftGrns !== 1 ? 's' : '' ?> — click to review
                <?php else: ?>
                  No drafts pending
                <?php endif; ?>
              </div>
            </div>
          </button>
          <button class="inv-qb" onclick="toast && toast('📤 Export GRN list — coming soon','ok')">
            <div class="inv-qbi">📤</div>
            <div><div class="inv-qbl">Export List</div><div class="inv-qbs">CSV / PDF</div></div>
          </button>
        </div>
      </div>

      <?php if ($draftGrns > 0): ?>
      <div class="mcard" style="background:var(--warnb);border-color:var(--warn)">
        <div style="padding:12px 13px;font-size:11px;color:var(--warn)">
          <div style="font-weight:700;margin-bottom:5px">⚠️ <?= $draftGrns ?> Draft<?= $draftGrns!==1?'s':'' ?> Pending</div>
          Inventory is <strong>not updated</strong> until GRN is confirmed. Confirm drafts to credit stock and generate invoices.
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div><!-- /screen-grn-list -->

<!-- ═══════════════════════════════════════════════════════════
     SCREEN: INVOICES
     ═══════════════════════════════════════════════════════════ -->
<div class="pm-screen <?= $activeTab==='invoices'?'pm-active':'' ?>" id="screen-invoices">

  <div class="krow ani">
    <div class="kcard on" style="cursor:pointer" onclick="invFilter('all',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico ks">🧾</div><span class="ast ci">all open</span></div>
      <div class="kval"><?= $unpaidInv + $overdueInv ?></div><div class="klbl">Open Invoices</div>
    </div>
    <div class="kcard" style="cursor:pointer" onclick="invFilter('unpaid',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico ke">💸</div><span class="ast cd">unpaid</span></div>
      <div class="kval"><?= $unpaidInv ?></div><div class="klbl">Unpaid</div>
    </div>
    <div class="kcard" style="cursor:pointer" onclick="invFilter('overdue',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico ka">⚠️</div><span class="ast cx">overdue</span></div>
      <div class="kval"><?= $overdueInv ?></div><div class="klbl">Overdue</div>
    </div>
    <div class="kcard" style="cursor:pointer" onclick="invFilter('paid',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico kg">✅</div><span class="ast ci">paid</span></div>
      <div class="kval"><?php
        $paidCnt=0; foreach($invoices as $iv){if((int)$iv['nStatus']===3)$paidCnt++;}
        echo $paidCnt;
      ?></div><div class="klbl">Paid</div>
    </div>
    <div class="kcard" style="cursor:default">
      <div class="ktop"><div class="kico kb">💰</div><span class="ast cd">payable</span></div>
      <div class="kval" style="font-size:16px"><?= $inr($totalPay) ?></div><div class="klbl">Total Payable</div>
    </div>
  </div>

  <div class="mgrid ani" style="animation-delay:.06s">
    <div class="mcard">
      <div class="mchd" id="js-inv-hd" style="cursor:pointer;user-select:none">
        <span class="mcttl">🧾 Purchase Invoices</span>
        <span class="mccnt"><?= count($invoices) ?> invoice<?= count($invoices)!==1?'s':'' ?></span>
        <span class="mcsp"></span>
        <span class="chev open" id="js-inv-chev">▾</span>
      </div>
      <div id="js-inv-body">
        <div class="tbar">
          <div class="ftabs">
            <button type="button" class="pill on" onclick="invFilter('all',this)">All</button>
            <button type="button" class="pill" onclick="invFilter('unpaid',this)" style="color:var(--warn)">Unpaid</button>
            <button type="button" class="pill" onclick="invFilter('overdue',this)" style="color:var(--err)">Overdue</button>
            <button type="button" class="pill" onclick="invFilter('paid',this)" style="color:var(--ok)">Paid</button>
          </div>
          <div class="tsrch">🔍<input type="text" id="js-inv-q" placeholder="GRN, supplier, invoice…"></div>
        </div>
        <div style="overflow-x:auto">
          <table class="btbl">
            <thead><tr>
              <th>Invoice No</th><th>GRN</th><th>Supplier</th>
              <th>Invoice Date</th><th>Due Date</th>
              <th style="text-align:right">Amount</th><th>Status</th><th></th>
            </tr></thead>
            <tbody id="js-inv-tbody">
              <?php if (empty($invoices)): ?>
                <tr><td colspan="8">
                  <div class="empty-state">
                    <div class="empty-state-ico">🧾</div>
                    <div class="empty-state-ttl">No invoices found</div>
                    <div class="empty-state-sub">Invoices are created automatically when a GRN is confirmed</div>
                  </div>
                </td></tr>
              <?php else: foreach ($invoices as $inv):
                [$stL,$stC] = $stLabel($inv);
                $isOvd = ($stL==='Overdue');
                $rowCls = match($stL){ 'Overdue'=>'row-overdue', 'Paid'=>'row-confirmed', default=>'' };
              ?>
                <tr class="<?= $rowCls ?>" data-inv-status="<?= htmlspecialchars($stL,ENT_QUOTES) ?>">
                  <td>
                    <?php if (!empty($inv['vInvoiceNo'])): ?>
                      <span class="bno"><?= htmlspecialchars($inv['vInvoiceNo']) ?></span>
                    <?php else: ?>
                      <span style="color:var(--tx3);font-size:10px">No invoice no.</span>
                    <?php endif; ?>
                  </td>
                  <td><span style="font-size:11px;font-family:'Instrument Sans',sans-serif;font-weight:700;color:var(--inf)"><?= htmlspecialchars($inv['vGrnNumber']??'—') ?></span></td>
                  <td style="font-weight:600"><?= htmlspecialchars($inv['vSupplierName']??'—') ?></td>
                  <td style="font-size:11px"><?= !empty($inv['dInvoiceDate'])?date('d M Y',strtotime($inv['dInvoiceDate'])):'—' ?></td>
                  <td style="font-size:11px;<?= $isOvd?'color:var(--err);font-weight:700':'' ?>">
                    <?= !empty($inv['dDueDate'])?date('d M Y',strtotime($inv['dDueDate'])):'—' ?>
                    <?php if ($isOvd): ?> ⚠<?php endif; ?>
                  </td>
                  <td style="text-align:right;font-family:monospace;font-weight:700">₹<?= number_format((float)$inv['nTotalAmt'],0) ?></td>
                  <td><span class="ast <?= $stC ?>"><?= $stL ?></span></td>
                  <td>
                    <?php if ((int)$inv['nStatus'] === 1): ?>
                      <button class="btn btnok btn-xs js-mark-paid"
                              data-id="<?= (int)$inv['nId'] ?>"
                              data-amt="₹<?= number_format((float)$inv['nTotalAmt'],0) ?>">Mark Paid</button>
                    <?php elseif (!empty($inv['nGrnId'])): ?>
                      <a href="<?= BASE_URL ?>/purchase/grn/<?= (int)$inv['nGrnId'] ?>/view"
                         class="btn btns btn-xs" title="View linked GRN">👁 View</a>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- RIGHT PANEL: Invoice-specific actions -->
    <div class="rp">
      <div class="mcard">
        <div class="rphd active js-collapse" data-target="rpbd-inv-qa">
          <span style="font-size:14px">⚡</span>
          <span class="rpttl">Actions</span>
          <span class="chev open">▾</span>
        </div>
        <div class="rpbd open" id="rpbd-inv-qa">
          <button class="inv-qb" onclick="toast && toast('💳 Select an invoice to mark paid','ok')">
            <div class="inv-qbi">💳</div>
            <div><div class="inv-qbl">Mark Invoice Paid</div><div class="inv-qbs">Phase 1: full payment only</div></div>
          </button>
          <button class="inv-qb" onclick="toast && toast('📤 Export — coming soon','ok')">
            <div class="inv-qbi">📤</div>
            <div><div class="inv-qbl">Export List</div><div class="inv-qbs">CSV / PDF for accountant</div></div>
          </button>
          <button class="inv-qb" onclick="invFilter('overdue',null)">
            <div class="inv-qbi">📊</div>
            <div><div class="inv-qbl">View Overdue</div><div class="inv-qbs"><?= $overdueInv ?> overdue invoice<?= $overdueInv!==1?'s':'' ?></div></div>
          </button>
        </div>
      </div>

      <div class="mcard" style="background:var(--infb);border-color:var(--inf)">
        <div style="padding:12px 13px;font-size:11px;color:var(--inf)">
          <div style="font-weight:700;margin-bottom:5px">ℹ️ Payment — Phase 1</div>
          Phase 1 supports <strong>full payment</strong> only (unpaid → paid).<br><br>
          Partial payment tracking requires a schema migration — planned for Phase 2.
        </div>
      </div>
    </div>
  </div>
</div><!-- /screen-invoices -->

<!-- ═══════════════════════════════════════════════════════════
     SCREEN: RETURNS
     ═══════════════════════════════════════════════════════════ -->
<div class="pm-screen <?= $activeTab==='returns'?'pm-active':'' ?>" id="screen-returns">

  <div class="krow ani" style="grid-template-columns:repeat(4,1fr)">
    <div class="kcard on" style="cursor:pointer" onclick="retFilter('all',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico ks">↩️</div><div class="ktrend up">all</div></div>
      <div class="kval"><?= $totalRets ?></div><div class="klbl">All Returns</div>
    </div>
    <div class="kcard" style="cursor:pointer" onclick="retFilter('pending',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico ka">⏳</div><div class="ktrend dn">pending</div></div>
      <div class="kval"><?= $pendRet ?></div><div class="klbl">Pending</div>
    </div>
    <div class="kcard" style="cursor:pointer" onclick="retFilter('confirmed',null);this.parentNode.querySelectorAll('.kcard').forEach(function(c){c.classList.remove('on')});this.classList.add('on')">
      <div class="ktop"><div class="kico kg">✅</div><div class="ktrend up">done</div></div>
      <div class="kval"><?= $cnfmRet ?></div><div class="klbl">Confirmed</div>
    </div>
    <div class="kcard" style="cursor:default">
      <div class="ktop"><div class="kico kb">💰</div><div class="ktrend up">value</div></div>
      <div class="kval" style="font-size:17px"><?= $inr($retValue) ?></div><div class="klbl">Return Value</div>
    </div>
  </div>

  <div class="mgrid ani" style="animation-delay:.06s">
    <div class="mcard">
      <div class="mchd" id="js-ret-hd" style="cursor:pointer;user-select:none">
        <span class="mcttl">↩️ Purchase Returns</span>
        <span class="mccnt"><?= $totalRets ?> return<?= $totalRets!==1?'s':'' ?></span>
        <span class="mcsp"></span>
        <span class="chev open" id="js-ret-chev">▾</span>
      </div>
      <div id="js-ret-body">
        <div class="tbar">
          <div class="ftabs">
            <button type="button" class="pill on" onclick="retFilter('all',this)">All <span style="font-size:9px;opacity:.7"><?= $totalRets ?></span></button>
            <button type="button" class="pill" onclick="retFilter('pending',this)" style="<?= $pendRet?'color:var(--warn)':'' ?>">Pending <span style="font-size:9px;background:var(--warnb);color:var(--warn);padding:0 4px;border-radius:4px"><?= $pendRet ?></span></button>
            <button type="button" class="pill" onclick="retFilter('confirmed',this)" style="color:var(--ok)">Confirmed <span style="font-size:9px;background:var(--okb);color:var(--ok);padding:0 4px;border-radius:4px"><?= $cnfmRet ?></span></button>
          </div>
          <div class="tsrch">🔍<input type="text" id="js-ret-q" placeholder="Return no., supplier…"></div>
        </div>
        <div style="overflow-x:auto">
          <table class="btbl">
            <thead><tr>
              <th>Return No</th><th>Supplier</th><th>GRN Ref</th>
              <th>Return Date</th><th>Reason</th><th>Items</th>
              <th>Total Value</th><th>Status</th>
              <?php if ($canReturn): ?><th></th><?php endif; ?>
            </tr></thead>
            <tbody id="js-ret-tbody">
              <?php if (empty($returns)): ?>
                <tr><td colspan="9">
                  <div class="empty-state">
                    <div class="empty-state-ico">↩️</div>
                    <div class="empty-state-ttl">No returns found</div>
                    <div class="empty-state-sub">Purchase returns are raised against confirmed GRNs</div>
                  </div>
                </td></tr>
              <?php else: foreach ($returns as $r):
                $nSt = (int)$r['nStatus'];
                $stM = [1=>['Pending','ip'], 2=>['Confirmed','ci'], 0=>['Cancelled','cx']];
                [$stL,$stC] = $stM[$nSt] ?? ['Unknown',''];
                $rowCls = $nSt===1?'row-warn':($nSt===2?'row-confirmed':'');
              ?>
                <tr class="<?= $rowCls ?>" data-ret-status="<?= $nSt ?>">
                  <td>
                    <button class="btn btns btn-xs js-view-ret" style="font-family:monospace;font-weight:700"
                            data-id="<?= (int)$r['nId'] ?>">
                      <?= htmlspecialchars($r['vReturnNo']) ?>
                    </button>
                  </td>
                  <td style="font-weight:600"><?= htmlspecialchars($r['vSupplierName']) ?></td>
                  <td>
                    <a href="<?= BASE_URL ?>/purchase/grn/<?= (int)$r['nGrnId'] ?>/view"
                       class="bno" style="text-decoration:none">
                      <?= htmlspecialchars($r['vGrnNumber']) ?>
                    </a>
                  </td>
                  <td style="font-size:11px"><?= date('d M Y',strtotime($r['dReturnDate'])) ?></td>
                  <td style="font-size:11px;max-width:160px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                    <?= htmlspecialchars($r['vReason']) ?>
                  </td>
                  <td style="text-align:center"><?= (int)($r['nItemCount']??0) ?></td>
                  <td><span style="font-family:monospace;font-weight:700;color:var(--warn)">₹<?= number_format((float)$r['nTotalAmt'],0) ?></span></td>
                  <td><span class="ast <?= $stC ?>"><?= $stL ?></span></td>
                  <?php if ($canReturn): ?>
                  <td>
                    <?php if ($nSt === 1): ?>
                      <div style="display:flex;gap:4px">
                        <button class="btn btnp btn-xs js-confirm-ret"
                                data-id="<?= (int)$r['nId'] ?>"
                                data-no="<?= htmlspecialchars($r['vReturnNo'],ENT_QUOTES) ?>">Confirm</button>
                        <button class="btn btns btn-xs js-cancel-ret"
                                data-id="<?= (int)$r['nId'] ?>"
                                style="color:var(--err)">✕</button>
                      </div>
                    <?php else: ?>
                      <button class="btn btns btn-xs js-view-ret" data-id="<?= (int)$r['nId'] ?>">👁 View</button>
                    <?php endif; ?>
                  </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- RIGHT PANEL: Returns-specific actions -->
    <div class="rp">
      <div class="mcard">
        <div class="rphd active js-collapse" data-target="rpbd-ret-qa">
          <span style="font-size:14px">⚡</span>
          <span class="rpttl">Actions</span>
          <span class="chev open">▾</span>
        </div>
        <div class="rpbd open" id="rpbd-ret-qa">
          <button class="inv-qb" onclick="toast && toast('↩️ Select a confirmed GRN to create return','ok')">
            <div class="inv-qbi">↩️</div>
            <div><div class="inv-qbl">New Purchase Return</div><div class="inv-qbs">Must link to a confirmed GRN</div></div>
          </button>
          <button class="inv-qb" onclick="toast && toast('📤 Export — coming soon','ok')">
            <div class="inv-qbi">📤</div>
            <div><div class="inv-qbl">Export List</div><div class="inv-qbs">CSV for credit note reconciliation</div></div>
          </button>
        </div>
      </div>

      <div class="mcard" style="background:var(--infb);border-color:var(--inf)">
        <div style="padding:12px 13px;font-size:11px;color:var(--inf)">
          <div style="font-weight:700;margin-bottom:6px">ℹ️ Confirm Return Flow</div>
          <div style="line-height:1.7">
            Runs <code style="background:rgba(30,95,170,.1);padding:1px 4px;border-radius:4px;font-size:10px">PurchaseService::confirmReturn()</code>:<br>
            • Validates qty ≤ tbl_batches.nQtyAvailable<br>
            • Decrements nQtyAvailable in tbl_batches<br>
            • Inserts tbl_stock_ledger (vMovementType='return')<br>
            • Sets nStatus = 2 — all in one transaction
          </div>
        </div>
      </div>
    </div>
  </div>
</div><!-- /screen-returns -->

<style>
/* ── Screen switcher ─────────────────────────────────────── */
.pm-screen { display: none; flex-direction: column; gap: 14px; }
.pm-screen.pm-active { display: flex; }

/* ── vbar (value bar) ────────────────────────────────────── */
.vbar { background: var(--sur); border-radius: 13px; border: 1px solid var(--bdl); box-shadow: 0 1px 3px rgba(24,36,58,.05); display: flex; overflow: hidden; }
.vi   { flex: 1; padding: 13px 18px; border-right: 1px solid var(--bdl); }
.vi:last-child { border-right: none; }
.vilbl { font-size: 9.5px; font-weight: 700; color: var(--tx3); text-transform: uppercase; letter-spacing: .5px; margin-bottom: 4px; }
.vival { font-size: 18px; font-weight: 700; color: var(--tx); }
.visub { font-size: 10px; color: var(--tx3); margin-top: 2px; }

/* ── Right panel open/close ──────────────────────────────── */
.rpbd { display: none; padding: 10px 13px; }
.rpbd.open { display: block; }
.rphd.active .chev { transform: rotate(0deg) !important; }
.rphd:not(.active) .chev { transform: rotate(-90deg) !important; }

/* ── aitem / alert items ─────────────────────────────────── */
.aitem { display: flex; align-items: flex-start; gap: 9px; padding: 8px 0; border-bottom: 1px solid var(--bdl); }
.aitem:last-child { border-bottom: none; padding-bottom: 0; }
.aico { width: 26px; height: 26px; border-radius: 7px; display: flex; align-items: center; justify-content: center; font-size: 13px; flex-shrink: 0; }
.aico.err  { background: var(--errb); }
.aico.warn { background: var(--warnb); }
.aico.inf  { background: var(--infb); }
.anm { font-size: 11.5px; font-weight: 600; color: var(--tx); }
.amt { font-size: 10px; color: var(--tx3); margin-top: 1px; }

/* ── modetabs ────────────────────────────────────────────── */
.modetabs { display: flex; gap: 4px; background: var(--sur); border-radius: 11px; border: 1px solid var(--bdl); padding: 4px; box-shadow: 0 1px 3px rgba(24,36,58,.05); }
.modetab { padding: 6px 14px; font-size: 12px; font-weight: 600; border-radius: 8px; border: none; background: transparent; cursor: pointer; color: var(--tx3); transition: all .15s; display: flex; align-items: center; gap: 5px; white-space: nowrap; font-family: 'DM Sans', sans-serif; }
.modetab:hover { background: var(--sur2); color: var(--tx); }
.modetab.on { background: var(--p); color: #fff; box-shadow: 0 2px 8px rgba(45,95,166,.3); }
.tbdg { font-size: 9px; font-weight: 700; padding: 1px 5px; border-radius: 8px; background: rgba(255,255,255,.25); color: inherit; }
.modetab:not(.on) .tbdg { background: var(--sur3); color: var(--tx3); }

/* ── rpbdg ────────────────────────────────────────────────── */
.rpbdg { font-size: 9px; font-weight: 700; padding: 1px 6px; border-radius: 20px; }
</style>

<script>
(function () {
  'use strict';

  /* ── Screen switcher ─────────────────────────────── */
  var SCREENS = ['dashboard','po-list','grn-list','invoices','returns'];

  window.pmSwitch = function (name, tabEl) {
    SCREENS.forEach(function (s) {
      var el = document.getElementById('screen-' + s);
      if (el) el.classList.toggle('pm-active', s === name);
    });
    document.querySelectorAll('#js-modetabs .modetab').forEach(function (btn, i) {
      btn.classList.toggle('on', SCREENS[i] === name);
    });
    if (tabEl) {
      document.querySelectorAll('#js-modetabs .modetab').forEach(function (b) { b.classList.remove('on'); });
      tabEl.classList.add('on');
    }
    // Update URL without reload so back-nav works
    if (window.history && window.history.replaceState) {
      var url = new URL(window.location.href);
      url.searchParams.set('tab', name);
      window.history.replaceState(null, '', url.toString());
    }
  };

  /* ── Collapsible sections ────────────────────────── */
  function toggleBodyChev(hdId, bodyId, chevId) {
    var hd   = document.getElementById(hdId);
    var body = document.getElementById(bodyId);
    var chev = document.getElementById(chevId);
    if (!hd || !body) return;
    hd.addEventListener('click', function (e) {
      if (e.target.closest('a,button')) return;
      var hidden = body.style.display === 'none';
      body.style.display = hidden ? '' : 'none';
      if (chev) chev.classList.toggle('open', hidden);
    });
  }
  toggleBodyChev('js-dash-hd', 'js-dash-body', 'js-dash-chev');
  toggleBodyChev('js-po-hd',   'js-po-body',   'js-po-chev');
  toggleBodyChev('js-grn-hd',  'js-grn-body',  'js-grn-chev');
  toggleBodyChev('js-inv-hd',  'js-inv-body',  'js-inv-chev');
  toggleBodyChev('js-ret-hd',  'js-ret-body',  'js-ret-chev');

  /* ── Right panel collapses ───────────────────────── */
  document.querySelectorAll('.js-collapse').forEach(function (hd) {
    hd.addEventListener('click', function () {
      var body = document.getElementById(this.dataset.target);
      var chev = this.querySelector('.chev');
      if (!body) return;
      var isOpen = body.classList.toggle('open');
      if (chev) chev.classList.toggle('open', isOpen);
      this.classList.toggle('active', isOpen);
    });
  });

  /* ── Dashboard tab switcher ──────────────────────── */
  var dashCounts = {
    pos:     <?= count($recentPos) ?>,
    grns:    <?= count($recentGrns) ?>,
    invoices:<?= count($recentInvs) ?>
  };
  window.dashTab = function (tab, el) {
    document.querySelectorAll('#js-dash-tabs .pill').forEach(function (p) { p.classList.remove('on'); });
    if (el) el.classList.add('on');
    var tbls = { pos: 'dash-pos-tbl', grns: 'dash-grns-tbl', invoices: 'dash-invs-tbl' };
    Object.keys(tbls).forEach(function (k) {
      var t = document.getElementById(tbls[k]);
      if (t) t.style.display = (k === tab) ? '' : 'none';
    });
    var cnt = document.getElementById('js-dash-cnt');
    if (cnt) cnt.textContent = 'Showing ' + (dashCounts[tab] || 0) + ' records';
  };

  /* ── PO client-side filter ───────────────────────── */
  var poFilterMap = { draft: [1], sent: [2], partial: [3], received: [4] };
  window.poFilter = function (val, el) {
    document.querySelectorAll('#js-po-filter-tabs .pill').forEach(function (p) {
      p.classList.remove('on');
      if (p.textContent.toLowerCase().trim().indexOf(val) === 0 || (val === 'all' && p.textContent.trim().indexOf('All') === 0)) p.classList.add('on');
    });
    if (el) { document.querySelectorAll('#js-po-filter-tabs .pill').forEach(function (p) { p.classList.remove('on'); }); el.classList.add('on'); }
    document.querySelectorAll('#js-po-tbody tr').forEach(function (tr) {
      var nSt = parseInt(tr.dataset.status || '0', 10);
      tr.style.display = (val === 'all' || (poFilterMap[val] && poFilterMap[val].includes(nSt))) ? '' : 'none';
    });
  };

  /* ── GRN client-side filter ──────────────────────── */
  window.grnFilter = function (val, el) {
    document.querySelectorAll('#screen-grn-list .ftabs .pill').forEach(function (p) {
      p.classList.remove('on');
    });
    if (el) {
      el.classList.add('on');
    } else {
      document.querySelectorAll('#screen-grn-list .ftabs .pill').forEach(function (p) {
        var t = p.textContent.toLowerCase().trim();
        if (t.indexOf(val) === 0) p.classList.add('on');
      });
    }
    document.querySelectorAll('#js-grn-tbody tr').forEach(function (tr) {
      var nSt = parseInt(tr.dataset.status || '0', 10);
      var show = val === 'all'
               || (val === 'draft'     && nSt === 1)
               || (val === 'confirmed' && nSt === 3);
      tr.style.display = show ? '' : 'none';
    });
  };

  /* ── Invoice client-side filter ─────────────────── */
  window.invFilter = function (val, el) {
    document.querySelectorAll('#screen-invoices .ftabs .pill').forEach(function (p) {
      p.classList.remove('on');
      var t = p.textContent.toLowerCase().trim();
      if ((val === 'all' && t === 'all') || (val === 'unpaid' && t === 'unpaid') || (val === 'overdue' && t === 'overdue') || (val === 'paid' && t === 'paid')) p.classList.add('on');
    });
    if (el) { document.querySelectorAll('#screen-invoices .ftabs .pill').forEach(function (p) { p.classList.remove('on'); }); el.classList.add('on'); }
    document.querySelectorAll('#js-inv-tbody tr').forEach(function (tr) {
      var st = (tr.dataset.invStatus || '').toLowerCase();
      var show = val === 'all'
               || (val === 'unpaid'  && st === 'unpaid')
               || (val === 'overdue' && st === 'overdue')
               || (val === 'paid'    && st === 'paid');
      tr.style.display = show ? '' : 'none';
    });
  };

  /* ── Invoice search ──────────────────────────────── */
  var invQ = document.getElementById('js-inv-q');
  if (invQ) {
    invQ.addEventListener('input', function () {
      var v = this.value.toLowerCase();
      document.querySelectorAll('#js-inv-tbody tr').forEach(function (tr) {
        tr.style.display = (!v || tr.textContent.toLowerCase().includes(v)) ? '' : 'none';
      });
    });
  }

  /* ── Returns search ──────────────────────────────── */
  var retQ = document.getElementById('js-ret-q');
  if (retQ) {
    retQ.addEventListener('input', function () {
      var v = this.value.toLowerCase().trim();
      document.querySelectorAll('#js-ret-tbody tr').forEach(function (tr) {
        var nSt = parseInt(tr.dataset.retStatus || '0', 10);
        var activeFilter = ''; 
        document.querySelectorAll('#screen-returns .ftabs .pill').forEach(function(p){
          if (p.classList.contains('on')) activeFilter = p.textContent.toLowerCase().trim();
        });
        var matchSearch = !v || tr.textContent.toLowerCase().includes(v);
        var matchFilter = activeFilter === '' || activeFilter.indexOf('all') === 0
               || (activeFilter.indexOf('pending')   === 0 && nSt === 1)
               || (activeFilter.indexOf('confirmed') === 0 && nSt === 2);
        tr.style.display = (matchSearch && matchFilter) ? '' : 'none';
      });
    });
  }

  /* ── Returns client-side filter ─────────────────── */
  window.retFilter = function (val, el) {
    document.querySelectorAll('#screen-returns .ftabs .pill').forEach(function (p) {
      p.classList.remove('on');
    });
    if (el) {
      el.classList.add('on');
    } else {
      document.querySelectorAll('#screen-returns .ftabs .pill').forEach(function (p) {
        var t = p.textContent.toLowerCase().trim();
        if (t.indexOf(val) === 0) p.classList.add('on');
      });
    }
    var retSearchVal = (document.getElementById('js-ret-q') ? document.getElementById('js-ret-q').value : '').toLowerCase().trim();
    document.querySelectorAll('#js-ret-tbody tr').forEach(function (tr) {
      var nSt = parseInt(tr.dataset.retStatus || '0', 10);
      var matchFilter = val === 'all'
               || (val === 'pending'   && nSt === 1)
               || (val === 'confirmed' && nSt === 2);
      var matchSearch = !retSearchVal || tr.textContent.toLowerCase().includes(retSearchVal);
      tr.style.display = (matchFilter && matchSearch) ? '' : 'none';
    });
  };

  /* ── Return detail modal ─────────────────────────── */
  var retModal      = null;
  var retModalTitle = null;
  var retModalBody  = null;

  function buildRetModal() {
    if (retModal) return;
    retModal = document.createElement('div');
    retModal.style.cssText = 'display:none;position:fixed;inset:0;z-index:900;background:rgba(0,0,0,.45);overflow-y:auto';
    retModal.innerHTML =
      '<div style="max-width:680px;margin:40px auto;background:var(--sur);border-radius:12px;box-shadow:0 8px 40px rgba(0,0,0,.25);overflow:hidden">'
      + '<div class="mchd" style="padding:14px 16px;display:flex;align-items:center;gap:8px">'
      + '<span class="mcttl" id="ret-modal-title">Return Details</span>'
      + '<span class="mcsp"></span>'
      + '<button id="ret-modal-close" style="background:none;border:none;font-size:18px;cursor:pointer;color:var(--tx3)">✕</button>'
      + '</div>'
      + '<div id="ret-modal-body" style="padding:14px 16px 20px"></div>'
      + '</div>';
    document.body.appendChild(retModal);
    retModalTitle = document.getElementById('ret-modal-title');
    retModalBody  = document.getElementById('ret-modal-body');
    document.getElementById('ret-modal-close').addEventListener('click', function () { retModal.style.display = 'none'; });
    retModal.addEventListener('click', function (e) { if (e.target === retModal) retModal.style.display = 'none'; });
  }

  function escHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c];
    });
  }

  var RET_ST = { 1:['Pending','ip'], 2:['Confirmed','ci'], 0:['Cancelled','cx'] };

  function openRetModal(id) {
    buildRetModal();
    retModalBody.innerHTML = '<div style="padding:20px;text-align:center;color:var(--tx3)">Loading…</div>';
    retModal.style.display = '';
    fetch(BASE_URL + '/purchase/return/' + id + '/detail', {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (!res.success) { retModalBody.innerHTML = '<div style="padding:20px;color:var(--err)">Could not load return details.</div>'; return; }
      var r   = res.return;
      var st  = RET_ST[parseInt(r.nStatus, 10)] || ['Unknown',''];
      var rows = (r.items || []).map(function (it) {
        return '<tr>'
          + '<td><div style="font-weight:600">' + escHtml(it.vBrandName || it.vGenericName || '') + '</div>'
          + '<div style="font-size:10px;color:var(--tx3)">' + escHtml(it.vGenericName || '') + '</div></td>'
          + '<td style="text-align:center">' + escHtml(it.vBatchNo || '—') + '</td>'
          + '<td style="text-align:center">' + (parseFloat(it.nQtyReturned) || 0) + '</td>'
          + '<td style="text-align:right;font-family:monospace">₹' + (parseFloat(it.nPurchaseRate) || 0).toFixed(2) + '</td>'
          + '<td style="text-align:right;font-family:monospace;font-weight:700;color:var(--warn)">₹' + (parseFloat(it.nTotalAmt) || 0).toFixed(2) + '</td>'
          + '</tr>';
      }).join('');
      retModalTitle.textContent = 'Return — ' + (r.vReturnNo || '#' + r.nId);
      retModalBody.innerHTML =
        '<div class="frow3" style="margin-bottom:12px">'
        + '<div><div class="dt-lbl">Supplier</div><div class="dt-val" style="font-weight:600">' + escHtml(r.vSupplierName || '—') + '</div></div>'
        + '<div><div class="dt-lbl">GRN Ref</div><div class="dt-val">' + escHtml(r.vGrnNumber || '—') + '</div></div>'
        + '<div><div class="dt-lbl">Return Date</div><div class="dt-val">' + escHtml((r.dReturnDate || '').substring(0,10)) + '</div></div>'
        + '</div>'
        + '<div style="margin-bottom:10px"><div class="dt-lbl">Reason</div><div class="dt-val">' + escHtml(r.vReason || '—') + '</div></div>'
        + '<div style="margin-bottom:12px"><span class="ast ' + st[1] + '">' + st[0] + '</span>'
        + ' <span style="font-size:11px;color:var(--tx3);margin-left:6px">Total: <strong style="color:var(--warn)">₹' + parseFloat(r.nTotalAmt || 0).toLocaleString('en-IN') + '</strong></span></div>'
        + '<div style="overflow-x:auto"><table class="btbl">'
        + '<thead><tr><th>Drug</th><th style="text-align:center">Batch</th><th style="text-align:center">Qty Returned</th><th style="text-align:right">Rate</th><th style="text-align:right">Amount</th></tr></thead>'
        + '<tbody>' + (rows || '<tr><td colspan="5" style="text-align:center;padding:14px;color:var(--tx3)">No items</td></tr>') + '</tbody>'
        + '</table></div>';
    })
    .catch(function () { retModalBody.innerHTML = '<div style="padding:20px;color:var(--err)">Network error.</div>'; });
  }

  /* ── GRN Confirm (AJAX) ──────────────────────────── */
  /* ── Invoice Mark Paid (AJAX) ────────────────────── */
  /* ── Returns Confirm/Cancel (AJAX) ──────────────── */
  function ajaxPost(url, onSuccess) {
    fetch(url, {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'csrf_token=' + encodeURIComponent(typeof CSRF_TOKEN !== 'undefined' ? CSRF_TOKEN : (window.CSRF_TOKEN || ''))
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.success) {
        if (typeof toast === 'function') toast(res.message || 'Done', 'ok');
        setTimeout(function () { window.location.reload(); }, 1000);
      } else {
        if (typeof toast === 'function') toast(res.message || 'Failed.', 'err');
      }
    })
    .catch(function () { if (typeof toast === 'function') toast('Network error.', 'err'); });
  }

  document.addEventListener('click', function (e) {
    /* GRN Confirm */
    var gBtn = e.target.closest('.js-confirm-grn');
    if (gBtn) {
      if (!confirm('Confirm GRN ' + gBtn.dataset.no + '?\n\nThis will update inventory and create an invoice.')) return;
      ajaxPost(BASE_URL + '/purchase/grn/' + gBtn.dataset.id + '/confirm');
    }
    /* Mark Invoice Paid */
    var iBtn = e.target.closest('.js-mark-paid');
    if (iBtn) {
      if (!confirm('Mark invoice as PAID (' + iBtn.dataset.amt + ')?\n\nThis action cannot be undone.')) return;
      iBtn.disabled = true; iBtn.textContent = '…';
      ajaxPost(BASE_URL + '/purchase/invoice/' + iBtn.dataset.id + '/pay');
    }
    /* Return Confirm */
    var rBtn = e.target.closest('.js-confirm-ret');
    if (rBtn) {
      if (!confirm('Confirm return ' + rBtn.dataset.no + '?\n\nThis will decrement stock from the batch.')) return;
      ajaxPost(BASE_URL + '/purchase/return/' + rBtn.dataset.id + '/confirm');
    }
    /* Return View Detail */
    var rvBtn = e.target.closest('.js-view-ret');
    if (rvBtn) { openRetModal(rvBtn.dataset.id); return; }
    /* Return Cancel */
    var rcBtn = e.target.closest('.js-cancel-ret');
    if (rcBtn) {
      if (!confirm('Cancel this return?')) return;
      ajaxPost(BASE_URL + '/purchase/return/' + rcBtn.dataset.id + '/cancel');
    }
  });

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>
