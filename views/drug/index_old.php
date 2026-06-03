<?php
// app/Views/drug/index.php
declare(strict_types=1);
use App\Modules\Drug\Drug;
$title  = 'Drug Master';
$module = 'drug';
ob_start();

// Sort state (passed in from controller, falls back to empty)
$sort = $sort ?? '';
$dir  = (strtolower($dir ?? 'asc') === 'desc') ? 'desc' : 'asc';

/**
 * Build a sortable header cell. Outputs a <th> with arrow indicator and
 * the data-sort attribute the JS uses to wire up click-to-sort.
 *
 * @param string $key       sort key (matches DrugRepository::SORTABLE_COLUMNS)
 * @param string $label     visible header text
 * @param string $extraCls  extra <th> classes (e.g. 'td-num')
 * @param string $curSort   current active sort key
 * @param string $curDir    current direction ('asc' | 'desc')
 */
$sortHead = static function (string $key, string $label, string $extraCls, string $curSort, string $curDir): string {
    $isActive = ($curSort === $key);
    $arrow    = !$isActive ? '↕' : ($curDir === 'desc' ? '↓' : '↑');
    $cls      = 'th-sort' . ($isActive ? ' th-sort-on' : '');
    if ($extraCls !== '') {
        $cls .= ' ' . $extraCls;
    }
    return sprintf(
        '<th class="%s" data-sort="%s" role="button" tabindex="0" aria-sort="%s">'
        . '<span class="th-sort-lbl">%s</span> '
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

<!-- Page header -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>">Home</a>
      <span class="sep">›</span>
      <span>Drug Master</span>
    </div>
    <div class="pg-title">💊 Drug Master <span class="pg-tag">PM-01</span></div>
  </div>
  <?php if ($canCreate): ?>
    <a href="<?= BASE_URL ?>/drug/create" class="btn btnp ani" style="animation-delay:.05s">＋ Add Drug</a>
  <?php endif; ?>
</div>

<!-- Search bar -->
<div class="search-bar ani" style="animation-delay:.08s">
  <div class="search-fg" style="flex:2;min-width:180px">
    <label class="fl">Search</label>
    <input type="text" id="js-q" class="fi"
           placeholder="Generic name, brand, composition…"
           value="<?= htmlspecialchars($query) ?>"
           autocomplete="off"
           aria-label="Search drugs">
  </div>
  <div class="search-fg" style="flex:1.3">
    <label class="fl">Schedule</label>
    <select id="js-sched" class="fi fsel" aria-label="Filter by schedule">
      <option value="">All Schedules</option>
      <?php foreach ($schedules as $s): ?>
        <option value="<?= $s['vScheduleCode'] ?>"
          <?= $filters['schedule'] === $s['vScheduleCode'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($s['vScheduleCode']) ?> — <?= htmlspecialchars($s['vScheduleLabel']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="search-fg" style="flex:1">
    <label class="fl">Status</label>
    <select id="js-stat" class="fi fsel" aria-label="Filter by status">
      <option value="">All Status</option>
      <option value="1" <?= $filters['status'] === '1' ? 'selected' : '' ?>>Active</option>
      <option value="2" <?= $filters['status'] === '2' ? 'selected' : '' ?>>Inactive</option>
    </select>
  </div>
  <div style="display:flex;gap:6px;align-items:flex-end;flex-shrink:0">
    <button id="js-search-btn" class="btn btnp" aria-label="Search">🔍 Search</button>
    <?php if ($query || $filters['schedule'] || $filters['status']): ?>
      <a href="<?= BASE_URL ?>/drug" id="js-clear" class="btn btns" aria-label="Clear filters">✕ Clear</a>
    <?php endif; ?>
  </div>
</div>

<!-- Table card -->
<div class="mcard ani" style="animation-delay:.12s">
  <div class="mchd">
    <span class="mcttl">Drug List</span>
    <span id="js-count" class="mccnt" aria-label="<?= number_format($total) ?> records"><?= number_format($total) ?></span>
    <span class="mcsp"></span>
    <span id="js-pginfo" class="pg-info">
      <?php if ($total > 0):
        $s = ($page - 1) * $perPage + 1;
        $e = min($page * $perPage, $total);
      ?>
        Showing <?= $s ?>–<?= $e ?> of <?= number_format($total) ?>
      <?php endif; ?>
    </span>
  </div>

  <div class="mcbd" style="overflow-x:auto">
    <table class="btbl" role="table" aria-label="Drug list">
      <thead>
        <tr>
          <th style="width:36px">#</th>
          <?= $sortHead('generic',  'Generic / Brand', '',         $sort, $dir) ?>
          <?= $sortHead('schedule', 'Schedule',        '',         $sort, $dir) ?>
          <?= $sortHead('form',     'Form',            '',         $sort, $dir) ?>
          <th>Strength</th>
          <?= $sortHead('mrp',      'MRP (₹)',         'td-num',   $sort, $dir) ?>
          <?= $sortHead('gst',      'GST%',            'td-num',   $sort, $dir) ?>
          <?= $sortHead('status',   'Status',          '',         $sort, $dir) ?>
          <th class="td-center">Actions</th>
        </tr>
      </thead>
      <tbody id="js-tbody">
        <?php if (empty($drugs)): ?>
          <tr>
            <td colspan="9">
              <div class="empty-state">
                <div class="empty-state-ico">💊</div>
                <div class="empty-state-ttl">No drugs found</div>
                <div class="empty-state-sub">
                  <?= ($query || $filters['schedule'] || $filters['status'])
                    ? 'Try adjusting your search filters'
                    : 'Add your first drug to get started' ?>
                </div>
              </div>
            </td>
          </tr>
        <?php else:
          $start = ($page - 1) * $perPage + 1;
          foreach ($drugs as $i => $d):
            $sch    = $d['vSchedule'];
            $schCls = match($sch){ 'OTC'=>'sc','H'=>'ph2','H1'=>'ip','X'=>'cx', default=>'sc' };
            $active = (int)$d['nStatus'] === Drug::STATUS_ACTIVE;
        ?>
          <tr>
            <td data-label="#"><?= $start + $i ?></td>
            <td data-label="Drug">
              <div class="dn"><?= htmlspecialchars($d['vGenericName']) ?></div>
              <?php if (!empty($d['vBrandName'])): ?>
                <div class="ds"><?= htmlspecialchars($d['vBrandName']) ?></div>
              <?php endif; ?>
            </td>
            <td data-label="Schedule">
              <span class="ast <?= $schCls ?>"><?= htmlspecialchars($sch) ?></span>
            </td>
            <td data-label="Form"><?= htmlspecialchars($d['vDosageForm']) ?></td>
            <td data-label="Strength"><?= htmlspecialchars($d['vStrength']) ?></td>
            <td class="td-num" data-label="MRP">₹<?= number_format((float)$d['nMRP'], 2) ?></td>
            <td class="td-num" data-label="GST"><?= $d['nGstPct'] ?>%</td>
            <td data-label="Status">
              <span class="ast <?= $active ? 'ci' : 'cd' ?>">
                <?= $active ? 'Active' : 'Inactive' ?>
              </span>
            </td>
            <td class="td-center td-nowrap" data-label="Actions">
              <a href="<?= BASE_URL ?>/drug/<?= $d['nId'] ?>/view"
                 class="btn btns btn-xs" title="View" aria-label="View drug">👁</a>
              <?php if ($canEdit): ?>
                <a href="<?= BASE_URL ?>/drug/<?= $d['nId'] ?>/edit"
                   class="btn btns btn-xs" title="Edit" aria-label="Edit drug">✏️</a>
              <?php endif; ?>
              <?php if ($canDeact): ?>
                <?php if ($active): ?>
                  <button class="btn btnw btn-xs js-deact"
                          data-id="<?= $d['nId'] ?>"
                          data-name="<?= htmlspecialchars($d['vGenericName']) ?>"
                          aria-label="Deactivate drug">⊘</button>
                <?php else: ?>
                  <button class="btn btng btn-xs js-react"
                          data-id="<?= $d['nId'] ?>"
                          aria-label="Reactivate drug">✓</button>
                <?php endif; ?>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <div id="js-pgfoot">
  <?php if ($total > $perPage):
    $totalPages = (int) ceil($total / $perPage);
    $base = BASE_URL . '/drug?q=' . urlencode($query)
          . '&schedule=' . urlencode($filters['schedule'])
          . '&status='   . urlencode($filters['status'])
          . '&sort='     . urlencode($sort)
          . '&dir='      . urlencode($dir)
          . '&page=';
    $s = ($page - 1) * $perPage + 1;
    $e = min($page * $perPage, $total);
  ?>
    <div class="pg-foot" role="navigation" aria-label="Pagination">
      <span class="pg-info">Showing <?= $s ?>–<?= $e ?> of <?= number_format($total) ?> records</span>
      <div class="pg-btns">
        <?php if ($page > 1): ?>
          <a class="pg-btn" href="<?= $base . ($page - 1) ?>" aria-label="Previous page">‹</a>
        <?php endif; ?>
        <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
          <a class="pg-btn <?= $p === $page ? 'on' : '' ?>"
             href="<?= $base . $p ?>"
             aria-label="Page <?= $p ?>"
             <?= $p === $page ? 'aria-current="page"' : '' ?>><?= $p ?></a>
        <?php endfor; ?>
        <?php if ($page < $totalPages): ?>
          <a class="pg-btn" href="<?= $base . ($page + 1) ?>" aria-label="Next page">›</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
  </div>
</div>

<script>
(function () {
  // ── State (mirrors current URL params) ─────────────────────────────────
  var state = {
    q:        <?= json_encode($query, JSON_UNESCAPED_UNICODE) ?>,
    schedule: <?= json_encode($filters['schedule'], JSON_UNESCAPED_UNICODE) ?>,
    status:   <?= json_encode($filters['status'], JSON_UNESCAPED_UNICODE) ?>,
    sort:     <?= json_encode($sort, JSON_UNESCAPED_UNICODE) ?>,
    dir:      <?= json_encode($dir, JSON_UNESCAPED_UNICODE) ?>,
    page:     <?= (int) $page ?>,
    perPage:  <?= (int) $perPage ?>
  };

  var tbody    = document.getElementById('js-tbody');
  var countEl  = document.getElementById('js-count');
  var pgInfo   = document.getElementById('js-pginfo');
  var pgFoot   = document.getElementById('js-pgfoot');
  var qInput   = document.getElementById('js-q');
  var schedSel = document.getElementById('js-sched');
  var statSel  = document.getElementById('js-stat');
  var searchBtn = document.getElementById('js-search-btn');

  var debounceT = null;
  var lastReqId = 0;        // to ignore stale responses if user keeps typing

  // ── URL sync (so refresh and copy-link still work) ─────────────────────
  function syncUrl() {
    var params = new URLSearchParams();
    if (state.q)        params.set('q',        state.q);
    if (state.schedule) params.set('schedule', state.schedule);
    if (state.status)   params.set('status',   state.status);
    if (state.sort)     params.set('sort',     state.sort);
    if (state.sort && state.dir && state.dir !== 'asc') params.set('dir', state.dir);
    if (state.page > 1) params.set('page',     String(state.page));
    var qs = params.toString();
    var url = BASE_URL + '/drug' + (qs ? ('?' + qs) : '');
    history.replaceState(null, '', url);
  }

  // ── Build pagination HTML (mirrors server-side rendering) ──────────────
  function buildPagination(total, page, perPage) {
    if (total <= perPage) return '';
    var totalPages = Math.ceil(total / perPage);
    var s = (page - 1) * perPage + 1;
    var e = Math.min(page * perPage, total);

    function pageUrl(p) {
      var params = new URLSearchParams();
      if (state.q)        params.set('q',        state.q);
      if (state.schedule) params.set('schedule', state.schedule);
      if (state.status)   params.set('status',   state.status);
      if (state.sort)     params.set('sort',     state.sort);
      if (state.sort && state.dir && state.dir !== 'asc') params.set('dir', state.dir);
      params.set('page', String(p));
      return BASE_URL + '/drug?' + params.toString();
    }

    var html = '<div class="pg-foot" role="navigation" aria-label="Pagination">'
             + '<span class="pg-info">Showing ' + s + '–' + e + ' of ' + total.toLocaleString() + ' records</span>'
             + '<div class="pg-btns">';

    if (page > 1) {
      html += '<a class="pg-btn" href="' + pageUrl(page - 1) + '" aria-label="Previous page">‹</a>';
    }
    for (var p = Math.max(1, page - 2); p <= Math.min(totalPages, page + 2); p++) {
      html += '<a class="pg-btn' + (p === page ? ' on' : '') + '" href="' + pageUrl(p) + '"'
            + (p === page ? ' aria-current="page"' : '') + '>' + p + '</a>';
    }
    if (page < totalPages) {
      html += '<a class="pg-btn" href="' + pageUrl(page + 1) + '" aria-label="Next page">›</a>';
    }
    html += '</div></div>';
    return html;
  }

  // ── Render one row from a row object (built defensively, no innerHTML
  //    on untrusted data; text fields use textContent). ──────────────────
  var SCHEDULE_CLS = { 'OTC':'sc', 'H':'ph2', 'H1':'ip', 'X':'cx' };

  function renderRow(row, index) {
    var tr = document.createElement('tr');

    // # column
    var tdN = document.createElement('td');
    tdN.setAttribute('data-label', '#');
    tdN.textContent = String((state.page - 1) * state.perPage + index + 1);
    tr.appendChild(tdN);

    // Drug column (generic + brand subtitle)
    var tdDrug = document.createElement('td');
    tdDrug.setAttribute('data-label', 'Drug');
    var dn = document.createElement('div'); dn.className = 'dn'; dn.textContent = row.genericName;
    tdDrug.appendChild(dn);
    if (row.brandName) {
      var ds = document.createElement('div'); ds.className = 'ds'; ds.textContent = row.brandName;
      tdDrug.appendChild(ds);
    }
    tr.appendChild(tdDrug);

    // Schedule pill
    var tdSch = document.createElement('td');
    tdSch.setAttribute('data-label', 'Schedule');
    var schPill = document.createElement('span');
    schPill.className = 'ast ' + (SCHEDULE_CLS[row.schedule] || 'sc');
    schPill.textContent = row.schedule;
    tdSch.appendChild(schPill);
    tr.appendChild(tdSch);

    // Form
    var tdForm = document.createElement('td');
    tdForm.setAttribute('data-label', 'Form');
    tdForm.textContent = row.dosageForm;
    tr.appendChild(tdForm);

    // Strength
    var tdStr = document.createElement('td');
    tdStr.setAttribute('data-label', 'Strength');
    tdStr.textContent = row.strength;
    tr.appendChild(tdStr);

    // MRP
    var tdMrp = document.createElement('td');
    tdMrp.className = 'td-num'; tdMrp.setAttribute('data-label', 'MRP');
    tdMrp.textContent = '₹' + Number(row.mrp).toFixed(2);
    tr.appendChild(tdMrp);

    // GST
    var tdGst = document.createElement('td');
    tdGst.className = 'td-num'; tdGst.setAttribute('data-label', 'GST');
    tdGst.textContent = row.gstPct + '%';
    tr.appendChild(tdGst);

    // Status pill
    var tdStat = document.createElement('td');
    tdStat.setAttribute('data-label', 'Status');
    var isActive = row.status === 1;
    var statPill = document.createElement('span');
    statPill.className = 'ast ' + (isActive ? 'ci' : 'cd');
    statPill.textContent = isActive ? 'Active' : 'Inactive';
    tdStat.appendChild(statPill);
    tr.appendChild(tdStat);

    // Actions
    var tdAct = document.createElement('td');
    tdAct.className = 'td-center td-nowrap';
    tdAct.setAttribute('data-label', 'Actions');

    var viewA = document.createElement('a');
    viewA.href = BASE_URL + '/drug/' + row.id + '/view';
    viewA.className = 'btn btns btn-xs';
    viewA.title = 'View'; viewA.setAttribute('aria-label', 'View drug');
    viewA.textContent = '👁';
    tdAct.appendChild(viewA);

    tdAct.appendChild(document.createTextNode(' '));

    var editA = document.createElement('a');
    editA.href = BASE_URL + '/drug/' + row.id + '/edit';
    editA.className = 'btn btns btn-xs';
    editA.title = 'Edit'; editA.setAttribute('aria-label', 'Edit drug');
    editA.textContent = '✏️';
    tdAct.appendChild(editA);

    tdAct.appendChild(document.createTextNode(' '));

    var toggleBtn = document.createElement('button');
    if (isActive) {
      toggleBtn.className = 'btn btnw btn-xs js-deact';
      toggleBtn.setAttribute('data-id', String(row.id));
      toggleBtn.setAttribute('data-name', row.genericName);
      toggleBtn.setAttribute('aria-label', 'Deactivate drug');
      toggleBtn.textContent = '⊘';
    } else {
      toggleBtn.className = 'btn btng btn-xs js-react';
      toggleBtn.setAttribute('data-id', String(row.id));
      toggleBtn.setAttribute('aria-label', 'Reactivate drug');
      toggleBtn.textContent = '✓';
    }
    tdAct.appendChild(toggleBtn);

    tr.appendChild(tdAct);
    return tr;
  }

  function renderEmpty() {
    var hasFilters = !!(state.q || state.schedule || state.status);
    var tr = document.createElement('tr');
    var td = document.createElement('td');
    td.colSpan = 9;
    td.innerHTML = '<div class="empty-state">'
                 + '<div class="empty-state-ico">💊</div>'
                 + '<div class="empty-state-ttl">No drugs found</div>'
                 + '<div class="empty-state-sub">'
                 + (hasFilters ? 'Try adjusting your search filters' : 'Add your first drug to get started')
                 + '</div></div>';
    tr.appendChild(td);
    return tr;
  }

  // ── Fetch and render ───────────────────────────────────────────────────
  function reload() {
    var reqId = ++lastReqId;
    var params = new URLSearchParams();
    params.set('q', state.q);
    params.set('schedule', state.schedule);
    params.set('status', state.status);
    if (state.sort) params.set('sort', state.sort);
    if (state.sort) params.set('dir',  state.dir);
    params.set('page', String(state.page));

    fetch(BASE_URL + '/drug/list-json?' + params.toString(), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (reqId !== lastReqId) return; // stale response, ignore
      if (!res || !res.success) {
        toast('Failed to load drugs', 'err');
        return;
      }

      // Replace tbody
      while (tbody.firstChild) tbody.removeChild(tbody.firstChild);
      if (!res.rows.length) {
        tbody.appendChild(renderEmpty());
      } else {
        res.rows.forEach(function (row, i) { tbody.appendChild(renderRow(row, i)); });
      }
      bindRowActions();

      // Update count + pagination
      countEl.textContent = Number(res.total).toLocaleString();
      countEl.setAttribute('aria-label', Number(res.total).toLocaleString() + ' records');

      if (res.total > 0) {
        var s = (res.page - 1) * res.perPage + 1;
        var e = Math.min(res.page * res.perPage, res.total);
        pgInfo.textContent = 'Showing ' + s + '–' + e + ' of ' + Number(res.total).toLocaleString();
      } else {
        pgInfo.textContent = '';
      }
      pgFoot.innerHTML = buildPagination(res.total, res.page, res.perPage);

      syncUrl();
      updateSortIndicators();
    })
    .catch(function () {
      if (reqId !== lastReqId) return;
      toast('Network error loading drugs', 'err');
    });
  }

  // ── Debounced input handler ────────────────────────────────────────────
  function scheduleReload(delay) {
    clearTimeout(debounceT);
    debounceT = setTimeout(reload, delay);
  }

  qInput.addEventListener('input', function () {
    state.q = this.value;
    state.page = 1;
    scheduleReload(300);
  });
  qInput.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { clearTimeout(debounceT); reload(); }
  });

  schedSel.addEventListener('change', function () {
    state.schedule = this.value;
    state.page = 1;
    reload();
  });
  statSel.addEventListener('change', function () {
    state.status = this.value;
    state.page = 1;
    reload();
  });

  // Search button as fallback (immediate, no debounce)
  searchBtn.addEventListener('click', function () {
    state.q        = qInput.value;
    state.schedule = schedSel.value;
    state.status   = statSel.value;
    state.page     = 1;
    clearTimeout(debounceT);
    reload();
  });

  // ── Column header sort ────────────────────────────────────────────────
  function updateSortIndicators() {
    document.querySelectorAll('th.th-sort').forEach(function (th) {
      var key  = th.getAttribute('data-sort');
      var ico  = th.querySelector('.th-sort-ico');
      var isOn = (key === state.sort);
      th.classList.toggle('th-sort-on', isOn);
      if (!isOn) {
        ico.textContent = '↕';
        th.setAttribute('aria-sort', 'none');
      } else {
        ico.textContent = (state.dir === 'desc') ? '↓' : '↑';
        th.setAttribute('aria-sort', (state.dir === 'desc') ? 'descending' : 'ascending');
      }
    });
  }

  function handleSortClick(th) {
    var key = th.getAttribute('data-sort');
    if (!key) return;
    if (state.sort === key) {
      state.dir = (state.dir === 'asc') ? 'desc' : 'asc';
    } else {
      state.sort = key;
      state.dir  = 'asc';
    }
    state.page = 1;
    reload();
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

  // ── Row action handlers (rebinds after tbody replacement) ──────────────
  function bindRowActions() {
    tbody.querySelectorAll('.js-deact').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var id = this.dataset.id, name = this.dataset.name;
        if (!confirm('Deactivate "' + name + '"?\nThis will block new sales of this drug.')) return;
        fetch(BASE_URL + '/drug/' + id + '/deactivate', {
          method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.json(); }).then(function (res) {
          if (res.success) {
            toast(res.warnings && res.warnings.length ? '⚠ ' + res.warnings[0] : '✅ Drug deactivated', 'ok');
            setTimeout(reload, 600);
          } else {
            toast('❌ ' + (res.errors ? res.errors[0] : 'Failed'), 'err');
          }
        });
      });
    });
    tbody.querySelectorAll('.js-react').forEach(function (btn) {
      btn.addEventListener('click', function () {
        fetch(BASE_URL + '/drug/' + this.dataset.id + '/reactivate', {
          method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.json(); }).then(function (res) {
          toast(res.success ? '✅ Drug reactivated' : '❌ Failed', res.success ? 'ok' : 'err');
          if (res.success) setTimeout(reload, 600);
        });
      });
    });
  }

  // ── Init ───────────────────────────────────────────────────────────────
  bindRowActions();
  updateSortIndicators();
}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
