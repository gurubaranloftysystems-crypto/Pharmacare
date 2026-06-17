<?php
// Views/expiry/expired_stock.php — PM-08 Expired Stock — Needs Disposal
declare(strict_types=1);

$title      = 'Expired Stock — PM-08';
$module     = 'expiry';
ob_start();

$batches    = $batches    ?? [];
$summary    = $summary    ?? [];
$canDispose = $canDispose ?? false;
$search     = $search     ?? '';

$expiredCount = (int)   ($summary['expired_with_stock'] ?? 0);
$expiryValue  = (float) ($summary['total_expiry_value'] ?? 0.0);

// Split into narcotic and non-narcotic for display priority
$narcoticBatches    = array_filter($batches, fn($b) => (int)($b['nIsNarcotic'] ?? 0) === 1);
$nonNarcoticBatches = array_filter($batches, fn($b) => (int)($b['nIsNarcotic'] ?? 0) !== 1);

use App\Modules\Expiry\ExpiryActionModel;
?>

<div class="pg-hd ani" style="margin-bottom:6px">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>/dashboard">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/expiry">Expiry Control</a>
      <span class="sep">›</span>
      <span>Expired Stock</span>
    </div>
    <div class="pg-title">🗑 Expired Stock
      <span class="pg-tag">PM-08</span>
      <?php if ($expiredCount > 0): ?>
        <span class="ast cx" style="font-size:12px;margin-left:6px">
          <?= $expiredCount ?> need<?= $expiredCount===1?'s':'' ?> disposal
        </span>
      <?php endif; ?>
    </div>
  </div>
  <a href="<?= BASE_URL ?>/expiry" class="btn btns">← Back</a>
</div>

<!-- KPI cards -->
<div class="krow ani" style="grid-template-columns:repeat(3,1fr);animation-delay:.04s">
  <div class="kcard" style="cursor:default;border-color:<?= $expiredCount>0?'var(--err)':'var(--bdl)' ?>">
    <div class="ktop">
      <div class="kico ke">💀</div>
      <div class="ktrend dn">action needed</div>
    </div>
    <div class="kval" style="color:<?= $expiredCount>0?'var(--err)':'inherit' ?>">
      <?= $expiredCount ?>
    </div>
    <div class="klbl">Expired Batches with Stock</div>
  </div>
  <div class="kcard" style="cursor:default">
    <div class="ktop">
      <div class="kico ke">🔒</div>
      <div class="ktrend dn">approval needed</div>
    </div>
    <div class="kval" style="color:var(--err)">
      <?= count($narcoticBatches) ?>
    </div>
    <div class="klbl">Narcotic Batches</div>
  </div>
  <div class="kcard" style="cursor:default">
    <div class="ktop">
      <div class="kico ke">💰</div>
      <div class="ktrend dn">write-off value</div>
    </div>
    <div class="kval" style="font-size:16px;color:var(--err)">
      <?= $expiryValue >= 100000
          ? '₹'.number_format($expiryValue/100000,1).'L'
          : '₹'.number_format($expiryValue,0) ?>
    </div>
    <div class="klbl">Total Expired Value</div>
  </div>
</div>

<!-- Search -->
<div class="ani" style="animation-delay:.06s">
  <form method="GET" action="<?= BASE_URL ?>/expiry/expired-stock"
        style="display:flex;gap:8px;align-items:center">
    <div style="flex:1;max-width:400px;display:flex;align-items:center;gap:6px;
                background:var(--sur);border:1px solid var(--bdl);
                border-radius:8px;padding:6px 12px">
      🔍
      <input type="text" name="q" id="js-es-search"
             value="<?= htmlspecialchars($search) ?>"
             placeholder="Drug name, batch no, location…"
             style="border:none;outline:none;background:transparent;
                    width:100%;font-size:12px">
    </div>
    <button type="submit" class="btn btnp">Search</button>
    <?php if ($search): ?>
      <a href="<?= BASE_URL ?>/expiry/expired-stock" class="btn btns">✕ Clear</a>
    <?php endif; ?>
  </form>
</div>

<div class="mgrid ani" style="animation-delay:.08s">
  <div style="display:flex;flex-direction:column;gap:13px">

    <?php if (!empty($narcoticBatches)): ?>
    <!-- Narcotic batches — shown first, highlighted -->
    <div class="mcard" style="border-color:var(--err)">
      <div class="mchd" style="background:var(--errb)">
        <span class="mcttl" style="color:var(--err)">🔒 Narcotic Expired Batches</span>
        <span class="mccnt" style="background:var(--errb);color:var(--err)">
          <?= count($narcoticBatches) ?> batch<?= count($narcoticBatches)!==1?'es':'' ?>
        </span>
        <span class="mcsp"></span>
        <span style="font-size:10px;color:var(--err);font-weight:600">
          ⚠ Requires pharmacyAdmin approval
        </span>
      </div>
      <div style="overflow-x:auto">
        <table class="btbl">
          <thead><tr>
            <th>Drug</th><th>Batch No</th><th>Expiry Date</th>
            <th style="text-align:center">Expired</th>
            <th style="text-align:center">Qty Available</th>
            <th style="text-align:right">Write-off Value</th>
            <th>Location</th>
            <?php if ($canDispose): ?><th></th><?php endif; ?>
          </tr></thead>
          <tbody id="js-narc-tbody">
            <?php foreach ($narcoticBatches as $b):
              $daysLeft = (int)   ($b['nDaysLeft']     ?? 0);
              $qty      = (float) ($b['nQtyAvailable'] ?? 0);
              $rate     = (float) ($b['nPurchaseRate'] ?? 0);
              $value    = (float) ($b['nStockValue']   ?? $qty * $rate);
              $valueStr = $value >= 100000
                  ? '₹'.number_format($value/100000,1).'L'
                  : '₹'.number_format($value,0);
              $isCold   = (int)($b['nColdChain'] ?? 0) === 1;
            ?>
              <tr class="row-exp">
                <td>
                  <div class="dnm">
                    <?= htmlspecialchars($b['vBrandName'] ?? $b['vGenericName'] ?? '—') ?>
                    <span class="flag flag-narc">Narcotic</span>
                    <?php if ($isCold): ?>
                      <span class="flag flag-cold">Cold Chain</span>
                    <?php endif; ?>
                  </div>
                  <div class="dgen">
                    <?= htmlspecialchars($b['vGenericName'] ?? '') ?>
                    <?php if (!empty($b['vDosageForm'])): ?>
                      · <?= htmlspecialchars($b['vDosageForm']) ?>
                    <?php endif; ?>
                  </div>
                </td>
                <td><span class="bno"><?= htmlspecialchars($b['vBatchNo'] ?? '—') ?></span></td>
                <td style="font-size:11px;color:var(--err);font-weight:700;white-space:nowrap">
                  <?= !empty($b['dExpiryDate']) ? date('d M Y', strtotime($b['dExpiryDate'])) : '—' ?>
                </td>
                <td style="text-align:center">
                  <span class="days exp">
                    <?= ExpiryActionModel::daysLabel($daysLeft) ?>
                  </span>
                </td>
                <td style="text-align:center;font-family:monospace;font-weight:700">
                  <?= number_format($qty, 2) ?>
                </td>
                <td style="text-align:right;font-family:monospace;
                           font-weight:700;color:var(--err)">
                  <?= $valueStr ?>
                </td>
                <td style="font-size:11px;color:var(--tx3)">
                  <?= htmlspecialchars($b['vLocation'] ?? '—') ?>
                </td>
                <?php if ($canDispose): ?>
                <td>
                  <button class="btn btn-xs js-dispose-btn"
                          data-id="<?= (int)$b['nId'] ?>"
                          style="background:var(--err);color:#fff;
                                 border-color:var(--err);font-size:10px">
                    🔒 Dispose
                  </button>
                </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>

    <!-- Non-narcotic batches -->
    <div class="mcard">
      <div class="mchd">
        <span class="mcttl">🗑 Expired Stock — Needs Disposal</span>
        <span class="mccnt">
          <?= count($nonNarcoticBatches) ?> batch<?= count($nonNarcoticBatches)!==1?'es':'' ?>
        </span>
        <?php if ($canDispose && !empty($nonNarcoticBatches)): ?>
          <span class="mcsp"></span>
          <button class="btn btns btn-xs" id="js-select-all"
                  style="font-size:10px;margin-right:4px">
            ☑ Select All
          </button>
          <button class="btn btnp btn-xs" id="js-bulk-dispose"
                  style="display:none;font-size:10px">
            🗑 Dispose Selected
          </button>
        <?php endif; ?>
      </div>

      <?php if (empty($nonNarcoticBatches)): ?>
        <div class="empty-state" style="padding:32px">
          <div class="empty-state-ico">✅</div>
          <div class="empty-state-ttl">No expired stock found</div>
          <div class="empty-state-sub">
            All batches are within expiry
            <?= $search ? 'matching "'.htmlspecialchars($search).'"' : '' ?>
          </div>
        </div>
      <?php else: ?>
      <div style="overflow-x:auto">
        <table class="btbl">
          <thead><tr>
            <?php if ($canDispose): ?>
              <th style="width:32px">
                <input type="checkbox" id="js-chk-all"
                       style="cursor:pointer">
              </th>
            <?php endif; ?>
            <th>Drug</th><th>Batch No</th><th>Expiry Date</th>
            <th style="text-align:center">Expired</th>
            <th style="text-align:center">Qty Available</th>
            <th style="text-align:right">Write-off Value</th>
            <th>Location</th>
            <?php if ($canDispose): ?><th></th><?php endif; ?>
          </tr></thead>
          <tbody id="js-es-tbody">
            <?php foreach ($nonNarcoticBatches as $b):
              $daysLeft = (int)   ($b['nDaysLeft']     ?? 0);
              $qty      = (float) ($b['nQtyAvailable'] ?? 0);
              $rate     = (float) ($b['nPurchaseRate'] ?? 0);
              $value    = (float) ($b['nStockValue']   ?? $qty * $rate);
              $valueStr = $value >= 100000
                  ? '₹'.number_format($value/100000,1).'L'
                  : '₹'.number_format($value,0);
              $isCold   = (int)($b['nColdChain'] ?? 0) === 1;
            ?>
              <tr class="row-exp" data-id="<?= (int)$b['nId'] ?>">
                <?php if ($canDispose): ?>
                <td>
                  <input type="checkbox" class="js-row-chk"
                         data-id="<?= (int)$b['nId'] ?>"
                         style="cursor:pointer">
                </td>
                <?php endif; ?>
                <td>
                  <div class="dnm">
                    <?= htmlspecialchars($b['vBrandName'] ?? $b['vGenericName'] ?? '—') ?>
                    <?php if ($isCold): ?>
                      <span class="flag flag-cold">Cold Chain</span>
                    <?php endif; ?>
                  </div>
                  <div class="dgen">
                    <?= htmlspecialchars($b['vGenericName'] ?? '') ?>
                    <?php if (!empty($b['vDosageForm'])): ?>
                      · <?= htmlspecialchars($b['vDosageForm']) ?>
                    <?php endif; ?>
                  </div>
                </td>
                <td><span class="bno"><?= htmlspecialchars($b['vBatchNo'] ?? '—') ?></span></td>
                <td style="font-size:11px;color:var(--err);font-weight:700;white-space:nowrap">
                  <?= !empty($b['dExpiryDate']) ? date('d M Y', strtotime($b['dExpiryDate'])) : '—' ?>
                </td>
                <td style="text-align:center">
                  <span class="days exp">
                    <?= ExpiryActionModel::daysLabel($daysLeft) ?>
                  </span>
                </td>
                <td style="text-align:center;font-family:monospace;font-weight:700">
                  <?= number_format($qty, 2) ?>
                </td>
                <td style="text-align:right;font-family:monospace;
                           font-weight:700;color:var(--err)">
                  <?= $valueStr ?>
                </td>
                <td style="font-size:11px;color:var(--tx3)">
                  <?= htmlspecialchars($b['vLocation'] ?? '—') ?>
                </td>
                <?php if ($canDispose): ?>
                <td>
                  <button class="btn btn-xs js-dispose-btn"
                          data-id="<?= (int)$b['nId'] ?>"
                          style="background:var(--err);color:#fff;
                                 border-color:var(--err);font-size:10px">
                    🗑 Dispose
                  </button>
                </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php
        $totalVal = array_sum(array_map(fn($b) =>
            (float)($b['nStockValue'] ?? (float)$b['nQtyAvailable'] * (float)$b['nPurchaseRate']),
            $nonNarcoticBatches
        ));
        $totalStr = $totalVal >= 100000
            ? '₹'.number_format($totalVal/100000,1).'L'
            : '₹'.number_format($totalVal,0);
      ?>
      <div class="tfoot">
        <span>
          <?= count($nonNarcoticBatches) ?> batch<?= count($nonNarcoticBatches)!==1?'es':'' ?>
          &nbsp;·&nbsp;
          Total write-off value:
          <strong style="color:var(--err)"><?= $totalStr ?></strong>
        </span>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Right panel -->
  <div class="rp">
    <div class="mcard">
      <div class="rphd active js-rp-toggle" data-target="rpbd-es-qa">
        <span style="font-size:14px">⚡</span>
        <span class="rpttl">Actions</span>
        <span class="chev open">▾</span>
      </div>
      <div class="rpbd open" id="rpbd-es-qa">
        <a href="<?= BASE_URL ?>/expiry/action-log" class="inv-qb"
           style="text-decoration:none">
          <div class="inv-qbi">📜</div>
          <div>
            <div class="inv-qbl">Action Log</div>
            <div class="inv-qbs">Full disposal history for audit</div>
          </div>
        </a>
        <a href="<?= BASE_URL ?>/expiry/near-expiry" class="inv-qb"
           style="text-decoration:none">
          <div class="inv-qbi">📋</div>
          <div>
            <div class="inv-qbl">Near-Expiry Report</div>
            <div class="inv-qbs">Plan ahead — 30/60/90 day view</div>
          </div>
        </a>
      </div>
    </div>

    <div class="mcard" style="background:var(--errb);border-color:var(--err)">
      <div style="padding:12px 13px;font-size:11px;color:var(--err);line-height:1.7">
        <div style="font-weight:700;margin-bottom:4px">⚠️ Disposal Rules</div>
        Expired batches are <strong>hard-blocked from sale</strong>
        regardless of role.<br><br>
        <strong>Narcotic batches</strong> require pharmacyAdmin approval
        before the write-off is finalised.<br><br>
        <strong>Cold-chain batches</strong> require a temperature log
        note before disposal is accepted.
      </div>
    </div>
  </div>
</div>

<!-- Disposal modal -->
<div id="js-dispose-modal"
     style="display:none;position:fixed;inset:0;z-index:900;
            background:rgba(0,0,0,.45);overflow-y:auto">
  <div style="max-width:560px;margin:40px auto;background:var(--sur);
              border-radius:12px;box-shadow:0 8px 40px rgba(0,0,0,.25);
              overflow:hidden">
    <div class="mchd" style="padding:14px 16px;
                              display:flex;align-items:center;gap:8px">
      <span class="mcttl" id="js-modal-title">Disposal Action</span>
      <span class="mcsp"></span>
      <button id="js-modal-close"
              style="background:none;border:none;font-size:18px;
                     cursor:pointer;color:var(--tx3)">✕</button>
    </div>
    <div id="js-modal-body" style="padding:14px 16px 20px"></div>
  </div>
</div>

<style>
.dnm       { font-weight:600; color:var(--tx); font-size:12px; }
.dgen      { font-size:10px; color:var(--tx3); }
.days      { font-family:monospace; font-size:11px; font-weight:700; }
.days.exp  { color:var(--err); }
.flag      { font-size:9px; font-weight:700; padding:1px 5px;
             border-radius:5px; border:1px solid; margin-left:3px; }
.flag-narc { background:var(--errb); color:var(--err); border-color:#F5C6C7; }
.flag-cold { background:var(--infb); color:var(--inf); border-color:#C4DCEF; }
.rpbd      { display:none; padding:8px 10px; }
.rpbd.open { display:block; }
.btbl tbody tr.row-exp          { background:#fff5f5; }
.btbl tbody tr.row-exp:hover td { background:#fdeaea; }
</style>

<script>
(function () {
  'use strict';

  // ── Client-side search ────────────────────────────────────────────────────
  var searchInput = document.getElementById('js-es-search');
  if (searchInput) {
    searchInput.addEventListener('input', function () {
      var val = this.value.toLowerCase().trim();
      ['js-es-tbody', 'js-narc-tbody'].forEach(function (id) {
        var tbody = document.getElementById(id);
        if (!tbody) return;
        tbody.querySelectorAll('tr').forEach(function (tr) {
          tr.style.display =
            (!val || tr.textContent.toLowerCase().includes(val)) ? '' : 'none';
        });
      });
    });
  }

  // ── Select all / bulk dispose ─────────────────────────────────────────────
  var chkAll    = document.getElementById('js-chk-all');
  var bulkBtn   = document.getElementById('js-bulk-dispose');
  var selectAll = document.getElementById('js-select-all');

  function updateBulkBtn() {
    var checked = document.querySelectorAll('.js-row-chk:checked').length;
    if (bulkBtn) bulkBtn.style.display = checked > 0 ? '' : 'none';
    if (bulkBtn) bulkBtn.textContent   = '🗑 Dispose Selected (' + checked + ')';
  }

  if (chkAll) {
    chkAll.addEventListener('change', function () {
      document.querySelectorAll('.js-row-chk').forEach(function (c) {
        c.checked = chkAll.checked;
      });
      updateBulkBtn();
    });
  }

  document.addEventListener('change', function (e) {
    if (e.target.classList.contains('js-row-chk')) updateBulkBtn();
  });

  if (selectAll) {
    selectAll.addEventListener('click', function () {
      var allChecked =
        document.querySelectorAll('.js-row-chk').length ===
        document.querySelectorAll('.js-row-chk:checked').length;
      document.querySelectorAll('.js-row-chk').forEach(function (c) {
        c.checked = !allChecked;
      });
      if (chkAll) chkAll.checked = !allChecked;
      updateBulkBtn();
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

  // ── Disposal modal ────────────────────────────────────────────────────────
  var modal      = document.getElementById('js-dispose-modal');
  var modalTitle = document.getElementById('js-modal-title');
  var modalBody  = document.getElementById('js-modal-body');

  document.getElementById('js-modal-close').addEventListener('click', function () {
    modal.style.display = 'none';
  });
  modal.addEventListener('click', function (e) {
    if (e.target === modal) modal.style.display = 'none';
  });

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c];
    });
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.js-dispose-btn');
    if (!btn) return;
    openDisposeModal(btn.dataset.id);
  });

  function openDisposeModal(batchId) {
    modalTitle.textContent = 'Loading…';
    modalBody.innerHTML    =
      '<div style="padding:20px;text-align:center;color:var(--tx3)">Loading…</div>';
    modal.style.display    = '';

    fetch(BASE_URL + '/expiry/batch-detail?nBatchId=' + encodeURIComponent(batchId), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (!res.success) {
        modalBody.innerHTML =
          '<div style="padding:20px;color:var(--err)">Could not load batch.</div>';
        return;
      }
      renderModal(res.batch);
    })
    .catch(function () {
      modalBody.innerHTML =
        '<div style="padding:20px;color:var(--err)">Network error.</div>';
    });
  }

  function renderModal(b) {
    modalTitle.textContent = 'Dispose — ' + (b.vBrandName || b.vGenericName);
    var isNarc = parseInt(b.nIsNarcotic, 10) === 1;
    var isCold = parseInt(b.nColdChain,  10) === 1;

    var narcNote = isNarc
      ? '<div style="font-size:11px;color:var(--err);margin-top:6px;padding:6px 8px;'
      + 'background:var(--errb);border-radius:6px">'
      + '⚠ Narcotic — disposal will require pharmacyAdmin approval.</div>' : '';
    var coldNote = isCold
      ? '<div style="font-size:11px;color:var(--inf);margin-top:6px;padding:6px 8px;'
      + 'background:var(--infb);border-radius:6px">'
      + '🌡 Cold-chain — temperature log note is mandatory.</div>' : '';

    modalBody.innerHTML =
      '<div class="frow3" style="margin-bottom:12px">'
      + '<div><div class="dt-lbl">Drug</div>'
      + '<div class="dt-val" style="font-weight:600">'
      + esc(b.vBrandName || b.vGenericName) + '</div>'
      + '<div style="font-size:10px;color:var(--tx3)">'
      + esc(b.vGenericName) + '</div></div>'
      + '<div><div class="dt-lbl">Batch No</div>'
      + '<div class="dt-val"><span class="bno">' + esc(b.vBatchNo) + '</span></div></div>'
      + '<div><div class="dt-lbl">Expiry Date</div>'
      + '<div class="dt-val" style="color:var(--err);font-weight:700">'
      + esc(b.dExpiryDate) + '</div></div>'
      + '</div>'
      + '<div class="frow3" style="margin-bottom:10px">'
      + '<div><div class="dt-lbl">Qty Available</div>'
      + '<div class="dt-val" style="font-weight:700">'
      + esc(b.nQtyAvailable) + '</div></div>'
      + '<div><div class="dt-lbl">Write-off Value</div>'
      + '<div class="dt-val" style="color:var(--err);font-weight:700">'
      + '₹' + esc(b.nStockValue) + '</div></div>'
      + '<div><div class="dt-lbl">Location</div>'
      + '<div class="dt-val">' + esc(b.vLocation || '—') + '</div></div>'
      + '</div>'
      + narcNote + coldNote
      + '<form id="js-dispose-form" style="margin-top:12px">'
      + '<input type="hidden" name="nBatchId" value="' + esc(b.nId) + '">'
      + '<input type="hidden" name="nDrugId"  value="' + esc(b.nDrugId) + '">'
      + '<input type="hidden" name="csrf_token" value="'
      + esc(typeof CSRF_TOKEN !== 'undefined' ? CSRF_TOKEN : '') + '">'
      + '<div style="margin-bottom:10px">'
      + '<label class="fl">Action Type <span class="req">*</span></label>'
      + '<div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:5px">'
      + '<label style="display:flex;align-items:center;gap:5px;font-size:12px;cursor:pointer">'
      + '<input type="radio" name="vActionType" value="write_off" required> Write Off</label>'
      + '<label style="display:flex;align-items:center;gap:5px;font-size:12px;cursor:pointer">'
      + '<input type="radio" name="vActionType" value="supplier_return"> Return to Supplier</label>'
      + '<label style="display:flex;align-items:center;gap:5px;font-size:12px;cursor:pointer">'
      + '<input type="radio" name="vActionType" value="quarantine"> Quarantine</label>'
      + '</div></div>'
      + '<div style="margin-bottom:10px">'
      + '<label class="fl">Qty to Dispose <span class="req">*</span></label>'
      + '<input type="number" name="nQtyActioned" class="fi" step="0.01" min="0.01"'
      + ' max="' + esc(b.nQtyAvailable) + '"'
      + ' placeholder="Max: ' + esc(b.nQtyAvailable) + '" required></div>'
      + '<div style="margin-bottom:10px" id="js-method-row">'
      + '<label class="fl">Disposal Method <span class="req">*</span></label>'
      + '<select name="vDisposalMethod" class="fi">'
      + '<option value="">— Select —</option>'
      + '<option>Returned to Supplier</option>'
      + '<option>Incinerated</option>'
      + '<option>Written Off — Damage</option>'
      + '<option>Written Off — Expired</option>'
      + '<option>Other</option>'
      + '</select></div>'
      + '<div style="margin-bottom:14px">'
      + '<label class="fl">Notes'
      + (isCold ? ' <span class="req">* (Cold-chain mandatory)</span>' : '')
      + '</label>'
      + '<textarea name="vNotes" class="fi" rows="2"'
      + ' placeholder="Disposal reason, temperature log, reference…"></textarea></div>'
      + '<div style="display:flex;gap:8px">'
      + '<button type="submit" class="btn btnp btn-full"'
      + ' style="background:var(--err);border-color:var(--err)">Confirm Disposal</button>'
      + '<button type="button" class="btn btns"'
      + ' onclick="document.getElementById(\'js-dispose-modal\')'
      + '.style.display=\'none\'">Cancel</button>'
      + '</div></form>';

    document.querySelectorAll('[name="vActionType"]').forEach(function (r) {
      r.addEventListener('change', function () {
        var row = document.getElementById('js-method-row');
        if (row) row.style.display = this.value === 'write_off' ? '' : 'none';
      });
    });

    document.getElementById('js-dispose-form').addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = this.querySelector('[type="submit"]');
      btn.disabled    = true;
      btn.textContent = 'Processing…';

      fetch(BASE_URL + '/expiry/action', {
        method:  'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body:    new URLSearchParams(new FormData(this))
      })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.success) {
          modal.style.display = 'none';
          if (typeof toast === 'function') toast(res.message, 'ok');
          setTimeout(function () { window.location.reload(); }, 1000);
        } else {
          var msg = (res.errors || [res.message || 'Failed.']).join(' ');
          if (typeof toast === 'function') toast(msg, 'err');
          btn.disabled    = false;
          btn.textContent = 'Confirm Disposal';
        }
      })
      .catch(function () {
        if (typeof toast === 'function') toast('Network error.', 'err');
        btn.disabled    = false;
        btn.textContent = 'Confirm Disposal';
      });
    });
  }

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>