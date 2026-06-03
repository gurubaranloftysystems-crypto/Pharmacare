<?php
// File: app/Views/billing/index.php
// Bill List View with pagination, filters, status badges
declare(strict_types=1);

$title  = 'Billing / POS';
$module = 'billing';
ob_start();

$canCreate = !empty($_SESSION['permissions']['billing.create']);
$canVerify = !empty($_SESSION['permissions']['billing.verify']);
$canDeliver = !empty($_SESSION['permissions']['billing.deliver']);

$page = (int)($_GET['page'] ?? 1);
$perPage = 25;
$state = $_GET['state'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

// Stub data - replace with actual service call
$bills = [];
$total = 0;
$totalPages = 0;

$states = ['DRAFT', 'BILLING', 'IN_VERIFICATION', 'VERIFIED', 'PAID', 'IN_DELIVERY', 'DELIVERED', 'HELD', 'CANCELLED'];
$stateBadges = [
  'DRAFT' => ['🔵', 'infb'],
  'BILLING' => ['🟡', 'warnb'],
  'VERIFIED' => ['🟢', 'okb'],
  'PAID' => ['💚', 'okb'],
  'DELIVERED' => ['✅', 'okb'],
  'HELD' => ['🏪', 'warnb'],
  'CANCELLED' => ['❌', 'errb']
];
?>

<!-- Page header -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>">Home</a><span class="sep">›</span>
      <span>Billing</span>
    </div>
    <div class="pg-title">💳 Billing / POS <span class="pg-tag">PM-05</span></div>
  </div>
  <?php if ($canCreate): ?>
    <a href="<?= BASE_URL ?>/billing/create" class="btn btnp ani" style="animation-delay:.05s">＋ New Bill</a>
  <?php endif; ?>
</div>

<!-- KPI Cards -->
<div class="krow ani" style="animation-delay:.06s">
  <div class="kcard dm-kcard" onclick="setFilter('','')">
    <div class="ktop"><div class="kico ks">📊</div></div>
    <div class="kval" id="kpi-total">—</div>
    <div class="klbl">Total Bills</div>
  </div>
  <div class="kcard dm-kcard" onclick="setFilter('state','DRAFT')">
    <div class="ktop"><div class="kico ks">📝</div></div>
    <div class="kval" id="kpi-draft">—</div>
    <div class="klbl">Draft</div>
  </div>
  <div class="kcard dm-kcard" onclick="setFilter('state','HELD')">
    <div class="ktop"><div class="kico ka">🏪</div></div>
    <div class="kval" id="kpi-held">—</div>
    <div class="klbl">On Hold</div>
  </div>
  <div class="kcard dm-kcard" onclick="setFilter('state','PAID')">
    <div class="ktop"><div class="kico kg">💚</div></div>
    <div class="kval" id="kpi-paid">—</div>
    <div class="klbl">Paid</div>
  </div>
  <div class="kcard dm-kcard" onclick="setFilter('state','IN_DELIVERY')">
    <div class="ktop"><div class="kico ke">🚚</div></div>
    <div class="kval" id="kpi-delivery">—</div>
    <div class="klbl">In Delivery</div>
  </div>
</div>

<!-- Search & Filters -->
<div class="search-bar ani" style="animation-delay:.08s">
  <div class="search-fg">
    <label class="fl">Search</label>
    <input type="text" id="search-q" class="fi" placeholder="Bill#, customer, amount…"
           value="<?= htmlspecialchars($_GET['q'] ?? '') ?>">
  </div>
  <div class="search-fg">
    <label class="fl">Bill State</label>
    <select id="filter-state" class="fi fsel">
      <option value="">All States</option>
      <?php foreach ($states as $s): ?>
        <option value="<?= $s ?>" <?= $state === $s ? 'selected' : '' ?>><?= $s ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="search-fg">
    <label class="fl">Date From</label>
    <input type="date" id="filter-date-from" class="fi" value="<?= htmlspecialchars($dateFrom) ?>">
  </div>
  <div class="search-fg">
    <label class="fl">Date To</label>
    <input type="date" id="filter-date-to" class="fi" value="<?= htmlspecialchars($dateTo) ?>">
  </div>
  <button id="btn-filter" class="btn btnp" style="height:42px;align-self:flex-end">🔍 Apply Filters</button>
  <button id="btn-reset" class="btn btns" style="height:42px;align-self:flex-end">↺ Reset</button>
</div>

<!-- Bill List -->
<div class="mcard ani" style="animation-delay:.1s">
  <div class="pc-table-wrap">
    <table class="pc-table" id="bills-table">
      <thead>
        <tr>
          <th style="width:10%">Bill #</th>
          <th style="width:15%">Date</th>
          <th style="width:20%">Customer</th>
          <th style="width:12%">Amount</th>
          <th style="width:12%">Status</th>
          <th style="width:12%">Payment</th>
          <th class="td-actions">Actions</th>
        </tr>
      </thead>
      <tbody id="bills-tbody">
      </tbody>
    </table>
    <div id="empty-bills" style="text-align:center;padding:40px;color:var(--tx3)">
      📭 No bills found
    </div>
  </div>
</div>

<!-- Pagination -->
<div id="pagination" style="display:flex;justify-content:center;gap:8px;padding:20px 0;flex-wrap:wrap">
</div>

<script>
(function() {
  const BASE_URL_API = '<?= BASE_URL ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/api/v1';
  
  const el = {
    searchQ: document.getElementById('search-q'),
    filterState: document.getElementById('filter-state'),
    filterDateFrom: document.getElementById('filter-date-from'),
    filterDateTo: document.getElementById('filter-date-to'),
    btnFilter: document.getElementById('btn-filter'),
    btnReset: document.getElementById('btn-reset'),
    billsTbody: document.getElementById('bills-tbody'),
    emptyBills: document.getElementById('empty-bills'),
    pagination: document.getElementById('pagination')
  };

  function loadBills(page = 1) {
    const params = new URLSearchParams({
      page: page,
      per_page: 25,
      q: el.searchQ.value,
      state: el.filterState.value,
      date_from: el.filterDateFrom.value,
      date_to: el.filterDateTo.value
    });

    fetch(`${BASE_URL_API}/billing/bills?${params}`)
      .then(r => r.json())
      .then(res => {
        if (!res.success) return;

        if (!res.data || res.data.length === 0) {
          el.billsTbody.innerHTML = '';
          el.emptyBills.style.display = '';
          el.pagination.innerHTML = '';
          return;
        }

        el.emptyBills.style.display = 'none';
        el.billsTbody.innerHTML = res.data.map(bill => `
          <tr>
            <td><strong>${bill.vBillNumber}</strong></td>
            <td>${new Date(bill.dCreatedAt).toLocaleDateString('en-IN')}</td>
            <td>${bill.vCustomerName || 'Walk-in'}</td>
            <td style="text-align:right">₹${parseFloat(bill.nGrandTotal).toFixed(2)}</td>
            <td><span class="pc-badge" style="background:var(--infb);color:var(--inf)">${bill.nBillState}</span></td>
            <td><span class="pc-badge" style="background:var(--okb);color:var(--ok)">${bill.nPaymentStatus}</span></td>
            <td class="td-actions">
              <a href="<?= BASE_URL ?>/billing/${bill.nId}" class="action-link" title="View">👁</a>
              <?php if ($canVerify): ?>
                <button onclick="verifyBill(${bill.nId})" class="action-link" title="Verify">✓</button>
              <?php endif; ?>
            </td>
          </tr>
        `).join('');

        // Pagination
        const totalPages = Math.ceil(res.total / res.per_page);
        el.pagination.innerHTML = '';
        for (let p = 1; p <= Math.min(totalPages, 5); p++) {
          const btn = document.createElement('button');
          btn.textContent = p;
          btn.className = p === page ? 'btn btnp' : 'btn btns';
          btn.onclick = () => loadBills(p);
          el.pagination.appendChild(btn);
        }
      })
      .catch(err => console.error('Load bills error:', err));
  }

  el.btnFilter.addEventListener('click', () => loadBills(1));
  el.btnReset.addEventListener('click', () => {
    el.searchQ.value = '';
    el.filterState.value = '';
    el.filterDateFrom.value = '';
    el.filterDateTo.value = '';
    loadBills(1);
  });

  window.setFilter = function(field, val) {
    if (field === 'state') el.filterState.value = val;
    loadBills(1);
  };

  window.verifyBill = function(billId) {
    if (!confirm('Send to verification?')) return;
    fetch(`${BASE_URL_API}/billing/bills/${billId}/verify/send`, { method: 'POST' })
      .then(r => r.json())
      .then(res => {
        if (res.success) {
          toast('✅ Bill sent to verification', 'ok');
          loadBills();
        }
      });
  };

  loadBills();
})();
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
