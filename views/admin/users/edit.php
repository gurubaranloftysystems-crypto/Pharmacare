<?php
// app/Views/admin/users/edit.php

$slug       = $_SESSION['tenant_slug'] ?? '';
$scriptDir  = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$baseUrl    = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $scriptDir;
$tenantBase = $baseUrl . '/pharmacy/' . $slug;
$userId     = (int)($user['nId'] ?? 0);

ob_start(); ?>

<!-- Page Header -->
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem">
    <div>
        <h4 style="margin:0">Edit User</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb" style="margin:0;font-size:.8rem">
                <li class="breadcrumb-item"><a href="<?= $tenantBase ?>/dashboard">Home</a></li>
                <li class="breadcrumb-item"><a href="<?= $tenantBase ?>/admin/users">Users</a></li>
                <li class="breadcrumb-item active">Edit</li>
            </ol>
        </nav>
    </div>
    <a href="<?= $tenantBase ?>/admin/users" class="btn btn-secondary btn-sm">← Back to Users</a>
</div>

<!-- Form Card -->
<div style="max-width:640px;background:var(--srf,#fff);border-radius:12px;padding:1.5rem">

    <div id="form-alert" style="display:none;margin-bottom:1rem;padding:10px 14px;border-radius:8px;font-size:.85rem"></div>

    <form id="edit-user-form" novalidate>
        <input type="hidden" name="userId" value="<?= $userId ?>">

        <!-- Full Name -->
        <div style="margin-bottom:1rem">
            <label style="display:block;font-size:.8rem;font-weight:700;color:#3D5068;margin-bottom:4px;text-transform:uppercase">
                Full Name <span style="color:#dc2626">*</span>
            </label>
            <input type="text" name="vName" id="vName"
                   style="width:100%;height:42px;padding:0 12px;border:1.5px solid #E6ECF4;border-radius:8px;font-size:.9rem;box-sizing:border-box"
                   maxlength="150"
                   value="<?= htmlspecialchars($user['vName'] ?? '') ?>">
            <div id="err-vName" style="display:none;color:#dc2626;font-size:.75rem;margin-top:3px"></div>
        </div>

        <!-- Email + Phone -->
        <div style="display:flex;gap:1rem;margin-bottom:1rem">
            <div style="flex:2">
                <label style="display:block;font-size:.8rem;font-weight:700;color:#3D5068;margin-bottom:4px;text-transform:uppercase">
                    Email <span style="color:#dc2626">*</span>
                </label>
                <input type="email" name="vEmail" id="vEmail"
                       style="width:100%;height:42px;padding:0 12px;border:1.5px solid #E6ECF4;border-radius:8px;font-size:.9rem;box-sizing:border-box"
                       maxlength="150"
                       value="<?= htmlspecialchars($user['vEmail'] ?? '') ?>">
                <div id="err-vEmail" style="display:none;color:#dc2626;font-size:.75rem;margin-top:3px"></div>
            </div>
            <div style="flex:1">
                <label style="display:block;font-size:.8rem;font-weight:700;color:#3D5068;margin-bottom:4px;text-transform:uppercase">
                    Phone
                </label>
                <input type="text" name="vPhone" id="vPhone"
                       style="width:100%;height:42px;padding:0 12px;border:1.5px solid #E6ECF4;border-radius:8px;font-size:.9rem;box-sizing:border-box"
                       maxlength="15"
                       value="<?= htmlspecialchars($user['vPhone'] ?? '') ?>">
            </div>
        </div>

        <!-- Role -->
        <div style="margin-bottom:1.5rem">
            <label style="display:block;font-size:.8rem;font-weight:700;color:#3D5068;margin-bottom:4px;text-transform:uppercase">
                Role <span style="color:#dc2626">*</span>
            </label>
            <?php if ($isSelf): ?>
                <input type="text"
                       style="width:100%;height:42px;padding:0 12px;border:1.5px solid #E6ECF4;border-radius:8px;font-size:.9rem;box-sizing:border-box;background:#f4f7fc;color:#888"
                       disabled
                       value="<?= htmlspecialchars($user['vRoleName'] ?? '') ?>">
                <div style="font-size:.75rem;color:#888;margin-top:4px">Cannot change your own role.</div>
            <?php else: ?>
                <select name="nRoleId" id="nRoleId"
                        style="width:100%;height:42px;padding:0 12px;border:1.5px solid #E6ECF4;border-radius:8px;font-size:.9rem;box-sizing:border-box;background:#fff">
                    <option value="">— Select Role —</option>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= (int)$r['nId'] ?>"
                            <?= ((int)$r['nId'] === (int)($user['nRoleId'] ?? 0)) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($r['vRoleName']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div id="err-nRoleId" style="display:none;color:#dc2626;font-size:.75rem;margin-top:3px"></div>
            <?php endif; ?>
        </div>

        <!-- Actions -->
        <div style="display:flex;justify-content:flex-end;gap:.75rem;padding-top:1rem;border-top:1px solid #E6ECF4">
            <a href="<?= $tenantBase ?>/admin/users"
               style="height:38px;padding:0 16px;border:1.5px solid #E6ECF4;border-radius:8px;font-size:.85rem;display:flex;align-items:center;text-decoration:none;color:#3D5068">
                Cancel
            </a>
            <button type="submit" id="submit-btn"
                    style="height:38px;padding:0 20px;background:linear-gradient(135deg,#1E4480,#2D5FA6);border:none;border-radius:8px;color:#fff;font-size:.85rem;font-weight:700;cursor:pointer">
                Save Changes
            </button>
        </div>

    </form>
</div>

<script>
var tenantBase = '<?= $tenantBase ?>';
var userId     = <?= $userId ?>;

document.getElementById('edit-user-form').addEventListener('submit', function (e) {
    e.preventDefault();

    // Clear errors
    ['vName','vEmail','nRoleId'].forEach(function(f) {
        var el = document.getElementById('err-' + f);
        if (el) el.style.display = 'none';
    });

    // Validate
    var valid = true;
    var name  = document.getElementById('vName').value.trim();
    var email = document.getElementById('vEmail').value.trim();

    if (!name)  { showErr('vName', 'Name is required.'); valid = false; }
    if (!email) { showErr('vEmail', 'Email is required.'); valid = false; }

    <?php if (!$isSelf): ?>
    var role = document.getElementById('nRoleId').value;
    if (!role) { showErr('nRoleId', 'Please select a role.'); valid = false; }
    <?php endif; ?>

    if (!valid) return;

    var btn = document.getElementById('submit-btn');
    btn.disabled = true;
    btn.textContent = 'Saving…';

    var form = document.getElementById('edit-user-form');
    var body = new URLSearchParams(new FormData(form)).toString();

    fetch(tenantBase + '/admin/users/' + userId + '/update', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: body
    })
    .then(function(r) { return r.json(); })
    .then(function(r) {
        if (r.success) {
            showAlert(r.message, 'ok');
            setTimeout(function() { location.href = tenantBase + '/admin/users'; }, 1000);
        } else {
            btn.disabled = false;
            btn.textContent = 'Save Changes';
            if (r.errors) {
                Object.keys(r.errors).forEach(function(k) { showErr(k, r.errors[k]); });
            }
            if (r.message) showAlert(r.message, 'err');
        }
    })
    .catch(function() {
        btn.disabled = false;
        btn.textContent = 'Save Changes';
        showAlert('Something went wrong. Please try again.', 'err');
    });
});

function showErr(field, msg) {
    var el = document.getElementById('err-' + field);
    if (el) { el.textContent = msg; el.style.display = 'block'; }
}

function showAlert(msg, type) {
    var el = document.getElementById('form-alert');
    el.textContent = msg;
    el.style.background = type === 'ok' ? '#dcfce7' : '#fee2e2';
    el.style.color      = type === 'ok' ? '#166534' : '#991b1b';
    el.style.border     = '1px solid ' + (type === 'ok' ? '#bbf7d0' : '#fecaca');
    el.style.display    = 'block';
}
</script>

<?php
$content = ob_get_clean();
$title   = 'Edit User';
$module  = 'users';
require ROOT_PATH . '/Views/layouts/main.php';
