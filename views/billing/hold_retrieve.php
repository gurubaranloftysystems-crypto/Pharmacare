<?php declare(strict_types=1); $title='Hold & Retrieve'; $module='billing'; ob_start();
$canCreate = !empty($_SESSION['permissions']['billing.create']);
$canOverride = !empty($_SESSION['permissions']['billing.override_lock']);
?>
<div class="pg-hd ani"><div><div class="pg-bc"><a href="<?=BASE_URL?>">Home</a><span class="sep">›</span>
<a href="<?=BASE_URL?>/billing">Billing</a><span class="sep">›</span><span>Hold & Retrieve</span></div>
<div class="pg-title">🏪 Hold & Retrieve Bills</div></div></div>

<!-- Tab Navigation -->
<div style="display:flex;gap:8px;margin-bottom:16px;border-bottom:2px solid var(--bdl)">
<button class="tab-btn active" data-tab="retrieve" style="padding:12px 16px;background:none;border:none;border-bottom:2px solid var(--p);cursor:pointer;font-weight:600">
📂 Retrieve Held Bills</button>
<button class="tab-btn" data-tab="active" style="padding:12px 16px;background:none;border:none;cursor:pointer;font-weight:600">
🔒 Active Locks</button></div>

<!-- TAB 1: Retrieve Held Bills -->
<div id="tab-retrieve" class="tab-content" style="display:''">
<div class="mcard ani" style="animation-delay:.06s"><div class="mchd"><span aria-hidden="true">📂</span>
<span class="mcttl">My Held Bills</span></div><div class="card-body">
<div class="search-fg"><label class="fl">Search Bill</label><input type="text" id="search-bill" class="fi" placeholder="Bill #…"></div></div>
<div style="margin-top:12px"><div class="pc-table-wrap"><table class="pc-table"><thead><tr><th style="width:20%">Bill #</th>
<th style="width:20%">Customer</th><th style="width:20%">Date Held</th><th>Reason</th><th class="td-actions">Actions</th></tr></thead>
<tbody id="held-tbody"></tbody></table><div id="empty-held" style="text-align:center;padding:40px;color:var(--tx3)">
📭 No held bills</div></div></div></div>
</div>

<!-- TAB 2: Active Locks (manager view) -->
<div id="tab-active" class="tab-content" style="display:none">
<div class="mcard ani" style="animation-delay:.06s"><div class="mchd"><span aria-hidden="true">🔒</span>
<span class="mcttl">All Active Locks</span></div><div class="card-body" style="font-size:12px;color:var(--tx3)">
<?php if(!$canOverride): ?><p>⚠ Only managers can view all locks. You can only see your own held bills above.</p><?php endif; ?></div>
<div class="pc-table-wrap"><table class="pc-table"><thead><tr><th style="width:15%">Bill #</th><th style="width:15%">Locked By</th>
<th style="width:15%">Locked At</th><th style="width:15%">Duration</th><th>Reason</th>
<?php if($canOverride): ?><th class="td-actions">Actions</th><?php endif; ?></tr></thead>
<tbody id="locks-tbody"></tbody></table><div id="empty-locks" style="text-align:center;padding:40px;color:var(--tx3)">
✓ No active locks</div></div></div></div>
</div>

<script>
const API='<?=BASE_URL?>/pharmacy/<?=$_SESSION['tenant_slug']??''?>/api/v1';
const CAN_OVERRIDE=<?=$canOverride?1:0?>;
const TABS=document.querySelectorAll('.tab-btn');
TABS.forEach(t=>t.onclick=function(){
  TABS.forEach(x=>x.classList.remove('active'));this.classList.add('active');
  document.querySelectorAll('.tab-content').forEach(x=>x.style.display='none');
  document.getElementById('tab-'+this.dataset.tab).style.display='';
  if(this.dataset.tab==='active')loadLocks();else loadHeldBills();
});
function loadHeldBills(){fetch(`${API}/billing/held-bills`).then(r=>r.json()).then(res=>{
  if(!res.success)return;const tbody=document.getElementById('held-tbody');
  tbody.innerHTML=res.data.length?res.data.map(h=>`<tr><td><strong>${h.vBillNumber}</strong></td><td>${h.vCustomerName||'Walk-in'}</td>
  <td style="font-size:11px">${new Date(h.dLockedAt).toLocaleString('en-IN')}</td><td style="font-size:11px">${h.vLockReason||'—'}</td>
  <td class="td-actions"><button onclick="retrieveBill(${h.nBillId})" class="action-link">📂 Retrieve</button></td></tr>`).join(''):'';
  document.getElementById('empty-held').style.display=res.data.length?'none':'';}).catch(e=>console.error(e));
}
function loadLocks(){if(!CAN_OVERRIDE)return;fetch(`${API}/billing/locks`).then(r=>r.json()).then(res=>{
  if(!res.success)return;const tbody=document.getElementById('locks-tbody');
  tbody.innerHTML=res.data.length?res.data.map(l=>{const d=new Date(l.dLockedAt);
  const dur=Math.floor((Date.now()-d)/60000);return`<tr><td><strong>${l.vBillNumber}</strong></td><td>${l.operatorName}</td>
  <td style="font-size:11px">${d.toLocaleString('en-IN')}</td><td style="font-size:11px">${dur}min ago</td><td>${l.vLockReason||'—'}</td>
  <td class="td-actions"><button onclick="overrideLock(${l.nBillId})" class="action-link" title="Manager override">🔓</button></td></tr>`;}).join(''):'';
  document.getElementById('empty-locks').style.display=res.data.length?'none':'';}).catch(e=>console.error(e));
}
window.retrieveBill=function(bid){fetch(`${API}/billing/bills/${bid}/retrieve`,{method:'POST'}).then(r=>r.json()).then(res=>{
  if(res.success){toast('✅ Bill retrieved. Redirecting…','ok');
  setTimeout(()=>window.location.href=`<?=BASE_URL?>/billing/${bid}`,1500);}else alert('Error: '+res.errors[0]);});};
window.overrideLock=function(bid){if(!confirm('Override this lock? (Audit logged)'))return;
  fetch(`${API}/billing/locks/${bid}/override`,{method:'POST'}).then(r=>r.json()).then(res=>{
  if(res.success){toast('✅ Lock overridden. Redirecting…','ok');
  setTimeout(()=>window.location.href=`<?=BASE_URL?>/billing/${bid}`,1500);}else alert('Error: '+res.errors[0]);});};
document.getElementById('search-bill').oninput=function(){const q=this.value.toLowerCase();
  document.querySelectorAll('#held-tbody tr').forEach(r=>{r.style.display=r.textContent.toLowerCase().includes(q)?'':'none';});};
loadHeldBills();
</script>
<?php $content=ob_get_clean(); require ROOT_PATH.'/Views/layouts/main.php';
