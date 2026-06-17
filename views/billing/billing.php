<?php
// app/Views/billing/index.php
declare(strict_types=1);

$title  = 'Billing / POS';
$module = 'billing';

// Initial screen — from query string (e.g. ?view=held) or default to dashboard
$validScreens = ['dashboard', 'pos', 'hold', 'verify', 'payment', 'delivery', 'bills', 'cancel', 'settings', 'history'];
$initScreen   = 'dashboard';
if (!empty($_GET['view']) && in_array($_GET['view'], $validScreens, true)) {
    $view = $_GET['view'];
    // map legacy ?view= names to screen ids
    $screenMap = ['history' => 'bills', 'held' => 'hold'];
    $initScreen = htmlspecialchars($screenMap[$view] ?? $view, ENT_QUOTES);
}

ob_start();
?>

<!-- ── Page header + tab switcher ────────────────────────────────────────── -->
<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px" class="ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>">Home</a>
      <span class="sep">›</span>
      <span>Sales</span>
      <span class="sep">›</span>
      <span>Billing / POS</span>
    </div>
    <div class="pg-title">🛒 Billing / POS <span class="pg-tag">PM-05</span></div>
  </div>
  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
    <div class="modetabs" id="modetabs">
      <button class="modetab" id="tab-dashboard" onclick="showScreen('dashboard',this)">📊 Dashboard</button>
      <button class="modetab" id="tab-pos"       onclick="showScreen('pos',this)">🛒 New Bill</button>
      <button class="modetab" id="tab-hold"      onclick="showScreen('hold',this)">⏸️ Held <span class="tbdg" id="badge-held">0</span></button>
      <button class="modetab" id="tab-verify"    onclick="showScreen('verify',this)">🔍 Verify <span class="tbdg" id="badge-verify">0</span></button>
      <button class="modetab" id="tab-payment"   onclick="showScreen('payment',this)">💰 Payment <span class="tbdg" id="badge-payment">0</span></button>
      <button class="modetab" id="tab-delivery"  onclick="showScreen('delivery',this)">📤 Delivery <span class="tbdg" id="badge-delivery">0</span></button>
      <button class="modetab" id="tab-bills"     onclick="showScreen('bills',this)">🧾 Bills</button>
    </div>
    <button class="btn btnp" onclick="showScreen('pos',document.getElementById('tab-pos'))">+ New Bill</button>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════
     SCREEN 1 — DASHBOARD
     ══════════════════════════════════════════════════════ -->
<div class="screen" id="screen-dashboard">

  <!-- KPI Cards -->
  <div class="krow ani" style="animation-delay:.04s">
    <div class="kcard" id="kpi-bills" onclick="showScreen('bills',document.getElementById('tab-bills'))">
      <div class="ktop"><div class="kico ks">🧾</div><div class="ktrend up" id="kpi-bills-trend">today</div></div>
      <div class="kval" id="kpi-bills-val">—</div>
      <div class="klbl">Bills Today</div>
    </div>
    <div class="kcard" id="kpi-held" onclick="showScreen('hold',document.getElementById('tab-hold'))">
      <div class="ktop"><div class="kico ka">⏸️</div><div class="ktrend dn">held</div></div>
      <div class="kval" id="kpi-held-val">—</div>
      <div class="klbl">Held Bills</div>
    </div>
    <div class="kcard" id="kpi-verify" onclick="showScreen('verify',document.getElementById('tab-verify'))">
      <div class="ktop"><div class="kico kb">🔍</div><div class="ktrend up">queue</div></div>
      <div class="kval" id="kpi-verify-val">—</div>
      <div class="klbl">Awaiting Verification</div>
    </div>
    <div class="kcard" id="kpi-delivery" onclick="showScreen('delivery',document.getElementById('tab-delivery'))">
      <div class="ktop"><div class="kico kg">📤</div><div class="ktrend up">ready</div></div>
      <div class="kval" id="kpi-delivery-val">—</div>
      <div class="klbl">Ready for Delivery</div>
    </div>
    <div class="kcard">
      <div class="ktop"><div class="kico ke">💸</div><div class="ktrend dn">due</div></div>
      <div class="kval" id="kpi-partial-val">—</div>
      <div class="klbl">Partial Payments</div>
    </div>
  </div>

  <!-- Value bar -->
  <div class="vbar ani" style="animation-delay:.08s">
    <div class="vi"><div class="vilbl">Today&rsquo;s Sales</div><div class="vival" id="stat-sales">₹0</div><div class="visub" id="stat-sales-sub">Loading…</div></div>
    <div class="vi"><div class="vilbl">Pending Receivables</div><div class="vival" style="color:var(--err)" id="stat-recv">₹0</div><div class="visub" id="stat-recv-sub">&nbsp;</div></div>
    <div class="vi"><div class="vilbl">Verified Today</div><div class="vival" style="color:var(--ph)" id="stat-verified">—</div><div class="visub">verification queue</div></div>
    <div class="vi"><div class="vilbl">Delivered Today</div><div class="vival" style="color:var(--ok)" id="stat-delivered">—</div><div class="visub">fully handed over</div></div>
  </div>

  <!-- Bill state machine -->
  <div class="mcard ani" style="animation-delay:.1s">
    <div class="mchd" onclick="toggleSection('flowBody','flowChev')">
      <span class="mcttl">🔄 Bill State Machine — 12 States</span>
      <span class="mccnt">Live workflow</span>
      <span class="mcsp"></span>
      <span class="chev" id="flowChev">▾</span>
    </div>
    <div id="flowBody" style="padding:14px 16px;display:none;flex-direction:column;gap:10px">
      <div class="flow-strip">
        <div class="fs-step done"><div class="fs-num">1</div><div class="fs-lbl">Draft</div></div>
        <div class="fs-step done"><div class="fs-num">2</div><div class="fs-lbl">Billing</div></div>
        <div class="fs-step cur"><div class="fs-num">3</div><div class="fs-lbl">Verify <span style="font-size:9px;color:var(--ph)">opt</span></div></div>
        <div class="fs-step"><div class="fs-num">4</div><div class="fs-lbl">Payment</div></div>
        <div class="fs-step"><div class="fs-num">5</div><div class="fs-lbl">Delivery <span style="font-size:9px;color:var(--ph)">opt</span></div></div>
        <div class="fs-step"><div class="fs-num">6</div><div class="fs-lbl">Complete</div></div>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;font-size:11px;padding-top:4px">
        <span class="bill-state-pill bs-draft">DRAFT</span>
        <span class="bill-state-pill bs-billing">BILLING</span>
        <span class="bill-state-pill bs-verify">IN_VERIFICATION</span>
        <span class="bill-state-pill bs-verified">VERIFIED</span>
        <span class="bill-state-pill bs-payment">PAYMENT_READY</span>
        <span class="bill-state-pill bs-partial">PARTIALLY_PAID</span>
        <span class="bill-state-pill bs-paid">PAID</span>
        <span class="bill-state-pill bs-delivery">IN_DELIVERY</span>
        <span class="bill-state-pill bs-delivered">DELIVERED</span>
        <span class="bill-state-pill bs-held">⏸ HELD</span>
        <span class="bill-state-pill bs-rejected">REJECTED</span>
        <span class="bill-state-pill bs-cancel">CANCELLED</span>
      </div>
    </div>
  </div>

  <!-- Recent bills + Quick actions -->
  <div class="mgrid ani" style="animation-delay:.12s">
    <div class="mcard">
      <div class="mchd" onclick="toggleSection('dashBody','dashChev')">
        <span class="mcttl">📋 Recent Bills</span>
        <span class="mccnt" id="dash-recent-count">Last 10</span>
        <span class="mcsp"></span>
        <span class="chev open" id="dashChev">▾</span>
      </div>
      <div id="dashBody">
        <div class="tbar">
          <div class="ftabs" id="dash-filter-tabs">
            <div class="pill on" data-state="" onclick="dashFilterClick(this,'')">All</div>
            <div class="pill" data-state="PAID" onclick="dashFilterClick(this,'PAID')">Paid</div>
            <div class="pill" data-state="PARTIALLY_PAID" onclick="dashFilterClick(this,'PARTIALLY_PAID')">Partial</div>
            <div class="pill" data-state="HELD" onclick="dashFilterClick(this,'HELD')">Held</div>
          </div>
          <div class="tsrch">🔍<input type="text" id="dash-search" placeholder="Search bills…" oninput="dashSearch(this.value)"></div>
        </div>
        <div style="overflow-x:auto">
          <table class="btbl">
            <thead>
              <tr>
                <th>Bill #</th>
                <th>Customer</th>
                <th>Amount</th>
                <th>Status</th>
                <th>Time</th>
              </tr>
            </thead>
            <tbody id="dash-tbody">
              <tr><td colspan="5"><div class="empty-state"><div class="empty-state-ico">🧾</div><div class="empty-state-ttl">Loading bills…</div></div></td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="rp">
      <!-- Quick actions -->
      <div class="mcard">
        <div class="rphd open" onclick="toggleRp(this,'qaBd','qaChev')">
          <span style="font-size:14px">⚡</span>
          <span class="rpttl">Quick Actions</span>
          <span class="chev open" id="qaChev">▾</span>
        </div>
        <div class="rpbd" id="qaBd" style="display:block">
          <button class="qb" onclick="showScreen('pos',document.getElementById('tab-pos'))">
            <div class="qbi">🛒</div><div><div class="qbl">New Bill</div><div class="qbs">Start POS counter</div></div>
          </button>
          <button class="qb" onclick="showScreen('hold',document.getElementById('tab-hold'))">
            <div class="qbi">⏸️</div><div><div class="qbl">My Held Bills</div><div class="qbs" id="qa-held-sub">Loading…</div></div>
          </button>
          <button class="qb" onclick="showScreen('verify',document.getElementById('tab-verify'))">
            <div class="qbi">🔍</div><div><div class="qbl">Verification Queue</div><div class="qbs" id="qa-verify-sub">Loading…</div></div>
          </button>
          <button class="qb" onclick="showScreen('delivery',document.getElementById('tab-delivery'))">
            <div class="qbi">📤</div><div><div class="qbl">Delivery Counter</div><div class="qbs" id="qa-delivery-sub">Loading…</div></div>
          </button>
          <button class="qb" onclick="toast('📤 End-of-day report — coming soon')">
            <div class="qbi">📊</div><div><div class="qbl">End-of-Day Report</div><div class="qbs">Z-report · daily close</div></div>
          </button>
        </div>
      </div>

      <!-- Alerts panel -->
      <div class="mcard">
        <div class="rphd open" onclick="toggleRp(this,'alBd','alChev')">
          <span style="font-size:14px">🔔</span>
          <span class="rpttl">Alerts</span>
          <span class="rpbdg" id="alert-badge" style="background:var(--errb);color:var(--err)">0</span>
          <span class="chev open" id="alChev" style="margin-left:4px">▾</span>
        </div>
        <div class="rpbd" id="alBd" style="display:block">
          <div id="alerts-list">
            <div style="font-size:11px;color:var(--tx3);padding:8px 4px">Loading alerts…</div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div><!-- /screen-dashboard -->


<!-- ══════════════════════════════════════════════════════
     SCREEN 2 — POS / NEW BILL
     ══════════════════════════════════════════════════════ -->
<div class="screen" id="screen-pos">
  <div class="role-bar ani">
    <div class="rbi">🛒</div>
    <div>
      <span class="rbn">BILLER MODE</span>
      <span class="rbd">— Create bill, add items, hold (your bills only), send to verification or payment</span>
    </div>
    <div class="rbc" id="pos-counter-lbl">Counter: —</div>
    <div class="rbc" id="pos-operator-lbl">Op: —</div>
  </div>

  <div class="pos-grid ani" style="animation-delay:.05s">
    <!-- LEFT: search + cart -->
    <div style="display:flex;flex-direction:column;gap:12px">

      <!-- Customer strip -->
      <div class="mcard">
        <div class="form-hd" style="padding:9px 14px">
          <span style="font-size:14px">👤</span>
          <span class="form-hd-ttl" style="font-size:12px">Customer</span>
          <button class="pill" onclick="openCustomerLookup()">🔍 Lookup</button>
          <button class="pill" onclick="openNewCustomer()">+ New</button>
        </div>
        <div style="padding:11px 14px;display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px">
          <div class="fgrp">
            <label class="flbl">Name</label>
            <input class="fi" id="cust-name" value="Walk-in Customer" placeholder="Walk-in or search" autocomplete="off"/>
          </div>
          <div class="fgrp">
            <label class="flbl">Phone</label>
            <input class="fi" id="cust-phone" placeholder="Optional — for SMS receipt" autocomplete="off"/>
          </div>
          <div class="fgrp">
            <label class="flbl">Doctor / Rx</label>
            <input class="fi" id="cust-rx" placeholder="Dr. name or prescription #" autocomplete="off"/>
          </div>
        </div>
      </div>

      <!-- Drug search -->
      <div class="pos-search-wrap">
        <div class="pos-search">
          <span style="font-size:18px">🔍</span>
          <input type="text" id="drug-search-input"
                 placeholder="Scan barcode or search drug name, generic, brand…"
                 autocomplete="off"
                 onfocus="document.getElementById('search-drop').style.display='block'"
                 oninput="drugSearchInput(this.value)"
                 onkeydown="drugSearchKeydown(event)"/>
          <kbd>F2</kbd>
        </div>
        <div class="search-drop" id="search-drop" style="display:none">
          <div id="search-drop-body">
            <div style="padding:12px;text-align:center;color:var(--tx3);font-size:12px">Start typing to search drugs…</div>
          </div>
          <div style="padding:7px 12px;font-size:10.5px;color:var(--tx3);background:var(--sur2);border-top:1px solid var(--bdl)">
            FEFO: First-Expiry-First-Out · ↑↓ navigate · Enter to add
          </div>
        </div>
      </div>

      <!-- Cart -->
      <div class="mcard">
        <div class="form-hd">
          <span style="font-size:14px">🛒</span>
          <span class="form-hd-ttl">Cart <span id="cart-summary" style="font-size:10px;font-weight:600;color:var(--tx3);margin-left:6px">0 items</span></span>
          <span class="bill-state-pill bs-billing">BILLING</span>
          <button class="pill" onclick="applyBulkDiscount()">% Bulk Discount</button>
          <button class="pill" onclick="clearCart()">🗑 Clear</button>
        </div>
        <div style="overflow-x:auto">
          <table class="cart-tbl">
            <thead>
              <tr>
                <th style="width:30px">#</th>
                <th>Drug</th>
                <th>Batch</th>
                <th>Exp</th>
                <th style="width:70px">Qty</th>
                <th style="width:80px">MRP</th>
                <th style="width:60px">Disc %</th>
                <th>Tax %</th>
                <th style="width:90px">Total</th>
                <th style="width:30px"></th>
              </tr>
            </thead>
            <tbody id="cart-tbody">
              <tr id="cart-empty-row">
                <td colspan="10">
                  <div class="cart-empty">
                    <div class="big">🛒</div>
                    <div>No items added yet — search for a drug above or press <kbd style="font-size:11px;background:var(--sur2);border:1px solid var(--bd);border-radius:4px;padding:1px 5px;font-family:monospace">F2</kbd></div>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div style="padding:10px 14px;border-top:1px solid var(--bdl);display:flex;gap:8px;align-items:center;background:var(--sur2)">
          <button class="add-line-btn" onclick="addManualLine()">+ Add Manual Line</button>
          <span style="font-size:10.5px;color:var(--tx3);margin-left:auto">
            <kbd class="kbd-chip">F2</kbd> Search &nbsp;
            <kbd class="kbd-chip">F4</kbd> Hold &nbsp;
            <kbd class="kbd-chip">F9</kbd> Pay &nbsp;
            <kbd class="kbd-chip">Ctrl+S</kbd> Save &nbsp;
            <kbd class="kbd-chip">Esc</kbd> Exit
          </span>
        </div>
      </div>

      <!-- Verification alert banner (shown when enabled) -->
      <div class="alert-bar inf" id="verify-alert" style="display:none">
        <span style="font-size:16px">🔍</span>
        <div style="flex:1"><b>Medicine Verification ON</b> — This bill must pass through a Verifier before payment.</div>
        <button class="pill" onclick="showScreen('settings',null)">Settings</button>
      </div>

    </div><!-- /LEFT -->

    <!-- RIGHT: Bill summary card -->
    <div class="bill-card" id="bill-summary-card">
      <div class="bill-hd">
        <div class="bill-hd-l">
          <div class="bill-hd-ttl">Bill Summary</div>
          <div class="bill-hd-sub" id="bill-number-display">New Bill · DRAFT</div>
        </div>
        <span class="state-bdg bs-billing" id="bill-state-badge">BILLING</span>
      </div>
      <div class="cust-strip">
        <span style="font-size:14px">👤</span>
        <div class="cust-name" id="bill-cust-name">Walk-in Customer</div>
        <div class="cust-ph" id="bill-cust-phone">—</div>
      </div>
      <div class="totals-box" id="bill-totals">
        <div class="tr"><span>Sub-total</span><span class="v" id="t-subtotal">₹0.00</span></div>
        <div class="tr"><span>Item Discount</span><span class="v" id="t-discount" style="color:var(--err)">— ₹0.00</span></div>
        <div class="tr"><span>Taxable Value</span><span class="v" id="t-taxable">₹0.00</span></div>
        <div class="tr"><span>CGST</span><span class="v" id="t-cgst">₹0.00</span></div>
        <div class="tr"><span>SGST</span><span class="v" id="t-sgst">₹0.00</span></div>
        <div class="tr big"><span>Grand Total</span><span class="v" id="t-grand">₹0.00</span></div>
      </div>
      <div class="pay-actions" id="bill-actions">
<button class="btn btns" style="width:100%" onclick="sendToVerification()" id="btn-send-verify">
  🔍 Send to Verification
</button>
<button class="btn btnp" style="width:100%;margin-top:6px" onclick="proceedToPayment()" id="btn-pay-now">
  💰 Proceed to Payment <kbd class="kbd-chip">F9</kbd>
</button>
<button id="btn-save-draft" onclick="window.saveDraft()" style="width:100%;margin-top:6px;padding:9px 14px;background:#FFF8E1;border:1.5px solid #F5C518;border-radius:8px;color:#7A5800;font-weight:700;font-size:12px;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px">
  💾 Save Draft <kbd class="kbd-chip" style="background:#F5C518;color:#7A5800;border-color:#E8A020">Ctrl+S</kbd>
</button>
<div class="row2" style="margin-top:6px">
  <button class="btn btnw" onclick="holdBill()" id="btn-hold">
    ⏸ Hold <kbd class="kbd-chip">F4</kbd>
  </button>
  <button class="btn btns" onclick="cancelBill()">✕ Cancel</button>
</div>
      </div>
    </div><!-- /bill-card -->
  </div><!-- /pos-grid -->
</div><!-- /screen-pos -->


<!-- ══════════════════════════════════════════════════════
     SCREEN 3 — HELD BILLS
     ══════════════════════════════════════════════════════ -->
<div class="screen" id="screen-hold">
  <div class="role-bar ani">
    <div class="rbi">⏸️</div>
    <div>
      <span class="rbn">HELD BILLS</span>
      <span class="rbd">— Operator isolation: you can only retrieve <b>your own</b> held bills. Manager can override any lock.</span>
    </div>
    <div class="rbc">Auto-timeout: <b>4 hours</b></div>
  </div>

  <div class="alert-bar warn ani" id="hold-isolation-alert">
    <span style="font-size:16px">🔒</span>
    <div style="flex:1">
      <b>Multi-Operator Isolation Active</b> — You can only retrieve bills you created.
      Other operators&rsquo; bills are locked. Manager can override with audit trail.
    </div>
  </div>

  <div class="mcard ani" style="animation-delay:.06s">
    <div class="tbar">
      <div class="ftabs" id="hold-filter-tabs">
        <div class="pill on" data-filter="all" onclick="holdFilterClick(this,'all')">All (<span id="hold-count-all">0</span>)</div>
        <div class="pill" data-filter="mine" onclick="holdFilterClick(this,'mine')">Mine (<span id="hold-count-mine">0</span>)</div>
        <div class="pill" data-filter="others" onclick="holdFilterClick(this,'others')">Locked by others (<span id="hold-count-others">0</span>)</div>
      </div>
      <div class="tsrch">🔍<input type="text" id="hold-search" placeholder="Search held bills…" oninput="holdSearch(this.value)"></div>
    </div>

    <div style="padding:14px;display:flex;flex-direction:column;gap:14px" id="hold-body">
      <div style="text-align:center;padding:24px;color:var(--tx3);font-size:12px">Loading held bills…</div>
    </div>
  </div>
</div><!-- /screen-hold -->


<!-- ══════════════════════════════════════════════════════
     SCREEN 4 — VERIFICATION QUEUE
     ══════════════════════════════════════════════════════ -->
<div class="screen" id="screen-verify">
  <div class="role-bar ani" style="background:linear-gradient(135deg,rgba(124,58,237,.08),rgba(124,58,237,.04))">
    <div class="rbi">🔍</div>
    <div>
      <span class="rbn">VERIFIER MODE</span>
      <span class="rbd">— Check batch / expiry / quantity before bill moves to payment. <b>Separation of duty:</b> you cannot verify your own bills.</span>
    </div>
    <div class="rbc">Queue: <b><span id="verify-queue-count">—</span> bills</b></div>
  </div>

  <div class="alert-bar inf ani">
    <span style="font-size:16px">⚙️</span>
    <div style="flex:1"><b>Medicine Verification toggle is ON</b> — All new bills flow through this queue.</div>
    <button class="pill" onclick="showScreen('settings',null)">Settings</button>
  </div>

  <div class="ani" style="animation-delay:.05s;display:grid;grid-template-columns:1fr 360px;gap:13px">
    <!-- Queue list -->
    <div class="mcard">
      <div class="form-hd">
        <span style="font-size:14px">📥</span>
        <span class="form-hd-ttl">Pending Verification (<span id="verify-list-count">0</span>)</span>
        <div class="ftabs" id="verify-filter-tabs">
          <div class="pill on" onclick="verifyFilterClick(this,'PENDING')">Pending</div>
          <div class="pill" onclick="verifyFilterClick(this,'RESUBMITTED')">Resubmitted</div>
          <div class="pill" onclick="verifyFilterClick(this,'')">All today</div>
        </div>
      </div>
      <div style="padding:14px;display:flex;flex-direction:column;gap:10px" id="verify-queue-list">
        <div style="text-align:center;padding:24px;color:var(--tx3);font-size:12px">Loading verification queue…</div>
      </div>
    </div>

    <!-- Verify detail panel -->
    <div style="display:flex;flex-direction:column;gap:12px;position:sticky;top:0">
      <div class="bill-card" id="verify-detail-card">
        <div class="bill-hd">
          <div class="bill-hd-l">
            <div class="bill-hd-ttl">Verify Items</div>
            <div class="bill-hd-sub" id="verify-bill-sub">Select a bill from the queue</div>
          </div>
          <span class="state-bdg bs-verify" id="verify-bill-state">VERIFYING</span>
        </div>
        <div style="padding:11px 14px" id="verify-items-list">
          <div style="text-align:center;padding:24px;color:var(--tx3);font-size:12px">
            👈 Select a bill from the queue to start verification
          </div>
        </div>
        <div class="totals-box" id="verify-totals" style="display:none">
          <div class="tr" style="font-size:11px"><span>Items checked</span><span class="v" id="verify-checked-count">0 of 0</span></div>
          <div class="tr big" style="font-size:13px"><span>Bill Total</span><span class="v" id="verify-bill-total">₹0.00</span></div>
        </div>
        <div class="pay-actions" id="verify-actions" style="display:none">
          <button class="btn-success" onclick="approveBill()">✓ Approve → Send to Payment</button>
          <button class="btn-danger" style="margin-top:6px" onclick="window.openRejectPanel()">✗ Reject with Reason</button>
        </div>
      </div>

      <!-- Rejection form -->
      <div class="mcard" id="reject-form-card" style="display:none">
        <div class="form-hd" style="padding:9px 14px">
          <span style="font-size:14px">📝</span>
          <span class="form-hd-ttl" style="font-size:12px">Rejection Reason</span>
        </div>
        <div style="padding:11px 14px;display:flex;flex-direction:column;gap:8px">
          <div class="fgrp">
            <label class="flbl">Severity <span class="req">*</span></label>
            <select class="fi" id="reject-severity">
              <option value="LOW">Low — minor note</option>
              <option value="MEDIUM" selected>Medium — biller must correct</option>
              <option value="HIGH">High — needs Manager approval</option>
              <option value="CRITICAL">Critical — block bill</option>
            </select>
          </div>
          <div class="fgrp">
            <label class="flbl">Reason <span class="req">*</span></label>
            <textarea class="fi" id="reject-reason" rows="3"
                      placeholder="Describe the issue (batch mismatch, expired, wrong quantity…)"></textarea>
          </div>
          <button class="btn-danger" onclick="window.openRejectPopup()">✗ Reject Bill</button>  <!-- [FIX-2026-06-11] opens popup -->
        </div>
      </div>
    </div>
  </div>
</div><!-- /screen-verify -->


<!-- ══════════════════════════════════════════════════════
     SCREEN 5 — DELIVERY COUNTER
     ══════════════════════════════════════════════════════ -->
<div class="screen" id="screen-delivery">
  <div class="role-bar ani" style="background:linear-gradient(135deg,rgba(14,123,90,.07),rgba(14,123,90,.03))">
    <div class="rbi">📤</div>
    <div>
      <span class="rbn">DELIVERY COUNTER</span>
      <span class="rbd">— Physical goods verification before handover. Check qty / batch / condition.</span>
    </div>
    <div class="rbc">Ready: <b><span id="delivery-ready-count">—</span> bills</b></div>
  </div>

  <div class="alert-bar inf ani">
    <span style="font-size:16px">⚙️</span>
    <div style="flex:1"><b>Delivery Verification toggle is ON</b> — Paid bills must be physically verified before customer receives goods.</div>
    <button class="pill" onclick="showScreen('settings',null)">Settings</button>
  </div>

  <div class="delivery-grid ani" style="animation-delay:.05s">
    <!-- Queue list -->
    <div class="mcard">
      <div class="form-hd">
        <span style="font-size:14px">📦</span>
        <span class="form-hd-ttl">Ready for Handover (<span id="delivery-list-count">0</span>)</span>
        <div class="ftabs">
          <div class="pill on">All</div>
          <div class="pill">Priority</div>
        </div>
      </div>
      <div style="padding:14px;display:flex;flex-direction:column;gap:10px" id="delivery-queue-list">
        <div style="text-align:center;padding:24px;color:var(--tx3);font-size:12px">Loading delivery queue…</div>
      </div>
    </div>

    <!-- Physical verify panel -->
    <div class="bill-card" id="delivery-detail-card">
      <div class="bill-hd">
        <div class="bill-hd-l">
          <div class="bill-hd-ttl">Physical Verify</div>
          <div class="bill-hd-sub" id="delivery-bill-sub">Select a bill to start</div>
        </div>
        <span class="state-bdg bs-delivery" id="delivery-bill-state">VERIFYING</span>
      </div>
      <div class="cust-strip" id="delivery-cust-strip" style="display:none">
        <span style="font-size:14px">👤</span>
        <div class="cust-name" id="delivery-cust-name">—</div>
        <div class="cust-ph" id="delivery-cust-phone">—</div>
      </div>
      <div style="padding:11px 14px;background:var(--sur2);border-bottom:1px solid var(--bdl);font-size:10.5px;color:var(--tx3)">
        Check each item physically before approving handover.
      </div>
      <div style="padding:11px 14px;max-height:260px;overflow-y:auto" id="delivery-items-list">
        <div style="text-align:center;padding:24px;color:var(--tx3);font-size:12px">
          👈 Select a bill from the queue
        </div>
      </div>
      <div class="totals-box" id="delivery-totals" style="display:none;padding:9px 14px">
        <div class="tr"><span>Verified</span><span class="v" id="delivery-verified-count">0 of 0 items</span></div>
        <div class="tr"><span>Grand Total</span><span class="v" id="delivery-bill-total">₹0.00</span></div>
      </div>
      <div class="pay-actions" id="delivery-actions" style="display:none">
        <button class="btn-success" onclick="markDelivered()">✓ All Verified → Deliver to Customer</button>
        <button class="btn-danger" style="margin-top:6px" onclick="rejectDelivery()">✗ Reject (qty / condition issue)</button>
      </div>
    </div>
  </div>
</div><!-- /screen-delivery -->


<!-- ══════════════════════════════════════════════════════
     SCREEN — PAYMENT COLLECTION (Cashier)
     ══════════════════════════════════════════════════════ -->
<div class="screen" id="screen-payment">
  <div class="role-bar ani">
    <div class="rbi">💰</div>
    <div>
      <span class="rbn">PAYMENT COLLECTION</span>
      <span class="rbd">— Collect cash / card / UPI for verified bills. Partial payments supported.</span>
    </div>
  </div>

  <div class="mgrid ani" style="grid-template-columns:1fr 340px;gap:12px">
    <!-- Left: queue -->
    <div class="mcard">
      <div class="tbar">
        <div class="ftabs" id="pay-filter-tabs">
          <div class="pay-filter-btn active" onclick="payFilterClick('',this)">All Pending</div>
          <div class="pay-filter-btn" onclick="payFilterClick('PAYMENT_READY',this)">Ready</div>
          <div class="pay-filter-btn" onclick="payFilterClick('PARTIALLY_PAID',this)">Partial</div>
        </div>
        <button class="addbtn" onclick="loadPaymentQueue()">↻ Refresh</button>
      </div>
      <div style="overflow-x:auto">
        <table class="btbl">
          <thead>
            <tr>
              <th>Bill #</th>
              <th>Customer</th>
              <th>Total</th>
              <th>Paid</th>
              <th>Due</th>
              <th>State</th>
              <th>Time</th>
              <th></th>
            </tr>
          </thead>
          <tbody id="pay-queue-tbody">
            <tr><td colspan="8"><div class="empty-state"><div class="empty-state-ico">💰</div><div class="empty-state-ttl">Loading payment queue…</div></div></td></tr>
          </tbody>
        </table>
      </div>
      <div class="tfoot"><span id="pay-queue-foot">—</span></div>
    </div>

    <!-- Right: collect panel -->
    <div id="pay-collect-panel" style="display:none">
      <div class="mcard" style="padding:16px">
        <div style="font-weight:700;font-size:14px;margin-bottom:12px">💳 Collect Payment</div>

        <div style="font-size:12px;color:var(--ph);margin-bottom:4px">Bill</div>
        <div style="font-weight:600;font-size:13px;margin-bottom:12px" id="pay-bill-no">—</div>

        <div style="font-size:12px;color:var(--ph);margin-bottom:4px">Customer</div>
        <div style="font-size:13px;margin-bottom:12px" id="pay-customer">—</div>

        <div class="tr" style="margin-bottom:4px"><span style="font-size:12px;color:var(--ph)">Grand Total</span><span style="font-weight:700;color:var(--ok)" id="pay-grand-total">₹0.00</span></div>
        <div class="tr" style="margin-bottom:4px"><span style="font-size:12px;color:var(--ph)">Already Paid</span><span style="font-size:13px;color:var(--text2)" id="pay-already-paid">₹0.00</span></div>
        <div class="tr" style="margin-bottom:16px;font-weight:700"><span style="font-size:13px">Amount Due</span><span style="color:var(--err)" id="pay-pending">₹0.00</span></div>

        <!-- Mode selector -->
        <div style="font-size:12px;color:var(--ph);margin-bottom:6px">Payment Mode</div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px" id="pay-mode-btns">
          <button class="pay-mode-btn active" data-mode="CASH"   onclick="selectPayMode('CASH',this)">💵 Cash</button>
          <button class="pay-mode-btn" data-mode="CARD"   onclick="selectPayMode('CARD',this)">💳 Card</button>
          <button class="pay-mode-btn" data-mode="UPI"    onclick="selectPayMode('UPI',this)">📱 UPI</button>
          <button class="pay-mode-btn" data-mode="NEFT" onclick="selectPayMode('NEFT',this)">📋 Credit</button>
          <button class="pay-mode-btn" data-mode="CHEQUE" onclick="selectPayMode('CHEQUE',this)">🗒 Cheque</button>
        </div>

        <!-- Amount -->
        <div style="font-size:12px;color:var(--ph);margin-bottom:4px">Amount Collecting (₹)</div>
        <input type="number" id="pay-amount" class="sinp" step="0.01" min="0.01"
               placeholder="Enter amount" style="width:100%;margin-bottom:10px"
               oninput="onPayAmountChange()">
        <div style="display:flex;gap:6px;margin-bottom:10px" id="pay-quick-btns">
          <button class="pill" onclick="setPayAmount('full')">Full</button>
          <button class="pill" onclick="setPayAmount('half')">Half</button>
          <button class="pill" onclick="setPayAmount('round')">Round</button>
        </div>

        <!-- Transaction ID (non-cash) -->
        <div id="pay-txn-row" style="display:none;margin-bottom:10px">
          <div style="font-size:12px;color:var(--ph);margin-bottom:4px">Transaction / Ref #</div>
          <input type="text" id="pay-txn-ref" class="sinp" placeholder="Txn / UPI ref / Cheque #" style="width:100%">
        </div>

        <!-- Change due (cash) -->
        <div id="pay-change-row" style="display:none;margin-bottom:10px">
          <div class="tr"><span style="font-size:12px;color:var(--ph)">Change to Return</span><span style="font-weight:700;color:var(--ok);font-size:15px" id="pay-change">₹0.00</span></div>
        </div>

        <button class="btn btnp" style="width:100%;margin-top:8px" onclick="submitPayment()">
          ✓ Confirm Payment
        </button>
        <button class="btn" style="width:100%;margin-top:6px" onclick="closePayPanel()">
          ✕ Cancel
        </button>
      </div>

      <!-- Payment history for selected bill -->
      <div class="mcard" style="padding:12px;margin-top:8px" id="pay-history-card" style="display:none">
        <div style="font-weight:600;font-size:12px;margin-bottom:8px">Prior Payments</div>
        <div id="pay-history-list" style="font-size:12px"></div>
      </div>
    </div>
  </div>
</div><!-- /screen-payment -->


<!-- ══════════════════════════════════════════════════════
     SCREEN 6 — ALL BILLS / HISTORY
     ══════════════════════════════════════════════════════ -->
<div class="screen" id="screen-bills">
  <div class="mcard ani">
    <div class="tbar">
      <div class="ftabs" id="bills-filter-tabs">
        <div class="pill on" data-state="" onclick="billsFilterClick(this,'')">All</div>
        <div class="pill" data-state="today" onclick="billsFilterClick(this,'today')">Today</div>
        <div class="pill" data-state="PAID" onclick="billsFilterClick(this,'PAID')">Paid</div>
        <div class="pill" data-state="PARTIALLY_PAID" onclick="billsFilterClick(this,'PARTIALLY_PAID')">Partial</div>
        <div class="pill" data-state="CANCELLED" onclick="billsFilterClick(this,'CANCELLED')">Cancelled</div>
        <div class="pill" data-state="IN_DELIVERY" onclick="billsFilterClick(this,'IN_DELIVERY')">In Delivery</div>
      </div>
      <div class="tsrch">🔍<input type="text" id="bills-search" placeholder="Bill #, customer, phone…" oninput="billsSearch(this.value)"></div>
      <button class="addbtn" onclick="toast('📤 Export — coming soon')">📤 Export</button>
    </div>
    <div style="overflow-x:auto">
      <table class="btbl">
        <thead>
          <tr>
            <th class="sortable" data-sort="vBillNumber" onclick="billsSort(this,'vBillNumber')"><div class="th-inner">Bill # <span class="sort-ico">↕</span></div></th>
            <th>Customer</th>
            <th>Total</th>
            <th>Paid</th>
            <th>Due</th>
            <th>State</th>
            <th class="sortable" data-sort="dCreatedAt" onclick="billsSort(this,'dCreatedAt')"><div class="th-inner">Time <span class="sort-ico">↕</span></div></th>
            <th></th>
          </tr>
        </thead>
        <tbody id="bills-tbody">
          <tr><td colspan="8"><div class="empty-state"><div class="empty-state-ico">🧾</div><div class="empty-state-ttl">Loading bills…</div></div></td></tr>
        </tbody>
      </table>
    </div>
    <div class="tfoot">
      <span id="bills-foot-info">Loading…</span>
      <div class="pgn" id="bills-pgn"></div>
    </div>
  </div>
</div><!-- /screen-bills -->


<!-- ══════════════════════════════════════════════════════
     SCREEN 7 — CANCELLATIONS
     ══════════════════════════════════════════════════════ -->
<div class="screen" id="screen-cancel">
  <div class="alert-bar warn ani">
    <span style="font-size:16px">📜</span>
    <div style="flex:1"><b>Cancelled bills are never deleted</b> — status set to CANCELLED, fully audited. Use return workflow for already-paid bills.</div>
  </div>
  <div class="mcard ani" style="animation-delay:.04s">
    <div class="form-hd">
      <span style="font-size:14px">❌</span>
      <span class="form-hd-ttl">Cancellations &amp; Returns</span>
    </div>
    <div style="overflow-x:auto">
      <table class="btbl">
        <thead>
          <tr>
            <th>Bill #</th>
            <th>Customer</th>
            <th>Reason</th>
            <th>Original Total</th>
            <th>Date / Time</th>
          </tr>
        </thead>
        <tbody id="cancel-tbody">
          <tr><td colspan="5"><div class="empty-state"><div class="empty-state-ico">❌</div><div class="empty-state-ttl">Loading cancellations…</div></div></td></tr>
        </tbody>
      </table>
    </div>
    <div class="tfoot">
      <span id="cancel-foot-info">&nbsp;</span>
      <div class="pgn" id="cancel-pgn"></div>
    </div>
  </div>
</div><!-- /screen-cancel -->


<!-- ══════════════════════════════════════════════════════
     SCREEN 8 — SETTINGS (Owner-only)
     ══════════════════════════════════════════════════════ -->
<div class="screen" id="screen-settings">
  <div class="alert-bar ani" style="background:linear-gradient(135deg,rgba(124,58,237,.08),rgba(45,95,166,.05));color:var(--ph);border:1px solid #DDD6FE">
    <span style="font-size:18px">⚙️</span>
    <div style="flex:1">
      <div style="font-size:13px;font-weight:700;color:var(--ph)">
        🏥 Pharmacy Settings
        <span style="font-size:9.5px;background:#fff;color:var(--ph);border:1px solid var(--ph);padding:1px 6px;border-radius:5px;margin-left:5px;font-weight:700">GLOBAL · OWNER ONLY</span>
      </div>
      <div style="font-size:11px;color:var(--tx2);margin-top:2px">
        Pharmacy-wide settings for all modules. Accessible only to Owner / Super Admin.
      </div>
    </div>
    <button class="pill" onclick="showScreen('dashboard',null)">← Back to Billing</button>
  </div>

  <div class="ani" style="animation-delay:.05s;display:grid;grid-template-columns:1fr 1fr;gap:13px">

    <!-- Workflow toggles -->
    <div class="mcard">
      <div class="form-hd"><span style="font-size:14px">🔧</span><span class="form-hd-ttl">Billing — Workflow Toggles</span></div>
      <div style="padding:6px 16px 14px">
        <div class="toggle-row">
          <div class="lbl">
            <div class="nm">🔍 Medicine Verification Counter</div>
            <div class="ds">When ON, every bill must pass a Verifier before payment.</div>
          </div>
          <div class="tog on" id="tog-verify" onclick="this.classList.toggle('on')"></div>
        </div>
        <div class="toggle-row">
          <div class="lbl">
            <div class="nm">📤 Delivery Verification</div>
            <div class="ds">When ON, paid bills must be physically verified before customer takes goods.</div>
          </div>
          <div class="tog on" id="tog-delivery" onclick="this.classList.toggle('on')"></div>
        </div>
        <div class="toggle-row">
          <div class="lbl">
            <div class="nm">💸 Partial Payment Tracking</div>
            <div class="ds">Allow customers to pay less than bill total. Tracks balance due in ledger.</div>
          </div>
          <div class="tog on" id="tog-partial" onclick="this.classList.toggle('on')"></div>
        </div>
        <div class="toggle-row">
          <div class="lbl">
            <div class="nm">🔒 Multi-Operator Isolation <span class="bill-state-pill bs-billing" style="font-size:8px;margin-left:5px">ALWAYS ON</span></div>
            <div class="ds">Held bills can only be retrieved by the original operator. Manager can override.</div>
          </div>
          <div class="tog on" style="opacity:.5;cursor:not-allowed"></div>
        </div>
      </div>
    </div>

    <!-- Limits & numbering -->
    <div class="mcard">
      <div class="form-hd"><span style="font-size:14px">⏰</span><span class="form-hd-ttl">Billing — Limits &amp; Numbering</span></div>
      <div style="padding:14px;display:flex;flex-direction:column;gap:12px">
        <div class="fgrp">
          <label class="flbl">Bill Lock Timeout (minutes)</label>
          <input class="fi" id="setting-lock-timeout" value="240"/>
          <div class="fhint">Held bills auto-cancel after this duration. Default 240 (4 hours).</div>
        </div>
        <div class="fgrp">
          <label class="flbl">Bill Number Prefix</label>
          <input class="fi" id="setting-bill-prefix" value="BL-"/>
        </div>
        <div class="fgrp">
          <label class="flbl">Receipt Footer Text</label>
          <textarea class="fi" id="setting-receipt-footer" rows="2">Thank you for choosing PharmaCare · No returns without bill</textarea>
        </div>
        <div class="frow frow-2">
          <div class="fgrp">
            <label class="flbl">Max discount % (Biller)</label>
            <input class="fi" id="setting-max-disc-biller" value="10"/>
          </div>
          <div class="fgrp">
            <label class="flbl">Max discount % (Manager)</label>
            <input class="fi" id="setting-max-disc-mgr" value="30"/>
          </div>
        </div>
      </div>
    </div>

    <!-- Role permissions matrix -->
    <div class="mcard" style="grid-column:1/-1">
      <div class="form-hd">
        <span style="font-size:14px">👥</span>
        <span class="form-hd-ttl">Billing — Role Permissions Matrix</span>
        <span style="font-size:10px;color:var(--tx3)">6 roles · read-only</span>
      </div>
      <div style="overflow-x:auto">
        <table class="btbl">
          <thead>
            <tr>
              <th>Action</th><th>Biller</th><th>Verifier</th><th>Cashier</th><th>Delivery</th><th>Manager</th><th>Owner</th>
            </tr>
          </thead>
          <tbody>
            <tr><td>Create bill, add items</td><td>✅</td><td>—</td><td>—</td><td>—</td><td>✅</td><td>✅</td></tr>
            <tr><td>Hold own bills</td><td>✅</td><td>—</td><td>—</td><td>—</td><td>✅</td><td>✅</td></tr>
            <tr><td>Retrieve own held bills</td><td>✅</td><td>—</td><td>—</td><td>—</td><td>✅</td><td>✅</td></tr>
            <tr class="row-warn"><td>Override lock (other operator)</td><td>❌</td><td>❌</td><td>❌</td><td>❌</td><td>✅</td><td>✅</td></tr>
            <tr><td>Approve / reject verification</td><td>—</td><td>✅</td><td>—</td><td>—</td><td>✅</td><td>✅</td></tr>
            <tr><td>Collect full / partial payment</td><td>—</td><td>—</td><td>✅</td><td>—</td><td>✅</td><td>✅</td></tr>
            <tr><td>Verify goods at delivery</td><td>—</td><td>—</td><td>—</td><td>✅</td><td>✅</td><td>✅</td></tr>
            <tr><td>Cancel saved bill</td><td>—</td><td>—</td><td>—</td><td>—</td><td>✅</td><td>✅</td></tr>
            <tr class="row-warn"><td>Open Pharmacy Settings</td><td>❌</td><td>❌</td><td>❌</td><td>❌</td><td>❌</td><td>✅</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="action-bar" style="grid-column:1/-1;border-radius:13px;border:1px solid var(--bdl)">
      <button class="btn btns" onclick="showScreen('dashboard',null)">Cancel</button>
      <button class="btn btnp" onclick="saveSettings()">💾 Save Settings</button>
    </div>

  </div>
</div><!-- /screen-settings -->


<!-- ══════════════════════════════════════════════════════
     BILLING-SPECIFIC CSS
     Extends pharmacy.css with PM-05 specific styles
     ══════════════════════════════════════════════════════ -->
<style>
/* Screens */
.screen { display:none; flex-direction:column; gap:14px; }
.screen.active { display:flex; }

/* POS layout */
.pos-grid { display:grid; grid-template-columns:1fr 360px; gap:13px; align-items:start; }
.pos-search-wrap { position:relative; }
.pos-search {
  display:flex; align-items:center; gap:8px;
  background:var(--sur); border:2px solid var(--p); border-radius:9px;
  padding:8px 12px; box-shadow:0 2px 12px rgba(45,95,166,.12);
}
.pos-search input {
  border:none; background:transparent; font-family:'DM Sans'; font-size:14px;
  color:var(--tx); outline:none; flex:1; font-weight:500;
}
.pos-search kbd {
  font-size:9px; color:var(--tx3); background:var(--sur2);
  border:1px solid var(--bd); border-radius:4px; padding:2px 5px; font-family:monospace;
}
.search-drop {
  position:absolute; top:calc(100% + 4px); left:0; right:0;
  background:var(--sur); border:1px solid var(--bdl); border-radius:10px;
  box-shadow:0 8px 28px rgba(24,36,58,.15); z-index:50; overflow:hidden;
  max-height:280px; overflow-y:auto;
}
.sdrow {
  display:grid; grid-template-columns:1fr 80px 75px 50px 65px 60px;
  gap:8px; padding:9px 12px; border-bottom:1px solid var(--bdl);
  cursor:pointer; align-items:center;
}
.sdrow:hover { background:var(--phb); }
.sdrow:last-child { border-bottom:none; }
.sd-batch { font-family:monospace; font-size:10px; color:var(--tx3); background:var(--sur2); padding:2px 5px; border-radius:4px; display:inline-block; }
.sd-exp { font-size:10px; font-weight:600; }
.sd-stk { font-size:11px; font-weight:700; color:var(--ok); text-align:right; }
.sd-stk.low { color:var(--warn); }
.sd-mrp { font-size:12px; font-weight:700; color:var(--tx); font-family:monospace; text-align:right; }
.sd-add { font-size:10px; font-weight:700; background:var(--p); color:#fff; border:none; border-radius:5px; padding:3px 6px; cursor:pointer; }

/* Bill card */
.bill-card { background:var(--sur); border-radius:13px; border:1px solid var(--bdl); box-shadow:0 1px 3px rgba(24,36,58,.05); overflow:hidden; position:sticky; top:0; }
.bill-hd { padding:11px 14px; border-bottom:1px solid var(--bdl); background:linear-gradient(135deg,#F4F7FC,#fff); display:flex; align-items:center; gap:8px; }
.bill-hd-l { flex:1; }
.bill-hd-ttl { font-family:'Instrument Sans'; font-size:13px; font-weight:700; color:var(--tx); }
.bill-hd-sub { font-size:10px; color:var(--tx3); margin-top:1px; font-family:monospace; }
.state-bdg { font-size:9px; font-weight:700; padding:3px 8px; border-radius:20px; text-transform:uppercase; letter-spacing:.4px; }
.cust-strip { padding:9px 14px; background:var(--sur2); border-bottom:1px solid var(--bdl); display:flex; align-items:center; gap:8px; font-size:11px; }
.cust-strip .cust-name { font-weight:600; color:var(--tx); flex:1; }
.cust-strip .cust-ph { color:var(--tx3); font-family:monospace; }
.totals-box { padding:12px 14px; background:#F9FBFD; border-top:1px solid var(--bdl); }
.tr { display:flex; justify-content:space-between; padding:3px 0; font-size:11.5px; color:var(--tx2); }
.tr.big { font-size:15px; font-weight:700; color:var(--tx); padding-top:8px; border-top:1px dashed var(--bd); margin-top:4px; }
.tr .v { font-family:monospace; font-weight:600; }
.tr.big .v { color:var(--ok); font-size:18px; }
.pay-actions { padding:10px 14px; display:flex; flex-direction:column; gap:6px; border-top:1px solid var(--bdl); }
.pay-actions .row2 { display:grid; grid-template-columns:1fr 1fr; gap:6px; }

/* Cart */
.cart-tbl { width:100%; border-collapse:collapse; }
.cart-tbl th { font-size:9.5px; font-weight:700; color:var(--tx3); text-transform:uppercase; letter-spacing:.4px; padding:8px 10px; background:var(--sur2); border-bottom:1px solid var(--bdl); text-align:left; white-space:nowrap; }
.cart-tbl td { padding:8px 10px; border-bottom:1px solid var(--bdl); font-size:12px; color:var(--tx2); vertical-align:middle; }
.cart-tbl tr:last-child td { border-bottom:none; }
.cart-tbl input.fi { height:28px; font-size:11px; padding:0 6px; min-width:55px; text-align:center; }
.cart-empty { padding:36px 16px; text-align:center; color:var(--tx3); font-size:12px; }
.cart-empty .big { font-size:36px; margin-bottom:8px; opacity:.4; }
.add-line-btn { display:flex; align-items:center; gap:5px; font-size:11px; font-weight:600; color:var(--p); background:transparent; border:1px dashed var(--bd); border-radius:7px; padding:6px 12px; cursor:pointer; transition:all .12s; font-family:'DM Sans'; }
.add-line-btn:hover { border-color:var(--p); background:var(--infb); }
.line-total { font-family:monospace; font-weight:700; color:var(--ok); font-size:12px; }
.exp-warn { color:var(--warn); font-size:10px; }
.exp-err  { color:var(--err);  font-size:10px; }
.rmv-btn { width:22px; height:22px; border-radius:5px; border:1px solid var(--errb); background:var(--errb); color:var(--err); cursor:pointer; font-size:11px; display:flex; align-items:center; justify-content:center; }
.rmv-btn:hover { background:var(--err); color:#fff; }

/* Bill state pills */
.bill-state-pill { font-size:10px; font-weight:700; padding:3px 8px; border-radius:20px; letter-spacing:.3px; display:inline-flex; align-items:center; gap:4px; }
.bs-draft     { background:var(--sur2);  color:var(--tx3); border:1px solid var(--bdl); }
.bs-billing   { background:var(--infb);  color:var(--inf); }
.bs-verify    { background:var(--phb);   color:var(--ph); }
.bs-verified  { background:#E6F2FB;      color:#1E5FAA; }
.bs-payment   { background:var(--warnb); color:var(--warn); }
.bs-partial   { background:#FFF1D6;      color:#9A4D00; }
.bs-paid      { background:var(--okb);   color:var(--ok); }
.bs-delivery  { background:#F3E8FF;      color:#6D28D9; }
.bs-delivered { background:var(--okb);   color:var(--ok); }
.bs-held      { background:#FEF3E2;      color:#B85C00; border:1px solid var(--warn); }
.bs-cancel    { background:var(--errb);  color:var(--err); }
.bs-rejected  { background:var(--errb);  color:var(--err); }
.bs-vrejected { background:#FFF0D6; color:#B85C00; border:1px solid #E8A020; font-weight:700; letter-spacing:.3px; }
.bs-completed { background:var(--okb);   color:var(--ok); }

/* Hold cards */
.hold-card { background:var(--sur); border:1px solid var(--bdl); border-radius:10px; padding:11px; cursor:pointer; transition:all .15s; position:relative; }
.hold-card:hover { border-color:var(--p); box-shadow:0 3px 12px rgba(45,95,166,.1); }
.hold-card.mine   { border-left:3px solid var(--ok); }
.hold-card.locked { border-left:3px solid var(--warn); opacity:.85; }
.hold-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; }
.hold-hd { display:flex; align-items:center; gap:7px; margin-bottom:6px; flex-wrap:wrap; }
.hold-no { font-family:'Instrument Sans'; font-size:12px; font-weight:700; color:var(--inf); }
.hold-by { font-size:10px; color:var(--tx3); margin-left:auto; }
.hold-meta { display:flex; gap:10px; font-size:10.5px; color:var(--tx2); margin-bottom:4px; flex-wrap:wrap; }
.hold-meta b { color:var(--tx); font-weight:700; }
.hold-reason { font-size:10.5px; color:var(--tx3); font-style:italic; padding-top:5px; border-top:1px dashed var(--bdl); margin-top:5px; }

/* Verify */
.verify-card { background:var(--sur); border-radius:10px; border:1px solid var(--bdl); padding:12px; cursor:pointer; transition:all .15s; }
.verify-card:hover { border-color:var(--ph); box-shadow:0 3px 12px rgba(124,58,237,.12); }
.vc-hd { display:flex; align-items:center; gap:8px; margin-bottom:8px; flex-wrap:wrap; }
.vc-no { font-family:'Instrument Sans'; font-size:13px; font-weight:700; color:var(--inf); }
.vc-time { font-size:10px; color:var(--tx3); margin-left:auto; font-family:monospace; }
.vc-items { display:flex; gap:5px; flex-wrap:wrap; margin-top:6px; }
.vc-chip { font-size:10px; background:var(--sur2); border:1px solid var(--bdl); padding:2px 7px; border-radius:5px; color:var(--tx2); }
.vc-amt { font-size:13px; font-weight:700; color:var(--tx); font-family:monospace; }
.verify-line { display:grid; grid-template-columns:24px 1fr 60px 70px 30px; gap:8px; padding:9px 0; border-bottom:1px solid var(--bdl); align-items:center; font-size:12px; }
.verify-line:last-child { border-bottom:none; }
.vchk { width:18px; height:18px; border-radius:5px; border:2px solid var(--bd); background:var(--sur); cursor:pointer; display:flex; align-items:center; justify-content:center; color:transparent; font-size:11px; font-weight:700; font-family:'DM Sans'; }
.vchk.on { background:var(--ok); border-color:var(--ok); color:#fff; }

/* Delivery */
.delivery-grid { display:grid; grid-template-columns:1fr 320px; gap:12px; }

/* Role bar */
.role-bar { padding:8px 14px; background:linear-gradient(135deg,rgba(124,58,237,.06),rgba(45,95,166,.04)); border:1px solid var(--bdl); border-radius:9px; display:flex; align-items:center; gap:10px; font-size:11.5px; flex-wrap:wrap; }
.role-bar .rbi { font-size:16px; }
.role-bar .rbn { font-weight:700; color:var(--ph); }
.role-bar .rbd { color:var(--tx3); flex:1; }
.role-bar .rbc { font-size:10.5px; font-weight:600; color:var(--tx2); background:var(--sur); border:1px solid var(--bdl); padding:3px 9px; border-radius:7px; }

/* Alert bars */
.alert-bar { padding:10px 14px; border-radius:9px; display:flex; align-items:center; gap:9px; font-size:12px; font-weight:500; }
.alert-bar.warn { background:var(--warnb); color:var(--warn); border:1px solid #F6D38B; }
.alert-bar.inf  { background:var(--infb);  color:var(--inf);  border:1px solid #B6D0EA; }
.alert-bar.ok   { background:var(--okb);   color:var(--ok);   border:1px solid #B6E2D0; }
.alert-bar.err  { background:var(--errb);  color:var(--err);  border:1px solid #F2B5B9; }
.alert-bar.ph2  { background:var(--phb);   color:var(--ph);   border:1px solid #DDD6FE; }

/* Flow strip */
.flow-strip { display:grid; grid-template-columns:repeat(6,1fr); gap:6px; background:var(--sur); border:1px solid var(--bdl); border-radius:11px; padding:10px 14px; box-shadow:0 1px 3px rgba(24,36,58,.05); }
.fs-step { display:flex; align-items:center; gap:6px; font-size:11px; }
.fs-num { width:22px; height:22px; border-radius:50%; background:var(--sur2); color:var(--tx3); font-weight:700; font-size:10px; display:flex; align-items:center; justify-content:center; flex-shrink:0; border:1px solid var(--bdl); }
.fs-step.done .fs-num { background:var(--ok); color:#fff; border-color:var(--ok); }
.fs-step.cur  .fs-num { background:var(--p);  color:#fff; border-color:var(--p); box-shadow:0 0 0 3px rgba(45,95,166,.15); }
.fs-lbl { font-weight:600; color:var(--tx3); }
.fs-step.done .fs-lbl, .fs-step.cur .fs-lbl { color:var(--tx); }

/* Quick actions panel */
.rp { display:flex; flex-direction:column; gap:11px; }
.rphd { display:flex; align-items:center; gap:7px; padding:10px 13px; background:var(--sur); border-bottom:1px solid var(--bdl); cursor:pointer; user-select:none; transition:background .12s; }
.rphd:hover { background:var(--sur2); }
.rpttl { font-family:'Instrument Sans'; font-size:12.5px; font-weight:700; flex:1; }
.rpbdg { font-size:9px; font-weight:700; padding:1px 6px; border-radius:20px; }
.rphd.open + .rpbd { display:block; }
.rpbd { display:none; padding:10px 13px; }
.qb { background:var(--sur); border:1px solid var(--bdl); border-radius:10px; padding:8px 10px; cursor:pointer; transition:all .12s; display:flex; align-items:center; gap:9px; width:100%; margin-bottom:5px; font-family:'DM Sans'; text-align:left; }
.qb:last-child { margin-bottom:0; }
.qb:hover { border-color:var(--ph); background:var(--phb); transform:translateY(-1px); }
.qbi { font-size:16px; width:28px; height:28px; border-radius:7px; display:flex; align-items:center; justify-content:center; background:var(--sur2); flex-shrink:0; }
.qbl { font-size:11.5px; font-weight:600; color:var(--tx); }
.qbs { font-size:10px; color:var(--tx3); margin-top:1px; }
.aitem { display:flex; align-items:flex-start; gap:9px; padding:8px 0; border-bottom:1px solid var(--bdl); }
.aitem:last-child { border-bottom:none; padding-bottom:0; }
.aico { width:26px; height:26px; border-radius:7px; display:flex; align-items:center; justify-content:center; font-size:13px; flex-shrink:0; }
.aico.err  { background:var(--errb);  }
.aico.warn { background:var(--warnb); }
.aico.inf  { background:var(--infb);  }
.aico.ph   { background:var(--phb);   }
.aico.ok   { background:var(--okb);   }
.anm { font-size:11.5px; font-weight:600; color:var(--tx); }
.amt { font-size:10px; color:var(--tx3); margin-top:1px; }

/* Toggles */
.toggle-row { display:flex; align-items:center; gap:10px; padding:10px 0; border-bottom:1px solid var(--bdl); }
.toggle-row:last-child { border-bottom:none; }
.toggle-row .lbl { flex:1; }
.toggle-row .lbl .nm { font-size:12.5px; font-weight:600; color:var(--tx); }
.toggle-row .lbl .ds { font-size:11px; color:var(--tx3); margin-top:2px; }
.tog { position:relative; width:38px; height:21px; background:var(--bd); border-radius:20px; cursor:pointer; transition:background .15s; flex-shrink:0; }
.tog::after { content:''; position:absolute; top:2px; left:2px; width:17px; height:17px; background:#fff; border-radius:50%; transition:transform .15s; box-shadow:0 1px 3px rgba(0,0,0,.15); }
.tog.on { background:var(--ok); }
.tog.on::after { transform:translateX(17px); }

/* Amount helpers */
.amount-big { font-family:monospace; font-weight:700; font-size:13px; color:var(--tx); }
.due-amt    { color:var(--err); font-weight:700; font-family:monospace; }
.paid-amt   { color:var(--ok);  font-weight:700; font-family:monospace; }

/* Modetabs */
.modetabs { display:flex; gap:4px; background:var(--sur); border-radius:11px; border:1px solid var(--bdl); padding:4px; box-shadow:0 1px 3px rgba(24,36,58,.05); flex-wrap:wrap; }
.modetab { padding:6px 14px; font-size:12px; font-weight:600; border-radius:8px; border:none; background:transparent; cursor:pointer; color:var(--tx3); transition:all .15s; display:flex; align-items:center; gap:5px; white-space:nowrap; font-family:'DM Sans'; }
.modetab:hover { background:var(--sur2); color:var(--tx); }
.modetab.on { background:var(--p); color:#fff; box-shadow:0 2px 8px rgba(45,95,166,.3); }
.modetab .tbdg { font-size:9px; font-weight:700; padding:1px 5px; border-radius:8px; background:rgba(255,255,255,.25); color:inherit; }
.modetab:not(.on) .tbdg { background:var(--sur3); color:var(--tx3); }

/* Misc */
.kbd-chip { font-size:9px; font-family:monospace; background:var(--sur2); border:1px solid var(--bd); border-radius:4px; padding:1px 5px; color:var(--tx3); margin-left:4px; }
.sinp { width:100%; padding:7px 10px; border:1px solid var(--bdl); border-radius:7px; font-size:13px; background:var(--sur); color:var(--tx); outline:none; box-sizing:border-box; }
.sinp:focus { border-color:var(--p); box-shadow:0 0 0 3px rgba(45,95,166,.12); }
.bill-no { font-size:11px; font-family:'Instrument Sans'; font-weight:700; color:var(--inf); }

/* Responsive */
@media (max-width:1100px) {
  .pos-grid        { grid-template-columns:1fr; }
  .bill-card       { position:relative; }
  .hold-grid       { grid-template-columns:repeat(2,1fr); }
  .delivery-grid   { grid-template-columns:1fr; }
  .flow-strip      { grid-template-columns:repeat(3,1fr); }
}
@media (max-width:720px) {
  .hold-grid { grid-template-columns:1fr; }
}
/* ── Payment screen ─────────────────────────────────────────── */
.pay-grid           { display:grid; grid-template-columns:1fr 380px; gap:16px; height:100%; }
.pay-queue-wrap     { background:var(--sur); border-radius:12px; padding:16px; overflow:auto; }
.pay-panel-wrap     { background:var(--sur); border-radius:12px; padding:16px; overflow:auto; }
#pay-collect-panel  { display:none; }
.pay-mode-btn       { padding:8px 14px; border:2px solid var(--bdl); border-radius:8px;
                      background:var(--sur); color:var(--tx); font-size:13px; font-weight:600;
                      cursor:pointer; transition:.15s; }
.pay-mode-btn:hover { border-color:var(--p); color:var(--p); }
.pay-mode-btn.active{ border-color:var(--p); background:var(--p); color:#fff; }
.pay-filter-btn     { padding:5px 12px; border:1px solid var(--bdl); border-radius:20px;
                      background:var(--sur); color:var(--tx2); font-size:12px; cursor:pointer; }
.pay-filter-btn.active { background:var(--p); color:#fff; border-color:var(--p); }
.row-sel            { background:rgba(45,95,166,.08) !important; }
.pay-item-row       { display:flex; justify-content:space-between; font-size:12px;
                      padding:2px 0; color:var(--tx2); }
.pay-hist-row       { display:flex; justify-content:space-between; gap:8px; font-size:12px;
                      padding:3px 0; border-bottom:1px solid var(--bdl); }
.pay-summary-row    { display:flex; justify-content:space-between; padding:3px 0; font-size:13px; }
.pay-summary-row.total { font-weight:700; font-size:15px; color:var(--p); }
.pay-summary-row.pending{ font-weight:700; color:var(--err); }
#pay-change         { font-size:12px; color:var(--ok); min-height:16px; margin-top:2px; }
.paid-amt           { color:var(--ok); }
.amt-col            { text-align:right; }
@media (max-width:900px) {
  .pay-grid { grid-template-columns:1fr; }
}

</style>


<!-- ══════════════════════════════════════════════════════
     JAVASCRIPT — All billing UI logic
     ══════════════════════════════════════════════════════ -->
<script>
(function () {
  'use strict';

  /* ── Constants ────────────────────────────────────────────────────────────── */
  var API  = BASE_URL + '/billing/';
  var csrf = CSRF_TOKEN;

  /* ── State ────────────────────────────────────────────────────────────────── */
  var _currentScreen  = '<?= $initScreen ?>';
  var _billId         = null;   // active bill in POS
  var _cartDirty       = false;  // [FIX-2026-06-11] cart changed since last save/retrieve
  var _autoSaving      = false;  // [FIX-2026-06-11-M] prevents concurrent auto-saves
  // [FIX-2026-06-11-D] Persist rejected bill IDs in localStorage across reloads
  var _rejectedBillIds = (function() {
    try { return JSON.parse(localStorage.getItem('pc_rejected_bills') || '{}'); } catch(e) { return {}; }
  })();
  function _saveRejectedIds() {
    try { localStorage.setItem('pc_rejected_bills', JSON.stringify(_rejectedBillIds)); } catch(e) {}
  }
  var _cart           = [];     // [{id,name,form,batchId,batch,exp,qty,mrp,discPct,gstPct,lineTotal}]
  var _verifyBillId   = null;   // bill selected in verify screen
  var _drugSearchResults = [];  // cache for drug search — avoids JSON in onclick
  var _deliveryBillId = null;   // bill selected in delivery screen
  var _billsState     = '';     // filter state for bills screen
  var _billsPage      = 1;
  var _dashFilter     = '';
  var _dashSearch     = '';
  var _holdFilter     = 'all';
  var _holdSearch     = '';
  var _verifyQueueCache  = [];
  var _payBillId         = null;   // bill selected in payment screen
  var _payFilter         = '';
  var _payGrandTotal     = 0;
  var _payAlreadyPaid    = 0;
  /* _payMode declared in payment section */
  /* ── Helpers ──────────────────────────────────────────────────────────────── */
  function fmt(n) {
    n = parseFloat(n) || 0;
    return '₹' + n.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  }

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s || '');
    return d.innerHTML;
  }

  function setEl(id, val) {
    var el = document.getElementById(id);
    if (el) el.textContent = val;
  }

  function timeAgo(ts) {
    if (!ts) return '—';
    var diff = Math.floor((Date.now() - new Date(ts).getTime()) / 1000);
    if (diff < 60)   return diff + 's ago';
    if (diff < 3600) return Math.floor(diff / 60) + 'm ago';
    if (diff < 86400)return Math.floor(diff / 3600) + 'h ago';
    return Math.floor(diff / 86400) + 'd ago';
  }


  /* ── In-page dialogs — replaces browser confirm() and prompt() ──────────── */
  function pcConfirm(msg, onYes, onNo) {
    var box = document.getElementById('pc-confirm-box');
    if (!box) {
      box = document.createElement('div');
      box.id = 'pc-confirm-box';
      box.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:2000;display:flex;align-items:center;justify-content:center';
      box.innerHTML = '<div style="background:var(--sur);border-radius:14px;padding:24px 28px;width:min(340px,90vw);box-shadow:0 8px 40px rgba(0,0,0,.3)">'
        + '<div id="pc-confirm-msg" style="font-size:14px;font-weight:600;margin-bottom:18px;line-height:1.5;color:var(--text)"></div>'
        + '<div style="display:flex;gap:10px;justify-content:flex-end">'
        + '<button id="pc-confirm-no"  class="btn btns" style="min-width:80px">Cancel</button>'
        + '<button id="pc-confirm-yes" class="btn btnp" style="min-width:80px">OK</button>'
        + '</div></div>';
      document.body.appendChild(box);
    }
    document.getElementById('pc-confirm-msg').textContent = msg;
    box.style.display = 'flex';
    var close = function() { box.style.display = 'none'; };
    document.getElementById('pc-confirm-yes').onclick = function() { close(); if(onYes) onYes(); };
    document.getElementById('pc-confirm-no').onclick  = function() { close(); if(onNo)  onNo();  };
    box.onclick = function(e) { if(e.target === box) { close(); if(onNo) onNo(); } };
  }

  function pcPrompt(msg, defaultVal, onOk) {
    var box = document.getElementById('pc-prompt-box');
    if (!box) {
      box = document.createElement('div');
      box.id = 'pc-prompt-box';
      box.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:2000;display:flex;align-items:center;justify-content:center';
      box.innerHTML = '<div style="background:var(--sur);border-radius:14px;padding:24px 28px;width:min(360px,90vw);box-shadow:0 8px 40px rgba(0,0,0,.3)">'
        + '<div id="pc-prompt-msg" style="font-size:14px;font-weight:600;margin-bottom:12px;line-height:1.5;color:var(--text)"></div>'
        + '<input id="pc-prompt-input" class="sinp" style="width:100%;margin-bottom:16px" />'
        + '<div style="display:flex;gap:10px;justify-content:flex-end">'
        + '<button id="pc-prompt-cancel" class="btn btns" style="min-width:80px">Cancel</button>'
        + '<button id="pc-prompt-ok"     class="btn btnp" style="min-width:80px">OK</button>'
        + '</div></div>';
      document.body.appendChild(box);
    }
    document.getElementById('pc-prompt-msg').textContent   = msg;
    var inp = document.getElementById('pc-prompt-input');
    inp.value = defaultVal || '';
    box.style.display = 'flex';
    setTimeout(function(){ inp.focus(); }, 50);
    var close = function() { box.style.display = 'none'; };
    var submit = function() { var v = inp.value.trim(); close(); if(v && onOk) onOk(v); };
    document.getElementById('pc-prompt-ok').onclick     = submit;
    document.getElementById('pc-prompt-cancel').onclick = close;
    inp.onkeydown = function(e) { if(e.key==='Enter') submit(); if(e.key==='Escape') close(); };
    box.onclick = function(e) { if(e.target === box) close(); };
  }
  /* ─────────────────────────────────────────────────────────────────────────── */

  function apiFetch(action, data, method) {
    method = method || 'POST';
    var headers = { 'X-Requested-With': 'XMLHttpRequest' };
    var url = API + action;
    var opts = { method: method, headers: headers };
    if (method === 'GET') {
      // Append data as query string for GET
      if (data && Object.keys(data).length) {
        var qs = Object.keys(data).map(function(k) {
          return encodeURIComponent(k) + '=' + encodeURIComponent(typeof data[k] === 'object' ? JSON.stringify(data[k]) : data[k]);
        }).join('&');
        url = url + (url.indexOf('?') >= 0 ? '&' : '?') + qs;
      }
    } else {
      headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(Object.assign({ csrf_token: csrf }, data));
    }
    return fetch(url, opts).then(function (r) { return r.json(); });
  }

  function statePill(state) {
    var map = {
      DRAFT:'bs-draft',BILLING:'bs-billing',IN_VERIFICATION:'bs-verify',VERIFIED:'bs-verified',
      PAYMENT_READY:'bs-payment',PARTIALLY_PAID:'bs-partial',PAID:'bs-paid',
      IN_DELIVERY:'bs-delivery',DELIVERED:'bs-delivered',HELD:'bs-held',
      CANCELLED:'bs-cancel',COMPLETED:'bs-completed',REJECTED:'bs-rejected',VERIFICATION_REJECTED:'bs-vrejected'
    };
    var cls = map[state] || 'bs-draft';
    var lbl = state === 'HELD' ? '⏸ HELD' : state === 'VERIFICATION_REJECTED' ? '✗ VER.REJECTED' : state;
    var extra = (state === 'VERIFICATION_REJECTED') ? ' title="Click to load into POS for correction" style="cursor:pointer"' : '';
    return '<span class="bill-state-pill ' + cls + '"' + extra + '>' + esc(lbl) + '</span>';
  }

  /* ── Screen switcher ──────────────────────────────────────────────────────── */
  window.showScreen = function (name, btn) {
    document.querySelectorAll('.screen').forEach(function (s) { s.classList.remove('active'); });
    var target = document.getElementById('screen-' + name);
    if (target) { target.classList.add('active'); }
    document.querySelectorAll('.modetab').forEach(function (b) { b.classList.remove('on'); });
    if (btn) {
      btn.classList.add('on');
    } else {
      var tabMap = {
        dashboard:'tab-dashboard', pos:'tab-pos', hold:'tab-hold',
        verify:'tab-verify', payment:'tab-payment', delivery:'tab-delivery', bills:'tab-bills'
      };
      var tabId = tabMap[name];
      if (tabId) {
        var el = document.getElementById(tabId);
        if (el) el.classList.add('on');
      }
    }
    var cnt = document.getElementById('cnt');
    if (cnt) cnt.scrollTop = 0;
    _currentScreen = name;
    syncNavToScreen(name);
    onScreenEnter(name);
  };

  function syncNavToScreen(name) {
    var subMap = {
      pos:'New Bill', hold:'Held Bills', verify:'Verification Queue',
      payment:'Payment Collection', delivery:'Delivery Counter', cancel:'Cancellations',
      settings:'POS Settings', bills:'Sales History', dashboard:null
    };
    document.querySelectorAll('#db .ni').forEach(function (n) { n.classList.remove('on'); });
    document.querySelectorAll('#db .ni-c').forEach(function (n) { n.classList.remove('on'); });
    var target = subMap[name];
    if (!target) return;
    document.querySelectorAll('#db .ni-c, #db .ni').forEach(function (n) {
      var lbl = n.querySelector('.nlbl');
      if (lbl && lbl.textContent.trim() === target) {
        n.classList.add('on');
        var sub = n.closest('.ni-sub');
        if (sub) {
          var parent = sub.previousElementSibling;
          if (parent && parent.classList.contains('ni')) parent.classList.add('on');
        }
      }
    });
  }

  function onScreenEnter(name) {
    if (name === 'dashboard') loadDashboard();
    if (name === 'hold')      loadHeldBills();
    if (name === 'verify')    loadVerifyQueue();
    if (name === 'payment')   window.loadPaymentQueue && window.loadPaymentQueue();
    if (name === 'delivery')  loadDeliveryQueue();
    if (name === 'bills')     loadBills();
    if (name === 'cancel')    loadCancellations();
  }

  /* ── Collapsibles ─────────────────────────────────────────────────────────── */
  window.toggleSection = function (bodyId, chevId) {
    var b = document.getElementById(bodyId), c = document.getElementById(chevId);
    if (!b) return;
    if (b.style.display === 'none') { b.style.display = ''; if (c) c.classList.add('open'); }
    else { b.style.display = 'none'; if (c) c.classList.remove('open'); }
  };

  window.toggleRp = function (hd, bdId, chevId) {
    var b = document.getElementById(bdId), c = document.getElementById(chevId);
    if (!b) return;
    if (b.style.display === 'none' || b.style.display === '') {
      b.style.display = 'block'; hd.classList.add('open'); if (c) c.classList.add('open');
    } else {
      b.style.display = 'none'; hd.classList.remove('open'); if (c) c.classList.remove('open');
    }
  };

  /* ══════════════════════════════════════════════════════
     DASHBOARD
     ══════════════════════════════════════════════════════ */
  function loadDashboard() {
    apiFetch('dashboard', {}, 'GET')
      .then(function (res) {
        if (!res || !res.success) {
          // Show error in alerts panel so we know what failed
          var list = document.getElementById('alerts-list');
          if (list) list.innerHTML = '<div class="aitem"><div class="aico err">⚠️</div><div>'
            + '<div class="anm">Dashboard load failed</div>'
            + '<div class="amt">' + (res && res.message ? res.message : 'Check server logs') + '</div>'
            + '</div></div>';
          return;
        }
        var d = res.data;

        // KPI cards
        setEl('kpi-bills-val',    d.billCounts ? (d.billCounts['BILLING'] || 0) + (d.billCounts['PAID'] || 0) + (d.billCounts['DELIVERED'] || 0) : '—');
        setEl('kpi-held-val',     d.billCounts ? (d.billCounts['HELD'] || 0) : '—');
        setEl('kpi-verify-val',   d.pendingVerification || 0);
        setEl('kpi-delivery-val', d.pendingDelivery || 0);
        setEl('kpi-partial-val',  d.billCounts ? (d.billCounts['PARTIALLY_PAID'] || 0) : '—');

        // Badges on tabs
        setEl('badge-held',     d.billCounts ? (d.billCounts['HELD'] || 0) : '0');
        setEl('badge-verify',   d.pendingVerification || 0);
        var payPending = d.billCounts ? ((d.billCounts['PAYMENT_READY'] || 0) + (d.billCounts['PARTIALLY_PAID'] || 0)) : 0;
        setEl('badge-payment',  payPending);
        setEl('badge-delivery', d.pendingDelivery || 0);

        // Quick action subtexts
        var heldN = d.billCounts ? (d.billCounts['HELD'] || 0) : 0;
        setEl('qa-held-sub',     heldN + ' held bill' + (heldN !== 1 ? 's' : ''));
        setEl('qa-verify-sub',   (d.pendingVerification || 0) + ' awaiting check');
        setEl('qa-delivery-sub', (d.pendingDelivery || 0) + ' paid bills ready');

        // Stat bar
        setEl('stat-verified',  d.pendingVerification !== undefined ? d.pendingVerification + ' pending' : '—');
        setEl('stat-delivered', d.pendingDelivery !== undefined ? d.pendingDelivery + ' pending' : '—');

        // Alerts
        buildAlerts(d);
      })
      .catch(function () {});

    // Load recent bills for the dashboard table
    apiFetch('index', {}, 'GET')
      .then(function (res) {
        if (!res || !res.success) {
          var tbody = document.getElementById('dash-tbody');
          if (tbody) tbody.innerHTML = '<tr><td colspan="5" style="padding:14px;color:var(--err);font-size:12px">'
            + '⚠ Could not load bills: ' + (res && res.message ? res.message : 'Server error') + '</td></tr>';
          return;
        }
        var bills = (res.data && res.data.bills) ? res.data.bills : [];
        setEl('stat-sales', fmt(bills.reduce(function (s, b) { return s + parseFloat(b.nGrandTotal || 0); }, 0)));
        setEl('stat-recv',  fmt(bills.reduce(function (s, b) { return s + parseFloat(b.nPendingAmount || 0); }, 0)));
        var total = (res.data && res.data.pagination) ? res.data.pagination.total : bills.length;
        setEl('stat-sales-sub', total + ' bills · loading…');
        renderDashTable(bills);
      })
      .catch(function () {});
  }

  function buildAlerts(d) {
    var list = document.getElementById('alerts-list');
    if (!list) return;
    var html = '';
    if (d.pendingVerification > 0) {
      html += '<div class="aitem"><div class="aico warn">⚠️</div><div>'
        + '<div class="anm">' + d.pendingVerification + ' bill' + (d.pendingVerification !== 1 ? 's' : '') + ' in verification queue</div>'
        + '<div class="amt">Awaiting pharmacist check</div></div></div>';
    }
    if (d.pendingDelivery > 0) {
      html += '<div class="aitem"><div class="aico inf">💰</div><div>'
        + '<div class="anm">' + d.pendingDelivery + ' bill' + (d.pendingDelivery !== 1 ? 's' : '') + ' ready for delivery</div>'
        + '<div class="amt">Paid · awaiting handover</div></div></div>';
    }
    if (d.billCounts && d.billCounts['HELD'] > 0) {
      html += '<div class="aitem"><div class="aico err">🔒</div><div>'
        + '<div class="anm">' + d.billCounts['HELD'] + ' bill' + (d.billCounts['HELD'] !== 1 ? 's' : '') + ' currently held</div>'
        + '<div class="amt">Auto-expire after 4 hours</div></div></div>';
    }
    if (!html) {
      html = '<div style="font-size:11px;color:var(--tx3);padding:8px 4px">No active alerts ✓</div>';
    }
    list.innerHTML = html;
    var badge = document.getElementById('alert-badge');
    if (badge) {
      var count = (d.pendingVerification || 0) + (d.pendingDelivery || 0) + (d.billCounts && d.billCounts['HELD'] ? d.billCounts['HELD'] : 0);
      badge.textContent = count;
    }
  }

  function renderDashTable(bills) {
    var tbody = document.getElementById('dash-tbody');
    if (!tbody) return;
    var filtered = bills.filter(function (b) {
      if (_dashFilter && b.nBillState !== _dashFilter) return false;
      if (_dashSearch) {
        var q = _dashSearch.toLowerCase();
        return (b.vBillNumber || '').toLowerCase().includes(q)
            || (b.vCustomerName || '').toLowerCase().includes(q);
      }
      return true;
    });
    if (!filtered.length) {
      tbody.innerHTML = '<tr><td colspan="5"><div class="empty-state"><div class="empty-state-ico">🧾</div><div class="empty-state-ttl">No bills found</div></div></td></tr>';
      return;
    }
    tbody.innerHTML = filtered.slice(0, 10).map(function (b) {
      var rowCls = b.nBillState === 'HELD' ? 'row-locked' : b.nBillState === 'PARTIALLY_PAID' ? 'row-warn' : b.nBillState === 'CANCELLED' ? 'row-err' : '';
      var _effState = (_rejectedBillIds[String(b.nId)] || (b.nBillState==='BILLING'&&b.nVerificationStatus==='REJECTED')) ? 'VERIFICATION_REJECTED' : (b.nBillState||'');  // [FIX-2026-06-11-J]
      var _rejReason = _effState === 'VERIFICATION_REJECTED'
        ? (b.vRejectionReason || b.vRejectionNotes || b.vNotes || '') : '';
      return '<tr class="' + rowCls + '" style="cursor:pointer" data-bid="' + b.nId + '" data-state="' + _effState + '" data-reason="' + esc(_rejReason) + '" onclick="window.dashBillClick(this)" onmouseenter="window.showRejTip(event,this)" onmouseleave="window.hideRejTip()">'
        + '<td><span class="bill-no">' + esc(b.vBillNumber || '—') + '</span></td>'
        + '<td>' + esc(b.vCustomerName || 'Walk-in') + '</td>'
        + '<td class="amount-big">' + fmt(b.nGrandTotal) + '</td>'
        + '<td>' + statePill(_effState) + '</td>'
        + '<td style="font-size:11px;color:var(--tx3)">' + esc(b.dCreatedAt || '—') + '</td>'
        + '</tr>';
    }).join('');
  }

  window.dashFilterClick = function (el, state) {
    document.querySelectorAll('#dash-filter-tabs .pill').forEach(function (p) { p.classList.remove('on'); });
    el.classList.add('on');
    _dashFilter = state;
    // re-render from cache if available
    var tbody = document.getElementById('dash-tbody');
    if (tbody) loadDashboard();
  };

  window.dashSearch = function (val) {
    _dashSearch = val;
    loadDashboard();
  };

  /* ══════════════════════════════════════════════════════
     POS — DRUG SEARCH
     ══════════════════════════════════════════════════════ */
  var _drugSearchTimer = null;

  window.drugSearchKeydown = function (e) {
    var rows = document.querySelectorAll('#search-drop-body .sdrow');
    var highlighted = document.querySelector('#search-drop-body .sdrow.hl');
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      if (!highlighted && rows.length) { rows[0].classList.add('hl'); rows[0].style.background = 'var(--phb)'; }
      else if (highlighted) {
        highlighted.classList.remove('hl'); highlighted.style.background = '';
        var next = highlighted.nextElementSibling;
        if (next && next.classList.contains('sdrow')) { next.classList.add('hl'); next.style.background = 'var(--phb)'; }
      }
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      if (highlighted) {
        highlighted.classList.remove('hl'); highlighted.style.background = '';
        var prev = highlighted.previousElementSibling;
        if (prev && prev.classList.contains('sdrow')) { prev.classList.add('hl'); prev.style.background = 'var(--phb)'; }
      }
    } else if (e.key === 'Enter') {
      e.preventDefault();
      if (highlighted) { highlighted.click(); }
      else if (rows.length === 1) { rows[0].click(); }
    } else if (e.key === 'Escape') {
      document.getElementById('search-drop').style.display = 'none';
      e.target.blur();
    }
  };

  window.drugSearchInput = function (val) {
    clearTimeout(_drugSearchTimer);
    var drop = document.getElementById('search-drop');
    var body = document.getElementById('search-drop-body');
    if (val.length < 2) {
      body.innerHTML = '<div style="padding:12px;text-align:center;color:var(--tx3);font-size:12px">Type at least 2 characters to search…</div>';
      drop.style.display = 'block';
      return;
    }
    _drugSearchTimer = setTimeout(function () {
      body.innerHTML = '<div style="padding:10px 12px;font-size:11px;color:var(--tx3)">Searching…</div>';
      drop.style.display = 'block';
      var params = new URLSearchParams({ q: val });
      fetch(BASE_URL + '/billing/drugs/search?' + params.toString(), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        var drugs = (res && res.success) ? ((res.data && res.data.drugs) ? res.data.drugs : (Array.isArray(res.data) ? res.data : [])) : [];  // [FIX-2026-06-11-F]
        // Flatten: one row per batch (FEFO — already sorted by expiry)
        var rows = [];
        drugs.forEach(function(drug) {
          // Handle both nested {batches:[...]} and flat row formats  [FIX-2026-06-11-F]
          if (drug.batches && Array.isArray(drug.batches)) {
            drug.batches.forEach(function(batch) {
              rows.push({
                drug_id:      drug.drug_id,
                generic_name: drug.generic_name,
                brand_name:   drug.brand_name,
                form:         drug.dosage_form || drug.form || '',
                strength:     drug.strength,
                gst_pct:      batch.gst_pct,
                batch_id:     batch.batch_id,
                batch_number: batch.batch_number,
                expiry_date:  batch.expiry_date,
                mrp:          batch.mrp,
                selling_price:batch.sale_price || batch.selling_price,
                stock_qty:    batch.stock_qty,
                in_stock:     batch.in_stock
              });
            });
          } else {
            // Flat row — drug itself is a batch row
            rows.push({
              drug_id:      drug.drug_id      || drug.nDrugId,
              generic_name: drug.generic_name || drug.vGenericName || drug.vDrugName || '',
              brand_name:   drug.brand_name   || drug.vBrandName   || '',
              form:         drug.dosage_form  || drug.form         || drug.vDosageForm || '',
              strength:     drug.strength     || drug.vStrength    || '',
              gst_pct:      drug.gst_pct      || drug.nGstPct      || 0,
              batch_id:     drug.batch_id     || drug.nBatchId,
              batch_number: drug.batch_number || drug.vBatchNumber || '',
              expiry_date:  drug.expiry_date  || drug.dExpiryDate  || '',
              mrp:          drug.mrp          || drug.nMrp         || 0,
              selling_price:drug.sale_price   || drug.selling_price || drug.nSellingPrice || 0,
              stock_qty:    drug.stock_qty    || drug.nQtyAvailable || 0,
              in_stock:     drug.in_stock     !== undefined ? drug.in_stock : (drug.stock_qty > 0)
            });
          }
        });
        if (!rows.length) {
          body.innerHTML = '<div style="padding:12px;text-align:center;color:var(--tx3);font-size:12px">No drugs found for "<b>' + esc(val) + '</b>"</div>';
          drop.style.display = 'block';
          return;
        }
        _drugSearchResults = rows;

        // Group rows by drug_id to detect multi-batch drugs
        var drugGroups = {};
        rows.forEach(function(d, idx) {
          if (!drugGroups[d.drug_id]) drugGroups[d.drug_id] = { totalStock: 0, batches: [] };
          drugGroups[d.drug_id].totalStock += (d.stock_qty || 0);
          drugGroups[d.drug_id].batches.push(idx);
        });

        var html = '<div style="display:grid;grid-template-columns:1fr 90px 70px 60px 60px 60px;gap:6px;padding:5px 12px;background:var(--sur2);font-size:9.5px;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:.4px">'
          + '<span>Drug</span><span>Batch</span><span>Expiry</span><span style="text-align:right">Stock</span><span style="text-align:right">MRP</span><span></span></div>';
        html += rows.map(function (d, idx) {
          var expStyle = 'color:var(--ok)';
          if (d.expiry_date) {
            var months = (new Date(d.expiry_date) - new Date()) / (1000*60*60*24*30);
            if (months < 3) expStyle = 'color:var(--err);font-weight:700';
            else if (months < 6) expStyle = 'color:var(--warn);font-weight:600';
          }
          var stockStyle = d.stock_qty > 0 ? 'color:var(--ok);font-weight:700' : 'color:var(--err);font-weight:700';
          var grp = drugGroups[d.drug_id];
          var isMulti = grp && grp.batches.length > 1 && grp.batches[0] === idx; // show split btn only on first batch row
          return '<div class="sdrow" data-idx="' + idx + '">'
            + '<div>'
              + '<div style="font-size:12px;font-weight:700;color:var(--tx)">' + esc(d.brand_name || d.generic_name) + ' <span style="color:var(--tx3);font-size:10px;font-weight:400">' + esc(d.strength || '') + '</span></div>'
              + '<div style="font-size:10px;color:var(--tx3)">' + esc(d.generic_name) + (d.form ? ' · ' + esc(d.form) : '') + ' · GST ' + esc(d.gst_pct || 0) + '%'
              + (isMulti ? ' <span style="color:var(--accent);font-weight:700">· ' + grp.batches.length + ' batches · Total: ' + grp.totalStock + ' units</span>' : '')
              + '</div>'
            + '</div>'
            + '<div><span class="sd-batch">' + esc(d.batch_number || '—') + '</span></div>'
            + '<div><span style="font-size:10px;' + expStyle + '">' + esc(d.expiry_date || '—') + '</span></div>'
            + '<div style="font-size:11px;' + stockStyle + ';text-align:right">' + (d.stock_qty || 0) + '</div>'
            + '<div style="font-size:12px;font-weight:700;font-family:monospace;text-align:right">&#8377;' + parseFloat(d.mrp || 0).toFixed(2) + '</div>'
            + '<div style="display:flex;flex-direction:column;gap:3px">'
              + '<button class="sd-add" data-idx="' + idx + '">+ Add</button>'
              + (isMulti ? '<button class="sd-split" data-drugid="' + d.drug_id + '" style="font-size:9px;padding:2px 4px;background:var(--sur2);border:1px solid var(--bdl);border-radius:4px;cursor:pointer;white-space:nowrap">Split</button>' : '')
            + '</div>'
            + '</div>';
        }).join('');
        body.innerHTML = html;
        body.querySelectorAll('.sdrow').forEach(function(row) {
          row.addEventListener('click', function() { addToCart(_drugSearchResults[+this.dataset.idx]); });
        });
        body.querySelectorAll('.sd-add').forEach(function(btn) {
          btn.addEventListener('click', function(e) { e.stopPropagation(); addToCart(_drugSearchResults[+this.dataset.idx]); });
        });
        body.querySelectorAll('.sd-split').forEach(function(btn) {
          btn.addEventListener('click', function(e) {
            e.stopPropagation();
            var drugId = +this.dataset.drugid;
            window.showBatchSplitPanel(drugId);
          });
        });
        drop.style.display = 'block';
      })
      .catch(function (err) {
        body.innerHTML = '<div style="padding:12px;text-align:center;color:var(--err);font-size:12px">Search error — ' + err.message + '</div>';
        drop.style.display = 'block';
      });
    }, 250);
  };

  // ── Multi-batch split panel ──────────────────────────────────────────────
  window.showBatchSplitPanel = function(drugId) {
    var batches = (_drugSearchResults || []).filter(function(d) {
      return d.drug_id === drugId && (d.stock_qty || 0) > 0;
    });
    if (!batches.length) return;

    var box = document.getElementById('pc-split-box');
    if (!box) {
      box = document.createElement('div');
      box.id = 'pc-split-box';
      box.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:2000;display:flex;align-items:center;justify-content:center';
      document.body.appendChild(box);
    }

    var d0 = batches[0];
    var totalStock = batches.reduce(function(s,b){ return s + (b.stock_qty||0); }, 0);

    var batchRows = batches.map(function(b, i) {
      return '<div style="display:grid;grid-template-columns:80px 80px 60px 1fr;gap:8px;align-items:center;padding:6px 0;border-bottom:1px solid var(--bdl)">'
        + '<span class="sd-batch" style="font-size:11px">' + esc(b.batch_number) + '</span>'
        + '<span style="font-size:11px;color:var(--tx3)">' + esc(b.expiry_date) + '</span>'
        + '<span style="font-size:11px;color:var(--ok);font-weight:700">' + b.stock_qty + ' avail</span>'
        + '<input type="number" min="0" max="' + b.stock_qty + '" value="0"'
        + ' data-bi="' + i + '"'
        + ' style="width:70px;padding:4px 6px;border:1px solid var(--bdl);border-radius:6px;font-size:12px"'
        + ' oninput="window.updateSplitTotal()" />'
        + '</div>';
    }).join('');

    box.innerHTML = '<div style="background:var(--sur);border-radius:14px;padding:22px 24px;width:min(440px,94vw);box-shadow:0 8px 40px rgba(0,0,0,.3)">'
      + '<div style="font-weight:700;font-size:14px;margin-bottom:4px">' + esc(d0.brand_name || d0.generic_name) + ' ' + esc(d0.strength||'') + '</div>'
      + '<div style="font-size:11px;color:var(--tx3);margin-bottom:12px">' + esc(d0.generic_name) + (d0.form?' · '+esc(d0.form):'') + ' · Total available: <b style="color:var(--ok)">' + totalStock + ' units</b></div>'
      + '<div style="font-size:10px;font-weight:700;color:var(--tx3);display:grid;grid-template-columns:80px 80px 60px 1fr;gap:8px;padding-bottom:4px;border-bottom:2px solid var(--bdl)">'
      + '<span>BATCH</span><span>EXPIRY</span><span>AVAIL</span><span>QTY TO ADD</span></div>'
      + batchRows
      + '<div style="margin-top:12px;font-size:12px;color:var(--tx2)">Total selected: <b id="split-total" style="font-size:16px;color:var(--ok)">0</b> units</div>'
      + '<div style="display:flex;gap:10px;margin-top:14px;justify-content:flex-end">'
      + '<button class="btn btns" style="min-width:80px" onclick="window.closeSplitPanel()">Cancel</button>'
      + '<button class="btn btnp" style="min-width:100px" onclick="window.applySplitBatches(' + drugId + ')">Add to Cart</button>'
      + '</div></div>';

    box.style.display = 'flex';
    // store batches reference for apply
    box._batches = batches;
  };

  window.updateSplitTotal = function() {
    var box = document.getElementById('pc-split-box');
    if (!box) return;
    var total = 0;
    box.querySelectorAll('input[type="number"]').forEach(function(inp) {
      total += parseInt(inp.value) || 0;
    });
    var el = document.getElementById('split-total');
    if (el) el.textContent = total;
  };

  window.applySplitBatches = function(drugId) {
    var box = document.getElementById('pc-split-box');
    if (!box || !box._batches) return;
    var inputs = box.querySelectorAll('input[type="number"]');
    var added = 0;
    box._batches.forEach(function(b, i) {
      var qty = parseInt(inputs[i] ? inputs[i].value : 0) || 0;
      if (qty <= 0) return;
      // Check if already in cart
      var existing = _cart.find(function(c) { return c.id === b.drug_id && c.batchId === b.batch_id; });
      if (existing) {
        existing.qty = Math.min(existing.qty + qty, b.stock_qty);
      } else {
        _cartDirty = true;  // [FIX-2026-06-11]
    _cart.push({
          id: b.drug_id, name: (b.brand_name || b.generic_name) + ' ' + (b.strength||''),
          form: b.dosage_form || b.form || '', batchId: b.batch_id, batch: b.batch_number,
          exp: b.expiry_date, qty: qty, mrp: parseFloat(b.mrp||0),
          discPct: 0, gstPct: parseFloat(b.gst_pct)||0, lineTotal: 0,
          stockQty: parseInt(b.stock_qty)||null
        });
      }
      added += qty;
    });
    box.style.display = 'none';
    document.getElementById('search-drop').style.display = 'none';
    document.getElementById('drug-search-input').value = '';
    if (added) { renderCart(); toast(added + ' units added across batches'); }
    else toast('No qty entered', 'err');
  };
  // ─────────────────────────────────────────────────────────────────────────

  window.addToCart = function (drug) {
    // drug may arrive as a JSON string (from inline onclick attr) or object
    if (typeof drug === 'string') {
      try { drug = JSON.parse(drug); } catch(e) { return; }
    }
    if (!drug || !drug.drug_id) return;
    // Check if same drug+batch already in cart
    var existing = _cart.find(function (c) {
      return c.id === drug.drug_id && c.batchId === (drug.batch_id || null);
    });
    if (existing) {
      existing.qty++;
    } else {
      _cart.push({
        id:       drug.drug_id,
        name:     (drug.brand_name || drug.generic_name) + ' ' + (drug.strength || ''),
        form:     drug.dosage_form || drug.form || '',
        batchId:  drug.batch_id  || null,
        batch:    drug.batch_number || '—',
        exp:      drug.expiry_date  || '—',
        qty:      1,
        mrp:      parseFloat(drug.mrp || drug.selling_price || 0),
        discPct:  0,
        gstPct:   parseFloat(drug.gst_pct) || 0,
        lineTotal:0,
        stockQty: drug.stock_qty ? parseInt(drug.stock_qty) : null
      });
    }
    document.getElementById('search-drop').style.display = 'none';
    document.getElementById('drug-search-input').value = '';
    renderCart();
    toast('✓ ' + drug.generic_name + ' added to cart');
  };

  function renderCart() {
    var tbody = document.getElementById('cart-tbody');
    var emptyRow = document.getElementById('cart-empty-row');
    if (!_cart.length) {
      tbody.innerHTML = '';
      tbody.appendChild(emptyRow || createCartEmptyRow());
      updateBillSummary();
      setEl('cart-summary', '0 items');
      if (!_billId) setEl('bill-number-display', 'New Bill · DRAFT');
      return;
    }
    // Remove empty row if present
    var er = document.getElementById('cart-empty-row');
    if (er) er.remove();

    var rows = _cart.map(function (item, idx) {
      var lineTotal = calcLineTotal(item);
      item.lineTotal = lineTotal;
      return '<tr>'
        + '<td>' + (idx + 1) + '</td>'
        + '<td><div class="drug-name">' + esc(item.name) + '</div><div class="drug-generic">' + esc(item.form) + '</div></td>'
        + '<td><span class="sd-batch">' + esc(item.batch) + '</span></td>'
        + '<td><span style="color:var(--ok);font-size:11px">' + esc(item.exp) + '</span></td>'
        + '<td>'
        + '<input class="fi qty-input" type="number" min="1"'
        + ' data-stock="' + (item.stockQty || '') + '"'
        + ' data-idx="' + idx + '"'
        + ' value="' + item.qty + '"'
        + ' style="width:60px;' + (item.stockQty && item.qty > item.stockQty ? 'border:2px solid var(--err);background:#fff0f0;color:var(--err);font-weight:700' : '') + '"'
        + ' oninput="liveQtyCheck(this)" onblur="updateQty(' + idx + ',this.value)" onchange="updateQty(' + idx + ',this.value)"/>'
        + (item.stockQty > 0 ? '<div style="font-size:9px;color:' + (item.qty > item.stockQty ? 'var(--err)' : 'var(--ok)') + ';font-weight:600;margin-top:1px">' + (item.qty > item.stockQty ? '⚠ Avail: ' : 'Stock: ') + item.stockQty + '</div>' : '')
        + '</td>'
        + '<td class="amount-big">' + fmt(item.mrp) + '</td>'
        + '<td><input class="fi" type="number" min="0" max="100" value="' + item.discPct + '" onchange="updateDisc(' + idx + ',this.value)"/></td>'
        + '<td>' + item.gstPct + '%</td>'
        + '<td class="line-total">' + fmt(lineTotal) + '</td>'
        + '<td><button class="rmv-btn" onclick="removeCartItem(' + idx + ')">×</button></td>'
        + '</tr>';
    });
    tbody.innerHTML = rows.join('');
    var units = _cart.reduce(function (s, c) { return s + c.qty; }, 0);
    setEl('cart-summary', _cart.length + ' item' + (_cart.length !== 1 ? 's' : '') + ' · ' + units + ' units');
    updateBillSummary();
    // [FIX-2026-06-11-N] Auto-save 3s after any cart change (items branch)
    clearTimeout(window._autoDraftTimer);
    window._autoDraftTimer = setTimeout(function() {
      if (_cart.length > 0 && !_autoSaving) {
        _autoSaving = true;
        var savedId = _billId;
        saveBillThen(function(billId) {
          _autoSaving = false;
          var disp = 'Bill #' + billId + ' · auto-saved';
          setEl('bill-number-display', disp);
          setTimeout(function(){
            setEl('bill-number-display', 'Bill #' + billId);
          }, 2000);
        });
      }
    }, 3000);
  }

  function createCartEmptyRow() {
    var tr = document.createElement('tr');
    tr.id = 'cart-empty-row';
    tr.innerHTML = '<td colspan="10"><div class="cart-empty"><div class="big">🛒</div><div>No items added yet — search for a drug above or press <kbd style="font-size:11px;background:var(--sur2);border:1px solid var(--bdl);border-radius:4px;padding:1px 5px;font-family:monospace">F2</kbd></div></div></td>';
    return tr;
  }

  function calcLineTotal(item) {
    var base = item.qty * item.mrp;
    var disc = base * (item.discPct / 100);
    var taxable = base - disc;
    return taxable * (1 + item.gstPct / 100);
  }

  window.updateQty = function (idx, v) {
    if (!_cart[idx]) return;
    var parsed   = Math.max(1, parseInt(v) || 1);
    var item     = _cart[idx];
    var maxStock = item.stockQty;

    if (maxStock && parsed > maxStock) {
      var otherBatches = (_drugSearchResults || []).filter(function(d) {
        return d.drug_id === item.id && d.batch_number !== item.batch && (d.stock_qty || 0) > 0;
      });

      var box = document.getElementById('pc-stock-box');
      if (!box) {
        box = document.createElement('div');
        box.id = 'pc-stock-box';
        box.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:2000;display:flex;align-items:center;justify-content:center';
        document.body.appendChild(box);
      }

      var batchHtml = '';
      if (otherBatches.length) {
        batchHtml = '<div style="margin-top:12px;font-size:12px;font-weight:600;color:var(--tx2)">Other available batches:</div>'
          + '<div style="margin-top:6px;display:flex;flex-direction:column;gap:6px">'
          + otherBatches.map(function(b, bi) {
              return '<button class="btn btns" style="text-align:left;padding:8px 12px;font-size:12px" '
                + 'data-bi="' + bi + '" data-idx="' + idx + '">'
                + '<b>' + esc(b.batch_number) + '</b>'
                + ' &nbsp;&middot;&nbsp; Exp: ' + esc(b.expiry_date)
                + ' &nbsp;&middot;&nbsp; <span style="color:var(--ok);font-weight:700">' + (b.stock_qty||0) + ' units</span>'
                + ' &nbsp;&middot;&nbsp; &#8377;' + parseFloat(b.mrp||0).toFixed(2)
                + '</button>';
            }).join('')
          + '</div>';
      }

      box.innerHTML = '<div style="background:var(--sur);border-radius:14px;padding:24px 28px;width:min(400px,92vw);box-shadow:0 8px 40px rgba(0,0,0,.3)">'
        + '<div style="font-size:13px;font-weight:600;color:var(--tx);margin-bottom:8px">Insufficient Stock</div>'
        + '<div style="font-size:11px;color:var(--tx2);margin-bottom:12px">' + esc(item.name) + ' &nbsp;&middot;&nbsp; Batch: ' + esc(item.batch) + '</div>'
        + '<div style="font-size:36px;font-weight:800;color:var(--err);text-align:center;padding:12px 0">'
        + maxStock + '<span style="font-size:14px;font-weight:400;color:var(--tx3)"> units available</span></div>'
        + '<div style="font-size:11px;color:var(--tx3);text-align:center;margin-bottom:4px">You entered: ' + parsed + ' units</div>'
        + batchHtml
        + '<div style="display:flex;gap:10px;margin-top:16px;justify-content:flex-end">'
        + '<button class="btn btns" style="min-width:90px" id="pc-stock-use">Use ' + maxStock + '</button>'
        + '<button class="btn btnp" style="min-width:90px" id="pc-stock-ok">OK, Edit</button>'
        + '</div></div>';

      box.style.display = 'flex';

      document.getElementById('pc-stock-use').onclick = function() {
        box.style.display = 'none';
        window.updateQtyForce(idx, maxStock);
      };
      document.getElementById('pc-stock-ok').onclick = function() {
        box.style.display = 'none';
        var inputs = document.querySelectorAll('#cart-tbody input[type="number"]');
        if (inputs[idx]) inputs[idx].value = item.qty;
      };
      box.querySelectorAll('[data-bi]').forEach(function(btn) {
        btn.onclick = function() {
          var bi  = +this.dataset.bi;
          var cartIdx = +this.dataset.idx;
          box.style.display = 'none';
          window.switchBatch(cartIdx, otherBatches[bi]);
        };
      });

      var inputs = document.querySelectorAll('#cart-tbody input[type="number"]');
      if (inputs[idx]) inputs[idx].value = item.qty;
      return;
    }

    item.qty = parsed;
    _cartDirty = true;  // [FIX-2026-06-11]
    renderCart();
  };

  // Live qty validation — highlights red immediately while typing
  window.liveQtyCheck = function(input) {
    var stock = parseInt(input.dataset.stock) || 0;
    var val   = parseInt(input.value) || 0;
    if (stock && val > stock) {
      input.style.border = '2px solid var(--err)';
      input.style.background = '#fff0f0';
      input.style.color = 'var(--err)';
      input.style.fontWeight = '700';
    } else {
      input.style.border = '';
      input.style.background = '';
      input.style.color = '';
      input.style.fontWeight = '';
    }
  };

  window.updateQtyForce = function(idx, qty) {
    if (!_cart[idx]) return;
    _cart[idx].qty = qty;
    renderCart();
  };

  window.switchBatch = function(idx, newDrug) {
    if (!_cart[idx]) return;
    var item  = _cart[idx];
    item.batchId  = newDrug.batch_id;
    item.batch    = newDrug.batch_number;
    item.exp      = newDrug.expiry_date;
    item.mrp      = parseFloat(newDrug.mrp || newDrug.selling_price || 0);
    item.gstPct   = parseFloat(newDrug.gst_pct) || item.gstPct;
    item.stockQty = parseInt(newDrug.stock_qty) || null;
    item.qty      = 1;
    renderCart();
    toast('Switched to batch ' + newDrug.batch_number);
  };
  window.updateDisc = function (idx, v) { if (_cart[idx]) { _cart[idx].discPct = Math.min(100, Math.max(0, parseFloat(v) || 0)); renderCart(); } };
  window.removeCartItem = function (idx) { _cart.splice(idx, 1); _cartDirty = true; renderCart(); toast('Item removed'); };  // [FIX-2026-06-11]

  function updateBillSummary() {
    var subtotal = 0, discount = 0, gst = 0;
    _cart.forEach(function (item) {
      var base = item.qty * item.mrp;
      var disc = base * (item.discPct / 100);
      var taxable = base - disc;
      var gstAmt = taxable * (item.gstPct / 100);
      subtotal += base;
      discount += disc;
      gst      += gstAmt;
    });
    var taxable = subtotal - discount;
    var grand   = taxable + gst;
    setEl('t-subtotal', fmt(subtotal));
    setEl('t-discount',  discount > 0 ? '− ' + fmt(discount) : '— ₹0.00');
    setEl('t-taxable',  fmt(taxable));
    setEl('t-cgst',     fmt(gst / 2));
    setEl('t-sgst',     fmt(gst / 2));
    setEl('t-grand',    fmt(grand));
    // Update customer strip
    var custName = document.getElementById('cust-name');
    var custPh   = document.getElementById('cust-phone');
    setEl('bill-cust-name',  custName  ? custName.value  : 'Walk-in');
    setEl('bill-cust-phone', custPh && custPh.value ? custPh.value : '—');
  }

  window.clearCart = function () {
    if (!_cart.length) return;
    pcConfirm('Clear all items from cart?', function() {
      _cart = [];
      renderCart();
      toast('Cart cleared');
    });
  };

  window.applyBulkDiscount = function () {
    pcPrompt('Enter bulk discount % (0–30):', '', function(val) {
      var pct = parseFloat(val);
      if (isNaN(pct) || pct < 0 || pct > 30) { toast('Invalid discount', 'err'); return; }
      _cart.forEach(function (item) { item.discPct = pct; });
      renderCart();
      toast('Bulk discount of ' + pct + '% applied');
    });
  };

  window.addManualLine = function () {
    pcPrompt('Drug name / description:', '', function(name) {
    pcPrompt('Unit price (MRP):', '0', function(mrpStr) {
      var mrp = parseFloat(mrpStr) || 0;
      if (isNaN(mrp) || mrp < 0) { toast('Invalid price', 'err'); return; }
    _cart.push({ id: 'manual_' + Date.now(), name: name, form: 'Manual', batchId: null, batch: '—', exp: '—', qty: 1, mrp: mrp, discPct: 0, gstPct: 0, lineTotal: mrp });
      renderCart();
    }); // pcPrompt MRP
    }); // pcPrompt name
  };

  /* ── POS Actions ──────────────────────────────────────────────────────────── */
  window.openCustomerLookup = function () { toast('Customer lookup — coming soon'); };
  window.openNewCustomer    = function () { toast('New customer form — coming soon'); };


  // ── Stock guard — called before verify/payment ───────────────────────────
  function checkCartStock() {
    var over = _cart.filter(function(item) {
      return item.stockQty !== null && item.qty > item.stockQty;
    });
    return over.length ? over : null;
  }
  // ─────────────────────────────────────────────────────────────────────────

  // [FIX-2026-06-11-L] Save current bill as draft without sending anywhere
  window.saveDraft = function () {
    if (!_cart.length) { toast('Add items before saving', 'err'); return; }
    _cartDirty = true;  // [FIX-2026-06-11-N] force save even if not dirty
    setEl('bill-number-display', (_billId ? 'Bill #' + _billId : 'New Bill') + ' · saving…');
    saveBillThen(function(billId) {
      setEl('bill-number-display', 'Bill #' + billId + ' · saved');
      setTimeout(function(){ setEl('bill-number-display', 'Bill #' + billId); }, 2000);
      toast('✓ Draft saved — Bill #' + billId);
    });
  };

  window.sendToVerification = function () {
    if (!_cart.length) { toast('Add at least one item before sending for verification', 'err'); return; }
    var over = checkCartStock();
    if (over) {
      toast(over.length + ' item(s) exceed available stock — please fix qty before verifying', 'err');
      return;
    }
    saveBillThen(function (billId) {
      apiFetch('sendToVerification', { billId: billId })
        .then(function (res) {
          if (res && res.success) {
            toast('🔍 Bill #' + billId + ' sent to verification');
            _cart = []; renderCart();
            resetPOSForm();
            showScreen('verify', document.getElementById('tab-verify'));
          } else {
            toast((res && res.errors && res.errors[0]) || 'Failed to send to verification', 'err');
          }
        });
    });
  };

  // Flow 2: Proceed directly to payment (no verification step)
  window.proceedToPayment = function () {
    if (!_cart.length) { toast('Add at least one item before proceeding to payment', 'err'); return; }
    var over = checkCartStock();
    if (over) {
      toast(over.length + ' item(s) exceed available stock — please fix qty before payment', 'err');
      return;
    }
    saveBillThen(function (billId) {
      // Move bill directly to PAYMENT_READY (skip verification queue)
      apiFetch('sendToPayment', { billId: billId })
        .then(function (res) {
          if (res && res.success) {
            toast('💰 Bill ready for payment');
            _cart = []; renderCart();
            resetPOSForm();
            showScreen('payment', document.getElementById('tab-payment'));
            setTimeout(function () { openPayPanel(billId); }, 400);
          } else {
            toast((res && res.errors && res.errors[0]) || 'Failed to proceed to payment', 'err');
          }
        });
    });
  };

  window.holdBill = function () {
    if (!_cart.length) { toast('Add at least one item to hold a bill', 'err'); return; }
    pcPrompt('Reason for holding this bill (optional):', '', function(reason) {
      if (!reason) reason = 'On hold';
      // [FIX-2026-06-11] If bill already exists and cart unchanged, skip re-save to avoid duplicate error
      var doHold = function(billId) {
        apiFetch('holdBill', { billId: billId, reason: reason, counterId: 1 })
          .then(function (res) {
            if (res && res.success) {
              toast('Bill held — only you can retrieve it');
              _cart = []; _cartDirty = false;
              renderCart();
              resetPOSForm();
              showScreen('hold', document.getElementById('tab-hold'));
            } else {
              toast((res && res.errors && res.errors[0]) || 'Failed to hold bill', 'err');
            }
          });
      };
      if (_billId && !_cartDirty) {
        // Cart unchanged since last save/retrieve — hold directly, no re-save needed
        doHold(_billId);
      } else {
        saveBillThen(doHold);
      }
    }); // pcPrompt holdBill
  };

  // [FIX-2026-06-11-O] 3-button save prompt for Esc key
  // ── resetPOSForm — called on Esc, cancel, new bill, after save ──────────────
  function resetPOSForm() {
    var nameEl  = document.getElementById('cust-name');
    var phoneEl = document.getElementById('cust-phone');
    var rxEl    = document.getElementById('cust-rx');
    if (nameEl)  nameEl.value  = 'Walk-in Customer';
    if (phoneEl) phoneEl.value = '';
    if (rxEl)    rxEl.value    = '';
    _selectedCustomerId = null;
    _billId    = null;
    _cartDirty = false;
    // Clear customer ID badge
    var badge = document.getElementById('bill-cust-id-badge');
    if (badge) { badge.style.display = 'none'; badge.textContent = ''; }
    // Sync bill summary card
    if (typeof syncCustomerStrip === 'function') syncCustomerStrip();
    setEl('bill-number-display', 'New Bill · DRAFT');
    var stateBadge = document.getElementById('bill-state-badge');
    if (stateBadge) stateBadge.textContent = 'BILLING';
  }

  window.showSavePrompt = function() {
    var box = document.getElementById('pc-save-prompt');
    if (!box) {
      box = document.createElement('div');
      box.id = 'pc-save-prompt';
      box.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:2000;display:flex;align-items:center;justify-content:center';
      document.body.appendChild(box);
    }
    var billLabel = _billId ? 'Bill #' + _billId : 'this bill';
    box.innerHTML = '<div style="background:var(--sur);border-radius:14px;padding:24px 28px;width:min(360px,92vw);box-shadow:0 8px 40px rgba(0,0,0,.3)">'
      + '<div style="font-size:15px;font-weight:700;margin-bottom:6px">Save changes?</div>'
      + '<div style="font-size:12px;color:var(--tx2);margin-bottom:20px">You have unsaved changes to ' + esc(billLabel) + '. Save before leaving?</div>'
      + '<div style="display:flex;flex-direction:column;gap:8px">'
      + '<button id="ssp-save"    class="btn btnp"  style="width:100%">&#128190; Save Draft &amp; Go to Dashboard</button>'
      + '<button id="ssp-nosave" class="btn btns"  style="width:100%">Leave without saving</button>'
      + '<button id="ssp-cancel" class="btn" style="width:100%;background:var(--sur2);border:1px solid var(--bdl)">&#10005; Stay on this bill</button>'
      + '</div></div>';
    box.style.display = 'flex';
    var close = function() { box.style.display = 'none'; };
    document.getElementById('ssp-save').onclick = function() {
      close();
      _cartDirty = true;
      saveBillThen(function(billId) {
        toast('Draft saved — Bill #' + billId);
        window.showScreen('dashboard', document.getElementById('tab-dashboard'));
      });
    };
    document.getElementById('ssp-nosave').onclick = function() {
      close();
      _cart = []; renderCart();
      resetPOSForm();
      window.showScreen('dashboard', document.getElementById('tab-dashboard'));
    };
    document.getElementById('ssp-cancel').onclick = close;
    box.onclick = function(e) { if (e.target === box) close(); };
  };

  window.cancelBill = function () {
    if (!_cart.length && !_billId) { toast('Nothing to cancel', 'err'); return; }
    // [FIX-2026-06-11-O] Different message based on whether bill is saved or not
    var msg = _billId
      ? 'Cancel Bill #' + _billId + '? This will permanently delete the bill and cannot be undone.'
      : 'Clear the cart? All items will be removed.';
    pcConfirm(msg, function() {
      if (_billId) {
        apiFetch('cancelBill', { billId: _billId, reason: 'Operator cancelled' })
          .then(function (res) {
            if (res && res.success) {
              _cart = []; _cartDirty = false;
              clearTimeout(window._autoDraftTimer);
              renderCart();
              resetPOSForm();
              toast('Bill cancelled and removed');
            } else {
              toast('Failed to cancel bill', 'err');
            }
          });
      } else {
        _cart = []; _cartDirty = false;
        clearTimeout(window._autoDraftTimer);
        renderCart();
        resetPOSForm();
        toast('Cart cleared');
      }
    }); // pcConfirm cancelBill
  };

function saveBillThen(callback) {
  if (!_cart.length) { toast('Add at least one item first', 'err'); return; }
  // [FIX-2026-06-11-N] If bill exists but cart is dirty, update it on server first
  if (_billId && !_cartDirty) { callback(_billId); return; }
  if (_billId && _cartDirty) {
    var updatePayload = {
      billId: _billId,
      items: _cart.map(function(item) {
        return {
          nDrugId:      item.id,      nBatchId:     item.batchId,
          vDrugName:    item.name,    vBatchNumber: item.batch,
          dExpiryDate:  item.exp,     nQty:         item.qty,
          nMrp:         item.mrp,     nSellingPrice:item.mrp,
          nDiscountPct: item.discPct, nGstPct:      item.gstPct,
          nLineTotal:   item.lineTotal
        };
      })
    };
    // Also patch customer name/phone in case they changed since retrieve
    var _cn = (document.getElementById('cust-name')  || {}).value || 'Walk-in';
    var _cp = (document.getElementById('cust-phone') || {}).value || null;
    updatePayload.vCustomerName  = _cn;
    updatePayload.vCustomerPhone = _cp || null;
    apiFetch('resyncItems', updatePayload)  // [FIX-2026-06-11-N] correct endpoint
      .then(function(res) {
        if (!res || !res.success) {
          toast('Auto-save failed — changes may not be saved', 'warn');
        }
        _cartDirty = false;
        callback(_billId);
        setTimeout(function(){ if(typeof loadDashboard==='function') loadDashboard(); }, 800);
      });
    return;
  }

  var custName = (document.getElementById('cust-name') || {}).value || 'Walk-in';
  var custPh   = (document.getElementById('cust-phone') || {}).value || null;

  var payload = {
    vBillNumber:    'BL-' + Date.now(),
    vCustomerName:  custName,
    vCustomerPhone: custPh || null,
    nCounterId:     1,
    items: _cart.map(function(item) {
      return {
        nDrugId:      item.id,
        nBatchId:     item.batchId,
        vDrugName:    item.name,
        vBatchNumber: item.batch,
        dExpiryDate:  item.exp,
        nQty:         item.qty,
        nMrp:         item.mrp,
        nSellingPrice:item.mrp,
        nDiscountPct: item.discPct,
        nGstPct:      item.gstPct,
        nLineTotal:   item.lineTotal
      };
    })
  };

  apiFetch('store', payload)
    .then(function (res) {
      if (!res || !res.success) {
        toast((res && res.errors && res.errors[0]) || 'Failed to save bill', 'err');
        return;
      }
      _billId = res.data.billId;
      _cartDirty = false;  // [FIX-2026-06-11] bill saved, cart in sync
      setEl('bill-number-display', 'Bill #' + _billId);
      callback(_billId);
      // [FIX-2026-06-11-M] Refresh dashboard
      setTimeout(function(){ if(typeof loadDashboard==='function') loadDashboard(); }, 800);
    });
}

  /* ══════════════════════════════════════════════════════
     HELD BILLS
     ══════════════════════════════════════════════════════ */
  function loadHeldBills() {
    var body = document.getElementById('hold-body');
    if (!body) return;
    body.innerHTML = '<div style="text-align:center;padding:24px;color:var(--tx3);font-size:12px">Loading held bills…</div>';
    apiFetch('index', { filter: { state: 'HELD' }, page: 1, perPage: 50 }, 'GET')
      .then(function (res) {
        if (!res || !res.success) { body.innerHTML = '<div style="padding:14px;color:var(--err)">Failed to load held bills.</div>'; return; }
        var bills = (res.data && res.data.bills) ? res.data.bills : [];
        renderHoldBody(bills);
      })
      .catch(function () { body.innerHTML = '<div style="padding:14px;color:var(--err)">Network error.</div>'; });
  }

  function renderHoldBody(bills) {
    var body = document.getElementById('hold-body');
    if (!body) return;
    var q = (_holdSearch || '').toLowerCase();
    if (q) {
      bills = bills.filter(function (b) {
        return (b.vBillNumber || '').toLowerCase().includes(q) || (b.vCustomerName || '').toLowerCase().includes(q);
      });
    }

    // For demo: treat all as "mine" (in production, compare nCreatedByUser to session user id)
    var mine   = bills; // all shown as mine
    var others = [];

    setEl('hold-count-all',    bills.length);
    setEl('hold-count-mine',   mine.length);
    setEl('hold-count-others', others.length);

    var shown = _holdFilter === 'others' ? others : _holdFilter === 'mine' ? mine : bills;

    if (!shown.length) {
      body.innerHTML = '<div style="text-align:center;padding:24px;color:var(--tx3);font-size:12px">No held bills found</div>';
      return;
    }

    var html = '<div>'
      + '<div style="font-size:10.5px;font-weight:700;color:var(--tx3);text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px">✓ Your Held Bills — Retrievable</div>'
      + '<div class="hold-grid">'
      + shown.map(function (b) {
          return '<div class="hold-card mine" onclick="retrieveBill(' + b.nId + ')">'
            + '<div class="hold-hd"><span class="hold-no">' + esc(b.vBillNumber || '—') + '</span>'
            + statePill('HELD')
            + '<span class="hold-by">by you</span></div>'
            + '<div class="hold-meta"><span><b>👤</b> ' + esc(b.vCustomerName || 'Walk-in') + '</span></div>'
            + '<div class="hold-meta"><span><b>Total:</b> ' + fmt(b.nGrandTotal) + '</span></div>'
            + '<div class="hold-meta"><span style="font-size:10px;color:var(--tx3)">' + esc(b.dCreatedAt || '—') + '</span></div>'
            + '</div>';
        }).join('')
      + '</div></div>';

    body.innerHTML = html;
  }

  window.holdFilterClick = function (el, filter) {
    document.querySelectorAll('#hold-filter-tabs .pill').forEach(function (p) { p.classList.remove('on'); });
    el.classList.add('on');
    _holdFilter = filter;
    loadHeldBills();
  };

  window.holdSearch = function (val) { _holdSearch = val; loadHeldBills(); };

  // Shared retrieve logic used by both retrieveBill and dashBillClick
  window._doRetrieveBill = function(billId) {
    apiFetch('retrieveBill', { billId: billId })
      .then(function (res) {
        if (!res || !res.success) {
          toast((res && res.errors && res.errors[0]) || 'Failed to retrieve bill', 'err');
          return;
        }
        var bill  = (res.data && res.data.bill)  ? res.data.bill  : {};
        var items = (res.data && res.data.items) ? res.data.items : [];
        _cart = items.map(function(it) {
          return {
            id:       it.nDrugId,
            name:     it.vDrugName || '',
            form:     it.vDosageForm || it.vForm || it.vDrugForm || it.dosage_form || '',
            batchId:  it.nBatchId,
            batch:    it.vBatchNumber || '—',
            exp:      it.dExpiryDate  || '—',
            qty:      (function(q){ var n=parseFloat(q)||1; return n>999 ? Math.round(n/100) : n; })(it.nQty),
            mrp:      parseFloat(it.nMrp)     || 0,
            discPct:  parseFloat(it.nDiscountPct) || 0,
            gstPct:   parseFloat(it.nGstPct)  || 0,
            lineTotal:parseFloat(it.nLineTotal) || 0,
            stockQty: it.nStockQty ? parseInt(it.nStockQty) : null
          };
        });
        _billId = billId;
        _cartDirty = false;
        delete _rejectedBillIds[String(billId)]; delete _rejectedBillIds[billId]; _saveRejectedIds();
        setEl('bill-number-display', 'Bill #' + billId + ' (retrieved)');

        // ── Populate ALL customer fields from retrieved bill ──────────────
        var nameEl  = document.getElementById('cust-name');
        var phoneEl = document.getElementById('cust-phone');
        var rxEl    = document.getElementById('cust-rx');
        if (nameEl)  nameEl.value  = bill.vCustomerName  || 'Walk-in Customer';
        if (phoneEl) phoneEl.value = bill.vCustomerPhone || '';
        if (rxEl)    rxEl.value    = bill.vDoctorName    || bill.vRxNumber || '';
        _selectedCustomerId = bill.nCustomerId || null;
        // Sync the bill summary card right panel
        if (typeof syncCustomerStrip === 'function') syncCustomerStrip();
        // ─────────────────────────────────────────────────────────────────

        renderCart();
        toast('Bill retrieved — ' + (_cart.length || 'no') + ' item(s) loaded');
        window.showScreen('pos', document.getElementById('tab-pos'));
      });
  };

  window.retrieveBill = function (billId) {
    pcConfirm('Retrieve bill #' + billId + ' into POS to continue editing?', function() {
      window._doRetrieveBill(billId);  // [FIX-2026-06-11-L]
    });
  };

  /* ══════════════════════════════════════════════════════
     VERIFICATION QUEUE
     ══════════════════════════════════════════════════════ */
  var _verifyFilter = 'PENDING';

  function loadVerifyQueue() {
    var list = document.getElementById('verify-queue-list');
    if (!list) return;
    list.innerHTML = '<div style="text-align:center;padding:24px;color:var(--tx3);font-size:12px">Loading…</div>';
    apiFetch('verificationQueue', { page: 1, perPage: 25 }, 'GET')
      .then(function (res) {
        if (!res || !res.success) { list.innerHTML = '<div style="padding:14px;color:var(--err)">Failed to load queue.</div>'; return; }
        var items = (res.data && res.data.queue) ? res.data.queue : [];
        var total = (res.data && res.data.total) ? res.data.total : items.length;
        setEl('verify-queue-count', total);
        setEl('verify-list-count', total);
        if (!items.length) {
          list.innerHTML = '<div style="text-align:center;padding:24px;color:var(--tx3);font-size:12px">✓ No bills in verification queue</div>';
          return;
        }
        _verifyQueueCache = [];
        list.innerHTML = items.map(function (item, idx) {
          _verifyQueueCache.push(item);
		var cls = item.nVerificationStatus === 'RESUBMITTED' ? 'bs-billing' : 'bs-verify';
		return '<div class="verify-card" onclick="selectVerifyBill(' + item.nBillId + ',' + idx + ')">'     + '<div class="vc-hd"><span style="font-size:16px">🧾</span>'
            + '<span class="vc-no">' + esc(item.vBillNumber || 'Bill #' + item.nBillId) + '</span>'
            + '<span class="bill-state-pill ' + cls + '">' + esc(item.nVerificationStatus) + '</span>'
            + '<span class="vc-time">' + esc(item.dSentAt || '—') + '</span></div>'
            + '<div style="font-size:11px;color:var(--tx2)">👤 <b>' + esc(item.vCustomerName || '—') + '</b></div>'
            + '</div>';
        }).join('');
      })
      .catch(function () { list.innerHTML = '<div style="padding:14px;color:var(--err)">Network error.</div>'; });
  }

  window.selectVerifyBill = function (billId, itemIdx) {
  var item = _verifyQueueCache[itemIdx] || {};
    _verifyBillId = billId;
    document.querySelectorAll('#verify-queue-list .verify-card').forEach(function (c) { c.style.borderColor = 'var(--bdl)'; });
    event.currentTarget && (event.currentTarget.style.borderColor = 'var(--ph)');

    setEl('verify-bill-sub', (item.vBillNumber || 'Bill #' + billId) + ' · by ' + (item.vCreatedByName || 'operator'));

    // Load bill items
    fetch(BASE_URL + '/billing/view?billId=' + billId, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })  // [FIX-2026-06-11-G]
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.success) return;
        var bill  = res.data.bill || {};
        var items = res.data.items || [];
        renderVerifyItems(items, bill);
      })
      .catch(function () {});

    document.getElementById('verify-totals').style.display = '';
    document.getElementById('verify-actions').style.display = '';
    document.getElementById('reject-form-card').style.display = 'none';
    setEl('verify-bill-total', fmt(item.nGrandTotal));
    setEl('verify-checked-count', '0 of …');  // updated after items load
  };

  function renderVerifyItems(items, bill) {
    var list = document.getElementById('verify-items-list');
    if (!list) return;
    setEl('verify-checked-count', '0 of ' + items.length);  // [FIX-2026-06-11-I] set real count
    if (!items.length) {
      list.innerHTML = '<div style="padding:14px;color:var(--tx3);font-size:12px;text-align:center">No items found for this bill</div>';
      return;
    }
    list.innerHTML = '<div style="font-size:10px;font-weight:700;color:var(--tx3);text-transform:uppercase;margin-bottom:8px">Check off each line item</div>'
      + items.map(function (it, idx) {
          return '<div class="verify-line">'
            + '<button class="vchk" onclick="toggleVerifyCheck(this,' + idx + ')">&nbsp;</button>'
            + '<div><div style="font-size:12px;font-weight:600">' + esc(it.vDrugName || 'Drug') + '</div>'
              + '<div style="font-size:10px;color:var(--tx3)"><span class="sd-batch">' + esc(it.vBatchNumber || '—') + '</span> · ' + esc(it.dExpiryDate || '—') + '</div></div>'
            + '<div style="font-size:11px;font-weight:600">' + esc(it.nQty) + ' units</div>'
            + '<div class="amount-big" style="font-size:11px">' + fmt(it.nLineTotal) + '</div>'
            + '<div></div>'
            + '</div>';
        }).join('');
  }

  window.toggleVerifyCheck = function (btn, idx) {
    btn.classList.toggle('on');
    btn.textContent = btn.classList.contains('on') ? '✓' : '\u00a0';
    var total = document.querySelectorAll('#verify-items-list .vchk').length;
    var checked = document.querySelectorAll('#verify-items-list .vchk.on').length;
    setEl('verify-checked-count', checked + ' of ' + total);
  };

  window.verifyFilterClick = function (el, filter) {
    document.querySelectorAll('#verify-filter-tabs .pill').forEach(function (p) { p.classList.remove('on'); });
    el.classList.add('on');
    _verifyFilter = filter;
    loadVerifyQueue();
  };

  window.approveBill = function () {
    if (!_verifyBillId) { toast('Select a bill first', 'err'); return; }
    pcConfirm('Approve bill and send to payment?', function() {
    apiFetch('approveBill', { billId: _verifyBillId })
      .then(function (res) {
        if (res && res.success) {
          toast('✓ Bill approved → sent to payment');
          _verifyBillId = null;
          loadVerifyQueue();
          document.getElementById('verify-totals').style.display = 'none';
          document.getElementById('verify-actions').style.display = 'none';
        } else {
          toast((res && res.errors && res.errors[0]) || 'Failed to approve bill', 'err');
        }
      });
    }); // pcConfirm approveBill
  };

  window.toggleRejectForm = function () {
    var card = document.getElementById('reject-form-card');
    card.style.display = card.style.display === 'none' ? '' : 'none';
  };

  // [FIX-2026-06-11] Right-side slide panel for rejection reason
  window.openRejectPanel = window.openRejectPopup = function () {
    if (!_verifyBillId) { toast('Select a bill first', 'err'); return; }
    var panel = document.getElementById('reject-slide-panel');
    if (!panel) {
      panel = document.createElement('div');
      panel.id = 'reject-slide-panel';
      panel.style.cssText = 'position:fixed;top:0;right:0;bottom:0;width:320px;background:var(--sur);box-shadow:-4px 0 24px rgba(0,0,0,.18);z-index:1500;display:flex;flex-direction:column;transform:translateX(100%);transition:transform .25s ease';
      panel.innerHTML = '<div style="padding:14px 16px;border-bottom:1px solid var(--bdl);display:flex;align-items:center;justify-content:space-between">'
        + '<span style="font-size:14px;font-weight:700;color:var(--err)">&#10007; Reject Bill</span>'
        + '<button style="background:none;border:none;cursor:pointer;font-size:18px;color:var(--tx3)" onclick="window.closeRejectPanel()">&#10005;</button>'
        + '</div>'
        + '<div style="padding:16px;flex:1;overflow-y:auto;display:flex;flex-direction:column;gap:12px">'
        + '<div class="fgrp"><label class="flbl" style="font-size:11px">Severity</label>'
        + '<select class="fi" id="panel-reject-severity"><option value="LOW">Low — minor correction</option>'
        + '<option value="MEDIUM" selected>Medium — biller must correct</option>'
        + '<option value="HIGH">High — Manager approval needed</option>'
        + '<option value="CRITICAL">Critical — block bill</option></select></div>'
        + '<div class="fgrp"><label class="flbl" style="font-size:11px">Reason <span style="color:var(--err)">*</span></label>'
        + '<textarea class="fi" id="panel-reject-reason" rows="5" style="width:100%;resize:vertical" placeholder="Batch mismatch, expired stock, wrong qty&#8230;"></textarea>'
        + '</div></div>'
        + '<div style="padding:12px 16px;border-top:1px solid var(--bdl);display:flex;flex-direction:column;gap:8px">'
        + '<button class="btn-danger" onclick="window.rejectBillConfirm()">&#10007; Confirm Rejection</button>'
        + '<button class="btn btns" onclick="window.closeRejectPanel()">Cancel</button>'
        + '</div>';
      document.body.appendChild(panel);
    }
    var ta = document.getElementById('panel-reject-reason');
    if (ta) ta.value = '';
    panel.style.display = 'flex';
    requestAnimationFrame(function() { panel.style.transform = 'translateX(0)'; });
    setTimeout(function(){ if(ta) ta.focus(); }, 260);
  };
  window.closeRejectPanel = window.closeRejectPopup = function() {
    var p = document.getElementById('reject-slide-panel');
    if (!p) return;
    p.style.transform = 'translateX(100%)';
    setTimeout(function(){ p.style.display = 'none'; }, 260);
  };
  // [END FIX-2026-06-11]

  window.rejectBillConfirm = function () {
    if (!_verifyBillId) { toast('Select a bill first', 'err'); return; }
    // [FIX-2026-06-11] Read from popup fields first, fallback to inline fields
    var reason   = (document.getElementById('panel-reject-reason') || document.getElementById('reject-reason') || {}).value || '';
    var severity = (document.getElementById('panel-reject-severity') || document.getElementById('reject-severity') || {}).value || 'MEDIUM';
    if (!reason.trim()) { toast('Please enter a rejection reason', 'err'); return; }
    apiFetch('rejectBill', { billId: _verifyBillId, vReason: reason, nSeverity: severity })
      .then(function (res) {
        if (res && res.success) {
          toast('Bill rejected — returned to biller for correction');
          // [FIX-2026-06-11-H] Store rejected bill with state from backend response
          var rejId = String(_verifyBillId);
          _rejectedBillIds[rejId] = res.data && res.data.nBillState ? res.data.nBillState : 'VERIFICATION_REJECTED';
          _saveRejectedIds();
          // [FIX-2026-06-11-K] Cache reason immediately so tooltip shows without fetch
          if (res.data && res.data.vReason) {
            _rejTipCache = _rejTipCache || {};
            _rejTipCache[rejId] = res.data.vReason + (res.data.nSeverity ? ' [' + res.data.nSeverity + ']' : '');
          }
          _verifyBillId = null;
          window.closeRejectPanel();
          var rr = document.getElementById('reject-reason'); if(rr) rr.value = '';
          var rf = document.getElementById('reject-form-card'); if(rf) rf.style.display = 'none';
          document.getElementById('verify-totals').style.display = 'none';
          document.getElementById('verify-actions').style.display = 'none';
          loadVerifyQueue();
        } else {
          toast((res && res.errors && res.errors[0]) || 'Failed to reject bill', 'err');
        }
      });
  };

  /* ══════════════════════════════════════════════════════
     DELIVERY QUEUE
     ══════════════════════════════════════════════════════ */
  function loadDeliveryQueue() {
    var list = document.getElementById('delivery-queue-list');
    if (!list) return;
    list.innerHTML = '<div style="text-align:center;padding:24px;color:var(--tx3);font-size:12px">Loading…</div>';
    apiFetch('deliveryQueue', { status: 'PENDING', page: 1, perPage: 25 }, 'GET')
      .then(function (res) {
        if (!res || !res.success) { list.innerHTML = '<div style="padding:14px;color:var(--err)">Failed to load delivery queue.</div>'; return; }
        var items = (res.data && Array.isArray(res.data.queue)) ? res.data.queue
                  : (Array.isArray(res.data)) ? res.data : [];
        var total = (res.data && res.data.total != null) ? res.data.total : items.length;
        setEl('delivery-ready-count', total);
        setEl('delivery-list-count',  total);
        if (!items.length) {
          list.innerHTML = '<div style="text-align:center;padding:24px;color:var(--tx3);font-size:12px">✓ No bills pending delivery</div>';
          return;
        }
        window._deliveryQueue = items;
        list.innerHTML = items.map(function (item, idx) {
          var billId      = item.nBillId || item.nId;
          var borderColor = item.nDeliveryStatus === 'VERIFIED' ? 'var(--ok)' : 'var(--bdl)';
          return '<div class="verify-card" style="border-left:3px solid ' + borderColor + ';cursor:pointer" onclick="selectDeliveryBill(' + idx + ')">'
            + '<div class="vc-hd"><span style="font-size:16px">📤</span>'
            + '<span class="vc-no">' + esc(item.vBillNumber || 'Bill #' + billId) + '</span>'
            + statePill('PAID')
            + '<span class="vc-time">' + esc(item.dBillCreatedAt ? item.dBillCreatedAt.slice(11,16) : '—') + '</span></div>'
            + '<div style="font-size:11px;color:var(--tx2)">👤 <b>' + esc(item.vCustomerName || '—') + '</b></div>'
            + '<div style="font-size:10px;color:var(--tx3);margin-top:2px">₹' + fmt(item.nGrandTotal || 0) + ' · ' + (item.nItemsBillCount || '?') + ' items</div>'
            + '</div>';
        }).join('')
      })
      .catch(function () { list.innerHTML = '<div style="padding:14px;color:var(--err)">Network error.</div>'; });
  }

  window.selectDeliveryBill = function (idx) {
    var item   = (window._deliveryQueue || [])[idx];
    if (!item) return;
    var billId = item.nBillId || item.nId;   // nBillId from JOIN, fallback nId
    _deliveryBillId = billId;

    // Highlight selected card
    document.querySelectorAll('#delivery-queue-list .verify-card').forEach(function(c,i){
      c.classList.toggle('selected', i === idx);
    });

    setEl('delivery-bill-sub', item.vBillNumber || 'Bill #' + billId);
    setEl('delivery-bill-total', '₹' + fmt(item.nGrandTotal || 0));
    var custStrip = document.getElementById('delivery-cust-strip');
    if (custStrip) custStrip.style.display = '';
    setEl('delivery-cust-name',  item.vCustomerName  || 'Walk-in');
    setEl('delivery-cust-phone', item.vCustomerPhone || '—');

    document.getElementById('delivery-totals').style.display  = '';
    document.getElementById('delivery-actions').style.display = '';

    // Load items for the bill
    var itemsList = document.getElementById('delivery-items-list');
    itemsList.innerHTML = '<div style="text-align:center;padding:12px;color:var(--tx3);font-size:12px">Loading items…</div>';

    fetch(BASE_URL + '/billing/view?billId=' + billId, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.success) { itemsList.innerHTML = '<div style="padding:12px;color:var(--err)">Could not load items</div>'; return; }
        var items = res.data.items || [];
        setEl('delivery-verified-count', '0 of ' + items.length + ' items');
        if (!items.length) { itemsList.innerHTML = '<div style="padding:12px;color:var(--tx3);font-size:12px">No items</div>'; return; }
        itemsList.innerHTML = items.map(function (it, idx) {
          return '<div class="verify-line">'
            + '<button class="vchk" onclick="toggleDeliveryCheck(this)">&nbsp;</button>'
            + '<div style="font-size:11.5px;font-weight:600">' + esc(it.vDrugName || 'Drug') + '</div>'
            + '<div style="font-size:11px">' + esc(it.nQty) + ' units</div>'
            + '<div style="font-size:10px;color:var(--tx3)"><span class="sd-batch">' + esc(it.vBatchNumber || '—') + '</span></div>'
            + '<div></div>'
            + '</div>';
        }).join('');
      })
      .catch(function () { itemsList.innerHTML = '<div style="padding:12px;color:var(--err)">Network error</div>'; });
  };

  window.toggleDeliveryCheck = function (btn) {
    btn.classList.toggle('on');
    btn.textContent = btn.classList.contains('on') ? '✓' : '\u00a0';
    var total   = document.querySelectorAll('#delivery-items-list .vchk').length;
    var checked = document.querySelectorAll('#delivery-items-list .vchk.on').length;
    setEl('delivery-verified-count', checked + ' of ' + total + ' items');
  };

  window.markDelivered = function () {
    if (!_deliveryBillId) { toast('Select a bill first', 'err'); return; }
    var total   = document.querySelectorAll('#delivery-items-list .vchk').length;
    var checked = document.querySelectorAll('#delivery-items-list .vchk.on').length;
    var doDeliver = function() {
      apiFetch('verifyDelivery', { billId: _deliveryBillId, nItemsVerified: checked })
        .then(function () {
          apiFetch('markDelivered', { billId: _deliveryBillId })
      .then(function (res) {
        if (res && res.success) {
          toast('✓ Bill marked as delivered to customer');
          _deliveryBillId = null;
          document.getElementById('delivery-totals').style.display  = 'none';
          document.getElementById('delivery-actions').style.display = 'none';
          loadDeliveryQueue();
        } else {
          toast((res && res.errors && res.errors[0]) || 'Failed to mark as delivered', 'err');
          }
        });
        });
    }; // doDeliver
    if (total > 0 && checked < total) {
      pcConfirm('Only ' + checked + ' of ' + total + ' items checked. Mark as delivered anyway?', doDeliver);
    } else {
      doDeliver();
    }
  };

  window.rejectDelivery = function () {
    if (!_deliveryBillId) { toast('Select a bill first', 'err'); return; }
    pcPrompt('Reason for rejection (qty mismatch, damaged, etc.):', '', function(reason) {
    apiFetch('rejectDelivery', { billId: _deliveryBillId, vReason: reason })
      .then(function (res) {
        if (res && res.success) {
          toast('✗ Delivery rejected — bill returned to PAID state');
          _deliveryBillId = null;
          document.getElementById('delivery-totals').style.display  = 'none';
          document.getElementById('delivery-actions').style.display = 'none';
          loadDeliveryQueue();
        } else {
          toast((res && res.errors && res.errors[0]) || 'Failed to reject delivery', 'err');
        }
      });
    }); // pcPrompt rejectDelivery
  };

  /* ══════════════════════════════════════════════════════
     BILLS (Sales History)
     ══════════════════════════════════════════════════════ */

  var _billsState   = '';
  var _billsSearch  = '';
  var _billsPage    = 1;

  function loadBills() {
    var tbody = document.getElementById('bills-tbody');
    if (!tbody) return;
    tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:24px;color:var(--tx3)">Loading…</td></tr>';

    var params = { page: _billsPage, perPage: 25 };
    if (_billsState && _billsState !== 'today') params.state = _billsState;
    if (_billsState === 'today') {
      var today = new Date().toISOString().slice(0,10);
      params.date_from = today; params.date_to = today;
    }
    if (_billsSearch) params.q = _billsSearch;

    apiFetch('index', params, 'GET')
      .then(function (res) {
        if (!res || !res.success) {
          tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:24px;color:var(--err)">Failed to load bills</td></tr>';
          return;
        }
        // Controller returns: { data: { bills: [...], pagination: { total } } }
        var rows  = (res.data && res.data.bills)      ? res.data.bills
                  : (Array.isArray(res.data))          ? res.data : [];
        var total = (res.data && res.data.pagination)  ? res.data.pagination.total : rows.length;
        var foot  = document.getElementById('bills-foot-info');
        if (foot) foot.textContent = total + ' bill' + (total !== 1 ? 's' : '');
        if (!rows.length) {
          tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:24px;color:var(--tx3)">🧾 No bills found</td></tr>';
          return;
        }
        tbody.innerHTML = rows.map(function (b) {
          return '<tr onclick="loadBillDetail(' + b.nId + ')" style="cursor:pointer">'
            + '<td><strong>' + esc(b.vBillNumber || '#' + b.nId) + '</strong></td>'
            + '<td>' + esc(b.vCustomerName || 'Walk-in') + '</td>'
            + '<td style="text-align:right">₹' + fmt(b.nGrandTotal) + '</td>'
            + '<td style="text-align:right">₹' + fmt(b.nAmountPaid) + '</td>'
            + '<td style="text-align:right;color:' + (parseFloat(b.nPendingAmount) > 0 ? 'var(--err)' : 'var(--ok)') + '">₹' + fmt(b.nPendingAmount) + '</td>'
            + '<td>' + (function(){ var rid=String(b.nId); var rs=_rejectedBillIds[rid]; return statePill(rs && b.nBillState==='BILLING' ? (typeof rs==='string'?rs:'VERIFICATION_REJECTED') : (b.nVerificationStatus==='REJECTED'&&b.nBillState==='BILLING'?'VERIFICATION_REJECTED':b.nBillState)); })() + '</td>'  // [FIX-2026-06-11-H]
            + '<td style="font-size:10px;color:var(--tx3)">' + esc(b.dCreatedAt ? b.dCreatedAt.slice(0,16) : '—') + '</td>'
            + '<td class="td-actions"><button onclick="event.stopPropagation();loadBillDetail(' + b.nId + ')" class="action-link">👁</button></td>'
            + '</tr>';
        }).join('');
      })
      .catch(function () {
        tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:24px;color:var(--err)">⚠️ Network error</td></tr>';
      });
  }

  // ── Named helpers for bill detail buttons (no inline quote issues) ─────────
  window.printBill = function(id) {
    window.open(BASE_URL + '/billing/printReceipt?billId=' + id, '_blank');
  };
  // ── Rejection reason tooltip  [FIX-2026-06-11-K] ──────────────────────────
  var _rejTipCache = {};  // billId → reason string
  window.showRejTip = function(e, row) {
    if (row.dataset.state !== 'VERIFICATION_REJECTED') return;
    var billId = row.dataset.bid;
    var tip = document.getElementById('rej-tip');
    if (!tip) {
      tip = document.createElement('div');
      tip.id = 'rej-tip';
      tip.style.cssText = 'position:fixed;z-index:3000;background:#2d2d2d;color:#fff;font-size:11px;border-radius:8px;padding:8px 12px;max-width:260px;line-height:1.5;pointer-events:none;box-shadow:0 4px 16px rgba(0,0,0,.3);display:none';
      document.body.appendChild(tip);
    }
    var show = function(reason) {
      tip.innerHTML = '<div style="font-weight:700;color:#ffc;margin-bottom:4px">✕ Rejected by Verifier</div>'
        + (reason ? '<div>' + esc(reason) + '</div>' : '<div style="color:#aaa">No reason recorded</div>');
      tip.style.display = 'block';
      tip.style.left = Math.min(e.clientX + 12, window.innerWidth - 280) + 'px';
      tip.style.top  = (e.clientY - 10) + 'px';
    };
    if (_rejTipCache[billId] !== undefined) {
      show(_rejTipCache[billId]); return;
    }
    // Lazy-fetch rejection reason from bill view
    _rejTipCache[billId] = '';  // mark as fetching
    show('Loading…');
    fetch(BASE_URL + '/billing/view?billId=' + billId, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function(r){ return r.json(); })
      .then(function(res) {
        var bill   = (res && res.data && res.data.bill)  ? res.data.bill  : (res && res.data ? res.data : {});
        var verif  = (res && res.data && res.data.verification) ? res.data.verification : {};
        // [FIX-2026-06-11-K] Read rejection reason from verification record
        var reason = verif.reason || verif.vReason || bill.vRejectionReason || bill.vRejectionNotes || bill.vNotes || '';
        var severity = verif.severity || '';
        var display  = reason ? (reason + (severity ? ' [' + severity + ']' : '')) : '';
        _rejTipCache[billId] = display;
        show(display);
      })
      .catch(function(){ _rejTipCache[billId] = ''; show(''); });
  };
  window.hideRejTip = function() {
    var tip = document.getElementById('rej-tip');
    if (tip) tip.style.display = 'none';
  };
  // ─────────────────────────────────────────────────────────────────────────

  window.closeBillDetail = function() {
    var p = document.getElementById('dash-bill-detail');
    if (p) { p.style.display = 'none'; }
  };
  // ─────────────────────────────────────────────────────────────────────────

  // States that mean the bill is still editable / in-progress
  var _editableStates = ['DRAFT','HELD','BILLING','IN_PROGRESS','VERIFICATION_REJECTED'];

  window.loadBillDetail = function (billId) {
    // Just navigate to bills screen (used by bills-list eye button)
    window.showScreen('bills', document.getElementById('tab-bills'));
  };

  // Dashboard row click — smart routing based on bill state
  window.dashBillClick = function (row) {
    var billId = row.dataset.bid;
    var state  = row.dataset.state;

    if (_editableStates.indexOf(state) !== -1) {
      // Editable bill — retrieve into POS  [FIX-2026-06-11-J]
      var _msg = state === 'VERIFICATION_REJECTED'
        ? 'Bill was rejected by verifier. Load into POS to correct and resubmit?'
        : 'Load bill #' + billId + ' into POS to continue editing?';
      pcConfirm(_msg, function() {
        // [FIX-2026-06-11-L] Use retrieveBill which correctly loads items into cart
        window._doRetrieveBill(billId);
      }); // pcConfirm dashBillClick
      return;
    }

    if (state === 'PENDING_VERIFICATION' || state === 'IN_VERIFICATION') {
      window.showScreen('verify', document.getElementById('tab-verify'));
      return;
    }
    if (state === 'PAYMENT_READY' || state === 'PARTIALLY_PAID') {
      window.showScreen('payment', document.getElementById('tab-payment'));
      return;
    }
    if (state === 'IN_DELIVERY') {
      window.showScreen('delivery', document.getElementById('tab-delivery'));
      return;
    }

    // Completed bill (PAID, CANCELLED, etc.) — show inline bill view
    var panel = document.getElementById('dash-bill-detail');
    if (!panel) {
      panel = document.createElement('div');
      panel.id = 'dash-bill-detail';
      panel.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:999;display:flex;align-items:center;justify-content:center';
      panel.addEventListener('click', function(e){ if(e.target===panel) panel.style.display='none'; });
      document.body.appendChild(panel);
    }
    panel.style.display = 'flex';
    panel.innerHTML = '<div style="background:var(--sur);border-radius:14px;width:min(560px,95vw);max-height:88vh;overflow-y:auto;box-shadow:0 8px 40px rgba(0,0,0,.25);padding:20px;text-align:center;color:var(--tx3)">Loading&#8230;</div>';

    fetch(BASE_URL + '/billing/view?billId=' + billId, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function(r){ return r.json(); })
      .then(function(res) {
        if (!res || !res.success) {
          panel.innerHTML = '<div style="background:var(--sur);border-radius:14px;padding:24px;color:var(--err)">Could not load bill.</div>';
          return;
        }
        var b     = (res.data && res.data.bill)  ? res.data.bill  : res.data;
        var items = (res.data && res.data.items) ? res.data.items : (b.items || []);
        panel.innerHTML = '<div style="background:var(--sur);border-radius:14px;width:min(560px,95vw);max-height:88vh;overflow-y:auto">'
          + '<div class="bill-hd" style="padding:12px 16px;border-radius:14px 14px 0 0">'
          + '<div class="bill-hd-l">'
          + '<div class="bill-hd-ttl">' + esc(b.vBillNumber || '#' + billId) + '</div>'
          + '<div class="bill-hd-sub">' + esc(b.dCreatedAt || '') + '</div>'
          + '</div>' + statePill(b.nBillState) + '</div>'
          + '<div style="padding:10px 16px;border-bottom:1px solid var(--bdl);font-size:12px;color:var(--tx2)">'
          + '&#128100; ' + esc(b.vCustomerName || 'Walk-in')
          + (b.vCustomerPhone ? ' &nbsp;&middot;&nbsp; &#128222; ' + esc(b.vCustomerPhone) : '')
          + (b.vDoctorName    ? '<br>&#129658; Dr. ' + esc(b.vDoctorName) : '')
          + '</div>'
          + '<table class="pc-table" style="font-size:11px"><thead><tr><th>Drug</th><th>Batch</th><th>Qty</th><th>Rate</th><th>Total</th></tr></thead><tbody>'
          + (items.length ? items.map(function(it){
              return '<tr>'
                + '<td>' + esc(it.vDrugName || '—') + '</td>'
                + '<td style="font-family:monospace;font-size:10px">' + esc(it.vBatchNumber || '—') + '</td>'
                + '<td>' + esc(it.nQty) + '</td>'
                + '<td>&#8377;' + fmt(it.nRate || it.nMrp || it.nSellingPrice) + '</td>'
                + '<td style="font-weight:600">&#8377;' + fmt(it.nLineTotal) + '</td>'
                + '</tr>';
            }).join('') : '<tr><td colspan="5" style="text-align:center;padding:12px;color:var(--tx3)">No items</td></tr>')
          + '</tbody></table>'
          + '<div style="padding:10px 16px;font-size:12px;border-top:1px solid var(--bdl)">'
          + '<div style="display:flex;justify-content:space-between;padding:2px 0"><span>Subtotal</span><span>&#8377;' + fmt(b.nSubTotal) + '</span></div>'
          + (parseFloat(b.nDiscountAmount) > 0 ? '<div style="display:flex;justify-content:space-between;color:var(--ok)"><span>Discount</span><span>- &#8377;' + fmt(b.nDiscountAmount) + '</span></div>' : '')
          + '<div style="display:flex;justify-content:space-between;padding:2px 0"><span>GST</span><span>&#8377;' + fmt(b.nGstAmount) + '</span></div>'
          + '<div style="display:flex;justify-content:space-between;padding:5px 0;font-size:14px;font-weight:700;border-top:1px dashed var(--bdl);margin-top:3px"><span>Grand Total</span><span style="color:var(--ok)">&#8377;' + fmt(b.nGrandTotal) + '</span></div>'
          + '</div>'
          + '<div style="padding:10px 16px;border-top:1px solid var(--bdl);display:flex;gap:8px">'
          + '<button class="btn btns" data-bid="' + billId + '" onclick="window.printBill(this.dataset.bid)">&#128424; Reprint</button>'
          + '<button class="btn btns" style="margin-left:auto" onclick="window.closeBillDetail()">&#10005; Close</button>'
          + '</div>'
          + '</div>';
      })
      .catch(function(){
        panel.innerHTML = '<div style="background:var(--sur);border-radius:14px;padding:24px;color:var(--err)">Network error.</div>';
      });
  };


  window.billsFilterClick = function (el, state) {
    document.querySelectorAll('#bills-filter-tabs .pill').forEach(function (p) { p.classList.remove('on'); });
    if (el) el.classList.add('on');
    _billsState = state;
    _billsPage  = 1;
    loadBills();
  };

  window.billsSearch = function (val) {
    _billsSearch = (val || '').trim();
    _billsPage   = 1;
    loadBills();
  };

  /* ══════════════════════════════════════════════════════
     CANCELLATIONS
     ══════════════════════════════════════════════════════ */

  var _cancelPage = 1;

  function loadCancellations() {
    var tbody = document.getElementById('cancel-tbody');
    if (!tbody) return;
    tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:24px;color:var(--tx3)">Loading…</td></tr>';

    apiFetch('index', { state: 'CANCELLED', page: _cancelPage, perPage: 25 }, 'GET')
      .then(function (res) {
        if (!res || !res.success) {
          tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:24px;color:var(--err)">Failed to load</td></tr>';
          return;
        }
        var rows = (res.data && res.data.bills) ? res.data.bills
                 : (Array.isArray(res.data))     ? res.data : [];
        if (!rows.length) {
          tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:24px;color:var(--tx3)">❌ No cancellations</td></tr>';
          return;
        }
        tbody.innerHTML = rows.map(function (b) {
          return '<tr>'
            + '<td><strong>' + esc(b.vBillNumber || '#' + b.nId) + '</strong></td>'
            + '<td>' + esc(b.vCustomerName || 'Walk-in') + '</td>'
            + '<td style="font-size:11px;color:var(--tx3)">' + esc(b.vNotes || '—') + '</td>'
            + '<td style="text-align:right">₹' + fmt(b.nGrandTotal) + '</td>'
            + '<td style="font-size:10px;color:var(--tx3)">' + esc(b.dCreatedAt ? b.dCreatedAt.slice(0,16) : '—') + '</td>'
            + '</tr>';
        }).join('');
      })
      .catch(function () {
        tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:24px;color:var(--err)">⚠️ Network error</td></tr>';
      });
  }

  /* ══════════════════════════════════════════════════════
     PAYMENT COLLECTION
     ══════════════════════════════════════════════════════ */

  window.loadPaymentQueue = function() {
    var tbody = document.getElementById('pay-queue-tbody');
    if (!tbody) return;
    tbody.innerHTML = '<tr><td colspan="8"><div class="empty-state"><div class="empty-state-ico">💰</div><div class="empty-state-ttl">Loading…</div></div></td></tr>';

    apiFetch('paymentQueue', { page: 1, perPage: 50 }, 'GET')
      .then(function (res) {
        if (!res || !res.success) { tbody.innerHTML = '<tr><td colspan="8">Failed to load</td></tr>'; return; }
        var queue = res.data.queue || [];
        // Filter by tab if set
        if (_payFilter) queue = queue.filter(function (b) { return b.nBillState === _payFilter; });

        // Badge
        var badge = document.getElementById('badge-payment');
        if (badge) badge.textContent = (res.data.total || 0);

        if (!queue.length) {
          tbody.innerHTML = '<tr><td colspan="8"><div class="empty-state"><div class="empty-state-ico">✅</div><div class="empty-state-ttl">No bills awaiting payment</div></div></td></tr>';
          document.getElementById('pay-queue-foot').textContent = '0 bills';
          return;
        }
        var html = '';
        queue.forEach(function (b) {
          var stateClass = {PAYMENT_READY:'bs-payment',PARTIALLY_PAID:'bs-partial'}[b.nBillState] || '';
          var due = parseFloat(b.nPendingAmount || b.nGrandTotal) || 0;
          html += '<tr style="cursor:pointer" onclick="openPayPanel(' + b.nId + ',this)">'
            + '<td class="bill-no">' + esc(b.vBillNumber) + '</td>'
            + '<td>' + esc(b.vCustomerName || '—') + '</td>'
            + '<td class="amt-col">' + fmt(b.nGrandTotal) + '</td>'
            + '<td class="paid-amt">' + fmt(b.nAmountPaid || 0) + '</td>'
            + '<td style="color:var(--err);font-weight:bold">' + fmt(due) + '</td>'
            + '<td><span class="bs ' + stateClass + '">' + esc(b.nBillState === 'BILLING' && b.nVerificationStatus === 'REJECTED' ? 'VER.REJECTED' : b.nBillState) + '</span></td>'  // [FIX-2026-06-11]
            + '<td>' + timeAgo(b.dCreatedAt) + '</td>'
            + '</tr>';
        });
        tbody.innerHTML = html;
        var foot = document.getElementById('pay-queue-foot');
        if (foot) foot.textContent = queue.length + ' bill(s)';
      });
  }

  var _payBillId = 0, _payGrandTotal = 0, _payAlreadyPaid = 0, _payMode = '', _payFilter = '';

  window.openPayPanel = function(billId, row) {
    _payBillId = billId;
    _payMode   = 'CASH';
    // Highlight Cash button by default
    document.querySelectorAll('.pay-mode-btn').forEach(function(b){b.classList.remove('active');});
    var cashBtn = document.querySelector('.pay-mode-btn[data-mode="CASH"]');
    if (cashBtn) cashBtn.classList.add('active');
    var txnRow = document.getElementById('pay-txn-row'); if(txnRow) txnRow.style.display='none';
    var rows = document.querySelectorAll('#pay-queue-tbody tr');
    rows.forEach(function(r) { r.classList.remove('row-sel'); });
    if (row) row.classList.add('row-sel');

    apiFetch('view', { billId: billId }, 'GET')
      .then(function(res) {
        if (!res || !res.success) { toast('Failed to load bill', 'err'); return; }
        var bill  = res.data.bill  || {};
        var items = res.data.items || [];
        _payGrandTotal  = parseFloat(bill.nGrandTotal)   || 0;
        _payAlreadyPaid = parseFloat(bill.nAmountPaid)   || 0;
        var pending = parseFloat(bill.nPendingAmount) || (_payGrandTotal - _payAlreadyPaid);
        setEl('pay-bill-no',      bill.vBillNumber   || 'N/A');
        setEl('pay-customer',     bill.vCustomerName || 'Walk-in');
        setEl('pay-grand-total',  fmt(_payGrandTotal));
        setEl('pay-already-paid', fmt(_payAlreadyPaid));
        setEl('pay-pending',      fmt(pending));
        var iHtml = items.map(function(it) {
          return '<div class="pay-item-row"><span>' + esc(it.vDrugName || it.drug_name || '?') + ' x' + (it.nQty||0) + '</span><span>Rs.' + fmt(it.nLineTotal||0) + '</span></div>';
        }).join('');
        setEl('pay-items-list', iHtml);
        var amtEl = document.getElementById('pay-amount');
        if (amtEl) { amtEl.value = pending.toFixed(2); onPayAmountChange(); }
        var panel = document.getElementById('pay-collect-panel');
        if (panel) panel.style.display = 'block';
      });
  }

  window.closePayPanel = function() {
    _payBillId = 0; _payMode = '';
    var panel = document.getElementById('pay-collect-panel');
    if (panel) panel.style.display = 'none';
    document.querySelectorAll('#pay-queue-tbody tr').forEach(function(r) { r.classList.remove('row-sel'); });
  }

  window.selectPayMode = function(mode, el) {
    _payMode = mode;
    document.querySelectorAll('.pay-mode-btn').forEach(function(b) { b.classList.remove('active'); });
    if (el) el.classList.add('active');
    var row = document.getElementById('pay-txn-row');
    if (row) row.style.display = (mode && mode !== 'CASH') ? 'flex' : 'none';
  }

  window.onPayAmountChange = function() {
    var amtEl    = document.getElementById('pay-amount');
    var chgEl    = document.getElementById('pay-change');
    var chgRow   = document.getElementById('pay-change-row');
    if (!amtEl) return;
    var entered  = parseFloat(amtEl.value) || 0;
    var pending  = _payGrandTotal - _payAlreadyPaid;
    var change   = entered - pending;
    if (chgRow)  chgRow.style.display  = change > 0.005 ? 'block' : 'none';
    if (chgEl)   chgEl.textContent     = change > 0.005 ? fmt(change) : '';
    // Highlight amount input — green if exact/over, red if under
    amtEl.style.borderColor = entered <= 0 ? '' : (entered >= pending ? 'var(--ok)' : 'var(--err)');
  }

  window.setPayAmount = function(type) {
    var amtEl = document.getElementById('pay-amount');
    if (!amtEl) return;
    var pending = _payGrandTotal - _payAlreadyPaid;
    if (type === 'full')  amtEl.value = pending.toFixed(2);
    if (type === 'half')  amtEl.value = (pending / 2).toFixed(2);
    if (type === 'round') amtEl.value = Math.ceil(pending).toFixed(2);
    onPayAmountChange();
  }

  window.payFilterClick = function(filter, el) {
    _payFilter = (_payFilter === filter) ? '' : filter;
    document.querySelectorAll('.pay-filter-btn').forEach(function(b) { b.classList.remove('active'); });
    if (_payFilter && el) el.classList.add('active');
    loadPaymentQueue();
  }

  window.submitPayment = function() {
    if (!_payBillId) { toast('Select a bill first', 'err'); return; }
    if (!_payMode)   { toast('Select a payment mode', 'err'); return; }
    var amtEl = document.getElementById('pay-amount');
    var refEl = document.getElementById('pay-txn-ref');
    var amount = parseFloat((amtEl && amtEl.value) || 0);
    if (amount <= 0) { toast('Enter a valid amount', 'err'); return; }
    var capturedBillId = _payBillId;

    var payload = {
      billId:          capturedBillId,
      paymentMode:     _payMode,
      amount:          amount,
      referenceNumber: (refEl && refEl.value.trim()) || '',
      notes:           ''
    };

    apiFetch('collectPayment', payload, 'POST')
      .then(function(res) {
        if (!res || !res.success) {
          toast((res && res.errors && res.errors[0]) || 'Payment failed', 'err');
          return;
        }
        var state      = res.data && res.data.billState;
        var changeAmt  = parseFloat((res.data && res.data.changeAmount) || 0);
        var pending    = parseFloat((res.data && res.data.pendingAmount) || 0);

        if (state === 'IN_DELIVERY' || state === 'PAID') {
          // Show change prominently if overpaid with cash
          if (changeAmt > 0.005) {
            toast('✅ Paid! Return change: ' + fmt(changeAmt), 'ok', 5000);
          } else {
            toast('✅ Payment complete!');
          }
          closePayPanel();
          loadPaymentQueue();
          pcConfirm('Payment recorded. Print receipt?', function() { window.open(BASE_URL + '/billing/printReceipt?billId=' + capturedBillId, '_blank'); });
        } else if (state === 'PARTIALLY_PAID') {
          toast('Partial payment recorded. Balance due: ' + fmt(pending));
          openPayPanel(capturedBillId, null);
          loadPaymentQueue();
          pcConfirm('Partial payment recorded. Print interim receipt?', function() { window.open(BASE_URL + '/billing/printReceipt?billId=' + capturedBillId, '_blank'); });
        } else {
          toast('Payment recorded');
          closePayPanel();
          loadPaymentQueue();
        }
      });
  }

  window.loadPayHistory = function(billId) {
    apiFetch('paymentHistory', { billId: billId }, 'GET')
      .then(function(res) {
        if (!res || !res.success) return;
        var payments = res.data.payments || [];
        var html = payments.map(function(p) {
          return '<div class="pay-hist-row"><span>' + esc(p.nPaymentMode) + '</span>'
            + '<span>' + fmt(p.nAmountPaid) + '</span>'
            + '<span>' + timeAgo(p.dCreatedAt) + '</span></div>';
        }).join('');
        setEl('pay-history-list', html || '<em>No payments yet</em>');
      });
  }


  /* ── Keyboard shortcuts ─────────────────────────────────────────────────
     F1  = Dashboard       F2 = Search drugs (POS) / Go to POS
     F3  = Payment queue   F4 = Hold screen
     F5  = Delivery        F6 = Verify queue
     F9  = Proceed to Payment (when on POS)
     Ctrl+S = Save Draft   Esc = Save draft + go to dashboard
     Enter  = Confirm payment (in pay panel)                              */
  document.addEventListener('keydown', function(e) {
    // Ignore when typing in an input (except Escape)
    if (['INPUT','TEXTAREA','SELECT'].indexOf(e.target.tagName) >= 0) {
      if (e.key === 'Escape') {
        // Close search dropdown  [FIX-2026-06-11-M]
        var sd = document.getElementById('search-drop');
        if (sd && sd.style.display !== 'none') { sd.style.display = 'none'; e.target.blur(); return; }
        window.closePayPanel && window.closePayPanel();
        window.closeRejectPanel && window.closeRejectPanel();
        // If drug search input — just close dropdown
        if (e.target.id === 'drug-search-input') { e.target.blur(); return; }
      }
      return;
    }
    switch(e.key) {
      case 'F1': e.preventDefault(); window.showScreen('dashboard', document.getElementById('tab-dashboard')); break;
      case 'F2':
        e.preventDefault();
        // [FIX-2026-06-11-M] If already on POS → focus search; else navigate to POS
        var posScreen2 = document.getElementById('screen-pos');
        if (posScreen2 && posScreen2.classList.contains('active')) {
          var si = document.getElementById('drug-search-input');
          if (si) { si.focus(); si.select(); }
        } else {
          window.showScreen('pos', document.getElementById('tab-pos'));
          setTimeout(function(){ var si=document.getElementById('drug-search-input'); if(si) si.focus(); }, 150);
        }
        break;
      case 'F3': e.preventDefault(); window.showScreen('payment',   document.getElementById('tab-payment'));   break;
      case 'F4': e.preventDefault(); window.showScreen('hold',      document.getElementById('tab-hold'));      break;
      case 'F5': e.preventDefault(); window.showScreen('delivery',  document.getElementById('tab-delivery')); break;
      case 'F6': e.preventDefault(); window.showScreen('verify',    document.getElementById('tab-verify'));    break;
      case 's':
      case 'S':
        if (e.ctrlKey) {
          e.preventDefault();
          var posScreen = document.getElementById('screen-pos');
          if (posScreen && posScreen.classList.contains('active')) window.saveDraft();
        }
        break;
      case 'F9':
        e.preventDefault();
        // In POS screen with active bill → proceed to payment; else open POS tab
        var posScreen = document.getElementById('screen-pos');
        if (posScreen && posScreen.style.display !== 'none' &&
            typeof window.proceedToPayment === 'function') {
          window.proceedToPayment();
        } else {
          window.showScreen('pos', document.getElementById('tab-pos'));
        }
        break;
      case 'Escape':
        e.preventDefault();
        // Close panels/dropdowns first  [FIX-2026-06-11-O]
        window.closePayPanel && window.closePayPanel();
        window.closeRejectPanel && window.closeRejectPanel();
        var sd = document.getElementById('search-drop');
        if (sd && sd.style.display !== 'none') { sd.style.display = 'none'; break; }
        var posActive = document.getElementById('screen-pos');
        if (!posActive || !posActive.classList.contains('active')) break;
        if (_cart.length === 0) {
          // Empty cart — just go to dashboard
          window.showScreen('dashboard', document.getElementById('tab-dashboard'));
          break;
        }
        if (_cartDirty) {
          // Unsaved changes — ask user what to do
          window.showSavePrompt();
        } else {
          // Cart clean — go to dashboard
          window.showScreen('dashboard', document.getElementById('tab-dashboard'));
        }
        break;
      case 'Enter':
        var panel = document.getElementById('pay-collect-panel');
        if (panel && panel.style.display !== 'none') {
          e.preventDefault();
          window.submitPayment && window.submitPayment();
        }
        break;
    }
  });

})(); // end IIFE

/* ── Boot ─── runs after IIFE, DOM is already ready (script at bottom) ── */
(function bootBilling() {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootBilling);
    return;
  }
  var tab = document.getElementById('tab-dashboard');
  if (typeof window.showScreen === 'function') {
    window.showScreen('dashboard', tab);
  }
})();
</script>
<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
