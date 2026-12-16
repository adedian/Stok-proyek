<?php
/**
 * Akses Kalender Pembayaran Project: HANYA Super Admin, Nissa, dan Purwati (izin per akun).
 *
 * 1. role_permissions: semua aksi 'payment_calendar' untuk SEMUA role (termasuk Accounting & Direktur) di-set allowed=0
 *    (sebelumnya Accounting penuh & Direktur baca saja -- migrasi 2026_12_16_b).
 * 2. user_permissions (allow, per akun): nissa & purwati -> view, create, edit, delete.
 *    Akun yang tidak ada di database ini dilewati. Idempotent.
 * Catatan: variabel berawalan pc* karena berkas ini di-require di scope bin/migrate.php.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once ROOT_PATH . '/config/database.php';

$pcPdo = getPDO();
$pcMatrix = require ROOT_PATH . '/config/permissions.php';
$pcRoles = ['purchase', 'accounting', 'pic_project', 'admin_project', 'project_manager', 'direktur', 'staff'];
$pcActions = array_keys($pcMatrix['payment_calendar'] ?? []);

$pcSeed = $pcPdo->prepare("INSERT IGNORE INTO role_permissions (role_slug, module, action, allowed) VALUES (:r, 'payment_calendar', :a, 0)");
$pcOff = $pcPdo->prepare("UPDATE role_permissions SET allowed = 0 WHERE module = 'payment_calendar' AND role_slug = :r AND action = :a");
foreach ($pcActions as $pcAction) {
    foreach ($pcRoles as $pcRole) {
        $pcSeed->execute(['r' => $pcRole, 'a' => $pcAction]);
        $pcOff->execute(['r' => $pcRole, 'a' => $pcAction]);
    }
}

$pcFind = $pcPdo->prepare("SELECT id FROM users WHERE username = :u AND deleted_at IS NULL");
$pcHasUnique = (bool) $pcPdo->query(
    "SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE()
      AND table_name = 'user_permissions' AND non_unique = 0 AND index_name <> 'PRIMARY' LIMIT 1"
)->fetchColumn();
$pcDel = $pcPdo->prepare("DELETE FROM user_permissions WHERE user_id = :uid AND module = 'payment_calendar' AND action = :a");
$pcUp = $pcPdo->prepare(
    "INSERT INTO user_permissions (user_id, module, action, effect) VALUES (:uid, 'payment_calendar', :a, 'allow')
     ON DUPLICATE KEY UPDATE effect = 'allow'"
);
$pcCount = 0;
foreach (['nissa', 'purwati'] as $pcUser) {
    $pcFind->execute(['u' => $pcUser]);
    $pcUid = (int) $pcFind->fetchColumn();
    if (!$pcUid) {
        echo "  (akun '{$pcUser}' tidak ada di database ini -- dilewati)\n";
        continue;
    }
    foreach ($pcActions as $pcAction) {
        if (!$pcHasUnique) {
            $pcDel->execute(['uid' => $pcUid, 'a' => $pcAction]);
        }
        $pcUp->execute(['uid' => $pcUid, 'a' => $pcAction]);
        $pcCount++;
    }
}
echo "Kalender Pembayaran Project: semua role dikunci (0); {$pcCount} izin per-akun diberikan ke nissa & purwati.\n";
