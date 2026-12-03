<?php
/**
 * Role baru STAFF (disesuaikan sendiri lewat Pengaturan Sistem > Hak Akses) + akun Vicky sebagai Staff.
 *
 * 1. roles: tambah 'staff' bila belum ada.
 * 2. role_permissions: tiap modul TAK TERKUNCI x tiap aksi di config/permissions.php -> allowed=1 hanya bila 'staff' tercantum
 *    di file (bawaan: Reimbursement view/create/edit/submit, Form view/create/edit, Akun Saya, Notifikasi Push), sisanya 0.
 *    INSERT IGNORE: tidak menimpa pengaturan yang sudah ada.
 * 3. users: akun 'vicky' (sebelumnya Project Manager, dinonaktifkan 2026-10-21) dipindah ke role Staff dan diaktifkan; override
 *    izin per-akun lamanya dibersihkan agar yang berlaku murni izin role Staff. Bila belum ada, akun dibuat baru.
 *    Password baru ACAK dicetak SEKALI di keluaran migrasi (tidak disimpan di berkas mana pun); segera ganti lewat Akun Saya.
 * Idempotent: bila vicky sudah Staff, role/status/password tidak disentuh.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once ROOT_PATH . '/config/database.php';

$pdo = getPDO();
$matrix = require ROOT_PATH . '/config/permissions.php';
$locked = ['settings', 'user', 'trash', 'period_lock'];

// 1. role
$roleId = (int) $pdo->query("SELECT id FROM roles WHERE role_slug = 'staff'")->fetchColumn();
if (!$roleId) {
    $pdo->exec("INSERT INTO roles (role_name, role_slug) VALUES ('Staff', 'staff')");
    $roleId = (int) $pdo->lastInsertId();
    echo "Role Staff dibuat (id {$roleId}).\n";
}

// 2. izin role
$permIns = $pdo->prepare("INSERT IGNORE INTO role_permissions (role_slug, module, action, allowed) VALUES ('staff', :m, :a, :v)");
$nOn = 0;
$nOff = 0;
foreach ($matrix as $module => $actions) {
    if (in_array($module, $locked, true)) {
        continue;
    }
    foreach ($actions as $action => $roles) {
        $v = in_array('staff', $roles, true) ? 1 : 0;
        $permIns->execute(['m' => $module, 'a' => $action, 'v' => $v]);
        if ($permIns->rowCount()) {
            $v ? $nOn++ : $nOff++;
        }
    }
}
echo "role_permissions Staff: {$nOn} aksi diizinkan, {$nOff} aksi tidak diizinkan.\n";

// 3. akun
function stafPasswordAcak(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $pw = '';
    for ($i = 0; $i < 14; $i++) {
        $pw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $pw . random_int(2, 9) . '!';
}

$q = $pdo->prepare("SELECT id, role_id FROM users WHERE username = 'vicky' AND deleted_at IS NULL");
$q->execute();
$u = $q->fetch(PDO::FETCH_ASSOC);
if ($u && (int) $u['role_id'] === $roleId) {
    echo "Akun 'vicky' sudah Staff -- tidak diubah.\n";
} elseif ($u) {
    $pw = stafPasswordAcak();
    $pdo->prepare("UPDATE users SET role_id = :r, status = 'active', password = :p WHERE id = :id")
        ->execute(['r' => $roleId, 'p' => password_hash($pw, PASSWORD_DEFAULT), 'id' => $u['id']]);
    $pdo->prepare("DELETE FROM user_permissions WHERE user_id = :id")->execute(['id' => $u['id']]);
    echo "Akun 'vicky' dipindah ke Staff + diaktifkan -- password baru: {$pw}  (catat sekarang, tidak ditampilkan lagi; segera ganti di Akun Saya)\n";
} else {
    $pw = stafPasswordAcak();
    $pdo->prepare(
        "INSERT INTO users (role_id, full_name, username, email, password, status)
         VALUES (:r, 'Vicky', 'vicky', 'vicky@hexa.local', :p, 'active')"
    )->execute(['r' => $roleId, 'p' => password_hash($pw, PASSWORD_DEFAULT)]);
    echo "Akun dibuat -- username: vicky | password awal: {$pw}  (catat sekarang, tidak ditampilkan lagi; segera ganti di Akun Saya)\n";
}
