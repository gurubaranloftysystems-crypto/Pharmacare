<?php // app/Views/admin/roles/permissions.php
$this->layout('layouts/main', ['title' => 'Edit Permissions', 'module' => 'users']);
?>
<div class="pc-page-header mb-3">
    <h4 class="mb-0">
        Permissions — <?= htmlspecialchars($role['vRoleName']) ?>
        <?php if ($role['nIsSystem']): ?>
            <span class="badge badge-secondary small ml-1">System Role</span>
        <?php endif; ?>
    </h4>
    <nav aria-label="breadcrumb"><ol class="breadcrumb mb-0 small">
        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/admin/roles">Roles</a></li>
        <li class="breadcrumb-item active">Permissions</li>
    </ol></nav>
</div>

<div class="pc-card">
    <div class="pc-card-body">
        <form id="perm-form">
            <input type="hidden" name="roleId" value="<?= $role['nId'] ?>">

            <?php foreach ($grouped as $module => $perms): ?>
            <div class="pc-form-section mb-3">
                <div class="pc-form-section-title d-flex justify-content-between align-items-center">
                    <span><?= htmlspecialchars(ucfirst($module)) ?></span>
                    <button type="button" class="btn btn-xs btn-link js-select-all"
                            data-module="<?= htmlspecialchars($module) ?>">
                        Select All
                    </button>
                </div>
                <div class="row">
                    <?php foreach ($perms as $p): ?>
                    <div class="col-md-4 col-sm-6 mb-2">
                        <div class="custom-control custom-checkbox">
                            <input type="checkbox" class="custom-control-input module-<?= htmlspecialchars($module) ?>"
                                   name="perms[]"
                                   id="perm_<?= htmlspecialchars($p['vPermKey']) ?>"
                                   value="<?= htmlspecialchars($p['vPermKey']) ?>"
                                   <?= in_array($p['vPermKey'], $assigned, true) ? 'checked' : '' ?>>
                            <label class="custom-control-label"
                                   for="perm_<?= htmlspecialchars($p['vPermKey']) ?>">
                                <strong><?= htmlspecialchars($p['vPermKey']) ?></strong><br>
                                <small class="text-muted"><?= htmlspecialchars($p['vDescription'] ?? '') ?></small>
                            </label>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>

            <div class="text-right mt-3">
                <a href="<?= BASE_URL ?>/admin/roles" class="btn btn-secondary btn-sm mr-2">Cancel</a>
                <button type="submit" class="btn btn-primary btn-sm">Save Permissions</button>
            </div>
        </form>
    </div>
</div>

<script>
$(function () {
    // Select All per module
    $(document).on('click', '.js-select-all', function () {
        var mod      = $(this).data('module');
        var $checks  = $('.module-' + mod);
        var allCheck = $checks.filter(':checked').length === $checks.length;
        $checks.prop('checked', !allCheck);
        $(this).text(allCheck ? 'Select All' : 'Deselect All');
    });

    // Save
    $('#perm-form').on('submit', function (e) {
        e.preventDefault();
        PC.loading.show();
        PC.ajax.post(
            PC.ajax.url('admin/roles/<?= $role['nId'] ?>/update-permissions'),
            $(this).serialize()
        ).done(function (r) {
            PC.loading.hide();
            if (r.success) PC.toast.success(r.message);
            else PC.toast.error(r.message);
        });
    });
});
</script>
