<?php
/**
 * Izin modul baru 'kendaraan_laporan' (Laporan Kendaraan di menu Laporan: view + export).
 *
 * role_permissions: seed dari config/permissions.php untuk role yang izinnya bisa diatur
 * (purchase, accounting, pic_project, admin_project, project_manager, direktur, staff). Role yang tercantum di
 * file = 1; Direktur: hanya aksi baca (view, export) = 1; sisanya 0 (bisa dibuka lewat Pengaturan > Hak Akses).
 * INSERT IGNORE: baris yang sudah ada tidak diubah. Idempotent.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once ROOT_PATH . '/config/database.php';

$pdo = getPDO();
$matrix = require ROOT_PATH . '/config/permissions.php';
$roles = ['purchase', 'accounting', 'pic_project', 'admin_project', 'project_manager', 'direktur', 'staff'];
$read = ['view', 'view_all', 'view_all_purchase', 'view_balance', 'print', 'export', 'print_voucher', 'stock_price', 'stock_report'];
$modules = ['kendaraan_laporan'];

$permIns = $pdo->prepare("INSERT IGNORE INTO role_permissions (role_slug, module, action, allowed) VALUES (:r, :m, :a, :v)");
$n = 0;
foreach ($modules as $module) {
    foreach ($matrix[$module] ?? [] as $action => $allowedRoles) {
        foreach ($roles as $role) {
            $v = $role === 'direktur'
                ? (in_array($action, $read, true) ? 1 : 0)
                : (in_array($role, $allowedRoles, true) ? 1 : 0);
            $permIns->execute(['r' => $role, 'm' => $module, 'a' => $action, 'v' => $v]);
            $n += $permIns->rowCount();
        }
    }
}
echo "Kendaraan Laporan: {$n} baris role_permissions baru.\n";
