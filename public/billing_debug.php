<?php
/**
 * PharmaCare Billing Debug — Standalone (no router/middleware needed)
 * Place at: C:\xampp\htdocs\pharmacare\public\billing_debug.php
 * Access at: http://localhost/pharmacare/public/billing_debug.php
 * DELETE AFTER FIXING!
 */

// Start session manually — bypasses middleware
if (session_status() === PHP_SESSION_NONE) {
    // Match your app's session save path if custom
    session_save_path(dirname(__DIR__) . '/storage/sessions');
    session_start();
}

// ── Gather all diagnostic info ────────────────────────────────────────────

$tenantSlug = $_SESSION['tenant_slug'] ?? null;
$userId     = $_SESSION['user_id']     ?? null;
$userRole   = $_SESSION['user_role']   ?? null;
$tenantId   = $_SESSION['tenant_id']   ?? null;
$csrfToken  = $_SESSION['csrf_token']  ?? null;

// Build URLs
$scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host      = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$baseUrl   = $scheme . '://' . $host . $scriptDir;
$correctBaseUrl = rtrim($baseUrl,'/') . '/pharmacy/' . ($tenantSlug ?? 'MISSING');

// ── File existence checks ─────────────────────────────────────────────────
$root = dirname(__DIR__); // pharmacare/

// Find BillingController
$controllerCandidates = [
    $root . '/app/Modules/Billing/BillingController.php',
    $root . '/app/modules/Billing/BillingController.php',
];
$controllerPath = '';
foreach ($controllerCandidates as $c) {
    if (file_exists($c)) { $controllerPath = $c; break; }
}

// Find billing view
$viewCandidates = [
    $root . '/views/billing/index.php',
    $root . '/Views/billing/index.php',
    $root . '/app/Views/billing/index.php',
    $root . '/app/views/billing/index.php',
];
$viewPath = '';
foreach ($viewCandidates as $v) {
    if (file_exists($v)) { $viewPath = $v; break; }
}

// Find main.php layout
$mainCandidates = [
    $root . '/views/layouts/main.php',
    $root . '/Views/layouts/main.php',
];
$mainPath = '';
foreach ($mainCandidates as $m) {
    if (file_exists($m)) { $mainPath = $m; break; }
}

// Find routes.php
$routesCandidates = [
    $root . '/app/Config/routes.php',
    $root . '/app/config/routes.php',
];
$routesPath = '';
foreach ($routesCandidates as $r) {
    if (file_exists($r)) { $routesPath = $r; break; }
}

// ── Analyse files ─────────────────────────────────────────────────────────
$ctrl = $controllerPath ? file_get_contents($controllerPath) : '';
$main = $mainPath       ? file_get_contents($mainPath)       : '';
$routes = $routesPath   ? file_get_contents($routesPath)     : '';

// Controller checks
$hasHeldBills       = str_contains($ctrl, 'public function heldBills');
$hasDashboard       = str_contains($ctrl, 'public function dashboard');
$hasAdminRole       = str_contains($ctrl, "'admin'");
$userRoleInCtrl     = 'NOT FOUND';
// Extract all role keys from hasPermission
preg_match_all("/'([a-z_]+)'\s*=>/", $ctrl, $roleMatches);
$rolesFound = array_unique($roleMatches[1] ?? []);

// main.php checks
$baseUrlCount       = substr_count($main, 'const BASE_URL');
$hasPharmacyInUrl   = str_contains($main, "'/pharmacy/") || str_contains($main, '>/pharmacy/<');
$hasBrokenComment   = str_contains($main, '<!-- Runtime constants - ->');

// Extract actual BASE_URL line from main.php
$baseUrlLine = '';
foreach (explode("\n", $main) as $line) {
    if (str_contains($line, 'const BASE_URL')) {
        $baseUrlLine = trim($line);
        break;
    }
}

// Routes checks
$billingRoutes = [];
foreach (explode("\n", $routes) as $line) {
    if (str_contains($line, "'/billing") && str_contains($line, 'register')) {
        $billingRoutes[] = trim($line);
    }
}
$hasDashRoute  = str_contains($routes, "'/billing/dashboard'");
$hasIndexRoute = str_contains($routes, "'/billing/index'");
$hasHeldRoute  = str_contains($routes, "'/billing/heldBills'");
$dupBilling    = substr_count($routes, "register('GET',  '/billing'") + 
                 substr_count($routes, "register('GET', '/billing'");

function ok($v) { return $v ? '<span style="color:#3fb950">✅</span>' : '<span style="color:#f85149">❌</span>'; }
function esc($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Billing Debug</title>
<style>
* { box-sizing: border-box; }
body { font-family: 'Courier New', monospace; background: #0d1117; color: #c9d1d9; margin: 0; padding: 20px; font-size: 13px; }
h1 { color: #58a6ff; font-size: 18px; margin: 0 0 4px; }
.sub { color: #8b949e; margin-bottom: 20px; font-size: 12px; }
h2 { color: #e3b341; font-size: 14px; margin: 24px 0 8px; border-bottom: 1px solid #21262d; padding-bottom: 4px; }
table { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
th { background: #161b22; color: #8b949e; padding: 6px 10px; text-align: left; font-weight: normal; }
td { padding: 6px 10px; border-bottom: 1px solid #21262d; vertical-align: top; }
tr:hover td { background: #161b22; }
.ok  { color: #3fb950; }
.err { color: #f85149; font-weight: bold; }
.warn{ color: #e3b341; }
.url { color: #79c0ff; word-break: break-all; }
.code { background: #161b22; padding: 10px 14px; border-radius: 6px; margin: 8px 0; border-left: 3px solid #30363d; font-size: 12px; white-space: pre-wrap; word-break: break-all; }
.fix  { background: #1c2128; padding: 10px 14px; border-radius: 6px; margin: 8px 0; border-left: 3px solid #f85149; font-size: 12px; }
button { background: #238636; color: #fff; border: none; padding: 6px 14px; border-radius: 6px; cursor: pointer; font-family: monospace; font-size: 12px; margin: 3px 3px 3px 0; }
button:hover { background: #2ea043; }
#ajax-result { background: #161b22; padding: 12px; border-radius: 6px; margin-top: 8px; white-space: pre-wrap; min-height: 50px; font-size: 12px; color: #c9d1d9; }
.pill { display: inline-block; padding: 2px 8px; border-radius: 12px; font-size: 11px; margin: 2px; }
.pill-ok  { background: #1a3a2a; color: #3fb950; }
.pill-err { background: #3a1a1a; color: #f85149; }
</style>
</head>
<body>

<h1>🔍 PharmaCare — Billing Debug</h1>
<div class="sub">Generated: <?= date('Y-m-d H:i:s') ?> &nbsp;|&nbsp; <span style="color:#f85149">DELETE this file after fixing!</span></div>

<!-- ── 1. SESSION ── -->
<h2>1. Session Values</h2>
<table>
<tr><th>Key</th><th>Value</th><th>OK?</th></tr>
<tr><td>tenant_slug</td><td class="<?= $tenantSlug?'ok':'err' ?>"><?= esc($tenantSlug ?? '⚠ NOT SET — you are not logged in or session expired') ?></td><td><?= ok($tenantSlug) ?></td></tr>
<tr><td>tenant_id</td><td class="<?= $tenantId?'ok':'err' ?>"><?= esc($tenantId ?? '⚠ NOT SET') ?></td><td><?= ok($tenantId) ?></td></tr>
<tr><td>user_id</td><td class="<?= $userId?'ok':'err' ?>"><?= esc($userId ?? '⚠ NOT SET') ?></td><td><?= ok($userId) ?></td></tr>
<tr><td>user_role</td><td class="<?= $userRole?'ok':'err' ?>"><b><?= esc($userRole ?? '⚠ NOT SET') ?></b></td><td><?= ok($userRole) ?></td></tr>
<tr><td>csrf_token</td><td><?= $csrfToken ? substr($csrfToken,0,16).'...' : '<span class="err">⚠ NOT SET</span>' ?></td><td><?= ok($csrfToken) ?></td></tr>
</table>

<?php if (!$tenantSlug): ?>
<div class="fix">⚠ Session not found. Open the debug page AFTER logging into PharmaCare — the session must exist.<br>
1. Go to <a href="<?= esc($baseUrl) ?>/pharmacy/medistore/login" style="color:#79c0ff">your login page</a><br>
2. Log in as Admin<br>
3. Then come back to this debug page</div>
<?php endif; ?>

<!-- ── 2. URLS ── -->
<h2>2. URL Construction</h2>
<table>
<tr><th>Variable</th><th>Value</th></tr>
<tr><td>$baseUrl (raw — no slug)</td><td class="warn"><?= esc($baseUrl) ?></td></tr>
<tr><td>Correct BASE_URL</td><td class="ok"><?= esc($correctBaseUrl) ?></td></tr>
<tr><td>Expected billing dashboard URL</td><td class="url"><?= esc($correctBaseUrl) ?>/billing/dashboard</td></tr>
<tr><td>Expected billing index URL</td><td class="url"><?= esc($correctBaseUrl) ?>/billing/index</td></tr>
</table>

<!-- ── 3. FILES ── -->
<h2>3. File Existence</h2>
<table>
<tr><th>File</th><th>Path</th><th>Found?</th></tr>
<tr><td>BillingController.php</td><td><?= esc($controllerPath ?: 'NOT FOUND in expected locations') ?></td><td><?= ok($controllerPath) ?></td></tr>
<tr><td>Billing view (index.php)</td><td><?= esc($viewPath ?: 'NOT FOUND — views/billing/index.php missing!') ?></td><td><?= ok($viewPath) ?></td></tr>
<tr><td>main.php layout</td><td><?= esc($mainPath ?: 'NOT FOUND') ?></td><td><?= ok($mainPath) ?></td></tr>
<tr><td>routes.php</td><td><?= esc($routesPath ?: 'NOT FOUND') ?></td><td><?= ok($routesPath) ?></td></tr>
</table>

<!-- ── 4. CONTROLLER ── -->
<h2>4. BillingController.php Checks</h2>
<?php if ($controllerPath): ?>
<table>
<tr><th>Check</th><th>Result</th></tr>
<tr><td>dashboard() method</td><td><?= ok($hasDashboard) ?> <?= $hasDashboard?'<span class="ok">Found</span>':'<span class="err">MISSING</span>' ?></td></tr>
<tr><td>heldBills() method</td><td><?= ok($hasHeldBills) ?> <?= $hasHeldBills?'<span class="ok">Found</span>':'<span class="err">MISSING — add the heldBills() method</span>' ?></td></tr>
<tr><td>'admin' in role permissions</td><td><?= ok($hasAdminRole) ?> <?= $hasAdminRole?'<span class="ok">Found</span>':'<span class="err">MISSING — admin gets forbidden on every call</span>' ?></td></tr>
<tr><td>Roles defined in hasPermission()</td><td><?= implode(' ', array_map(fn($r)=>"<span class='pill ".($r===$userRole?'pill-ok':'pill-err')."'>$r</span>", $rolesFound)) ?>
<br><small style="color:#8b949e">Your session role: <b><?= esc($userRole ?? 'unknown') ?></b> — must match one of the above</small></td></tr>
</table>
<?php else: ?>
<div class="fix">❌ BillingController.php not found! Check path: app/Modules/Billing/BillingController.php</div>
<?php endif; ?>

<!-- ── 5. MAIN.PHP ── -->
<h2>5. main.php — BASE_URL Check</h2>
<?php if ($mainPath): ?>
<table>
<tr><th>Check</th><th>Result</th></tr>
<tr><td>BASE_URL declaration count</td>
    <td><?= ok($baseUrlCount === 1) ?> 
    <?= $baseUrlCount === 1 
        ? '<span class="ok">Exactly 1 ✅</span>' 
        : '<span class="err">Found '.$baseUrlCount.' declarations — DOUBLE CONST crashes all JS!</span>' ?>
    </td></tr>
<tr><td>BASE_URL includes /pharmacy/</td>
    <td><?= ok($hasPharmacyInUrl) ?>
    <?= $hasPharmacyInUrl
        ? '<span class="ok">Yes ✅</span>'
        : '<span class="err">NO — AJAX calls will hit wrong URLs</span>' ?>
    </td></tr>
<tr><td>Broken comment present</td>
    <td><?= ok(!$hasBrokenComment) ?>
    <?= $hasBrokenComment
        ? '<span class="err">YES — old block still there! Delete lines with &lt;!-- Runtime constants - -&gt;</span>'
        : '<span class="ok">Clean ✅</span>' ?>
    </td></tr>
<tr><td>Actual BASE_URL line in file</td>
    <td><div class="code"><?= esc($baseUrlLine ?: 'Not found') ?></div></td></tr>
</table>
<?php else: ?>
<div class="fix">❌ main.php not found!</div>
<?php endif; ?>

<!-- ── 6. ROUTES ── -->
<h2>6. Routes Check</h2>
<?php if ($routesPath): ?>
<table>
<tr><th>Route</th><th>Registered?</th></tr>
<tr><td>GET /billing (page load)</td><td><?= ok(str_contains($routes,"'/billing'")) ?></td></tr>
<tr><td>GET /billing/index (AJAX)</td><td><?= ok($hasIndexRoute) ?> <?= $hasIndexRoute?'':'<span class="err">MISSING</span>' ?></td></tr>
<tr><td>GET /billing/dashboard (AJAX)</td><td><?= ok($hasDashRoute) ?> <?= $hasDashRoute?'':'<span class="err">MISSING</span>' ?></td></tr>
<tr><td>GET /billing/heldBills (AJAX)</td><td><?= ok($hasHeldRoute) ?> <?= $hasHeldRoute?'':'<span class="err">MISSING</span>' ?></td></tr>
<tr><td>Duplicate GET /billing routes</td><td><?= ok($dupBilling <= 1) ?> <?= $dupBilling > 1 ? '<span class="err">'.$dupBilling.' found — first match wins, may be wrong one</span>' : '<span class="ok">OK</span>' ?></td></tr>
</table>

<details style="margin-top:8px">
<summary style="cursor:pointer;color:#8b949e">Show all /billing routes in routes.php (<?= count($billingRoutes) ?> found)</summary>
<div class="code"><?= esc(implode("\n", $billingRoutes)) ?></div>
</details>
<?php else: ?>
<div class="fix">❌ routes.php not found!</div>
<?php endif; ?>

<!-- ── 7. LIVE TESTS ── -->
<h2>7. Live Endpoint Tests</h2>
<p style="color:#8b949e;margin:0 0 8px">These test the actual HTTP responses. You must be logged in for these to work.</p>
<?php
$testUrls = [
    'Billing page (GET)'          => $correctBaseUrl . '/billing',
    'Billing dashboard (AJAX GET)' => $correctBaseUrl . '/billing/dashboard',
    'Billing index (AJAX GET)'    => $correctBaseUrl . '/billing/index',
    'Billing heldBills (AJAX GET)' => $correctBaseUrl . '/billing/heldBills',
];
foreach ($testUrls as $label => $url):
?>
<button onclick="testUrl(<?= json_encode($label) ?>, <?= json_encode($url) ?>)"><?= esc($label) ?></button>
<?php endforeach; ?>
<div id="ajax-result">Click a button above — results appear here...</div>

<!-- ── 8. VIEW SOURCE ── -->
<h2>8. What BASE_URL actually renders in your browser</h2>
<p style="color:#8b949e;margin:0 0 8px">Open browser Console on the billing page and run:</p>
<div class="code">console.log('BASE_URL:', typeof BASE_URL !== 'undefined' ? BASE_URL : 'UNDEFINED — JS crashed before this line');
console.log('CSRF_TOKEN:', typeof CSRF_TOKEN !== 'undefined' ? CSRF_TOKEN : 'UNDEFINED');
console.log('All fetch calls blocked?', typeof apiFetch === 'undefined');</div>
<p style="color:#8b949e;font-size:12px">If BASE_URL is UNDEFINED → there's still a JS error above it. If it shows a URL without /pharmacy/ → main.php fix not saved.</p>

<script>
async function testUrl(label, url) {
    const el = document.getElementById('ajax-result');
    el.style.color = '#c9d1d9';
    el.textContent = 'Testing: ' + label + '\nURL: ' + url + '\n\nSending request...';
    try {
        const r = await fetch(url, {
            credentials: 'include',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        });
        const text = await r.text();
        let display = text;
        try { display = JSON.stringify(JSON.parse(text), null, 2); } catch(e) {}
        el.textContent = 'Label : ' + label
            + '\nURL   : ' + url
            + '\nStatus: ' + r.status + ' ' + r.statusText
            + '\n\n--- Response Body ---\n'
            + display.substring(0, 1000);
        el.style.color = r.ok ? '#3fb950' : '#f85149';
    } catch(e) {
        el.textContent = 'FETCH FAILED: ' + e.message + '\nURL: ' + url
            + '\n\nThis usually means:\n- Wrong URL (404 from web server)\n- CORS issue (unlikely on localhost)\n- Network blocked';
        el.style.color = '#f85149';
    }
}
</script>
</body>
</html>
