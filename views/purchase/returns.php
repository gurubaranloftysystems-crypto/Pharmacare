<?php
// Views/purchase/returns.php — PM-03 Purchase Returns list
declare(strict_types=1);

$title  = 'Purchase Returns — PM-03';
$module = 'purchase-returns';
ob_start();

$returns   = $returns   ?? [];
$total     = (int)($total   ?? 0);
$page      = (int)($page    ?? 1);
$perPage   = (int)($perPage ?? 25);
$canReturn = $canReturn ?? false;
$status    = $_GET['status'] ?? 'all';

$pendingCount   = (int) ($pendingCount   ?? 0);
$confirmedCount = (int) ($confirmedCount ?? 0);
$totalValue     = (float) ($totalValue   ?? 0.0);

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error']   ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
?>

<div class="pg-hd ani" style="margin-bottom:6px">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>/dashboard">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/purchase">Purchase Management</a>
      <span class="sep">›</span>
      <span>Returns</span>
    </div>
    <div class="pg-title">↩️ Purchase Returns <span class="pg-tag">PM-03</span></div>
  </div>
</div>

<?php if ($flashSuccess): ?>
  <div class="alert-ok ani"><?= htmlspecialchars($flashSuccess, ENT_QUOTES) ?></div>
<?php endif; ?>
<?php if ($flashError): ?>
  <div class="alert-err ani"><?= htmlspecialchars($flashError, ENT_QUOTES) ?></div>
<?php endif; ?>

<!-- KPI cards -->
<div class="krow ani" style="grid-template-columns:repeat(4,1fr)">
  <div class="kcard <?= $status==='all'?'on':'' ?>" data-filter="all" id="kpi-all" style="cursor:pointer">
    <div class="ktop"><div class="kico ks">↩️</div><div class="ktrend up">all</div></div>
    <div class="kval"><?= $total ?></div><div class="klbl">All Returns</div>
  </div>
  <div class="kcard <?= $status==='pending'?'on':'' ?>" data-filter="pending" id="kpi-pending" style="cursor:pointer">
    <div class="ktop"><div class="kico ka">⏳</div><div class="ktrend dn">pending</div></div>
    <div class="kval"><?= $pendingCount ?></div><div class="klbl">Pending</div>
  </div>
  <div class="kcard <?= $status==='confirmed'?'on':'' ?>" data-filter="confirmed" id="kpi-confirmed" style="cursor:pointer">
    <div class="ktop"><div class="kico kg">✅</div><div class="ktrend up">done</div></div>
    <div class="kval"><?= $confirmedCount ?></div><div class="klbl">Confirmed</div>
  </div>
  <div class="kcard" style="cursor:default">
    <div class="ktop"><div class="kico kb">💰</div><div class="ktrend up">value</div></div>
    <div class="kval" style="font-size:17px">₹<?= number_format($totalValue,0) ?></div><div class="klbl">Return Value</div>
  </div>
</div>

<div class="mgrid ani" style="animation-delay:.06s">

  <div class="mcard">
    <div class="mchd" id="js-ret-hd" style="cursor:pointer;user-select:none">
      <span class="mcttl">↩️ Purchase Returns</span>
      <span class="mccnt"><?= $total ?> return<?= $total!==1?'s':'' ?></span>
      <span class="mcsp"></span>
      <span class="chev open" id="js-ret-chev">▾</span>
    </div>
    <div id="js-ret-body">
      <div class="tbar">
        <div class="ftabs">
          <button type="button" class="pill <?= $status==='all'?'on':'' ?>"
                  onclick="window.location='<?= BASE_URL ?>/purchase/returns'">All
            <span style="font-size:9px;opacity:.7"><?= $total ?></span>
          </button>
          <button type="button" class="pill <?= $status==='pending'?'on':'' ?>"
                  onclick="window.location='<?= BASE_URL ?>/purchase/returns?status=pending'"
                  style="<?= $pendingCount>0?'color:var(--warn)':'' ?>">Pending
            <span style="font-size:9px;background:var(--warnb);color:var(--warn);padding:0 4px;border-radius:4px"><?= $pendingCount ?></span>
          </button>
          <button type="button" class="pill <?= $status==='confirmed'?'on':'' ?>"
                  onclick="window.location='<?= BASE_URL ?>/purchase/returns?status=confirmed'"
                  style="color:var(--ok)">Confirmed
            <span style="font-size:9px;background:var(--okb);color:var(--ok);padding:0 4px;border-radius:4px"><?= $confirmedCount ?></span>
          </button>
        </div>
        <div class="tsrch">🔍<input type="text" id="js-ret-search" placeholder="Return no., supplier…"></div>
      </div>

      <div style="overflow-x:auto">
        <table class="btbl">
          <thead><tr>
            <th>Return No</th><th>Supplier</th><th>GRN Ref</th>
            <th>Return Date</th><th>Reason</th><th>Items</th>
            <th>Total Value</th><th>Status</th>
            <?php if ($canReturn): ?><th></th><?php endif; ?>
          </tr></thead>
          <tbody>
            <?php if (empty($returns)): ?>
              <tr><td colspan="9">
                <div class="empty-state">
                  <div class="empty-state-ico">↩️</div>
                  <div class="empty-state-ttl">No returns found</div>
                  <div class="empty-state-sub">Purchase returns are raised against confirmed GRNs</div>
                </div>
              </td></tr>
            <?php else:
              foreach ($returns as $r):
                $nStatus = (int)$r['nStatus'];
                $stMap   = [1=>['Pending','ip'], 2=>['Confirmed','ci'], 0=>['Cancelled','cx']];
                $st      = $stMap[$nStatus] ?? ['Unknown',''];
                $rowCls  = $nStatus===1 ? 'row-warn' : ($nStatus===2 ? 'row-confirmed' : '');
            ?>
              <tr class="<?= $rowCls ?>">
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
                <td style="font-size:11px"><?= date('d M Y', strtotime($r['dReturnDate'])) ?></td>
                <td style="font-size:11px;max-width:160px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                  <?= htmlspecialchars($r['vReason']) ?>
                </td>
                <td style="text-align:center"><?= (int)($r['nItemCount']??0) ?></td>
                <td><span style="font-family:monospace;font-weight:700;color:var(--warn)">
                  ₹<?= number_format((float)$r['nTotalAmt'],0) ?>
                </span></td>
                <td><span class="ast <?= $st[1] ?>"><?= $st[0] ?></span></td>
                <?php if ($canReturn): ?>
                <td>
                  <?php if ($nStatus === 1): ?>
                    <div style="display:flex;gap:4px">
                      <button class="btn btnp btn-xs js-confirm-ret"
                              data-id="<?= (int)$r['nId'] ?>"
                              data-no="<?= htmlspecialchars($r['vReturnNo'], ENT_QUOTES) ?>">
                        Confirm
                      </button>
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

      <?php if ($total > $perPage): ?>
      <div class="tfoot">
        <?php $ps=max(1,($page-1)*$perPage+1); $pe=min($page*$perPage,$total); ?>
        <span>Showing <?= $ps ?>–<?= $pe ?> of <?= $total ?> returns</span>
        <div class="pgn">
          <?php
            $tp=$total; $base=BASE_URL.'/purchase/returns?status='.urlencode($status).'&page=';
            if ($page>1): ?><a class="pgb" href="<?= $base.($page-1) ?>">‹</a><?php endif;
            for ($pg=max(1,$page-2);$pg<=min($tp,$page+2);$pg++): ?>
              <a class="pgb <?= $pg===$page?'on':'' ?>" href="<?= $base.$pg ?>"><?= $pg ?></a>
            <?php endfor;
            if ($page<$tp): ?><a class="pgb" href="<?= $base.($page+1) ?>">›</a><?php endif; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <!-- Right panel -->
  <div class="rp">
    <div class="mcard">
      <div class="rphd active js-collapse" data-target="rpbd-qa">
        <span style="font-size:14px">⚡</span>
        <span class="rpttl">Actions</span>
        <span class="chev open">▾</span>
      </div>
      <div class="rpbd open" id="rpbd-qa">
        <button class="inv-qb" onclick="toast && toast('↩️ Select a confirmed GRN to create return', 'ok')">
          <div class="inv-qbi">↩️</div>
          <div><div class="inv-qbl">New Purchase Return</div><div class="inv-qbs">Must link to a confirmed GRN</div></div>
        </button>
        <button class="inv-qb" onclick="toast && toast('📤 Export — coming soon', 'ok')">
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
          • Increments nQtyReturned in tbl_batches<br>
          • Inserts tbl_stock_ledger (vMovementType='return')<br>
          • Sets nStatus = 2 — all in one transaction
        </div>
      </div>
    </div>
  </div>

</div>

<!-- Return detail modal -->
<div id="js-ret-modal" style="display:none;position:fixed;inset:0;z-index:900;background:rgba(0,0,0,.45);overflow-y:auto">
  <div style="max-width:680px;margin:40px auto;background:var(--sur);border-radius:12px;box-shadow:0 8px 40px rgba(0,0,0,.25);overflow:hidden">
    <div class="mchd" style="padding:14px 16px;display:flex;align-items:center;gap:8px">
      <span class="mcttl" id="js-modal-title">Return Details</span>
      <span class="mcsp"></span>
      <button id="js-modal-close" style="background:none;border:none;font-size:18px;cursor:pointer;color:var(--tx3)">✕</button>
    </div>
    <div id="js-modal-body" style="padding:14px 16px 20px"></div>
  </div>
</div>

<script>
(function () {
  'use strict';

  // ── Collapse header ───────────────────────────────────────────────────────
  var retHd   = document.getElementById('js-ret-hd');
  var retBody = document.getElementById('js-ret-body');
  var retChev = document.getElementById('js-ret-chev');
  if (retHd) {
    retHd.addEventListener('click', function (e) {
      if (e.target.closest('button,a')) return;
      var hidden = retBody.style.display === 'none';
      retBody.style.display = hidden ? '' : 'none';
      if (retChev) retChev.classList.toggle('open', hidden);
    });
  }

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

  // ── Search filter ─────────────────────────────────────────────────────────
  var searchInput = document.getElementById('js-ret-search');
  var activeFilter = '<?= $status ?>';

  function applyFilter() {
    var val = searchInput ? searchInput.value.toLowerCase().trim() : '';
    document.querySelectorAll('#js-ret-body tbody tr').forEach(function (tr) {
      var matchSearch = !val || tr.textContent.toLowerCase().includes(val);
      var matchFilter = true;
      if (activeFilter === 'pending')   matchFilter = tr.classList.contains('row-warn');
      if (activeFilter === 'confirmed') matchFilter = tr.classList.contains('row-confirmed');
      tr.style.display = (matchSearch && matchFilter) ? '' : 'none';
    });
  }

  if (searchInput) {
    searchInput.addEventListener('input', applyFilter);
  }

  // ── KPI card filter (no page reload) ─────────────────────────────────────
  document.querySelectorAll('.kcard[data-filter]').forEach(function (card) {
    card.addEventListener('click', function () {
      activeFilter = this.dataset.filter;

      // Update active highlight on cards
      document.querySelectorAll('.kcard[data-filter]').forEach(function (c) {
        c.classList.toggle('on', c.dataset.filter === activeFilter);
      });

      // Sync the pill tabs too
      document.querySelectorAll('.ftabs .pill').forEach(function (pill) {
        pill.classList.toggle('on', pill.textContent.trim().toLowerCase().startsWith(activeFilter));
      });

      // Update URL silently so refresh/back works
      var url = new URL(window.location.href);
      if (activeFilter === 'all') { url.searchParams.delete('status'); }
      else { url.searchParams.set('status', activeFilter); }
      history.pushState({}, '', url.toString());

      applyFilter();
    });
  });

  // ── Detail modal ──────────────────────────────────────────────────────────
  var modal      = document.getElementById('js-ret-modal');
  var modalTitle = document.getElementById('js-modal-title');
  var modalBody  = document.getElementById('js-modal-body');
  var modalClose = document.getElementById('js-modal-close');

  function openModal(id) {
    modalBody.innerHTML = '<div style="padding:20px;text-align:center;color:var(--tx3)">Loading…</div>';
    modal.style.display = '';

    fetch(BASE_URL + '/purchase/return/' + id + '/detail', {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (!res.success) {
        modalBody.innerHTML = '<div style="padding:20px;color:var(--err)">Could not load return details.</div>';
        return;
      }
      renderModal(res.return);
    })
    .catch(function () {
      modalBody.innerHTML = '<div style="padding:20px;color:var(--err)">Network error.</div>';
    });
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c];
    });
  }

  var ST_MAP = { 1: ['Pending','ip'], 2: ['Confirmed','ci'], 0: ['Cancelled','cx'] };

  function renderModal(r) {
    var st  = ST_MAP[parseInt(r.nStatus, 10)] || ['Unknown', ''];
    var items = (r.items || []);

    modalTitle.textContent = 'Return — ' + (r.vReturnNo || '#' + r.nId);

    var rows = items.map(function (it) {
      return '<tr>'
        + '<td><div style="font-weight:600">' + esc(it.vBrandName || it.vGenericName || '') + '</div>'
        + '<div style="font-size:10px;color:var(--tx3)">' + esc(it.vGenericName || '') + '</div></td>'
        + '<td style="text-align:center">' + esc(it.vBatchNo || '—') + '</td>'
        + '<td style="text-align:center">' + (parseFloat(it.nQtyReturned) || 0) + '</td>'
        + '<td style="text-align:right;font-family:monospace">₹' + (parseFloat(it.nPurchaseRate) || 0).toFixed(2) + '</td>'
        + '<td style="text-align:right;font-family:monospace;font-weight:700;color:var(--warn)">₹' + (parseFloat(it.nTotalAmt) || 0).toFixed(2) + '</td>'
        + '</tr>';
    }).join('');

    modalBody.innerHTML =
      '<div class="frow3" style="margin-bottom:12px">'
      + '<div><div class="dt-lbl">Supplier</div><div class="dt-val" style="font-weight:600">' + esc(r.vSupplierName || '—') + '</div></div>'
      + '<div><div class="dt-lbl">GRN Ref</div><div class="dt-val">' + esc(r.vGrnNumber || '—') + '</div></div>'
      + '<div><div class="dt-lbl">Return Date</div><div class="dt-val">' + esc((r.dReturnDate || '').substring(0, 10)) + '</div></div>'
      + '</div>'
      + '<div style="margin-bottom:10px"><div class="dt-lbl">Reason</div>'
      + '<div class="dt-val">' + esc(r.vReason || '—') + '</div></div>'
      + '<div style="margin-bottom:12px"><span class="ast ' + st[1] + '">' + st[0] + '</span>'
      + ' <span style="font-size:11px;color:var(--tx3);margin-left:6px">Total: <strong style="color:var(--warn)">₹' + parseFloat(r.nTotalAmt || 0).toLocaleString('en-IN') + '</strong></span></div>'
      + '<div style="overflow-x:auto"><table class="btbl">'
      + '<thead><tr><th>Drug</th><th style="text-align:center">Batch</th><th style="text-align:center">Qty Returned</th><th style="text-align:right">Rate</th><th style="text-align:right">Amount</th></tr></thead>'
      + '<tbody>' + (rows || '<tr><td colspan="5" style="text-align:center;padding:14px;color:var(--tx3)">No items</td></tr>') + '</tbody>'
      + '</table></div>';
  }

  if (modalClose) modalClose.addEventListener('click', function () { modal.style.display = 'none'; });
  modal.addEventListener('click', function (e) { if (e.target === modal) modal.style.display = 'none'; });

  // ── Confirm / Cancel / View buttons ──────────────────────────────────────
  function ajaxPost(url) {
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
      if (res.success) { toast(res.message, 'ok'); setTimeout(function () { window.location.reload(); }, 1000); }
      else toast(res.message || 'Failed.', 'err');
    })
    .catch(function () { toast('Network error.', 'err'); });
  }

  document.addEventListener('click', function (e) {
    var viewBtn = e.target.closest('.js-view-ret');
    if (viewBtn) { openModal(viewBtn.dataset.id); return; }

    var btn = e.target.closest('.js-confirm-ret');
    if (btn) {
      if (!confirm('Confirm return ' + btn.dataset.no + '?\n\nThis will decrement stock from the batch.')) return;
      ajaxPost(BASE_URL + '/purchase/return/' + btn.dataset.id + '/confirm');
      return;
    }
    var canBtn = e.target.closest('.js-cancel-ret');
    if (canBtn) {
      if (!confirm('Cancel this return?')) return;
      ajaxPost(BASE_URL + '/purchase/return/' + canBtn.dataset.id + '/cancel');
    }
  });

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>