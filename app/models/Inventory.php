<?php
require_once ROOT_PATH . '/core/Model.php';
require_once ROOT_PATH . '/app/models/StockTransaction.php';

/**
 * Model Inventory
 * Di Phase 6 ini baru dipakai untuk MENGKREDIT stok otomatis saat barang diterima
 * (supaya Phase 8 - Pengeluaran Barang - punya stok riil untuk dikurangi).
 * CRUD lengkap + halaman kartu stok akan dibangun di Phase 9.
 */
/** Stok tidak cukup untuk dikurangi -- DomainException agar pesannya aman ditampilkan ke user. */
class InsufficientStockException extends DomainException
{
}

class Inventory extends Model
{
    protected string $table = 'inventory';
    protected bool $softDelete = true;

    /**
     * Total qty_available SEMUA baris inventory untuk nama barang ini (lintas
     * project/gudang/scope) -- "Stok Minimum" dievaluasi terhadap TOTAL ini,
     * bukan per-baris (sama seperti Item::belowMinStockCount()). Dipakai
     * push_helper.php untuk deteksi kapan stok baru saja turun ke bawah batas.
     */
    public function totalAvailableForItemName(string $itemName): float
    {
        $row = $this->db->fetchOne(
            "SELECT COALESCE(SUM(qty_available), 0) AS total FROM inventory WHERE item_name = :n AND deleted_at IS NULL",
            ['n' => $itemName]
        );
        return (float) ($row['total'] ?? 0);
    }

    /**
     * Cari baris inventory berdasarkan kombinasi nama barang + satuan + project + scope.
     * Item dianggap "sama" kalau nama & satuan identik dalam project & scope yang sama.
     * $projectId NULL dipakai untuk bucket stok Kantor (tidak terikat project manapun).
     */
    public function findByItemProject(string $itemName, string $unit, ?int $projectId, string $stockScope = 'proyek', ?int $warehouseId = null)
    {
        $sql = "SELECT * FROM inventory
                 WHERE item_name = :item_name AND unit = :unit AND stock_scope = :stock_scope
                   AND warehouse_id = :warehouse_id
                   AND deleted_at IS NULL";
        $params = [
            'item_name' => $itemName, 'unit' => $unit, 'stock_scope' => $stockScope,
            'warehouse_id' => $this->resolveWarehouseId($warehouseId),
        ];

        if ($projectId === null) {
            $sql .= " AND project_id IS NULL";
        } else {
            $sql .= " AND project_id = :project_id";
            $params['project_id'] = $projectId;
        }
        $sql .= " LIMIT 1";

        return $this->db->fetchOne($sql, $params);
    }

    /**
     * Gudang bawaan (Pengaturan `stock.default_warehouse_id`, diisi migrasi multi gudang):
     * dipakai stok lama & jalur yang tidak memilih gudang (mis. Kas stok).
     */
    public function defaultWarehouseId(): int
    {
        static $cache = null;
        if ($cache === null) {
            require_once ROOT_PATH . '/app/models/SystemSetting.php';
            $cache = (int) (new SystemSetting())->get('stock.default_warehouse_id', '0');
        }
        if ($cache <= 0) {
            throw new RuntimeException('Gudang bawaan stok belum diatur (jalankan migrasi multi gudang).');
        }
        return $cache;
    }

    /** NULL -> gudang bawaan; selain itu dipakai apa adanya. */
    private function resolveWarehouseId(?int $warehouseId): int
    {
        return ($warehouseId !== null && $warehouseId > 0) ? $warehouseId : $this->defaultWarehouseId();
    }

    /**
     * Tambah stok masuk (dari penerimaan barang) + catat ke kartu stok (stock_transactions).
     * Kalau item belum ada di inventory project/scope/gudang tsb, otomatis dibuatkan barisnya.
     * Mengembalikan id baris inventory yang dikredit.
     */
    public function creditStock(
        string $itemName,
        string $unit,
        ?int $projectId,
        float $qty,
        string $referenceType,
        int $referenceId,
        string $transactionDate,
        ?int $userId,
        string $stockScope = 'proyek',
        string $stockType = 'stok_proyek',
        string $notes = '',
        ?int $warehouseId = null
    ): int {
        if ($qty <= 0) {
            return 0;
        }
        $warehouseId = $this->resolveWarehouseId($warehouseId);

        // "Stok Proyek" HANYA untuk stok yang terikat project. Kalau masuk ke
        // bucket kantor (tanpa project), turunkan ke "Inventory Kantor" supaya
        // kolom Kategori tidak bentrok dengan kolom Project di Stok Barang.
        // ("Stok Lampu" sengaja dibiarkan -- boleh di project maupun kantor.)
        if ($stockScope === 'kantor' && $stockType === 'stok_proyek') {
            $stockType = 'inventory_kantor';
        }

        $existing = $this->findByItemProject($itemName, $unit, $projectId, $stockScope, $warehouseId);

        if ($existing) {
            $qtyBefore = (float) $existing['qty_available'];
            $qtyAfter = $qtyBefore + $qty;
            $patch = ['qty_available' => $qtyAfter];
            // stock_type = atribut deskriptif (BUKAN kunci bucket). Selaraskan baris
            // lama ke klasifikasi terbaru dari master saat ada mutasi masuk.
            if (($existing['stock_type'] ?? '') !== $stockType) {
                $patch['stock_type'] = $stockType;
            }
            $this->updateById((int) $existing['id'], $patch);
            $inventoryId = (int) $existing['id'];
        } else {
            $qtyBefore = 0;
            $qtyAfter = $qty;
            $inventoryId = $this->create([
                'item_name'     => $itemName,
                'unit'          => $unit,
                'project_id'    => $projectId,
                'warehouse_id'  => $warehouseId,
                'stock_scope'   => $stockScope,
                'stock_type'    => $stockType,
                'qty_available' => $qtyAfter,
                'min_stock'     => 0,
                'created_by'    => $userId,
            ]);
        }

        $stockTransaction = new StockTransaction();
        $stockTransaction->log(
            $inventoryId,
            'in',
            $referenceType,
            $referenceId,
            $qty,
            $qtyBefore,
            $qtyAfter,
            $transactionDate,
            $userId,
            $notes
        );
        return $inventoryId;
    }

    /**
     * Batalkan kredit stok (dipakai saat penerimaan barang diedit/dihapus, atau saat
     * validasi mengoreksi status jadi "Barang Lain" -- lihat ValidationController).
     */
    public function reverseCredit(
        string $itemName,
        string $unit,
        ?int $projectId,
        float $qty,
        string $referenceType,
        int $referenceId,
        ?int $userId,
        string $stockScope = 'proyek',
        string $notes = 'Koreksi otomatis karena penerimaan barang terkait diedit/dihapus',
        ?int $warehouseId = null
    ): void {
        if ($qty <= 0) {
            return;
        }

        $existing = $this->findReceiptBucket($itemName, $unit, $projectId, $stockScope, $warehouseId, $referenceType, $referenceId);
        if (!$existing) {
            return;
        }
        $this->reverseStockById((int) $existing['id'], $qty, $referenceType, $referenceId, $userId, $notes);
    }

    /**
     * Bucket inventory tempat stok sebuah penerimaan barang (atau Kas stok) BENAR-BENAR tercatat.
     *
     * Untuk referensi goods_receipt / goods_receipt_validation / kas, bucket dicari dari kartu stok
     * penerimaan itu sendiri (baris 'in' dengan reference_id = id penerimaan) -- bukan dari gudang
     * yang tertulis di penerimaan. Alasannya: stok bisa dipindah gudang SETELAH masuk (mis. migrasi
     * Stok Lampu -> Kantor HME 2026-12-10), sehingga pencarian per gudang penerimaan tidak menemukan
     * bucket-nya; akibatnya edit/hapus penerimaan tidak membalik stok (stok tertinggal padahal item
     * kembali "Menunggu Validasi" -> divalidasi ulang = stok ganda). Tidak ketemu lewat kartu stok
     * -> jatuh ke pencarian biasa (item + satuan + project + scope + gudang).
     */
    public function findReceiptBucket(
        string $itemName,
        string $unit,
        ?int $projectId,
        string $stockScope,
        ?int $warehouseId,
        string $referenceType,
        int $referenceId
    ) {
        if ($referenceId > 0 && in_array($referenceType, ['goods_receipt', 'goods_receipt_validation', 'kas'], true)) {
            // Penerimaan: kedua tipe referensi menunjuk goods_receipts.id; Kas: cash_transactions.id.
            $types = $referenceType === 'kas' ? ['kas'] : ['goods_receipt', 'goods_receipt_validation'];
            $typeIn = "'" . implode("','", $types) . "'";
            $sql = "SELECT inv.* FROM stock_transactions st
                      JOIN inventory inv ON inv.id = st.inventory_id AND inv.deleted_at IS NULL
                     WHERE st.reference_type IN ({$typeIn})
                       AND st.reference_id = :rid AND st.transaction_type = 'in'
                       AND inv.item_name = :n AND inv.unit = :u AND inv.stock_scope = :s";
            $params = ['rid' => $referenceId, 'n' => $itemName, 'u' => $unit, 's' => $stockScope];
            if ($projectId === null) {
                $sql .= " AND inv.project_id IS NULL";
            } else {
                $sql .= " AND inv.project_id = :p";
                $params['p'] = $projectId;
            }
            $row = $this->db->fetchOne($sql . " ORDER BY st.id DESC LIMIT 1", $params);
            if ($row) {
                return $row;
            }
        }
        return $this->findByItemProject($itemName, $unit, $projectId, $stockScope, $warehouseId);
    }

    /**
     * Kurangi stok satu bucket (koreksi 'adjustment' negatif) -- inti reverseCredit(), juga dipakai
     * membalik penerimaan mutasi di gudang tujuan. Stok tidak cukup -> InsufficientStockException.
     */
    public function reverseStockById(
        int $inventoryId,
        float $qty,
        string $referenceType,
        int $referenceId,
        ?int $userId,
        string $notes
    ): void {
        if ($qty <= 0) {
            return;
        }
        $existing = $this->findForUpdate($inventoryId);
        if (!$existing) {
            return;
        }

        $qtyBefore = (float) $existing['qty_available'];

        // Stok TIDAK BOLEH dipaksa ke 0 (dulu max(0, ...)): kalau sebagian barang dari
        // penerimaan/kas ini sudah dikeluarkan, membatalkannya akan membuat stok minus.
        // Sebelumnya stok dipotong diam-diam ke 0 sementara kartu stok mencatat
        // pengurangan penuh -> Mutasi Keluar > Mutasi Masuk di Laporan Stok. Sekarang
        // ditolak (rollback oleh pemanggil) dengan pesan yang jelas.
        if ($qty > $qtyBefore + 0.005) {
            throw new InsufficientStockException(
                "Stok melebihi batas: tidak bisa dibatalkan/diubah karena stok '{$existing['item_name']}' tinggal "
                . number_format($qtyBefore, 2, ',', '.') . " {$existing['unit']}, sedangkan yang harus dikurangi "
                . number_format($qty, 2, ',', '.') . " {$existing['unit']} (sebagian sudah dikeluarkan). "
                . 'Batalkan/kurangi dulu Pengeluaran Barang terkait.'
            );
        }
        $qtyAfter = $qtyBefore - $qty;
        $this->updateById((int) $existing['id'], ['qty_available' => $qtyAfter]);

        $stockTransaction = new StockTransaction();
        $stockTransaction->log(
            (int) $existing['id'],
            'adjustment',
            $referenceType,
            $referenceId,
            -$qty,
            $qtyBefore,
            $qtyAfter,
            date('Y-m-d H:i:s'),
            $userId,
            $notes
        );
    }

    /**
     * Pindahkan stok hasil satu penerimaan dari bucket project lama ke project baru
     * (dipakai saat project PO / Pembelian Offline diganti setelah barangnya masuk
     * stok). Dicatat di kartu stok kedua project: koreksi keluar di project lama,
     * masuk di project baru, dengan referensi penerimaan yang sama. Jenis Stok ikut
     * baris lama. Melempar InsufficientStockException kalau sebagian sudah dikeluarkan.
     */
    public function moveCredit(
        string $itemName,
        string $unit,
        ?int $fromProjectId,
        ?int $toProjectId,
        float $qty,
        string $referenceType,
        int $referenceId,
        ?int $userId,
        string $stockScope,
        string $notes,
        ?int $warehouseId = null
    ): void {
        if ($qty <= 0 || $fromProjectId === $toProjectId) {
            return;
        }
        $existing = $this->findReceiptBucket($itemName, $unit, $fromProjectId, $stockScope, $warehouseId, $referenceType, $referenceId);
        if (!$existing) {
            return;
        }
        // Stok dipindah ke project baru di GUDANG TEMPAT STOKNYA berada (bisa beda dari gudang penerimaan).
        $warehouseId = (int) $existing['warehouse_id'];
        $this->reverseCredit($itemName, $unit, $fromProjectId, $qty, $referenceType, $referenceId, $userId, $stockScope, $notes, $warehouseId);
        $this->creditStock(
            $itemName,
            $unit,
            $toProjectId,
            $qty,
            $referenceType,
            $referenceId,
            date('Y-m-d H:i:s'),
            $userId,
            $stockScope,
            (string) ($existing['stock_type'] ?: 'stok_proyek'),
            $notes,
            $warehouseId
        );
    }

    /**
     * Pindahkan SEMUA stok yang sudah masuk dari penerimaan sebuah PO / Pembelian
     * Offline ke project barunya. Wajib dipanggil di dalam transaksi pemanggil
     * (stok kurang -> InsufficientStockException -> rollback). Return jumlah baris.
     * $sourceColumn: 'purchase_order_id' | 'offline_purchase_id'.
     */
    public function moveReceiptStockToProject(
        string $sourceColumn,
        int $sourceId,
        ?int $fromProjectId,
        ?int $toProjectId,
        ?int $userId,
        string $notes
    ): int {
        if ($fromProjectId === $toProjectId) {
            return 0;
        }
        require_once ROOT_PATH . '/app/models/GoodsReceiptItem.php';
        $rows = (new GoodsReceiptItem())->postedForSource($sourceColumn, $sourceId);
        foreach ($rows as $row) {
            $this->moveCredit(
                (string) $row['item_name'],
                (string) $row['unit'],
                $fromProjectId,
                $toProjectId,
                (float) $row['qty_received'],
                'goods_receipt_validation',
                (int) $row['goods_receipt_id'],
                $userId,
                (string) $row['stock_scope'],
                $notes,
                $row['warehouse_id'] !== null ? (int) $row['warehouse_id'] : null
            );
        }
        return count($rows);
    }

    /** Seperti find() tapi mengunci baris (SELECT ... FOR UPDATE) sampai transaksi pemanggil selesai. */
    public function findForUpdate(int $inventoryId)
    {
        return $this->db->fetchOne(
            "SELECT * FROM inventory WHERE id = :id AND deleted_at IS NULL FOR UPDATE",
            ['id' => $inventoryId]
        );
    }

    /**
     * Kurangi stok (dipakai untuk pengeluaran barang / stock out).
     * Melempar RuntimeException kalau stok tidak mencukupi -- WAJIB dicek
     * sebelum barang dianggap boleh keluar (aturan Phase 8).
     */
    public function debitStock(
        int $inventoryId,
        float $qty,
        string $referenceType,
        int $referenceId,
        string $transactionDate,
        ?int $userId,
        string $notes = ''
    ): void {
        if ($qty <= 0) {
            throw new RuntimeException('Qty yang dikeluarkan harus lebih dari 0.');
        }

        // Baca dengan FOR UPDATE: dua pengeluaran yang memakai baris stok yang sama
        // diserialkan di sini, dan nilai yang dibaca = nilai TERBARU (bukan snapshot
        // transaksi yang lebih lama) -- mencegah stok ganda keluar / lost update.
        $existing = $this->findForUpdate($inventoryId);
        if (!$existing) {
            throw new RuntimeException('Data stok barang tidak ditemukan.');
        }

        $qtyBefore = (float) $existing['qty_available'];

        if ($qty > $qtyBefore) {
            throw new RuntimeException(
                "Stok tidak mencukupi untuk '{$existing['item_name']}'. "
                . "Tersedia " . number_format($qtyBefore, 2, ',', '.') . " {$existing['unit']}, "
                . "diminta " . number_format($qty, 2, ',', '.') . " {$existing['unit']}."
            );
        }

        $qtyAfter = $qtyBefore - $qty;
        $this->updateById($inventoryId, ['qty_available' => $qtyAfter]);

        // Notifikasi push "Stok Minimum" (best-effort, cuma kirim TEPAT saat
        // total stok barang ini baru melewati batas -- lihat push_helper.php).
        checkAndNotifyStockMinimum($existing['item_name'], $existing['unit'], $qtyBefore, $qtyAfter);

        $stockTransaction = new StockTransaction();
        $stockTransaction->log(
            $inventoryId,
            'out',
            $referenceType,
            $referenceId,
            $qty,
            $qtyBefore,
            $qtyAfter,
            $transactionDate,
            $userId,
            $notes
        );
    }

    /**
     * Kembalikan stok yang sebelumnya sudah dikeluarkan (dipakai saat stock_out
     * diedit/dihapus, supaya angka stok tidak dobel-kurang).
     */
    public function restoreStock(
        int $inventoryId,
        float $qty,
        string $referenceType,
        int $referenceId,
        ?int $userId,
        string $notes = 'Koreksi otomatis karena pengeluaran barang terkait diedit/dihapus'
    ): void {
        if ($qty <= 0) {
            return;
        }

        $existing = $this->findForUpdate($inventoryId);
        if (!$existing) {
            return;
        }

        $qtyBefore = (float) $existing['qty_available'];
        $qtyAfter = $qtyBefore + $qty;
        $this->updateById($inventoryId, ['qty_available' => $qtyAfter]);

        $stockTransaction = new StockTransaction();
        $stockTransaction->log(
            $inventoryId,
            'adjustment',
            $referenceType,
            $referenceId,
            $qty,
            $qtyBefore,
            $qtyAfter,
            date('Y-m-d H:i:s'),
            $userId,
            $notes
        );
    }

    /**
     * Samakan stock_type SEMUA baris inventory sebuah barang ke Jenis Stok master
     * yang baru (dipakai saat Jenis Stok diubah di Master Data > Barang, supaya
     * Stok Barang / Opname / Laporan langsung ikut). Aturan sama dengan
     * creditStock(): baris bucket kantor tidak boleh berkategori "stok_proyek".
     */
    public function resyncStockTypeByName(string $itemName, string $stockType): int
    {
        $n = $this->db->query(
            "UPDATE inventory SET stock_type = :t WHERE item_name = :n AND deleted_at IS NULL",
            ['t' => $stockType, 'n' => $itemName]
        )->rowCount();

        if ($stockType === 'stok_proyek') {
            $this->db->query(
                "UPDATE inventory SET stock_type = 'inventory_kantor'
                  WHERE item_name = :n AND deleted_at IS NULL
                    AND stock_scope = 'kantor' AND stock_type = 'stok_proyek'",
                ['n' => $itemName]
            );
        }
        return $n;
    }

    /**
     * Daftar item yang punya stok (qty_available > 0) di sebuah project,
     * dipakai untuk dropdown "Pilih Barang" di form pengeluaran barang.
     */
    public function listByProject(int $projectId): array
    {
        return $this->db->fetchAll(
            "SELECT inv.*, wh.warehouse_name
             FROM inventory inv
             LEFT JOIN warehouses wh ON wh.id = inv.warehouse_id
             WHERE inv.project_id = :project_id AND inv.deleted_at IS NULL AND inv.qty_available > 0
             ORDER BY inv.item_name ASC",
            ['project_id' => $projectId]
        );
    }

    /**
     * Daftar item stok Kantor (project_id NULL) yang ada stoknya -- dipakai untuk
     * dropdown "Pilih Barang" di form pengeluaran barang saat scope-nya Kantor.
     */
    public function listByOfficeScope(): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM inventory
             WHERE stock_scope = 'kantor' AND deleted_at IS NULL AND qty_available > 0
             ORDER BY item_name ASC"
        );
    }

    /**
     * Semua item yang ada stoknya (qty_available > 0) LINTAS scope/project --
     * dipakai dropdown "Barang" saat Pengeluaran Barang tujuannya Client
     * (Invoice). ROOT FIX: sebelumnya cuma pakai listByOfficeScope() (Stok
     * Kantor saja), tapi barang yang dibeli lewat PO biasanya masuk ke bucket
     * stok PROJECT (bukan Kantor) saat diterima -- jadi barang yang jelas ada
     * di PO/Penerimaan Barang tidak pernah muncul di sini. Barang untuk Client
     * bisa saja diambil dari stok project mana pun, bukan cuma Kantor.
     */
    public function listAllWithStock(?int $warehouseId = null): array
    {
        $sql = "SELECT inv.*, p.project_name, wh.warehouse_name
                FROM inventory inv
                LEFT JOIN projects p ON p.id = inv.project_id
                LEFT JOIN warehouses wh ON wh.id = inv.warehouse_id
                WHERE inv.deleted_at IS NULL AND inv.qty_available > 0";
        $params = [];
        if ($warehouseId !== null && $warehouseId > 0) {
            // Mutasi antar gudang: hanya stok yang ada di gudang asal.
            $sql .= " AND inv.warehouse_id = :wh";
            $params['wh'] = $warehouseId;
        }
        return $this->db->fetchAll($sql . " ORDER BY inv.item_name ASC", $params);
    }

    /**
     * Semua item inventory di sebuah project (termasuk yang qty_available = 0),
     * dipakai untuk prefill form stock opname -- opname harus tetap menghitung
     * item yang di sistem sudah nol, siapa tahu fisiknya ternyata ada.
     *
     * @deprecated dipertahankan untuk kompatibilitas, tapi tidak difilter per stock_scope
     * (lihat forOpname()) -- gunakan forOpname('proyek', $projectId) untuk kebutuhan baru.
     */
    public function allByProject(int $projectId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM inventory
             WHERE project_id = :project_id AND deleted_at IS NULL
             ORDER BY item_name ASC",
            ['project_id' => $projectId]
        );
    }

    /**
     * Semua item inventory untuk SATU bucket Stock Opname: 'proyek'+project tertentu,
     * atau 'kantor' (project_id NULL, atau project tertentu kalau stok kantor itu memang
     * dicatat terikat ke suatu project). Termasuk qty_available = 0 -- opname harus tetap
     * menghitung item yang di sistem sudah nol, siapa tahu fisiknya ternyata ada.
     *
     * ROOT FIX: allByProject() lama cuma filter project_id tanpa peduli stock_scope,
     * jadi item stock_scope='kantor' (project_id NULL, dari Penerimaan Barang
     * "Pemakai/Internal" -> Kategori Stok "Stok Kantor") TIDAK PERNAH bisa cocok
     * dengan project manapun -- makanya barang itu ada & benar di "Stok Barang" tapi
     * tidak pernah muncul sebagai dasar Stock Opname. Method ini menangani eksplisit
     * kedua bucket sesuai stock_scope yang sama dipakai di Inventory & Goods Receipt.
     */
    public function forOpname(string $stockType, ?int $projectId): array
    {
        $sql = "SELECT inventory.*, wh.warehouse_name FROM inventory
                LEFT JOIN warehouses wh ON wh.id = inventory.warehouse_id
                WHERE inventory.deleted_at IS NULL AND inventory.stock_type = :stock_type";
        $params = ['stock_type' => $stockType];

        // Project OPSIONAL untuk semua jenis stok (keputusan 2026-09-12 "boleh
        // dua-duanya"): kalau project dipilih -> batasi ke project itu; kalau
        // tidak -> hitung SEMUA baris jenis stok ini (lintas project + kantor).
        if ($projectId !== null) {
            $sql .= " AND inventory.project_id = :project_id";
            $params['project_id'] = $projectId;
        }

        $sql .= " ORDER BY inventory.item_name ASC, wh.warehouse_name ASC";
        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Hapus baris inventory (soft delete) -- khusus Super Admin, dipakai untuk
     * membersihkan baris stok yang sudah tidak relevan (mis. barang lama yang
     * sudah dihapus dari Master Data / Barang, atau data keliru).
     * Kalau qty_available belum 0, catat dulu transaksi 'adjustment' penutup
     * (qty -> 0) supaya kartu stok tetap punya jejak audit -- sesuai aturan
     * "jangan pernah ubah stok tanpa mencatat transaksi adjustment".
     */
    public function deleteWithAdjustment(
        int $inventoryId,
        ?int $userId,
        string $notes = 'Baris stok dihapus manual oleh Super Admin'
    ): void {
        $existing = $this->find($inventoryId);
        if (!$existing) {
            return;
        }

        $qtyBefore = (float) $existing['qty_available'];
        if ($qtyBefore != 0) {
            $stockTransaction = new StockTransaction();
            $stockTransaction->log(
                $inventoryId,
                'adjustment',
                'inventory_delete',
                $inventoryId,
                -$qtyBefore,
                $qtyBefore,
                0,
                date('Y-m-d H:i:s'),
                $userId,
                $notes
            );
        }

        $this->deleteById($inventoryId);
    }

    /**
     * Kartu stok realtime -- daftar semua item + nama project, dengan filter opsional.
     * stock_filter: 'low' (qty_available <= min_stock, tapi masih > 0) atau 'empty' (qty_available <= 0)
     */
    public function listWithFilters(array $filters = []): array
    {
        // LEFT JOIN items lewat nama (inventory tidak punya FK ke items, cocokkan
        // by name) -- untuk menampilkan Kode Barang kalau ada di master, dan supaya
        // Stok Minimum SELALU dibaca dari master Barang (i.min_stock), bukan dari
        // inv.min_stock (kolom lama yang di-hardcode 0 tiap kali baris inventory
        // baru dibuat via creditStock() dan tidak pernah ada UI untuk mengubahnya --
        // itu sebabnya Stok Barang/Laporan sebelumnya selalu menampilkan 0 walau
        // Master Data > Barang sudah punya Stok Min). COALESCE ke inv.min_stock
        // hanya untuk barang "di luar PO"/hasil validasi tanpa entri master (item_code
        // NULL) supaya tidak ujug-ujug jadi 0 tanpa alasan. ROOT FIX: sinkronkan
        // Stok Minimum di semua halaman (Stok Barang, Kartu Stok, Laporan Stok
        // Barang) ke satu sumber kebenaran yang sama dengan Master Data & Dashboard.
        $sql = "SELECT inv.*, p.project_name, wh.warehouse_name, i.item_code, i.status AS item_status,
                       COALESCE(i.min_stock, inv.min_stock, 0) AS min_stock,
                       (SELECT COALESCE(SUM(inv2.qty_available), 0)
                          FROM inventory inv2
                         WHERE inv2.item_name = inv.item_name AND inv2.deleted_at IS NULL) AS item_total_available
                FROM inventory inv
                LEFT JOIN projects p ON p.id = inv.project_id
                LEFT JOIN warehouses wh ON wh.id = inv.warehouse_id
                LEFT JOIN items i ON i.item_name = inv.item_name AND i.deleted_at IS NULL
                WHERE inv.deleted_at IS NULL";
        $params = [];

        // Saldo per gudang: satu baris stok = satu bucket di satu gudang.
        if (!empty($filters['warehouse_id'])) {
            $sql .= " AND inv.warehouse_id = :warehouse_id";
            $params['warehouse_id'] = (int) $filters['warehouse_id'];
        }
        if (!empty($filters['project_id'])) {
            $sql .= " AND inv.project_id = :project_id";
            $params['project_id'] = $filters['project_id'];
        }
        if (!empty($filters['stock_scope'])) {
            $sql .= " AND inv.stock_scope = :stock_scope";
            $params['stock_scope'] = $filters['stock_scope'];
        }
        // Filter Jenis Stok (stok_proyek / stok_lampu / inventory_kantor).
        // Dibaca dari inv.stock_type (kolom sejak 2026_09_12) supaya barang tanpa
        // entri master pun ikut terfilter -- bukan lagi lewat join i.stock_type.
        if (!empty($filters['stock_type'])) {
            $sql .= " AND inv.stock_type = :stock_type";
            $params['stock_type'] = $filters['stock_type'];
        }
        if (!empty($filters['keyword'])) {
            [$ssSql, $ssParams] = SmartSearch::clause($filters['keyword'], ['inv.item_name'], [], 'invkw');
            if ($ssSql !== '') {
                $sql .= " AND {$ssSql}";
                $params += $ssParams;
            }
        }
        // 'zero'/'nonzero' khusus Laporan Stok Barang (requirement filter "Stok = 0"/"Stok != 0").
        if (($filters['stock_filter'] ?? '') === 'low') {
            // "Stok Minimum" -- DEFINISI SAMA dengan alert Dashboard
            // (Item::belowMinStockList): TOTAL stok barang ini LINTAS PROJECT
            // 0 < total <= min_stock master, barang AKTIF & min_stock > 0.
            // Barang yang sudah HABIS (total <= 0) TIDAK termasuk di sini
            // (itu kategori terpisah). Diselaraskan supaya Dashboard, Stok
            // Barang, dan Laporan Stok Barang menghitung hal yang sama.
            $sql .= " AND i.status = 'active' AND i.min_stock > 0
                      AND (SELECT COALESCE(SUM(inv3.qty_available), 0)
                             FROM inventory inv3
                            WHERE inv3.item_name = inv.item_name AND inv3.deleted_at IS NULL) > 0
                      AND (SELECT COALESCE(SUM(inv4.qty_available), 0)
                             FROM inventory inv4
                            WHERE inv4.item_name = inv.item_name AND inv4.deleted_at IS NULL) <= i.min_stock";
        } elseif (($filters['stock_filter'] ?? '') === 'empty') {
            // "Stok Habis" -- juga level ITEM (total lintas project habis),
            // konsisten dengan badge status di halaman Stok Barang.
            $sql .= " AND (SELECT COALESCE(SUM(inv3.qty_available), 0)
                             FROM inventory inv3
                            WHERE inv3.item_name = inv.item_name AND inv3.deleted_at IS NULL) <= 0";
        } elseif (($filters['stock_filter'] ?? '') === 'zero') {
            $sql .= " AND inv.qty_available = 0";
        } elseif (($filters['stock_filter'] ?? '') === 'nonzero') {
            $sql .= " AND inv.qty_available != 0";
        }

        // Filter status barang master (aktif/discontinue) -- items.status sudah ada,
        // tidak perlu kolom baru. Barang tanpa entri master (item_code NULL, mis. hasil
        // validasi "Barang Lain" tanpa katalog) dianggap "aktif" secara default -- tidak
        // bisa dianggap discontinue karena memang tidak ada status master untuk barang itu.
        if (($filters['item_status'] ?? '') === 'active') {
            $sql .= " AND (i.status = 'active' OR i.status IS NULL)";
        } elseif (($filters['item_status'] ?? '') === 'discontinue') {
            $sql .= " AND i.status = 'inactive'";
        }

        // Baris yang dicentang user di layar Laporan Stok Barang (Cetak Detail/Rekap,
        // pilih per barang) -- backend TETAP memvalidasi: ID di-cast ke int (buang yang
        // bukan angka/negatif) dan dibatasi WHERE inv.id IN (...), bukan sekadar
        // dipercaya dari frontend. ID yang tidak valid/sudah dihapus otomatis tidak match.
        // Placeholder bernama (:id0, :id1, ...) -- BUKAN "?" -- karena query ini sudah
        // pakai named placeholder di atas (:project_id dkk) dan PDO tidak mengizinkan
        // named & positional placeholder dicampur dalam satu prepared statement.
        if (!empty($filters['ids']) && is_array($filters['ids'])) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $filters['ids']), fn($id) => $id > 0)));
            if (!empty($ids)) {
                $idPlaceholders = [];
                foreach ($ids as $i => $id) {
                    $key = "sel_id{$i}";
                    $idPlaceholders[] = ":{$key}";
                    $params[$key] = $id;
                }
                $sql .= " AND inv.id IN (" . implode(',', $idPlaceholders) . ")";
            }
        }

        // ROOT FIX (Laporan Stok Barang: barang tanpa mutasi pada periode tidak boleh
        // tampil): dulu listWithFilters() TIDAK PERNAH menyaring berdasarkan tanggal
        // sama sekali -- date_from/date_to hanya dipakai belakangan untuk MENGHITUNG
        // ulang saldo per baris (stockMutationReport/stockDetailReport), bukan untuk
        // menentukan baris mana yang berhak muncul -- jadi barang tanpa mutasi tetap
        // ikut tampil dengan angka nol. Di sini ditambahkan EXISTS ke stock_transactions
        // (via grup item_name+unit+project_id+stock_scope yang sama, konsisten dengan
        // logic "matchingInventoryIds" di seluruh model ini, supaya histori tetap utuh
        // walau baris inventory pernah dihapus & dibuat ulang) khusus kalau date_from/
        // date_to memang dikirim. Kartu Stok realtime (InventoryController::index())
        // TIDAK PERNAH mengirim date_from/date_to, jadi filter ini otomatis tidak aktif
        // di halaman itu -- tidak ada regresi ke halaman tsb.
        $dateFrom = trim($filters['date_from'] ?? '');
        $dateTo = trim($filters['date_to'] ?? '');
        if ($dateFrom !== '' || $dateTo !== '') {
            $existsSql = " AND EXISTS (
                SELECT 1 FROM stock_transactions st
                JOIN inventory inv2 ON inv2.id = st.inventory_id
                WHERE inv2.item_name = inv.item_name AND inv2.unit = inv.unit AND inv2.stock_scope = inv.stock_scope
                  AND inv2.warehouse_id = inv.warehouse_id
                  AND (inv2.project_id = inv.project_id OR (inv2.project_id IS NULL AND inv.project_id IS NULL))";
            if ($dateFrom !== '') {
                $existsSql .= " AND st.transaction_date >= :mut_date_from";
                $params['mut_date_from'] = $dateFrom;
            }
            if ($dateTo !== '') {
                // Boundary inclusive: lihat ROOT FIX yang sama di stockMutationReport().
                $existsSql .= " AND st.transaction_date < DATE_ADD(:mut_date_to, INTERVAL 1 DAY)";
                $params['mut_date_to'] = $dateTo;
            }
            $existsSql .= ")";
            $sql .= $existsSql;
        }

        $sql .= " ORDER BY p.project_name ASC, wh.warehouse_name ASC, inv.item_name ASC";

        return $this->db->fetchAll($sql, $params);
    }

    public function findWithRelations(int $id)
    {
        // COALESCE ke master Barang (i.min_stock) -- sama seperti listWithFilters(),
        // supaya kartu Stok Minimum di halaman Mutasi konsisten dengan Stok Barang.
        $sql = "SELECT inv.*, p.project_name, wh.warehouse_name,
                       COALESCE(i.min_stock, inv.min_stock, 0) AS min_stock
                FROM inventory inv
                LEFT JOIN projects p ON p.id = inv.project_id
                LEFT JOIN warehouses wh ON wh.id = inv.warehouse_id
                LEFT JOIN items i ON i.item_name = inv.item_name AND i.deleted_at IS NULL
                WHERE inv.id = :id AND inv.deleted_at IS NULL";
        return $this->db->fetchOne($sql, ['id' => $id]);
    }

    /**
     * Laporan mutasi stok per barang: Saldo Awal, Mutasi Masuk, Mutasi Keluar, Saldo
     * Akhir -- dihitung dari stock_transactions (kartu stok), bukan angka statis.
     * Saldo Akhir = Saldo Awal + Mutasi Masuk - Mutasi Keluar. Transaksi 'adjustment'
     * (mis. koreksi validasi/opname) dilipat ke Masuk (kalau qty positif) atau Keluar
     * (kalau qty negatif) supaya rumus di atas tetap balance.
     */
    public function stockMutationReport(array $filters = []): array
    {
        $rows = $this->listWithFilters($filters);
        $dateFrom = $filters['date_from'] ?? '';
        $dateTo = $filters['date_to'] ?? '';

        foreach ($rows as &$row) {
            // Cocokkan berdasarkan item_name+unit+project_id+stock_scope (bukan cuma
            // inventory_id baris ini) supaya riwayat tetap lengkap walau baris stok
            // sebelumnya pernah dihapus & dibuat ulang (lihat deleteWithAdjustment()).
            // + warehouse_id: bucket di gudang lain TIDAK boleh ikut terjumlah (saldo per gudang).
            $matchSql = "SELECT id FROM inventory WHERE item_name = :item_name AND unit = :unit AND stock_scope = :stock_scope AND warehouse_id = :warehouse_id"
                . ($row['project_id'] === null ? " AND project_id IS NULL" : " AND project_id = :project_id");
            $matchParams = ['item_name' => $row['item_name'], 'unit' => $row['unit'], 'stock_scope' => $row['stock_scope'], 'warehouse_id' => $row['warehouse_id']];
            if ($row['project_id'] !== null) {
                $matchParams['project_id'] = $row['project_id'];
            }
            $matchingIds = array_column($this->db->fetchAll($matchSql, $matchParams), 'id');
            if (empty($matchingIds)) {
                $matchingIds = [(int) $row['id']];
            }
            $idPlaceholders = implode(',', array_fill(0, count($matchingIds), '?'));

            $awalSql = "SELECT COALESCE(SUM(CASE WHEN transaction_type = 'out' THEN -qty ELSE qty END), 0) AS saldo
                         FROM stock_transactions WHERE inventory_id IN ({$idPlaceholders})";
            $awalParams = $matchingIds;
            if ($dateFrom !== '') {
                $awalSql .= " AND transaction_date < ?";
                $awalParams[] = $dateFrom;
            } else {
                // Tanpa filter tanggal, seluruh riwayat termasuk dalam periode -> saldo awal 0
                $awalSql .= " AND 1=0";
            }
            $saldoAwal = (float) ($this->db->fetchOne($awalSql, $awalParams)['saldo'] ?? 0);

            $mutasiSql = "SELECT
                    COALESCE(SUM(CASE WHEN transaction_type = 'in' OR (transaction_type = 'adjustment' AND qty > 0) THEN qty ELSE 0 END), 0) AS masuk,
                    COALESCE(SUM(CASE WHEN transaction_type = 'out' THEN qty WHEN transaction_type = 'adjustment' AND qty < 0 THEN -qty ELSE 0 END), 0) AS keluar
                FROM stock_transactions WHERE inventory_id IN ({$idPlaceholders})";
            $mutasiParams = $matchingIds;
            if ($dateFrom !== '') {
                $mutasiSql .= " AND transaction_date >= ?";
                $mutasiParams[] = $dateFrom;
            }
            if ($dateTo !== '') {
                // ROOT FIX (rentang tanggal harus inclusive): transaction_date DATETIME
                // dibandingkan "<= date_to" akan dibaca sebagai "<= date_to 00:00:00" --
                // transaksi (terutama 'adjustment' dari reverseCredit/restoreStock/
                // adjustToActual, yang dicatat dengan jam sungguhan, bukan tengah malam)
                // di siang/sore tanggal akhir jadi ikut hilang. Pakai batas awal HARI
                // SETELAHNYA (eksklusif) supaya seluruh tanggal akhir tercakup.
                $mutasiSql .= " AND transaction_date < DATE_ADD(?, INTERVAL 1 DAY)";
                $mutasiParams[] = $dateTo;
            }
            $mutasi = $this->db->fetchOne($mutasiSql, $mutasiParams);

            // Tanggal transaksi TERAKHIR barang ini dalam periode yang sedang difilter --
            // dipakai untuk kolom "Tanggal" di Laporan Stok Barang. Batas sama persis dengan
            // query mutasi di atas (termasuk fix inclusive end-date) supaya konsisten.
            $lastDateSql = "SELECT MAX(transaction_date) AS last_date
                FROM stock_transactions WHERE inventory_id IN ({$idPlaceholders})";
            $lastDateParams = $matchingIds;
            if ($dateFrom !== '') {
                $lastDateSql .= " AND transaction_date >= ?";
                $lastDateParams[] = $dateFrom;
            }
            if ($dateTo !== '') {
                $lastDateSql .= " AND transaction_date < DATE_ADD(?, INTERVAL 1 DAY)";
                $lastDateParams[] = $dateTo;
            }
            $lastDate = $this->db->fetchOne($lastDateSql, $lastDateParams)['last_date'] ?? null;

            $row['saldo_awal'] = $saldoAwal;
            $row['mutasi_masuk'] = (float) ($mutasi['masuk'] ?? 0);
            $row['mutasi_keluar'] = (float) ($mutasi['keluar'] ?? 0);
            $row['saldo_akhir'] = $dateTo !== ''
                ? $saldoAwal + $row['mutasi_masuk'] - $row['mutasi_keluar']
                : (float) $row['qty_available'];
            $row['last_transaction_date'] = $lastDate ? substr($lastDate, 0, 10) : null;

            // Satuan kosong di baris stok lama -> TAMPILKAN satuan barangnya (mis. Pcs). Nilai asli
            // disimpan di unit_raw: pencocokan transaksi (matchingInventoryIds) tetap memakainya.
            $row['unit_raw'] = $row['unit'];
            if (in_array(trim((string) $row['unit']), ['', '-'], true)) {
                $row['unit'] = $this->displayUnitFor((string) $row['item_name'], (string) $row['unit']);
            }
        }

        return $rows;
    }

    /** @var array<string,string> cache satuan tampilan per nama barang */
    private array $displayUnitCache = [];

    /**
     * Satuan untuk ditampilkan bila baris stok tak punya satuan: satuan Master Barang, atau
     * (kalau master kosong) satuan baris stok lain dengan nama barang yang sama. Tak ketemu
     * -> kembalikan nilai asli.
     */
    private function displayUnitFor(string $itemName, string $fallback): string
    {
        if (isset($this->displayUnitCache[$itemName])) {
            return $this->displayUnitCache[$itemName] !== '' ? $this->displayUnitCache[$itemName] : $fallback;
        }
        $unit = '';
        $r = $this->db->fetchOne(
            "SELECT u.unit_name FROM items i JOIN units u ON u.id = i.unit_id
              WHERE i.item_name = :n AND i.deleted_at IS NULL AND u.deleted_at IS NULL LIMIT 1",
            ['n' => $itemName]
        );
        if (!empty($r['unit_name'])) {
            $unit = trim((string) $r['unit_name']);
        }
        if ($unit === '') {
            $r = $this->db->fetchOne(
                "SELECT unit FROM inventory
                  WHERE item_name = :n AND deleted_at IS NULL AND TRIM(unit) NOT IN ('', '-')
               ORDER BY id LIMIT 1",
                ['n' => $itemName]
            );
            $unit = trim((string) ($r['unit'] ?? ''));
        }
        $this->displayUnitCache[$itemName] = $unit;
        return $unit !== '' ? $unit : $fallback;
    }

    /**
     * Cari semua inventory_id yang "sama" secara logis dengan $row (item_name+unit+
     * project_id+stock_scope) -- dipakai stockDetailReport()/stockRecapReport() supaya
     * histori tetap lengkap walau baris inventory pernah dihapus & dibuat ulang.
     * Duplikat kecil dari logic inline di stockMutationReport() (sengaja tidak
     * di-refactor ke situ supaya method itu tidak disentuh sama sekali -- lihat plan).
     */
    private function matchingInventoryIds(array $row): array
    {
        $matchSql = "SELECT id FROM inventory WHERE item_name = :item_name AND unit = :unit AND stock_scope = :stock_scope AND warehouse_id = :warehouse_id"
            . ($row['project_id'] === null ? " AND project_id IS NULL" : " AND project_id = :project_id");
        // unit_raw = satuan asli di tabel inventory (unit di $row bisa sudah diganti satuan tampilan).
        $matchParams = ['item_name' => $row['item_name'], 'unit' => $row['unit_raw'] ?? $row['unit'], 'stock_scope' => $row['stock_scope'], 'warehouse_id' => $row['warehouse_id']];
        if ($row['project_id'] !== null) {
            $matchParams['project_id'] = $row['project_id'];
        }
        $ids = array_column($this->db->fetchAll($matchSql, $matchParams), 'id');
        return empty($ids) ? [(int) $row['id']] : $ids;
    }

    /**
     * Resolusi "No Bukti" satu baris stock_transactions ke label yang dipahami user:
     * goods_receipt/stock_opname pakai nomor dokumen asli, stock_out/adjustment lain
     * pakai label singkat (stock_out tidak punya kolom nomor dokumen sendiri).
     */
    private function resolveNoBukti(array $t): string
    {
        if (($t['reference_type'] ?? '') === 'goods_receipt' && !empty($t['gr_number'])) {
            return $t['gr_number'];
        }
        // Stok masuk hasil Validasi Barang Datang -> nomor LPB penerimaannya (bukan "-").
        if (($t['reference_type'] ?? '') === 'goods_receipt_validation'
            && ($t['transaction_type'] ?? '') === 'in' && !empty($t['gr_number'])) {
            return $t['gr_number'];
        }
        if (($t['reference_type'] ?? '') === 'stock_opname' && !empty($t['opname_number'])) {
            return $t['opname_number'];
        }
        if (($t['reference_type'] ?? '') === 'kas' && !empty($t['kas_no_bukti'])) {
            return $t['kas_no_bukti'];
        }
        if (($t['reference_type'] ?? '') === 'stock_transfer_in') {
            return 'Mutasi Masuk';
        }
        if (($t['transaction_type'] ?? '') === 'out') {
            return 'BK';
        }
        if (($t['transaction_type'] ?? '') === 'adjustment') {
            return 'BM';
        }
        return '-';
    }

    /**
     * Harga satuan BELI satu transaksi MASUK, ditarik dari dokumen sumbernya
     * (Laporan Stok Barang "Dengan Harga" -- hanya baris beli yang punya harga;
     * Keluar/Opname/penyesuaian tidak dinilai). NULL kalau sumber tidak punya
     * harga (mis. adjustment, stock_out, atau item tak ketemu di dokumen).
     *
     *   goods_receipt / goods_receipt_validation -> harga item PO / Pembelian Offline
     *   offline_purchase                          -> offline_purchase_items.price
     *   kas                                       -> cash_transaction_items.satuan
     */
    private function resolveInUnitPrice(array $t, string $itemName): ?float
    {
        if (($t['transaction_type'] ?? '') !== 'in') {
            return null;
        }
        $ref = (string) ($t['reference_type'] ?? '');
        $refId = (int) ($t['reference_id'] ?? 0);
        if ($refId <= 0) {
            return null;
        }

        if ($ref === 'goods_receipt' || $ref === 'goods_receipt_validation') {
            $row = $this->db->fetchOne(
                "SELECT COALESCE(poi.price, opi.price) AS price
                   FROM goods_receipt_items gri
                   LEFT JOIN purchase_order_items poi ON poi.id = gri.purchase_order_item_id
                   LEFT JOIN offline_purchase_items opi ON opi.id = gri.offline_purchase_item_id
                  WHERE gri.goods_receipt_id = :id
                    AND COALESCE(NULLIF(gri.actual_item_name, ''), poi.item_name, opi.item_name) = :name
               ORDER BY gri.id ASC LIMIT 1",
                ['id' => $refId, 'name' => $itemName]
            );
        } elseif ($ref === 'offline_purchase') {
            $row = $this->db->fetchOne(
                "SELECT price FROM offline_purchase_items
                  WHERE offline_purchase_id = :id AND item_name = :name ORDER BY id ASC LIMIT 1",
                ['id' => $refId, 'name' => $itemName]
            );
        } elseif ($ref === 'kas') {
            $row = $this->db->fetchOne(
                "SELECT cti.satuan AS price
                   FROM cash_transaction_items cti
                   LEFT JOIN items it ON it.id = cti.item_id
                  WHERE cti.cash_transaction_id = :id
                    AND COALESCE(it.item_name, cti.uraian) = :name
               ORDER BY cti.id ASC LIMIT 1",
                ['id' => $refId, 'name' => $itemName]
            );
        } else {
            return null;
        }

        return isset($row['price']) && $row['price'] !== null ? (float) $row['price'] : null;
    }

    /**
     * Total nilai & qty transaksi MASUK ber-harga untuk satu barang dalam periode --
     * dipakai kolom "Dengan Harga" di Cetak/Export REKAP (1 baris per barang).
     * Return [totalNilai, totalQtyBerharga, hargaBeliTerakhir|null].
     */
    private function pricedInTotals(array $matchingIds, string $itemName, string $dateFrom, string $dateTo): array
    {
        $idPlaceholders = implode(',', array_fill(0, count($matchingIds), '?'));
        $sql = "SELECT * FROM stock_transactions
                 WHERE inventory_id IN ({$idPlaceholders}) AND transaction_type = 'in'";
        $params = $matchingIds;
        if ($dateFrom !== '') {
            $sql .= " AND transaction_date >= ?";
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $sql .= " AND transaction_date < DATE_ADD(?, INTERVAL 1 DAY)";
            $params[] = $dateTo;
        }
        $sql .= " ORDER BY transaction_date ASC, id ASC";
        $value = 0.0;
        $qty = 0.0;
        $lastPrice = null;
        foreach ($this->db->fetchAll($sql, $params) as $t) {
            $price = $this->resolveInUnitPrice($t, $itemName);
            if ($price === null) {
                continue;
            }
            $value += (float) $t['qty'] * $price;
            $qty += (float) $t['qty'];
            $lastPrice = $price;
        }
        return [$value, $qty, $lastPrice];
    }

    /**
     * Cetak Detail: per barang, daftar transaksi mutasi + kolom "Dengan Harga".
     *
     * Angka agregat (Saldo Awal / total In / total Out / Saldo Akhir) diambil dari
     * stockMutationReport() supaya SAMA PERSIS dengan Cetak Rekap -- baris per
     * transaksi hanya untuk rincian, tidak lagi menentukan total.
     *
     * "Harga barang" = harga beli TERAKHIR yang diketahui untuk barang itu; SEMUA
     * kolom nilai (In/Out/Saldo Akhir "Dengan Harga") dihitung atas harga tunggal
     * ini, jadi In Total = In Qty x Harga selalu konsisten (termasuk baris masuk
     * hasil penyesuaian/BM yang tidak punya harga sumber sendiri).
     */
    public function stockDetailReport(array $filters = []): array
    {
        $rows = $this->stockMutationReport($filters);
        $dateFrom = $filters['date_from'] ?? '';
        $dateTo = $filters['date_to'] ?? '';
        $groups = [];

        foreach ($rows as $row) {
            $matchingIds = $this->matchingInventoryIds($row);
            $idPlaceholders = implode(',', array_fill(0, count($matchingIds), '?'));

            $sql = "SELECT st.*, gr.receipt_number AS gr_number, so.opname_number AS opname_number,
                           ct.no_bukti AS kas_no_bukti
                    FROM stock_transactions st
                    LEFT JOIN goods_receipts gr ON gr.id = st.reference_id AND st.reference_type IN ('goods_receipt', 'goods_receipt_validation')
                    LEFT JOIN stock_opname so ON so.id = st.reference_id AND st.reference_type = 'stock_opname'
                    LEFT JOIN cash_transactions ct ON ct.id = st.reference_id AND st.reference_type = 'kas'
                    WHERE st.inventory_id IN ({$idPlaceholders})";
            $params = $matchingIds;
            if ($dateFrom !== '') {
                $sql .= " AND st.transaction_date >= ?";
                $params[] = $dateFrom;
            }
            if ($dateTo !== '') {
                // Lihat catatan ROOT FIX di stockMutationReport() -- batas eksklusif
                // awal hari berikutnya supaya seluruh tanggal akhir tercakup.
                $sql .= " AND st.transaction_date < DATE_ADD(?, INTERVAL 1 DAY)";
                $params[] = $dateTo;
            }
            $sql .= " ORDER BY st.transaction_date ASC, st.id ASC";
            $transactions = $this->db->fetchAll($sql, $params);

            if (empty($transactions)) {
                continue;
            }

            // Harga barang = harga beli TERAKHIR yang diketahui (satu angka utk grup ini).
            $itemPrice = null;
            foreach ($transactions as $t) {
                if ($t['transaction_type'] === 'in') {
                    $p = $this->resolveInUnitPrice($t, $row['item_name']);
                    if ($p !== null) {
                        $itemPrice = $p;
                    }
                }
            }

            $lines = [];
            foreach ($transactions as $t) {
                $qty = (float) $t['qty'];
                $inQty  = ($t['transaction_type'] === 'in' || ($t['transaction_type'] === 'adjustment' && $qty > 0)) ? $qty : 0.0;
                $outQty = ($t['transaction_type'] === 'out' || ($t['transaction_type'] === 'adjustment' && $qty < 0)) ? abs($qty) : 0.0;
                $saldoAkhirQty = (float) $t['qty_after'];

                $lines[] = [
                    'transaction_date'  => $t['transaction_date'],
                    'no_bukti'          => $this->resolveNoBukti($t),
                    'saldo_awal'        => (float) $t['qty_before'],
                    'in_qty'            => $inQty,
                    'out_qty'           => $outQty,
                    'saldo_akhir'       => $saldoAkhirQty,
                    'line_price'        => $itemPrice,   // harga barang (sama utk semua baris grup)
                    'in_value'          => ($inQty > 0 && $itemPrice !== null) ? $inQty * $itemPrice : null,
                    'out_value'         => ($outQty > 0 && $itemPrice !== null) ? $outQty * $itemPrice : null,
                    'saldo_akhir_price' => $itemPrice,
                    'saldo_akhir_value' => $itemPrice !== null ? $saldoAkhirQty * $itemPrice : null,
                ];
            }

            // Agregat AUTHORITATIVE dari stockMutationReport (identik dgn Cetak Rekap).
            $inQtyTotal  = (float) $row['mutasi_masuk'];
            $outQtyTotal = (float) $row['mutasi_keluar'];
            $finalSaldo  = (float) $row['saldo_akhir'];

            $groups[] = [
                'item_code'         => $row['item_code'],
                'item_name'         => $row['item_name'],
                'unit'              => $row['unit'],
                'project_name'      => $row['project_name'],
                'warehouse_id'      => $row['warehouse_id'] ?? null,
                'warehouse_name'    => $row['warehouse_name'] ?? null,
                'lines'             => $lines,
                'saldo_awal'        => (float) $row['saldo_awal'],
                'in_qty_total'      => $inQtyTotal,
                'in_total_value'    => $itemPrice !== null ? $inQtyTotal * $itemPrice : null,
                'out_qty_total'     => $outQtyTotal,
                'out_total_value'   => $itemPrice !== null ? $outQtyTotal * $itemPrice : null,
                'saldo_akhir'       => $finalSaldo,
                'saldo_akhir_price' => $itemPrice,
                'saldo_akhir_value' => $itemPrice !== null ? $finalSaldo * $itemPrice : null,
            ];
        }

        $groups = $this->mergeStockDetailGroups($groups);

        // Urutan kelompok: nama barang (A-Z) -> gudang. Barang yang sama (nama+satuan+gudang)
        // SUDAH digabung jadi satu kelompok di atas, apa pun project/scope-nya.
        usort($groups, function (array $a, array $b): int {
            return strcasecmp((string) $a['item_name'], (string) $b['item_name'])
                ?: strcasecmp((string) $a['unit'], (string) $b['unit'])
                ?: strcasecmp((string) ($a['warehouse_name'] ?? ''), (string) ($b['warehouse_name'] ?? ''));
        });

        return $groups;
    }

    /**
     * Stok Tersedia (PDF + Excel): SATU baris per barang (nama + satuan + gudang), qty = jumlah
     * saldo akhir semua baris inventori barang itu (beda project/scope), sama dengan pengelompokan
     * Cetak Detail. Yang totalnya <= 0 tidak ikut. Urut KODE barang (tanpa kode di paling bawah)
     * -> nama -> satuan -> gudang.
     */
    public function stockAvailableReport(array $filters = []): array
    {
        $merged = [];
        foreach ($this->stockMutationReport($filters) as $row) {
            $key = mb_strtolower((string) $row['item_name']) . '|' . mb_strtolower((string) $row['unit']) . '|' . (string) ($row['warehouse_id'] ?? '');
            if (!isset($merged[$key])) {
                $merged[$key] = $row;
                continue;
            }
            $merged[$key]['saldo_akhir'] += (float) $row['saldo_akhir'];
            if (($merged[$key]['item_code'] ?? '') === '') {
                $merged[$key]['item_code'] = $row['item_code'];
            }
        }

        $rows = array_values(array_filter($merged, fn(array $r): bool => round((float) $r['saldo_akhir'], 4) > 0));
        usort($rows, function (array $a, array $b): int {
            $codeA = (string) ($a['item_code'] ?? '');
            $codeB = (string) ($b['item_code'] ?? '');

            return (($codeA === '') <=> ($codeB === ''))
                ?: strnatcasecmp($codeA, $codeB)
                ?: strcasecmp((string) $a['item_name'], (string) $b['item_name'])
                ?: strcasecmp((string) $a['unit'], (string) $b['unit'])
                ?: strcasecmp((string) ($a['warehouse_name'] ?? ''), (string) ($b['warehouse_name'] ?? ''));
        });

        return $rows;
    }

    /**
     * Gabungkan blok Cetak Detail yang barangnya SAMA (nama + satuan + gudang) jadi SATU kelompok.
     * Stok tersimpan per baris inventori (barang x project x scope x gudang), tapi label cetak
     * hanya "Nama [Gudang]" -- tanpa penggabungan, satu barang tampil sebagai beberapa blok
     * identik dengan saldo yang melompat.
     *
     * Dalam kelompok gabungan: transaksi diurutkan menurut tanggal (naik), Saldo Awal = jumlah
     * saldo awal tiap blok, lalu saldo per baris dihitung BERJALAN (awal + masuk - keluar) sehingga
     * rantai saldo mulus. Total In/Out/Saldo Akhir kelompok = jumlah blok anggota (tetap sama dgn
     * jumlah baris Cetak Rekap).
     */
    private function mergeStockDetailGroups(array $groups): array
    {
        $buckets = [];
        foreach ($groups as $g) {
            $key = mb_strtolower((string) $g['item_name']) . '|' . mb_strtolower((string) $g['unit']) . '|' . (string) ($g['warehouse_id'] ?? '');
            $buckets[$key][] = $g;
        }

        $sumNullable = static function (array $members, string $field): ?float {
            $sum = null;
            foreach ($members as $m) {
                if (($m[$field] ?? null) !== null) {
                    $sum = ($sum ?? 0.0) + (float) $m[$field];
                }
            }
            return $sum;
        };

        $merged = [];
        foreach ($buckets as $members) {
            if (count($members) === 1) {
                $merged[] = $members[0];
                continue;
            }

            $first = $members[0];
            $lines = [];
            foreach ($members as $mi => $m) {
                foreach ($m['lines'] as $li => $line) {
                    $lines[] = ['k' => [(string) $line['transaction_date'], $mi, $li], 'l' => $line];
                }
            }
            usort($lines, fn(array $a, array $b): int => $a['k'] <=> $b['k']);

            $run = 0.0;
            foreach ($members as $m) {
                $run += (float) $m['saldo_awal'];
            }
            $saldoAwal = $run;
            $outLines = [];
            foreach ($lines as $x) {
                $line = $x['l'];
                $line['saldo_awal']  = $run;
                $run                 = $run + (float) $line['in_qty'] - (float) $line['out_qty'];
                $line['saldo_akhir'] = $run;
                $price = $line['saldo_akhir_price'] ?? null;
                $line['saldo_akhir_value'] = $price !== null ? $run * (float) $price : null;
                $outLines[] = $line;
            }

            $saldoAkhir = 0.0;
            $inTotal = 0.0;
            $outTotal = 0.0;
            $lastPrice = null;
            $projects = [];
            foreach ($members as $m) {
                $saldoAkhir += (float) $m['saldo_akhir'];
                $inTotal    += (float) $m['in_qty_total'];
                $outTotal   += (float) $m['out_qty_total'];
                if ($m['saldo_akhir_price'] !== null) {
                    $lastPrice = (float) $m['saldo_akhir_price'];
                }
                $pn = trim((string) ($m['project_name'] ?? ''));
                if ($pn !== '' && !in_array($pn, $projects, true)) {
                    $projects[] = $pn;
                }
            }
            $akhirValue = $sumNullable($members, 'saldo_akhir_value');
            $akhirPrice = ($akhirValue !== null && abs($saldoAkhir) > 0.0000001)
                ? $akhirValue / $saldoAkhir
                : $lastPrice;

            $code = $first['item_code'];
            foreach ($members as $m) {
                if (($m['item_code'] ?? '') !== '') {
                    $code = $m['item_code'];
                    break;
                }
            }

            $merged[] = [
                'item_code'         => $code,
                'item_name'         => $first['item_name'],
                'unit'              => $first['unit'],
                'project_name'      => implode(', ', $projects),
                'warehouse_id'      => $first['warehouse_id'] ?? null,
                'warehouse_name'    => $first['warehouse_name'] ?? null,
                'lines'             => $outLines,
                'saldo_awal'        => $saldoAwal,
                'in_qty_total'      => $inTotal,
                'in_total_value'    => $sumNullable($members, 'in_total_value'),
                'out_qty_total'     => $outTotal,
                'out_total_value'   => $sumNullable($members, 'out_total_value'),
                'saldo_akhir'       => $saldoAkhir,
                'saldo_akhir_price' => $akhirPrice,
                'saldo_akhir_value' => $akhirValue,
            ];
        }
        return $merged;
    }

    /**
     * Cetak Rekap: 1 baris per barang. Kolom qty dari stockMutationReport();
     * semua kolom "Dengan Harga" (In/Out/Saldo Akhir) dinilai atas HARGA BELI
     * TERAKHIR -- angka yang SAMA dipakai Cetak Detail, jadi Total kedua laporan
     * selalu cocok. In Total = total masuk x harga (bukan cuma bagian yang
     * punya harga sumber).
     */
    public function stockRecapReport(array $filters = []): array
    {
        $rows = $this->stockMutationReport($filters);
        $dateFrom = trim($filters['date_from'] ?? '');
        $dateTo   = trim($filters['date_to'] ?? '');

        foreach ($rows as &$r) {
            [, , $lastPrice] = $this->pricedInTotals(
                $this->matchingInventoryIds($r), $r['item_name'], $dateFrom, $dateTo
            );
            $r['in_unit_price']     = $lastPrice;
            $r['in_value']          = $lastPrice !== null ? (float) $r['mutasi_masuk'] * $lastPrice : null;
            $r['out_value']         = $lastPrice !== null ? (float) $r['mutasi_keluar'] * $lastPrice : null;
            $r['saldo_akhir_price'] = $lastPrice;
            $r['saldo_akhir_value'] = $lastPrice !== null ? (float) $r['saldo_akhir'] * $lastPrice : null;
        }
        unset($r);
        return $rows;
    }

    /**
     * Sesuaikan stok sistem supaya sama dengan hasil hitung fisik (stock opname).
     * Selisihnya (positif atau negatif) dicatat sebagai transaksi 'adjustment'.
     */
    public function adjustToActual(
        int $inventoryId,
        float $qtyActual,
        string $referenceType,
        int $referenceId,
        ?int $userId,
        string $notes = 'Penyesuaian stok opname'
    ): void {
        $existing = $this->find($inventoryId);
        if (!$existing) {
            return;
        }

        $qtyBefore = (float) $existing['qty_available'];
        $diff = $qtyActual - $qtyBefore;
        if ($diff == 0) {
            return;
        }

        $this->updateById($inventoryId, ['qty_available' => $qtyActual]);

        // Notifikasi push "Stok Minimum" (best-effort) -- opname bisa juga
        // menurunkan stok (hasil hitung fisik lebih sedikit dari sistem).
        checkAndNotifyStockMinimum($existing['item_name'], $existing['unit'], $qtyBefore, $qtyActual);

        $stockTransaction = new StockTransaction();
        $stockTransaction->log(
            $inventoryId,
            'adjustment',
            $referenceType,
            $referenceId,
            $diff,
            $qtyBefore,
            $qtyActual,
            date('Y-m-d H:i:s'),
            $userId,
            $notes
        );
    }
}
