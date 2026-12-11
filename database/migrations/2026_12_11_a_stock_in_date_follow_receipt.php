<?php
/**
 * Luruskan tanggal kartu stok "masuk" hasil Validasi Barang Datang ke TANGGAL PENERIMAAN (2026-12-11).
 *
 * Dulu ValidationController mengkredit stok dengan tanggal hari validasi, jadi penerimaan 17 Nov
 * yang divalidasi 30 Nov tercatat "In" 30 Nov di Laporan Stok padahal di Laporan Penerimaan Barang
 * & menu Validasi tertanggal 17 Nov. Kode baru memakai goods_receipts.receipt_date; migrasi ini
 * menyamakan baris lama.
 *
 * Hanya baris: reference_type = goods_receipt_validation, transaction_type = in, catatan kosong
 * (kredit validasi murni -- baris pindah-project dari moveCredit() punya catatan, tidak disentuh).
 * Tidak mengubah qty / saldo, hanya transaction_date. Idempotent.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once ROOT_PATH . '/config/database.php';

$pdo = getPDO();

$rows = $pdo->query(
    "SELECT st.id, st.transaction_date, gr.receipt_date
       FROM stock_transactions st
       JOIN goods_receipts gr ON gr.id = st.reference_id
      WHERE st.reference_type = 'goods_receipt_validation'
        AND st.transaction_type = 'in'
        AND (st.notes IS NULL OR st.notes = '')
        AND DATE(st.transaction_date) <> gr.receipt_date"
)->fetchAll(PDO::FETCH_ASSOC);

$upd = $pdo->prepare("UPDATE stock_transactions SET transaction_date = :d WHERE id = :id");
foreach ($rows as $r) {
    $upd->execute(['d' => $r['receipt_date'] . ' 00:00:00', 'id' => $r['id']]);
    echo "  ~ stock_transactions #{$r['id']}: " . substr($r['transaction_date'], 0, 10) . " -> {$r['receipt_date']}\n";
}
echo "  selesai (" . count($rows) . " baris diluruskan)\n";
