<?php
// app/Views/drug/edit.php
declare(strict_types=1);
$title  = 'Edit Drug';
$module = 'drug';
ob_start();
?>

<!-- Page header -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>">Home</a><span class="sep">›</span>
      <a href="<?= BASE_URL ?>/drug">Drug Master</a><span class="sep">›</span>
      <span>Edit</span>
    </div>
    <div class="pg-title">✏️ Edit — <?= htmlspecialchars($drug['vGenericName']) ?></div>
  </div>
</div>

<div id="js-err" class="errbx" style="display:none" role="alert"></div>
<div id="js-dup" class="warnbx" style="display:none" role="alert">⚠ <span id="js-dup-msg"></span></div>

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
               required maxlength="255" autocomplete="off"
               value="<?= htmlspecialchars($drug['vGenericName'] ?? '') ?>">
      </div>
      <div class="fg-0">
        <label class="fl" for="vBrandName">Brand Name</label>
        <input type="text" id="vBrandName" name="vBrandName" class="fi" maxlength="255"
               list="dl-brands" autocomplete="off"
               value="<?= htmlspecialchars($drug['vBrandName'] ?? '') ?>">
        <datalist id="dl-brands"></datalist>
      </div>
    </div>
    <div class="frow fg">
      <div class="fg-0">
        <label class="fl" for="vManufacturer">Manufacturer</label>
        <input type="text" id="vManufacturer" name="vManufacturer" class="fi" maxlength="255"
               list="dl-manufacturers" autocomplete="off"
               value="<?= htmlspecialchars($drug['vManufacturer'] ?? '') ?>">
        <datalist id="dl-manufacturers"></datalist>
      </div>
      <div class="fg-0">
        <label class="fl" for="vDosageForm">Dosage Form<span class="req">*</span></label>
        <select id="vDosageForm" name="vDosageForm" class="fi fsel" required>
          <option value="">— Select Form —</option>
          <?php foreach ($dosageForms as $f): ?>
            <option value="<?= $f['vFormCode'] ?>"
              <?= ($drug['vDosageForm'] ?? '') === $f['vFormCode'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($f['vFormLabel']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="frow3 fg">
      <div class="fg-0">
        <label class="fl" for="vStrength">Strength<span class="req">*</span></label>
        <input type="text" id="vStrength" name="vStrength" class="fi" required maxlength="100"
               value="<?= htmlspecialchars($drug['vStrength'] ?? '') ?>">
      </div>
      <div class="fg-0">
        <label class="fl" for="vPackSize">Pack Size</label>
        <input type="text" id="vPackSize" name="vPackSize" class="fi" maxlength="100"
               value="<?= htmlspecialchars($drug['vPackSize'] ?? '') ?>">
      </div>
      <div class="fg-0">
        <label class="fl" for="dMfgDate">Mfg Date</label>
        <input type="date" id="dMfgDate" name="dMfgDate" class="fi"
               value="<?= htmlspecialchars($drug['dMfgDate'] ?? '') ?>">
      </div>
    </div>
    <div class="fg-0">
      <label class="fl" for="vComposition">Composition</label>
      <textarea id="vComposition" name="vComposition" class="fi"
                rows="2" maxlength="2000"><?= htmlspecialchars($drug['vComposition'] ?? '') ?></textarea>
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
        <select id="vSchedule" name="vSchedule" class="fi fsel" required>
          <option value="">— Select —</option>
          <?php foreach ($schedules as $s): ?>
            <option value="<?= $s['vScheduleCode'] ?>"
              <?= ($drug['vSchedule'] ?? '') === $s['vScheduleCode'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($s['vScheduleCode']) ?> — <?= htmlspecialchars($s['vScheduleLabel']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fg-0">
        <label class="fl" for="vHsnCode">HSN Code<span class="req">*</span></label>
        <input type="text" id="vHsnCode" name="vHsnCode" class="fi"
               required maxlength="8" pattern="\d{8}" inputmode="numeric"
               value="<?= htmlspecialchars($drug['vHsnCode'] ?? '') ?>">
        <div class="fi-hint">8-digit numeric</div>
      </div>
    </div>

    <!-- Row 1b: Barcode / GTIN (scan with a barcode reader, or type manually) -->
    <div class="frow fg">
      <div class="fg-0">
        <label class="fl" for="vBarcode">Barcode / GTIN</label>
        <input type="text" id="vBarcode" name="vBarcode" class="fi"
               maxlength="64" placeholder="Scan with barcode reader or type the code"
               autocomplete="off"
               value="<?= htmlspecialchars($drug['vBarcode'] ?? '') ?>">
        <div class="fi-hint">Scan the pack's barcode (1D EAN/UPC) or 2D GS1 DataMatrix — the GTIN portion is captured here and used to find this drug instantly at billing/purchase.</div>
      </div>
      <div class="fg-0">
        <label class="fl" for="vBarcodeType">Barcode Type</label>
        <?php $bt = $drug['vBarcodeType'] ?? ''; ?>
        <select id="vBarcodeType" name="vBarcodeType" class="fi fsel">
          <option value="" <?= $bt === '' ? 'selected' : '' ?>>— Auto-detect on scan —</option>
          <option value="EAN13" <?= $bt === 'EAN13' ? 'selected' : '' ?>>EAN-13</option>
          <option value="UPC" <?= $bt === 'UPC' ? 'selected' : '' ?>>UPC</option>
          <option value="CODE128" <?= $bt === 'CODE128' ? 'selected' : '' ?>>Code128</option>
          <option value="GS1_DATAMATRIX" <?= $bt === 'GS1_DATAMATRIX' ? 'selected' : '' ?>>GS1 DataMatrix (2D)</option>
          <option value="QR" <?= $bt === 'QR' ? 'selected' : '' ?>>QR Code</option>
          <option value="OTHER" <?= $bt === 'OTHER' ? 'selected' : '' ?>>Other</option>
        </select>
      </div>
    </div>

    <!-- Row 2: Drug Licence (conditional) | Reorder Level (always) -->
    <div class="frow fg">
      <div class="fg-0" id="lic-grp" style="display:none">
        <label class="fl" for="vDrugLicenceNo">Drug Licence No<span class="req">*</span></label>
        <input type="text" id="vDrugLicenceNo" name="vDrugLicenceNo" class="fi" maxlength="100"
               value="<?= htmlspecialchars($drug['vDrugLicenceNo'] ?? '') ?>">
        <div class="fi-hint">Mandatory for H1 and X</div>
      </div>
      <div class="fg-0" id="reorder-grp">
        <label class="fl" for="nReorderLevel">Reorder Level (units)</label>
        <input type="number" id="nReorderLevel" name="nReorderLevel" class="fi"
               min="1" step="1" inputmode="numeric"
               value="<?= htmlspecialchars((string)($drug['nReorderLevel'] ?? 10)) ?>">
        <div class="fi-hint">Min stock before low-stock alert triggers</div>
      </div>
    </div>

    <!-- Row 3: Drug Flags (3 checkboxes) -->
    <div class="fg-0">
      <label class="fl">Drug Flags</label>
      <div class="radio-row">
        <label class="radio-opt">
          <input type="checkbox" name="nIsNarcotic" id="nIsNarcotic" value="1"
                 <?= !empty($drug['nIsNarcotic']) ? 'checked' : '' ?>>
          💊 Narcotic / NRx (NDPS)
        </label>
        <label class="radio-opt">
          <input type="checkbox" name="nColdChain" id="nColdChain" value="1"
                 <?= !empty($drug['nColdChain']) ? 'checked' : '' ?>>
          ❄️ Cold Chain Required
        </label>
        <label class="radio-opt">
          <input type="checkbox" name="nDpcoControlled" id="nDpcoControlled" value="1"
                 <?= !empty($drug['nDpcoControlled']) ? 'checked' : '' ?>>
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
               required min="0.01" step="0.01" inputmode="decimal"
               value="<?= htmlspecialchars($drug['nMRP'] ?? '') ?>">
      </div>
      <div class="fg-0">
        <label class="fl" for="nPurchaseRate">Purchase Rate (₹)</label>
        <input type="number" id="nPurchaseRate" name="nPurchaseRate" class="fi"
               min="0" step="0.01" inputmode="decimal"
               value="<?= htmlspecialchars($drug['nPurchaseRate'] ?? '0') ?>">
      </div>
      <div class="fg-0">
        <label class="fl" for="nSellingPrice">Selling Price (₹)</label>
        <input type="number" id="nSellingPrice" name="nSellingPrice" class="fi"
               min="0" step="0.01" inputmode="decimal"
               value="<?= htmlspecialchars($drug['nSellingPrice'] ?? '0') ?>">
      </div>
    </div>
    <div class="fg-0">
      <label class="fl">GST %<span class="req">*</span></label>
      <div class="radio-row">
        <?php foreach ([0, 5, 12, 18] as $rate): ?>
          <label class="radio-opt">
            <input type="radio" name="nGstPct" value="<?= $rate ?>"
                   <?= (int)($drug['nGstPct'] ?? 5) === $rate ? 'checked' : '' ?>>
            <?= $rate ?>%
          </label>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<!-- Actions -->
<div class="ani" style="display:flex;gap:8px;padding-bottom:24px;animation-delay:.18s">
  <a href="<?= BASE_URL ?>/drug" class="btn btns">← Cancel</a>
  <button type="button" id="js-save" class="btn btnp">💾 Update Drug</button>
</div>

<script>
(function () {
  var DRUG_ID = <?= (int)$drug['nId'] ?>, LICENCE = ['H1', 'X'], dupT;

  function scheduleChange() {
    var v = document.getElementById('vSchedule').value;
    var g = document.getElementById('lic-grp'), i = document.getElementById('vDrugLicenceNo');
    if (LICENCE.indexOf(v) !== -1) { g.style.display = ''; i.required = true; }
    else { g.style.display = 'none'; i.required = false; }
  }
  document.getElementById('vSchedule').addEventListener('change', scheduleChange);
  scheduleChange(); // apply on load

  /* Barcode field — auto-detect a 2D GS1 DataMatrix scan and pull out the
     GTIN (AI 01) for storage/lookup; flags the symbology type. Mirrors
     the same logic in create.php. */
  function parseGs1Gtin(raw) {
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

  document.getElementById('nMRP').addEventListener('blur', function () {
    if (!this.value || parseFloat(this.value) <= 0) showErr('MRP must be greater than zero.');
  });

  // ── Brand / Manufacturer autocomplete ─────────────────────────────────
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
        .catch(function () { /* silent fail */ });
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
        + '&strength=' + encodeURIComponent(s) + '&form=' + encodeURIComponent(f)
        + '&exclude_id=' + DRUG_ID)
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.duplicate) {
        document.getElementById('js-dup-msg').textContent = 'Another drug with this Generic Name, Strength and Form already exists.';
        box.style.display = '';
      } else { box.style.display = 'none'; }
    });
  }
  ['vGenericName','vStrength','vDosageForm'].forEach(function (id) {
    document.getElementById(id).addEventListener('input',  function () { clearTimeout(dupT); dupT = setTimeout(dupCheck, 500); });
    document.getElementById(id).addEventListener('change', function () { clearTimeout(dupT); dupT = setTimeout(dupCheck, 500); });
  });

  function showErr(msg) {
    var b = document.getElementById('js-err'); b.textContent = '❌ ' + msg; b.style.display = '';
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
    fetch(BASE_URL + '/drug/' + DRUG_ID + '/update', {
      method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) { return r.json(); }).then(function (res) {
      btn.disabled = false; btn.textContent = '💾 Update Drug';
      if (res.success) {
        toast('✅ Drug updated', 'ok');
        setTimeout(function () { window.location.href = BASE_URL + '/drug'; }, 1000);
      } else { showErr(res.errors ? res.errors.join(' · ') : 'Update failed.'); }
    }).catch(function () { btn.disabled = false; btn.textContent = '💾 Update Drug'; showErr('Network error.'); });
  });
}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
