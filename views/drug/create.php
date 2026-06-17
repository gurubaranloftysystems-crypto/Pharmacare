<?php
// app/Views/drug/create.php
declare(strict_types=1);
$title  = 'Add Drug';
$module = 'drug';
ob_start();
?>

<!-- Page header -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>">Home</a><span class="sep">›</span>
      <a href="<?= BASE_URL ?>/drug">Drug Master</a><span class="sep">›</span>
      <span>Add Drug</span>
    </div>
    <div class="pg-title">➕ Add Drug</div>
  </div>
</div>

<!-- Error / Duplicate alerts -->
<div id="js-err" class="errbx" style="display:none" role="alert"></div>
<div id="js-dup" class="warnbx" style="display:none" role="alert">
  ⚠ <span id="js-dup-msg"></span>
</div>

<!-- ── Section 1: Basic Information ──────────────────────────────────── -->
<div class="mcard ani" style="animation-delay:.06s">
  <div class="mchd">
    <span aria-hidden="true">📋</span>
    <span class="mcttl">Basic Information</span>
  </div>
  <div class="card-body">
    <div class="frow fg">
      <div class="fg-0">
        <label class="fl" for="vGenericName">Generic Name<span class="req">*</span></label>
        <input type="text" id="vGenericName" name="vGenericName" class="fi"
               required maxlength="255" placeholder="e.g. Amoxicillin"
               autocomplete="off" aria-required="true">
      </div>
      <div class="fg-0">
        <label class="fl" for="vBrandName">Brand Name</label>
        <input type="text" id="vBrandName" name="vBrandName" class="fi"
               maxlength="255" placeholder="e.g. Augmentin"
               list="dl-brands" autocomplete="off">
        <datalist id="dl-brands"></datalist>
      </div>
    </div>
    <div class="frow fg">
      <div class="fg-0">
        <label class="fl" for="vManufacturer">Manufacturer</label>
        <input type="text" id="vManufacturer" name="vManufacturer" class="fi"
               maxlength="255" placeholder="e.g. Cipla Ltd."
               list="dl-manufacturers" autocomplete="off">
        <datalist id="dl-manufacturers"></datalist>
      </div>
      <div class="fg-0">
        <label class="fl" for="vDosageForm">Dosage Form<span class="req">*</span></label>
        <select id="vDosageForm" name="vDosageForm" class="fi fsel"
                required aria-required="true">
          <option value="">— Select Form —</option>
          <?php foreach ($dosageForms as $f): ?>
            <option value="<?= $f['vFormCode'] ?>"><?= htmlspecialchars($f['vFormLabel']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="frow3 fg">
      <div class="fg-0">
        <label class="fl" for="vStrength">Strength<span class="req">*</span></label>
        <input type="text" id="vStrength" name="vStrength" class="fi"
               required maxlength="100" placeholder="e.g. 500mg" aria-required="true">
      </div>
      <div class="fg-0">
        <label class="fl" for="vPackSize">Pack Size</label>
        <input type="text" id="vPackSize" name="vPackSize" class="fi"
               maxlength="100" placeholder="e.g. 10 tabs/strip">
      </div>
      <div class="fg-0">
        <label class="fl" for="dMfgDate">Mfg Date</label>
        <input type="date" id="dMfgDate" name="dMfgDate" class="fi">
      </div>
    </div>
    <div class="fg-0">
      <label class="fl" for="vComposition">Composition</label>
      <textarea id="vComposition" name="vComposition" class="fi"
                rows="2" maxlength="2000"
                placeholder="Active ingredients, salts…"></textarea>
    </div>
  </div>
</div>

<!-- ── Section 2: Classification & Compliance ─────────────────────── -->
<div class="mcard ani" style="animation-delay:.1s">
  <div class="mchd">
    <span aria-hidden="true">🔐</span>
    <span class="mcttl">Classification &amp; Compliance</span>
  </div>
  <div class="card-body">
    <!-- Row 1: Schedule | HSN Code -->
    <div class="frow fg">
      <div class="fg-0">
        <label class="fl" for="vSchedule">Schedule<span class="req">*</span></label>
        <select id="vSchedule" name="vSchedule" class="fi fsel"
                required aria-required="true">
          <option value="">— Select —</option>
          <?php foreach ($schedules as $s): ?>
            <option value="<?= $s['vScheduleCode'] ?>">
              <?= htmlspecialchars($s['vScheduleCode']) ?> — <?= htmlspecialchars($s['vScheduleLabel']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fg-0">
        <label class="fl" for="vHsnCode">HSN Code<span class="req">*</span></label>
        <input type="text" id="vHsnCode" name="vHsnCode" class="fi"
               required maxlength="8" pattern="\d{8}"
               placeholder="30049099" aria-required="true"
               inputmode="numeric">
        <div class="fi-hint">8-digit numeric HSN code</div>
      </div>
    </div>

    <!-- Row 1b: Barcode / GTIN (scan with a barcode reader, or type manually) -->
    <div class="frow fg">
      <div class="fg-0">
        <label class="fl" for="vBarcode">Barcode / GTIN</label>
        <input type="text" id="vBarcode" name="vBarcode" class="fi"
               maxlength="64" placeholder="Scan with barcode reader or type the code"
               autocomplete="off">
        <div class="fi-hint">Scan the pack's barcode (1D EAN/UPC) or 2D GS1 DataMatrix — the GTIN portion is captured here and used to find this drug instantly at billing/purchase.</div>
      </div>
      <div class="fg-0">
        <label class="fl" for="vBarcodeType">Barcode Type</label>
        <select id="vBarcodeType" name="vBarcodeType" class="fi fsel">
          <option value="">— Auto-detect on scan —</option>
          <option value="EAN13">EAN-13</option>
          <option value="UPC">UPC</option>
          <option value="CODE128">Code128</option>
          <option value="GS1_DATAMATRIX">GS1 DataMatrix (2D)</option>
          <option value="QR">QR Code</option>
          <option value="OTHER">Other</option>
        </select>
      </div>
    </div>

    <!-- Row 2: Drug Licence (conditional) | Reorder Level (always) -->
    <div class="frow fg">
      <div class="fg-0" id="lic-grp" style="display:none">
        <label class="fl" for="vDrugLicenceNo">Drug Licence No<span class="req">*</span></label>
        <input type="text" id="vDrugLicenceNo" name="vDrugLicenceNo" class="fi"
               maxlength="100" placeholder="Licence number">
        <div class="fi-hint">Mandatory for Schedule H1 and X</div>
      </div>
      <div class="fg-0" id="reorder-grp">
        <label class="fl" for="nReorderLevel">Reorder Level (units)</label>
        <input type="number" id="nReorderLevel" name="nReorderLevel" class="fi"
               min="1" step="1" value="10" inputmode="numeric"
               placeholder="e.g. 10">
        <div class="fi-hint">Min stock before low-stock alert triggers</div>
      </div>
    </div>

    <!-- Row 3: Drug Flags (3 checkboxes) -->
    <div class="fg-0">
      <label class="fl">Drug Flags</label>
      <div class="radio-row">
        <label class="radio-opt">
          <input type="checkbox" name="nIsNarcotic" id="nIsNarcotic" value="1">
          💊 Narcotic / NRx (NDPS)
        </label>
        <label class="radio-opt">
          <input type="checkbox" name="nColdChain" id="nColdChain" value="1">
          ❄️ Cold Chain Required
        </label>
        <label class="radio-opt">
          <input type="checkbox" name="nDpcoControlled" id="nDpcoControlled" value="1">
          🏷️ DPCO Price Controlled
        </label>
      </div>
      <div class="fi-hint">Check all that apply. These control compliance alerts and billing rules.</div>
    </div>
  </div>
</div>

<!-- ── Section 3: Pricing & Tax ──────────────────────────────────────── -->
<div class="mcard ani" style="animation-delay:.14s">
  <div class="mchd">
    <span aria-hidden="true">💰</span>
    <span class="mcttl">Pricing &amp; Tax</span>
  </div>
  <div class="card-body">
    <div class="frow3 fg">
      <div class="fg-0">
        <label class="fl" for="nMRP">MRP (₹)<span class="req">*</span></label>
        <input type="number" id="nMRP" name="nMRP" class="fi"
               required min="0.01" step="0.01" placeholder="0.00"
               inputmode="decimal" aria-required="true">
      </div>
      <div class="fg-0">
        <label class="fl" for="nPurchaseRate">Purchase Rate (₹)</label>
        <input type="number" id="nPurchaseRate" name="nPurchaseRate" class="fi"
               min="0" step="0.01" value="0" inputmode="decimal">
      </div>
      <div class="fg-0">
        <label class="fl" for="nSellingPrice">Selling Price (₹)</label>
        <input type="number" id="nSellingPrice" name="nSellingPrice" class="fi"
               min="0" step="0.01" value="0" inputmode="decimal">
      </div>
    </div>
    <div class="fg-0">
      <label class="fl">GST %<span class="req">*</span></label>
      <div class="radio-row">
        <?php foreach ([0, 5, 12, 18] as $rate): ?>
          <label class="radio-opt">
            <input type="radio" name="nGstPct" value="<?= $rate ?>"
                   <?= $rate === 5 ? 'checked' : '' ?>>
            <?= $rate ?>%
          </label>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<!-- ── Form actions ───────────────────────────────────────────────────── -->
<div class="ani" style="display:flex;gap:8px;padding-bottom:24px;animation-delay:.18s">
  <a href="<?= BASE_URL ?>/drug" class="btn btns">← Cancel</a>
  <button type="button" id="js-save" class="btn btnp">💾 Save Drug</button>
</div>

<script>
(function () {
  var LICENCE = ['H1', 'X'], dupT;

  function scheduleChange() {
    var v = document.getElementById('vSchedule').value;
    var g = document.getElementById('lic-grp');
    var i = document.getElementById('vDrugLicenceNo');
    if (LICENCE.indexOf(v) !== -1) { g.style.display = ''; i.required = true; }
    else { g.style.display = 'none'; i.required = false; i.value = ''; }
  }
  document.getElementById('vSchedule').addEventListener('change', scheduleChange);

  /* Barcode field — auto-detect a 2D GS1 DataMatrix scan (concatenated AIs
     like "010123456789012817260131102501ABC123") and pull out just the
     GTIN (AI 01) for storage/lookup, while flagging the type. A plain 1D
     scan or manual typed code is stored as-is. Scanners emit characters
     fast; we don't need timing tricks here since we just inspect the
     final pasted/typed value on blur/change. */
  function parseGs1Gtin(raw) {
    // FNC1 (GS, \x1D) sometimes prefixes/separates AIs — strip it
    var s = String(raw).replace(/\x1D/g, '');
    var m = s.match(/^01(\d{14})/) || s.match(/\(01\)(\d{14})/);
    return m ? m[1] : null;
  }
  function barcodeChange() {
    var f = document.getElementById('vBarcode');
    var t = document.getElementById('vBarcodeType');
    var raw = f.value.trim();
    if (!raw) return;
    var gtin = parseGs1Gtin(raw);
    if (gtin) {
      f.value = gtin;
      if (!t.value) t.value = 'GS1_DATAMATRIX';
    } else if (!t.value) {
      t.value = raw.length === 13 ? 'EAN13' : (raw.length === 12 ? 'UPC' : 'CODE128');
    }
  }
  document.getElementById('vBarcode').addEventListener('change', barcodeChange);

  function validatePricing() {
    var mrp  = parseFloat(document.getElementById('nMRP').value)           || 0;
    var pur  = parseFloat(document.getElementById('nPurchaseRate').value)  || 0;
    var sell = parseFloat(document.getElementById('nSellingPrice').value)  || 0;

    if (mrp > 0 && sell > 0 && sell > mrp) {
      return 'Selling Price (₹' + sell.toFixed(2) + ') cannot exceed MRP (₹' + mrp.toFixed(2) + ').';
    }
    if (pur > 0 && sell > 0 && pur > sell) {
      return 'Purchase Rate (₹' + pur.toFixed(2) + ') cannot exceed Selling Price (₹' + sell.toFixed(2) + ').';
    }
    if (pur > 0 && mrp > 0 && pur > mrp) {
      return 'Purchase Rate (₹' + pur.toFixed(2) + ') cannot exceed MRP (₹' + mrp.toFixed(2) + ').';
    }
    return null;
  }

  document.getElementById('nMRP').addEventListener('blur', function () {
    if (!this.value || parseFloat(this.value) <= 0) { showErr('MRP must be greater than zero for active drugs.'); return; }
    var err = validatePricing(); if (err) showErr(err);
  });
  document.getElementById('nPurchaseRate').addEventListener('blur', function () {
    var err = validatePricing(); if (err) showErr(err);
  });
  document.getElementById('nSellingPrice').addEventListener('blur', function () {
    var err = validatePricing(); if (err) showErr(err);
  });

  // ── Brand / Manufacturer autocomplete (HTML5 datalist) ─────────────────
  function bindAutocomplete(inputId, datalistId, endpoint) {
    var input    = document.getElementById(inputId);
    var datalist = document.getElementById(datalistId);
    var timer    = null;
    var lastQ    = '';

    input.addEventListener('input', function () {
      var q = this.value.trim();
      if (q === lastQ) return;
      lastQ = q;
      clearTimeout(timer);
      if (q.length < 1) { datalist.innerHTML = ''; return; }
      timer = setTimeout(function () {
        fetch(BASE_URL + endpoint + '?q=' + encodeURIComponent(q) + '&limit=10', {
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res || !res.success) return;
          datalist.innerHTML = '';
          (res.data || []).forEach(function (v) {
            var o = document.createElement('option');
            o.value = v;
            datalist.appendChild(o);
          });
        })
        .catch(function () { /* silent fail — autocomplete is non-critical */ });
      }, 250);
    });
  }
  bindAutocomplete('vBrandName',    'dl-brands',        '/drug/search-brands');
  bindAutocomplete('vManufacturer', 'dl-manufacturers', '/drug/search-manufacturers');

  function dupCheck() {
    var g = document.getElementById('vGenericName').value.trim();
    var s = document.getElementById('vStrength').value.trim();
    var f = document.getElementById('vDosageForm').value;
    var box = document.getElementById('js-dup');
    if (!g || !s || !f) { box.style.display = 'none'; return; }
    fetch(BASE_URL + '/drug/check-duplicate?generic=' + encodeURIComponent(g)
      + '&strength=' + encodeURIComponent(s) + '&form=' + encodeURIComponent(f))
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.duplicate) {
        document.getElementById('js-dup-msg').textContent =
          'A drug with this Generic Name, Strength and Form already exists. Please verify before saving.';
        box.style.display = '';
      } else { box.style.display = 'none'; }
    });
  }
  ['vGenericName','vStrength','vDosageForm'].forEach(function (id) {
    document.getElementById(id).addEventListener('input',  function () { clearTimeout(dupT); dupT = setTimeout(dupCheck, 500); });
    document.getElementById(id).addEventListener('change', function () { clearTimeout(dupT); dupT = setTimeout(dupCheck, 500); });
  });

  function showErr(msg) {
    var b = document.getElementById('js-err');
    b.textContent = '❌ ' + msg; b.style.display = '';
    b.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  document.getElementById('js-save').addEventListener('click', function () {
    document.getElementById('js-err').style.display = 'none';

    // Reorder Level validation
    var reorder = parseInt(document.getElementById('nReorderLevel').value, 10);
    if (isNaN(reorder) || reorder < 1) {
      showErr('Reorder Level must be a positive whole number.');
      return;
    }

    var pErr = validatePricing();
    if (pErr) { showErr(pErr); return; }

    var data = new FormData();
    document.querySelectorAll('[name]').forEach(function (el) {
      if (el.type === 'radio' && !el.checked) return;
      if (el.type === 'checkbox' && !el.checked) return;
      if (['INPUT','SELECT','TEXTAREA'].indexOf(el.tagName) !== -1) data.append(el.name, el.value);
    });

    // Explicitly send 0 for unchecked flag checkboxes
    ['nIsNarcotic', 'nColdChain', 'nDpcoControlled'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el && !el.checked) data.append(id, '0');
    });

    var btn = this; btn.disabled = true; btn.textContent = '⏳ Saving…';
    fetch(BASE_URL + '/drug/store', {
      method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) { return r.json(); }).then(function (res) {
      btn.disabled = false; btn.textContent = '💾 Save Drug';
      if (res.success) {
        toast('✅ Drug saved successfully', 'ok');
        setTimeout(function () { window.location.href = BASE_URL + '/drug'; }, 1000);
      } else { showErr(res.errors ? res.errors.join(' · ') : 'Save failed. Please check the form.'); }
    }).catch(function () { btn.disabled = false; btn.textContent = '💾 Save Drug'; showErr('Network error. Please try again.'); });
  });
}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
