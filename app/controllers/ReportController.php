<?php
require_once ROOT_PATH . '/core/Controller.php';
require_once ROOT_PATH . '/core/Middleware.php';
require_once ROOT_PATH . '/app/models/PurchaseOrder.php';
require_once ROOT_PATH . '/app/models/Payment.php';
require_once ROOT_PATH . '/app/models/GoodsReceipt.php';
require_once ROOT_PATH . '/app/models/StockOut.php';
require_once ROOT_PATH . '/app/models/Inventory.php';
require_once ROOT_PATH . '/app/models/StockOpname.php';
require_once ROOT_PATH . '/app/models/SalesInvoice.php';
require_once ROOT_PATH . '/app/models/OfflinePurchase.php';
require_once ROOT_PATH . '/app/models/ActivityLog.php';
require_once ROOT_PATH . '/app/models/Project.php';
require_once ROOT_PATH . '/app/models/Warehouse.php';
require_once ROOT_PATH . '/app/models/User.php';
require_once ROOT_PATH . '/app/models/SystemSetting.php';

/**
 * ReportController
 * Satu action per jenis laporan (Phase 12). Semua query REUSE method listWithRelations/
 * listWithFilters yang sudah ada di masing-masing model -- controller ini hanya menambah
 * filter tanggal seragam + memetakan hasilnya ke definisi kolom untuk view/CSV/PDF yang sama.
 */
class ReportController extends Controller
{
    public function __construct()
    {
        Middleware::requirePermission('report', 'view');
        $this->guardReportScope();
        $this->logReportOutput();
    }

    /**
     * Catat Export/Cetak laporan ke Riwayat Aktivitas (jejak audit: siapa menarik
     * data apa). Dipanggil setelah izin & scope laporan lolos, jadi permintaan
     * yang ditolak tidak tercatat di sini (sudah tercatat sebagai access_denied).
     */
    private function logReportOutput(): void
    {
        $action = (string) ($_GET['action'] ?? '');
        if (!preg_match('/^(export|print)/', $action)) {
            return;
        }
        $kind = strpos($action, 'export') === 0 ? 'export' : 'print';
        $type = $this->reportTypeForRequest();
        (new ActivityLog())->log(
            currentUserId(),
            'report',
            $kind,
            ($kind === 'export' ? 'Export' : 'Cetak') . ' laporan ' . ($type !== '' ? $type : 'umum') . " ({$action})"
        );
    }

    /**
     * Setiap jenis laporan mewakili sebuah "halaman"/modul. Laporan hanya boleh
     * DIBUKA kalau user boleh view modul terkait -- ditegakkan server-side, bukan
     * sekadar disembunyikan di menu.
     *   - Role project (PIC/PM & sejenisnya): tetap HANYA Laporan Kartu Stok
     *     (Revisi 9).
     *   - Super Admin / Purchase / Accounting: dibatasi per-laporan sesuai
     *     can('<modul>', 'view'). Riwayat Aktivitas: Super Admin & Accounting saja.
     */
    private function guardReportScope(): void
    {
        $action = $_GET['action'] ?? 'index';
        if ($action === 'index') {
            return;
        }

        $role = currentUserRole();
        $type = $this->reportTypeForRequest();

        // --- Role project: hanya Kartu Stok (Stok Barang) ---
        if (!in_array($role, [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_DIREKTUR], true)) {
            $stockOnly = [
                'inventory',
                'printStockDetail', 'printStockRecap', 'printStockAvailable', 'exportStockAvailable',
                'exportStockDetail', 'exportStockRecap',
            ];
            if (in_array($action, $stockOnly, true)) {
                return;
            }
            if (in_array($action, ['exportExcel', 'exportPdf'], true) && ($_GET['type'] ?? '') === 'inventory') {
                return;
            }
            denyAccess('Laporan di luar cakupan role (hanya Laporan Kartu Stok yang diizinkan)');
        }

        // --- Super Admin / Purchase / Accounting: gate per laporan ---
        if ($type === 'activityLog') {
            if (!in_array($role, [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING, ROLE_DIREKTUR], true)) {
                denyAccess('Laporan Riwayat Aktivitas hanya untuk Super Admin & Accounting.');
            }
            return;
        }
        // "Laporan Stok Barang" boleh dibuka lewat izin khusus report.stock_report
        // (mis. tim Purchase) TANPA akses penuh modul Stok & Opname. Hanya berlaku
        // untuk type 'inventory' -- Laporan Stok Opname ('stockOpname') tetap butuh
        // inventory.view. Output Cetak/Export tetap dipaksa tanpa harga di
        // stockFilters() untuk role tanpa report.stock_price.
        if ($type === 'inventory' && can('report', 'stock_report')) {
            return;
        }
        $needs = self::REPORT_MODULE_PERMS[$type] ?? null;
        if ($needs !== null && !can($needs, 'view')) {
            denyAccess('Anda tidak punya akses ke laporan ini.');
        }
    }

    /**
     * Jenis laporan yang sedang diminta -- dinormalkan dari nama action / ?type=.
     */
    private function reportTypeForRequest(): string
    {
        $action = $_GET['action'] ?? 'index';
        $dedicated = ['po', 'payment', 'goodsReceipt', 'stockOut', 'inventory', 'stockOpname', 'invoice', 'offlinePurchase', 'activityLog'];
        if (in_array($action, $dedicated, true)) {
            return $action;
        }
        if (in_array($action, ['exportPoDetail', 'exportPoRecap', 'printPoDetail', 'printPoRecap'], true)) {
            return 'po';
        }
        if (in_array($action, ['printStockDetail', 'printStockRecap', 'printStockAvailable', 'exportStockAvailable', 'exportStockDetail', 'exportStockRecap'], true)) {
            return 'inventory';
        }
        if (in_array($action, ['exportExcel', 'exportPdf'], true)) {
            $t = trim($_GET['type'] ?? '');
            return in_array($t, $dedicated, true) ? $t : '';
        }
        return 'index';
    }

    /** Laporan -> izin modul yang mewakili "halaman"-nya. */
    private const REPORT_MODULE_PERMS = [
        'po'              => 'purchase_order',
        'payment'         => 'payment',
        'cash'            => 'cash',
        'goodsReceipt'    => 'goods_receipt',
        'stockOut'        => 'stock_out',
        'inventory'       => 'inventory',
        'stockOpname'     => 'inventory',
        'invoice'         => 'sales_invoice',
        'offlinePurchase' => 'offline_purchase',
    ];

    public function index()
    {
        $this->view('report/index', [
            'pageTitle' => 'Laporan',
            'reports'   => $this->availableReports(),
        ]);
    }

    /**
     * Kartu laporan yang boleh dilihat user -- konsisten dengan guardReportScope().
     */
    private function availableReports(): array
    {
        $all = [
            ['key' => 'po',              'label' => 'Purchase Order',                'icon' => 'bi-cart-check'],
            ['key' => 'payment',         'label' => 'Pembayaran',                    'icon' => 'bi-credit-card'],
            // Laporan Kas "milik" modul Kas (scoping per-PIC sendiri) -> tautkan ke sana.
            ['key' => 'cash',            'label' => 'Kas / Bank',                         'icon' => 'bi-cash-coin', 'url' => route('cash', 'report')],
            ['key' => 'goodsReceipt',    'label' => 'Penerimaan Barang',             'icon' => 'bi-box-seam'],
            ['key' => 'stockOut',        'label' => 'Pengeluaran Barang',            'icon' => 'bi-box-arrow-up'],
            ['key' => 'inventory',       'label' => 'Stok Barang',                   'icon' => 'bi-clipboard-data'],
            ['key' => 'stockOpname',     'label' => 'Stok Opname',                   'icon' => 'bi-clipboard-check'],
            ['key' => 'invoice',         'label' => 'Invoice Keluar',                'icon' => 'bi-cash-stack'],
            ['key' => 'offlinePurchase', 'label' => 'Pembelian Offline',             'icon' => 'bi-shop'],
            ['key' => 'activityLog',     'label' => 'Riwayat Aktivitas (Audit Log)', 'icon' => 'bi-clock-history'],
        ];

        $role = currentUserRole();

        if (!in_array($role, [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_DIREKTUR], true)) {
            // Role project: Kartu Stok (Revisi 9) + Laporan Kas / Bank untuk tim Project
            // (PIC Project & Admin Project, mis. Tio/Adil/Rizal/Gusti). Isi laporan TETAP
            // dibatasi per-PIC/project-nya sendiri oleh CashController::report() -- kartu ini
            // hanya tautan; gerbang Kas (Project + password akun) tetap berlaku. Project
            // Manager tidak ikut (tidak diminta).
            $out = array_values(array_filter($all, function ($r) use ($role) {
                if ($r['key'] === 'inventory') {
                    return true;
                }
                return $r['key'] === 'cash'
                    && in_array($role, [ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT], true)
                    && can('cash', 'view');
            }));
        } else {
            $out = array_values(array_filter($all, function ($r) use ($role) {
                if ($r['key'] === 'activityLog') {
                    return in_array($role, [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING, ROLE_DIREKTUR], true);
                }
                // Kartu "Stok Barang" muncul juga lewat izin khusus report.stock_report
                // (tim Purchase) walau tak punya inventory.view.
                if ($r['key'] === 'inventory' && can('report', 'stock_report')) {
                    return true;
                }
                $mod = self::REPORT_MODULE_PERMS[$r['key']] ?? null;
                return $mod === null ? true : can($mod, 'view');
            }));
        }

        // Laporan Request Budget: izin modul terpisah (Accounting & Super Admin saja).
        if (can('request_budget_report', 'view')) {
            $out[] = ['key' => 'requestBudget', 'label' => 'Request Budget', 'icon' => 'bi-wallet2', 'url' => route('request_budget_report')];
        }

        // Laporan Pengajuan Budget (Permintaan Otorisasi): izin modul terpisah (hanya akun yang diberi izin, mis. Purwati & Nissa).
        if (can('pengajuan_budget_report', 'view')) {
            $out[] = ['key' => 'pengajuanBudget', 'label' => 'Pengajuan Budget', 'icon' => 'bi-file-earmark-bar-graph', 'url' => route('pengajuan_budget_report')];
        }

        // Laporan Kendaraan: izin modul terpisah (kendaraan_laporan) -- rekap Data Kendaraan, Peminjaman, Servis, Perpanjangan.
        if (can('kendaraan_laporan', 'view')) {
            $out[] = ['key' => 'kendaraan', 'label' => 'Kendaraan', 'icon' => 'bi-car-front', 'url' => route('kendaraan_laporan')];
        }

        if (can('period_lock', 'view')) {
            $out[] = ['key' => 'periodLock', 'label' => 'Tutup Bulan', 'icon' => 'bi-lock', 'url' => route('period_lock')];
        }
        return $out;
    }

    public function po()
    {
        $this->renderReport('po');
    }

    public function payment()
    {
        $this->renderReport('payment');
    }

    public function goodsReceipt()
    {
        $this->renderReport('goodsReceipt');
    }

    public function stockOut()
    {
        $this->renderReport('stockOut');
    }

    public function inventory()
    {
        $this->renderReport('inventory');
    }

    public function stockOpname()
    {
        $this->renderReport('stockOpname');
    }

    public function invoice()
    {
        $this->renderReport('invoice');
    }

    public function offlinePurchase()
    {
        $this->renderReport('offlinePurchase');
    }

    public function activityLog()
    {
        $this->renderReport('activityLog');
    }

    /**
     * Bersihkan Riwayat Aktivitas (hapus PERMANEN, bukan ke Tempat Sampah) supaya
     * tabel tidak menggerus ruang hosting. KHUSUS Super Admin -- dijaga keras di
     * sini walau halaman laporannya juga terbuka untuk Accounting. Satu baris
     * ringkasan ditulis SETELAH penghapusan supaya pembersihan itu sendiri tetap
     * tercatat. Catatan: baris login gagal ikut terhapus -> hitungan kunci
     * sementara login (throttling) ikut ke-reset.
     */
    public function purgeActivityLog(): void
    {
        if (!hasRole([ROLE_SUPER_ADMIN])) {
            denyAccess('Pembersihan Riwayat Aktivitas hanya untuk Super Admin.');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('report', 'activityLog');
        }
        verifyCsrf();

        $mode = $_POST['purge_mode'] ?? '';
        $model = new ActivityLog();
        $label = '';

        if ($mode === 'older') {
            $days = (int) ($_POST['older_days'] ?? 0);
            if (!in_array($days, [30, 90, 180, 365], true)) {
                setFlash('error', 'Pilihan usia log tidak valid.');
                $this->redirect('report', 'activityLog');
            }
            $deleted = $model->purge('older', $days);
            $label = "lebih lama dari {$days} hari";
        } elseif ($mode === 'range') {
            [$from, $to] = rangeDeleteReadDates();
            if ($err = rangeDeleteValidate($from, $to)) {
                setFlash('error', $err);
                $this->redirect('report', 'activityLog');
            }
            $deleted = $model->purge('range', 0, $from, $to);
            $label = "rentang {$from} s/d {$to}";
        } elseif ($mode === 'all') {
            if (trim($_POST['confirm_text'] ?? '') !== 'HAPUS') {
                setFlash('error', 'Ketik HAPUS untuk mengonfirmasi penghapusan semua log.');
                $this->redirect('report', 'activityLog');
            }
            $deleted = $model->purge('all');
            $label = 'semua log';
        } else {
            setFlash('error', 'Mode pembersihan tidak valid.');
            $this->redirect('report', 'activityLog');
        }

        $model->log(currentUserId(), 'report', 'purge', "Pembersihan Riwayat Aktivitas ({$label}): {$deleted} baris dihapus permanen.");
        setFlash($deleted > 0 ? 'success' : 'info', $deleted > 0 ? "{$deleted} baris Riwayat Aktivitas dihapus permanen." : 'Tidak ada log yang cocok untuk dihapus.');
        $this->redirect('report', 'activityLog');
    }

    /**
     * Export Excel BERGAYA (judul/nama perusahaan/periode + header bold+border,
     * sama seperti "Laporan Rekap PO") untuk 8 laporan generik lainnya (Pembayaran,
     * Penerimaan Barang, dst) -- reuse definisi kolom/rows dari buildReport() yang
     * sama dipakai tampilan layar & Export PDF, cuma gantikan exportCsv() lama
     * (text/csv polos, tidak bisa styling) dengan streamExcelReport() (excel_helper.php).
     * Laporan PO PUNYA tombol sendiri (exportPoDetail/exportPoRecap) karena
     * layoutnya beda (per-item vs per-PO), tidak lewat sini.
     */
    public function exportExcel(): void
    {
        $type = $_GET['type'] ?? '';
        $report = $this->buildReport($type, $_GET);

        $company = (new SystemSetting())->getGroup('company');
        $companyName = $company['company_name'] ?: 'Perusahaan';
        $dateFrom = trim($_GET['date_from'] ?? '');
        $dateTo = trim($_GET['date_to'] ?? '');
        $periodText = 'Periode : '
            . ($dateFrom ? formatTanggal($dateFrom) : 'Awal')
            . ' - '
            . ($dateTo ? formatTanggal($dateTo) : 'Sekarang');

        streamExcelReport($report['title'], $companyName, $periodText, $report['columns'], $report['rows'], $type . '_' . date('Ymd_His'), $report['groupBy'] ?? null, $report['footnote'] ?? null);
    }

    /**
     * Export Excel "Laporan Rekap PO" - Detail Barang (Gambar 1 referensi):
     * satu baris per barang PO (Tanggal/Supplier/Kode Barang/Nama Barang/Qty/
     * Harga Satuan/Total/Pembuat PO), file .xlsx bergaya (bukan CSV polos).
     */
    public function exportPoDetail(): void
    {
        $filters = $this->poReportFilters($_GET);
        $rows = (new PurchaseOrder())->listItemsForReport($filters);
        $this->streamPoRecapExcel($filters, $this->poDetailColumns(), $rows, 'laporan_rekap_po_detail_barang');
    }

    /**
     * Export Excel "Laporan Rekap PO" - Rekap Pembayaran (Gambar 2 referensi):
     * satu baris per PO (Tanggal/Supplier/Nilai PO/Total dibayar/Sisa belum
     * dibayar/% blm dibayar), file .xlsx bergaya (bukan CSV polos).
     */
    public function exportPoRecap(): void
    {
        $filters = $this->poReportFilters($_GET);
        $rows = (new PurchaseOrder())->listRecapForReport($filters);
        $this->streamPoRecapExcel($filters, $this->poRecapColumns(), $rows, 'laporan_rekap_po_pembayaran');
    }

    /**
     * Versi PDF dari exportPoDetail() -- kolom & data SAMA PERSIS (poDetailColumns()
     * dipakai bareng), cuma output-nya PDF (Dompdf, landscape) bukan .xlsx.
     */
    public function printPoDetail(): void
    {
        $filters = $this->poReportFilters($_GET);
        $rows = (new PurchaseOrder())->listItemsForReport($filters);
        $this->streamPoRecapPdf($filters, $this->poDetailColumns(), $rows, 'laporan_rekap_po_detail_barang');
    }

    /**
     * Versi PDF dari exportPoRecap() -- kolom & data SAMA PERSIS (poRecapColumns()
     * dipakai bareng), cuma output-nya PDF (Dompdf, landscape) bukan .xlsx.
     */
    public function printPoRecap(): void
    {
        $filters = $this->poReportFilters($_GET);
        $rows = (new PurchaseOrder())->listRecapForReport($filters);
        $this->streamPoRecapPdf($filters, $this->poRecapColumns(), $rows, 'laporan_rekap_po_pembayaran');
    }

    public function exportPdf()
    {
        $type = $_GET['type'] ?? '';
        $report = $this->buildReport($type, $_GET);

        ob_start();
        $columns = $report['columns'];
        $rows = $report['rows'];
        $title = $report['title'];
        $groupBy = $report['groupBy'] ?? null;
        $footnote = $report['footnote'] ?? null;
        require ROOT_PATH . '/app/views/report/_pdf_table.php';
        $html = ob_get_clean();

        streamPdf($html, $type . '_' . date('Ymd_His'));
    }

    /**
     * Cetak Detail Laporan Stok Barang (Gambar 2 referensi) -- per transaksi mutasi,
     * beda dari exportPdf() generik yang dipakai 8 laporan lain.
     */
    public function printStockDetail(): void
    {
        $filters = $this->stockFilters($_GET);
        $model = new Inventory();
        $groups = $model->stockDetailReport($filters);
        $dateFrom = $filters['date_from'];
        $dateTo = $filters['date_to'];
        $showPrice = $filters['show_price'];

        // Total keseluruhan dihitung dari SEMUA barang (bukan per potongan).
        $grandTotals = ['in' => 0.0, 'out' => 0.0, 'akhir' => 0.0];
        foreach ($groups as $g) {
            $grandTotals['in']    += (float) ($g['in_total_value'] ?? 0);
            $grandTotals['out']   += (float) ($g['out_total_value'] ?? 0);
            $grandTotals['akhir'] += (float) ($g['saldo_akhir_value'] ?? 0);
        }

        // PDF ditulis langsung (FastPdfTable) -- jauh lebih cepat & hemat memori daripada Dompdf HTML.
        streamPdfBinary(fastPdfStockDetail($groups, $dateFrom, $dateTo, $showPrice, $grandTotals), 'laporan_stok_detail_' . date('Ymd_His'));
    }

    /**
     * Cetak Rekap Laporan Stok Barang (Gambar 3 referensi) -- ringkasan per barang.
     */
    public function printStockRecap(): void
    {
        $filters = $this->stockFilters($_GET);
        $model = new Inventory();
        $rows = $model->stockRecapReport($filters);
        $dateFrom = $filters['date_from'];
        $dateTo = $filters['date_to'];
        $showPrice = $filters['show_price'];

        $grandTotals = ['in' => 0.0, 'out' => 0.0, 'akhir' => 0.0];
        foreach ($rows as $r) {
            $grandTotals['in']    += (float) ($r['in_value'] ?? 0);
            $grandTotals['out']   += (float) ($r['out_value'] ?? 0);
            $grandTotals['akhir'] += (float) ($r['saldo_akhir_value'] ?? 0);
        }

        streamPdfBinary(fastPdfStockRecap($rows, $dateFrom, $dateTo, $showPrice, $grandTotals), 'laporan_stok_rekap_' . date('Ymd_His'));
    }

    /**
     * Export Excel DETAIL Laporan Stok Barang -- struktur & angka SAMA PERSIS
     * dengan printStockDetail() (Gambar 2): pakai stockFilters($_GET) &
     * Inventory::stockDetailReport() yang identik, jadi filter periode/barang/
     * "Stok != 0"/pilihan baris ikut sama (Revisi 8 #9-#13).
     */
    public function exportStockDetail(): void
    {
        $filters = $this->stockFilters($_GET);
        $groups = (new Inventory())->stockDetailReport($filters);
        [$companyName, $periodText] = $this->stockReportHeaderMeta($filters);
        streamStockDetailExcel($groups, $companyName, $periodText, 'laporan_stok_detail_' . date('Ymd_His'), $filters['show_price']);
    }

    /**
     * Export Excel REKAP Laporan Stok Barang -- struktur & angka SAMA PERSIS
     * dengan printStockRecap() (Gambar 3): pakai stockFilters($_GET) &
     * Inventory::stockRecapReport() yang identik (Revisi 8 #9-#13).
     */
    public function exportStockRecap(): void
    {
        $filters = $this->stockFilters($_GET);
        $rows = (new Inventory())->stockRecapReport($filters);
        [$companyName, $periodText] = $this->stockReportHeaderMeta($filters);
        streamStockRecapExcel($rows, $companyName, $periodText, 'laporan_stok_rekap_' . date('Ymd_His'), $filters['show_price']);
    }

    /**
     * Stok TERSEDIA = saldo akhir > 0, mengikuti filter/centang baris yang sama dengan
     * Cetak Rekap (tanpa harga). Dipakai printStockAvailable() & exportStockAvailable().
     */
    private function availableStockRows(): array
    {
        $rows = (new Inventory())->stockMutationReport($this->stockFilters($_GET));
        return array_values(array_filter($rows, fn($r) => (float) $r['saldo_akhir'] > 0));
    }

    /** Cetak PDF Stok Tersedia (template "Laporan Stok Barang - Rekap" ringkas). */
    public function printStockAvailable(): void
    {
        $rows = $this->availableStockRows();
        $companyName = (new SystemSetting())->getGroup('company')['company_name'] ?: 'Perusahaan';

        streamPdfBinary(fastPdfStockAvailable($rows, $companyName), 'laporan_stok_tersedia_' . date('Ymd_His'));
    }

    /** Export Excel Stok Tersedia -- isi sama dengan printStockAvailable(). */
    public function exportStockAvailable(): void
    {
        streamStockAvailableExcel(
            $this->availableStockRows(),
            (new SystemSetting())->getGroup('company')['company_name'] ?: 'Perusahaan',
            'laporan_stok_tersedia_' . date('Ymd_His')
        );
    }

    /**
     * Nama perusahaan + baris periode untuk header Excel Stok -- format periode
     * dibuat dari date_from/date_to yang SAMA dengan yang dipakai template PDF
     * stok (fastPdfStockDetail()/fastPdfStockRecap() di pdf_table_helper.php).
     */
    private function stockReportHeaderMeta(array $filters): array
    {
        $company = (new SystemSetting())->getGroup('company');
        $companyName = $company['company_name'] ?: 'Perusahaan';
        $periodText = 'Periode : '
            . ($filters['date_from'] !== '' ? formatTanggal($filters['date_from']) : '(seluruh riwayat)')
            . ' - '
            . ($filters['date_to'] !== '' ? formatTanggal($filters['date_to']) : 'Sekarang');
        if (!empty($filters['warehouse_id'])) {
            $wh = (new Warehouse())->find((int) $filters['warehouse_id']);
            if ($wh) {
                $periodText .= ' | Gudang: ' . $wh['warehouse_name'];
            }
        }
        return [$companyName, $periodText];
    }

    // ================= Helper privat =================

    private function stockFilters(array $get): array
    {
        return [
            'project_id'   => trim($get['project_id'] ?? ''),
            'warehouse_id' => trim($get['warehouse_id'] ?? ''),
            'keyword'      => trim($get['keyword'] ?? ''),
            'stock_filter' => trim($get['stock_filter'] ?? ''),
            'item_status'  => trim($get['item_status'] ?? ''),
            'date_from'    => trim($get['date_from'] ?? ''),
            'date_to'      => trim($get['date_to'] ?? ''),
            // Tampilkan kolom "Dengan Harga" di Cetak/Export? Hanya role ber-izin
            // (report.stock_price = Super Admin & Accounting) yang boleh; role lain
            // SELALU tanpa harga, walau param di URL diutak-atik.
            'show_price'   => (can('report', 'stock_price') && trim($get['show_price'] ?? '1') !== '0'),
            // Baris yang dicentang user di layar Laporan Stok Barang (pilih per barang)
            // -- divalidasi ulang di Inventory::listWithFilters() (cast ke int + AND
            // inv.id IN (...)), bukan sekadar dipercaya dari frontend.
            'ids'          => $this->sanitizeIds($get['ids'] ?? []),
        ];
    }

    /**
     * Nilai filter Kategori yang valid: '' (semua), 'none' (Belum Dikategorikan), atau id kategori
     * AKTIF di Master Kategori. Selain itu (id asal/sudah dihapus) diabaikan -> '' (semua).
     */
    private function normalizeCategoryFilter($raw): string
    {
        $raw = is_scalar($raw) ? trim((string) $raw) : '';
        if ($raw === 'none') {
            return 'none';
        }
        if ($raw !== '' && ctype_digit($raw) && array_key_exists((int) $raw, (new SalesInvoice())->itemCategoryOrder())) {
            return (string) (int) $raw;
        }
        return '';
    }

    private function sanitizeIds($rawIds): array
    {
        if (!is_array($rawIds)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('intval', $rawIds), fn($id) => $id > 0)));
    }

    private function renderReport(string $type): void
    {
        // $paginate = true -> laporan yang mendukung paginasi (mis. Riwayat
        // Aktivitas) hanya mengambil satu halaman untuk tampilan layar. Export
        // Excel/PDF tetap memanggil buildReport() tanpa flag ini (ambil banyak
        // data sekaligus).
        $report = $this->buildReport($type, $_GET, true);

        $this->view('report/_view', [
            'pageTitle'     => $report['title'],
            'reportKey'     => $type,
            'columns'       => $report['columns'],
            'rows'          => $report['rows'],
            'filterForm'    => $report['filterForm'],
            'filters'       => $report['filters'],
            'exportQuery'   => $report['exportQuery'],
            'groupBy'       => $report['groupBy'] ?? null,
            'footnote'      => $report['footnote'] ?? null,
            'pagination'    => $report['pagination'] ?? null,
            'baseQuery'     => $report['baseQuery'] ?? '',
            'rowNumOffset'  => $report['rowNumOffset'] ?? 0,
            'projects'      => (new Project())->activeList(),
        ]);
    }

    /**
     * Bangun definisi satu laporan: judul, kolom, baris data, dan info filter yang dipakai ulang
     * oleh tampilan layar, export CSV, dan export PDF supaya hasilnya selalu konsisten.
     *
     * $paginate hanya berpengaruh untuk jenis laporan yang mendukung paginasi
     * (saat ini: activityLog). Export Excel/PDF memanggil tanpa flag ini.
     */
    private function buildReport(string $type, array $get, bool $paginate = false): array
    {
        $projectModel = new Project();
        $dateFrom = trim($get['date_from'] ?? '');
        $dateTo = trim($get['date_to'] ?? '');
        $projectId = trim($get['project_id'] ?? '');
        $keyword = trim($get['keyword'] ?? '');
        $status = trim($get['status'] ?? '');

        // Laporan Pembelian Offline (layar + Export Excel/PDF) hanya untuk yang
        // punya akses modul Pembelian Offline -- guardReportScope() cuma menyaring
        // per-role, Purchase/Accounting lolos di situ padahal aksesnya bisa dicabut.
        if ($type === 'offlinePurchase' && !can('offline_purchase', 'view')) {
            denyAccess('Tidak punya akses modul Pembelian Offline');
        }

        switch ($type) {
            case 'po':
                // Laporan Rekap PO: layar & Export PDF generik menampilkan versi PER ITEM
                // (satu baris = satu baris barang PO) -- sama dengan export "Detail Barang".
                // Export Excel-nya sendiri PAKAI 2 tombol khusus (exportPoDetail/exportPoRecap,
                // lihat _table.php), BUKAN exportCsv() generik, karena harus persis format
                // "Laporan Rekap PO" (judul/subjudul/periode + border) yang diminta user --
                // exportCsv() cuma dump text/csv polos, tidak bisa styling.
                // Laporan PO DETAIL: per baris item PO. Kolom + urutannya SATU sumber
                // (poDetailColumns()) dipakai bareng tampilan layar, Export Excel Detail,
                // & PDF Detail -- urutan WAJIB: No, Tanggal, No PO, Supplier, Kode Barang,
                // Nama Barang, Qty, Satuan, Harga Satuan, Total, Pembuat PO (Revisi 8 #1/#3).
                $model = new PurchaseOrder();
                $filters = ['date_from' => $dateFrom, 'date_to' => $dateTo, 'project_id' => $projectId, 'status' => $status, 'keyword' => $keyword];
                $rows = $model->listItemsForReport($filters);
                return [
                    'title' => 'Laporan PO - Detail Barang',
                    'columns' => $this->poDetailColumns(),
                    'rows' => $rows,
                    'filterForm' => ['date' => true, 'project' => true, 'status' => $model->statusLabels, 'keyword' => true],
                    'filters' => compact('dateFrom', 'dateTo', 'projectId', 'status', 'keyword'),
                    'exportQuery' => $this->buildExportQuery($get),
                ];

            case 'payment':
                $model = new Payment();
                $filters = ['date_from' => $dateFrom, 'date_to' => $dateTo, 'project_id' => $projectId, 'status' => $status, 'keyword' => $keyword];
                $rows = $model->listWithRelations($filters);
                foreach ($rows as &$r) {
                    $r['status_label'] = $model->statusLabels[$r['status']] ?? $r['status'];
                    $r['funding_source_label'] = $model->fundingSourceLabels[$r['funding_source']] ?? $r['funding_source'];
                    // Kurs hanya relevan untuk mata uang selain IDR (IDR = 1 -> null, tampil "-").
                    $r['kurs_value'] = normalizeCurrency($r['currency'] ?? 'IDR') === 'IDR' ? null : (float) ($r['kurs'] ?? 1);
                }
                unset($r);
                return [
                    'title' => 'Laporan Pembayaran',
                    'columns' => [
                        ['field' => 'payment_number', 'label' => 'No. Pembayaran'],
                        ['field' => 'po_number', 'label' => 'No. PO'],
                        ['field' => 'pembuat_po', 'label' => 'Pembuat PO'],
                        ['field' => 'project_name', 'label' => 'Project'],
                        ['field' => 'supplier_name', 'label' => 'Supplier'],
                        ['field' => 'payment_date', 'label' => 'Tanggal', 'format' => 'date'],
                        ['field' => 'type_number_label', 'label' => 'Jenis / Nomor'],
                        ['field' => 'funding_source_label', 'label' => 'Sumber Dana'],
                        ['field' => 'method_name', 'label' => 'Metode'],
                        ['field' => 'status_label', 'label' => 'Status'],
                        ['field' => 'amount', 'label' => 'Nominal', 'format' => 'rupiah', 'align' => 'end', 'sum' => true],
                        ['field' => 'kurs_value', 'label' => 'Kurs', 'format' => 'kurs', 'align' => 'end'],
                        ['field' => 'amount_idr', 'label' => 'Nominal IDR', 'format' => 'idr', 'align' => 'end', 'sum' => true],
                    ],
                    'rows' => $rows,
                    'filterForm' => ['date' => true, 'project' => true, 'status' => $model->statusLabels, 'keyword' => true],
                    'filters' => compact('dateFrom', 'dateTo', 'projectId', 'status', 'keyword'),
                    'exportQuery' => $this->buildExportQuery($get),
                ];

            case 'goodsReceipt':
                require_once ROOT_PATH . '/app/models/GoodsReceiptItem.php';
                $model = new GoodsReceiptItem();
                $filters = ['date_from' => $dateFrom, 'date_to' => $dateTo, 'project_id' => $projectId, 'keyword' => $keyword];
                $rows = $model->reportRows($filters);
                return [
                    'title' => 'Laporan Penerimaan Barang',
                    'columns' => [
                        ['field' => 'po_number', 'label' => 'No PO'],
                        ['field' => 'pembuat_po', 'label' => 'Pembuat PO'],
                        ['field' => 'supplier_name', 'label' => 'Supplier'],
                        ['field' => 'receipt_date', 'label' => 'Tgl', 'format' => 'date'],
                        ['field' => 'diterima_label', 'label' => 'Diterima'],
                        ['field' => 'item_name', 'label' => 'Nama Barang'],
                        ['field' => 'qty_received', 'label' => 'Qty', 'format' => 'number', 'align' => 'end'],
                        ['field' => 'unit', 'label' => 'Satuan'],
                    ],
                    'rows' => $rows,
                    'filterForm' => ['date' => true, 'project' => true, 'keyword' => true],
                    'filters' => compact('dateFrom', 'dateTo', 'projectId', 'keyword'),
                    'exportQuery' => $this->buildExportQuery($get),
                ];

            case 'stockOut':
                $model = new StockOut();
                $filters = ['date_from' => $dateFrom, 'date_to' => $dateTo, 'project_id' => $projectId, 'keyword' => $keyword];
                $rows = $model->listWithRelations($filters);
                return [
                    'title' => 'Laporan Pengeluaran Barang',
                    'columns' => [
                        ['field' => 'out_date', 'label' => 'Tanggal', 'format' => 'date'],
                        ['field' => 'item_name', 'label' => 'Barang'],
                        ['field' => 'project_name', 'label' => 'Project'],
                        ['field' => 'destination', 'label' => 'Tujuan'],
                        ['field' => 'pic_name', 'label' => 'PIC'],
                        ['field' => 'qty', 'label' => 'Qty', 'format' => 'number', 'align' => 'end'],
                        ['field' => 'unit', 'label' => 'Satuan'],
                    ],
                    'rows' => $rows,
                    'filterForm' => ['date' => true, 'project' => true, 'keyword' => true],
                    'filters' => compact('dateFrom', 'dateTo', 'projectId', 'keyword'),
                    'exportQuery' => $this->buildExportQuery($get),
                ];

            case 'inventory':
                $model = new Inventory();
                $stockFilter = trim($get['stock_filter'] ?? '');
                $itemStatus = trim($get['item_status'] ?? '');
                // Filter Jenis Stok -- HANYA memengaruhi tampilan layar, TIDAK ikut
                // ke Cetak/Export (stockFilters() & buildExportQuery() sengaja tidak
                // membawa 'stock_type'). Label dari sumber tunggal stockTypeLabels().
                $stockTypeLabels = stockTypeLabels();
                $stockType = isset($stockTypeLabels[trim($get['stock_type'] ?? '')]) ? trim($get['stock_type']) : '';
                // Toggle "Tampilkan/Tanpa harga" HANYA untuk role ber-izin
                // (report.stock_price). Role lain: kontrol disembunyikan & output
                // Cetak/Export dipaksa tanpa harga (lihat stockFilters()).
                $canStockPrice = can('report', 'stock_price');
                $showPrice = ($canStockPrice && trim($get['show_price'] ?? '1') !== '0') ? '1' : '0';
                $warehouseId = trim($get['warehouse_id'] ?? '');
                $filters = [
                    'project_id' => $projectId, 'keyword' => $keyword, 'stock_filter' => $stockFilter,
                    'item_status' => $itemStatus, 'date_from' => $dateFrom, 'date_to' => $dateTo,
                    'stock_type' => $stockType, 'warehouse_id' => $warehouseId,
                ];
                $rows = $model->stockMutationReport($filters);
                foreach ($rows as &$r) {
                    // Status = level ITEM (total lintas project) -- definisi sama
                    // dengan alert "Stok Minimum" Dashboard & halaman Stok Barang.
                    $tot = (float) ($r['item_total_available'] ?? $r['qty_available']);
                    $min = (float) $r['min_stock'];
                    $r['status_label'] = $tot <= 0 ? 'Habis' : ($min > 0 && $tot <= $min ? 'Minimum' : 'Aman');
                }
                unset($r);
                return [
                    'title' => 'Laporan Stok Barang',
                    'columns' => [
                        ['field' => 'last_transaction_date', 'label' => 'Tanggal', 'format' => 'date'],
                        ['field' => 'item_name', 'label' => 'Barang'],
                        ['field' => 'item_code', 'label' => 'Kode Barang'],
                        ['field' => 'project_name', 'label' => 'Project'],
                        ['field' => 'warehouse_name', 'label' => 'Gudang'],
                        ['field' => 'saldo_awal', 'label' => 'Saldo Awal', 'format' => 'number', 'align' => 'end'],
                        ['field' => 'mutasi_masuk', 'label' => 'Mutasi Masuk', 'format' => 'number', 'align' => 'end'],
                        ['field' => 'mutasi_keluar', 'label' => 'Mutasi Keluar', 'format' => 'number', 'align' => 'end'],
                        ['field' => 'saldo_akhir', 'label' => 'Saldo Akhir', 'format' => 'number', 'align' => 'end'],
                        ['field' => 'unit', 'label' => 'Satuan'],
                        ['field' => 'status_label', 'label' => 'Status'],
                    ],
                    'rows' => $rows,
                    'filterForm' => ['date' => true, 'project' => true, 'keyword' => true, 'stockStatus' => true, 'itemStatus' => true, 'stockType' => $stockTypeLabels, 'priceMode' => $canStockPrice, 'warehouse' => (new Warehouse())->activeList()],
                    'filters' => compact('dateFrom', 'dateTo', 'projectId', 'keyword', 'stockFilter', 'itemStatus', 'stockType', 'showPrice', 'warehouseId'),
                    'exportQuery' => $this->buildExportQuery($get),
                ];

            case 'stockOpname':
                // ROOT FIX (audit sinkronisasi Stok Barang <-> Stok Opname <-> Laporan):
                // laporan versi lama cuma list header stock_opname (1 baris per opname,
                // TANPA barang sama sekali) -- makanya "tidak sesuai dengan barang yang
                // sebenarnya ada". Sekarang sumbernya StockOpnameItem::reportRows(), yang
                // SELALU baca qty_system/qty_actual/difference yang TERSIMPAN di
                // stock_opname_items (snapshot asli saat opname itu dibuat), bukan
                // dihitung ulang dari inventory hari ini -- histori lama harus tetap
                // menunjukkan angka saat itu walau stok sekarang sudah berubah/barangnya
                // sudah dihapus (lihat StockOpnameItem::reportRows()).
                require_once ROOT_PATH . '/app/models/StockOpnameItem.php';
                $opnameModel = new StockOpname();
                $itemModel = new StockOpnameItem();
                $filters = ['date_from' => $dateFrom, 'date_to' => $dateTo, 'project_id' => $projectId, 'status' => $status];
                $rows = $itemModel->reportRows($filters);
                foreach ($rows as &$r) {
                    $r['status_label'] = $opnameModel->statusLabels[$r['opname_status']] ?? $r['opname_status'];
                    $r['location_label'] = $r['project_name'] ?? 'Kantor';
                    // Tandai (bukan sembunyikan/hapus) barang yang master inventory-nya
                    // sudah soft-delete SETELAH opname ini dibuat -- histori tetap utuh,
                    // cuma dikasih info supaya tidak disangka bug seperti laporan ini.
                    if (!empty($r['inventory_deleted_at'])) {
                        $r['item_name'] .= ' (barang sudah dihapus)';
                    }
                }
                return [
                    'title' => 'Laporan Stok Opname',
                    'columns' => [
                        ['field' => 'opname_number', 'label' => 'No. Opname'],
                        ['field' => 'opname_date', 'label' => 'Tanggal', 'format' => 'date'],
                        ['field' => 'item_name', 'label' => 'Barang'],
                        ['field' => 'item_code', 'label' => 'Kode Barang'],
                        ['field' => 'qty_system', 'label' => 'Stok Sistem', 'format' => 'number', 'align' => 'end'],
                        ['field' => 'qty_actual', 'label' => 'Stok Fisik', 'format' => 'number', 'align' => 'end'],
                        ['field' => 'difference', 'label' => 'Selisih', 'format' => 'number', 'align' => 'end'],
                        ['field' => 'unit', 'label' => 'Satuan'],
                        ['field' => 'status_label', 'label' => 'Status'],
                        ['field' => 'location_label', 'label' => 'Lokasi/Project'],
                    ],
                    'rows' => $rows,
                    'filterForm' => ['date' => true, 'project' => true, 'status' => $opnameModel->statusLabels],
                    'filters' => compact('dateFrom', 'dateTo', 'projectId', 'status'),
                    'exportQuery' => $this->buildExportQuery($get),
                ];

            case 'invoice':
                // Laporan Invoice Keluar (AR, HME -> client) -- lihat sales_invoices.
                // Laporan ini SEBELUMNYA melaporkan invoice AP (supplier -> HME, tabel
                // `invoices`); sekarang diganti supaya "Laporan Invoice" tidak lagi
                // duplikat/rancu dengan modul Invoice Keluar. Modul AP `invoices`
                // (sidebar "Invoice", validasi PO/pembayaran) TIDAK dihapus/diubah,
                // cuma tidak lagi punya entry laporan terpisah di sini.
                $model = new SalesInvoice();
                // Filter Jenis Invoice: '' (semua) / 'invoice' / 'proforma' (kolom document_kind).
                $documentKind = is_string($get['document_kind'] ?? null) && in_array($get['document_kind'], ['invoice', 'proforma'], true)
                    ? $get['document_kind'] : '';
                $filters = ['date_from' => $dateFrom, 'date_to' => $dateTo, 'keyword' => $keyword, 'document_kind' => $documentKind];
                // Dikelompokkan per KATEGORI BARANG item (Master Kategori) + filter Kategori
                // (Semua / tiap kategori / Belum Dikategorikan). Invoice berisi >1 kategori dibagi
                // per porsi item (tidak dihitung ganda) -- lihat SalesInvoice::reportRowsByItemCategory().
                $categoryId = $this->normalizeCategoryFilter($get['category_id'] ?? '');
                $rows = $model->reportRowsByItemCategory($filters, $categoryId);
                $hasSplit = (bool) array_filter($rows, fn($r) => !empty($r['is_split']));
                return [
                    'title' => 'Laporan Invoice Keluar',
                    'groupBy' => ['id' => 'category_id', 'label' => 'category_name', 'title' => 'Kategori', 'unit' => 'invoice'],
                    'footnote' => $hasSplit
                        ? '* Invoice berisi barang dari lebih dari satu kategori: Jumlah, Tagihan DP, PPN, dan Total dibagi sesuai porsi subtotal item pada kategori tersebut (jumlah seluruh bagian = nilai invoice).'
                        : null,
                    'columns' => [
                        ['field' => 'invoice_number', 'label' => 'No. Invoice'],
                        ['field' => 'client_name', 'label' => 'Client'],
                        ['field' => 'project_name', 'label' => 'Project'],
                        ['field' => 'invoice_date', 'label' => 'Tanggal', 'format' => 'date'],
                        ['field' => 'subtotal', 'label' => 'Jumlah', 'format' => 'rupiah', 'align' => 'end'],
                        ['field' => 'dp_percentage', 'label' => 'DP %', 'format' => 'percent', 'align' => 'end'],
                        ['field' => 'dp_amount', 'label' => 'Tagihan DP', 'format' => 'rupiah', 'align' => 'end', 'sum' => true],
                        ['field' => 'ppn_amount', 'label' => 'PPN', 'format' => 'rupiah', 'align' => 'end', 'sum' => true],
                        ['field' => 'total_amount', 'label' => 'Total', 'format' => 'rupiah', 'align' => 'end', 'sum' => true],
                    ],
                    'rows' => $rows,
                    'filterForm' => ['date' => true, 'keyword' => true, 'category' => $model->itemCategoryOrder(),
                        'documentKind' => ['invoice' => 'Invoice', 'proforma' => 'Proforma Invoice']],
                    'filters' => compact('dateFrom', 'dateTo', 'keyword', 'categoryId', 'documentKind'),
                    'exportQuery' => $this->buildExportQuery($get),
                ];

            case 'offlinePurchase':
                require_once ROOT_PATH . '/app/models/OfflinePurchaseItem.php';
                $itemModel = new OfflinePurchaseItem();
                $offlinePurchaseModel = new OfflinePurchase();
                $filters = ['date_from' => $dateFrom, 'date_to' => $dateTo, 'project_id' => $projectId, 'keyword' => $keyword];
                $rows = $itemModel->reportRows($filters);
                foreach ($rows as &$r) {
                    $r['status_label'] = $offlinePurchaseModel->statusLabels[$r['status']] ?? $r['status'];
                }
                return [
                    'title' => 'Laporan Pembelian Offline',
                    'columns' => [
                        ['field' => 'purchase_number', 'label' => 'No. Pembelian'],
                        ['field' => 'purchase_date', 'label' => 'Tanggal', 'format' => 'date'],
                        ['field' => 'item_name', 'label' => 'Barang'],
                        ['field' => 'supplier_name', 'label' => 'Supplier'],
                        ['field' => 'project_name', 'label' => 'Project'],
                        ['field' => 'qty', 'label' => 'Qty', 'format' => 'number', 'align' => 'end'],
                        ['field' => 'unit', 'label' => 'Satuan'],
                        ['field' => 'price', 'label' => 'Harga', 'format' => 'rupiah', 'align' => 'end'],
                        ['field' => 'subtotal', 'label' => 'Total', 'format' => 'rupiah', 'align' => 'end', 'sum' => true],
                        ['field' => 'status_label', 'label' => 'Status'],
                    ],
                    'rows' => $rows,
                    'filterForm' => ['date' => true, 'project' => true, 'keyword' => true],
                    'filters' => compact('dateFrom', 'dateTo', 'projectId', 'keyword'),
                    'exportQuery' => $this->buildExportQuery($get),
                ];

            case 'activityLog':
                $model = new ActivityLog();
                $userId = trim($get['user_id'] ?? '');
                // Nama GET param sengaja 'log_module', BUKAN 'module' -- 'module' sudah dipakai
                // router untuk routing (?module=report), jadi tidak boleh dipakai ulang di sini.
                $module = trim($get['log_module'] ?? '');
                $filters = ['date_from' => $dateFrom, 'date_to' => $dateTo, 'user_id' => $userId, 'module' => $module, 'keyword' => $keyword];

                // Tampilan layar: paginasi 50/halaman. Export Excel/PDF ($paginate=false):
                // ambil banyak sekaligus (perilaku lama, LIMIT 500 di model).
                $pagination = null;
                $baseQuery = '';
                $rowNumOffset = 0;
                if ($paginate) {
                    $page = max(1, (int) ($get['page'] ?? 1));
                    $totalRows = $model->countWithFilters($filters);
                    $pagination = paginationInfo($totalRows, $page, 50);
                    $rows = $model->listWithFilters($filters, $pagination['perPage'], $pagination['offset']);
                    $rowNumOffset = $pagination['offset'];
                    $baseQuery = http_build_query(array_filter([
                        'module'    => 'report',
                        'action'    => 'activityLog',
                        'date_from' => $dateFrom,
                        'date_to'   => $dateTo,
                        'user_id'   => $userId,
                        'log_module' => $module,
                        'keyword'   => $keyword,
                    ], fn($v) => $v !== '' && $v !== null));
                } else {
                    $rows = $model->listWithFilters($filters);
                }
                // Ganti slug modul/aksi jadi label manusiawi (tabel & filter).
                foreach ($rows as &$logRow) {
                    $logRow['module'] = activityLogModuleLabel((string) $logRow['module']);
                    $logRow['action'] = activityLogActionLabel((string) $logRow['action']);
                }
                unset($logRow);
                $moduleFilterOptions = [];
                foreach ($model->distinctModules() as $slug) {
                    $moduleFilterOptions[$slug] = activityLogModuleLabel((string) $slug);
                }
                asort($moduleFilterOptions);
                $userModel = new User();
                return [
                    'title' => 'Riwayat Aktivitas (Audit Log)',
                    'columns' => [
                        ['field' => 'created_at', 'label' => 'Waktu', 'format' => 'datetime'],
                        ['field' => 'full_name', 'label' => 'User'],
                        ['field' => 'module', 'label' => 'Modul'],
                        ['field' => 'action', 'label' => 'Aksi'],
                        ['field' => 'description', 'label' => 'Deskripsi'],
                        ['field' => 'ip_address', 'label' => 'IP'],
                    ],
                    'rows' => $rows,
                    'filterForm' => ['date' => true, 'user' => $userModel->activeList(), 'module' => $moduleFilterOptions, 'keyword' => true],
                    'filters' => compact('dateFrom', 'dateTo', 'userId', 'module', 'keyword'),
                    'exportQuery' => $this->buildExportQuery($get),
                    'pagination' => $pagination,
                    'baseQuery' => $baseQuery,
                    'rowNumOffset' => $rowNumOffset,
                ];

            default:
                return [
                    'title' => 'Laporan',
                    'columns' => [],
                    'rows' => [],
                    'filterForm' => [],
                    'filters' => [],
                    'exportQuery' => '',
                ];
        }
    }

    /**
     * Definisi kolom "Laporan Rekap PO - Detail Barang" (Gambar 1 referensi) --
     * dipakai BARENG oleh exportPoDetail() (.xlsx) & printPoDetail() (PDF)
     * supaya kedua format selalu konsisten kalau kolomnya berubah.
     */
    private function poDetailColumns(): array
    {
        return [
            ['field' => 'po_date', 'label' => 'Tanggal', 'format' => 'date', 'width' => 16],
            ['field' => 'po_number', 'label' => 'No PO', 'width' => 20],
            ['field' => 'supplier_name', 'label' => 'Supplier', 'width' => 22],
            ['field' => 'kode_barang', 'label' => 'Kode Barang', 'width' => 14],
            ['field' => 'item_name', 'label' => 'Nama Barang', 'width' => 32],
            ['field' => 'qty_order', 'label' => 'Qty', 'format' => 'number', 'align' => 'end', 'width' => 10],
            ['field' => 'unit', 'label' => 'Satuan', 'width' => 12],
            ['field' => 'price', 'label' => 'Harga Satuan', 'format' => 'rupiah', 'align' => 'end', 'width' => 16],
            ['field' => 'subtotal', 'label' => 'Total', 'format' => 'rupiah', 'align' => 'end', 'width' => 16, 'sum' => true],
            ['field' => 'pembuat_po', 'label' => 'Pembuat PO', 'width' => 18],
        ];
    }

    /**
     * Definisi kolom "Laporan Rekap PO - Rekap Pembayaran" (Gambar 2 referensi) --
     * dipakai BARENG oleh exportPoRecap() (.xlsx) & printPoRecap() (PDF).
     */
    private function poRecapColumns(): array
    {
        // Laporan PO REKAP: 1 baris per PO, fokus nilai & pembayaran (BUKAN barang).
        // Urutan WAJIB (Revisi 8 #1): No, Tanggal, Supplier, Nilai PO, Total Dibayar,
        // Sisa Belum Dibayar, % Belum Bayar.
        return [
            ['field' => 'po_date', 'label' => 'Tanggal', 'format' => 'date', 'width' => 16],
            ['field' => 'supplier_name', 'label' => 'Supplier', 'width' => 22],
            ['field' => 'nilai_po', 'label' => 'Nilai PO', 'format' => 'rupiah', 'align' => 'end', 'width' => 18, 'sum' => true],
            ['field' => 'total_dibayar', 'label' => 'Total Dibayar', 'format' => 'rupiah', 'align' => 'end', 'width' => 18, 'sum' => true],
            ['field' => 'sisa_belum_dibayar', 'label' => 'Sisa Belum Dibayar', 'format' => 'rupiah', 'align' => 'end', 'width' => 20, 'sum' => true],
            ['field' => 'pct_belum_dibayar', 'label' => '% Belum Bayar', 'format' => 'percent_full', 'align' => 'end', 'width' => 14],
        ];
    }

    private function poReportFilters(array $get): array
    {
        return [
            'date_from'  => trim($get['date_from'] ?? ''),
            'date_to'    => trim($get['date_to'] ?? ''),
            'project_id' => trim($get['project_id'] ?? ''),
            'status'     => trim($get['status'] ?? ''),
            'keyword'    => trim($get['keyword'] ?? ''),
        ];
    }

    /**
     * Nama perusahaan (Pengaturan > Profil Perusahaan) + baris periode -- dipakai
     * BARENG oleh streamPoRecapExcel() & streamPoRecapPdf() supaya header
     * "Laporan Rekap PO" selalu identik di semua format export.
     */
    private function poRecapHeaderMeta(array $filters): array
    {
        $company = (new SystemSetting())->getGroup('company');
        $companyName = $company['company_name'] ?: 'Perusahaan';

        $periodText = 'Periode : '
            . (!empty($filters['date_from']) ? formatTanggal($filters['date_from']) : 'Awal')
            . ' - '
            . (!empty($filters['date_to']) ? formatTanggal($filters['date_to']) : 'Sekarang');

        return [$companyName, $periodText];
    }

    /**
     * Bungkus streamExcelReport() dengan judul "Laporan Rekap PO" + header
     * perusahaan/periode -- dipakai bareng oleh exportPoDetail() & exportPoRecap()
     * supaya header di kedua file .xlsx selalu identik.
     */
    private function streamPoRecapExcel(array $filters, array $columns, array $rows, string $filenamePrefix): void
    {
        [$companyName, $periodText] = $this->poRecapHeaderMeta($filters);
        streamExcelReport('Laporan Rekap PO', $companyName, $periodText, $columns, $rows, $filenamePrefix . '_' . date('Ymd_His'));
    }

    /**
     * Versi PDF dari streamPoRecapExcel() -- header (judul/perusahaan/periode)
     * & data SAMA, cuma dirender lewat _po_recap_pdf.php + Dompdf (streamPdf(),
     * sama seperti exportPdf() generik) bukan PhpSpreadsheet.
     */
    private function streamPoRecapPdf(array $filters, array $columns, array $rows, string $filenamePrefix): void
    {
        [$companyName, $periodText] = $this->poRecapHeaderMeta($filters);

        ob_start();
        $title = 'Laporan Rekap PO';
        require ROOT_PATH . '/app/views/report/_po_recap_pdf.php';
        $html = ob_get_clean();

        streamPdf($html, $filenamePrefix . '_' . date('Ymd_His'));
    }

    private function buildExportQuery(array $get): string
    {
        $params = $get;
        // 'stock_type' = filter Kategori Laporan Stok Barang: sengaja TIDAK ikut
        // ke tombol Cetak/Export supaya cetak & ekspor selalu lengkap semua jenis stok.
        // 'page' = penanda halaman paginasi tampilan layar -- Cetak/Export tidak dipaginasi.
        unset($params['module'], $params['action'], $params['type'], $params['stock_type'], $params['page']);
        $query = http_build_query($params);
        return $query ? '&' . $query : '';
    }
}
