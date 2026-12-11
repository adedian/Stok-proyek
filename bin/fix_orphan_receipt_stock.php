<?php
/**
 * bin/fix_orphan_receipt_stock.php  --  BALIKKAN STOK PENERIMAAN YANG "TERTINGGAL" (CLI SAJA)
 * =========================================================================
 * Masalah: setelah migrasi Stok Lampu -> gudang Kantor HME (2026-12-10), stok lampu berada di
 * gudang yang BEDA dari gudang tercatat di penerimaan (mis. "Gudang Domas"). Edit / hapus
 * penerimaan mencari bucket stok lewat gudang penerimaan -> tidak ketemu -> koreksi stok
 * terlewat diam-diam, padahal item penerimaan kembali "Menunggu Validasi" (atau penerimaan
 * sudah dihapus). Akibatnya stok lama tetap tercatat di kartu stok dengan tanggal lama
 * (Laporan Stok beda dari form Penerimaan) dan validasi ulang akan menggandakan stok.
 * Kode sudah diperbaiki (Inventory::findReceiptBucket); tool ini membereskan data yang
 * sudah terlanjur.
 *
 * Cara kerja: per penerimaan + barang, hitung stok bersih di kartu stok (masuk + koreksi)
 * lalu bandingkan dengan yang SEHARUSNYA tercatat = jumlah item penerimaan berstatus
 * "sudah masuk stok" (stock_posted_at terisi; 0 bila penerimaan sudah dihapus). Kelebihannya
 * dibalik dengan transaksi koreksi (adjustment) di bucket tempat stok itu berada. Kekurangan
 * (stok kurang dari seharusnya) hanya dilaporkan, tidak diubah.
 *
 * PEMAKAIAN
 *   php bin/fix_orphan_receipt_stock.php                    DRY-RUN: tampilkan rencana saja.
 *   php bin/fix_orphan_receipt_stock.php --apply --user=ade Terapkan (satu transaksi).
 *
 * PENGAMAN: bila stok di bucket sudah dikeluarkan sebagian (tidak cukup untuk dibalik), baris
 * itu DILEWATI dan dilaporkan -- tidak ada stok yang dipaksa minus.
 *
 * Exit code: 0 sukses | 1 argumen salah | 3 error
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/app/models/Inventory.php';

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
        fwrite(STDERR, "--apply butuh --user=<username> (dicatat sebagai pembuat koreksi).\n");
        exit(1);
    }
    $st = $pdo->prepare('SELECT id FROM users WHERE username = :u AND deleted_at IS NULL');
    $st->execute(['u' => $username]);
    $userId = $st->fetchColumn();
    if (!$userId) {
        fwrite(STDERR, "User '{$username}' tidak ditemukan.\n");
        exit(1);
    }
    $userId = (int) $userId;
}

// Stok bersih per (penerimaan, bucket) menurut kartu stok.
$actual = $pdo->query(
    "SELECT st.reference_id AS gr_id, st.inventory_id, inv.item_name, inv.unit, inv.qty_available,
            SUM(CASE WHEN st.transaction_type IN ('in', 'adjustment') THEN st.qty ELSE 0 END) AS net
       FROM stock_transactions st
       JOIN inventory inv ON inv.id = st.inventory_id
      WHERE st.reference_type IN ('goods_receipt', 'goods_receipt_validation')
      GROUP BY st.reference_id, st.inventory_id, inv.item_name, inv.unit, inv.qty_available
     HAVING net > 0.005"
)->fetchAll(PDO::FETCH_ASSOC);

// Gabung per (penerimaan, barang+satuan): stok bisa terbagi >1 bucket.
$groups = [];
foreach ($actual as $r) {
    $k = $r['gr_id'] . '|' . $r['item_name'] . '|' . $r['unit'];
    $groups[$k]['gr_id'] = (int) $r['gr_id'];
    $groups[$k]['item_name'] = $r['item_name'];
    $groups[$k]['unit'] = $r['unit'];
    $groups[$k]['net'] = ($groups[$k]['net'] ?? 0) + (float) $r['net'];
    $groups[$k]['buckets'][] = $r;
}

$grInfo = $pdo->prepare("SELECT receipt_number, receipt_date, deleted_at FROM goods_receipts WHERE id = :id");
$expectedQ = $pdo->prepare(
    "SELECT COALESCE(SUM(gri.qty_received), 0)
       FROM goods_receipt_items gri
       LEFT JOIN purchase_order_items poi ON poi.id = gri.purchase_order_item_id
       LEFT JOIN offline_purchase_items opi ON opi.id = gri.offline_purchase_item_id
      WHERE gri.goods_receipt_id = :gr AND gri.stock_posted_at IS NOT NULL
        AND COALESCE(gri.actual_item_name, poi.item_name, opi.item_name) = :n
        AND COALESCE(gri.actual_unit, poi.unit, opi.unit) = :u"
);

$plan = [];
$shortage = [];
$manual = [];
foreach ($groups as $g) {
    $grInfo->execute(['id' => $g['gr_id']]);
    $gr = $grInfo->fetch(PDO::FETCH_ASSOC);
    if (!$gr) {
        continue;
    }
    $expected = 0.0;
    if ($gr['deleted_at'] === null) {
        $expectedQ->execute(['gr' => $g['gr_id'], 'n' => $g['item_name'], 'u' => $g['unit']]);
        $expected = (float) $expectedQ->fetchColumn();
    }
    $diff = round($g['net'] - $expected, 2);

    // PENGAMAN (nama barang di inventory bisa BEDA dari nama di item penerimaan karena master
    // barang pernah diganti nama -> pencocokan nama menghasilkan "expected 0" palsu). Pembalikan
    // OTOMATIS hanya untuk penerimaan yang DIHAPUS, atau yang TIDAK punya satu pun item "sudah
    // masuk stok" (jelas hasil edit). Penerimaan yang sebagian itemnya sudah masuk stok hanya
    // dilaporkan -- cek manual.
    if ($diff > 0.005 && $gr['deleted_at'] === null) {
        $postedAny = $pdo->prepare("SELECT COUNT(*) FROM goods_receipt_items WHERE goods_receipt_id = :gr AND stock_posted_at IS NOT NULL");
        $postedAny->execute(['gr' => $g['gr_id']]);
        if ((int) $postedAny->fetchColumn() > 0) {
            $manual[] = $g + ['receipt_number' => $gr['receipt_number'], 'expected' => $expected, 'excess' => $diff];
            continue;
        }
    }
    if ($diff > 0.005) {
        // Balik dari bucket dengan stok bersih terbesar dulu.
        usort($g['buckets'], fn($a, $b) => (float) $b['net'] <=> (float) $a['net']);
        $plan[] = $g + ['receipt_number' => $gr['receipt_number'], 'receipt_date' => $gr['receipt_date'],
                        'deleted' => $gr['deleted_at'] !== null, 'expected' => $expected, 'excess' => $diff];
    } elseif ($diff < -0.005) {
        $shortage[] = $g + ['receipt_number' => $gr['receipt_number'], 'expected' => $expected];
    }
}

echo ($apply ? "MODE APPLY" : "MODE DRY-RUN (tidak ada yang diubah)") . "\n";
echo str_repeat('-', 78) . "\n";
if (!$plan) {
    echo "Tidak ada stok penerimaan yang tertinggal.\n";
}
foreach ($plan as $p) {
    echo sprintf(
        "%s%s | %s | stok tercatat %s, seharusnya %s -> balik %s %s\n",
        $p['receipt_number'], $p['deleted'] ? ' (dihapus)' : '', $p['item_name'],
        rtrim(rtrim(number_format($p['net'], 2, '.', ''), '0'), '.'),
        rtrim(rtrim(number_format($p['expected'], 2, '.', ''), '0'), '.') ?: '0',
        rtrim(rtrim(number_format($p['excess'], 2, '.', ''), '0'), '.'), $p['unit']
    );
}
foreach ($manual as $m) {
    echo sprintf("CEK MANUAL | %s | %s: stok tercatat %s vs item masuk stok %s (nama barang mungkin beda) -- TIDAK diubah\n",
        $m['receipt_number'], $m['item_name'], $m['net'], $m['expected']);
}
foreach ($shortage as $s) {
    echo sprintf("INFO kurang | %s | %s: tercatat %s, seharusnya %s (tidak diubah)\n",
        $s['receipt_number'], $s['item_name'], $s['net'], $s['expected']);
}

if (!$apply || !$plan) {
    echo str_repeat('-', 78) . "\n" . count($plan) . " baris perlu dibalik.\n";
    exit(0);
}

$inventory = new Inventory();
$done = 0;
$skipped = 0;
$pdo->beginTransaction();
try {
    foreach ($plan as $p) {
        $remaining = $p['excess'];
        foreach ($p['buckets'] as $b) {
            if ($remaining <= 0.005) {
                break;
            }
            $take = min($remaining, (float) $b['net']);
            try {
                $inventory->reverseStockById(
                    (int) $b['inventory_id'],
                    $take,
                    'goods_receipt_validation',
                    $p['gr_id'],
                    $userId,
                    "Koreksi otomatis: stok penerimaan {$p['receipt_number']} tidak dibalik saat diedit/dihapus"
                );
                $remaining -= $take;
                $done++;
                echo "  OK  {$p['receipt_number']} | {$p['item_name']} | -{$take} {$p['unit']}\n";
            } catch (InsufficientStockException $e) {
                $skipped++;
                echo "  SKIP {$p['receipt_number']} | {$p['item_name']} | " . $e->getMessage() . "\n";
            }
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "ERROR: " . $e->getMessage() . "\n");
    exit(3);
}
echo str_repeat('-', 78) . "\nSelesai: {$done} koreksi dicatat, {$skipped} dilewati.\n";
exit(0);
