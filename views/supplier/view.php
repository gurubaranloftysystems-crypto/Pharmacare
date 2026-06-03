<?php
// File: app/Views/supplier/view.php
/** @var \App\Modules\Supplier\Supplier $supplier
 *  @var array $summary   { total_orders, total_value, last_order_date }
 */
$this->layout('layouts/main', ['title' => 'Supplier Details']);
$s = $supplier;
?>

<div class="pc-page-header d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Supplier Details</h4>
    <div>
        <?php if (PC::can(Permissions::SUPPLIER_EDIT) && $s->isActive()): ?>
            <a href="/supplier/edit/<?= $s->nId ?>"
               class="btn btn-primary btn-sm mr-2">
                <i class="feather icon-edit"></i> Edit
            </a>
        <?php endif; ?>
        <a href="/supplier" class="btn btn-outline-secondary btn-sm">
            <i class="feather icon-arrow-left"></i> Back
        </a>
    </div>
</div>

<?php $this->renderFlash(); ?>

<!-- Inactive Banner -->
<?php if (!$s->isActive()): ?>
    <div class="alert pc-alert-warning d-flex align-items-center mb-3" role="alert">
        <i class="feather icon-alert-triangle mr-2" style="font-size:1.2rem;"></i>
        <span>
            This supplier is currently <strong>Inactive</strong>.
            <?php if (PC::can(Permissions::SUPPLIER_DEACTIVATE)): ?>
                <form method="POST"
                      action="/supplier/reactivate/<?= $s->nId ?>"
                      class="d-inline ml-2">
                    <?= PC::csrfField() ?>
                    <button type="submit" class="btn btn-sm btn-success">
                        Reactivate
                    </button>
                </form>
            <?php endif; ?>
        </span>
    </div>
<?php endif; ?>

<!-- ===== Supplier Information ===== -->
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h6 class="mb-0"><i class="feather icon-briefcase mr-2"></i>Supplier Information</h6>
        <span class="badge badge-<?= $s->nStatus === 1 ? 'success' : 'secondary' ?>">
            <?= PC::escape($s->statusLabel()) ?>
        </span>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-4">
                <p class="mb-1 text-muted small">Supplier Name</p>
                <p class="font-weight-semibold"><?= PC::escape($s->vSupplierName) ?></p>
            </div>
            <div class="col-md-4">
                <p class="mb-1 text-muted small">Contact Person</p>
                <p><?= PC::escape($s->vContactPerson ?? '—') ?></p>
            </div>
            <div class="col-md-4">
                <p class="mb-1 text-muted small">Email</p>
                <p><?= $s->vEmail ? '<a href="mailto:' . PC::escape($s->vEmail) . '">' . PC::escape($s->vEmail) . '</a>' : '—' ?></p>
            </div>
        </div>
        <div class="row mt-2">
            <div class="col-md-4">
                <p class="mb-1 text-muted small">Phone</p>
                <p><?= PC::escape($s->vPhone) ?></p>
            </div>
            <div class="col-md-4">
                <p class="mb-1 text-muted small">Alternate Phone</p>
                <p><?= PC::escape($s->vAlternatePhone ?? '—') ?></p>
            </div>
        </div>
    </div>
</div>

<!-- ===== Address ===== -->
<div class="card mb-3">
    <div class="card-header">
        <h6 class="mb-0"><i class="feather icon-map-pin mr-2"></i>Address</h6>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6">
                <p class="mb-1 text-muted small">Address</p>
                <p><?= nl2br(PC::escape($s->vAddress ?? '')) ?: '—' ?></p>
            </div>
            <div class="col-md-2">
                <p class="mb-1 text-muted small">City</p>
                <p><?= PC::escape($s->vCity ?? '—') ?></p>
            </div>
            <div class="col-md-2">
                <p class="mb-1 text-muted small">State</p>
                <p><?= PC::escape($s->vState ?? '—') ?></p>
            </div>
            <div class="col-md-2">
                <p class="mb-1 text-muted small">Pincode</p>
                <p><?= PC::escape($s->vPincode ?? '—') ?></p>
            </div>
        </div>
    </div>
</div>

<!-- ===== Financial & Compliance ===== -->
<div class="card mb-3">
    <div class="card-header">
        <h6 class="mb-0"><i class="feather icon-shield mr-2"></i>Financial &amp; Compliance</h6>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-3">
                <p class="mb-1 text-muted small">GSTIN</p>
                <p class="font-weight-semibold"><?= PC::escape($s->vGstin ?? '—') ?></p>
            </div>
            <div class="col-md-3">
                <p class="mb-1 text-muted small">Drug Licence No</p>
                <p class="font-weight-semibold"><?= PC::escape($s->vDrugLicenceNo) ?></p>
            </div>
            <div class="col-md-3">
                <p class="mb-1 text-muted small">PAN</p>
                <p><?= PC::escape($s->vPanNo ?? '—') ?></p>
            </div>
        </div>
        <div class="row mt-2">
            <div class="col-md-3">
                <p class="mb-1 text-muted small">Credit Days</p>
                <p><?= (int) $s->nCreditDays ?> days</p>
            </div>
            <div class="col-md-3">
                <p class="mb-1 text-muted small">Credit Limit</p>
                <p>₹<?= number_format((float) $s->nCreditLimit, 2) ?></p>
            </div>
        </div>
    </div>
</div>

<!-- ===== Purchase Summary (PM-03 stub) ===== -->
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h6 class="mb-0"><i class="feather icon-shopping-cart mr-2"></i>Purchase Summary</h6>
        <?php if ($summary['total_orders'] === 0): ?>
            <span class="badge badge-light text-muted">PM-03 not yet built</span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if ($summary['total_orders'] === 0 && $summary['total_value'] == 0): ?>
            <p class="text-muted mb-0">
                <i class="feather icon-info mr-1"></i>
                Purchase history will appear here once Purchase Orders (PM-03) are set up.
            </p>
        <?php else: ?>
            <div class="row">
                <div class="col-md-4">
                    <p class="mb-1 text-muted small">Total Orders</p>
                    <p class="font-weight-semibold"><?= (int) $summary['total_orders'] ?></p>
                </div>
                <div class="col-md-4">
                    <p class="mb-1 text-muted small">Total Value</p>
                    <p class="font-weight-semibold">₹<?= number_format((float) $summary['total_value'], 2) ?></p>
                </div>
                <div class="col-md-4">
                    <p class="mb-1 text-muted small">Last Order Date</p>
                    <p><?= $summary['last_order_date'] ? PC::escape($summary['last_order_date']) : '—' ?></p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ===== Audit ===== -->
<div class="card mb-3">
    <div class="card-header">
        <h6 class="mb-0"><i class="feather icon-clock mr-2"></i>Audit</h6>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6">
                <p class="mb-1 text-muted small">Created At</p>
                <p><?= PC::escape($s->dCreatedAt ?? '—') ?></p>
            </div>
            <div class="col-md-6">
                <p class="mb-1 text-muted small">Last Updated</p>
                <p><?= PC::escape($s->dUpdatedAt ?? '—') ?></p>
            </div>
        </div>
    </div>
</div>

<!-- Deactivate button at bottom (only for active suppliers) -->
<?php if ($s->isActive() && PC::can(Permissions::SUPPLIER_DEACTIVATE)): ?>
    <div class="d-flex justify-content-end">
        <form method="POST"
              action="/supplier/deactivate/<?= $s->nId ?>"
              data-pc-confirm="Are you sure you want to deactivate this supplier?">
            <?= PC::csrfField() ?>
            <button type="submit" class="btn btn-outline-warning btn-sm">
                <i class="feather icon-toggle-right mr-1"></i> Deactivate Supplier
            </button>
        </form>
    </div>
<?php endif; ?>
