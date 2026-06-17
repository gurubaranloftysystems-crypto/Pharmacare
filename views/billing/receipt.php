<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Receipt — <?= htmlspecialchars($bill['vBillNumber'] ?? '') ?></title>
  <!-- Renders the bill-number barcode below so it can be re-scanned at the
       returns counter to instantly pull up this exact sale. Code128 handles
       the alphanumeric bill-number format (e.g. "BL-1780885454916") cleanly
       and prints crisply on thermal receipt printers at small sizes. -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jsbarcode/3.11.6/JsBarcode.all.min.js"></script>
  <style>
    .bill-barcode { text-align:center; margin:8px 0; }
    .bill-barcode svg { max-width:100%; }
    @media print { .no-print { display:none !important; } }
    * { margin:0; padding:0; box-sizing:border-box; }
    body {
      font-family: 'Courier New', monospace;
      font-size: 12px;
      background: #fff;
      color: #000;
      max-width: 320px;
      margin: 0 auto;
      padding: 12px;
    }
    .store-name  { font-size:15px; font-weight:bold; text-align:center; margin-bottom:2px; }
    .store-sub   { font-size:11px; text-align:center; color:#444; margin-bottom:8px; }
    .divider     { border:none; border-top:1px dashed #000; margin:6px 0; }
    .divider-d   { border:none; border-top:2px solid #000; margin:6px 0; }
    .row         { display:flex; justify-content:space-between; margin:2px 0; }
    .row .lbl    { flex:1; }
    .row .val    { text-align:right; min-width:70px; }
    .item-name   { font-weight:bold; margin-top:4px; }
    .item-detail { color:#555; font-size:11px; margin-left:4px; }
    .total-row   { display:flex; justify-content:space-between; font-weight:bold; font-size:13px; margin:4px 0; }
    .paid-row    { display:flex; justify-content:space-between; margin:2px 0; }
    .bill-no     { text-align:center; font-size:11px; color:#555; margin-bottom:4px; }
    .thank-you   { text-align:center; margin-top:10px; font-size:11px; }
    .print-btn   { display:block; margin:16px auto 0; padding:8px 24px; background:#2d5fa6; color:#fff;
                   border:none; border-radius:6px; font-size:13px; cursor:pointer; }
    @media print {
      .print-btn { display:none; }
      body       { max-width:100%; padding:0; }
    }
  </style>
</head>
<body>

  <div class="store-name"><?= htmlspecialchars($clinicName) ?></div>
  <div class="store-sub"><?= htmlspecialchars($clinicAddress ?? '') ?></div>
  <?php if (!empty($clinicPhone)): ?>
    <div class="store-sub">Ph: <?= htmlspecialchars($clinicPhone) ?></div>
  <?php endif; ?>

  <hr class="divider">

  <div class="bill-no">Bill #: <?= htmlspecialchars($bill['vBillNumber'] ?? '—') ?></div>
  <div class="row">
    <span class="lbl">Date</span>
    <span class="val"><?= date('d-M-Y H:i', strtotime($bill['dCreatedAt'] ?? 'now')) ?></span>
  </div>
  <div class="row">
    <span class="lbl">Customer</span>
    <span class="val"><?= htmlspecialchars($bill['vCustomerName'] ?? 'Walk-in') ?></span>
  </div>
  <?php if (!empty($bill['vCustomerPhone'])): ?>
  <div class="row">
    <span class="lbl">Phone</span>
    <span class="val"><?= htmlspecialchars($bill['vCustomerPhone']) ?></span>
  </div>
  <?php endif; ?>

  <hr class="divider">

  <?php foreach ($items as $i => $item): ?>
  <div class="item-name"><?= htmlspecialchars($item['vDrugName'] ?? $item['drug_name'] ?? '—') ?></div>
  <div class="row">
    <span class="lbl item-detail">
      Batch: <?= htmlspecialchars($item['vBatchNumber'] ?? '—') ?>
      &nbsp;Exp: <?= !empty($item['dExpiryDate']) ? date('M-y', strtotime($item['dExpiryDate'])) : '—' ?>
    </span>
    <span class="val"></span>
  </div>
  <div class="row">
    <span class="lbl item-detail">
      <?= number_format((float)($item['nQty'] ?? 0), 0) ?> x
      ₹<?= number_format((float)($item['nMrp'] ?? 0), 2) ?>
      <?php if (($item['nDiscountPct'] ?? 0) > 0): ?>
        (<?= $item['nDiscountPct'] ?>% off)
      <?php endif; ?>
    </span>
    <span class="val">₹<?= number_format((float)($item['nLineTotal'] ?? 0), 2) ?></span>
  </div>
  <?php endforeach; ?>

  <hr class="divider">

  <div class="row"><span class="lbl">Sub-total</span>
    <span class="val">₹<?= number_format((float)($bill['nSubTotal'] ?? 0), 2) ?></span></div>
  <?php if (($bill['nDiscountAmount'] ?? 0) > 0): ?>
  <div class="row"><span class="lbl">Discount</span>
    <span class="val">- ₹<?= number_format((float)$bill['nDiscountAmount'], 2) ?></span></div>
  <?php endif; ?>
  <div class="row"><span class="lbl">CGST</span>
    <span class="val">₹<?= number_format((float)($bill['nGstAmount'] ?? 0) / 2, 2) ?></span></div>
  <div class="row"><span class="lbl">SGST</span>
    <span class="val">₹<?= number_format((float)($bill['nGstAmount'] ?? 0) / 2, 2) ?></span></div>

  <hr class="divider-d">

  <div class="total-row">
    <span>GRAND TOTAL</span>
    <span>₹<?= number_format((float)($bill['nGrandTotal'] ?? 0), 2) ?></span>
  </div>

  <hr class="divider">

  <?php foreach ($payments as $p): ?>
  <div class="paid-row">
    <span><?= htmlspecialchars(strtoupper($p['nPaymentMode'] ?? '')) ?>
      <?= !empty($p['vReferenceNumber']) ? '(#'.$p['vReferenceNumber'].')' : '' ?>
    </span>
    <span>₹<?= number_format((float)($p['nAmountPaid'] ?? 0), 2) ?></span>
  </div>
  <?php endforeach; ?>

  <?php $pending = (float)($bill['nPendingAmount'] ?? 0); ?>
  <?php if (isset($amountGiven) && $amountGiven > 0.01): ?>
  <hr class="divider">
  <div class="paid-row"><span>Amount Given</span><span>₹<?= number_format($amountGiven, 2) ?></span></div>
  <?php if (isset($changeAmt) && $changeAmt > 0.01): ?>
  <div class="paid-row" style="font-weight:bold;color:#1a7a1a;">
    <span>Change Returned</span><span>₹<?= number_format($changeAmt, 2) ?></span>
  </div>
  <?php endif; ?>
  <?php endif; ?>
  <?php if ($pending > 0.01): ?>
  <div class="paid-row" style="color:red;font-weight:bold;">
    <span>Balance Due</span>
    <span>₹<?= number_format($pending, 2) ?></span>
  </div>
  <?php else: ?>
  <div style="text-align:center;font-weight:bold;margin-top:4px;">✓ PAID IN FULL</div>
  <?php endif; ?>

  <hr class="divider">

  <!-- Scan this at Returns to instantly retrieve this bill — encodes
       vBillBarcode (= vBillNumber) as Code128. -->
  <div class="bill-barcode">
    <svg id="bill-barcode-svg"></svg>
    <div style="font-size:10px;letter-spacing:1px;">SCAN FOR RETURNS / LOOKUP</div>
  </div>
  <script>
    (function () {
      var code = <?= json_encode($bill['vBillBarcode'] ?? $bill['vBillNumber'] ?? '') ?>;
      if (code && window.JsBarcode) {
        try {
          JsBarcode('#bill-barcode-svg', code, {
            format: 'CODE128', displayValue: true, fontSize: 12,
            height: 40, margin: 4
          });
        } catch (e) { /* unsupported chars — silently skip the graphic, bill # still printed above */ }
      }
    })();
  </script>

  <div class="thank-you">
    Thank you for your visit!<br>
    <small>Medicines sold cannot be returned — prescription required for Schedule H drugs.</small>
  </div>

  <button class="print-btn no-print" onclick="window.print()">🖨 Print Receipt</button>

</body>
</html>
