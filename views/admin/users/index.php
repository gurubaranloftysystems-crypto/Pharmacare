<?php
// app/Views/admin/users/index.php

$slug       = $_SESSION['tenant_slug'] ?? '';
$scriptDir  = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$baseUrl    = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $scriptDir;
$tenantBase = $baseUrl . '/pharmacy/' . $slug;

// Capture page content into $content for main.php layout
ob_start(); ?>

<!-- Page Header -->
<div class="pc-page-header" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem">
    <div>
        <h4 style="margin:0">User Management</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb" style="margin:0;font-size:.8rem">
                <li class="breadcrumb-item"><a href="<?= $tenantBase ?>/dashboard">Home</a></li>
                <li class="breadcrumb-item active">Users</li>
            </ol>
        </nav>
    </div>
    <a href="<?= $tenantBase ?>/admin/users/create" class="btn btn-primary btn-sm">
        + Add User
    </a>
</div>

<!-- Search -->
<div style="margin-bottom:1rem">
    <form method="GET">
        <div style="display:flex;gap:.5rem;max-width:360px">
            <input type="text" name="q" class="form-control form-control-sm"
                   placeholder="Search name or email…"
                   value="<?= htmlspecialchars($_GET['q'] ?? '') ?>">
            <button class="btn btn-outline-secondary btn-sm" type="submit">Search</button>
        </div>
    </form>
</div>

<!-- Table -->
<div style="background:var(--srf,#fff);border-radius:12px;padding:1rem;overflow-x:auto">
    <table class="table table-hover table-sm" style="margin:0">
        <thead>
            <tr>
                <th>Name</th>
                <th>Email</th>
                <th>Phone</th>
                <th>Role</th>
                <th>Last Login</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($users)): ?>
            <tr>
                <td colspan="7" style="text-align:center;padding:2rem;color:#888">
                    No users found.
                </td>
            </tr>
        <?php else: foreach ($users as $u): ?>
            <tr id="row-<?= (int)$u['nId'] ?>">
                <td><?= htmlspecialchars($u['vName']) ?></td>
                <td><?= htmlspecialchars($u['vEmail']) ?></td>
                <td><?= htmlspecialchars($u['vPhone'] ?? '-') ?></td>
                <td>
                    <?php if (!empty($u['vRoleKey'])): ?>
                        <span style="background:#e8edf7;color:#2D5FA6;padding:2px 8px;border-radius:20px;font-size:.75rem;font-weight:600">
                            <?= htmlspecialchars($u['vRoleName']) ?>
                        </span>
                    <?php else: ?>
                        <span style="color:#aaa">—</span>
                    <?php endif; ?>
                </td>
                <td style="font-size:.8rem">
                    <?= !empty($u['dLastLogin']) ? htmlspecialchars($u['dLastLogin']) : '—' ?>
                </td>
                <td>
                    <?php if ((int)$u['nStatus'] === 1): ?>
                        <span style="color:#16a34a;font-weight:600;font-size:.8rem">● Active</span>
                    <?php else: ?>
                        <span style="color:#aaa;font-size:.8rem">● Inactive</span>
                    <?php endif; ?>
                </td>
                <td style="white-space:nowrap">
                    <a href="<?= $tenantBase ?>/admin/users/<?= (int)$u['nId'] ?>/edit"
                       style="font-size:.8rem;margin-right:4px">Edit</a>

                    <button onclick="resetPw(<?= (int)$u['nId'] ?>, '<?= htmlspecialchars($u['vName'], ENT_QUOTES) ?>')"
                            style="font-size:.8rem;margin-right:4px;background:none;border:none;color:#d97706;cursor:pointer">
                        Reset PW
                    </button>

                    <?php if ((int)$u['nStatus'] === 1): ?>
                        <button onclick="deactivate(<?= (int)$u['nId'] ?>, '<?= htmlspecialchars($u['vName'], ENT_QUOTES) ?>')"
                                style="font-size:.8rem;background:none;border:none;color:#dc2626;cursor:pointer">
                            Deactivate
                        </button>
                    <?php else: ?>
                        <button onclick="reactivate(<?= (int)$u['nId'] ?>)"
                                style="font-size:.8rem;background:none;border:none;color:#16a34a;cursor:pointer">
                            Reactivate
                        </button>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>

<script>
var tenantBase = '<?= $tenantBase ?>';

function deactivate(id, name) {
    if (!confirm('Deactivate ' + name + '?')) return;
    fetch(tenantBase + '/admin/users/' + id + '/deactivate', { method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body:'_token=' + (window.CSRF_TOKEN || '')
    })
    .then(r => r.json())
    .then(r => { if (r.success) { toast(r.message,'ok'); location.reload(); } else toast(r.message,'err'); });
}

function reactivate(id) {
    fetch(tenantBase + '/admin/users/' + id + '/reactivate', { method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body:'_token=' + (window.CSRF_TOKEN || '')
    })
    .then(r => r.json())
    .then(r => { if (r.success) { toast(r.message,'ok'); location.reload(); } else toast(r.message,'err'); });
}

function resetPw(id, name) {
    var pw = prompt('New password for ' + name + ' (min 8 chars):');
    if (!pw || pw.length < 8) { toast('Password must be at least 8 characters.','err'); return; }
    fetch(tenantBase + '/admin/users/' + id + '/reset-password', { method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body:'password=' + encodeURIComponent(pw) + '&_token=' + (window.CSRF_TOKEN || '')
    })
    .then(r => r.json())
    .then(r => { toast(r.message, r.success ? 'ok' : 'err'); });
}
</script>

<?php
$content = ob_get_clean();
$title   = 'User Management';
$module  = 'users';
require ROOT_PATH . '/Views/layouts/main.php';
