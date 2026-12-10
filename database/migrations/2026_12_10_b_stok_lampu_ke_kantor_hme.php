<?php
/**
 * Revisi 2026-12-10: SEMUA stok Jenis Stok "Stok Lampu" dipindah lokasinya ke gudang "Kantor HME".
 *
 * Cara kerja (satu transaksi -- gagal di tengah = semua dibatalkan):
 *   1. Cari Master Gudang bernama "Kantor HME" (aktif). Belum ada -> dibuat lewat penomoran
 *      kode Master Gudang yang sama (di produksi gudang ini sudah ada).
 *   2. Tiap bucket inventory ber-stock_type = 'stok_lampu' yang belum di Kantor HME:
 *        - tidak ada bucket kembar di Kantor HME (barang + satuan + project + scope sama)
 *          -> cukup ganti inventory.warehouse_id (kartu stok ikut, hanya label lokasi);
 *        - sudah ada bucket kembar -> DIGABUNG: qty dijumlah, stok minimum diambil yang terbesar,
 *          seluruh rujukan (stock_transactions, stock_opname_items, stock_out) dialihkan ke
 *          bucket Kantor HME, lalu baris lama dihapus. Menjaga aturan "satu bucket = satu baris".
 *   3. stock_out.source_warehouse_id / dest_warehouse_id yang menunjuk bucket yang dipindah ikut
 *      disamakan, agar laporan Pengeluaran/mutasi tidak menampilkan gudang lama.
 *
 * Angka stok TIDAK berubah (total per barang tetap); hanya lokasinya. Idempotent: dijalankan ulang
 * tidak ada lagi yang perlu dipindah.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once ROOT_PATH . '/config/database.php';

$pdo = getPDO();

// ---------------------------------------------------------------- 1. Gudang tujuan
$row = $pdo->query("SELECT id FROM warehouses
                     WHERE deleted_at IS NULL AND status = 'active' AND LOWER(TRIM(warehouse_name)) = 'kantor hme'
                     ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if ($row) {
    $targetId = (int) $row['id'];
    echo "  gudang tujuan = Master Gudang 'Kantor HME' yang sudah ada (id {$targetId})\n";
} else {
    require_once ROOT_PATH . '/app/models/CodeConfig.php';
    $code = (new CodeConfig())->nextCode('warehouse');
    if ($code === null) {
        $code = 'WH-KANTORHME';
    }
    $st = $pdo->prepare("INSERT INTO warehouses (warehouse_code, warehouse_name, status) VALUES (:c, 'Kantor HME', 'active')");
    $st->execute(['c' => $code]);
    $targetId = (int) $pdo->lastInsertId();
    echo "  + Master Gudang 'Kantor HME' dibuat (id {$targetId}, kode {$code})\n";
}

// ---------------------------------------------------------------- 2. Pindahkan bucket stok lampu
$rows = $pdo->query("SELECT * FROM inventory
                      WHERE stock_type = 'stok_lampu' AND warehouse_id <> {$targetId}
                      ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

$moved = 0;
$merged = 0;

$pdo->beginTransaction();
try {
    foreach ($rows as $r) {
        $id = (int) $r['id'];

        // Bucket kembar di Kantor HME (hanya yang aktif; baris di Trash tidak dihitung).
        $sql = "SELECT id, qty_available, min_stock FROM inventory
                 WHERE item_name = :n AND unit = :u AND stock_scope = :s AND warehouse_id = :w
                   AND stock_type = 'stok_lampu' AND deleted_at IS NULL AND id <> :id";
        $params = ['n' => $r['item_name'], 'u' => $r['unit'], 's' => $r['stock_scope'], 'w' => $targetId, 'id' => $id];
        if ($r['project_id'] === null) {
            $sql .= " AND project_id IS NULL";
        } else {
            $sql .= " AND project_id = :p";
            $params['p'] = (int) $r['project_id'];
        }
        $st = $pdo->prepare($sql . " LIMIT 1 FOR UPDATE");
        $st->execute($params);
        $twin = ($r['deleted_at'] === null) ? $st->fetch(PDO::FETCH_ASSOC) : false;

        if (!$twin) {
            // Label saja: kartu stok & semua rujukan tetap menempel ke baris yang sama.
            $pdo->prepare("UPDATE inventory SET warehouse_id = :w WHERE id = :id")->execute(['w' => $targetId, 'id' => $id]);
            $pdo->prepare("UPDATE stock_out SET source_warehouse_id = :w WHERE inventory_id = :id")->execute(['w' => $targetId, 'id' => $id]);
            $pdo->prepare("UPDATE stock_out SET dest_warehouse_id = :w WHERE dest_inventory_id = :id")->execute(['w' => $targetId, 'id' => $id]);
            $moved++;
            echo "  pindah  inventory #{$id} {$r['item_name']} ({$r['qty_available']} {$r['unit']})\n";
            continue;
        }

        // Gabung ke bucket kembar di Kantor HME.
        $tid = (int) $twin['id'];
        $newQty = (float) $twin['qty_available'] + (float) $r['qty_available'];
        $newMin = max((float) $twin['min_stock'], (float) $r['min_stock']);
        $pdo->prepare("UPDATE inventory SET qty_available = :q, min_stock = :m WHERE id = :id")
            ->execute(['q' => number_format($newQty, 2, '.', ''), 'm' => number_format($newMin, 2, '.', ''), 'id' => $tid]);
        $pdo->prepare("UPDATE stock_transactions SET inventory_id = :t WHERE inventory_id = :id")->execute(['t' => $tid, 'id' => $id]);
        $pdo->prepare("UPDATE stock_opname_items SET inventory_id = :t WHERE inventory_id = :id")->execute(['t' => $tid, 'id' => $id]);
        $pdo->prepare("UPDATE stock_out SET inventory_id = :t, source_warehouse_id = :w WHERE inventory_id = :id")->execute(['t' => $tid, 'w' => $targetId, 'id' => $id]);
        $pdo->prepare("UPDATE stock_out SET dest_inventory_id = :t, dest_warehouse_id = :w WHERE dest_inventory_id = :id")->execute(['t' => $tid, 'w' => $targetId, 'id' => $id]);
        $pdo->prepare("DELETE FROM inventory WHERE id = :id")->execute(['id' => $id]);
        $merged++;
        echo "  gabung  inventory #{$id} {$r['item_name']} ({$r['qty_available']} {$r['unit']}) -> #{$tid} (jadi " . number_format($newQty, 2, '.', '') . ")\n";
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

echo "  selesai: stok lampu ke Kantor HME (id {$targetId}) -- {$moved} bucket dipindah, {$merged} digabung\n";
