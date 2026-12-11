<?php
// $activeModuleOverride: halaman yang di-serve controller lain tapi secara menu
// "milik" modul lain (mis. Laporan Kas di CashController -> highlight "Laporan").
$currentModule = $activeModuleOverride ?? ($_GET['module'] ?? 'dashboard');
$menus = appMenus();
?>
<div class="offcanvas-lg offcanvas-start sidebar bg-white border-end" tabindex="-1" id="appSidebar" aria-labelledby="appSidebarLabel">
    <div class="offcanvas-header d-lg-none border-bottom">
        <h5 class="offcanvas-title" id="appSidebarLabel">Menu</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#appSidebar" aria-label="Tutup"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column p-3 pt-lg-3">
        <a href="<?= BASE_URL ?>/dashboard" class="sidebar-brand text-decoration-none d-none d-lg-flex">
            <span class="sidebar-brand-icon"><img src="<?= assetUrl('/assets/img/logo-hme.png') ?>" alt="Logo HME"></span>
            <span class="sidebar-brand-text">
                <span class="title d-block"><?= e(APP_NAME) ?></span>
                <span class="subtitle d-block">Kontrol Stok Proyek</span>
            </span>
        </a>
        <ul class="nav nav-pills flex-column gap-1">
            <?php $lastGroup = null; ?>
            <?php $parents = menuParents(); $renderedParents = []; ?>
            <?php foreach ($menus as $menu): ?>
                <?php
                    // can() = matrix role yang bisa diedit admin + override per-user.
                    if (!can($menu['module'], 'view')) {
                        continue; // sembunyikan menu yang usernya tidak berhak buka
                    }
                    $isCurrent = $currentModule === $menu['module'];
                    $parentKey = $menu['parent'] ?? null;
                ?>
                <?php if ($parentKey !== null && isset($parents[$parentKey])): ?>
                    <?php
                        // Menu utama (induk) + submenu: dirender SEKALI saat submenu pertama yang boleh dilihat ketemu.
                        if (isset($renderedParents[$parentKey])) {
                            continue;
                        }
                        $renderedParents[$parentKey] = true;
                        $children = array_values(array_filter($menus, static function ($m) use ($parentKey) {
                            return ($m['parent'] ?? null) === $parentKey && !empty($m['active']) && can($m['module'], 'view');
                        }));
                        $childOpen = false;
                        foreach ($children as $c) {
                            if ($c['module'] === $currentModule) { $childOpen = true; }
                        }
                        $collapseId = 'submenu-' . preg_replace('/[^a-z0-9]+/i', '-', strtolower($parentKey));
                    ?>
                    <li class="nav-item sidebar-parent">
                        <a href="#<?= e($collapseId) ?>" role="button"
                           class="nav-link text-dark sidebar-parent-toggle <?= $childOpen ? '' : 'collapsed' ?>"
                           data-bs-toggle="collapse" aria-expanded="<?= $childOpen ? 'true' : 'false' ?>"
                           aria-controls="<?= e($collapseId) ?>" title="<?= e($parentKey) ?>">
                            <i class="bi <?= e($parents[$parentKey]['icon']) ?>"></i> <span class="menu-label"><?= e($parentKey) ?></span>
                            <i class="bi bi-chevron-down sidebar-chevron menu-label"></i>
                        </a>
                        <div class="collapse <?= $childOpen ? 'show' : '' ?>" id="<?= e($collapseId) ?>">
                            <ul class="nav flex-column gap-1 sidebar-submenu">
                                <?php foreach ($children as $child): ?>
                                    <li class="nav-item">
                                        <a href="<?= BASE_URL ?>/<?= e($child['module']) ?>"
                                           class="nav-link <?= $currentModule === $child['module'] ? 'active' : 'text-dark' ?>"
                                           title="<?= e($child['label']) ?>">
                                            <i class="bi <?= e($child['icon']) ?>"></i> <span class="menu-label"><?= e($child['label']) ?></span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </li>
                    <?php continue; ?>
                <?php endif; ?>
                <?php if ($menu['group'] !== $lastGroup): ?>
                    <?php $lastGroup = $menu['group']; ?>
                    <?php if ($lastGroup !== null): ?>
                        <li class="sidebar-group-label"><?= e($lastGroup) ?></li>
                    <?php endif; ?>
                <?php endif; ?>
                <li class="nav-item">
                    <?php if ($menu['active']): ?>
                        <a href="<?= BASE_URL ?>/<?= e($menu['module']) ?>"
                           class="nav-link <?= $isCurrent ? 'active' : 'text-dark' ?>"
                           title="<?= e($menu['label']) ?>">
                            <i class="bi <?= e($menu['icon']) ?>"></i> <span class="menu-label"><?= e($menu['label']) ?></span>
                        </a>
                    <?php else: ?>
                        <span class="nav-link text-muted d-flex justify-content-between align-items-center"
                              style="cursor: not-allowed;" title="Modul akan dibangun di phase berikutnya">
                            <span><i class="bi <?= e($menu['icon']) ?>"></i> <span class="menu-label"><?= e($menu['label']) ?></span></span>
                            <span class="badge bg-light text-secondary border menu-label">soon</span>
                        </span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
