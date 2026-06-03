<?php
// File: app/Views/billing/create.php
// POS Main Screen - Full offline support, real-time calculations, barcode scanner
declare(strict_types=1);

$title  = 'POS - New Bill';
$module = 'billing';
ob_start();

// Check permissions
$canCreate = !empty($_SESSION['permissions']['billing.create']);
if (!$canCreate) {
    http_response_code(403);
    echo 'Access Denied';
    exit;
}

// User info from session
$userId = $_SESSION['user_id'] ?? 0;
$userName = $_SESSION['user_name'] ?? 'User';
$tenantSlug = $_SESSION['tenant_slug'] ?? '';
$counterId = $_SESSION['counter_id'] ?? 1;
?>

<!-- ── Page header ──────────────────────────────────────────────────────── -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>">Home</a><span class="sep">›</span>
      <a href="<?= BASE_URL ?>/billing">Billing</a><span class="sep">›</span>
      <span>New Bill</span>
    </div>
    <div class="pg-title">💳 POS - New Bill <span class="pg-tag">PM-05</span></div>
  </div>
  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
    <div style="font-size:11px;color:var(--tx3);background:var(--sur2);padding:4px 10px;border-radius:6px">
      Counter: <strong>#<?= (int)$counterId ?></strong>
    </div>
    <div id="sync-status" style="font-size:11px;color:var(--tx3);background:var(--infb);color:var(--inf);padding:4px 10px;border-radius:6px;display:none">
      🔄 Syncing...
    </div>
    <button id="btn-save-draft" class="btn btns" style="font-size:11px">💾 Save Draft</button>
  </div>
</div>

<div id="js-err" class="errbx" style="display:none" role="alert"></div>
<div id="js-warn" class="warnbx" style="display:none" role="alert"></div>

<!-- ── Main Layout: 2-column (desktop) / stacked (mobile) ────────────────── -->
<div style="display:grid;grid-template-columns:1fr 350px;gap:14px;@media(max-width:1024px){grid-template-columns:1fr}">

  <!-- ── LEFT: Bill Entry Section ──────────────────────────────────────────── -->
  <div>

    <!-- ── Section 1: Customer ────────────────────────────────────────────────── -->
    <div class="mcard ani" style="animation-delay:.06s">
      <div class="mchd">
        <span aria-hidden="true">👤</span>
        <span class="mcttl">Customer</span>
      </div>
      <div class="card-body">
        <div class="frow2 fg">
          <div class="fg-0">
            <label class="fl" for="customer-search">Search Customer</label>
            <input type="text" id="customer-search" class="fi"
                   placeholder="Name or Phone…" autocomplete="off">
            <div id="customer-list" style="position:absolute;background:var(--sur);border:1px solid var(--bd);border-radius:6px;max-height:200px;overflow-y:auto;width:100%;display:none;z-index:10"></div>
          </div>
          <div class="fg-0">
            <label class="fl" for="customer-name">Customer Name</label>
            <input type="text" id="customer-name" class="fi" placeholder="Auto-filled or manual"
                   data-customer-id="">
          </div>
        </div>
        <div class="frow2 fg">
          <div class="fg-0">
            <label class="fl" for="customer-phone">Phone</label>
            <input type="tel" id="customer-phone" class="fi" placeholder="Mobile number">
          </div>
          <div class="fg-0">
            <label class="fl" for="customer-email">Email (optional)</label>
            <input type="email" id="customer-email" class="fi" placeholder="customer@email.com">
          </div>
        </div>
      </div>
    </div>

    <!-- ── Section 2: Drug Entry ────────────────────────────────────────────── -->
    <div class="mcard ani" style="animation-delay:.1s">
      <div class="mchd">
        <span aria-hidden="true">💊</span>
        <span class="mcttl">Add Items</span>
      </div>
      <div class="card-body">
        <div class="frow2 fg">
          <div class="fg-0">
            <label class="fl" for="drug-search">Search Drug <span class="req">*</span></label>
            <input type="text" id="drug-search" class="fi"
                   placeholder="Generic name, brand…" autocomplete="off">
            <div id="drug-list" style="position:absolute;background:var(--sur);border:1px solid var(--bd);border-radius:6px;max-height:250px;overflow-y:auto;width:100%;display:none;z-index:10"></div>
          </div>
          <div class="fg-0">
            <label class="fl" for="batch-select">Batch (FEFO) <span class="req">*</span></label>
            <select id="batch-select" class="fi fsel" disabled>
              <option value="">— Select batch —</option>
            </select>
          </div>
        </div>
        <div class="frow3 fg">
          <div class="fg-0">
            <label class="fl" for="item-qty">Qty <span class="req">*</span></label>
            <input type="number" id="item-qty" class="fi" placeholder="0"
                   min="0.01" step="0.01" inputmode="decimal">
          </div>
          <div class="fg-0">
            <label class="fl" for="item-rate">Rate (₹)</label>
            <input type="number" id="item-rate" class="fi" placeholder="0.00"
                   min="0" step="0.01" inputmode="decimal" readonly>
          </div>
          <div class="fg-0">
            <label class="fl">&nbsp;</label>
            <button id="btn-add-item" class="btn btnp" style="width:100%;height:44px" disabled>
              ➕ Add Item
            </button>
          </div>
        </div>
        <div class="fi-hint">💡 Barcode scanner supported. Keyboard shortcut: <kbd>F2</kbd></div>
      </div>
    </div>

    <!-- ── Section 3: Bill Items Table ────────────────────────────────────── -->
    <div class="mcard ani" style="animation-delay:.14s">
      <div class="mchd">
        <span aria-hidden="true">📋</span>
        <span class="mcttl">Items (<span id="item-count">0</span>)</span>
      </div>
      <div class="card-body" style="padding:0">
        <div id="items-container" style="overflow-x:auto">
          <table class="pc-table" style="width:100%;font-size:12px">
            <thead>
              <tr>
                <th style="width:5%">#</th>
                <th>Drug Name</th>
                <th style="width:80px">Batch</th>
                <th style="width:80px">Qty</th>
                <th style="width:100px">Rate</th>
                <th style="width:100px">Discount %</th>
                <th style="width:100px">Total</th>
                <th style="width:50px">Action</th>
              </tr>
            </thead>
            <tbody id="items-tbody">
            </tbody>
          </table>
          <div id="empty-items" style="text-align:center;padding:40px 20px;color:var(--tx3)">
            📭 No items added yet
          </div>
        </div>
      </div>
    </div>

  </div>

  <!-- ── RIGHT: Summary & Payment ──────────────────────────────────────────── -->
  <div style="@media(max-width:1024px){display:none}">

    <!-- ── Bill Summary ──────────────────────────────────────────────────────── -->
    <div class="mcard ani" style="animation-delay:.1s">
      <div class="mchd">
        <span aria-hidden="true">📊</span>
        <span class="mcttl">Summary</span>
      </div>
      <div class="card-body" style="gap:12px">
        <div style="display:grid;grid-template-columns:1fr auto;gap:8px;font-size:13px;padding:8px 0;border-bottom:1px solid var(--bdl)">
          <span>Subtotal</span>
          <span id="summary-subtotal" style="font-weight:600;text-align:right">₹0.00</span>
        </div>
        <div style="display:grid;grid-template-columns:1fr auto;gap:8px;font-size:13px;padding:8px 0;border-bottom:1px solid var(--bdl)">
          <span>Discount</span>
          <span id="summary-discount" style="color:var(--ok);font-weight:600;text-align:right">−₹0.00</span>
        </div>
        <div style="display:grid;grid-template-columns:1fr auto;gap:8px;font-size:13px;padding:8px 0;border-bottom:1px solid var(--bdl)">
          <span>Taxable Amount</span>
          <span id="summary-taxable" style="text-align:right">₹0.00</span>
        </div>
        <div style="display:grid;grid-template-columns:1fr auto;gap:8px;font-size:13px;padding:8px 0;border-bottom:1px solid var(--bdl)">
          <span>GST (Calculated)</span>
          <span id="summary-gst" style="color:var(--inf);font-weight:600;text-align:right">+₹0.00</span>
        </div>
        <div style="display:grid;grid-template-columns:1fr auto;gap:8px;font-size:16px;padding:12px 0;border-top:2px solid var(--p);border-bottom:2px solid var(--p)">
          <strong>Grand Total</strong>
          <strong id="summary-total" style="color:var(--p);text-align:right">₹0.00</strong>
        </div>
      </div>
    </div>

    <!-- ── Payment ────────────────────────────────────────────────────────── -->
    <div class="mcard ani" style="animation-delay:.14s">
      <div class="mchd">
        <span aria-hidden="true">💰</span>
        <span class="mcttl">Payment</span>
      </div>
      <div class="card-body">
        <div class="fg-0">
          <label class="fl">Payment Mode <span class="req">*</span></label>
          <div class="radio-row" style="flex-direction:column;gap:6px">
            <label class="radio-opt">
              <input type="radio" name="payment-mode" value="CASH" checked>
              💵 Cash
            </label>
            <label class="radio-opt">
              <input type="radio" name="payment-mode" value="UPI">
              📱 UPI
            </label>
            <label class="radio-opt">
              <input type="radio" name="payment-mode" value="CARD">
              💳 Card
            </label>
            <label class="radio-opt">
              <input type="radio" name="payment-mode" value="MIXED">
              🔄 Mixed
            </label>
          </div>
        </div>
        <div id="payment-inputs" style="margin-top:12px">
          <label class="fl" for="amount-paid">Amount Paid (₹) <span class="req">*</span></label>
          <input type="number" id="amount-paid" class="fi" placeholder="0.00"
                 min="0" step="0.01" inputmode="decimal">
          <div id="change-display" style="margin-top:8px;padding:8px;background:var(--okb);border-radius:6px;font-size:12px;display:none">
            💵 Change: <strong id="change-amount">₹0.00</strong>
          </div>
        </div>
      </div>
    </div>

    <!-- ── Status Indicator ──────────────────────────────────────────────────– -->
    <div class="mcard ani" style="animation-delay:.18s;border:1px solid var(--bd)">
      <div class="card-body" style="gap:8px;font-size:12px">
        <div style="display:grid;grid-template-columns:1fr auto;gap:8px">
          <span>Bill Status</span>
          <span id="bill-status" style="background:var(--infb);color:var(--inf);padding:2px 8px;border-radius:4px;font-weight:600;white-space:nowrap">
            DRAFT
          </span>
        </div>
        <div style="display:grid;grid-template-columns:1fr auto;gap:8px">
          <span>Items</span>
          <strong id="status-items">0</strong>
        </div>
        <div style="display:grid;grid-template-columns:1fr auto;gap:8px">
          <span>Offline Mode</span>
          <span id="offline-badge" style="color:var(--ok)">🔋 Ready</span>
        </div>
      </div>
    </div>

  </div>

</div>

<!-- ── Mobile: Summary collapsible ────────────────────────────────────────── -->
<div style="display:none;@media(max-width:1024px){display:block}" class="mcard ani" style="animation-delay:.18s">
  <div class="mchd" style="cursor:pointer" onclick="document.getElementById('mobile-summary').style.display=document.getElementById('mobile-summary').style.display==='none'?'':'none'">
    <span aria-hidden="true">📊</span>
    <span class="mcttl">Summary & Payment</span>
    <span style="margin-left:auto">▼</span>
  </div>
  <div id="mobile-summary" class="card-body" style="display:none;gap:12px">
    <div style="display:grid;grid-template-columns:1fr auto;gap:8px;font-size:13px">
      <span>Subtotal</span>
      <span id="summary-subtotal-m">₹0.00</span>
    </div>
    <div style="display:grid;grid-template-columns:1fr auto;gap:8px;font-size:13px">
      <span>Total</span>
      <strong id="summary-total-m" style="color:var(--p)">₹0.00</strong>
    </div>
    <div class="fg-0">
      <label class="fl">Payment Mode</label>
      <div class="radio-row" style="flex-direction:column;gap:6px">
        <label class="radio-opt">
          <input type="radio" name="payment-mode" value="CASH" checked> Cash
        </label>
        <label class="radio-opt">
          <input type="radio" name="payment-mode" value="UPI"> UPI
        </label>
        <label class="radio-opt">
          <input type="radio" name="payment-mode" value="CARD"> Card
        </label>
      </div>
    </div>
  </div>
</div>

<!-- ── Action Buttons ────────────────────────────────────────────────────── -->
<div style="display:flex;gap:8px;padding-bottom:24px;flex-wrap:wrap" class="ani" style="animation-delay:.22s">
  <button id="btn-hold" class="btn btns" title="Hold bill for later (F3)">🏪 Hold (F3)</button>
  <button id="btn-cancel" class="btn btnw" title="Cancel bill (Esc)">❌ Cancel (Esc)</button>
  <button id="btn-print-preview" class="btn btns" title="Print preview (Ctrl+P)">🖨️ Print Preview</button>
  <!--<button id="btn-verify" class="btn btns" title="Send to Verification">🔍 Send to Verify</button>-->

  <button id="btn-save" class="btn btnp" title="Finalize & Save (F10)" style="flex:1;min-width:150px">
    ✅ Save Bill (F10)
  </button>
</div>

<!-- ── Modal: Hold Reason ────────────────────────────────────────────────── -->
<div id="modal-hold" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;justify-content:center;align-items:center">
  <div class="mcard" style="width:90%;max-width:400px">
    <div class="mchd">
      <span aria-hidden="true">🏪</span>
      <span class="mcttl">Hold Bill</span>
    </div>
    <div class="card-body">
      <label class="fl" for="hold-reason">Reason for Hold <span class="req">*</span></label>
      <textarea id="hold-reason" class="fi" rows="3" placeholder="Customer requested wait… Verification pending…"></textarea>
    </div>
    <div style="display:flex;gap:8px;border-top:1px solid var(--bdl);padding-top:12px">
      <button onclick="document.getElementById('modal-hold').style.display='none'" class="btn btns" style="flex:1">Cancel</button>
      <button id="btn-confirm-hold" class="btn btnp" style="flex:1">🏪 Hold Bill</button>
    </div>
  </div>
</div>

<!-- ── Modal: Print Preview ──────────────────────────────────────────────── -->
<div id="modal-print" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;overflow-y:auto">
  <div class="mcard" style="width:90%;max-width:600px;margin:20px auto">
    <div class="mchd">
      <span aria-hidden="true">🖨️</span>
      <span class="mcttl">Print Preview</span>
      <button onclick="document.getElementById('modal-print').style.display='none'" style="margin-left:auto;background:none;border:none;cursor:pointer;font-size:20px">✕</button>
    </div>
    <div id="print-content" class="card-body">
      <!-- Receipt content will be rendered here -->
    </div>
    <div style="display:flex;gap:8px;border-top:1px solid var(--bdl);padding-top:12px">
      <button onclick="window.print()" class="btn btns" style="flex:1">🖨️ Print</button>
      <button onclick="document.getElementById('modal-print').style.display='none'" class="btn btnp" style="flex:1">Close</button>
    </div>
  </div>
</div>

<script>
// ══════════════════════════════════════════════════════════════════════════════
// POS SCREEN - Comprehensive billing logic with offline support
// ══════════════════════════════════════════════════════════════════════════════

(function() {
  'use strict';

  const BASE_URL_API = '<?= BASE_URL ?>/pharmacy/<?= $tenantSlug ?>/api/v1';
  const COUNTER_ID = <?= (int)$counterId ?>;
  const USER_ID = <?= (int)$userId ?>;

  // ── State Management ───────────────────────────────────────────────────────
  let billState = {
    billId: null,
    customerId: null,
    customerName: '',
    customerPhone: '',
    items: [],
    totals: { subtotal: 0, discount: 0, taxable: 0, gst: 0, total: 0 },
    paymentMode: 'CASH',
    amountPaid: 0,
    draftSaved: false,
    syncStatus: 'idle' // idle | pending | synced | failed
  };

  // ── DOM Elements ───────────────────────────────────────────────────────────
  const el = {
    drugSearch: document.getElementById('drug-search'),
    drugList: document.getElementById('drug-list'),
    batchSelect: document.getElementById('batch-select'),
    itemQty: document.getElementById('item-qty'),
    itemRate: document.getElementById('item-rate'),
    btnAddItem: document.getElementById('btn-add-item'),
    itemsContainer: document.getElementById('items-container'),
    itemsTbody: document.getElementById('items-tbody'),
    itemCount: document.getElementById('item-count'),
    emptyItems: document.getElementById('empty-items'),
    summarySubtotal: document.getElementById('summary-subtotal'),
    summaryDiscount: document.getElementById('summary-discount'),
    summaryTaxable: document.getElementById('summary-taxable'),
    summaryGst: document.getElementById('summary-gst'),
    summaryTotal: document.getElementById('summary-total'),
    amountPaid: document.getElementById('amount-paid'),
    changeDisplay: document.getElementById('change-display'),
    changeAmount: document.getElementById('change-amount'),
    paymentModes: document.querySelectorAll('input[name="payment-mode"]'),
    btnSave: document.getElementById('btn-save'),
    btnHold: document.getElementById('btn-hold'),
    btnCancel: document.getElementById('btn-cancel'),
    btnPrintPreview: document.getElementById('btn-print-preview'),
    btnSaveDraft: document.getElementById('btn-save-draft'),
    customerSearch: document.getElementById('customer-search'),
    customerList: document.getElementById('customer-list'),
    customerName: document.getElementById('customer-name'),
    customerPhone: document.getElementById('customer-phone'),
    customerEmail: document.getElementById('customer-email'),
    syncStatus: document.getElementById('sync-status'),
    offlineBadge: document.getElementById('offline-badge'),
    errBox: document.getElementById('js-err'),
    warnBox: document.getElementById('js-warn'),
    modalHold: document.getElementById('modal-hold'),
    holdReason: document.getElementById('hold-reason'),
    btnConfirmHold: document.getElementById('btn-confirm-hold'),
    modalPrint: document.getElementById('modal-print'),
    printContent: document.getElementById('print-content')
  };

  // ── Utility Functions ──────────────────────────────────────────────────────

  function showErr(msg) {
    el.errBox.textContent = '❌ ' + msg;
    el.errBox.style.display = '';
    el.errBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function showWarn(msg) {
    el.warnBox.textContent = '⚠ ' + msg;
    el.warnBox.style.display = '';
    el.warnBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function hideErr() {
    el.errBox.style.display = 'none';
  }

  function formatCurrency(num) {
    return '₹' + parseFloat(num).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  // ── Drug Search & Autocomplete ─────────────────────────────────────────────
  let drugSearchTimer;
  el.drugSearch.addEventListener('input', function() {
    clearTimeout(drugSearchTimer);
    const q = this.value.trim();
    
    if (q.length < 2) {
      el.drugList.style.display = 'none';
      return;
    }

    drugSearchTimer = setTimeout(() => {
		fetch(`<?= BASE_URL ?>/billing/drugs/search?q=${encodeURIComponent(q)}`)
        .then(r => r.json())
        .then(res => {
          if (!res.success) return;
          el.drugList.innerHTML = '';
          const drugs = res.data.drugs || [];

          if (drugs.length === 0) {
            el.drugList.innerHTML = '<div style="padding:10px;font-size:12px;color:var(--tx3)">No drugs found for "' + q + '"</div>';
            el.drugList.style.display = '';
            return;
          }

          drugs.forEach(drug => {
            const batch   = drug.batches[0]; // FEFO — first batch is earliest expiry
            const inStock = drug.total_stock > 0;
            const div     = document.createElement('div');
            div.style.cssText = 'padding:8px 10px;border-bottom:1px solid var(--bdl);cursor:pointer;font-size:12px' + (inStock ? '' : ';opacity:0.5;cursor:not-allowed');
            div.innerHTML = `
              <strong>${drug.generic_name}</strong>
              ${drug.brand_name ? `<span style="color:var(--tx3)"> · ${drug.brand_name}</span>` : ''}
              <small style="color:var(--tx3)"> ${drug.dosage_form} ${drug.strength}</small><br>
              <small style="color:var(--tx3)">Batch: ${batch.batch_number} · Exp: ${batch.expiry_date} · MRP: ₹${batch.mrp.toFixed(2)}</small>
              <span style="float:right;font-weight:600;color:${inStock ? 'var(--ok)' : 'var(--err)'}">${inStock ? drug.total_stock + ' units' : 'No Stock'}</span>
            `;
            if (inStock) {
              div.onmouseenter = () => div.style.background = 'var(--sur2)';
              div.onmouseleave = () => div.style.background = '';
              div.onclick = () => selectDrug(drug);
            }
            el.drugList.appendChild(div);
          });

          el.drugList.style.display = '';
        })
        .catch(err => console.error('Drug search error:', err));
   }, 300);

 function selectDrug(drug) {
    el.drugSearch.value = drug.generic_name + (drug.brand_name ? ' · ' + drug.brand_name : '');
    el.drugList.style.display = 'none';

    // Populate batch dropdown from already-fetched data (no second API call needed)
    el.batchSelect.innerHTML = '<option value="">— Select batch —</option>';
    drug.batches.forEach(batch => {
      if (!batch.in_stock) return; // skip zero-stock batches
      const opt = document.createElement('option');
      opt.value        = batch.batch_id;
      opt.textContent  = `${batch.batch_number} · Exp: ${batch.expiry_date} · Stock: ${batch.stock_qty}`;
      opt.dataset.rate       = batch.sale_price;
      opt.dataset.mrp        = batch.mrp;
      opt.dataset.gstPct     = batch.gst_pct;
      opt.dataset.drugName   = drug.generic_name;
      opt.dataset.stockQty   = batch.stock_qty;
      el.batchSelect.appendChild(opt);
    });
    el.batchSelect.disabled = false;

    // Auto-select first batch (FEFO) and set rate
    if (el.batchSelect.options.length > 1) {
      el.batchSelect.selectedIndex = 1;
      el.itemRate.value = el.batchSelect.options[1].dataset.rate;
      el.btnAddItem.disabled = false;
    }
  }

 // Update rate when biller manually changes batch (e.g. picks older batch over FEFO)
  el.batchSelect.addEventListener('change', function() {
    const opt = this.options[this.selectedIndex];
    if (opt && opt.dataset.rate) {
      el.itemRate.value = opt.dataset.rate;
      el.btnAddItem.disabled = false;
    } else {
      el.itemRate.value = '';
      el.btnAddItem.disabled = true;
    }
  });

  // ── Add Item to Bill ───────────────────────────────────────────────────────
  el.btnAddItem.addEventListener('click', function() {
    const drugName = el.drugSearch.value.trim();
    const batchId = el.batchSelect.value;
    const qty = parseFloat(el.itemQty.value);
    const rate = parseFloat(el.itemRate.value);

    if (!drugName || !batchId || !qty || qty <= 0 || !rate) {
      showErr('Please fill all item fields');
      return;
    }

  // Check if same batch already in cart → add qty instead of new line
const existingItem = billState.items.find(i => i.batchId === batchId);
if (existingItem) {
  existingItem.qty += qty;
  existingItem.discountAmount = (existingItem.qty * existingItem.rate) * (existingItem.discountPct / 100);
  const taxableAmount = (existingItem.qty * existingItem.rate) - existingItem.discountAmount;
  existingItem.gstAmount = taxableAmount * (existingItem.gstPct / 100);
  existingItem.lineTotal = taxableAmount + existingItem.gstAmount;
} else {
  const item = {
    id: Math.random().toString(36).substr(2, 9),
    drugName: drugName,
    batchId: batchId,
    qty: qty,
    rate: rate,
    discountPct: 0,
    discountAmount: 0,
    gstPct: parseFloat(el.batchSelect.options[el.batchSelect.selectedIndex]?.dataset?.gstPct || 5),
    gstAmount: 0,
    lineTotal: 0
  };
  item.discountAmount = (item.qty * item.rate) * (item.discountPct / 100);
  const taxableAmount = (item.qty * item.rate) - item.discountAmount;
  item.gstAmount = taxableAmount * (item.gstPct / 100);
  item.lineTotal = taxableAmount + item.gstAmount;
  billState.items.push(item);
}
    hideErr();

    // Clear inputs
    el.drugSearch.value = '';
    el.batchSelect.value = '';
    el.itemQty.value = '';
    el.itemRate.value = '';
    el.batchSelect.disabled = true;

    updateItemsDisplay();
    calculateTotals();
    
    // Save draft automatically
    saveDraftToOffline();
  });

  // ── Update Items Display ───────────────────────────────────────────────────
  function updateItemsDisplay() {
    if (billState.items.length === 0) {
      el.itemsTbody.innerHTML = '';
      el.emptyItems.style.display = '';
      el.itemCount.textContent = '0';
      return;
    }

    el.emptyItems.style.display = 'none';
    el.itemCount.textContent = billState.items.length;

    el.itemsTbody.innerHTML = billState.items.map((item, idx) => `
      <tr>
        <td style="text-align:center">${idx + 1}</td>
        <td><strong>${item.drugName}</strong></td>
        <td style="text-align:center;font-size:11px">${item.batchId}</td>
        <td style="text-align:right">${item.qty.toFixed(2)}</td>
        <td style="text-align:right">₹${item.rate.toFixed(2)}</td>
        <td style="text-align:right">
          <input type="number" min="0" max="100" step="0.1" value="${item.discountPct}" 
                 style="width:60px;padding:4px;border:1px solid var(--bd);border-radius:4px"
                 onchange="updateItemDiscount('${item.id}', this.value)">%
        </td>
        <td style="text-align:right;font-weight:600">₹${item.lineTotal.toFixed(2)}</td>
        <td style="text-align:center">
          <button onclick="removeItem('${item.id}')" style="background:none;border:none;cursor:pointer;color:var(--err)">✕</button>
        </td>
      </tr>
    `).join('');
  }

  function removeItem(itemId) {
    billState.items = billState.items.filter(i => i.id !== itemId);
    updateItemsDisplay();
    calculateTotals();
    saveDraftToOffline();
  }

  function updateItemDiscount(itemId, discountPct) {
    const item = billState.items.find(i => i.id === itemId);
    if (!item) return;

    item.discountPct = parseFloat(discountPct) || 0;
    item.discountAmount = (item.qty * item.rate) * (item.discountPct / 100);
    const taxableAmount = (item.qty * item.rate) - item.discountAmount;
    item.gstAmount = taxableAmount * (item.gstPct / 100);
    item.lineTotal = taxableAmount + item.gstAmount;

    updateItemsDisplay();
    calculateTotals();
    saveDraftToOffline();
  }

  // ── Calculate Totals ───────────────────────────────────────────────────────
  function calculateTotals() {
    const subtotal = billState.items.reduce((sum, item) => sum + (item.qty * item.rate), 0);
    const discount = billState.items.reduce((sum, item) => sum + item.discountAmount, 0);
    const taxable = subtotal - discount;
    const gst = billState.items.reduce((sum, item) => sum + item.gstAmount, 0);
    const total = taxable + gst;

    billState.totals = { subtotal, discount, taxable, gst, total };

    // Update UI
    el.summarySubtotal.textContent = formatCurrency(subtotal);
    el.summaryDiscount.textContent = '−' + formatCurrency(discount);
    el.summaryTaxable.textContent = formatCurrency(taxable);
    el.summaryGst.textContent = '+' + formatCurrency(gst);
    el.summaryTotal.textContent = formatCurrency(total);

    // Mobile summary
    document.getElementById('summary-subtotal-m').textContent = formatCurrency(subtotal);
    document.getElementById('summary-total-m').textContent = formatCurrency(total);
  }

  // ── Payment Mode & Change Calculation ──────────────────────────────────────
  el.paymentModes.forEach(radio => {
    radio.addEventListener('change', function() {
      billState.paymentMode = this.value;
      saveDraftToOffline();
    });
  });

  el.amountPaid.addEventListener('input', function() {
    const paid = parseFloat(this.value) || 0;
    const total = billState.totals.total;
    const change = paid - total;

    if (change >= 0) {
      el.changeDisplay.style.display = '';
      el.changeAmount.textContent = formatCurrency(change);
    } else {
      el.changeDisplay.style.display = 'none';
    }
  });

  // ── Customer Search ────────────────────────────────────────────────────────
  let customerSearchTimer;
  el.customerSearch.addEventListener('input', function() {
    clearTimeout(customerSearchTimer);
    const q = this.value.trim();

    if (q.length < 2) {
      el.customerList.style.display = 'none';
      return;
    }

    customerSearchTimer = setTimeout(() => {
      fetch(`${BASE_URL_API}/customers/search?q=${encodeURIComponent(q)}&limit=10`)
        .then(r => r.json())
        .then(res => {
          if (!res.success) return;

          el.customerList.innerHTML = '';
          (res.data || []).forEach(customer => {
            const div = document.createElement('div');
            div.style.cssText = 'padding:8px;border-bottom:1px solid var(--bdl);cursor:pointer;font-size:12px';
            div.innerHTML = `<strong>${customer.vName}</strong><br><small style="color:var(--tx3)">${customer.sPhone || 'N/A'}</small>`;
            div.onclick = () => selectCustomer(customer);
            el.customerList.appendChild(div);
          });

          if (res.data.length > 0) {
            el.customerList.style.display = '';
          }
        })
        .catch(err => console.error('Customer search error:', err));
    }, 300);
  });

  function selectCustomer(customer) {
    billState.customerId = customer.nId;
    billState.customerName = customer.vName;
    billState.customerPhone = customer.sPhone || '';
    
    el.customerSearch.value = customer.vName;
    el.customerName.value = customer.vName;
    el.customerName.dataset.customerId = customer.nId;
    el.customerPhone.value = customer.sPhone || '';
    el.customerEmail.value = customer.vEmail || '';
    el.customerList.style.display = 'none';
  }

  // ── Offline Draft Management ───────────────────────────────────────────────
  function saveDraftToOffline() {
    if (typeof OfflineDB === 'undefined') return; // Offline DB not available

    OfflineDB.bills.save({
      billId: billState.billId,
      customerId: billState.customerId,
      customerName: billState.customerName,
      items: billState.items,
      totals: billState.totals,
      paymentMode: billState.paymentMode,
      amountPaid: billState.amountPaid,
      syncStatus: 'pending',
      createdAt: new Date().toISOString()
    });

    billState.draftSaved = true;
  }

  function loadDraftFromOffline() {
    if (typeof OfflineDB === 'undefined') return;

    const pending = OfflineDB.bills.pending();
    if (pending.length > 0) {
      const draft = pending[0];
      billState = { ...billState, ...draft };
      updateItemsDisplay();
      calculateTotals();
      showWarn('📋 Loaded saved draft. Continue or start new bill.');
    }
  }

  // ── Save Bill Action ───────────────────────────────────────────────────────
  el.btnSave.addEventListener('click', function() {
    if (billState.items.length === 0) {
      showErr('Please add at least one item');
      return;
    }

    const paid = parseFloat(el.amountPaid.value) || 0;
    if (paid < billState.totals.total) {
      showErr(`Insufficient payment. Amount paid (₹${paid.toFixed(2)}) < Total (₹${billState.totals.total.toFixed(2)})`);
      return;
    }

    const btn = this;
    btn.disabled = true;
    btn.textContent = '⏳ Saving…';

    const payload = {
      nCounterId: COUNTER_ID,
      nCustomerId: billState.customerId || null,
      vCustomerName: billState.customerName,
      vCustomerPhone: billState.customerPhone,
      items: billState.items,
      nPaymentMode: billState.paymentMode,
      nAmountPaid: paid
    };

    fetch(`${BASE_URL_API}/billing/bills`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(payload)
    })
    .then(r => r.json())
    .then(res => {
      btn.disabled = false;
      btn.textContent = '✅ Save Bill (F10)';

      if (res.success) {
        billState.billId = res.data.billId;
        hideErr();
        toast('✅ Bill saved successfully', 'ok');

        // Mark sync as complete
        billState.syncStatus = 'synced';
        updateSyncStatus();

        // Clear draft
        if (typeof OfflineDB !== 'undefined') {
          OfflineDB.bills.clear();
        }

        // Redirect to bill detail
        setTimeout(() => {
          window.location.href = `${BASE_URL}/pharmacy/${tenantSlug}/billing/${res.data.billId}`;
        }, 1500);
      } else {
        showErr(res.errors ? res.errors.join(', ') : 'Failed to save bill');
      }
    })
    .catch(err => {
      btn.disabled = false;
      btn.textContent = '✅ Save Bill (F10)';
      showErr('Network error: ' + err.message);
      
      // Save to offline queue for sync later
      billState.syncStatus = 'pending';
      saveDraftToOffline();
      updateSyncStatus();
    });
  });

  // ── Hold Bill Action ───────────────────────────────────────────────────────
  el.btnHold.addEventListener('click', function() {
    if (billState.items.length === 0) {
      showErr('No items to hold');
      return;
    }
    el.modalHold.style.display = 'flex';
  });

  el.btnConfirmHold.addEventListener('click', function() {
    const reason = el.holdReason.value.trim();
    if (!reason) {
      showErr('Please enter a reason');
      return;
    }

    const btn = this;
    btn.disabled = true;
    btn.textContent = '⏳ Holding…';

    fetch(`${BASE_URL_API}/billing/bills/hold`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        billId: billState.billId,
        vReason: reason
      })
    })
    .then(r => r.json())
    .then(res => {
      btn.disabled = false;
      btn.textContent = '🏪 Confirm Hold';

      if (res.success) {
        el.modalHold.style.display = 'none';
        toast('✅ Bill held successfully', 'ok');
        setTimeout(() => {
          window.location.href = `${BASE_URL}/pharmacy/${tenantSlug}/billing`;
        }, 1500);
      } else {
        showErr(res.errors ? res.errors[0] : 'Failed to hold bill');
      }
    });
  });

  // ── Cancel Bill ────────────────────────────────────────────────────────────
  el.btnCancel.addEventListener('click', function() {
    if (!confirm('Cancel this bill? Unsaved changes will be lost.')) return;
    window.location.href = `${BASE_URL}/pharmacy/${tenantSlug}/billing`;
  });

  // ── Print Preview ──────────────────────────────────────────────────────────
  el.btnPrintPreview.addEventListener('click', function() {
    if (billState.items.length === 0) {
      showErr('No items to print');
      return;
    }

    let receipt = `
      <div style="font-family:monospace;font-size:12px;max-width:400px;line-height:1.6">
        <div style="text-align:center;border-bottom:1px dashed #000;padding-bottom:8px">
          <strong>PHARMACY BILL</strong>
        </div>
        <div style="font-size:10px;color:var(--tx3);margin:8px 0">
          Counter: #${COUNTER_ID} | Operator: ${encodeURIComponent('<?= $userName ?>')}<br>
          ${billState.customerName ? `Customer: ${billState.customerName}` : 'Walk-in'}<br>
          Date: ${new Date().toLocaleString('en-IN')}
        </div>
        <table style="width:100%;font-size:11px;border-collapse:collapse">
          <thead>
            <tr style="border-bottom:1px solid #000">
              <th style="text-align:left">Item</th>
              <th style="text-align:right;width:60px">Qty</th>
              <th style="text-align:right;width:80px">Amount</th>
            </tr>
          </thead>
          <tbody>
            ${billState.items.map(item => `
              <tr>
                <td>${item.drugName}</td>
                <td style="text-align:right">${item.qty.toFixed(2)}</td>
                <td style="text-align:right">₹${item.lineTotal.toFixed(2)}</td>
              </tr>
            `).join('')}
          </tbody>
        </table>
        <div style="border-top:1px dashed #000;border-bottom:1px solid #000;padding:8px 0;margin-top:8px;font-weight:bold">
          <div style="display:grid;grid-template-columns:1fr auto;gap:10px">
            <span>Subtotal:</span>
            <span>₹${billState.totals.subtotal.toFixed(2)}</span>
          </div>
          <div style="display:grid;grid-template-columns:1fr auto;gap:10px">
            <span>GST:</span>
            <span>₹${billState.totals.gst.toFixed(2)}</span>
          </div>
          <div style="display:grid;grid-template-columns:1fr auto;gap:10px;margin-top:8px;font-size:14px;border-top:1px solid #000;padding-top:8px">
            <span>TOTAL:</span>
            <span>₹${billState.totals.total.toFixed(2)}</span>
          </div>
        </div>
        <div style="text-align:center;margin-top:8px;font-size:9px;color:var(--tx3)">
          Thank you for your purchase!
        </div>
      </div>
    `;

    el.printContent.innerHTML = receipt;
    el.modalPrint.style.display = '';
  });

  // ── Save Draft Button ──────────────────────────────────────────────────────
  el.btnSaveDraft.addEventListener('click', function() {
    saveDraftToOffline();
    toast('💾 Draft saved locally', 'ok');
  });

  // ── Sync Status Display ────────────────────────────────────────────────────
  function updateSyncStatus() {
    const offline = !navigator.onLine;
    el.offlineBadge.textContent = offline ? '📴 Offline' : '🔋 Online';
    
    if (billState.syncStatus === 'pending') {
      el.syncStatus.style.display = '';
      el.syncStatus.textContent = '🔄 Syncing...';
    } else if (billState.syncStatus === 'synced') {
      el.syncStatus.style.display = 'none';
    }
  }

  // ── Keyboard Shortcuts ─────────────────────────────────────────────────────
  document.addEventListener('keydown', function(e) {
    if (e.key === 'F2') { e.preventDefault(); el.drugSearch.focus(); }
    if (e.key === 'F3') { e.preventDefault(); el.btnHold.click(); }
    if (e.key === 'F10') { e.preventDefault(); el.btnSave.click(); }
    if (e.key === 'Escape') { e.preventDefault(); el.btnCancel.click(); }
  });

  // ── Online/Offline Detection ───────────────────────────────────────────────
  window.addEventListener('online', updateSyncStatus);
  window.addEventListener('offline', updateSyncStatus);

  // ── Initialize ─────────────────────────────────────────────────────────────
  loadDraftFromOffline();
  calculateTotals();
  updateSyncStatus();

  // Global functions for inline onclick handlers
  window.removeItem = removeItem;
  window.updateItemDiscount = updateItemDiscount;
  window.selectCustomer = selectCustomer;
  window.selectDrug = selectDrug;

})();
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
