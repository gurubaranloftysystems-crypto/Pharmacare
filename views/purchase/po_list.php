<?php
// Views/purchase/po_list.php — PM-03 Purchase Orders list
declare(strict_types=1);

$title  = 'Purchase Orders — PM-03';
$module = 'purchase';
ob_start();

$pos          = $pos          ?? [];
$total        = (int) ($total ?? 0);
$page         = (int) ($page  ?? 1);
$perPage      = (int) ($perPage ?? 25);
$kpi          = $kpi          ?? [];
$canCreatePo  = $canCreatePo  ?? false;
$canCancel    = $canCancel    ?? false;
$canFinancial = $canFinancial ?? false;
$status       = $_GET['status'] ?? 'all';

$flashSuccess = $flashSuccess ?? '';
$flashError   = $flashError   ?? '';

$kpi += ['total_pos' => 0, 'draft_pos' => 0, 'sent_pos' => 0,
         'partial_pos' => 0, 'received_pos' => 0];

$stMap = [
    1 => ['Draft',              'cd'],
    2 => ['Sent',               'ip'],
    3 => ['Partially Received', 'sc'],
    4 => ['Fully Received',     'ci'],
    0 => ['Cancelled',          'cx'],
];
?>

<!-- Page header -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>/dashboard">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/purchase">Purchase Management</a>
      <span class="sep">›</span>
      <span>Purchase Orders</span>
    </div>
    <div class="pg-title">📋 Purchase Orders <span class="pg-tag">PM-03</span></div>
  </div>
  <div style="display:flex;gap:8px">
    <a href="<?= BASE_URL ?>/purchase" class="btn btns">← Back</a>
    <?php if ($canCreatePo): ?>
      <a href="<?= BASE_URL ?>/purchase/orders/create" class="addbtn">+ New PO</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($flashSuccess): ?><div class="okbx ani">✅ <?= htmlspecialchars($flashSuccess, ENT_QUOTES) ?></div><?php endif; ?>
<?php if ($flashError):   ?><div class="errbx ani">⚠️ <?= htmlspecialchars($flashError, ENT_QUOTES) ?></div><?php endif; ?>

<!-- KPI cards -->
<div class="krow ani" style="animation-delay:.04s;grid-template-columns:repeat(5,1fr)">
  <a href="<?= BASE_URL ?>/purchase/orders" class="kcard <?= $status==='all'?'on':'' ?>" style="text-decoration:none;color:inherit">
    <div class="ktop"><div class="kico ks">📋</div><span class="ast ci">all</span></div>
    <div class="kval"><?= (int) $kpi['total_pos'] ?></div>
    <div class="klbl">All POs</div>
  </a>
  <a href="<?= BASE_URL ?>/purchase/orders?status=draft" class="kcard <?= $status==='draft'?'on':'' ?>" style="text-decoration:none;color:inherit">
    <div class="ktop"><div class="kico ka">📝</div><span class="ast cd">draft</span></div>
    <div class="kval"><?= (int) $kpi['draft_pos'] ?></div>
    <div class="klbl">Draft</div>
  </a>
  <a href="<?= BASE_URL ?>/purchase/orders?status=sent" class="kcard <?= $status==='sent'?'on':'' ?>" style="text-decoration:none;color:inherit">
    <div class="ktop"><div class="kico kb">📤</div><span class="ast ip">sent</span></div>
    <div class="kval"><?= (int) $kpi['sent_pos'] ?></div>
    <div class="klbl">Sent</div>
  </a>
  <a href="<?= BASE_URL ?>/purchase/orders?status=partially_received" class="kcard <?= $status==='partially_received'?'on':'' ?>" style="text-decoration:none;color:inherit">
    <div class="ktop"><div class="kico ke">📦</div><span class="ast sc">partial</span></div>
    <div class="kval"><?= (int) $kpi['partial_pos'] ?></div>
    <div class="klbl">Partial</div>
  </a>
  <a href="<?= BASE_URL ?>/purchase/orders?status=fully_received" class="kcard <?= $status==='fully_received'?'on':'' ?>" style="text-decoration:none;color:inherit">
    <div class="ktop"><div class="kico kg">✅</div><span class="ast ci">done</span></div>
    <div class="kval"><?= (int) $kpi['received_pos'] ?></div>
    <div class="klbl">Received</div>
  </a>
</div>

<!-- Main table -->
<div class="mgrid ani" style="animation-delay:.08s">
  <div class="mcard">
    <div class="mchd">
      <span class="mcttl">📋 Purchase Orders</span>
      <span class="mccnt"><?= number_format($total) ?> PO<?= $total!==1?'s':'' ?></span>
      <span class="mcsp"></span>
      <span class="chev open">▾</span>
    </div>

    <div style="overflow-x:auto">
      <table class="btbl">
        <thead>
          <tr>
            <th>PO Number</th>
            <th>Supplier</th>
            <th>PO Date</th>
            <th>Expected</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($pos)): ?>
            <tr><td colspan="6">
              <div class="empty-state">
                <div class="empty-state-ico">📋</div>
                <div class="empty-state-ttl">No Purchase Orders yet</div>
                <div class="empty-state-sub">Click "+ New PO" to raise your first order</div>
              </div>
            </td></tr>
          <?php else:
            foreach ($pos as $po):
              $nSt = (int) ($po['nStatus'] ?? 1);
              [$stLbl, $stCls] = $stMap[$nSt] ?? ['Unknown', ''];
          ?>
            <tr>
              <td><span class="bno"><?= htmlspecialchars($po['vPoNumber'] ?? '—') ?></span></td>
              <td style="font-weight:600"><?= htmlspecialchars($po['vSupplierName'] ?? '—') ?></td>
              <td style="font-size:11px"><?= !empty($po['dPoDate']) ? date('d M Y', strtotime($po['dPoDate'])) : '—' ?></td>
              <td style="font-size:11px"><?= !empty($po['dExpectedDate']) ? date('d M Y', strtotime($po['dExpectedDate'])) : '—' ?></td>
              <td><span class="ast <?= $stCls ?>"><?= $stLbl ?></span></td>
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

    <?php if ($total > $perPage):
      $ps = max(1, ($page-1)*$perPage+1);
      $pe = min($page*$perPage, $total);
      $tp = (int) ceil($total / $perPage);
      $base = BASE_URL . '/purchase/orders?status=' . urlencode($status) . '&page=';
    ?>
      <div class="tfoot">
        <span>Showing <?= $ps ?>–<?= $pe ?> of <?= number_format($total) ?></span>
        <div class="pgn">
          <?php if ($page > 1): ?><a class="pgb" href="<?= $base.($page-1) ?>">‹</a><?php endif; ?>
          <?php for ($pg = max(1,$page-2); $pg <= min($tp,$page+2); $pg++): ?>
            <a class="pgb <?= $pg===$page?'on':'' ?>" href="<?= $base.$pg ?>"><?= $pg ?></a>
          <?php endfor; ?>
          <?php if ($page < $tp): ?><a class="pgb" href="<?= $base.($page+1) ?>">›</a><?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
?>