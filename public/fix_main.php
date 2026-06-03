<?php
/**
 * EMERGENCY FIX SCRIPT
 * Place at: C:\xampp\htdocs\pharmacare\public\fix_main.php
 * Run ONCE at: http://localhost/pharmacare/public/fix_main.php
 * DELETE AFTER RUNNING!
 */

$mainCandidates = [
    dirname(__DIR__) . '/views/layouts/main.php',
    dirname(__DIR__) . '/Views/layouts/main.php',
];

$mainPath = '';
foreach ($mainCandidates as $c) {
    if (file_exists($c)) { $mainPath = $c; break; }
}

if (!$mainPath) {
    die('<span style="color:red">❌ main.php not found!</span>');
}

$content = file_get_contents($mainPath);

// Count current BASE_URL declarations
$count = substr_count($content, 'const BASE_URL');

echo "<pre>";
echo "File: $mainPath\n";
echo "BASE_URL declarations found: $count\n\n";
echo "--- Current runtime constants section ---\n";

// Show what's currently in the file around BASE_URL
$lines = explode("\n", $content);
foreach ($lines as $i => $line) {
    if (str_contains($line, 'BASE_URL') || str_contains($line, 'CSRF_TOKEN') || 
        str_contains($line, 'TENANT_SLUG') || str_contains($line, 'Runtime constants')) {
        echo "Line " . ($i+1) . ": " . htmlspecialchars($line) . "\n";
    }
}
echo "\n";

// ── THE FIX ──────────────────────────────────────────────────────────────────
// Remove ALL existing runtime constant script blocks (both old and new)
// Pattern 1: old broken comment block
$content = preg_replace(
    '/<!--\s*Runtime constants\s*-\s*->\s*\n<script>\s*\nconst BASE_URL[^<]*<\/script>\s*\n/s',
    '',
    $content
);

// Pattern 2: any script block with const BASE_URL
$content = preg_replace(
    '/<script>\s*\nconst BASE_URL[^<]*<\/script>\s*\n/s',
    '',
    $content
);

// Pattern 3: broader match — any <!-- Runtime constants --> + script with BASE_URL
$content = preg_replace(
    '/<!--[^>]*Runtime constants[^>]*-->\s*\n<script>\s*\nconst BASE_URL[^<]*<\/script>/s',
    '',
    $content
);

// Now insert the ONE correct block just before <!-- Dock engine -->
$replacement = '<!-- Runtime constants -->
<script>
const BASE_URL    = \'<?= rtrim($baseUrl, \'/\') ?>/pharmacy/<?= htmlspecialchars($_SESSION[\'tenant_slug\'] ?? \'\', ENT_QUOTES) ?>\';
const TENANT_SLUG = \'<?= htmlspecialchars($_SESSION[\'tenant_slug\'] ?? \'\', ENT_QUOTES) ?>\';
const CSRF_TOKEN  = \'<?= htmlspecialchars($_SESSION[\'csrf_token\'] ?? \'\', ENT_QUOTES) ?>\';
</script>
<!-- Dock engine -->';

$content = str_replace('<!-- Dock engine -->', $replacement, $content);

// Verify result
$newCount = substr_count($content, 'const BASE_URL');
echo "After fix — BASE_URL declarations: $newCount\n\n";

if ($newCount !== 1) {
    echo "❌ Fix failed — count is $newCount not 1. Manual edit needed.\n";
    echo "Showing all BASE_URL lines:\n";
    foreach (explode("\n", $content) as $i => $line) {
        if (str_contains($line, 'BASE_URL')) {
            echo "  Line " . ($i+1) . ": " . htmlspecialchars($line) . "\n";
        }
    }
} else {
    // Save the file
    $bytes = file_put_contents($mainPath, $content);
    if ($bytes === false) {
        echo "❌ Could not write file! Check folder permissions.\n";
        echo "Try: right-click views/layouts/ folder → Properties → Security → give write permission\n";
    } else {
        echo "✅ SUCCESS! main.php saved ($bytes bytes written)\n\n";
        echo "New runtime constants section:\n";
        foreach (explode("\n", $content) as $i => $line) {
            if (str_contains($line, 'BASE_URL') || str_contains($line, 'CSRF_TOKEN') ||
                str_contains($line, 'TENANT_SLUG') || str_contains($line, 'Runtime constants') ||
                str_contains($line, 'Dock engine')) {
                echo "  Line " . ($i+1) . ": " . htmlspecialchars($line) . "\n";
            }
        }
        echo "\n\n✅ Now:\n";
        echo "1. Delete this file (fix_main.php)\n";
        echo "2. Go to billing page\n";
        echo "3. Open Console and run: console.log('BASE_URL:', BASE_URL)\n";
        echo "4. Should show: http://localhost/pharmacare/public/pharmacy/medistore\n";
    }
}
echo "</pre>";
