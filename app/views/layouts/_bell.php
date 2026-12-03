<?php
/**
 * Lonceng notifikasi topbar. Dipakai bersama oleh header.php (render awal) dan
 * RealtimeController (penyegaran otomatis) -- SATU sumber supaya keduanya tak pernah beda.
 * Butuh: $topbarAlerts (hasil DashboardStat::activeAlerts()).
 */
?>
    <div class="dropdown" id="rtBell">
        <button class="topbar-icon-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Notifikasi">
            <i class="bi bi-bell"></i>
            <?php if (!empty($topbarAlerts)): ?>
                <span class="notif-dot"><?= count($topbarAlerts) ?></span>
            <?php endif; ?>
        </button>
        <div class="dropdown-menu dropdown-menu-end topbar-dropdown-menu">
            <div class="topbar-dropdown-header">Peringatan &amp; Informasi</div>
            <?php if (empty($topbarAlerts)): ?>
                <div class="topbar-dropdown-empty">
                    <i class="bi bi-check2-circle fs-4 d-block mb-1"></i>
                    Tidak ada peringatan saat ini.
                </div>
            <?php else: ?>
                <?php foreach ($topbarAlerts as $alert): ?>
                    <a href="<?= e($alert['url'] ?? (BASE_URL . '/' . ($alert['module'] ?? 'dashboard'))) ?>" class="topbar-dropdown-item">
                        <span class="item-icon bg-<?= e($alert['variant']) ?>-subtle text-<?= e($alert['variant']) ?>">
                            <i class="bi <?= e($alert['icon']) ?>"></i>
                        </span>
                        <span>
                            <span class="d-block fw-semibold small"><?= e($alert['title']) ?></span>
                            <span class="d-block text-muted small"><?= e($alert['desc']) ?></span>
                        </span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
