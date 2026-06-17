<?php
// app/Views/auth/select_counter.php
// Shown after login for biller/cashier roles when multiple counters exist.
// Variables available: $counters (array), $error (string), $actionUrl (string)

$clinicName = htmlspecialchars(\App\Core\Config::get('CLINIC_NAME') ?? 'PharmaCare');
$error      = htmlspecialchars($error ?? '');
$baseUrl    = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$userName   = htmlspecialchars($_SESSION['user_name'] ?? $_SESSION['name'] ?? 'Biller');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PharmaCare — Select Counter</title>
    <link rel="stylesheet" href="<?= $baseUrl ?>/assets/vendor/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= $baseUrl ?>/assets/css/pharmacy.css">
    <style>
        body.login-page {
            min-height: 100vh;
            height: auto !important;
            overflow: auto !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            background: linear-gradient(135deg, #1E4480 0%, #2D5FA6 50%, #4A7EC4 100%) !important;
        }
        .login-outer { width: 100%; max-width: 420px; padding: 1rem; }
        .login-card { background: #fff; border-radius: 16px; box-shadow: 0 20px 60px rgba(0,0,0,0.25); overflow: hidden; }
        .login-card-top { height: 5px; background: linear-gradient(90deg, #7C3AED, #2D5FA6, #4A7EC4); }
        .login-card-body { padding: 2.5rem 2.5rem 2rem; }
        .login-logo-wrap { display: flex; align-items: center; gap: 12px; margin-bottom: 6px; }
        .login-logo-icon { width: 44px; height: 44px; border-radius: 12px; background: linear-gradient(135deg, #7C3AED, #2D5FA6); display: flex; align-items: center; justify-content: center; font-size: 20px; color: #fff; font-weight: 800; flex-shrink: 0; }
        .login-logo-text { font-size: 1.5rem; font-weight: 800; color: #18243A; letter-spacing: -0.5px; font-family: 'Instrument Sans','DM Sans',sans-serif; }
        .login-subtitle { font-size: 0.82rem; color: #7F96B0; margin-bottom: 1.75rem; margin-left: 56px; }
        .login-divider { border: none; border-top: 1px solid #E6ECF4; margin: 0 0 1.5rem; }
        .login-label { display: block; font-size: 0.78rem; font-weight: 700; color: #3D5068; margin-bottom: 0.35rem; text-transform: uppercase; letter-spacing: 0.4px; }
        .login-alert { background: #FCEAEB; border: 1px solid #f5c6cb; border-left: 4px solid #C0353A; border-radius: 8px; padding: 10px 14px; font-size: 0.83rem; color: #721c24; margin-bottom: 1.25rem; display: flex; align-items: center; gap: 8px; }
        .login-btn { display: flex; align-items: center; justify-content: center; gap: 8px; width: 100%; height: 48px; background: linear-gradient(135deg, #1E4480, #2D5FA6); border: none; border-radius: 10px; color: #fff; font-size: 0.95rem; font-weight: 700; cursor: pointer; letter-spacing: 0.3px; transition: opacity .15s, transform .1s; margin-top: 1.25rem; font-family: inherit; }
        .login-btn:hover { opacity: 0.92; transform: translateY(-1px); }
        .login-footer { text-align: center; font-size: 0.75rem; color: rgba(255,255,255,0.6); margin-top: 1.25rem; }

        /* Counter card grid */
        .counter-grid { display: grid; gap: 10px; margin-bottom: 1rem; }
        .counter-card { position: relative; }
        .counter-card input[type="radio"] { position: absolute; opacity: 0; width: 0; height: 0; }
        .counter-card label {
            display: flex; align-items: center; gap: 12px;
            padding: 14px 16px;
            border: 2px solid #E6ECF4;
            border-radius: 12px;
            cursor: pointer;
            transition: all .15s;
            background: #F4F7FC;
        }
        .counter-card input[type="radio"]:checked + label {
            border-color: #2D5FA6;
            background: #EBF2FB;
            box-shadow: 0 0 0 3px rgba(45,95,166,.12);
        }
        .counter-card label:hover { border-color: #2D5FA6; background: #EBF2FB; }
        .counter-icon { width: 38px; height: 38px; border-radius: 10px; background: #2D5FA6; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0; }
        .counter-card input[type="radio"]:checked + label .counter-icon { background: #1E4480; }
        .counter-name { font-size: 0.95rem; font-weight: 700; color: #18243A; }
        .counter-sub { font-size: 0.75rem; color: #7F96B0; margin-top: 1px; }
        .check-ring { margin-left: auto; width: 22px; height: 22px; border-radius: 50%; border: 2px solid #CBD5E1; display: flex; align-items: center; justify-content: center; transition: all .15s; }
        .counter-card input[type="radio"]:checked + label .check-ring { border-color: #2D5FA6; background: #2D5FA6; color: #fff; }

        /* User greeting */
        .greeting { font-size: 0.88rem; color: #5A718A; margin-bottom: 1.5rem; background: #F0F6FF; border-radius: 8px; padding: 9px 13px; }
        .greeting strong { color: #18243A; }
    </style>
</head>
<body class="login-page">

<div class="login-outer">
    <div class="login-card">
        <div class="login-card-top"></div>
        <div class="login-card-body">

            <div class="login-logo-wrap">
                <div class="login-logo-icon">P</div>
                <div class="login-logo-text">PharmaCare</div>
            </div>
            <div class="login-subtitle"><?= $clinicName ?></div>

            <hr class="login-divider">

            <div class="greeting">
                Welcome back, <strong><?= $userName ?></strong>. Please select your counter to begin.
            </div>

            <?php if ($error !== ''): ?>
                <div class="login-alert">⚠️ <?= $error ?></div>
            <?php endif; ?>

            <form id="counter-form" method="POST" action="<?= htmlspecialchars($actionUrl) ?>">
                <label class="login-label">Select Counter</label>
                <div class="counter-grid">
                    <?php foreach ($counters as $i => $c): ?>
                    <div class="counter-card">
                        <input type="radio"
                               name="counter_id"
                               id="counter-<?= (int)$c['nId'] ?>"
                               value="<?= (int)$c['nId'] ?>"
                               <?= $i === 0 ? 'checked' : '' ?>>
                        <label for="counter-<?= (int)$c['nId'] ?>">
                            <div class="counter-icon">&#128736;</div>
                            <div>
                                <div class="counter-name"><?= htmlspecialchars($c['vCounterName']) ?></div>
                                <div class="counter-sub">Counter #<?= (int)$c['nId'] ?></div>
                            </div>
                            <div class="check-ring"><?php if ($i === 0): ?>&#10003;<?php endif; ?></div>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>

                <button type="submit" class="login-btn">
                    &#128269; Start Billing Session
                </button>
            </form>

        </div>
    </div>

    <div class="login-footer">
        PharmaCare &copy; <?= date('Y') ?> &nbsp;·&nbsp; Medistore ERP
    </div>
</div>

<script src="<?= $baseUrl ?>/assets/vendor/jquery/jquery-3.7.1.min.js"></script>
<script>
(function() {
    // Update check ring on selection change
    document.querySelectorAll('input[name="counter_id"]').forEach(function(radio) {
        radio.addEventListener('change', function() {
            document.querySelectorAll('.check-ring').forEach(function(ring) {
                ring.innerHTML = '';
            });
            var label = document.querySelector('label[for="' + this.id + '"]');
            if (label) label.querySelector('.check-ring').innerHTML = '&#10003;';
        });
    });

    // Prevent double-submit
    document.getElementById('counter-form').addEventListener('submit', function() {
        var btn = this.querySelector('button[type="submit"]');
        if (btn) { btn.disabled = true; btn.innerHTML = '&#8987; Loading…'; }
    });
})();
</script>
</body>
</html>
