<?php
/**
 * Izin baru Form > view_all ("Lihat Semua Project / Pengajuan" = lihat form semua pembuat).
 *
 * Aturan: user biasa hanya melihat/ubah/cetak form BUATANNYA SENDIRI; hanya Super Admin (selalu),
 * serta akun nissa & purwati yang melihat form semua orang.
 *
 * 1. role_permissions: baris form.view_all = 0 untuk semua role yang bisa diatur (INSERT IGNORE --
 *    baris lama tidak diubah), supaya tampil di matrix Hak Akses dan tidak ada role yang ikut.
 * 2. user_permissions (allow, per akun): nissa & purwati -> view_all. Akun lain TIDAK diubah.
 *    Akun yang tidak ada di database ini dilewati. Idempotent.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once ROOT_PATH . '/config/database.php';

$pdo = getPDO();
$fvRoles = ['purchase', 'accounting', 'pic_project', 'admin_project', 'project_manager', 'direktur', 'staff'];

$fvRoleIns = $pdo->prepare("INSERT IGNORE INTO role_permissions (role_slug, module, action, allowed) VALUES (:r, 'form', 'view_all', 0)");
$fvNRole = 0;
foreach ($fvRoles as $fvRole) {
    $fvRoleIns->execute(['r' => $fvRole]);
    $fvNRole += $fvRoleIns->rowCount();
}

$fvFind = $pdo->prepare("SELECT id FROM users WHERE username = :u AND deleted_at IS NULL");
$fvHasUnique = (bool) $pdo->query(
    "SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE()
      AND table_name = 'user_permissions' AND non_unique = 0 AND index_name <> 'PRIMARY' LIMIT 1"
)->fetchColumn();
$fvDel = $pdo->prepare("DELETE FROM user_permissions WHERE user_id = :uid AND module = 'form' AND action = 'view_all'");
$fvUp = $pdo->prepare(
    "INSERT INTO user_permissions (user_id, module, action, effect) VALUES (:uid, 'form', 'view_all', 'allow')
     ON DUPLICATE KEY UPDATE effect = 'allow'"
);

$fvNUser = 0;
foreach (['nissa', 'purwati'] as $fvUsername) {
    $fvFind->execute(['u' => $fvUsername]);
    $fvUid = (int) $fvFind->fetchColumn();
    if (!$fvUid) {
        echo "  (akun '{$fvUsername}' tidak ada di database ini -- izin Form view_all dilewati)\n";
        continue;
    }
    if (!$fvHasUnique) {
        $fvDel->execute(['uid' => $fvUid]);
    }
    $fvUp->execute(['uid' => $fvUid]);
    $fvNUser++;
}
echo "Form view_all: {$fvNRole} baris role_permissions baru (0), {$fvNUser} izin per-akun diberikan (nissa/purwati).\n";
