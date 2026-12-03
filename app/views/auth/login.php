<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <script>
        (function () {
            try {
                if ((window.matchMedia && (matchMedia('(display-mode: standalone)').matches
                        || matchMedia('(display-mode: minimal-ui)').matches))
                    || navigator.standalone === true) {
                    document.documentElement.classList.add('pwa-standalone');
                }
            } catch (e) { /* abaikan */ }
        })();
    </script>
    <title>Login - <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= assetUrl('/assets/img/logo-hme.png') ?>">

    <?php /* ---- PWA (sama seperti layout utama, supaya bisa di-install dari halaman login) ---- */ ?>
    <link rel="manifest" href="<?= BASE_URL ?>/manifest.webmanifest">
    <meta name="theme-color" content="#0A66CC">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <?php /* Disamakan dengan layout utama (header.php) -- lihat catatan di sana. */ ?>
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="HEXA STOK">
    <link rel="apple-touch-icon" href="<?= BASE_URL ?>/assets/img/pwa/apple-touch-icon.png">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= BASE_URL ?>/assets/img/pwa/favicon-32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= BASE_URL ?>/assets/img/pwa/favicon-16.png">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?= assetUrl('/assets/css/variables.css') ?>" rel="stylesheet">
    <link href="<?= assetUrl('/assets/css/layout.css') ?>" rel="stylesheet">
    <link href="<?= assetUrl('/assets/css/cards.css') ?>" rel="stylesheet">
    <link href="<?= assetUrl('/assets/css/buttons.css') ?>" rel="stylesheet">
    <link href="<?= assetUrl('/assets/css/forms.css') ?>" rel="stylesheet">
    <link href="<?= assetUrl('/assets/css/badges.css') ?>" rel="stylesheet">
    <link href="<?= assetUrl('/assets/css/alerts.css') ?>" rel="stylesheet">
    <link href="<?= assetUrl('/assets/css/utilities.css') ?>" rel="stylesheet">
    <link href="<?= assetUrl('/assets/css/pwa.css') ?>" rel="stylesheet">
    <link href="<?= assetUrl('/assets/css/theme-ref.css') ?>" rel="stylesheet">
    <style>
        /* =========================================================
           LOGIN -- split: panel biru melengkung + ilustrasi (kiri),
           form garis-bawah (kanan). Mobile: ilustrasi di atas.
           Di-scope ke .login-* (login memakai Controller::viewPlain,
           di luar layout utama).
           ========================================================= */
        html { background: #fff; overflow-x: hidden; }
        body {
            margin: 0;
            min-height: 100vh;
            min-height: 100dvh;
            background: #fff;
            overflow-x: hidden;
        }
        .login-viewport {
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
        }
        .login-split {
            flex: 1 0 auto;
            display: grid;
            grid-template-columns: minmax(0, 1fr);
        }

        /* ---- panel ilustrasi ---- */
        .login-hero {
            position: relative;
            display: flex;
            align-items: flex-end;
            justify-content: center;
            /* + safe-area: konten tidak ketimpa notch/status bar di PWA iOS (area ini biru) */
            padding: calc(env(safe-area-inset-top, 0px) + 18px) 14px 14px;
            overflow: visible;
        }
        .login-hero-bg {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
        }
        .login-hero-bg.is-desktop { display: none; }
        .login-scene {
            position: relative;
            z-index: 1;
            display: block;
            width: min(100%, 520px);
            height: auto;
            overflow: visible;
        }

        /* ---- panel form ---- */
        .login-main {
            position: relative;
            z-index: 2;
            display: flex;
            align-items: flex-start;
            justify-content: center;
            padding: clamp(20px, 5vw, 36px) max(22px, env(safe-area-inset-right, 0px)) 8px max(22px, env(safe-area-inset-left, 0px));
        }
        .login-card {
            width: 100%;
            max-width: 380px;
        }

        .login-lockup {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            margin-bottom: 4px;
        }
        .login-logo { display: inline-flex; width: clamp(48px, 13vw, 58px); height: clamp(48px, 13vw, 58px); flex: none; }
        .login-logo img { width: 100%; height: 100%; object-fit: contain; }
        .login-title {
            margin: 0;
            font-size: clamp(1.55rem, 6vw, 1.95rem);
            font-weight: 800;
            letter-spacing: .01em;
            line-height: 1.05;
            color: #1B2A4A;
        }
        .login-subtitle {
            margin: 0 0 clamp(22px, 5vw, 30px);
            text-align: center;
            font-size: .95rem;
            font-weight: 600;
            color: #0A66CC;
        }

        .login-alert {
            font-size: clamp(.8rem, 3.4vw, .875rem);
            line-height: 1.5;
            padding: .625rem .8rem;
            border-radius: 10px;
            margin-bottom: clamp(14px, 3.5vw, 18px);
        }
        .login-alert strong { font-weight: 700; white-space: nowrap; }

        .login-form { margin: 0; }
        .login-field {
            position: relative;
            margin-bottom: 22px;
            padding-left: 30px;
        }
        .login-field-icon {
            position: absolute;
            left: 3px;
            bottom: 9px;
            font-size: 1.1rem;
            line-height: 1;
            color: #56627D;
            pointer-events: none;
        }
        .login-field > label {
            display: block;
            margin: 0;
            font-weight: 600;
            font-size: .74rem;
            color: #7A869A;
        }
        .login-card .form-control {
            min-height: 38px;
            padding: 5px 0 8px;
            font-size: 16px;            /* >=16px: cegah auto-zoom iOS saat fokus */
            color: #1B2A4A;
            background: transparent;
            border: 0;
            border-bottom: 1.5px solid #9AA6B8;
            border-radius: 0;
            box-shadow: none;
        }
        .login-card .form-control:focus {
            border-bottom-color: #0A66CC;
            box-shadow: 0 1px 0 0 #0A66CC;
            background: transparent;
        }
        .login-card .form-control:disabled { background: transparent; opacity: .6; }

        .login-password { position: relative; }
        .login-password .form-control { padding-right: 40px; }
        .login-eye {
            position: absolute;
            top: 0;
            right: 0;
            width: 40px;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 0;
            background: transparent;
            color: #7A869A;
            font-size: 1.05rem;
            cursor: pointer;
        }
        .login-eye:hover { color: #1B2A4A; }
        .login-eye:disabled { opacity: .45; cursor: not-allowed; }

        /* Tombol pil biru + lingkaran hijau berikon di kiri (referensi) */
        .login-card .btn.login-submit {
            position: relative;
            width: 100%;
            min-height: 46px;
            margin-top: 8px;
            padding: 0 20px 0 56px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 0;
            border-radius: 999px;
            background: #0A66CC;
            color: #fff;
            font-weight: 700;
            font-size: .95rem;
            letter-spacing: .08em;
            text-transform: uppercase;
            box-shadow: 0 8px 18px -8px rgba(10, 102, 204, .7);
            transition: background-color .15s ease, box-shadow .15s ease;
        }
        .login-card .btn.login-submit:hover:not(:disabled) { background: #0856AA; }
        .login-card .btn.login-submit:disabled { opacity: .6; }
        .login-submit i {
            position: absolute;
            left: 4px;
            top: 4px;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #6BD07A;
            color: #fff;
            font-size: 1.1rem;
        }

        .login-foot {
            flex-shrink: 0;
            text-align: center;
            color: #8A94A8;
            font-size: clamp(10px, 2.8vw, 11.5px);
            line-height: 1.5;
            padding: 18px 16px calc(18px + env(safe-area-inset-bottom, 0px));
        }

        @media (min-width: 576px) {
            .login-scene { width: min(100%, 600px); }
        }

        /* ---- desktop / tablet landscape ---- */
        @media (min-width: 992px) {
            .login-split { grid-template-columns: minmax(0, 1.2fr) minmax(0, .8fr); }
            .login-hero {
                min-height: 100vh;
                min-height: 100dvh;
                align-items: center;
                padding: 40px 0 40px 28px;
            }
            .login-hero-bg.is-mobile { display: none; }
            .login-hero-bg.is-desktop { display: block; }
            .login-scene { width: min(100%, 780px); }
            .login-main { align-items: center; padding: 40px 32px; }
            .login-foot { position: fixed; right: 0; bottom: 0; width: 40%; padding-top: 10px; }
        }

        /* Layar pendek -- rapatkan */
        @media (max-height: 640px) and (min-width: 992px) {
            .login-scene { width: min(100%, 540px); }
        }

        /* ---- animasi ilustrasi (siklus 14 dtk, berulang) ---- */
        .ls-worker, .ls-card, .ls-carry, .ls-free, .ls-topbox, .ls-bar, .ls-badge, .ls-nod, .ls-plant, .ls-leg {
            transform-box: fill-box;
        }
        .ls-worker {
            transform-box: view-box;
            transform-origin: 115px 0;
            animation: ls-worker 14s linear infinite;
        }
        .ls-leg { transform-box: view-box; transform-origin: 115px 332px; }
        .ls-legA { animation: ls-legA 14s linear infinite; }
        .ls-legB { animation: ls-legB 14s linear infinite; }
        .ls-carry { animation: ls-carry 14s linear infinite; }
        .ls-free { opacity: 0; animation: ls-free 14s linear infinite; }
        .ls-topbox { opacity: 0; animation: ls-topbox 14s linear infinite; }
        .ls-card { opacity: 0; transform-origin: center; }
        .ls-c1 { animation: ls-card 14s ease-in-out infinite; }
        .ls-c2 { animation: ls-card 14s ease-in-out .7s infinite; }
        .ls-c3 { animation: ls-card 14s ease-in-out 1.4s infinite; }
        .ls-bar { transform-origin: 50% 100%; animation: ls-bar 14s ease-in-out infinite; }
        .ls-badge { transform-origin: center; animation: ls-badge 14s ease-in-out infinite; }
        .login-submit:not(:disabled) i { animation: ls-pulse 14s ease-out infinite; }
        .ls-nod { transform-box: view-box; transform-origin: 274px 208px; animation: ls-nod 3.2s ease-in-out infinite alternate; }
        .ls-plant { transform-origin: 50% 100%; animation: ls-sway 5s ease-in-out infinite alternate; }
        .ls-plant-r { animation-delay: -2s; }

        @keyframes ls-worker {
            0%   { transform: translateX(-330px) scaleX(1); }
            30%  { transform: translateX(0) scaleX(1); }
            34%  { transform: translateX(0) scaleX(1); }
            34.5%{ transform: translateX(0) scaleX(-1); }
            38%  { transform: translateX(0) scaleX(-1); }
            66%  { transform: translateX(-330px) scaleX(-1); }
            100% { transform: translateX(-330px) scaleX(-1); }
        }
        @keyframes ls-legA {0%{transform:rotate(0deg)}0.01%{transform:rotate(26deg)}2%{transform:rotate(-26deg)}4%{transform:rotate(26deg)}6%{transform:rotate(-26deg)}8%{transform:rotate(26deg)}10%{transform:rotate(-26deg)}12%{transform:rotate(26deg)}14%{transform:rotate(-26deg)}16%{transform:rotate(26deg)}18%{transform:rotate(-26deg)}20%{transform:rotate(26deg)}22%{transform:rotate(-26deg)}24%{transform:rotate(26deg)}26%{transform:rotate(-26deg)}28%{transform:rotate(26deg)}30%{transform:rotate(0deg)}38%{transform:rotate(26deg)}40%{transform:rotate(-26deg)}42%{transform:rotate(26deg)}44%{transform:rotate(-26deg)}46%{transform:rotate(26deg)}48%{transform:rotate(-26deg)}50%{transform:rotate(26deg)}52%{transform:rotate(-26deg)}54%{transform:rotate(26deg)}56%{transform:rotate(-26deg)}58%{transform:rotate(26deg)}60%{transform:rotate(-26deg)}62%{transform:rotate(26deg)}64%{transform:rotate(-26deg)}66%{transform:rotate(0deg)}100%{transform:rotate(0deg)}}
        @keyframes ls-legB {0%{transform:rotate(0deg)}0.01%{transform:rotate(-26deg)}2%{transform:rotate(26deg)}4%{transform:rotate(-26deg)}6%{transform:rotate(26deg)}8%{transform:rotate(-26deg)}10%{transform:rotate(26deg)}12%{transform:rotate(-26deg)}14%{transform:rotate(26deg)}16%{transform:rotate(-26deg)}18%{transform:rotate(26deg)}20%{transform:rotate(-26deg)}22%{transform:rotate(26deg)}24%{transform:rotate(-26deg)}26%{transform:rotate(26deg)}28%{transform:rotate(-26deg)}30%{transform:rotate(0deg)}38%{transform:rotate(-26deg)}40%{transform:rotate(26deg)}42%{transform:rotate(-26deg)}44%{transform:rotate(26deg)}46%{transform:rotate(-26deg)}48%{transform:rotate(26deg)}50%{transform:rotate(-26deg)}52%{transform:rotate(26deg)}54%{transform:rotate(-26deg)}56%{transform:rotate(26deg)}58%{transform:rotate(-26deg)}60%{transform:rotate(26deg)}62%{transform:rotate(-26deg)}64%{transform:rotate(26deg)}66%{transform:rotate(0deg)}100%{transform:rotate(0deg)}}
        @keyframes ls-carry { 0%, 33% { opacity: 1; } 33.5%, 100% { opacity: 0; } }
        @keyframes ls-free  { 0%, 33.5% { opacity: 0; } 34%, 100% { opacity: 1; } }
        @keyframes ls-topbox {
            0%, 33% { opacity: 0; }
            33.5%, 92% { opacity: 1; }
            97%, 100% { opacity: 0; }
        }
        @keyframes ls-card {
            0%, 34%  { opacity: 0; transform: translate(0, -20px) scale(.3); }
            38%      { opacity: 1; transform: translate(0, -80px) scale(1); }
            50%      { opacity: 1; transform: translate(150px, -175px) scale(.95); }
            62%      { opacity: 1; transform: translate(340px, -190px) scale(.85); }
            74%      { opacity: .9; transform: translate(560px, -170px) scale(.6); }
            78%      { opacity: 0; transform: translate(620px, -165px) scale(.45); }
            100%     { opacity: 0; transform: translate(620px, -165px) scale(.45); }
        }
        /* denyut lingkaran hijau tombol Login saat laporan baru "masuk" */
        @keyframes ls-pulse {
            0%, 70% { box-shadow: 0 0 0 0 rgba(107, 208, 122, 0); }
            74% { box-shadow: 0 0 0 0 rgba(107, 208, 122, .65); }
            84%, 100% { box-shadow: 0 0 0 14px rgba(107, 208, 122, 0); }
        }
        @keyframes ls-bar {
            0%, 36% { transform: scaleY(.3); }
            52%, 90% { transform: scaleY(1); }
            97%, 100% { transform: scaleY(.3); }
        }
        @keyframes ls-badge {
            0%, 48% { opacity: 0; transform: scale(.6); }
            54% { opacity: 1; transform: scale(1.12); }
            58%, 86% { opacity: 1; transform: scale(1); }
            92%, 100% { opacity: 0; transform: scale(.6); }
        }
        @keyframes ls-nod { from { transform: rotate(0deg); } to { transform: rotate(3deg); } }
        @keyframes ls-sway { from { transform: rotate(-1.6deg); } to { transform: rotate(1.6deg); } }

        /* Hormati preferensi "kurangi gerakan": tampilkan adegan statis */
        @media (prefers-reduced-motion: reduce) {
            .ls-worker, .ls-leg, .ls-carry, .ls-free, .ls-card, .ls-bar, .ls-badge, .ls-nod, .ls-plant,
            .login-submit i { animation: none !important; }
            .ls-worker { display: none; }
            .ls-topbox { animation: none !important; opacity: 1; }
        }
    </style>
</head>
<body>
    <div class="login-viewport">
        <div class="login-split">
            <aside class="login-hero" aria-hidden="false">
                <!-- latar biru melengkung (mobile) -->
                <svg class="login-hero-bg is-mobile" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M0 0 H100 V80 C82 72 66 94 46 89 C28 85 14 99 0 93 Z" fill="#0A66CC"/>
                </svg>
                <!-- latar biru melengkung (desktop) -->
                <svg class="login-hero-bg is-desktop" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M0 0 H100 C93 28 74 52 66 100 H0 Z" fill="#0A66CC"/>
                    <path d="M0 100 V76 C14 72 30 86 40 100 Z" fill="#fff"/>
                </svg>
                <?php require __DIR__ . '/_login_scene.php'; ?>
            </aside>

            <main class="login-main">
                <section class="login-card">
                    <div class="login-lockup">
                        <span class="login-logo"><img src="<?= assetUrl('/assets/img/logo-hme.png') ?>" alt="Logo HME"></span>
                        <h1 class="login-title"><?= e(APP_NAME) ?></h1>
                    </div>
                    <p class="login-subtitle">Silakan login untuk melanjutkan</p>

                <?php
                    $lockRemaining = (int) ($lockRemaining ?? 0);
                    $isLocked = $lockRemaining > 0;
                    $lockUntilMs = $isLocked ? (time() + $lockRemaining) * 1000 : 0;
                    $flash = getFlash(); // selalu konsumsi flash
                ?>

                <?php if (!empty($expired) && !$isLocked): ?>
                    <div class="alert alert-warning login-alert">Sesi Anda telah berakhir, silakan login kembali.</div>
                <?php endif; ?>

                <?php if (!empty($invalid) && !$isLocked): ?>
                    <div class="alert alert-warning login-alert">Akun ini sudah tidak aktif atau dihapus. Hubungi Super Admin kalau ini keliru.</div>
                <?php endif; ?>

                <?php if ($isLocked): ?>
                    <div class="alert alert-danger login-alert" id="lockBox">
                        Akun/perangkat ini dikunci sementara karena terlalu banyak percobaan gagal.
                        Coba lagi dalam <strong id="lockCountdown">&hellip;</strong>.
                    </div>
                <?php elseif ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : e($flash['type']) ?> login-alert">
                        <?= e($flash['message']) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= BASE_URL ?>/index.php?module=auth&action=authenticate"
                      class="login-form" id="loginForm" data-lock-until="<?= $lockUntilMs ?>">
                    <?= csrfField() ?>
                    <div class="login-field">
                        <i class="bi bi-person login-field-icon" aria-hidden="true"></i>
                        <label for="loginUsername">Username</label>
                        <input type="text" name="username" id="loginUsername" class="form-control" required
                               value="<?= e($lastUsername ?? '') ?>"
                               <?= ($isLocked || !empty($lastUsername)) ? '' : 'autofocus' ?> autocomplete="username" <?= $isLocked ? 'disabled' : '' ?>>
                    </div>
                    <div class="login-field">
                        <i class="bi bi-lock login-field-icon" aria-hidden="true"></i>
                        <label for="loginPassword">Password</label>
                        <div class="login-password">
                            <input type="password" name="password" id="loginPassword" class="form-control" required
                                   <?= ($isLocked || empty($lastUsername)) ? '' : 'autofocus' ?>
                                   autocomplete="current-password" <?= $isLocked ? 'disabled' : '' ?>>
                            <button type="button" class="login-eye" id="loginEye"
                                    aria-label="Tampilkan password" <?= $isLocked ? 'disabled' : '' ?>>
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary login-submit" <?= $isLocked ? 'disabled' : '' ?>>
                        <i class="bi bi-box-arrow-in-right"></i> Login
                    </button>
                </form>
                </section>
            </main>
        </div>

        <footer class="login-foot">
            &copy; PT. Hexa Multi Energi. All rights reserved. Designed by Ade Dian Sukmana
        </footer>
    </div>

    <script>
    (function () {
        var form = document.getElementById('loginForm');
        if (!form) return;

        /* -------- Show / hide password (murni UI, tidak menyentuh nilai) -------- */
        var eye = document.getElementById('loginEye');
        var pw = document.getElementById('loginPassword');
        if (eye && pw) {
            eye.addEventListener('click', function () {
                var show = pw.getAttribute('type') === 'password';
                pw.setAttribute('type', show ? 'text' : 'password');
                var i = eye.querySelector('i');
                if (i) i.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
                eye.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
                pw.focus();
            });
        }

        /* -------- Freeze form selama terkunci + hitung mundur --------
           Kalau JS mati, atribut disabled dari server tetap membekukan
           (perlu refresh setelah waktunya). Server tetap penegak kunci. */
        var until = parseInt(form.getAttribute('data-lock-until') || '0', 10);
        var controls = form.querySelectorAll('input:not([type="hidden"]), button');
        var cd = document.getElementById('lockCountdown');
        var box = document.getElementById('lockBox');

        function setLocked(on) {
            controls.forEach(function (el) { el.disabled = on; });
        }
        function fmt(s) {
            var m = Math.floor(s / 60), ss = s % 60;
            return m + ':' + (ss < 10 ? '0' : '') + ss;
        }
        function tick() {
            var left = Math.ceil((until - Date.now()) / 1000);
            if (left > 0) {
                if (cd) cd.textContent = fmt(left);
                setTimeout(tick, 1000);
            } else {
                setLocked(false);
                if (box) {
                    box.className = 'alert alert-success login-alert';
                    box.textContent = 'Kunci sudah berakhir. Silakan login kembali.';
                }
                var u = document.getElementById('loginUsername');
                if (u) u.focus();
            }
        }

        form.addEventListener('submit', function (e) {
            if (Date.now() < until) e.preventDefault();
        });

        if (Date.now() < until) {
            setLocked(true);
            tick();
        }
    })();
    </script>

    <?php /* ---- PWA: daftarkan Service Worker dari halaman login juga (HTTPS/localhost) ---- */ ?>
    <script>
    (function () {
        if (!('serviceWorker' in navigator)) return;
        var secure = location.protocol === 'https:'
            || location.hostname === 'localhost'
            || location.hostname === '127.0.0.1';
        if (!secure) return;
        var swUrl = <?= json_encode(BASE_URL . '/sw.js') ?>;
        var swScope = <?= json_encode(APP_BASE_PATH === '' ? '/' : APP_BASE_PATH . '/') ?>;
        window.addEventListener('load', function () {
            navigator.serviceWorker.register(swUrl, { scope: swScope }).catch(function () { /* abaikan */ });
        });
    })();
    </script>
    <script src="<?= assetUrl('/assets/js/pwa.js') ?>"></script>
</body>
</html>
