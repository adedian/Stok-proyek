<?php
/**
 * Dashboard RINGKAS untuk role Staff: izin baru dashboard.view_basic (Pusat Informasi + Kalender Pembayaran Project saja)
 * dan information.view (supaya link di kartu Pusat Informasi bisa dibuka).
 *
 * role_permissions: view_basic = 1 hanya untuk staff (role lain 0; yang sudah punya dashboard.view tetap Dashboard lengkap).
 * information.view untuk staff = 1. Baris lain tidak diubah. Idempotent.
 * Catatan: variabel berawalan db* karena berkas ini di-require di scope bin/migrate.php.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once ROOT_PATH . '/config/database.php';

$dbPdo = getPDO();
$dbRoles = ['purchase', 'accounting', 'pic_project', 'admin_project', 'project_manager', 'direktur', 'staff'];
$dbSeed = $dbPdo->prepare("INSERT IGNORE INTO role_permissions (role_slug, module, action, allowed) VALUES (:r, 'dashboard', 'view_basic', :v)");
foreach ($dbRoles as $dbRole) {
    $dbSeed->execute(['r' => $dbRole, 'v' => $dbRole === 'staff' ? 1 : 0]);
}
$dbPdo->exec("UPDATE role_permissions SET allowed = 1 WHERE role_slug = 'staff' AND module = 'dashboard' AND action = 'view_basic'");
$dbPdo->exec("INSERT IGNORE INTO role_permissions (role_slug, module, action, allowed) VALUES ('staff', 'information', 'view', 1)");
$dbPdo->exec("UPDATE role_permissions SET allowed = 1 WHERE role_slug = 'staff' AND module = 'information' AND action = 'view'");
echo "Dashboard ringkas: staff diberi dashboard.view_basic + information.view.\n";
