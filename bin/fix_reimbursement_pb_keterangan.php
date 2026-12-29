<?php
/**
 * bin/fix_reimbursement_pb_keterangan.php  --  ISI KETERANGAN REIMBURSEMENT DI PENGAJUAN BUDGET LAMA (CLI SAJA)
 * =========================================================================
 * Pengajuan Budget hasil penerusan Reimbursement yang dibuat sebelum revisi ini tidak memuat keterangan
 * pengeluarannya (mis. "Compro"). Tool ini menulis ulang kolom keterangan baris tersebut dengan format baru.
 *
 * Hanya baris yang isinya MASIH PERSIS keterangan otomatis format lama yang diubah -- yang sudah diedit manual
 * dibiarkan. Nominal, status, dan kolom lain tidak disentuh. Aman dijalankan berulang.
 *
 * PEMAKAIAN
 *   php bin/fix_reimbursement_pb_keterangan.php                       DRY-RUN: tampilkan rencana saja.
 *   php bin/fix_reimbursement_pb_keterangan.php --apply --user=ade    Terapkan dalam satu transaksi.
 *
 * Exit code: 0 sukses | 1 argumen salah | 3 error
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/app/helpers/functions.php';
require_once ROOT_PATH . '/app/models/Reimbursement.php';
require_once ROOT_PATH . '/app/models/PengajuanBudget.php';

$apply = in_array('--apply', $argv, true);
$username = null;
foreach ($argv as $arg) {
    if (strpos($arg, '--user=') === 0) {
        $username = substr($arg, 7);
    }
}

$pdo = getPDO();

$userId = null;
if ($apply) {
    if (!$username) {
        fwrite(STDERR, "--apply butuh --user=<username> (dicatat di riwayat).\n");
        exit(1);
    }
    $st = $pdo->prepare('SELECT id FROM users WHERE username = :u AND deleted_at IS NULL');
    $st->execute(['u' => $username]);
    $userId = (int) $st->fetchColumn();
    if (!$userId) {
        fwrite(STDERR, "User '{$username}' tidak ditemukan.\n");
        exit(1);
    }
}

$reimbModel = new Reimbursement();
$pbModel = new PengajuanBudget();

try {
    $rows = $pdo->query(
        "SELECT i.id AS item_id, i.keterangan, pb.id AS pb_id, pb.pengajuan_number, pb.status,
                r.id AS reimb_id, r.reimb_number, r.employee_name, r.task, r.kasbon_amount
           FROM pengajuan_budgets pb
           JOIN pengajuan_budget_items i ON i.pengajuan_id = pb.id
           JOIN reimbursements r ON r.id = pb.source_id
          WHERE pb.source_type = " . $pdo->quote(Reimbursement::SOURCE_TYPE) . " AND pb.deleted_at IS NULL
       ORDER BY pb.id, i.line_no"
    )->fetchAll(PDO::FETCH_ASSOC);

    $pdo->beginTransaction();
    $changed = 0;
    foreach ($rows as $row) {
        $items = $reimbModel->items((int) $row['reimb_id']);
        $t = Reimbursement::totals(array_column($items, 'amount'), $row['kasbon_amount']);
        $old = Reimbursement::forwardDescription($row, $items, $t, false);
        $new = Reimbursement::forwardDescription($row, $items, $t);
        if ($row['keterangan'] !== $old || $old === $new) {
            continue;
        }
        $changed++;
        echo "{$row['pengajuan_number']} [{$row['status']}]\n    {$new}\n";
        if ($apply) {
            $pdo->prepare('UPDATE pengajuan_budget_items SET keterangan = :k WHERE id = :id')
                ->execute(['k' => $new, 'id' => $row['item_id']]);
            $pbModel->addHistory((int) $row['pb_id'], $userId, 'update', $row['status'], $row['status'],
                "Keterangan dilengkapi dari Reimbursement {$row['reimb_number']}");
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(3);
}

echo $apply ? "Selesai: {$changed} baris diperbarui.\n" : "DRY-RUN: {$changed} baris akan diperbarui (tambahkan --apply --user=<username>).\n";
