<?php declare(strict_types=1); $title='Bill Detail'; $module='billing'; ob_start();
$billId = (int)($_GET['id'] ?? 0);
$canVerify = !empty($_SESSION['permissions']['billing.verify']);
$canDeliver = !empty($_SESSION['permissions']['billing.deliver']);
?>
<div class="pg-hd ani"><div><div class="pg-bc"><a href="<?=BASE_URL?>">Home</a><span class="sep">›</span>
<a href="<?=BASE_URL?>/billing">Billing</a><span class="sep">›</span><span>Bill #<?=$billId?></span></div>
<div class="pg-title">📄 Bill Detail</div></div></div>

<div class="mcard ani" style="animation-delay:.06s"><div class="mchd"><span aria-hidden="true">📄</span><span class="mcttl">Bill Header</span></div>
<div class="card-body"><div class="dg2"><div><div class="dt-lbl">Bill Number</div><div class="dt-val" id="bill-number">—</div></div>
<div><div class="dt-lbl">Date</div><div class="dt-val" id="bill-date">—</div></div><div><div class="dt-lbl">Customer</div><div class="dt-val" id="bill-customer">—</div></div>
<div><div class="dt-lbl">Status</div><div class="dt-val"><span class="pc-badge" id="bill-status">DRAFT</span></div></div></div></div></div>

<div class="mcard ani" style="animation-delay:.1s"><div class="mchd"><span aria-hidden="true">📋</span><span class="mcttl">Items</span></div>
<div class="card-body" style="padding:0"><div style="overflow-x:auto"><table class="pc-table" style="width:100%;font-size:12px"><thead><tr>
<th>Drug</th><th style="width:80px">Batch</th><th style="width:60px">Qty</th><th style="width:80px">Rate</th><th style="width:80px">Total</th></tr></thead>
<tbody id="items-tbody"></tbody></table></div></div></div>

<div class="mcard ani" style="animation-delay:.14s"><div class="mchd"><span aria-hidden="true">💰</span><span class="mcttl">Summary</span></div>
<div class="card-body"><div style="display:grid;grid-template-columns:1fr auto;gap:8px;padding:8px 0"><span>Subtotal</span>
<span id="summary-subtotal">₹0.00</span></div><div style="display:grid;grid-template-columns:1fr auto;gap:8px;padding:8px 0">
<span>GST</span><span id="summary-gst">₹0.00</span></div><div style="display:grid;grid-template-columns:1fr auto;gap:8px;padding:12px 0;border-top:2px solid var(--p);font-weight:bold">
<span>Total</span><span id="summary-total" style="color:var(--p)">₹0.00</span></div></div></div>

<div style="display:flex;gap:8px;padding-bottom:24px"><a href="<?=BASE_URL?>/billing" class="btn btns">← Back</a>
<?php if($canVerify): ?><button onclick="verifyBill(<?=$billId?>)" class="btn btnp">✓ Verify</button><?php endif; ?>
<?php if($canDeliver): ?><button onclick="deliverBill(<?=$billId?>)" class="btn btnp">🚚 Deliver</button><?php endif; ?></div>

<script>
const BASE_URL_API='<?=BASE_URL?>/pharmacy/<?=$_SESSION['tenant_slug']??''?>/api/v1';
const BILL_ID=<?=$billId?>;
fetch(`${BASE_URL_API}/billing/bills/${BILL_ID}`).then(r=>r.json()).then(res=>{
  if(!res.success)return;
  const b=res.data.bill,i=res.data.items;
  document.getElementById('bill-number').textContent=b.vBillNumber;
  document.getElementById('bill-date').textContent=new Date(b.dCreatedAt).toLocaleDateString('en-IN');
  document.getElementById('bill-customer').textContent=b.vCustomerName||'Walk-in';
  document.getElementById('bill-status').textContent=b.nBillState;
  document.getElementById('items-tbody').innerHTML=i.map(x=>`<tr><td>${x.vDrugName}</td><td>${x.vBatchNumber}</td><td style="text-align:right">${x.nQty}</td>
  <td style="text-align:right">₹${x.nSellingPrice}</td><td style="text-align:right">₹${x.nLineTotal}</td></tr>`).join('');
  document.getElementById('summary-subtotal').textContent='₹'+b.nSubTotal.toFixed(2);
  document.getElementById('summary-gst').textContent='₹'+b.nGstAmount.toFixed(2);
  document.getElementById('summary-total').textContent='₹'+b.nGrandTotal.toFixed(2);
});
window.verifyBill=function(id){fetch(`${BASE_URL_API}/billing/bills/${id}/verify/send`,{method:'POST'}).then(r=>r.json()).then(res=>{
  if(res.success)toast('✅ Sent to verification','ok');});};
window.deliverBill=function(id){fetch(`${BASE_URL_API}/billing/bills/${id}/delivery/mark`,{method:'POST'}).then(r=>r.json()).then(res=>{
  if(res.success)toast('✅ Marked delivered','ok');});};
</script>
<?php $content=ob_get_clean(); require ROOT_PATH.'/Views/layouts/main.php';
