<?php
// Views/supplier/form.php
declare(strict_types=1);

$isEdit = !empty($supplier);
$title  = $isEdit ? 'Edit Supplier' : 'Add Supplier';
$module = 'supplier';
ob_start();

// ── Safe defaults ─────────────────────────────────────────────────────────
$errors   = $errors   ?? [];
$old      = $old      ?? [];
$supplier = $supplier ?? [];

// Helper: field value — old input wins (re-render after error), then existing supplier, then empty
$val = static function(string $key, string $default = '') use ($old, $supplier): string {
    if (isset($old[$key]) && $old[$key] !== '') return htmlspecialchars((string) $old[$key]);
    if (isset($supplier[$key]) && $supplier[$key] !== null) return htmlspecialchars((string) $supplier[$key]);
    return htmlspecialchars($default);
};

// Helper: inline field error
$err = static function(string $key) use ($errors): string {
    if (empty($errors[$key])) return '';
    return '<div class="field-err" style="color:var(--err);font-size:11px;margin-top:3px">⚠ '
         . htmlspecialchars($errors[$key]) . '</div>';
};

$formAction = $isEdit
    ? BASE_URL . '/supplier/' . (int) $supplier['nId'] . '/update'
    : BASE_URL . '/supplier/store';
?>

<!-- ── Page header ────────────────────────────────────────────────────── -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>">Home</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/supplier">Suppliers</a>
      <span class="sep">›</span>
      <span><?= $isEdit ? 'Edit' : 'Add Supplier' ?></span>
    </div>
    <div class="pg-title">
      🏭 <?= $isEdit ? 'Edit Supplier' : 'Add Supplier' ?>
      <span class="pg-tag">PM-02</span>
      <?php if ($isEdit): ?>
        <span class="ast <?= (int)$supplier['nStatus'] === 1 ? 'ci' : 'cd' ?>">
          <?= (int)$supplier['nStatus'] === 1 ? 'Active' : 'Inactive' ?>
        </span>
      <?php endif; ?>
    </div>
  </div>
  <div style="display:flex;gap:6px;align-items:flex-end">
    <a href="<?= BASE_URL ?>/supplier" class="btn btns">← Back to List</a>
  </div>
</div>

<!-- ── Global error banner ────────────────────────────────────────────── -->
<?php if (!empty($errors['_'])): ?>
  <div class="errbx ani" style="margin-bottom:12px">
    ⚠ <?= htmlspecialchars($errors['_']) ?>
  </div>
<?php endif; ?>

<?php if (!empty($errors) && empty($errors['_'])): ?>
  <div class="errbx ani" style="margin-bottom:12px">
    ⚠ Please fix the errors below before saving.
  </div>
<?php endif; ?>

<!-- ── Form ───────────────────────────────────────────────────────────── -->
<form method="POST" action="<?= $formAction ?>" id="supplier-form" novalidate autocomplete="off">
  <input type="hidden" name="csrf_token" value="<?= CSRF_TOKEN ?>">

  <div style="display:flex;flex-direction:column;gap:13px">

    <!-- ══ Section 1: Basic Info ══════════════════════════════════════ -->
    <div class="mcard ani" style="animation-delay:.04s">
      <div class="mchd">
        <span class="mcttl">👤 Basic Information</span>
      </div>
      <div class="card-body">

        <div class="frow">
          <!-- Supplier Name -->
          <div class="fg" style="flex:2">
            <label class="fl" for="vSupplierName">
              Supplier Name <span class="req">*</span>
            </label>
            <input type="text" id="vSupplierName" name="vSupplierName"
                   class="fi" <?= isset($errors['vSupplierName']) ? 'style="border-color:var(--err)"' : '' ?>
                   value="<?= $val('vSupplierName') ?>"
                   placeholder="Full legal company name"
                   maxlength="255"
                   required
                   aria-required="true">
            <?= $err('vSupplierName') ?>
          </div>

          <!-- Contact Person -->
          <div class="fg" style="flex:1">
            <label class="fl" for="vContactPerson">Contact Person</label>
            <input type="text" id="vContactPerson" name="vContactPerson"
                   class="fi"
                   value="<?= $val('vContactPerson') ?>"
                   placeholder="Sales rep name"
                   maxlength="150">
            <?= $err('vContactPerson') ?>
          </div>
        </div>

        <div class="frow">
          <!-- Phone -->
          <div class="fg">
            <label class="fl" for="vPhone">
              Phone <span class="req">*</span>
              <span style="font-size:10px;color:var(--tx3)">(10-digit)</span>
            </label>
            <input type="tel" id="vPhone" name="vPhone"
                   class="fi" <?= isset($errors['vPhone']) ? 'style="border-color:var(--err)"' : '' ?>
                   value="<?= $val('vPhone') ?>"
                   placeholder="9876543210"
                   maxlength="15"
                   required
                   aria-required="true">
            <?= $err('vPhone') ?>
          </div>

          <!-- Alternate Phone -->
          <div class="fg">
            <label class="fl" for="vAlternatePhone">Alternate Phone
              <span style="font-size:10px;color:var(--tx3)">(optional)</span>
            </label>
            <input type="tel" id="vAlternatePhone" name="vAlternatePhone"
                   class="fi" <?= isset($errors['vAlternatePhone']) ? 'style="border-color:var(--err)"' : '' ?>
                   value="<?= $val('vAlternatePhone') ?>"
                   placeholder="Optional"
                   maxlength="15">
            <?= $err('vAlternatePhone') ?>
          </div>

          <!-- Email -->
          <div class="fg">
            <label class="fl" for="vEmail">Email
              <span style="font-size:10px;color:var(--tx3)">(for PO dispatch)</span>
            </label>
            <input type="email" id="vEmail" name="vEmail"
                   class="fi"
                   value="<?= $val('vEmail') ?>"
                   placeholder="supplier@example.com"
                   maxlength="150">
            <?= $err('vEmail') ?>
          </div>
        </div>

      </div>
    </div>

    <!-- ══ Section 2: Address ═════════════════════════════════════════ -->
    <div class="mcard ani" style="animation-delay:.07s">
      <div class="mchd">
        <span class="mcttl">📍 Address</span>
        <span style="font-size:11px;color:var(--tx3);margin-left:8px">Optional</span>
      </div>
      <div class="card-body">

        <div class="fg">
          <label class="fl" for="vAddress">Street Address</label>
          <textarea id="vAddress" name="vAddress"
                    class="fi" rows="2"
                    placeholder="Building, street, area"><?= $val('vAddress') ?></textarea>
        </div>

        <div class="frow">
          <div class="fg">
            <label class="fl" for="vCity">City</label>
            <input type="text" id="vCity" name="vCity"
                   class="fi"
                   value="<?= $val('vCity') ?>"
                   placeholder="Mumbai"
                   maxlength="100">
          </div>
          <div class="fg">
            <label class="fl" for="vState">State
              <span style="font-size:10px;color:var(--tx3)">(affects IGST/CGST)</span>
            </label>
            <input type="text" id="vState" name="vState"
                   class="fi"
                   value="<?= $val('vState') ?>"
                   placeholder="Maharashtra"
                   maxlength="100">
          </div>
          <div class="fg">
            <label class="fl" for="vPincode">Pincode</label>
            <input type="text" id="vPincode" name="vPincode"
                   class="fi"
                   value="<?= $val('vPincode') ?>"
                   placeholder="400001"
                   maxlength="10">
          </div>
        </div>

      </div>
    </div>

    <!-- ══ Section 3: Compliance ══════════════════════════════════════ -->
    <div class="mcard ani" style="animation-delay:.10s">
      <div class="mchd">
        <span class="mcttl">📋 Compliance</span>
      </div>
      <div class="card-body">

        <div class="frow">

          <!-- Drug Licence — MANDATORY -->
          <div class="fg" style="flex:2">
            <label class="fl" for="vDrugLicenceNo">
              Drug Licence Number <span class="req">*</span>
            </label>
            <input type="text" id="vDrugLicenceNo" name="vDrugLicenceNo"
                   class="fi" <?= isset($errors['vDrugLicenceNo']) ? 'style="border-color:var(--err)"' : '' ?>
                   value="<?= $val('vDrugLicenceNo') ?>"
                   placeholder="e.g. MH-MUM-123456"
                   maxlength="100"
                   required
                   aria-required="true">
            <div style="font-size:10px;color:var(--tx3);margin-top:3px">
              Required — no purchase can be entered without a valid drug licence on record.
            </div>
            <?= $err('vDrugLicenceNo') ?>
          </div>

          <!-- PAN -->
          <div class="fg">
            <label class="fl" for="vPanNo">
              PAN Number
              <span style="font-size:10px;color:var(--tx3)">(optional)</span>
            </label>
            <input type="text" id="vPanNo" name="vPanNo"
                   class="fi" <?= isset($errors['vPanNo']) ? 'style="border-color:var(--err)"' : '' ?>
                   value="<?= $val('vPanNo') ?>"
                   placeholder="AAAAA0000A"
                   maxlength="10"
                   style="text-transform:uppercase"
                   oninput="this.value=this.value.toUpperCase()">
            <div style="font-size:10px;color:var(--tx3);margin-top:3px">Format: AAAAA0000A</div>
            <?= $err('vPanNo') ?>
          </div>

        </div>

        <!-- GSTIN — with inline JS validator -->
        <div class="fg">
          <label class="fl" for="vGstin">
            GSTIN
            <span style="font-size:10px;color:var(--tx3)">(optional)</span>
          </label>
          <div style="position:relative">
            <input type="text" id="vGstin" name="vGstin"
                   class="fi" <?= isset($errors['vGstin']) ? 'style="border-color:var(--err)"' : '' ?>
                   value="<?= $val('vGstin') ?>"
                   placeholder="22AAAAA0000A1Z5"
                   maxlength="15"
                   style="text-transform:uppercase;padding-right:120px"
                   oninput="this.value=this.value.toUpperCase();validateGstin(this.value)">
            <!-- Inline format feedback badge -->
            <span id="gstin-badge"
                  style="position:absolute;right:10px;top:50%;transform:translateY(-50%);
                         font-size:10px;padding:2px 8px;border-radius:10px;display:none">
            </span>
          </div>
          <div style="font-size:10px;color:var(--tx3);margin-top:3px">
            Format: 22AAAAA0000A1Z5 &nbsp;·&nbsp; State code + PAN + entity code + Z + check digit
          </div>
          <?= $err('vGstin') ?>
        </div>

      </div>
    </div>

    <!-- ══ Section 4: Credit Terms ════════════════════════════════════ -->
    <div class="mcard ani" style="animation-delay:.13s">
      <div class="mchd">
        <span class="mcttl">💳 Credit Terms</span>
      </div>
      <div class="card-body">

        <div class="frow">

          <!-- Credit Days -->
          <div class="fg">
            <label class="fl" for="nCreditDays">
              Credit Days
              <span style="font-size:10px;color:var(--tx3)">(default 30)</span>
            </label>
            <input type="number" id="nCreditDays" name="nCreditDays"
                   class="fi"
                   value="<?= $val('nCreditDays', '30') ?>"
                   min="0" max="365" step="1"
                   placeholder="30">
            <div style="font-size:10px;color:var(--tx3);margin-top:3px">
              Payment due = GRN date + credit days. PM-03 uses this.
            </div>
            <?= $err('nCreditDays') ?>
          </div>

          <!-- Credit Limit -->
          <div class="fg">
            <label class="fl" for="nCreditLimit">
              Credit Limit (₹)
              <span style="font-size:10px;color:var(--tx3)">(0 = no limit)</span>
            </label>
            <input type="number" id="nCreditLimit" name="nCreditLimit"
                   class="fi" <?= isset($errors['nCreditLimit']) ? 'style="border-color:var(--err)"' : '' ?>
                   value="<?= $val('nCreditLimit', '0') ?>"
                   min="0" step="0.01"
                   placeholder="0.00">
            <div style="font-size:10px;color:var(--tx3);margin-top:3px">
              Max outstanding allowed. 0.00 = unlimited. PM-03 checks before confirming PO.
            </div>
            <?= $err('nCreditLimit') ?>
          </div>

        </div>

        <!-- Credit limit colour indicator (live) -->
        <div id="credit-hint" style="display:none" class="infobx" style="margin-top:8px"></div>

      </div>
    </div>

    <!-- ══ Form actions ════════════════════════════════════════════════ -->
    <div style="display:flex;gap:8px;justify-content:flex-end;padding-bottom:20px" class="ani" style="animation-delay:.16s">
      <a href="<?= BASE_URL ?>/supplier" class="btn btns">Cancel</a>
      <button type="submit" class="btn btnp" id="js-submit-btn">
        <?= $isEdit ? '💾 Save Changes' : '✅ Add Supplier' ?>
      </button>
    </div>

  </div><!-- /flex column -->
</form>

<script>
(function () {

  /* ── GSTIN inline validator ─────────────────────────────────────────── */
  var GSTIN_RE = /^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/;
  var gstinBadge = document.getElementById('gstin-badge');

  window.validateGstin = function (val) {
    if (!val || val.trim() === '') {
      gstinBadge.style.display = 'none';
      return;
    }
    var v = val.trim().toUpperCase();
    gstinBadge.style.display = '';
    if (GSTIN_RE.test(v)) {
      gstinBadge.textContent  = '✓ Valid format';
      gstinBadge.style.cssText = 'position:absolute;right:10px;top:50%;transform:translateY(-50%);'
        + 'font-size:10px;padding:2px 8px;border-radius:10px;'
        + 'background:var(--okb);color:var(--ok)';
    } else {
      gstinBadge.textContent  = '✗ Invalid format';
      gstinBadge.style.cssText = 'position:absolute;right:10px;top:50%;transform:translateY(-50%);'
        + 'font-size:10px;padding:2px 8px;border-radius:10px;'
        + 'background:var(--errb);color:var(--err)';
    }
  };

  // Run on page load if editing an existing record
  var gstinInput = document.getElementById('vGstin');
  if (gstinInput && gstinInput.value) validateGstin(gstinInput.value);

  /* ── Credit limit hint ──────────────────────────────────────────────── */
  var creditInput = document.getElementById('nCreditLimit');
  var creditHint  = document.getElementById('credit-hint');

  function updateCreditHint() {
    var v = parseFloat(creditInput.value) || 0;
    if (v <= 0) {
      creditHint.style.display = 'none';
    } else {
      creditHint.style.display = '';
      creditHint.textContent   = '⚠ PM-03 will warn or block new POs when outstanding ≥ ₹'
        + v.toLocaleString('en-IN', { maximumFractionDigits: 0 }) + '.';
    }
  }

  if (creditInput) {
    creditInput.addEventListener('input', updateCreditHint);
    updateCreditHint();
  }

  /* ── Phone: digits-only on input ────────────────────────────────────── */
  ['vPhone', 'vAlternatePhone'].forEach(function (id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('input', function () {
      var pos = this.selectionStart;
      var clean = this.value.replace(/[^\d]/g, '');
      if (clean !== this.value) { this.value = clean; this.setSelectionRange(pos, pos); }
    });
  });

  /* ── Pincode: digits only, max 6 ────────────────────────────────────── */
  var pinEl = document.getElementById('vPincode');
  if (pinEl) {
    pinEl.addEventListener('input', function () {
      this.value = this.value.replace(/[^\d]/g, '').slice(0, 6);
    });
  }

  /* ── Submit: disable button to prevent double-submit ────────────────── */
  document.getElementById('supplier-form').addEventListener('submit', function () {
    var btn = document.getElementById('js-submit-btn');
    btn.disabled = true;
    btn.textContent = '…';
  });

  /* ── Toast (uses global from main.php) ──────────────────────────────── */
  window.toast = window.toast || function (msg) {
    var el = document.getElementById('toast'); if (!el) return;
    document.getElementById('tmsg').textContent = msg;
    el.classList.add('show'); clearTimeout(window._toastT);
    window._toastT = setTimeout(function () { el.classList.remove('show'); }, 3200);
  };

}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
?>