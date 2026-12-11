<?php
require_once ROOT_PATH . '/core/Database.php';
require_once ROOT_PATH . '/app/models/SystemSetting.php';
require_once ROOT_PATH . '/app/models/Item.php';
require_once ROOT_PATH . '/app/models/CashTransaction.php';
require_once ROOT_PATH . '/app/models/StockOut.php';
require_once ROOT_PATH . '/app/models/Information.php';

/**
 * DashboardStat
 * Bukan model CRUD biasa -- khusus kumpulan query agregat untuk kartu dashboard.
 * Query dibuat defensif (pakai IFNULL/COALESCE) karena di Phase 3 tabel
 * transaksional (purchase_orders, dll) sudah ada strukturnya dari Phase 2
 * tapi datanya masih kosong sampai modul terkait dibangun di phase berikutnya.
 */
class DashboardStat
{
    private Database $db;

    public function __construct()
    {
        $this->db = new Database();
    }

    public function totalPO(): int
    {
        return (int) ($this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM purchase_orders WHERE deleted_at IS NULL"
        )['total'] ?? 0);
    }

    public function barangMenungguDatang(): int
    {
        return (int) ($this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM purchase_orders
             WHERE status IN ('approved','partial_received') AND po_category = 'BARANG' AND deleted_at IS NULL"
        )['total'] ?? 0);
    }

    public function barangDiterimaHariIni(): int
    {
        return (int) ($this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM goods_receipts
             WHERE receipt_date = CURDATE() AND deleted_at IS NULL"
        )['total'] ?? 0);
    }

    public function barangKeluarHariIni(): int
    {
        return (int) ($this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM stock_out
             WHERE out_date = CURDATE() AND deleted_at IS NULL"
        )['total'] ?? 0);
    }

    /**
     * Dipakai sebagai pembanding trend "Barang Diterima Hari Ini" vs kemarin.
     */
    public function barangDiterimaKemarin(): int
    {
        return (int) ($this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM goods_receipts
             WHERE receipt_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY) AND deleted_at IS NULL"
        )['total'] ?? 0);
    }

    /**
     * Dipakai sebagai pembanding trend "Barang Keluar Hari Ini" vs kemarin.
     */
    public function barangKeluarKemarin(): int
    {
        return (int) ($this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM stock_out
             WHERE out_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY) AND deleted_at IS NULL"
        )['total'] ?? 0);
    }

    /**
     * Stok tersedia DIPECAH per satuan (bukan 1 angka gabungan) -- SUM lintas
     * satuan berbeda (m + Roll + Pcs + Set, dst) tidak punya arti kuantitas
     * yang valid, jadi kartu KPI "Stok Tersedia" di dashboard butuh breakdown
     * per unit, bukan total tunggal. Urut dari yang paling banyak.
     */
    public function stokTersediaPerSatuan(): array
    {
        return $this->db->fetchAll(
            "SELECT unit, COALESCE(SUM(qty_available),0) AS total
             FROM inventory WHERE deleted_at IS NULL
             GROUP BY unit ORDER BY total DESC"
        );
    }

    /**
     * Invoice Keluar (sales_invoices, satu-satunya alur invoice yang masih aktif
     * dipakai -- modul Invoice AP lama sudah 0 data) TIDAK punya kolom status
     * pending/valid sama sekali. Proxy terdekat untuk "belum tertagih": belum
     * pernah muncul di Tanda Terima manapun (collection_receipt_items), dan
     * Tanda Terima-nya sendiri belum dibatalkan (soft-deleted). Definisi yang
     * SAMA PERSIS dipakai lagi di SalesInvoice::TERTAGIH_EXISTS (kolom
     * is_tertagih + filter billing_status di list Invoice Keluar) supaya kartu
     * dashboard ini & badge "Status Tagih" di layar selalu konsisten.
     */
    public function invoiceBelumTertagih(): int
    {
        return (int) ($this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM sales_invoices si
             WHERE si.deleted_at IS NULL AND si.status = 'final'
             AND NOT EXISTS (
                 SELECT 1 FROM collection_receipt_items cri
                 JOIN collection_receipts cr ON cr.id = cri.collection_receipt_id AND cr.deleted_at IS NULL
                 WHERE cri.sales_invoice_id = si.id
             )"
        )['total'] ?? 0);
    }

    public function pembelianOffline(): int
    {
        return (int) ($this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM offline_purchases WHERE deleted_at IS NULL"
        )['total'] ?? 0);
    }

    /**
     * Jumlah item penerimaan barang yang selisih (kurang/lebih/barang_lain) & belum divalidasi.
     * Dipakai sebagai badge notifikasi di dashboard & sidebar (Phase 7).
     */
    public function barangSelisihBelumValidasi(): int
    {
        return (int) ($this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM goods_receipt_items gri
             JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id AND gr.deleted_at IS NULL
             WHERE gri.comparison_status != 'sesuai' AND gri.validated_at IS NULL"
        )['total'] ?? 0);
    }

    /**
     * Jumlah item penerimaan barang yang SESUAI pesanan tapi TETAP menunggu
     * validasi (validasi tetap wajib sebelum stok dikreditkan -- lihat
     * ValidationController -- bukan cuma untuk kasus selisih). Sengaja
     * DIPISAH dari barangSelisihBelumValidasi() (comparison_status != 'sesuai')
     * supaya kartu "Selisih Barang" & "Validasi Barang" TIDAK tumpang tindih
     * menghitung item yang sama; jumlah keduanya = total baris yang
     * validated_at IS NULL.
     */
    public function barangSesuaiBelumDivalidasi(): int
    {
        return (int) ($this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM goods_receipt_items gri
             JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id AND gr.deleted_at IS NULL
             WHERE gri.comparison_status = 'sesuai' AND gri.validated_at IS NULL"
        )['total'] ?? 0);
    }

    /**
     * Jumlah PO yang masih menunggu approval -- dipakai untuk banner notifikasi
     * "PO Belum Diproses" di dashboard (bisa dimatikan lewat Pengaturan Notifikasi).
     */
    public function poBelumDiproses(): int
    {
        return (int) ($this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM purchase_orders
             WHERE status = 'waiting_approval' AND deleted_at IS NULL"
        )['total'] ?? 0);
    }

    /**
     * SATU sumber peringatan untuk lonceng topbar DAN kartu "Peringatan &
     * Informasi Penting" di dashboard -- keduanya memanggil method ini supaya
     * isinya selalu identik.
     *
     * Tiap peringatan hanya muncul kalau SEMUA syarat ini terpenuhi:
     *   1. Toggle-nya aktif di Pengaturan > Notifikasi (notify_*).
     *   2. User boleh membuka halaman tujuannya -> can(module,'view')
     *      (matrix permission DB/file + override per-user), BUKAN daftar role
     *      hardcode. Jadi kalau akses user dicabut/ditambah lewat Hak Akses,
     *      lonceng & dashboard ikut menyesuaikan, dan link tidak pernah 403.
     *   3. Angkanya > 0.
     *
     * 'cta' = label tombol di kartu dashboard; lonceng mengabaikannya.
     */
    public function activeAlerts(): array
    {
        $settingModel = new SystemSetting();
        $items = [];

        // Warning Pusat Informasi (Maintenance/Pengumuman) -- SATU-SATUNYA sumber
        // adalah tabel `information` (Information::activeWarnings()), TIDAK ada
        // data hardcode. Ditaruh paling atas karena sifatnya pengumuman/gangguan
        // sistem yang perlu diketahui duluan. Sudah difilter status aktif, sudah
        // waktunya publish, & belum expired lewat query model -- lihat
        // Information::activeWarnings(). Dibatasi 5 terbaru (Maintenance dulu,
        // baru Pengumuman) supaya kartu peringatan tidak membengkak; sisanya tetap
        // bisa dilihat lengkap di Pusat Informasi.
        if (can('information', 'view')) {
            foreach ((new Information())->activeWarnings(5) as $info) {
                $isMaintenance = $info['category'] === 'maintenance';
                $items[] = [
                    'icon'    => $isMaintenance ? 'bi-tools' : 'bi-megaphone-fill',
                    'variant' => $isMaintenance ? 'warning' : 'info',
                    'title'   => ($isMaintenance ? 'Maintenance: ' : 'Pengumuman: ') . $info['title'],
                    'desc'    => Information::excerpt($info['content']),
                    'url'     => route('information', 'detail', ['id' => (int) $info['id']]),
                    'cta'     => 'Lihat Detail',
                ];
            }
        }

        // Kendaraan -- pengingat PAJAK H-5 / Terlambat (VehicleTax). Hanya untuk akun yang boleh melihat modul Kendaraan.
        // Pemeriksaan terjadwal utamanya lewat cron (bin/kendaraan_cek_pajak.php); maybeRunThrottled() = fallback ringan
        // (paling sering sekali per beberapa jam). Dibungkus try/catch: gangguan modul ini tidak boleh merusak lonceng/dashboard.
        if (can('kendaraan_aktivitas', 'view') || can('kendaraan', 'view')) {
            try {
                require_once ROOT_PATH . '/app/models/VehicleTax.php';
                require_once ROOT_PATH . '/app/models/Vehicle.php';
                VehicleTax::maybeRunThrottled();
                $canOpenVehicle = can('kendaraan', 'view');
                foreach ((new VehicleTax())->activeForDisplay() as $n) {
                    $label = (Vehicle::modelLabel($n) ?: $n['vehicle_type']) . ' (' . $n['plate_number'] . ')';
                    $items[] = [
                        'icon'    => 'bi-car-front-fill',
                        'variant' => $n['late'] ? 'danger' : 'warning',
                        'title'   => $n['late'] ? 'Pajak Kendaraan Terlambat' : 'Pajak Kendaraan Segera Jatuh Tempo',
                        'desc'    => $label . ' jatuh tempo ' . formatTanggal($n['due_date']) . ' - ' . VehicleTax::daysLabel((int) $n['days_left']) . '.',
                        'url'     => $canOpenVehicle
                            ? route('kendaraan', 'detail', ['id' => (int) $n['vehicle_id']])
                            : route('kendaraan_aktivitas', 'index', ['category' => 'perpanjangan']),
                        'cta'     => 'Lihat Kendaraan',
                    ];
                }
            } catch (Throwable $e) {
                error_log('Pengingat pajak kendaraan gagal: ' . $e->getMessage());
            }
        }

        // Request Budget -- tindakan yang menunggu user ini (dibatasi izin + cakupan lihat).
        if (can('request_budget', 'view')) {
            require_once ROOT_PATH . '/app/models/RequestBudget.php';
            $rbModel = new RequestBudget();
            $rbScope = $rbModel->scopeForCurrentUser();
            // Approval: hanya request yang SLOT approval milik user ini masih menunggu.
            if (can('request_budget', 'approve')) {
                $count = $rbModel->countAwaitingMyApproval($rbScope);
                if ($count > 0) {
                    $items[] = [
                        'icon' => 'bi-wallet2', 'variant' => 'info', 'title' => 'Request Budget Menunggu Approval',
                        'desc' => "{$count} Request Budget menunggu approval Anda.",
                        'url' => route('request_budget', 'index', ['status' => RequestBudget::PENDING_APPROVAL]),
                        'cta' => 'Tinjau',
                    ];
                }
            }
            // Proses Purchase (Andy/Super Admin): seluruh approval selesai, menunggu dilengkapi / diajukan.
            if (can('request_budget', 'purchase_process')) {
                $count = $rbModel->countByStatus(RequestBudget::APPROVED, $rbScope) + $rbModel->countByStatus(RequestBudget::PURCHASE_COMPLETED, $rbScope);
                if ($count > 0) {
                    $items[] = [
                        'icon' => 'bi-wallet2', 'variant' => 'info', 'title' => 'Request Budget Menunggu Proses Purchase',
                        'desc' => "{$count} Request Budget siap dilengkapi PO/Invoice dan diajukan ke Purwati/Nissa.",
                        'url' => route('request_budget', 'index', ['status' => RequestBudget::APPROVED]),
                        'cta' => 'Proses',
                    ];
                }
            }
        }
        // Request PO -- menunggu approval user ini (hanya pemegang izin approve: Andy / Super Admin).
        if (can('request_po', 'view') && can('request_po', 'approve')) {
            require_once ROOT_PATH . '/app/models/RequestPo.php';
            $count = (new RequestPo())->countAwaitingMyApproval();
            if ($count > 0) {
                $items[] = [
                    'icon' => 'bi-file-earmark-text', 'variant' => 'info', 'title' => 'Request PO Menunggu Approval',
                    'desc' => "{$count} Request PO menunggu approval Anda.",
                    'url' => route('request_po', 'index', ['status' => RequestPo::PENDING_APPROVAL]),
                    'cta' => 'Tinjau',
                ];
            }
        }
        if ($settingModel->getBool('notify_selisih_barang', true) && can('validation', 'view')) {
            $count = $this->barangSelisihBelumValidasi();
            if ($count > 0) {
                $items[] = [
                    'icon' => 'bi-exclamation-triangle-fill', 'variant' => 'warning',
                    'title' => 'Selisih Barang',
                    'desc' => "{$count} item penerimaan barang dengan selisih belum divalidasi.",
                    // Buka LANGSUNG ke daftar yang sudah difilter "belum divalidasi &
                    // ada selisih" -> jumlah di list == angka notifikasi ini.
                    'url' => route('validation', 'index', ['validated' => 'selisih']),
                    'cta' => 'Validasi Sekarang',
                ];
            }
        }

        // "Validasi Barang" -- item yang SESUAI pesanan tapi tetap menunggu
        // validasi (beda dari "Selisih Barang" di atas yang cuma menghitung
        // kasus bermasalah). Digerbang can('validation','validate') -- BUKAN
        // 'view' -- supaya hanya muncul untuk yang benar-benar berwenang
        // menindaklanjuti (pola sama seperti push "Selisih Barang Ditemukan"
        // di GoodsReceiptController, lihat catatan di push_helper.php).
        if ($settingModel->getBool('notify_validasi_barang', true) && can('validation', 'validate')) {
            $count = $this->barangSesuaiBelumDivalidasi();
            if ($count > 0) {
                $items[] = [
                    'icon' => 'bi-check2-square', 'variant' => 'info',
                    'title' => 'Validasi Barang',
                    'desc' => "{$count} item penerimaan barang (sesuai pesanan) menunggu validasi Anda.",
                    'url' => route('validation', 'index', ['validated' => 'no']),
                    'cta' => 'Validasi Sekarang',
                ];
            }
        }

        if ($settingModel->getBool('notify_stock_out_validation', true) && can('stock_out_validation', 'validate')) {
            $count = (new StockOut())->countPendingValidation();
            if ($count > 0) {
                $items[] = [
                    'icon' => 'bi-patch-check-fill', 'variant' => 'warning',
                    'title' => 'Validasi Pengeluaran Barang',
                    'desc' => "{$count} pengeluaran barang menunggu validasi Anda.",
                    'url' => route('stock_out_validation'),
                    'cta' => 'Validasi Sekarang',
                ];
            }
        }

        if ($settingModel->getBool('notify_cash_validation', true) && can('cash_validation', 'view')) {
            $divisions = kasValidatableDivisions(currentUserRole());
            $count = (new CashTransaction())->countPendingValidation($divisions);
            if ($count > 0) {
                $items[] = [
                    'icon' => 'bi-cash-stack', 'variant' => 'warning',
                    'title' => 'Validasi Kas',
                    'desc' => "{$count} transaksi Kas menunggu validasi Anda.",
                    'url' => route('cash_validation'),
                    'cta' => 'Validasi Kas',
                ];
            }
        }

        if ($settingModel->getBool('notify_invoice_pending', true) && can('sales_invoice', 'view')) {
            $count = $this->invoiceBelumTertagih();
            if ($count > 0) {
                $items[] = [
                    'icon' => 'bi-receipt', 'variant' => 'info',
                    'title' => 'Invoice Belum Tertagih',
                    'desc' => "{$count} Invoice Keluar belum ada Tanda Terima.",
                    'url' => route('sales_invoice', 'index', ['billing_status' => 'belum_tertagih']),
                    'cta' => 'Lihat Invoice',
                ];
            }
        }

        if ($settingModel->getBool('notify_stok_minimum', true) && can('inventory', 'view')) {
            $count = (new Item())->belowMinStockCount();
            if ($count > 0) {
                $items[] = [
                    'icon' => 'bi-exclamation-octagon-fill', 'variant' => 'danger',
                    'title' => 'Stok Minimum',
                    'desc' => "{$count} barang dengan stok di bawah batas minimum.",
                    'url' => route('inventory', 'index', ['stock_filter' => 'low']),
                    'cta' => 'Lihat Stok Barang',
                ];
            }
        }

        if ($settingModel->getBool('notify_po_belum_diproses', true) && can('purchase_order', 'view')) {
            $count = $this->poBelumDiproses();
            if ($count > 0) {
                $items[] = [
                    'icon' => 'bi-hourglass-split', 'variant' => 'info',
                    'title' => 'PO Belum Diproses',
                    'desc' => "{$count} Purchase Order masih menunggu approval.",
                    'url' => route('purchase_order', 'index', ['status' => 'waiting_approval']),
                    'cta' => 'Lihat PO',
                ];
            }
        }

        return $items;
    }

    /** @deprecated pakai activeAlerts() -- alias dipertahankan utk pemanggil lama. */
    public function topbarSummary(): array
    {
        return $this->activeAlerts();
    }

    /**
     * Data grafik "Aktivitas Stok" (PO / Barang Diterima / Barang Keluar) untuk Chart.js.
     * period: '7d' | '30d' | 'month' (bulan ini) | 'year' (tahun ini, dikelompokkan per bulan).
     * Query dibuat dengan generate_series manual (loop PHP) supaya hari/bulan tanpa data
     * tetap tampil sebagai 0 di grafik, bukan hilang dari sumbu X.
     */
    public function chartData(string $period): array
    {
        if ($period === 'year') {
            return $this->chartDataByMonth();
        }

        $days = $period === '30d' ? 30 : ($period === 'month' ? (int) date('j') - 1 : 6);
        $start = $period === 'month'
            ? date('Y-m-01')
            : date('Y-m-d', strtotime("-{$days} days"));

        $poRows = $this->db->fetchAll(
            "SELECT DATE(created_at) AS d, COUNT(*) AS total FROM purchase_orders
             WHERE deleted_at IS NULL AND created_at >= :start GROUP BY DATE(created_at)",
            ['start' => $start . ' 00:00:00']
        );
        $receiptRows = $this->db->fetchAll(
            "SELECT receipt_date AS d, COUNT(*) AS total FROM goods_receipts
             WHERE deleted_at IS NULL AND receipt_date >= :start GROUP BY receipt_date",
            ['start' => $start]
        );
        $outRows = $this->db->fetchAll(
            "SELECT out_date AS d, COUNT(*) AS total FROM stock_out
             WHERE deleted_at IS NULL AND out_date >= :start GROUP BY out_date",
            ['start' => $start]
        );

        $poByDate = array_column($poRows, 'total', 'd');
        $receiptByDate = array_column($receiptRows, 'total', 'd');
        $outByDate = array_column($outRows, 'total', 'd');

        $labels = [];
        $po = [];
        $diterima = [];
        $keluar = [];

        $cursor = strtotime($start);
        $today = strtotime(date('Y-m-d'));
        while ($cursor <= $today) {
            $key = date('Y-m-d', $cursor);
            $labels[] = date('d/m', $cursor);
            $po[] = (int) ($poByDate[$key] ?? 0);
            $diterima[] = (int) ($receiptByDate[$key] ?? 0);
            $keluar[] = (int) ($outByDate[$key] ?? 0);
            $cursor = strtotime('+1 day', $cursor);
        }

        return ['labels' => $labels, 'po' => $po, 'diterima' => $diterima, 'keluar' => $keluar];
    }

    /**
     * Grafik dikelompokkan per bulan untuk filter "Tahun Ini".
     */
    private function chartDataByMonth(): array
    {
        $start = date('Y-01-01');

        $poRows = $this->db->fetchAll(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, COUNT(*) AS total FROM purchase_orders
             WHERE deleted_at IS NULL AND created_at >= :start GROUP BY m",
            ['start' => $start . ' 00:00:00']
        );
        $receiptRows = $this->db->fetchAll(
            "SELECT DATE_FORMAT(receipt_date, '%Y-%m') AS m, COUNT(*) AS total FROM goods_receipts
             WHERE deleted_at IS NULL AND receipt_date >= :start GROUP BY m",
            ['start' => $start]
        );
        $outRows = $this->db->fetchAll(
            "SELECT DATE_FORMAT(out_date, '%Y-%m') AS m, COUNT(*) AS total FROM stock_out
             WHERE deleted_at IS NULL AND out_date >= :start GROUP BY m",
            ['start' => $start]
        );

        $poByMonth = array_column($poRows, 'total', 'm');
        $receiptByMonth = array_column($receiptRows, 'total', 'm');
        $outByMonth = array_column($outRows, 'total', 'm');

        $bulanIndo = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $labels = [];
        $po = [];
        $diterima = [];
        $keluar = [];

        $currentMonth = (int) date('n');
        for ($m = 1; $m <= $currentMonth; $m++) {
            $key = date('Y') . '-' . str_pad((string) $m, 2, '0', STR_PAD_LEFT);
            $labels[] = $bulanIndo[$m - 1];
            $po[] = (int) ($poByMonth[$key] ?? 0);
            $diterima[] = (int) ($receiptByMonth[$key] ?? 0);
            $keluar[] = (int) ($outByMonth[$key] ?? 0);
        }

        return ['labels' => $labels, 'po' => $po, 'diterima' => $diterima, 'keluar' => $keluar];
    }

    public function getAllStats(): array
    {
        return [
            'total_po'               => $this->totalPO(),
            'menunggu_datang'        => $this->barangMenungguDatang(),
            'diterima_hari_ini'      => $this->barangDiterimaHariIni(),
            'keluar_hari_ini'        => $this->barangKeluarHariIni(),
            'stok_tersedia_per_satuan' => $this->stokTersediaPerSatuan(),
            'invoice_pending'        => $this->invoiceBelumTertagih(),
            'pembelian_offline'      => $this->pembelianOffline(),
            'selisih_belum_validasi' => $this->barangSelisihBelumValidasi(),
        ];
    }
}
