<?php declare(strict_types=1); $title='Verification Queue'; $module='billing'; ob_start();
$canVerify = !empty($_SESSION['permissions']['billing.verify']);
if(!$canVerify){http_response_code(403);echo 'Access Denied';exit;}
?>
<div class="pg-hd ani"><div><div class="pg-bc"><a href="<?=BASE_URL?>">Home</a><span class="sep">›</span>
<a href="<?=BASE_URL?>/billing">Billing</a><span class="sep">›</span><span>Verification Queue</span></div>
<div class="pg-title">✓ Verification Queue</div></div></div>

<div class="krow ani" style="animation-delay:.06s"><div class="kcard dm-kcard" onclick="loadQueue('PENDING')">
<div class="ktop"><div class="kico ks">⏳</div></div><div class="kval" id="kpi-pending">—</div><div class="klbl">Pending</div></div>
<div class="kcard dm-kcard" onclick="loadQueue('APPROVED')"><div class="ktop"><div class="kico kg">✓</div></div>
<div class="kval" id="kpi-approved">—</div><div class="klbl">Approved</div></div>
<div class="kcard dm-kcard" onclick="loadQueue('REJECTED')"><div class="ktop"><div class="kico ke">✗</div></div>
<div class="kval" id="kpi-rejected">—</div><div class="klbl">Rejected</div></div></div>

<div class="search-bar ani" style="animation-delay:.08s"><div class="search-fg"><label class="fl">Filter</label>
<select id="filter-status" class="fi fsel"><option value="">All Status</option><option value="PENDING">Pending</option>
<option value="APPROVED">Approved</option><option value="REJECTED">Rejected</option></select></div>
<button id="btn-load" class="btn btnp" style="height:42px;align-self:flex-end">🔍 Load</button></div>

<div class="mcard ani" style="animation-delay:.1s"><div class="pc-table-wrap"><table class="pc-table" id="queue-table"><thead><tr>
<th style="width:15%">Bill #</th><th style="width:15%">Date</th><th>Operator</th><th style="width:12%">Items</th><th style="width:12%">Status</th>
<th class="td-actions">Actions</th></tr></thead><tbody id="queue-tbody"></tbody></table>
<div id="empty-queue" style="text-align:center;padding:40px;color:var(--tx3)">📭 Queue empty</div></div></div>

<div id="modal-detail" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;overflow-y:auto">
<div class="mcard" style="width:90%;max-width:600px;margin:20px auto"><div class="mchd"><span aria-hidden="true">📋</span>
<span class="mcttl">Verify Bill</span><button onclick="document.getElementById('modal-detail').style.display='none'" style="margin-left:auto;background:none;border:none;cursor:pointer">✕</button></div>
<div id="modal-content" class="card-body"></div><div style="display:flex;gap:8px;border-top:1px solid var(--bdl);padding-top:12px">
<button onclick="document.getElementById('modal-detail').style.display='none'" class="btn btns" style="flex:1">Close</button>
<button id="btn-reject" class="btn btnw" style="flex:1">Reject</button><button id="btn-approve" class="btn btnp" style="flex:1">Approve</button></div></div></div>

<script>
const API='<?=BASE_URL?>/pharmacy/<?=$_SESSION['tenant_slug']??''?>/api/v1';
let currentBillId=0;
function loadQueue(s=''){const f=document.getElementById('filter-status').value||s;
fetch(`${API}/billing/verification-queue?status=${f}`).then(r=>r.json()).then(res=>{
  if(!res.success)return;document.getElementById('queue-tbody').innerHTML=res.data.length?res.data.map(q=>`<tr><td><strong>${q.vBillNumber}</strong></td>
  <td>${new Date(q.dSentAt).toLocaleDateString('en-IN')}</td><td>${q.operatorName}</td><td style="text-align:center">${q.itemCount}</td>
  <td><span class="pc-badge">${q.nVerificationStatus}</span></td><td class="td-actions"><button onclick="viewBill(${q.nBillId})" class="action-link">👁</button></td></tr>`).join(''):'';
  document.getElementById('empty-queue').style.display=res.data.length?'none':'';}).catch(e=>console.error(e));
}
window.viewBill=function(bid){currentBillId=bid;fetch(`${API}/billing/bills/${bid}`).then(r=>r.json()).then(res=>{
  if(!res.success)return;const b=res.data.bill,i=res.data.items;
  document.getElementById('modal-content').innerHTML=`<div style="display:grid;grid-template-columns:1fr auto;gap:12px;padding-bottom:12px;border-bottom:1px solid var(--bdl)">
  <div><div class="dt-lbl">Bill</div><div class="dt-val">${b.vBillNumber}</div></div>
  <div><div class="dt-lbl">Customer</div><div class="dt-val">${b.vCustomerName||'Walk-in'}</div></div>
  <div><div class="dt-lbl">Amount</div><div class="dt-val" style="color:var(--p);font-weight:bold">₹${b.nGrandTotal.toFixed(2)}</div></div></div>
  <div><div class="dt-lbl">Items (${i.length})</div><table class="pc-table" style="width:100%;font-size:11px;margin-top:8px">
  <thead><tr><th>Drug</th><th style="width:60px">Batch</th><th style="width:60px">Qty</th></tr></thead><tbody>
  ${i.map(x=>`<tr><td>${x.vDrugName}</td><td>${x.vBatchNumber}</td><td style="text-align:right">${x.nQty}</td></tr>`).join('')}</tbody></table></div>`;
  document.getElementById('modal-detail').style.display='flex';});};
document.getElementById('btn-approve').onclick=function(){fetch(`${API}/billing/bills/${currentBillId}/verify/approve`,{method:'POST'})
  .then(r=>r.json()).then(res=>{if(res.success){toast('✅ Bill approved','ok');document.getElementById('modal-detail').style.display='none';loadQueue();}});};
document.getElementById('btn-reject').onclick=function(){const r=prompt('Rejection reason:');if(!r)return;
  fetch(`${API}/billing/bills/${currentBillId}/verify/reject`,{method:'POST',headers:{'Content-Type':'application/json'},
  body:JSON.stringify({vReason:r,nSeverity:'MEDIUM'})}).then(r=>r.json()).then(res=>{
  if(res.success){toast('✅ Bill rejected','ok');document.getElementById('modal-detail').style.display='none';loadQueue();}});};
document.getElementById('btn-load').onclick=()=>loadQueue();
loadQueue();
</script>
<?php $content=ob_get_clean(); require ROOT_PATH.'/Views/layouts/main.php';
