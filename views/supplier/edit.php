<?php
// File: app/Views/supplier/edit.php
/** @var \App\Modules\Supplier\Supplier $supplier
 *  @var array $errors
 *  @var array $warnings
 */
$this->layout('layouts/main', ['title' => 'Edit Supplier']);

// Helper: old/pre-filled value
function val($supplier, array $errors, string $key, $default = ''): string {
    // After validation failure keep what was posted (not available here — server
    // repopulates $supplier from POST via controller if needed)
    $v = $supplier->{$key} ?? $default;
    return PC::escape($v);
}
function errClass(array $e, string $k): string { return isset($e[$k]) ? ' is-invalid' : ''; }
function errMsg(array $e, string $k): string {
    return isset($e[$k]) ? '<div class="invalid-feedback">' . PC::escape($e[$k]) . '</div>' : '';
}
?>

<div class="pc-page-header d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Edit Supplier</h4>
    <div>
        <a href="/supplier/view/<?= $supplier->nId ?>" class="btn btn-outline-secondary btn-sm mr-2">
            <i class="feather icon-eye"></i> View
        </a>
        <a href="/supplier" class="btn btn-outline-secondary btn-sm">
            <i class="feather icon-arrow-left"></i> Back
        </a>
    </div>
</div>

<?php $this->renderFlash(); ?>

<?php if (!empty($warnings)): ?>
    <div class="alert pc-alert-warning alert-dismissible fade show" role="alert">
        <i class="feather icon-alert-triangle mr-2"></i>
        <?= implode('<br>', array_map([PC::class, 'escape'], $warnings)) ?>
        <button type="button" class="close" data-dismiss="alert">&times;</button>
    </div>
<?php endif; ?>

<form method="POST" action="/supplier/update/<?= $supplier->nId ?>" id="supplierForm" novalidate>
    <?= PC::csrfField() ?>

    <!-- ===== SECTION 1: Supplier Information ===== -->
    <div class="card pc-form-section mb-3">
        <div class="card-header">
            <h6 class="mb-0"><i class="feather icon-briefcase mr-2"></i>Supplier Information</h6>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="vSupplierName">Supplier Name <span class="text-danger">*</span></label>
                        <input type="text"
                               id="vSupplierName"
                               name="vSupplierName"
                               class="form-control<?= errClass($errors, 'vSupplierName') ?>"
                               value="<?= val($supplier, $errors, 'vSupplierName') ?>"
                               maxlength="255"
                               required>
                        <?= errMsg($errors, 'vSupplierName') ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="vContactPerson">Contact Person</label>
                        <input type="text"
                               id="vContactPerson"
                               name="vContactPerson"
                               class="form-control"
                               value="<?= val($supplier, $errors, 'vContactPerson') ?>"
                               maxlength="150">
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="vPhone">Phone <span class="text-danger">*</span></label>
                        <input type="text"
                               id="vPhone"
                               name="vPhone"
                               class="form-control<?= errClass($errors, 'vPhone') ?>"
                               value="<?= val($supplier, $errors, 'vPhone') ?>"
                               maxlength="15"
                               inputmode="numeric"
                               required>
                        <?= errMsg($errors, 'vPhone') ?>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="vAlternatePhone">Alternate Phone</label>
                        <input type="text"
                               id="vAlternatePhone"
                               name="vAlternatePhone"
                               class="form-control<?= errClass($errors, 'vAlternatePhone') ?>"
                               value="<?= val($supplier, $errors, 'vAlternatePhone') ?>"
                               maxlength="15"
                               inputmode="numeric">
                        <?= errMsg($errors, 'vAlternatePhone') ?>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="vEmail">Email</label>
                        <input type="email"
                               id="vEmail"
                               name="vEmail"
                               class="form-control"
                               value="<?= val($supplier, $errors, 'vEmail') ?>"
                               maxlength="150">
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ===== SECTION 2: Address ===== -->
    <div class="card pc-form-section mb-3">
        <div class="card-header">
            <h6 class="mb-0"><i class="feather icon-map-pin mr-2"></i>Address</h6>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-12">
                    <div class="form-group">
                        <label for="vAddress">Address</label>
                        <textarea id="vAddress"
                                  name="vAddress"
                                  class="form-control"
                                  rows="2"><?= val($supplier, $errors, 'vAddress') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="vCity">City</label>
                        <input type="text"
                               id="vCity"
                               name="vCity"
                               class="form-control"
                               value="<?= val($supplier, $errors, 'vCity') ?>"
                               maxlength="100">
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="vState">State</label>
                        <input type="text"
                               id="vState"
                               name="vState"
                               class="form-control"
                               value="<?= val($supplier, $errors, 'vState') ?>"
                               maxlength="100">
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="vPincode">Pincode</label>
                        <input type="text"
                               id="vPincode"
                               name="vPincode"
                               class="form-control"
                               value="<?= val($supplier, $errors, 'vPincode') ?>"
                               maxlength="10"
                               inputmode="numeric">
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ===== SECTION 3: Financial & Compliance ===== -->
    <div class="card pc-form-section mb-3">
        <div class="card-header">
            <h6 class="mb-0"><i class="feather icon-shield mr-2"></i>Financial &amp; Compliance</h6>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="vGstin">GSTIN</label>
                        <input type="text"
                               id="vGstin"
                               name="vGstin"
                               class="form-control<?= errClass($errors, 'vGstin') ?>"
                               value="<?= val($supplier, $errors, 'vGstin') ?>"
                               maxlength="15"
                               placeholder="22AAAAA0000A1Z5"
                               style="text-transform:uppercase">
                        <?= errMsg($errors, 'vGstin') ?>
                        <div id="gstinDupWarning" class="text-warning small mt-1" style="display:none;"></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="vDrugLicenceNo">Drug Licence No <span class="text-danger">*</span></label>
                        <input type="text"
                               id="vDrugLicenceNo"
                               name="vDrugLicenceNo"
                               class="form-control<?= errClass($errors, 'vDrugLicenceNo') ?>"
                               value="<?= val($supplier, $errors, 'vDrugLicenceNo') ?>"
                               maxlength="100"
                               required>
                        <?= errMsg($errors, 'vDrugLicenceNo') ?>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="vPanNo">PAN</label>
                        <input type="text"
                               id="vPanNo"
                               name="vPanNo"
                               class="form-control"
                               value="<?= val($supplier, $errors, 'vPanNo') ?>"
                               maxlength="10"
                               placeholder="AAAAA0000A"
                               style="text-transform:uppercase">
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="nCreditDays">Credit Days</label>
                        <input type="number"
                               id="nCreditDays"
                               name="nCreditDays"
                               class="form-control"
                               value="<?= val($supplier, $errors, 'nCreditDays', '30') ?>"
                               min="0"
                               max="365">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="nCreditLimit">Credit Limit (₹)</label>
                        <input type="number"
                               id="nCreditLimit"
                               name="nCreditLimit"
                               class="form-control<?= errClass($errors, 'nCreditLimit') ?>"
                               value="<?= val($supplier, $errors, 'nCreditLimit', '0') ?>"
                               min="0"
                               step="0.01">
                        <?= errMsg($errors, 'nCreditLimit') ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Form Actions -->
    <div class="d-flex justify-content-end gap-2">
        <a href="/supplier" class="btn btn-outline-secondary mr-2">Cancel</a>
        <button type="submit" class="btn btn-primary" id="btnSave">
            <i class="feather icon-save mr-1"></i> Update Supplier
        </button>
    </div>
</form>

<script>
(function ($) {
    'use strict';

    var SUPPLIER_ID = <?= (int) $supplier->nId ?>;
    var GSTIN_REGEX = /^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/;

    $('#vGstin, #vPanNo').on('input', function () {
        var pos = this.selectionStart;
        this.value = this.value.toUpperCase();
        this.setSelectionRange(pos, pos);
    });

    $('#vGstin').on('blur', function () {
        var val = $(this).val().trim().toUpperCase();
        var $input = $(this);
        var $warning = $('#gstinDupWarning');

        $input.removeClass('is-invalid');
        $input.siblings('.invalid-feedback').remove();
        $warning.hide().text('');

        if (val === '') return;

        if (!GSTIN_REGEX.test(val)) {
            $input.addClass('is-invalid');
            $input.after('<div class="invalid-feedback">Invalid GSTIN format. Expected: 22AAAAA0000A1Z5</div>');
            return;
        }

        $.get('/supplier/check-gstin', { gstin: val, exclude_id: SUPPLIER_ID }, function (res) {
            if (res.duplicate) {
                $warning.show().text('⚠ ' + res.message);
            }
        }, 'json');
    });

    function validatePhone($el) {
        var digits = $el.val().replace(/\D/g, '');
        $el.removeClass('is-invalid');
        $el.siblings('.invalid-feedback').remove();
        if ($el.val() !== '' && digits.length !== 10) {
            $el.addClass('is-invalid');
            $el.after('<div class="invalid-feedback">Must be a 10-digit phone number.</div>');
        }
    }

    $('#vPhone, #vAlternatePhone').on('blur', function () {
        validatePhone($(this));
    });

    $('#supplierForm').on('submit', function (e) {
        var ok = true;
        if (!$('#vSupplierName').val().trim()) { $('#vSupplierName').addClass('is-invalid'); ok = false; }
        if (!$('#vDrugLicenceNo').val().trim()) { $('#vDrugLicenceNo').addClass('is-invalid'); ok = false; }
        if ($('#vPhone').val().replace(/\D/g, '').length !== 10) { $('#vPhone').addClass('is-invalid'); ok = false; }
        if (parseFloat($('#nCreditLimit').val()) < 0) { $('#nCreditLimit').addClass('is-invalid'); ok = false; }
        if (!ok) {
            e.preventDefault();
            $('html, body').animate({ scrollTop: $('.is-invalid').first().offset().top - 80 }, 300);
        }
    });

})(jQuery);
</script>
