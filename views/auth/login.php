<?php // app/Views/auth/login.php
$clinicName = htmlspecialchars(\App\Core\Config::get('CLINIC_NAME') ?? 'PharmaCare');
$error      = htmlspecialchars($error ?? '');
// Build base URL robustly: strip everything from /pharmacy/ onwards
$_reqUri    = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$_pharmaPos = strpos($_reqUri, '/pharmacy/');
$baseUrl    = $_pharmaPos !== false
    ? rtrim(substr($_reqUri, 0, $_pharmaPos), '/')
    : rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$slug       = $_SESSION['tenant_slug'] ?? '';
$actionUrl  = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $baseUrl . '/pharmacy/' . $slug . '/login';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PharmaCare — Login</title>
    <link rel="stylesheet" href="<?= $baseUrl ?>/assets/vendor/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= $baseUrl ?>/assets/css/pharmacy.css">
    <style>
        /* ── Login page layout ─────────────────────────────── */
        body.login-page {
            min-height: 100vh;
            height: auto !important;
            overflow: auto !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            background: linear-gradient(135deg, #1E4480 0%, #2D5FA6 50%, #4A7EC4 100%) !important;
        }

        /* ── Card wrapper ──────────────────────────────────── */
        .login-outer {
            width: 100%;
            max-width: 420px;
            padding: 1rem;
        }

        /* ── Card ──────────────────────────────────────────── */
        .login-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.25);
            overflow: hidden;
        }

        /* ── Card top accent bar ───────────────────────────── */
        .login-card-top {
            height: 5px;
            background: linear-gradient(90deg, #7C3AED, #2D5FA6, #4A7EC4);
        }

        /* ── Card body ─────────────────────────────────────── */
        .login-card-body {
            padding: 2.5rem 2.5rem 2rem;
        }

        /* ── Logo area ─────────────────────────────────────── */
        .login-logo-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 6px;
        }
        .login-logo-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: linear-gradient(135deg, #7C3AED, #2D5FA6);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            color: #fff;
            font-weight: 800;
            flex-shrink: 0;
        }
        .login-logo-text {
            font-size: 1.5rem;
            font-weight: 800;
            color: #18243A;
            letter-spacing: -0.5px;
            font-family: 'Instrument Sans', 'DM Sans', sans-serif;
        }
        .login-subtitle {
            font-size: 0.82rem;
            color: #7F96B0;
            margin-bottom: 1.75rem;
            margin-left: 56px; /* align with logo text */
        }

        /* ── Divider ───────────────────────────────────────── */
        .login-divider {
            border: none;
            border-top: 1px solid #E6ECF4;
            margin: 0 0 1.5rem;
        }

        /* ── Labels ────────────────────────────────────────── */
        .login-label {
            display: block;
            font-size: 0.78rem;
            font-weight: 700;
            color: #3D5068;
            margin-bottom: 0.35rem;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        /* ── Inputs ────────────────────────────────────────── */
        .login-input {
            display: block;
            width: 100%;
            height: 46px;
            padding: 0 14px;
            font-size: 0.9rem;
            color: #18243A;
            background: #F4F7FC;
            border: 1.5px solid #E6ECF4;
            border-radius: 10px;
            transition: border-color .15s, box-shadow .15s, background .15s;
            box-sizing: border-box;
            font-family: inherit;
        }
        .login-input:focus {
            border-color: #2D5FA6;
            background: #fff;
            box-shadow: 0 0 0 3px rgba(45,95,166,.12);
            outline: none;
        }
        .login-input.is-invalid {
            border-color: #C0353A;
            background: #fff;
        }
        .login-input::placeholder { color: #B0BEC5; }

        /* ── Password wrapper ──────────────────────────────── */
        .pw-wrap {
            position: relative;
        }
        .pw-wrap .login-input {
            padding-right: 46px;
        }
        .pw-toggle {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: #7F96B0;
            font-size: 1rem;
            line-height: 1;
            padding: 0;
            transition: color .15s;
        }
        .pw-toggle:hover { color: #2D5FA6; }

        /* ── Validation ────────────────────────────────────── */
        .field-error {
            display: none;
            font-size: 0.75rem;
            color: #C0353A;
            margin-top: 5px;
            font-weight: 500;
        }
        .login-input.is-invalid ~ .field-error { display: block; }

        /* ── Form groups ───────────────────────────────────── */
        .login-group { margin-bottom: 1.1rem; }

        /* ── Alert ─────────────────────────────────────────── */
        .login-alert {
            background: #FCEAEB;
            border: 1px solid #f5c6cb;
            border-left: 4px solid #C0353A;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 0.83rem;
            color: #721c24;
            margin-bottom: 1.25rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* ── Button ────────────────────────────────────────── */
        .login-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            height: 48px;
            background: linear-gradient(135deg, #1E4480, #2D5FA6);
            border: none;
            border-radius: 10px;
            color: #fff;
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            letter-spacing: 0.3px;
            transition: opacity .15s, transform .1s;
            margin-top: 1.25rem;
            font-family: inherit;
        }
        .login-btn:hover  { opacity: 0.92; transform: translateY(-1px); }
        .login-btn:active { opacity: 1; transform: translateY(0); }
        .login-btn:focus  { outline: none; box-shadow: 0 0 0 3px rgba(45,95,166,.3); }

        /* ── Footer ────────────────────────────────────────── */
        .login-footer {
            text-align: center;
            font-size: 0.75rem;
            color: rgba(255,255,255,0.6);
            margin-top: 1.25rem;
        }

        /* ── Responsive ────────────────────────────────────── */
        @media (max-width: 480px) {
            .login-card-body { padding: 1.75rem 1.5rem 1.5rem; }
            .login-logo-text { font-size: 1.25rem; }
            .login-subtitle  { margin-left: 0; }
        }
    </style>
</head>
<body class="login-page">

<div class="login-outer">
    <div class="login-card">

        <!-- Top accent bar -->
        <div class="login-card-top"></div>

        <div class="login-card-body">

            <!-- Logo -->
            <div class="login-logo-wrap">
                <div class="login-logo-icon">P</div>
                <div class="login-logo-text">PharmaCare</div>
            </div>
            <div class="login-subtitle"><?= $clinicName ?></div>

            <hr class="login-divider">

            <!-- Error alert -->
            <?php if ($error !== ''): ?>
                <div class="login-alert">
                    ⚠️ <?= $error ?>
                </div>
            <?php endif; ?>

            <!-- Form -->
            <form id="login-form" method="POST" action="<?= $actionUrl ?>" novalidate>

                <div class="login-group">
                    <label class="login-label" for="email">Email Address</label>
                    <input type="email" name="email" id="email"
                           class="login-input" required autofocus
                           placeholder="admin@pharmacare.com"
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                    <div class="field-error">Please enter a valid email address.</div>
                </div>

                <div class="login-group">
                    <label class="login-label" for="password">Password</label>
                    <div class="pw-wrap">
                        <input type="password" name="password" id="password"
                               class="login-input" required
                               placeholder="••••••••">
                        <button type="button" id="toggle-pw" class="pw-toggle"
                                title="Show / hide password">&#128065;</button>
                    </div>
                    <div class="field-error">Password is required.</div>
                </div>

                <button type="submit" class="login-btn">
                    <span>&#128274;</span> Sign In
                </button>

            </form>

        </div>
    </div>

    <div class="login-footer">
        PharmaCare &copy; <?= date('Y') ?> &nbsp;·&nbsp; Medistore ERP
    </div>
</div>

<script src="<?= $baseUrl ?>/assets/vendor/jquery/jquery-3.7.1.min.js"></script>
<script src="<?= $baseUrl ?>/assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
    // Password toggle
    document.getElementById('toggle-pw').addEventListener('click', function () {
        var pw = document.getElementById('password');
        pw.type = pw.type === 'password' ? 'text' : 'password';
        this.innerHTML = pw.type === 'password' ? '&#128065;' : '&#128064;';
    });

    // Client-side validation on submit
    document.getElementById('login-form').addEventListener('submit', function (e) {
        var email = document.getElementById('email');
        var pw    = document.getElementById('password');
        var valid = true;

        email.classList.remove('is-invalid');
        pw.classList.remove('is-invalid');

        if (!email.value || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value)) {
            email.classList.add('is-invalid');
            valid = false;
        }
        if (!pw.value) {
            pw.classList.add('is-invalid');
            valid = false;
        }
        if (!valid) e.preventDefault();
    });
})();
</script>
</body>
</html>
