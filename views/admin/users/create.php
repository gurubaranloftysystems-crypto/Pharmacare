<?php
// app/Views/admin/users/create.php

$slug       = $_SESSION['tenant_slug'] ?? '';
$scriptDir  = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$baseUrl    = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $scriptDir;
$tenantBase = $baseUrl . '/pharmacy/' . $slug;

ob_start(); ?>

<!-- Page Header -->
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem">
    <div>
        <h4 style="margin:0">Add User</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb" style="margin:0;font-size:.8rem">
                <li class="breadcrumb-item"><a href="<?= $tenantBase ?>/dashboard">Home</a></li>
                <li class="breadcrumb-item"><a href="<?= $tenantBase ?>/admin/users">Users</a></li>
                <li class="breadcrumb-item active">Add</li>
            </ol>
        </nav>
    </div>
    <a href="<?= $tenantBase ?>/admin/users" class="btn btn-secondary btn-sm">← Back to Users</a>
</div>

<!-- Form Card -->
<div style="max-width:640px;background:var(--srf,#fff);border-radius:12px;padding:1.5rem">

    <div id="form-alert" style="display:none;margin-bottom:1rem;padding:10px 14px;border-radius:8px;font-size:.85rem"></div>

    <form id="create-user-form" novalidate>

        <!-- Full Name -->
        <div style="margin-bottom:1rem">
            <label style="display:block;font-size:.8rem;font-weight:700;color:#3D5068;margin-bottom:4px;text-transform:uppercase">
                Full Name <span style="color:#dc2626">*</span>
            </label>
            <input type="text" name="vName" id="vName"
                   style="width:100%;height:42px;padding:0 12px;border:1.5px solid #E6ECF4;border-radius:8px;font-size:.9rem;box-sizing:border-box"
                   maxlength="150" placeholder="Enter full name">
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
                       maxlength="150" placeholder="user@example.com">
                <div id="err-vEmail" style="display:none;color:#dc2626;font-size:.75rem;margin-top:3px"></div>
            </div>
            <div style="flex:1">
                <label style="display:block;font-size:.8rem;font-weight:700;color:#3D5068;margin-bottom:4px;text-transform:uppercase">
                    Phone
                </label>
                <input type="text" name="vPhone" id="vPhone"
                       style="width:100%;height:42px;padding:0 12px;border:1.5px solid #E6ECF4;border-radius:8px;font-size:.9rem;box-sizing:border-box"
                       maxlength="15" placeholder="+91 98765 43210">
            </div>
        </div>

        <!-- Role -->
        <div style="margin-bottom:1rem">
            <label style="display:block;font-size:.8rem;font-weight:700;color:#3D5068;margin-bottom:4px;text-transform:uppercase">
                Role <span style="color:#dc2626">*</span>
            </label>
            <select name="nRoleId" id="nRoleId"
                    style="width:100%;height:42px;padding:0 12px;border:1.5px solid #E6ECF4;border-radius:8px;font-size:.9rem;box-sizing:border-box;background:#fff">
                <option value="">— Select Role —</option>
                <?php foreach ($roles as $r): ?>
                    <option value="<?= (int)$r['nId'] ?>"><?= htmlspecialchars($r['vRoleName']) ?></option>
                <?php endforeach; ?>
            </select>
            <div id="err-nRoleId" style="display:none;color:#dc2626;font-size:.75rem;margin-top:3px"></div>
        </div>

        <!-- Password -->
        <div style="margin-bottom:1.5rem">
            <label style="display:block;font-size:.8rem;font-weight:700;color:#3D5068;margin-bottom:4px;text-transform:uppercase">
                Temporary Password <span style="color:#dc2626">*</span>
            </label>
            <div style="display:flex;gap:.5rem">
                <input type="text" name="password" id="password"
                       style="flex:1;height:42px;padding:0 12px;border:1.5px solid #E6ECF4;border-radius:8px;font-size:.9rem;box-sizing:border-box"
                       minlength="8" placeholder="Min 8 characters">
                <button type="button" id="gen-pw"
                        style="height:42px;padding:0 14px;border:1.5px solid #E6ECF4;border-radius:8px;font-size:.85rem;background:#f4f7fc;cursor:pointer;white-space:nowrap">
                    Auto-generate
                </button>
            </div>
            <div id="err-password" style="display:none;color:#dc2626;font-size:.75rem;margin-top:3px"></div>
            <div style="font-size:.75rem;color:#888;margin-top:4px">User should change this on first login.</div>
        </div>

        <!-- Actions -->
        <div style="display:flex;justify-content:flex-end;gap:.75rem;padding-top:1rem;border-top:1px solid #E6ECF4">
            <a href="<?= $tenantBase ?>/admin/users"
               style="height:38px;padding:0 16px;border:1.5px solid #E6ECF4;border-radius:8px;font-size:.85rem;display:flex;align-items:center;text-decoration:none;color:#3D5068">
                Cancel
            </a>
            <button type="submit" id="submit-btn"
                    style="height:38px;padding:0 20px;background:linear-gradient(135deg,#1E4480,#2D5FA6);border:none;border-radius:8px;color:#fff;font-size:.85rem;font-weight:700;cursor:pointer">
                Create User
            </button>
        </div>

    </form>
</div>

<script>
var tenantBase = '<?= $tenantBase ?>';

// Auto-generate password
document.getElementById('gen-pw').addEventListener('click', function () {
    var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789@#$!';
    var pw = Array.from({length: 10}, function () {
        return chars[Math.floor(Math.random() * chars.length)];
    }).join('');
    document.getElementById('password').value = pw;
});

// Form submit
document.getElementById('create-user-form').addEventListener('submit', function (e) {
    e.preventDefault();

    // Clear errors
    ['vName','vEmail','nRoleId','password'].forEach(function(f) {
        document.getElementById('err-' + f).style.display = 'none';
    });

    // Validate
    var valid = true;
    var name  = document.getElementById('vName').value.trim();
    var email = document.getElementById('vEmail').value.trim();
    var role  = document.getElementById('nRoleId').value;
    var pw    = document.getElementById('password').value.trim();

    if (!name)  { showErr('vName', 'Name is required.'); valid = false; }
    if (!email) { showErr('vEmail', 'Email is required.'); valid = false; }
    if (!role)  { showErr('nRoleId', 'Please select a role.'); valid = false; }
    if (pw.length < 8) { showErr('password', 'Minimum 8 characters.'); valid = false; }
    if (!valid) return;

    // Submit
    var btn = document.getElementById('submit-btn');
    btn.disabled = true;
    btn.textContent = 'Creating…';

    var form = document.getElementById('create-user-form');
    var data = new FormData(form);
    var body = new URLSearchParams(data).toString();

    fetch(tenantBase + '/admin/users/store', {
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
            btn.textContent = 'Create User';
            if (r.errors) {
                Object.keys(r.errors).forEach(function(k) { showErr(k, r.errors[k]); });
            }
            if (r.message) showAlert(r.message, 'err');
        }
    })
    .catch(function() {
        btn.disabled = false;
        btn.textContent = 'Create User';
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
    el.style.color = type === 'ok' ? '#166534' : '#991b1b';
    el.style.border = '1px solid ' + (type === 'ok' ? '#bbf7d0' : '#fecaca');
    el.style.display = 'block';
}
</script>

<?php
$content = ob_get_clean();
$title   = 'Add User';
$module  = 'users';
require ROOT_PATH . '/Views/layouts/main.php';
