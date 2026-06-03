<?php
// Views/supplier/index.php  —  rebuilt to use global pharmacy.css design system
declare(strict_types=1);

$title  = 'Suppliers — PM-02';
$module = 'supplier';
ob_start();

// ── Safe defaults from SupplierController::index ─────────────────────────
$suppliers     = $suppliers     ?? [];
$total         = (int) ($total         ?? 0);
$page          = (int) ($page          ?? 1);
$perPage       = (int) ($perPage       ?? 25);
$search        = $search        ?? '';
$status        = $status        ?? 'all';
$activeCount   = (int) ($activeCount   ?? 0);
$inactiveCount = (int) ($inactiveCount ?? 0);
$overdueCount  = (int) ($overdueCount  ?? 0);

// ── Pre-compute KPI values from $suppliers ───────────────────────────────
$nowTs          = strtotime('today');
$kpiActive      = $activeCount;
$kpiOverdue     = 0;
$kpiLicWarn     = 0;
$kpiOutstanding = 0.0;
$creditHeadroom = 0.0;

foreach ($suppliers as $s) {
    $kpiOutstanding += (float) ($s['nOutstanding'] ?? 0);
    if (!empty($s['bOverdue'])) $kpiOverdue++;
    if (!empty($s['dLicenceExpiry'])) {
        $diff = (strtotime($s['dLicenceExpiry']) - $nowTs) / 86400;
        if ($diff >= 0 && $diff <= 60) $kpiLicWarn++;
    }
    $cl  = (float) ($s['nCreditLimit'] ?? 0);
    $out = (float) ($s['nOutstanding'] ?? 0);
    if ($cl > 0) $creditHeadroom += max(0, $cl - $out);
}

$globalTotal = $activeCount + $inactiveCount;
?>

<!-- ═══ Page header with Add Supplier button ════════════════════════════ -->
<div class="pg-hd ani" style="margin-bottom:6px">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>/dashboard">Home</a>
      <span class="sep">›</span>
      <span>Suppliers</span>
    </div>
    <div class="pg-title">
      🏭 Suppliers
      <span class="pg-tag">PM-02</span>
    </div>
  </div>
  <a href="<?= BASE_URL ?>/supplier/create" class="btn btnp">+ Add Supplier</a>
</div>

<!-- ═══ KPI CARDS — using global .krow / .kcard ═══════════════════════════ -->
<div class="krow ani">

  <div data-filter="all" class="kcard <?= $status==='all'?'on':'' ?>">
    <div class="ktop">
      <div class="kico ks">🏭</div>
      <div class="ktrend up"><?= $globalTotal ?> total</div>
    </div>
    <div class="kval"><?= number_format($globalTotal) ?></div>
    <div class="klbl">Total Suppliers</div>
  </div>

  <div data-filter="active" class="kcard <?= $status==='active'?'on':'' ?>">
    <div class="ktop">
      <div class="kico kg">✅</div>
      <div class="ktrend up">active</div>
    </div>
    <div class="kval"><?= number_format($kpiActive) ?></div>
    <div class="klbl">Active Suppliers</div>
  </div>

  <div data-filter="overdue" class="kcard <?= $status==='overdue'?'on':'' ?>">
    <div class="ktop">
      <div class="kico ke">⚠️</div>
      <div class="ktrend dn">action needed</div>
    </div>
    <div class="kval"><?= number_format($kpiOverdue) ?></div>
    <div class="klbl">Overdue Payments</div>
  </div>



  <div class="kcard" style="cursor:default">
    <div class="ktop">
      <div class="kico kb">💰</div>
      <div class="ktrend dn">outstanding</div>
    </div>
    <div class="kval" style="font-size:17px">
      ₹<?= $kpiOutstanding >= 100000
            ? number_format($kpiOutstanding/100000, 1).'L'
            : number_format($kpiOutstanding, 0) ?>
    </div>
    <div class="klbl">Total Outstanding</div>
  </div>

</div>

<!-- ═══ VALUE SUMMARY BAR — using global .vbar / .vi ═══════════════════════ -->
<div class="vbar-wrap ani" style="animation-delay:.04s">
  <div class="vbar">
    <div class="vi">
      <div class="vilbl">Total Outstanding</div>
      <div class="vival">₹<?= number_format($kpiOutstanding, 0) ?></div>
      <div class="visub">across all active suppliers</div>
    </div>
    <div class="vi">
      <div class="vilbl">Overdue Amount</div>
      <div class="vival" style="color:var(--err)">₹<?= number_format($kpiOutstanding, 0) ?></div>
      <div class="visub">POs past due date with balance unpaid</div>
    </div>
    <div class="vi">
      <div class="vilbl">Credit Limit Headroom</div>
      <div class="vival" style="color:var(--ok)">₹<?= number_format($creditHeadroom, 0) ?></div>
      <div class="visub">available across all credit-limited suppliers</div>
    </div>
    
  </div>
</div>

<!-- ═══ MAIN GRID — using global .mgrid / .mcard / .rp ═══════════════════ -->
<div class="mgrid ani" style="animation-delay:.08s">

  <!-- ─── LEFT: Supplier Directory (collapsible) ─── -->
  <div class="mcard">

    <div class="mchd" id="js-dir-hd" style="cursor:pointer;user-select:none">
      <span class="mcttl">🏭 Supplier Directory</span>
      <span class="mccnt" id="js-count"><?= number_format($total) ?> supplier<?= $total!==1?'s':'' ?></span>
      <span class="mcsp"></span>
      <span class="chev open" id="js-dir-chev">▾</span>
    </div>

    <div id="js-dir-body">

    <!-- Toolbar: pills + search + add button -->
    <div class="tbar">
      <div class="ftabs">
        <button type="button" data-filter="all"      class="pill <?= $status==='all'?'on':'' ?>">All
          <span class="ast" style="background:var(--sur2);color:var(--tx3);margin-left:3px;padding:0 5px;font-size:9px"><?= $globalTotal ?></span>
        </button>
        <button type="button" data-filter="active"   class="pill <?= $status==='active'?'on':'' ?>">Active
          <span class="ast ci" style="margin-left:3px;padding:0 5px;font-size:9px"><?= $activeCount ?></span>
        </button>
        <button type="button" data-filter="overdue"  class="pill <?= $status==='overdue'?'on':'' ?>">Overdue
          <span class="ast cx" style="margin-left:3px;padding:0 5px;font-size:9px"><?= $kpiOverdue ?></span>
        </button>
        <button type="button" data-filter="inactive" class="pill <?= $status==='inactive'?'on':'' ?>">Inactive
          <span class="ast" style="background:var(--sur2);color:var(--tx3);margin-left:3px;padding:0 5px;font-size:9px"><?= $inactiveCount ?></span>
        </button>
      </div>

      

      <div class="tsrch">
        🔍
        <input type="text" id="js-q" placeholder="Supplier name…"
               value="<?= htmlspecialchars($search, ENT_QUOTES) ?>" autocomplete="off">
      </div>
    </div>

    <!-- Table -->
    <div class="mcbd">
      <?php
        $sortCol = (string) ($_GET['sort'] ?? '');
        $sortDir = (strtolower($_GET['dir'] ?? 'asc') === 'desc') ? 'desc' : 'asc';

        $sortHead = static function (string $key, string $label, string $extraCls, string $curSort, string $curDir): string {
            $isActive = ($curSort === $key);
            $arrow    = !$isActive ? '↕' : ($curDir === 'desc' ? '↓' : '↑');
            $cls      = 'th-sort' . ($isActive ? ' th-sort-on' : '') . ($extraCls !== '' ? ' ' . $extraCls : '');
            return sprintf(
                '<th class="%s" data-sort="%s" role="button" tabindex="0" aria-sort="%s">'
                . '<span class="th-sort-lbl">%s</span>'
                . '<span class="th-sort-ico" aria-hidden="true">%s</span>'
                . '</th>',
                htmlspecialchars($cls, ENT_QUOTES),
                htmlspecialchars($key, ENT_QUOTES),
                $isActive ? ($curDir === 'desc' ? 'descending' : 'ascending') : 'none',
                htmlspecialchars($label, ENT_QUOTES),
                $arrow
            );
        };
      ?>
      <table class="btbl">
        <thead>
          <tr>
            <?= $sortHead('name',    'Supplier Name', '',          $sortCol, $sortDir) ?>
            <?= $sortHead('contact', 'Contact',       '',          $sortCol, $sortDir) ?>
            <?= $sortHead('phone',   'Phone',         '',          $sortCol, $sortDir) ?>
            <?= $sortHead('gstin',   'GSTIN',         '',          $sortCol, $sortDir) ?>
            <?= $sortHead('licence', 'Drug Licence',  '',          $sortCol, $sortDir) ?>
            <?= $sortHead('credit',  'Credit Days',   'td-center', $sortCol, $sortDir) ?>
            <th>Outstanding</th>
            <?= $sortHead('status',  'Status',        '',          $sortCol, $sortDir) ?>
            <th></th>
          </tr>
        </thead>
        <tbody id="js-tbody">
          <?php if (empty($suppliers)): ?>
            <tr><td colspan="9">
              <div class="empty-state">
                <div class="empty-state-ico">🏭</div>
                <div class="empty-state-ttl">No suppliers found</div>
                <div class="empty-state-sub">
                  <?= ($search || $status !== 'all')
                      ? 'Try adjusting your search or filter'
                      : 'No suppliers yet — click "Add Supplier" to get started' ?>
                </div>
              </div>
            </td></tr>
          <?php else:
            foreach ($suppliers as $s):
                $nId         = (int) $s['nId'];
                $nStatus     = (int) $s['nStatus'];
                $outstanding = (float) ($s['nOutstanding'] ?? 0);
                $isOverdue   = !empty($s['bOverdue']);
                $licWarn     = false;

                // Licence display
                if (!empty($s['dLicenceExpiry'])) {
                    $diff = (int) floor((strtotime($s['dLicenceExpiry']) - $nowTs) / 86400);
                    if ($diff < 0)       { $licCls='ebdg expired'; $licLabel='Expired'; $licWarn=true; }
                    elseif ($diff <= 60) { $licCls='ebdg near';    $licLabel=$diff.'d left'; $licWarn=true; }
                    else                 { $licCls='ebdg ok';      $licLabel=htmlspecialchars($s['dLicenceExpiry']); $licCls = ''; }
                } else {
                    $licCls   = '';
                    $licLabel = htmlspecialchars($s['vDrugLicenceNo'] ?? '—');
                }

                // Row class
                $rowCls = '';
                if ($isOverdue)     $rowCls = 'row-expired';
                elseif ($licWarn)   $rowCls = 'row-expiry';

                // Status badge
                if ($nStatus === 1 && $isOverdue)    { $stCls='cx';  $stLbl='Overdue'; }
                elseif ($nStatus === 1 && $licWarn)  { $stCls='ip';  $stLbl='Lic. Expiring'; }
                elseif ($nStatus === 1)              { $stCls='ci';  $stLbl='Active'; }
                elseif ($nStatus === 2)              { $stCls='cd';  $stLbl='Inactive'; }
                else                                 { $stCls='cx';  $stLbl='Deleted'; }
          ?>
            <tr class="<?= $rowCls ?>" data-href="<?= BASE_URL ?>/supplier/<?= $nId ?>/view">
              <td data-label="Name">
                <a href="<?= BASE_URL ?>/supplier/<?= $nId ?>/view" style="font-weight:600;color:var(--inf);text-decoration:none">
                  <?= htmlspecialchars($s['vSupplierName']) ?>
                </a>
              </td>
              <td data-label="Contact"><?= htmlspecialchars($s['vContactPerson'] ?? '—') ?></td>
              <td data-label="Phone" style="font-family:monospace"><?= htmlspecialchars($s['vPhone']) ?></td>
              <td data-label="GSTIN">
                <?php if (!empty($s['vGstin'])): ?>
                  <span class="bno"><?= htmlspecialchars($s['vGstin']) ?></span>
                <?php else: ?>
                  <span style="color:var(--tx3)">—</span>
                <?php endif; ?>
              </td>
              <td data-label="Drug Licence">
                <?php if ($licCls): ?>
                  <span class="<?= $licCls ?>"><?= $licLabel ?></span>
                <?php else: ?>
                  <?= $licLabel ?>
                <?php endif; ?>
              </td>
              <td data-label="Credit Days" class="td-center"><?= (int) $s['nCreditDays'] ?>d</td>
              <td data-label="Outstanding">
                <?php if ($outstanding > 0): ?>
                  <span style="font-family:monospace;font-weight:700;color:<?= $isOverdue?'var(--err)':'var(--ok)' ?>">
                    ₹<?= number_format($outstanding, 0) ?>
                  </span>
                  <?php if ($isOverdue): ?>
                    <span style="font-size:9px;color:var(--err);margin-left:4px">overdue</span>
                  <?php endif; ?>
                <?php else: ?>
                  <span style="color:var(--tx3)">—</span>
                <?php endif; ?>
              </td>
              <td data-label="Status"><span class="ast <?= $stCls ?>"><?= $stLbl ?></span></td>
              <td data-label="Actions">
                <div style="display:flex;gap:4px;align-items:center;flex-wrap:nowrap">
                  <a href="<?= BASE_URL ?>/supplier/<?= $nId ?>/view" class="btn btns btn-xs" title="View">👁</a>
                  <?php if ($nStatus === 1): ?>
                    <button class="js-deactivate btn btns btn-xs" data-id="<?= $nId ?>" data-name="<?= htmlspecialchars($s['vSupplierName'], ENT_QUOTES) ?>" title="Deactivate" style="color:var(--warn)">⊖</button>
                  <?php elseif ($nStatus === 2): ?>
                    <button class="js-reactivate btn btns btn-xs" data-id="<?= $nId ?>" data-name="<?= htmlspecialchars($s['vSupplierName'], ENT_QUOTES) ?>" title="Reactivate" style="color:var(--ok);background:var(--okb);border-color:var(--ok)">✓</button>
                  <?php endif; ?>
                  <button class="js-delete btn btns btn-xs" data-id="<?= $nId ?>" data-name="<?= htmlspecialchars($s['vSupplierName'], ENT_QUOTES) ?>" title="Delete" style="color:var(--err)">🗑</button>
                </div>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Pagination footer -->
    <?php
      $ps = $total ? max(1, ($page - 1) * $perPage + 1) : 0;
      $pe = min($page * $perPage, $total);
    ?>
    <div class="tfoot">
      <span id="js-rowcount">
        <?= $total > 0
          ? 'Showing ' . $ps . '–' . $pe . ' of ' . number_format($total) . ' supplier' . ($total!==1?'s':'')
          : 'No suppliers found' ?>
      </span>
      <div class="pgn">
        <?php if ($total > $perPage):
          $tp   = (int) ceil($total / $perPage);
          $base = BASE_URL . '/supplier?q=' . urlencode($search) . '&status=' . urlencode($status) . '&page=';
        ?>
          <?php if ($page > 1): ?>
            <a class="pgb" href="<?= $base . ($page-1) ?>">‹</a>
          <?php endif; ?>
          <?php for ($pg = max(1,$page-2); $pg <= min($tp,$page+2); $pg++): ?>
            <a class="pgb <?= $pg===$page?'on':'' ?>" href="<?= $base.$pg ?>"><?= $pg ?></a>
          <?php endfor; ?>
          <?php if ($page < $tp): ?>
            <a class="pgb" href="<?= $base . ($page+1) ?>">›</a>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    </div><!-- /#js-dir-body -->

  </div><!-- /.mcard -->

  <!-- ─── RIGHT: Panel — using global .rp / .inv-qb / .aitem ─── -->
  <div class="rp">

    <!-- Quick Actions -->
    <div class="mcard">
      <div class="rphd active js-collapse" data-target="rpbd-qa">
        <span style="font-size:14px">⚡</span>
        <span class="rpttl">Quick Actions</span>
        <span class="chev open">▾</span>
      </div>
      <div class="rpbd open" id="rpbd-qa">
        <a href="<?= BASE_URL ?>/supplier/create" class="inv-qb" style="text-decoration:none">
          <div class="inv-qbi">➕</div>
          <div><div class="inv-qbl">Add Supplier</div><div class="inv-qbs">New vendor profile</div></div>
        </a>
        <button class="inv-qb" onclick="alert('PM-03 not yet built')">
          <div class="inv-qbi">📧</div>
          <div><div class="inv-qbl">Send PO by Email</div><div class="inv-qbs">Email PO to supplier</div></div>
        </button>
        <button class="inv-qb" onclick="alert('Export coming soon')">
          <div class="inv-qbi">📤</div>
          <div><div class="inv-qbl">Export List</div><div class="inv-qbs">CSV / PDF</div></div>
        </button>
        <button class="inv-qb" onclick="alert('Licence report coming soon')">
          <div class="inv-qbi">📋</div>
          <div><div class="inv-qbl">Licence Report</div><div class="inv-qbs"><?= $kpiLicWarn ?> expiring soon</div></div>
        </button>
        <button class="inv-qb" onclick="alert('PM-03 not yet built')">
          <div class="inv-qbi">💳</div>
          <div><div class="inv-qbl">Record Payment</div><div class="inv-qbs">Clear outstanding</div></div>
        </button>
      </div>
    </div>

    <!-- Alerts -->
    <div class="mcard">
      <div class="rphd active js-collapse" data-target="rpbd-alerts">
        <span style="font-size:14px">🔔</span>
        <span class="rpttl">Alerts</span>
        <span class="rpbdg" style="background:var(--errb);color:var(--err)">
          <?= $kpiOverdue + $kpiLicWarn ?>
        </span>
        <span class="chev open">▾</span>
      </div>
      <div class="rpbd open" id="rpbd-alerts">
        <?php
          $alertCount = 0;
          foreach ($suppliers as $s):
              if ($alertCount >= 5) break;
              $isOverdue = !empty($s['bOverdue']);
              $licWarn = false; $diff = null;
              if (!empty($s['dLicenceExpiry'])) {
                  $diff = (int) floor((strtotime($s['dLicenceExpiry']) - $nowTs) / 86400);
                  if ($diff >= 0 && $diff <= 60) $licWarn = true;
              }
              if (!$isOverdue && !$licWarn) continue;
              $alertCount++;
        ?>
          <div class="aitem">
            <?php if ($isOverdue): ?>
              <div class="aico err">⚠️</div>
              <div>
                <div class="anm"><?= htmlspecialchars($s['vSupplierName']) ?></div>
                <div class="amt">Overdue ₹<?= number_format((float)($s['nOutstanding'] ?? 0), 0) ?></div>
              </div>
            <?php else: ?>
              <div class="aico warn">📋</div>
              <div>
                <div class="anm"><?= htmlspecialchars($s['vSupplierName']) ?></div>
                <div class="amt">Drug licence: <?= $diff ?>d left</div>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>

        <?php if ($alertCount === 0): ?>
          <div style="font-size:11px;color:var(--tx3);padding:8px 0;text-align:center">
            ✅ No alerts — all suppliers in good standing
          </div>
        <?php endif; ?>
      </div>
    </div>

  </div><!-- /.rp -->

</div><!-- /.mgrid -->

<!-- ── Confirm modal (using global .ov / .pan / .panhd / .panft) ──────── -->
<div id="confirm-ov" class="ov" style="display:flex;align-items:center;justify-content:center;background:rgba(24,36,58,.45);opacity:0;pointer-events:none">
  <div style="background:var(--sur);border-radius:13px;width:380px;max-width:95vw;overflow:hidden;transform:none;position:relative">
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
  // ── Collapsible sections ───────────────────────────────────────────────
  // Right panel uses .rpbd.open class (per global pharmacy.css).
  // Supplier Directory uses inline display toggle.

  // Supplier Directory header (uses display toggle)
  var dirHd   = document.getElementById('js-dir-hd');
  var dirBody = document.getElementById('js-dir-body');
  var dirChev = document.getElementById('js-dir-chev');
  if (dirHd && dirBody) {
    dirHd.addEventListener('click', function () {
      var hidden = dirBody.style.display === 'none';
      dirBody.style.display = hidden ? '' : 'none';
      if (dirChev) dirChev.classList.toggle('open', hidden);
      dirHd.classList.toggle('active', hidden);
    });
  }

  // Right panel headers (Quick Actions, Alerts) — toggle .open class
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
  var qInput      = document.getElementById('js-q');
  var tbody       = document.getElementById('js-tbody');
  var countEl     = document.getElementById('js-count');
  var rowCountEl  = document.getElementById('js-rowcount');
  var debT;
  var lastReq     = 0;
  var curStatus   = <?= json_encode($status) ?>;
  var curQuery    = <?= json_encode($search) ?>;

  // ── AJAX search with debounce ─────────────────────────────────────────
  if (qInput && tbody) {
    qInput.addEventListener('input', function () {
      clearTimeout(debT);
      curQuery = this.value.trim();
      debT = setTimeout(function () { runFilter(curQuery, curStatus); }, 350);
    });
  }
  // ── Column header sort ────────────────────────────────────────────────
  var curSort = '<?= $sortCol ?>';
  var curDir  = '<?= $sortDir ?>';

  function updateSortIndicators() {
    document.querySelectorAll('th.th-sort').forEach(function (th) {
      var key  = th.getAttribute('data-sort');
      var ico  = th.querySelector('.th-sort-ico');
      var isOn = (key === curSort);
      th.classList.toggle('th-sort-on', isOn);
      if (!isOn) {
        ico.textContent = '↕';
        th.setAttribute('aria-sort', 'none');
      } else {
        ico.textContent = (curDir === 'desc') ? '↓' : '↑';
        th.setAttribute('aria-sort', (curDir === 'desc') ? 'descending' : 'ascending');
      }
    });
  }

  function handleSortClick(th) {
    var key = th.getAttribute('data-sort');
    if (!key) return;
    if (curSort === key) {
      curDir = (curDir === 'asc') ? 'desc' : 'asc';
    } else {
      curSort = key;
      curDir  = 'asc';
    }
    updateSortIndicators();
    runFilter(curQuery, curStatus);
  }

  document.querySelectorAll('th.th-sort').forEach(function (th) {
    th.addEventListener('click', function () { handleSortClick(th); });
    th.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        handleSortClick(th);
      }
    });
  });
  // ── Filter pills + KPI cards → AJAX, no navigation ────────────────────
  document.querySelectorAll('[data-filter]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      e.preventDefault();
      var f = this.dataset.filter;
      if (!f) return;
      curStatus = f;

      document.querySelectorAll('.pill[data-filter]').forEach(function (p) {
        p.classList.toggle('on', p.dataset.filter === f);
      });
      document.querySelectorAll('.kcard[data-filter]').forEach(function (k) {
        k.classList.toggle('on', k.dataset.filter === f);
      });

      var newUrl = BASE_URL + '/supplier' + (f === 'all' ? '' : '?status=' + encodeURIComponent(f));
      if (curQuery) newUrl += (newUrl.indexOf('?') > -1 ? '&' : '?') + 'q=' + encodeURIComponent(curQuery);
      history.replaceState(null, '', newUrl);

      runFilter(curQuery, curStatus);
    });
  });

  function runFilter(query, status) {
    var reqId  = ++lastReq;
    var params = new URLSearchParams();
    if (query)                       params.set('search', query);
    if (status && status !== 'all')  params.set('status', status);
    if (curSort)                     params.set('sort', curSort);
    if (curDir && curDir !== 'asc')  params.set('dir', curDir);

    tbody.style.opacity = '0.5';

    fetch(BASE_URL + '/supplier/list-json?' + params.toString(), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      tbody.style.opacity = '1';
      if (reqId !== lastReq) return;
      if (!res.success) return;
      renderRows(res.data || [], query);
      if (countEl)    countEl.textContent    = res.total + ' supplier' + (res.total !== 1 ? 's' : '');
      if (rowCountEl) rowCountEl.textContent = res.total > 0
          ? 'Showing 1–' + Math.min(res.per_page, res.total) + ' of ' + res.total + ' supplier' + (res.total !== 1 ? 's' : '')
          : 'No suppliers found';
    })
    .catch(function () { tbody.style.opacity = '1'; });
  }

  function renderRows(rows, query) {
    if (!rows.length) {
      tbody.innerHTML =
        '<tr><td colspan="9">' +
        '<div class="empty-state">' +
        '<div class="empty-state-ico">🔍</div>' +
        '<div class="empty-state-ttl">No suppliers found</div>' +
        '<div class="empty-state-sub">' + (query ? 'No matches for "' + escapeHtml(query) + '"' : 'No suppliers in this filter') + '</div>' +
        '</div></td></tr>';
      return;
    }

    var html = '';
    rows.forEach(function (s) {
      var nId     = parseInt(s.nId, 10);
      var nStatus = parseInt(s.nStatus, 10);
      var stCls   = nStatus === 1 ? 'ci' : (nStatus === 2 ? 'cd' : 'cx');
      var stLbl   = nStatus === 1 ? 'Active' : (nStatus === 2 ? 'Inactive' : 'Deleted');
      var gstin   = s.vGstin
                      ? '<span class="bno">' + escapeHtml(s.vGstin) + '</span>'
                      : '<span style="color:var(--tx3)">—</span>';
      var viewUrl = BASE_URL + '/supplier/' + nId + '/view';
      
      // Build status-specific action buttons
      var actionBtns = '<a href="' + viewUrl + '" class="btn btns btn-xs" title="View">👁</a>';
      if (nStatus === 1) {
        actionBtns += '<button class="js-deactivate btn btns btn-xs" data-id="' + nId + '" data-name="' + escapeHtml(s.vSupplierName) + '" title="Deactivate" style="color:var(--warn)">⊖</button>';
      } else if (nStatus === 2) {
        actionBtns += '<button class="js-reactivate btn btns btn-xs" data-id="' + nId + '" data-name="' + escapeHtml(s.vSupplierName) + '" title="Reactivate" style="color:var(--ok);background:var(--okb);border-color:var(--ok)">✓</button>';
      }
      actionBtns += '<button class="js-delete btn btns btn-xs" data-id="' + nId + '" data-name="' + escapeHtml(s.vSupplierName) + '" title="Delete" style="color:var(--err)">🗑</button>';

      html += '<tr data-href="' + viewUrl + '">'
            +   '<td><a href="' + viewUrl + '" style="font-weight:600;color:var(--inf);text-decoration:none">' + escapeHtml(s.vSupplierName) + '</a></td>'
            +   '<td>' + escapeHtml(s.vContactPerson || '—') + '</td>'
            +   '<td style="font-family:monospace">' + escapeHtml(s.vPhone) + '</td>'
            +   '<td>' + gstin + '</td>'
            +   '<td>' + escapeHtml(s.vDrugLicenceNo || '—') + '</td>'
            +   '<td class="td-center">' + (parseInt(s.nCreditDays, 10) || 0) + 'd</td>'
            +   '<td><span style="color:var(--tx3)">—</span></td>'
            +   '<td><span class="ast ' + stCls + '">' + stLbl + '</span></td>'
            +   '<td><div style="display:flex;gap:4px;align-items:center;flex-wrap:nowrap">'
            +     actionBtns
            +   '</div></td>'
            + '</tr>';
    });
    tbody.innerHTML = html;
    bindRowClicks();
  }

  function escapeHtml(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  // ── Whole-row click → open detail ─────────────────────────────────────
  function bindRowClicks() {
    document.querySelectorAll('.btbl tbody tr[data-href]').forEach(function (tr) {
      if (tr._bound) return;
      tr._bound = true;
      tr.style.cursor = 'pointer';
      tr.addEventListener('click', function (e) {
        if (e.target.closest('a, button')) return;
        window.location.href = this.dataset.href;
      });
    });
  }
  bindRowClicks();

  // ── Confirm modal ─────────────────────────────────────────────────────
  var confirmOv     = document.getElementById('confirm-ov');
  var confirmBtn    = document.getElementById('confirm-ok-btn');
  var confirmErr    = document.getElementById('confirm-err');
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
      onError('Network error.');
    });
  }

  // ── Action buttons (delegated so works after AJAX render) ─────────────
  document.addEventListener('click', function (e) {
    var t = e.target.closest('.js-deactivate, .js-reactivate, .js-delete');
    if (!t) return;

    var id   = t.dataset.id;
    var name = t.dataset.name;

    if (t.classList.contains('js-deactivate')) {
      openConfirm('Deactivate "' + name + '"?', function () {
        postAction(
          BASE_URL + '/supplier/' + id + '/deactivate',
          function () { window.location.reload(); },
          function (err) { confirmErr.textContent = err; confirmErr.style.display = ''; }
        );
      });
    } else if (t.classList.contains('js-reactivate')) {
      openConfirm('Reactivate "' + name + '"?', function () {
        postAction(
          BASE_URL + '/supplier/' + id + '/reactivate',
          function () { window.location.reload(); },
          function (err) { confirmErr.textContent = err; confirmErr.style.display = ''; }
        );
      });
    } else if (t.classList.contains('js-delete')) {
      openConfirm('Delete "' + name + '"? This is a soft delete — restorable from DB.', function () {
        postAction(
          BASE_URL + '/supplier/' + id + '/delete',
          function () { window.location.reload(); },
          function (err) { confirmErr.textContent = err; confirmErr.style.display = ''; }
        );
      });
    }
  });

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>