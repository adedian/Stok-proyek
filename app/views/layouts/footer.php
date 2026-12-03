        </div> <!-- /.main-content -->
    </div> <!-- /.d-flex -->

    <footer class="app-footer no-print">
        &copy; PT. Hexa Multi Energi. All rights reserved. Designed by Ade Dian Sukmana
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/choices.js@11.1.0/public/assets/scripts/choices.min.js"></script>
    <script src="<?= assetUrl('/assets/js/searchable-select.js') ?>"></script>
    <script src="<?= assetUrl('/assets/js/custom.js') ?>"></script>
    <script src="<?= assetUrl('/assets/js/quick-add.js') ?>"></script>
    <script src="<?= assetUrl('/assets/js/layout.js') ?>"></script>
    <script src="<?= assetUrl('/assets/js/currency-input.js') ?>"></script>
    <script src="<?= assetUrl('/assets/js/checkbox-select-all.js') ?>"></script>
    <script src="<?= assetUrl('/assets/js/responsive-tables.js') ?>"></script>
    <script src="<?= assetUrl('/assets/js/inline-row-add.js') ?>"></script>
    <?php /* Draft otomatis form Tambah (form-draft.js): butuh id akun (kunci draft per akun) + jenis flash halaman ini. */ ?>
    <script>window.HXS_UID = <?= (int) currentUserId() ?>; window.HXS_FLASH_TYPE = <?= json_encode($flash['type'] ?? null) ?>;</script>
    <script src="<?= assetUrl('/assets/js/form-draft.js') ?>"></script>
    <script src="<?= assetUrl('/assets/js/pwa.js') ?>"></script>

    <?php if (isLoggedIn()): ?>
        <?php
        /* Realtime (public/assets/js/realtime.js): kursor = log terbaru saat halaman ini dirender;
           mode 'dashboard' = ganti kartu di tempat, 'page' = muat ulang otomatis saat user diam,
           'none' = hanya lonceng + indikator (form tambah/ubah, cetak, dll tidak pernah disentuh). */
        require_once ROOT_PATH . '/app/models/ActivityLog.php';
        $rtModule = $_GET['module'] ?? 'dashboard';
        $rtAction = $_GET['action'] ?? 'index';
        $rtIsGet = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET';
        $rtMode = 'none';
        if ($rtIsGet && in_array($rtAction, ['index', 'detail', 'summary', 'report'], true)) {
            $rtMode = ($rtModule === 'dashboard' && $rtAction === 'index') ? 'dashboard' : 'page';
        }
        ?>
        <script>
            window.HXS_RT = <?= json_encode([
                'url'    => route('realtime', 'poll'),
                'cursor' => (new ActivityLog())->latestId(),
                'mode'   => $rtMode,
                'sig'    => $hxsPageSig ?? '',
            ]) ?>;
        </script>
        <script src="<?= assetUrl('/assets/js/realtime.js') ?>"></script>
    <?php endif; ?>

    <?php if (isLoggedIn() && VAPID_PUBLIC_KEY !== ''): ?>
        <script>
            window.PUSH_CONFIG = {
                vapidPublicKey: <?= json_encode(VAPID_PUBLIC_KEY) ?>,
                subscribeUrl: <?= json_encode(BASE_URL . '/index.php?module=push&action=subscribe') ?>,
                unsubscribeUrl: <?= json_encode(BASE_URL . '/index.php?module=push&action=unsubscribe') ?>,
                testUrl: <?= json_encode(BASE_URL . '/index.php?module=push&action=test') ?>,
            };
        </script>
        <script src="<?= assetUrl('/assets/js/push.js') ?>"></script>
    <?php endif; ?>

    <?php /* ---- PWA: daftarkan Service Worker (hanya di HTTPS / localhost) ---- */ ?>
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
</body>
</html>