<?php
// app/Views/drug/view.php
declare(strict_types=1);
use App\Modules\Drug\Drug;
$title  = 'Drug Details';
$module = 'drug';
ob_start();
$active = (int)$drug['nStatus'] === Drug::STATUS_ACTIVE;
$sch    = $drug['vSchedule'];
$schCls = match($sch){ 'OTC'=>'sc','H'=>'ph2','H1'=>'ip','X'=>'cx', default=>'sc' };
?>

<!-- Page header -->
<div class="pg-hd ani">
  <div>
    <div class="pg-bc">
      <a href="<?= BASE_URL ?>">Home</a><span class="sep">›</span>
      <a href="<?= BASE_URL ?>/drug">Drug Master</a><span class="sep">›</span>
      <span><?= htmlspecialchars($drug['vGenericName']) ?></span>
    </div>
    <div class="pg-title">💊 Drug Details</div>
  </div>
  <!-- Action buttons -->
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <?php if ($canEdit): ?>
      <a href="<?= BASE_URL ?>/drug/<?= $drug['nId'] ?>/edit" class="btn btns">✏️ Edit</a>
    <?php endif; ?>
    <?php if ($canDeact): ?>
      <?php if ($active): ?>
        <button id="js-deact" class="btn btnw"
                data-id="<?= $drug['nId'] ?>"
                data-name="<?= htmlspecialchars($drug['vGenericName']) ?>"
                aria-label="Deactivate drug">⊘ Deactivate</button>
      <?php else: ?>
        <button id="js-react" class="btn btng"
                data-id="<?= $drug['nId'] ?>"
                aria-label="Reactivate drug">✓ Reactivate</button>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<!-- Drug card -->
<div class="mcard ani" style="animation-delay:.06s">

  <!-- Card header with drug name + badges -->
  <div class="mchd">
    <span style="font-size:22px" aria-hidden="true">💊</span>
    <div style="flex:1;min-width:0">
      <div class="mcttl"><?= htmlspecialchars($drug['vGenericName']) ?></div>
      <?php if (!empty($drug['vBrandName'])): ?>
        <div style="font-size:11px;color:var(--tx3);margin-top:1px">
          <?= htmlspecialchars($drug['vBrandName']) ?>
          <?php if (!empty($drug['vManufacturer'])): ?>
            · <?= htmlspecialchars($drug['vManufacturer']) ?>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
    <span class="ast <?= $schCls ?>"><?= htmlspecialchars($sch) ?></span>
    <span class="ast <?= $active ? 'ci' : 'cd' ?>"><?= $active ? '● Active' : '○ Inactive' ?></span>
  </div>

  <div class="card-body">

    <!-- Basic Information -->
    <div class="sectlbl">📋 Basic Information</div>
    <div class="dg3 fg">
      <div><div class="dt-lbl">Generic Name</div><div class="dt-val"><?= htmlspecialchars($drug['vGenericName']) ?></div></div>
      <div><div class="dt-lbl">Brand Name</div><div class="dt-val"><?= htmlspecialchars($drug['vBrandName'] ?: '—') ?></div></div>
      <div><div class="dt-lbl">Manufacturer</div><div class="dt-val"><?= htmlspecialchars($drug['vManufacturer'] ?: '—') ?></div></div>
      <div><div class="dt-lbl">Dosage Form</div><div class="dt-val"><?= htmlspecialchars($drug['vDosageForm']) ?></div></div>
      <div><div class="dt-lbl">Strength</div><div class="dt-val"><?= htmlspecialchars($drug['vStrength']) ?></div></div>
      <div><div class="dt-lbl">Pack Size</div><div class="dt-val"><?= htmlspecialchars($drug['vPackSize'] ?: '—') ?></div></div>
      <?php if (!empty($drug['dMfgDate'])): ?>
        <div><div class="dt-lbl">Mfg Date</div><div class="dt-val"><?= htmlspecialchars($drug['dMfgDate']) ?></div></div>
      <?php endif; ?>
    </div>
    <?php if (!empty($drug['vComposition'])): ?>
      <div class="fg">
        <div class="dt-lbl">Composition</div>
        <div class="dt-val" style="font-size:12px;line-height:1.6;color:var(--tx2)">
          <?= nl2br(htmlspecialchars($drug['vComposition'])) ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="divider"></div>

    <!-- Classification & Compliance -->
    <div class="sectlbl">🔐 Classification &amp; Compliance</div>
    <div class="dg3 fg">
      <div>
        <div class="dt-lbl">Schedule</div>
        <div class="dt-val"><span class="ast <?= $schCls ?>"><?= htmlspecialchars($sch) ?></span></div>
      </div>
      <div><div class="dt-lbl">HSN Code</div><div class="dt-val"><?= htmlspecialchars($drug['vHsnCode'] ?: '—') ?></div></div>
      <div>
        <div class="dt-lbl">Drug Licence No</div>
        <div class="dt-val"><?= !empty($drug['vDrugLicenceNo']) ? htmlspecialchars($drug['vDrugLicenceNo']) : '—' ?></div>
      </div>
      <div>
        <div class="dt-lbl">Reorder Level</div>
        <div class="dt-val"><?= (int)($drug['nReorderLevel'] ?? 10) ?> units</div>
      </div>
      <div>
        <div class="dt-lbl">Narcotic / NRx</div>
        <div class="dt-val"><?= !empty($drug['nIsNarcotic']) ? '✅ Yes' : '—' ?></div>
      </div>
      <div>
        <div class="dt-lbl">Cold Chain</div>
        <div class="dt-val"><?= !empty($drug['nColdChain']) ? '❄️ Yes' : '—' ?></div>
      </div>
      <div>
        <div class="dt-lbl">DPCO Controlled</div>
        <div class="dt-val"><?= !empty($drug['nDpcoControlled']) ? '🏷️ Yes' : '—' ?></div>
      </div>
    </div>

    <div class="divider"></div>

    <!-- Pricing & Tax -->
    <div class="sectlbl">💰 Pricing &amp; Tax</div>
    <div class="dg4 fg">
      <div><div class="dt-lbl">MRP</div><div class="dt-val-big">₹<?= number_format((float)$drug['nMRP'], 2) ?></div></div>
      <div><div class="dt-lbl">Purchase Rate</div><div class="dt-val">₹<?= number_format((float)$drug['nPurchaseRate'], 2) ?></div></div>
      <div><div class="dt-lbl">Selling Price</div><div class="dt-val">₹<?= number_format((float)$drug['nSellingPrice'], 2) ?></div></div>
      <div><div class="dt-lbl">GST %</div><div class="dt-val"><?= $drug['nGstPct'] ?>%</div></div>
    </div>

    <div class="divider"></div>

    <!-- Audit -->
    <div class="sectlbl">🕐 Audit</div>
    <div class="dg2">
      <div><div class="dt-lbl">Created At</div><div class="dt-val" style="font-size:12px"><?= htmlspecialchars($drug['dCreatedAt'] ?? '—') ?></div></div>
      <div><div class="dt-lbl">Last Updated</div><div class="dt-val" style="font-size:12px"><?= htmlspecialchars($drug['dUpdatedAt'] ?? '—') ?></div></div>
    </div>

  </div>
</div>

<!-- Back -->
<div class="ani" style="padding-bottom:24px;animation-delay:.1s">
  <a href="<?= BASE_URL ?>/drug" class="btn btns">← Back to Drug Master</a>
</div>

<script>
(function () {
  var deact = document.getElementById('js-deact');
  var react  = document.getElementById('js-react');

  if (deact) {
    deact.addEventListener('click', function () {
      var id = this.dataset.id, name = this.dataset.name;
      if (!confirm('Deactivate "' + name + '"?\nThis will block new sales of this drug.')) return;
      fetch(BASE_URL + '/drug/' + id + '/deactivate', {
        method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }
      }).then(function (r) { return r.json(); }).then(function (res) {
        if (res.success) {
          toast(res.warnings && res.warnings.length ? '⚠ ' + res.warnings[0] : '✅ Drug deactivated', 'ok');
          setTimeout(function () { window.location.href = BASE_URL + '/drug'; }, 1400);
        } else { toast('❌ ' + (res.errors ? res.errors[0] : 'Failed'), 'err'); }
      });
    });
  }

  if (react) {
    react.addEventListener('click', function () {
      fetch(BASE_URL + '/drug/' + this.dataset.id + '/reactivate', {
        method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }
      }).then(function (r) { return r.json(); }).then(function (res) {
        toast(res.success ? '✅ Drug reactivated' : '❌ Failed', res.success ? 'ok' : 'err');
        if (res.success) setTimeout(function () { window.location.href = BASE_URL + '/drug'; }, 1400);
      });
    });
  }
}());
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/Views/layouts/main.php';
