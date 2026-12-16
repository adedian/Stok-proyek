<?php
/**
 * Izin modul baru Kalender Pembayaran Project ('payment_calendar').
 *
 * role_permissions: seed dari config/permissions.php untuk role yang izinnya bisa diatur
 * (purchase, accounting, pic_project, admin_project, project_manager, direktur, staff). Role yang tercantum di
 * file = 1 (Super Admin + Accounting); Direktur: hanya aksi baca (view) = 1; sisanya 0 (bisa dibuka lewat
 * Pengaturan > Hak Akses). INSERT IGNORE: baris yang sudah ada tidak diubah. Idempotent.
 * Catatan: variabel berawalan pc* karena berkas ini di-require di scope bin/migrate.php.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once ROOT_PATH . '/config/database.php';

$pcPdo = getPDO();
$pcMatrix = require ROOT_PATH . '/config/permissions.php';
$pcRoles = ['purchase', 'accounting', 'pic_project', 'admin_project', 'project_manager', 'direktur', 'staff'];
$pcRead = ['view', 'view_all', 'view_all_purchase', 'view_balance', 'print', 'export', 'print_voucher', 'stock_price', 'stock_report'];

$pcIns = $pcPdo->prepare("INSERT IGNORE INTO role_permissions (role_slug, module, action, allowed) VALUES (:r, 'payment_calendar', :a, :v)");
$pcN = 0;
foreach ($pcMatrix['payment_calendar'] ?? [] as $pcAction => $pcAllowed) {
    foreach ($pcRoles as $pcRole) {
        $pcV = $pcRole === 'direktur'
            ? (in_array($pcAction, $pcRead, true) ? 1 : 0)
            : (in_array($pcRole, $pcAllowed, true) ? 1 : 0);
        $pcIns->execute(['r' => $pcRole, 'a' => $pcAction, 'v' => $pcV]);
        $pcN += $pcIns->rowCount();
    }
}
echo "Kalender Pembayaran Project: {$pcN} baris role_permissions baru.\n";
