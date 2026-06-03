<?php declare(strict_types=1); $title='Delivery Verification'; $module='billing'; ob_start();
$canDeliver = !empty($_SESSION['permissions']['billing.deliver']);
if(!$canDeliver){http_response_code(403);echo 'Access Denied';exit;}
?>
<div class="pg-hd ani"><div><div class="pg-bc"><a href="<?=BASE_URL?>">Home</a><span class="sep">›</span>
<a href="<?=BASE_URL?>/billing">Billing</a><span class="sep">›</span><span>Delivery</span></div>
<div class="pg-title">🚚 Delivery Verification</div></div></div>

<div class="mcard ani" style="animation-delay:.06s"><div class="pc-table-wrap"><table class="pc-table"><thead><tr>
<th style="width:20%">Bill #</th><th style="width:20%">Customer</th><th style="width:15%">Items</th><th style="width:15%">Total</th>
<th class="td-actions">Actions</th></tr></thead><tbody id="delivery-tbody"></tbody></table>
<div id="empty-delivery" style="text-align:center;padding:40px;color:var(--tx3)">📭 No pending deliveries</div></div></div>

<div id="modal-verify" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;overflow-y:auto">
<div class="mcard" style="width:90%;max-width:600px;margin:20px auto"><div class="mchd"><span aria-hidden="true">🚚</span>
<span class="mcttl">Verify Delivery</span><button onclick="document.getElementById('modal-verify').style.display='none'" style="margin-left:auto;background:none;border:none;cursor:pointer">✕</button></div>
<div id="modal-verify-content" class="card-body"><div id="items-list"></div>
<div style="margin-top:12px;padding:12px;background:var(--infb);border-radius:6px"><label class="fl">Items Verified <span class="req">*</span></label>
<input type="number" id="qty-verified" class="fi" placeholder="0" min="0" step="1" inputmode="numeric"></div>
<div style="margin-top:12px"><label class="fl">Condition</label><div class="radio-row" style="flex-direction:column;gap:6px">
<label class="radio-opt"><input type="radio" name="condition" value="OK" checked> ✓ All OK</label>
<label class="radio-opt"><input type="radio" name="condition" value="DAMAGED"> ⚠ Some Damaged</label>
<label class="radio-opt"><input type="radio" name="condition" value="REJECTED"> ❌ Reject</label></div></div>
<div style="margin-top:12px"><label class="fl">Notes</label><textarea id="delivery-notes" class="fi" rows="2" placeholder="Damage details, etc…"></textarea></div></div>
<div style="display:flex;gap:8px;border-top:1px solid var(--bdl);padding-top:12px">
<button onclick="document.getElementById('modal-verify').style.display='none'" class="btn btns" style="flex:1">Cancel</button>
<button id="btn-reject-delivery" class="btn btnw" style="flex:1">Reject</button>
<button id="btn-confirm-delivery" class="btn btnp" style="flex:1">✓ Confirm</button></div></div></div>

<script>
const API='<?=BASE_URL?>/pharmacy/<?=$_SESSION['tenant_slug']??''?>/api/v1';
let currentBillId=0,billItemCount=0;
function loadDeliveries(){fetch(`${API}/billing/delivery-queue`).then(r=>r.json()).then(res=>{
  if(!res.success)return;const tbody=document.getElementById('delivery-tbody');
  tbody.innerHTML=res.data.length?res.data.map(d=>`<tr><td><strong>${d.vBillNumber}</strong></td><td>${d.vCustomerName}</td>
  <td style="text-align:center">${d.itemCount}</td><td style="text-align:right">₹${d.nGrandTotal.toFixed(2)}</td>
  <td class="td-actions"><button onclick="openVerifyModal(${d.nBillId})" class="action-link">📋</button></td></tr>`).join(''):'';
  document.getElementById('empty-delivery').style.display=res.data.length?'none':'';}).catch(e=>console.error(e));
}
window.openVerifyModal=function(bid){currentBillId=bid;fetch(`${API}/billing/bills/${bid}`).then(r=>r.json()).then(res=>{
  if(!res.success)return;const i=res.data.items;billItemCount=i.length;
  document.getElementById('items-list').innerHTML=`<div class="dt-lbl">Items to Verify (${i.length}):</div>
  <table class="pc-table" style="width:100%;font-size:11px;margin-top:8px"><thead><tr><th>#</th><th>Drug</th><th style="width:80px">Qty (Bill)</th></tr></thead><tbody>
  ${i.map((x,idx)=>`<tr><td>${idx+1}</td><td>${x.vDrugName}</td><td style="text-align:right">${x.nQty}</td></tr>`).join('')}</tbody></table>`;
  document.getElementById('modal-verify').style.display='flex';}).catch(e=>console.error(e));};
document.getElementById('btn-confirm-delivery').onclick=function(){const verified=parseInt(document.getElementById('qty-verified').value)||0;
  if(verified!==billItemCount){alert(`Item count mismatch! Bill: ${billItemCount}, Verified: ${verified}`);return;}
  fetch(`${API}/billing/bills/${currentBillId}/delivery/verify`,{method:'POST',headers:{'Content-Type':'application/json'},
  body:JSON.stringify({nItemsVerified:verified,vNotes:document.getElementById('delivery-notes').value})})
  .then(r=>r.json()).then(res=>{if(res.success){toast('✅ Delivery verified','ok');
  fetch(`${API}/billing/bills/${currentBillId}/delivery/mark`,{method:'POST'}).then(r=>r.json()).then(res2=>{
  if(res2.success){document.getElementById('modal-verify').style.display='none';loadDeliveries();}});
  }else alert('Mismatch: '+res.errors[0]);});};
document.getElementById('btn-reject-delivery').onclick=function(){const reason=prompt('Rejection reason:');if(!reason)return;
  fetch(`${API}/billing/bills/${currentBillId}/delivery/reject`,{method:'POST',headers:{'Content-Type':'application/json'},
  body:JSON.stringify({vReason:reason})}).then(r=>r.json()).then(res=>{if(res.success){toast('✅ Delivery rejected','ok');
  document.getElementById('modal-verify').style.display='none';loadDeliveries();}});};
loadDeliveries();
</script>
<?php $content=ob_get_clean(); require ROOT_PATH.'/Views/layouts/main.php';
