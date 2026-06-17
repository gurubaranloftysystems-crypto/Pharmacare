<?php
// Views/layouts/main.php
// PharmaCare shell — zero <style> blocks.
// Requires: $title, $module, $content
declare(strict_types=1);

use App\Core\Config;

$scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host      = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$baseUrl   = $scheme . '://' . $host . $scriptDir;
if (!defined('BASE_URL')) define('BASE_URL', $baseUrl);

$title      = htmlspecialchars($title  ?? 'PharmaCare', ENT_QUOTES);
$module     = $module ?? '';
$userName   = $_SESSION['user_name'] ?? 'User';
$initials   = strtoupper(implode('', array_map(fn($w) => $w[0],
              array_slice(explode(' ', $userName), 0, 2))));
$userName   = htmlspecialchars($userName, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width,initial-scale=1.0,viewport-fit=cover"/>
<meta name="theme-color" content="#2D5FA6"/>
<meta name="apple-mobile-web-app-capable" content="yes"/>
<meta name="apple-mobile-web-app-status-bar-style" content="default"/>
<title><?= $title ?> — PharmaCare</title>
<!-- <link rel="manifest" href="/manifest.json"/> -->
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Instrument+Sans:wght@600;700&display=swap" rel="stylesheet"/>
<link rel="stylesheet" href="<?= $baseUrl ?>/assets/css/pharmacy.css"/>
<script>
const BASE_URL    = '<?= $baseUrl ?>';
const TENANT_SLUG = '<?= Config::get('TENANT_SLUG','') ?>';
const CSRF_TOKEN  = '<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>';
</script>

</head>
<body>
<div id="shell">

  <!-- ── TOPBAR ──────────────────────────────────────────────────────── -->
  <div id="top">
    <div class="logo">💊</div>
    <div class="brand">PharmaCare</div>
    <div class="erptag">Mediaura ERP</div>
    <div class="tsep"></div>
    <!-- Dock position controls -->
    <div class="ctrl-row">
      <span class="ctrl-lbl">Dock</span>
      <div class="pbtns">
        <button class="pb on" id="pb-l" onclick="D.snap('left')"  title="Left">◀</button>
        <button class="pb"    id="pb-t" onclick="D.snap('top')"   title="Top">▲</button>
        <button class="pb"    id="pb-b" onclick="D.snap('bottom')" title="Bottom">▼</button>
        <button class="pb"    id="pb-r" onclick="D.snap('right')" title="Right">▶</button>
        <button class="pb"    id="pb-f" onclick="D.snap('float')" title="Float">⊞</button>
      </div>
      <button onclick="D.toggleNav()" class="pb" title="Toggle Nav">☰</button>
    </div>
    <div class="tsp"></div>
    <!-- Global search -->
    <div class="srch" role="search" aria-label="Global search">
      <span>🔍</span>
      <span>Search drugs, batches…</span>
      <kbd>⌘K</kbd>
    </div>
    <!-- Notifications -->
    <button class="hbtn" aria-label="Notifications">🔔<span class="dot"></span></button>
    <div class="tsep"></div>
    <!-- User pill -->
    <div class="upill" aria-label="User menu">
      <div class="uav" aria-hidden="true"><?= $initials ?></div>
      <div>
        <div class="uname"><?= $userName ?></div>
        <div class="urole">Pharmacist</div>
      </div>
    </div>
    <!-- Logout -->
    <a href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/logout"
       class="hbtn" title="Logout" aria-label="Logout"
       onclick="event.preventDefault();
                const f=document.createElement('form');
                f.method='POST';f.action=this.href;
                const t=document.createElement('input');
                t.type='hidden';t.name='csrf_token';
                t.value='<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>';
                f.appendChild(t);document.body.appendChild(f);f.submit();">🚪</a>
  </div>

  <!-- ── WORKSPACE ───────────────────────────────────────────────────── -->
  <div id="ws">
    <!-- Snap guides -->
    <div class="sg" id="sg-l" aria-hidden="true"></div>
    <div class="sg" id="sg-r" aria-hidden="true"></div>
    <div class="sg" id="sg-t" aria-hidden="true"></div>
    <div class="sg" id="sg-b" aria-hidden="true"></div>

    <!-- ── DOCK ──────────────────────────────────────────────────────── -->
    <div id="dock" role="navigation" aria-label="Application dock">

      <!-- Icon rail -->
      <div id="da" role="toolbar" aria-label="Quick actions">
        <div class="ai abrand" id="dh" title="Drag to move" aria-label="Drag dock">💊</div>
        <div class="asep" id="asep1"></div>
        <button class="ai on" onclick="D.toggleNav()" aria-label="Toggle navigation">☰<span class="tt tt-r">Toggle Nav</span></button>
        <a class="ai <?= $module==='dashboard'?'on':'' ?>" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/dashboard" aria-label="Dashboard">🏠<span class="tt tt-r">Dashboard</span></a>
        <a class="ai <?= $module==='drug'?'on':'' ?>" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/drug" aria-label="Drug Master">💊<span class="tt tt-r">Drug Master</span></a>
        <a class="ai <?= $module==='admin-users'?'on':'' ?>" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/admin/users" aria-label="User Management">👥<span class="tt tt-r">User Management</span></a>
        <a class="ai" href="#" onclick="openP && openP('alerts')" aria-label="Alerts">🔔<span class="tt tt-r">Alerts</span></a>
        <a class="ai" href="#" onclick="openP && openP('pos')" aria-label="POS Billing">🛒<span class="tt tt-r">POS Billing</span></a>
        <a class="ai" href="#" onclick="openP && openP('prescRx')" aria-label="Rx Queue">📋<span class="tt tt-r">Rx Queue</span></a>
        <a class="ai <?= $module==='inventory'?'on':'' ?>" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/inventory" aria-label="Stock / Batches">📦<span class="tt tt-r">Stock</span></a>
        <a class="ai <?= $module==='supplier'?'on':'' ?>" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/supplier" aria-label="Suppliers">🏭<span class="tt tt-r">Suppliers</span></a>
	  <a class="ai" href="#" aria-label="Reports">📊<span class="tt tt-r">Reports</span></a>
        <div class="asep" id="asep2"></div>
        <div class="asp"></div>
        <a class="ai" href="#" aria-label="Settings">⚙️<span class="tt tt-r">Settings</span></a>
        <div class="auav" aria-label="<?= $userName ?>"><?= $initials ?><span class="tt tt-r"><?= $userName ?></span></div>
      </div>

      <!-- Nav panel -->
      <div id="db" role="navigation" aria-label="Main navigation">
        <div class="dbhd">
          <span class="dbhdtl">Pharmacy</span>
          <button class="dbx" onclick="D.toggleNav()" aria-label="Close nav">✕</button>
        </div>
       <nav class="dbnav">
  <!-- ── OVERVIEW ── -->
  <div class="ns"><div class="nsl">Overview</div>
    <a class="ni <?= $module==='dashboard'?'on':'' ?>" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/dashboard"><span class="nico">🏠</span><span class="nlbl">Dashboard</span></a>
    <a class="ni" href="#"><span class="nico">📋</span><span class="nlbl">Rx Queue</span><span class="nbdg">3</span></a>
  </div>
 
  <!-- ── SALES (with POS submenu) ── -->
  <div class="ns"><div class="nsl">Sales</div>
   <a class="ni <?= $module==='billing'?'on':'' ?> ni-exp <?= $module==='billing'?'sub-open':'' ?>" href="#" onclick="toggleSub(this);return false;"><span class="nico">🛒</span><span class="nlbl">POS / Billing</span><span class="chev">▾</span></a>
    <div class="ni-sub <?= $module==='billing' ? 'open' : '' ?>">
      <a class="ni-c" href="#" onclick="billingNav('dashboard');return false;"><span class="nico">📊</span><span class="nlbl">Dashboard</span></a>
      <a class="ni-c" href="#" onclick="billingNav('pos');return false;"><span class="nico">📄</span><span class="nlbl">New Bill</span></a>
      <a class="ni-c" href="#" onclick="billingNav('hold');return false;"><span class="nico">⏸️</span><span class="nlbl">Held Bills</span></a>
      <a class="ni-c" href="#" onclick="billingNav('verify');return false;"><span class="nico">🔍</span><span class="nlbl">Verification Queue</span></a>
      <a class="ni-c" href="#" onclick="billingNav('payment');return false;"><span class="nico">💰</span><span class="nlbl">Payment Collection</span></a>
      <a class="ni-c" href="#" onclick="billingNav('delivery');return false;"><span class="nico">📤</span><span class="nlbl">Delivery Counter</span></a>
      <a class="ni-c" href="#" onclick="billingNav('cancel');return false;"><span class="nico">❌</span><span class="nlbl">Cancellations</span></a>
    </div>
	<a class="ni" href="#" onclick="billingNav('bills');return false;"><span class="nico">🧾</span><span class="nlbl">Sales History</span></a>
    <a class="ni" href="#"><span class="nico">↩️</span><span class="nlbl">Returns</span></a>
  </div>
 
  <!-- ── INVENTORY ── -->
  <div class="ns"><div class="nsl">Inventory</div>
    <a class="ni <?= $module==='drug'?'on':'' ?>" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/drug"><span class="nico">💊</span><span class="nlbl">Drug Master</span></a>
    <a class="ni <?= $module==='inventory'?'on':'' ?>" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/inventory"><span class="nico">📦</span><span class="nlbl">Stock / Batches</span><span class="nbdgw">7 low</span></a>
    <a class="ni" href="<?= $baseUrl ?>/expiry"><span class="nico">⏰</span><span class="nlbl">Expiry Control</span><span class="nbdg">12</span></a>
    <a class="ni" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/inventory?filter=all"><span class="nico">🔄</span><span class="nlbl">Stock Transfer</span></a>
  </div>
 
  <!-- ── PURCHASE ── -->
  <div class="ns"><div class="nsl">Purchase</div>
    <a class="ni <?= $module==='grn'?'on':'' ?>" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/purchase"><span class="nico">🚚</span><span class="nlbl">Purchase Entry</span></a>
    <a class="ni <?= $module==='supplier'?'on':'' ?>" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/supplier"><span class="nico">🏭</span><span class="nlbl">Suppliers</span></a>
    <a class="ni <?= $module==='purchase-returns'?'on':'' ?>" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/purchase/returns"><span class="nico">↩️</span><span class="nlbl">Purchase Returns</span></a>
  </div>
 
  <!-- ── COMPLIANCE ── -->
  <div class="ns"><div class="nsl">Compliance</div>
    <a class="ni" href="#"><span class="nico">🔐</span><span class="nlbl">Schedule H / X</span></a>
    <a class="ni" href="#"><span class="nico">📝</span><span class="nlbl">Audit Logs</span></a>
  </div>
 
  <!-- ── REPORTS ── -->
  <div class="ns"><div class="nsl">Reports</div>
    <a class="ni" href="#"><span class="nico">📈</span><span class="nlbl">Sales Summary</span></a>
    <a class="ni" href="#"><span class="nico">📉</span><span class="nlbl">Stock Summary</span></a>
    <a class="ni" href="#"><span class="nico">💰</span><span class="nlbl">Profit &amp; Margin</span></a>
  </div>
 
  <!-- ── ADMIN ── -->
  <div class="ns"><div class="nsl">Admin</div>
    <a class="ni <?= $module==='admin-users'?'on':'' ?>" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/admin/users"><span class="nico">👥</span><span class="nlbl">User Management</span></a>
  </div>
 
  <!-- ── MANAGE (with Settings submenu) ── -->
  <div class="ns"><div class="nsl">Manage</div>
    <a class="ni ni-exp <?= $module==='settings'?'sub-open':'' ?>" href="#" onclick="toggleSub(this);return false;"><span class="nico">⚙️</span><span class="nlbl">Settings</span><span class="chev">▾</span></a>
    <div class="ni-sub <?= $module==='settings' ? 'open' : '' ?>">
      <a class="ni" href="#"><span class="nico">🛒</span><span class="nlbl">POS Settings</span></a>
      <a class="ni" href="#"><span class="nico">📦</span><span class="nlbl">Inventory Settings</span></a>
      <a class="ni" href="#"><span class="nico">🚚</span><span class="nlbl">Purchase Settings</span></a>
      <a class="ni" href="#"><span class="nico">👥</span><span class="nlbl">Users & Roles</span></a>
      <a class="ni" href="#"><span class="nico">🧾</span><span class="nlbl">Tax / GST</span></a>
    </div>
    <!-- Logout -->
    <a class="ni" href="<?= $baseUrl ?>/pharmacy/<?= $_SESSION['tenant_slug'] ?? '' ?>/logout"
       onclick="event.preventDefault();
                const f=document.createElement('form');
                f.method='POST';
                f.action=this.href;
                const t=document.createElement('input');
                t.type='hidden';t.name='csrf_token';
                t.value='<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>';
                f.appendChild(t);document.body.appendChild(f);f.submit();">
      <span class="nico">🚪</span><span class="nlbl">Logout</span>
    </a>
  </div>
</nav>
 
      </div>

    </div><!-- /#dock -->

<!-- Runtime constants -->

<script>
function toggleSub(el) {
  var sub = el.nextElementSibling;
  if (!sub || !sub.classList.contains('ni-sub')) return;
  var isOpen = sub.classList.contains('open');
  if (isOpen) {
    sub.classList.remove('open');
    el.classList.remove('sub-open');
  } else {
    sub.classList.add('open');
    el.classList.add('sub-open');
  }
}

function billingNav(screen) {
  var slug = TENANT_SLUG || '';
  var base = BASE_URL || '';
var viewMap = {
    pos: '?view=pos', dashboard: '?view=dashboard', hold: '?view=held',
    verify: '?view=verify', payment: '?view=payment',
    delivery: '?view=delivery', cancel: '?view=cancel', bills: '?view=history'
  };
  var qs = viewMap[screen] !== undefined ? viewMap[screen] : ('?view=' + screen);
  var target = base + '/pharmacy/' + slug + '/billing' + qs;

  if (typeof window.showScreen === 'function') {
    if (screen === 'pos') {
      if (typeof window.startNewBill === 'function') {
        window.startNewBill(document.getElementById('tab-pos'));
      }
    } else {
      window.showScreen(screen, document.getElementById('tab-' + screen));
    }
    return;
  }
  window.location.href = target;
}
</script>

    <!-- ── PAGE CONTENT ─────────────────────────────────────────────── -->
    <main id="cnt" role="main">
      <?= $content ?? '' ?>
    </main>

  </div><!-- /#ws -->
</div><!-- /#shell -->

<!-- Offline bar -->
<div id="pc-offline-bar" class="pc-offline-bar" style="display:none" role="alert" aria-live="assertive">
  <span class="pc-offline-icon">⚠</span>
  <strong>Offline mode</strong> — Data will sync when connection is restored.
</div>

<!-- Toast -->
<div id="toast" role="status" aria-live="polite"><span id="tmsg"></span></div>


<!-- Dock engine -->
<script>
const D = (function () {
  const dock = document.getElementById('dock'),
        da   = document.getElementById('da'),
        db   = document.getElementById('db'),
        ws   = document.getElementById('ws'),
        cnt  = document.getElementById('cnt'),
        dh   = document.getElementById('dh'),
        sep1 = document.getElementById('asep1'),
        sep2 = document.getElementById('asep2');
  const DA = 48, DBW = 210;
  let pos = 'left', navOpen = true, dragging = false, ox = 0, oy = 0, fx = 0, fy = 60;

  function toggleNav() { navOpen = !navOpen; render(); }

  function snap(p) {
    pos = p;
    document.querySelectorAll('.pb').forEach(b => { b.style.background = ''; b.style.color = ''; b.classList.remove('on'); });
    const map = { left:'pb-l', top:'pb-t', bottom:'pb-b', right:'pb-r', float:'pb-f' };
    const el  = document.getElementById(map[p]);
    if (el) el.classList.add('on');
    render();
  }

  function render() {
    const wsW = ws.clientWidth, wsH = ws.clientHeight;
    const isH = (pos === 'top' || pos === 'bottom');

    // Icon rail direction
    if (isH) {
      Object.assign(da.style, { flexDirection:'row', alignItems:'center', width:'100%', height:DA+'px', padding:'0 8px', gap:'2px' });
      sep1.style.cssText = 'width:1px;height:26px;background:rgba(255,255,255,.12);margin:0 4px;flex-shrink:0';
      sep2.style.cssText = 'width:1px;height:26px;background:rgba(255,255,255,.12);margin:0 4px;flex-shrink:0';
    } else {
      Object.assign(da.style, { flexDirection:'column', alignItems:'center', width:DA+'px', height:'100%', padding:'8px 0', gap:'2px' });
      sep1.style.cssText = 'width:28px;height:1px;background:rgba(255,255,255,.12);margin:3px 0;flex-shrink:0';
      sep2.style.cssText = 'width:28px;height:1px;background:rgba(255,255,255,.12);margin:3px 0;flex-shrink:0';
    }

    // Brand handle sizing
    dh.style.cssText = 'width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;cursor:grab;background:linear-gradient(135deg,#7C3AED,#4A7EC4);color:#fff;font-weight:800;font-size:13px;margin:' + (isH ? '0 6px 0 2px' : '0 0 8px 0');

    // Nav panel
    if (!navOpen) {
      db.style.display = 'none';
    } else {
      db.style.display = 'flex';
      Object.assign(db.style, { flexDirection:'column', width:DBW+'px', height:'100%', borderLeft:'1px solid var(--bdl)', overflow:'hidden' });
    }

    // Dock position
    dock.style.cssText = 'position:absolute;z-index:100;display:flex;box-shadow:0 6px 28px rgba(24,36,58,.2);overflow:hidden;border-radius:14px;';
    if      (pos === 'left')   { dock.style.flexDirection='row';          dock.style.top='0';    dock.style.left='0';   dock.style.bottom='0'; dock.style.width='auto';  dock.style.height='100%'; dock.style.borderRadius='0 14px 14px 0'; setTips('tt-r'); }
    else if (pos === 'right')  { dock.style.flexDirection='row-reverse';  dock.style.top='0';    dock.style.right='0';  dock.style.bottom='0'; dock.style.width='auto';  dock.style.height='100%'; dock.style.borderRadius='14px 0 0 14px'; setTips('tt-l'); }
    else if (pos === 'top')    { dock.style.flexDirection='column';        dock.style.top='0';    dock.style.left='0';   dock.style.right='0';  dock.style.width='100%';  dock.style.height='auto'; dock.style.borderRadius='0 0 14px 14px'; setTips('tt-d'); }
    else if (pos === 'bottom') { dock.style.flexDirection='column-reverse'; dock.style.bottom='0'; dock.style.left='0'; dock.style.right='0';   dock.style.width='100%'; dock.style.height='auto'; dock.style.borderRadius='14px 14px 0 0'; setTips('tt-u'); }
    else { dock.style.flexDirection='row'; dock.style.left=fx+'px'; dock.style.top=fy+'px'; dock.style.right='auto'; dock.style.bottom='auto'; dock.style.width='auto'; dock.style.height='auto'; dock.style.maxHeight=(wsH-20)+'px'; dock.style.borderRadius='14px'; setTips('tt-r'); }

    // Adjust content margin
    cnt.style.marginLeft = cnt.style.marginRight = cnt.style.marginTop = cnt.style.marginBottom = '0';
    requestAnimationFrame(() => {
      if (pos === 'float') return;
      const r = dock.getBoundingClientRect(), w = ws.getBoundingClientRect();
      if (pos === 'left')   cnt.style.marginLeft   = (r.right - w.left + 4) + 'px';
      if (pos === 'right')  cnt.style.marginRight  = (w.right - r.left + 4) + 'px';
      if (pos === 'top')    cnt.style.marginTop    = (r.bottom - w.top + 4) + 'px';
      if (pos === 'bottom') cnt.style.marginBottom = (w.bottom - r.top + 4) + 'px';
    });
  }

  function setTips(cls) {
    document.querySelectorAll('#da .tt').forEach(t => { t.className = 'tt ' + cls; });
  }

  // Drag to float
  dh.addEventListener('mousedown', e => {
    e.preventDefault(); e.stopPropagation(); dragging = true;
    if (pos !== 'float') { const r = dock.getBoundingClientRect(), wr = ws.getBoundingClientRect(); fx = r.left - wr.left; fy = r.top - wr.top; snap('float'); }
    const r = dock.getBoundingClientRect(); ox = e.clientX - r.left; oy = e.clientY - r.top;
    dock.style.transition = 'none'; document.body.style.cursor = 'grabbing'; document.body.style.userSelect = 'none';
    ['sg-l','sg-r','sg-t','sg-b'].forEach(id => document.getElementById(id).classList.add('show'));
  });
  document.addEventListener('mousemove', e => {
    if (!dragging) return;
    const wr = ws.getBoundingClientRect();
    fx = Math.max(0, Math.min(e.clientX - wr.left - ox, wr.width  - dock.offsetWidth));
    fy = Math.max(0, Math.min(e.clientY - wr.top  - oy, wr.height - dock.offsetHeight));
    dock.style.left = fx + 'px'; dock.style.top = fy + 'px';
    const cx = e.clientX - wr.left, cy = e.clientY - wr.top, edge = getEdge(cx, cy, wr.width, wr.height);
    ['sg-l','sg-r','sg-t','sg-b'].forEach(id => {
      const el = document.getElementById(id), k = id.replace('sg-',''), m = {l:'left',r:'right',t:'top',b:'bottom'};
      el.classList.toggle('show', m[k] === edge);
    });
  });
  document.addEventListener('mouseup', e => {
    if (!dragging) return;
    dragging = false; document.body.style.cursor = ''; document.body.style.userSelect = '';
    ['sg-l','sg-r','sg-t','sg-b'].forEach(id => document.getElementById(id).classList.remove('show'));
    dock.style.transition = '';
    const wr = ws.getBoundingClientRect(), cx = e.clientX - wr.left, cy = e.clientY - wr.top;
    const edge = getEdge(cx, cy, wr.width, wr.height);
    if (edge) snap(edge);
  });

  // Touch drag support (PWA / mobile)
  dh.addEventListener('touchstart', e => { const t = e.touches[0]; dh.dispatchEvent(new MouseEvent('mousedown', { clientX: t.clientX, clientY: t.clientY })); }, { passive: false });
  document.addEventListener('touchmove',  e => { const t = e.touches[0];  document.dispatchEvent(new MouseEvent('mousemove', { clientX: t.clientX, clientY: t.clientY })); }, { passive: true });
  document.addEventListener('touchend',   e => { const t = e.changedTouches[0]; document.dispatchEvent(new MouseEvent('mouseup', { clientX: t.clientX, clientY: t.clientY })); });

  function getEdge(cx, cy, w, h) {
    const t = 72;
    if (cx < t) return 'left'; if (cx > w - t) return 'right';
    if (cy < t) return 'top';  if (cy > h - t) return 'bottom';
    return null;
  }

  window.addEventListener('resize', () => { if (pos !== 'float') render(); });

  // Mobile defaults
  if (window.innerWidth < 768) { navOpen = false; }

  return { snap, toggleNav };
})();

// Global toast utility
let _tt;
function toast(msg, type) {
  clearTimeout(_tt);
  const el = document.getElementById('toast'), tm = document.getElementById('tmsg');
  tm.textContent = msg;
  el.style.background = type === 'err' ? 'var(--err)' : type === 'ok' ? 'var(--ok)' : 'var(--tx)';
  el.classList.add('show');
  _tt = setTimeout(() => el.classList.remove('show'), 3200);
}

// Offline indicator
window.addEventListener('online',  () => { document.getElementById('pc-offline-bar').style.display = 'none'; });
window.addEventListener('offline', () => { document.getElementById('pc-offline-bar').style.display = '';     });

// Init dock
D.snap('left');

// PWA service worker
if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('/pharmacare/public/sw.js').catch(() => {});
}
 // Submenu toggle — class driven only, no inline style conflicts
 function toggleSub(el) {
  const sub = el.nextElementSibling;
  if (!sub || !sub.classList.contains('ni-sub')) return;
  const opening = !sub.classList.contains('open');
  sub.classList.toggle('open', opening);
  el.classList.toggle('sub-open', opening);
}

function billingNav(screen) {
  var slug = typeof TENANT_SLUG !== 'undefined' ? TENANT_SLUG : '';
  var base = typeof BASE_URL    !== 'undefined' ? BASE_URL    : '';
  var viewMap = {
    pos:      '?view=pos',
    dashboard:'?view=dashboard',
    hold:     '?view=held',
    verify:   '?view=verify',
    payment:  '?view=payment',
    delivery: '?view=delivery',
    cancel:   '?view=cancel',
    bills:    '?view=history'
  };
  var qs = viewMap[screen] !== undefined ? viewMap[screen] : ('?view=' + screen);

  // Already on billing page — switch screen without reload
  if (typeof window.showScreen === 'function') {
    if (screen === 'pos') {
      if (typeof window.startNewBill === 'function') {
        window.startNewBill(document.getElementById('tab-pos'));
      } else {
        window.showScreen('pos', document.getElementById('tab-pos'));
      }
    } else {
      window.showScreen(screen, document.getElementById('tab-' + screen));
    }
    return;
  }

  // On a different page — navigate to billing with ?view= param
  window.location.href = base + '/pharmacy/' + slug + '/billing' + qs;
}

</script>
</body>
</html>
