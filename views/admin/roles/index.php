<?php // app/Views/admin/roles/index.php
$this->layout('layouts/main', ['title' => 'Roles', 'module' => 'users']);
?>
<div class="pc-page-header mb-3">
    <h4 class="mb-0">Roles &amp; Permissions</h4>
    <nav aria-label="breadcrumb"><ol class="breadcrumb mb-0 small">
        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/dashboard">Home</a></li>
        <li class="breadcrumb-item active">Roles</li>
    </ol></nav>
</div>

<div class="row">
<?php foreach ($roles as $role): ?>
    <div class="col-md-4 mb-3">
        <div class="pc-card h-100">
            <div class="pc-card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <h6 class="mb-1">
                            <?= htmlspecialchars($role['vRoleName']) ?>
                            <?php if ($role['nIsSystem']): ?>
                                <i class="text-muted small" title="System role — cannot delete">&#128274;</i>
                            <?php endif; ?>
                        </h6>
                        <small class="text-muted"><?= htmlspecialchars($role['vRoleKey']) ?></small>
                    </div>
                    <span class="badge badge-light border"><?= (int)$role['userCount'] ?> users</span>
                </div>
            </div>
            <div class="pc-card-footer text-right">
                <a href="<?= BASE_URL ?>/admin/roles/<?= $role['nId'] ?>/permissions"
                   class="btn btn-sm btn-outline-primary">
                    Edit Permissions
                </a>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>
