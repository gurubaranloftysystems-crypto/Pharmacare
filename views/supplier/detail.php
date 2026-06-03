<?php
// Views/supplier/detail.php
declare(strict_types=1);

$title  = 'Supplier Detail';
$module = 'supplier';
ob_start();

// ── Safe defaults — $detail is the array returned by SupplierService::getDetail() ──
// Keys: supplier (array), recentGrns (array), outstanding (float),
//       creditLimit (float), overLimit (bool)
$supplier    = $detail['supplier']   ?? [];
$recentGrns  = $detail['recentGrns'] ?? [];
$openPos     = $detail['openPos']    ?? [];
$outstanding = (float) ($detail['outstanding'] ?? 0.00);
$creditLimit = (float) ($detail['creditLimit'] ?? 0.00);
$overLimit   = (bool)  ($detail['overLimit']   ?? false);

// Guard — should never reach here with null, controller already 404s
if (empty($supplier)) {
    echo '<p style="color:var(--err);padding:30px">Supplier not found.</p>';
    $content = ob_get_clean();
    require ROOT_PATH . '/views/layouts/main.php';
    return;
}

$nId     = (int)    $supplier['nId'];
$nStatus = (int)    $supplier['nStatus'];
$title   = 'Supplier — ' . htmlspecialchars($supplier['vSupplierName']);

// Status badge — uses global .ast colour classes from pharmacy.css
$stCls = match ($nStatus) {
    1 => 'ci',   // green — Active
    2 => 'cd',   // amber — Inactive
    default => 'cx', // red  — Deleted
};
$stLbl = match ($nStatus) {
    1 => 'Active',
    2 => 'Inactive',
    default => 'Deleted',
};

// Credit utilisation percentage (only meaningful when limit > 0)
$creditPct = ($creditLimit > 0.00)
    ? min(100, (int) round(($outstanding / $creditLimit) * 100))
    : 0;
$creditBarColour = $overLimit
    ? 'var(--err)'
    : ($creditPct >= 80 ? 'var(--warn)' : 'var(--ok)');
?>

<!-- ── Page header ────────────────────────────────────────────────────── -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/supplier">Suppliers</a>
      <span class="sep">›</span>
      <span><?= htmlspecialchars($supplier['vSupplierName']) ?></span>
    </div>
    <div class="pg-title">
      🏭 <?= htmlspecialchars($supplier['vSupplierName']) ?>
      <span class="pg-tag">PM-02</span>
      <span class="ast <?= $stCls ?>"><?= $stLbl ?></span>
    </div>
  </div>
  <div style="display:flex;gap:6px;align-items:flex-end;flex-wrap:wrap">
    <a href="<?= BASE_URL ?>/supplier" class="btn btns">← Back</a>
    <a href="<?= BASE_URL ?>/supplier/<?= $nId ?>/edit" class="btn btns">✏️ Edit</a>
  </div>
</div>

<!-- ── Stat strip ─────────────────────────────────────────────────────── -->
<div class="astrip ani" style="animation-delay:.04s">

  <!-- Outstanding -->
  <div class="acard">
    <div class="acttl">💰 Outstanding</div>
    <div class="acval" style="color:<?= $overLimit ? 'var(--err)' : 'var(--tx)' ?>">
      ₹<?= number_format($outstanding, 0) ?>
    </div>
    <div class="acsub">unpaid invoices</div>
  </div>

  <!-- Credit limit -->
  <div class="acard">
    <div class="acttl">💳 Credit Limit</div>
    <div class="acval">
      <?= $creditLimit > 0
          ? '₹' . number_format($creditLimit, 0)
          : '<span style="color:var(--tx3);font-size:13px">No limit</span>' ?>
    </div>
    <div class="acsub">max allowed outstanding</div>
  </div>

  <!-- Credit utilisation bar -->
  <?php if ($creditLimit > 0): ?>
  <div class="acard" style="min-width:160px">
    <div class="acttl">📊 Credit Used</div>
    <div class="acval" style="color:<?= $creditBarColour ?>"><?= $creditPct ?>%</div>
    <div style="background:var(--bdl);border-radius:4px;height:6px;margin-top:6px;overflow:hidden">
      <div style="width:<?= $creditPct ?>%;height:100%;background:<?= $creditBarColour ?>;border-radius:4px;transition:width .4s"></div>
    </div>
    <?php if ($overLimit): ?>
      <div style="font-size:10px;color:var(--err);margin-top:4px">⚠ Over limit</div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- Credit days -->
  <div class="acard">
    <div class="acttl">📅 Credit Days</div>
    <div class="acval"><?= (int) $supplier['nCreditDays'] ?>d</div>
    <div class="acsub">payment due from GRN date</div>
  </div>

  <!-- GRN count -->
  <div class="acard">
    <div class="acttl">🚚 Recent GRNs</div>
    <div class="acval"><?= count($recentGrns) ?></div>
    <div class="acsub">last 10 deliveries</div>
  </div>

</div><!-- /.astrip -->

<!-- ── Tab shell ──────────────────────────────────────────────────────── -->
<div class="mcard ani" style="animation-delay:.08s">

  <!-- Tab nav -->
  <div class="mchd" style="gap:0;padding:0;border-bottom:1px solid var(--bdl)">
    <div class="ftabs" id="js-tabs" role="tablist" style="gap:0;border-bottom:none">
      <button class="pill on" role="tab" data-tab="overview"  aria-selected="true">Overview</button>
      <button class="pill"    role="tab" data-tab="purchases" aria-selected="false">📦 Purchase History</button>
      <button class="pill"    role="tab" data-tab="openpos"   aria-selected="false">🗒 Open POs</button>
      <button class="pill"    role="tab" data-tab="rates"     aria-selected="false">📈 Rate History</button>
    </div>
  </div>

  <!-- ── TAB: OVERVIEW ──────────────────────────────────────────────── -->
  <div id="tab-overview" class="tab-pane" style="padding:20px">
    <div style="display:flex;flex-wrap:wrap;gap:20px">

      <!-- Left: contact & identity -->
      <div style="flex:1;min-width:260px;display:flex;flex-direction:column;gap:12px">

        <div class="mchd" style="padding:0 0 8px 0;margin-bottom:4px;border-bottom:1px solid var(--bdl)">
          <span class="mcttl">👤 Contact &amp; Identity</span>
        </div>

        <?php
          $rows = [
              ['Contact Person', $supplier['vContactPerson'] ?? null],
              ['Phone',          $supplier['vPhone']          ?? null],
              ['Alternate Phone',$supplier['vAlternatePhone'] ?? null],
              ['Email',          $supplier['vEmail']          ?? null],
          ];
          foreach ($rows as [$lbl, $val]):
            if ($val === null || $val === '') continue;
        ?>
        <div style="display:flex;gap:8px;align-items:flex-start">
          <span style="font-size:11px;color:var(--tx3);min-width:110px;padding-top:1px"><?= $lbl ?></span>
          <span style="font-size:13px;font-weight:500"><?= htmlspecialchars($val) ?></span>
        </div>
        <?php endforeach; ?>

        <!-- Address block -->
        <?php
          $addrParts = array_filter([
              $supplier['vAddress']  ?? '',
              $supplier['vCity']     ?? '',
              $supplier['vState']    ?? '',
              $supplier['vPincode']  ?? '',
          ]);
          if (!empty($addrParts)):
        ?>
        <div style="display:flex;gap:8px;align-items:flex-start">
          <span style="font-size:11px;color:var(--tx3);min-width:110px;padding-top:1px">Address</span>
          <span style="font-size:13px;font-weight:500;line-height:1.5">
            <?= nl2br(htmlspecialchars(implode(', ', $addrParts))) ?>
          </span>
        </div>
        <?php endif; ?>

      </div>

      <!-- Right: compliance & credit -->
      <div style="flex:1;min-width:260px;display:flex;flex-direction:column;gap:12px">

        <div class="mchd" style="padding:0 0 8px 0;margin-bottom:4px;border-bottom:1px solid var(--bdl)">
          <span class="mcttl">🔐 Compliance &amp; Credit</span>
        </div>

        <!-- Drug Licence -->
        <div style="display:flex;gap:8px;align-items:flex-start">
          <span style="font-size:11px;color:var(--tx3);min-width:110px;padding-top:1px">Drug Licence</span>
          <code style="font-size:12px;background:var(--sur2);border:1px solid var(--bdl);padding:2px 8px;border-radius:5px">
            <?= htmlspecialchars($supplier['vDrugLicenceNo']) ?>
          </code>
        </div>

        <!-- GSTIN -->
        <?php if (!empty($supplier['vGstin'])): ?>
        <div style="display:flex;gap:8px;align-items:flex-start">
          <span style="font-size:11px;color:var(--tx3);min-width:110px;padding-top:1px">GSTIN</span>
          <code style="font-size:12px;background:var(--sur2);border:1px solid var(--bdl);padding:2px 8px;border-radius:5px">
            <?= htmlspecialchars($supplier['vGstin']) ?>
          </code>
        </div>
        <?php endif; ?>

        <!-- PAN -->
        <?php if (!empty($supplier['vPanNo'])): ?>
        <div style="display:flex;gap:8px;align-items:flex-start">
          <span style="font-size:11px;color:var(--tx3);min-width:110px;padding-top:1px">PAN</span>
          <code style="font-size:12px;background:var(--sur2);border:1px solid var(--bdl);padding:2px 8px;border-radius:5px">
            <?= htmlspecialchars($supplier['vPanNo']) ?>
          </code>
        </div>
        <?php endif; ?>

        <!-- Created at -->
        <?php if (!empty($supplier['dCreatedAt'])): ?>
        <div style="display:flex;gap:8px;align-items:flex-start">
          <span style="font-size:11px;color:var(--tx3);min-width:110px;padding-top:1px">Added on</span>
          <span style="font-size:13px">
            <?= date('j M Y', strtotime($supplier['dCreatedAt'])) ?>
          </span>
        </div>
        <?php endif; ?>

        <!-- Updated at -->
        <?php if (!empty($supplier['dUpdatedAt'])): ?>
        <div style="display:flex;gap:8px;align-items:flex-start">
          <span style="font-size:11px;color:var(--tx3);min-width:110px;padding-top:1px">Last updated</span>
          <span style="font-size:13px">
            <?= date('j M Y', strtotime($supplier['dUpdatedAt'])) ?>
          </span>
        </div>
        <?php endif; ?>

      </div>
    </div>
  </div><!-- /#tab-overview -->

  <!-- ── TAB: PURCHASE HISTORY ──────────────────────────────────────── -->
  <div id="tab-purchases" class="tab-pane" style="display:none;padding:20px">
    <?php if (empty($recentGrns)): ?>
      <div class="empty-state">
        <div class="empty-state-ico">📦</div>
        <div class="empty-state-ttl">No purchase history yet</div>
        <div class="empty-state-sub">GRNs from PM-03 Purchase Management will appear here once recorded</div>
      </div>
    <?php else: ?>
      <table class="btbl" role="table" aria-label="Recent GRNs">
        <thead>
          <tr>
            <th>GRN Number</th>
            <th>GRN Date</th>
            <th>Supplier Invoice No</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentGrns as $g):
            $gStCls = match ((int) $g['nStatus']) {
                1 => 'ast ci',   // confirmed — green
                2 => 'ast cd',   // draft — grey
                3 => 'ast cx',   // cancelled — orange
                default => 'ast cd',
            };
            $gStLbl = match ((int) $g['nStatus']) {
                1 => 'Confirmed',
                2 => 'Draft',
                3 => 'Cancelled',
                default => 'Unknown',
            };
          ?>
          <tr>
            <td>
              <code style="font-size:12px;background:var(--sur2);border:1px solid var(--bdl);padding:2px 8px;border-radius:5px">
                <?= htmlspecialchars($g['vGrnNumber']) ?>
              </code>
            </td>
            <td style="font-size:12px"><?= htmlspecialchars($g['dGrnDate']) ?></td>
            <td style="font-size:12px"><?= htmlspecialchars($g['vSupplierInvoiceNo'] ?? '—') ?></td>
            <td><span class="<?= $gStCls ?>"><?= $gStLbl ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <div style="font-size:11px;color:var(--tx3);padding:8px 0 0 0">Showing last 10 GRNs. Full purchase history available in PM-03.</div>
    <?php endif; ?>
  </div><!-- /#tab-purchases -->

  <!-- ── TAB: OPEN POs ──────────────────────────────────────────────── -->
  <div id="tab-openpos" class="tab-pane" style="display:none;padding:20px">
    <?php if (empty($openPos)): ?>
    <div class="empty-state">
        <div class="empty-state-ico">📋</div>
        <div class="empty-state-ttl">No open purchase orders</div>
        <div class="empty-state-sub">All POs for this supplier are fully received or cancelled.</div>
    </div>
<?php else: ?>
    <div style="overflow-x:auto">
        <table class="btbl">
            <thead>
                <tr>
                    <th>PO Number</th>
                    <th>PO Date</th>
                    <th>Expected</th>
                    <th style="text-align:center">Items</th>
                    <th style="text-align:right">Order Value</th>
                    <th style="text-align:center">Received %</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php
                $poStMap = [
                    1 => ['Draft',              'cd'],
                    2 => ['Sent',               'ip'],
                    3 => ['Partially Received', 'sc'],
                ];
                foreach ($openPos as $po):
                    $nSt = (int)($po['nStatus'] ?? 1);
                    [$stLbl, $stCls] = $poStMap[$nSt] ?? ['Unknown', ''];
                    $qtyOrd  = (float)($po['nTotalQtyOrdered']  ?? 0);
                    $qtyRcv  = (float)($po['nTotalQtyReceived'] ?? 0);
                    $pct     = $qtyOrd > 0 ? round(($qtyRcv / $qtyOrd) * 100) : 0;
                    $overdue = !empty($po['dExpectedDate'])
                               && $po['dExpectedDate'] < date('Y-m-d')
                               && $nSt < 4;
                ?>
                <tr>
                    <td>
                        <a href="<?= BASE_URL ?>/purchase/orders/<?= (int)$po['nId'] ?>/view"
                           class="bno" style="text-decoration:none">
                            <?= htmlspecialchars($po['vPoNumber'] ?? '—') ?>
                        </a>
                    </td>
                    <td style="font-size:11px">
                        <?= !empty($po['dPoDate']) ? date('d M Y', strtotime($po['dPoDate'])) : '—' ?>
                    </td>
                    <td style="font-size:11px;<?= $overdue ? 'color:var(--err);font-weight:700' : '' ?>">
                        <?= !empty($po['dExpectedDate']) ? date('d M Y', strtotime($po['dExpectedDate'])) : '—' ?>
                        <?= $overdue ? ' ⚠' : '' ?>
                    </td>
                    <td style="text-align:center"><?= (int)($po['nItemCount'] ?? 0) ?></td>
                    <td style="text-align:right;font-family:monospace;font-weight:700">
                        ₹<?= number_format((float)($po['nTotalOrdered'] ?? 0), 0) ?>
                    </td>
                    <td style="text-align:center">
                        <div style="display:flex;align-items:center;gap:6px;justify-content:center">
                            <div style="width:60px;height:5px;background:var(--sur2);border-radius:3px;overflow:hidden">
                                <div style="width:<?= $pct ?>%;height:100%;background:<?= $pct >= 100 ? 'var(--ok)' : 'var(--inf)' ?>;border-radius:3px"></div>
                            </div>
                            <span style="font-size:10px;color:var(--tx3)"><?= $pct ?>%</span>
                        </div>
                    </td>
                    <td><span class="ast <?= $stCls ?>"><?= $stLbl ?></span></td>
                    <td>
                        <a href="<?= BASE_URL ?>/purchase/orders/<?= (int)$po['nId'] ?>/view"
                           class="btn btns btn-xs" title="View PO">👁 View</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="tfoot">
        <span><?= count($openPos) ?> open PO<?= count($openPos) !== 1 ? 's' : '' ?> &nbsp;·&nbsp; Total: ₹<?= number_format(array_sum(array_column($openPos, 'nTotalOrdered')), 0) ?></span>
        <a href="<?= BASE_URL ?>/purchase?tab=po-list" class="btn btns btn-xs">View All POs →</a>
    </div>
<?php endif; ?>
  </div><!-- /#tab-openpos -->

  <!-- ── TAB: RATE HISTORY ──────────────────────────────────────────── -->
  <div id="tab-rates" class="tab-pane" style="display:none;padding:20px">

    <!-- Filters -->
    <div class="tbar" style="margin-bottom:14px">
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <select id="js-rh-drug" class="fi" style="width:220px;font-size:12px">
          <option value="">All Drugs</option>
        </select>
        <input type="date" id="js-rh-from" class="fi" style="width:140px;font-size:12px" placeholder="From">
        <input type="date" id="js-rh-to"   class="fi" style="width:140px;font-size:12px" placeholder="To">
        <button class="btn btns btn-xs" id="js-rh-filter">🔍 Filter</button>
        <button class="btn btns btn-xs" id="js-rh-reset">✕ Reset</button>
      </div>
      <span class="mcsp"></span>
      <span id="js-rh-count" style="font-size:11px;color:var(--tx3)"></span>
    </div>

    <!-- Rate history table -->
    <div style="overflow-x:auto">
      <table class="btbl" role="table" aria-label="Rate history">
        <thead>
          <tr>
            <th>Date</th>
            <th>Drug</th>
            <th>Brand</th>
            <th class="td-num">Purchase Rate</th>
            <th class="td-num">MRP</th>
            <th class="td-num">Qty Received</th>
            <th>GRN Ref</th>
          </tr>
        </thead>
        <tbody id="js-rh-tbody">
          <tr>
            <td colspan="7">
              <div class="empty-state">
                <div class="empty-state-ico">📈</div>
                <div class="empty-state-ttl">Loading rate history…</div>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

  </div><!-- /#tab-rates -->

</div><!-- /.mcard -->

<!-- ── Confirm modal ──────────────────────────────────────────────────── -->
<div id="confirm-ov" class="ov" style="display:flex;align-items:center;justify-content:center;background:rgba(24,36,58,.45);opacity:0;pointer-events:none">
  <div style="background:var(--sur);border-radius:13px;border:1px solid var(--bdl);box-shadow:0 20px 60px rgba(24,36,58,.2);width:380px;max-width:95vw;overflow:hidden">
    <div class="panhd">
      <span class="panttl">Confirm Action</span>
      <button class="panx" onclick="closeConfirm()">✕</button>
    </div>
    <div class="panbd">
      <p id="confirm-msg" style="font-size:13px;margin:0 0 12px 0"></p>
      <div id="confirm-err" class="errbx" style="display:none"></div>
    </div>
    <div class="panft" style="justify-content:flex-end">
      <button class="btn btns" onclick="closeConfirm()">Cancel</button>
      <button class="btn btnp" id="confirm-ok-btn">Confirm</button>
    </div>
  </div>
</div>

<script>
(function () {
  'use strict';

  var SUPPLIER_ID = <?= $nId ?>;

  // ── Tab switching ──────────────────────────────────────────────────────
  var tabs     = document.querySelectorAll('#js-tabs .pill');
  var panes    = document.querySelectorAll('.tab-pane');
  var ratesLoaded = false;

  tabs.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = this.dataset.tab;

      // Update buttons
      tabs.forEach(function (b) {
        b.classList.remove('on');
        b.setAttribute('aria-selected', 'false');
      });
      this.classList.add('on');
      this.setAttribute('aria-selected', 'true');

      // Show/hide panes
      panes.forEach(function (p) { p.style.display = 'none'; });
      document.getElementById('tab-' + target).style.display = '';

      // Lazy-load rate history on first open
      if (target === 'rates' && !ratesLoaded) {
        ratesLoaded = true;
        loadRateHistory();
      }
    });
  });

  // ── Rate History AJAX ──────────────────────────────────────────────────
  var rhTbody   = document.getElementById('js-rh-tbody');
  var rhCount   = document.getElementById('js-rh-count');
  var drugSel   = document.getElementById('js-rh-drug');
  var rhFrom    = document.getElementById('js-rh-from');
  var rhTo      = document.getElementById('js-rh-to');
  var lastRhReq = 0;

  // Populate drug dropdown from first load results
  var drugMap = {};

  function renderRhRows(rows) {
    while (rhTbody.firstChild) rhTbody.removeChild(rhTbody.firstChild);

    if (!rows || !rows.length) {
      var tr = document.createElement('tr');
      var td = document.createElement('td'); td.colSpan = 7;
      td.innerHTML = '<div class="empty-state">'
        + '<div class="empty-state-ico">📈</div>'
        + '<div class="empty-state-ttl">No rate history found</div>'
        + '<div class="empty-state-sub">Rate history is recorded automatically when GRNs are confirmed in PM-03</div>'
        + '</div>';
      tr.appendChild(td); rhTbody.appendChild(tr);
      if (rhCount) rhCount.textContent = '';
      return;
    }

    rows.forEach(function (r) {
      var tr = document.createElement('tr');

      // Date
      var tdDate = document.createElement('td');
      tdDate.style.cssText = 'font-size:12px';
      tdDate.textContent = r.dEffectiveDate;
      tr.appendChild(tdDate);

      // Drug (generic)
      var tdDrug = document.createElement('td');
      var dn = document.createElement('div'); dn.className = 'dn'; dn.textContent = r.vGenericName;
      tdDrug.appendChild(dn);
      tr.appendChild(tdDrug);

      // Brand
      var tdBrand = document.createElement('td');
      tdBrand.style.cssText = 'font-size:12px;color:var(--tx3)';
      tdBrand.textContent = r.vBrandName || '—';
      tr.appendChild(tdBrand);

      // Purchase Rate
      var tdRate = document.createElement('td');
      tdRate.className = 'td-num';
      tdRate.textContent = '₹' + Number(r.nPurchaseRate).toLocaleString('en-IN', { minimumFractionDigits: 2 });
      tr.appendChild(tdRate);

      // MRP
      var tdMrp = document.createElement('td');
      tdMrp.className = 'td-num';
      tdMrp.textContent = '₹' + Number(r.nMrp).toLocaleString('en-IN', { minimumFractionDigits: 2 });
      tr.appendChild(tdMrp);

      // Qty
      var tdQty = document.createElement('td');
      tdQty.className = 'td-num';
      tdQty.textContent = Number(r.nQtyReceived).toLocaleString('en-IN');
      tr.appendChild(tdQty);

      // GRN ref
      var tdGrn = document.createElement('td');
      if (r.nGrnId) {
        var code = document.createElement('code');
        code.style.cssText = 'font-size:11px;background:var(--sur2);border:1px solid var(--bdl);padding:2px 6px;border-radius:4px';
        code.textContent = 'GRN #' + r.nGrnId;
        tdGrn.appendChild(code);
      } else {
        tdGrn.style.cssText = 'color:var(--tx3);font-size:12px';
        tdGrn.textContent = '—';
      }
      tr.appendChild(tdGrn);

      rhTbody.appendChild(tr);

      // Build drug dropdown map
      if (r.nDrugId && !drugMap[r.nDrugId]) {
        drugMap[r.nDrugId] = r.vGenericName + (r.vBrandName ? ' (' + r.vBrandName + ')' : '');
      }
    });

    if (rhCount) rhCount.textContent = rows.length + ' record' + (rows.length !== 1 ? 's' : '');
  }

  function populateDrugDropdown() {
    // Remove existing options except "All Drugs"
    while (drugSel.options.length > 1) drugSel.remove(1);
    Object.keys(drugMap).forEach(function (id) {
      var opt = document.createElement('option');
      opt.value = id;
      opt.textContent = drugMap[id];
      drugSel.appendChild(opt);
    });
  }

  function loadRateHistory() {
    var reqId  = ++lastRhReq;
    var params = new URLSearchParams();
    var drugId = drugSel.value;
    var from   = rhFrom.value;
    var to     = rhTo.value;

    if (drugId) params.set('drug_id',   drugId);
    if (from)   params.set('date_from', from);
    if (to)     params.set('date_to',   to);

    // Loading state
    while (rhTbody.firstChild) rhTbody.removeChild(rhTbody.firstChild);
    var tr = document.createElement('tr');
    var td = document.createElement('td'); td.colSpan = 7;
    td.style.cssText = 'text-align:center;padding:20px;color:var(--tx3);font-size:12px';
    td.textContent = 'Loading…'; tr.appendChild(td); rhTbody.appendChild(tr);

    fetch(BASE_URL + '/supplier/' + SUPPLIER_ID + '/rate-history?' + params.toString(), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (reqId !== lastRhReq) return;
      if (!res || !res.success) {
        toast('Could not load rate history', 'err');
        return;
      }
      renderRhRows(res.data || []);
      populateDrugDropdown();
    })
    .catch(function () {
      if (reqId === lastRhReq) toast('Network error loading rate history', 'err');
    });
  }

  // Filter / reset buttons
  document.getElementById('js-rh-filter').addEventListener('click', loadRateHistory);
  document.getElementById('js-rh-reset').addEventListener('click', function () {
    drugSel.value = ''; rhFrom.value = ''; rhTo.value = '';
    loadRateHistory();
  });

  // ── Confirm modal (deactivate / reactivate) ────────────────────────────
  var confirmOv  = document.getElementById('confirm-ov');
  var confirmBtn = document.getElementById('confirm-ok-btn');
  var confirmErr = document.getElementById('confirm-err');
  var pendingAction = null;

  window.closeConfirm = function () {
    confirmOv.style.opacity = '0';
    confirmOv.style.pointerEvents = 'none';
    confirmErr.style.display = 'none';
    pendingAction = null;
  };

  function openConfirm(msg, onOk) {
    document.getElementById('confirm-msg').textContent = msg;
    confirmErr.style.display = 'none';
    pendingAction = onOk;
    confirmOv.style.opacity = '1';
    confirmOv.style.pointerEvents = 'auto';
  }

  confirmBtn.addEventListener('click', function () {
    if (pendingAction) pendingAction();
  });

  function postAction(url, onSuccess, onError) {
    confirmBtn.disabled = true; confirmBtn.textContent = '…';
    fetch(url, {
      method: 'POST',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Content-Type': 'application/x-www-form-urlencoded'
      },
      body: 'csrf_token=' + encodeURIComponent(CSRF_TOKEN)
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      confirmBtn.disabled = false; confirmBtn.textContent = 'Confirm';
      if (!res.success) { onError(res.message || 'Action failed.'); return; }
      closeConfirm();
      onSuccess(res.message || 'Done.');
    })
    .catch(function () {
      confirmBtn.disabled = false; confirmBtn.textContent = 'Confirm';
      onError('Network error — please try again.');
    });
  }

  // Deactivate button
  var deactivateBtn = document.querySelector('.js-deactivate');
  if (deactivateBtn) {
    deactivateBtn.addEventListener('click', function () {
      var name = this.dataset.name;
      openConfirm('Deactivate "' + name + '"? This supplier will no longer appear in purchase dropdowns.', function () {
        postAction(
          BASE_URL + '/supplier/' + SUPPLIER_ID + '/deactivate',
          function (msg) {
            toast('⏸ ' + msg, 'ok');
            setTimeout(function () { window.location.reload(); }, 800);
          },
          function (err) { confirmErr.textContent = err; confirmErr.style.display = ''; }
        );
      });
    });
  }

  // Reactivate button
  var reactivateBtn = document.querySelector('.js-reactivate');
  if (reactivateBtn) {
    reactivateBtn.addEventListener('click', function () {
      var name = this.dataset.name;
      openConfirm('Reactivate "' + name + '"?', function () {
        postAction(
          BASE_URL + '/supplier/' + SUPPLIER_ID + '/reactivate',
          function (msg) {
            toast('▶ ' + msg, 'ok');
            setTimeout(function () { window.location.reload(); }, 800);
          },
          function (err) { confirmErr.textContent = err; confirmErr.style.display = ''; }
        );
      });
    });
  }

  // ── Toast (uses global from main.php) ──────────────────────────────────
  window.toast = window.toast || function (msg) {
    var el = document.getElementById('toast'); if (!el) return;
    document.getElementById('tmsg').textContent = msg;
    el.classList.add('show'); clearTimeout(window._toastT);
    window._toastT = setTimeout(function () { el.classList.remove('show'); }, 3200);
  };

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
?>