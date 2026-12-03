<?php
require ROOT_PATH . '/app/views/layouts/header.php';
require ROOT_PATH . '/app/views/layouts/sidebar.php';
?>
<div class="main-content flex-grow-1 p-3 p-lg-4" style="background-color: var(--bg-app);">
    <?php $flash = getFlash(); ?>
    <?php if ($flash): ?>
        <noscript>
            <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : e($flash['type']) ?> alert-dismissible fade show">
                <?= e($flash['message']) ?>
            </div>
        </noscript>
        <script>
            // Ditunda ke DOMContentLoaded: sweetalert2 kini dimuat pakai `defer`
            // (tidak lagi memblok render). Saat DCL, window.Swal sudah siap ->
            // toast tetap tampil cantik, bukan fallback alert biasa.
            document.addEventListener('DOMContentLoaded', function () {
                var type = <?= json_encode($flash['type']) ?>;
                var message = <?= json_encode($flash['message']) ?>;
                var flashTitle = <?= json_encode($flash['title'] ?? null) ?>;
                var icon = type === 'error' ? 'error' : (type === 'success' ? 'success' : (type === 'warning' ? 'warning' : 'info'));
                if (window.Swal) {
                    Swal.mixin({
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        // Pesan gagal dibiarkan lebih lama + bisa ditutup, supaya sempat dibaca.
                        showCloseButton: type === 'error' || type === 'warning',
                        timer: type === 'error' ? 12000 : (type === 'warning' ? 10000 : 4000),
                        timerProgressBar: true,
                        didOpen: function (t) {
                            t.addEventListener('mouseenter', Swal.stopTimer);
                            t.addEventListener('mouseleave', Swal.resumeTimer);
                        }
                    }).fire(flashTitle ? { icon: icon, title: flashTitle, text: message } : { icon: icon, title: message });
                } else {
                    var wrap = document.createElement('div');
                    wrap.className = 'alert alert-' + (type === 'error' ? 'danger' : type) + ' alert-dismissible fade show';
                    wrap.textContent = (flashTitle ? flashTitle + '. ' : '') + message;
                    var mainContent = document.querySelector('.main-content');
                    if (mainContent) { mainContent.insertBefore(wrap, mainContent.firstChild); }
                }
            });
        </script>
    <?php endif; ?>

    <?php
    // Isi halaman ditampung dulu untuk dihitung sidik jarinya (fitur realtime: footer.php).
    ob_start();
    require $viewFile;
    $__viewHtml = ob_get_clean();
    $hxsPageSig = pageSignature($__viewHtml);
    echo $__viewHtml;
    unset($__viewHtml);
    ?>
</div>
<?php require ROOT_PATH . '/app/views/layouts/footer.php'; ?>
