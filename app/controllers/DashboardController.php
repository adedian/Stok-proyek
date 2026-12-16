<?php
require_once ROOT_PATH . '/core/Controller.php';
require_once ROOT_PATH . '/core/Middleware.php';
require_once ROOT_PATH . '/app/models/DashboardStat.php';
require_once ROOT_PATH . '/app/models/SystemSetting.php';
require_once ROOT_PATH . '/app/models/Item.php';
require_once ROOT_PATH . '/app/models/ActivityLog.php';
require_once ROOT_PATH . '/app/models/Payment.php';
require_once ROOT_PATH . '/app/models/Information.php';
require_once ROOT_PATH . '/app/models/PaymentCalendar.php';

class DashboardController extends Controller
{
    /**
     * Ikon per modul untuk feed "Aktivitas Terbaru" -- fallback ke ikon generik
     * kalau modul belum terdaftar di sini (mis. modul baru di masa depan).
     */
    private const ACTIVITY_ICONS = [
        'auth'             => 'bi-box-arrow-in-right',
        'purchase_order'   => 'bi-cart-check',
        'payment'          => 'bi-credit-card',
        'goods_receipt'    => 'bi-box-seam',
        'validation'       => 'bi-check2-square',
        'stock_out'        => 'bi-box-arrow-up',
        'inventory'        => 'bi-clipboard-data',
        'offline_purchase' => 'bi-shop',
        'user'             => 'bi-people',
        'supplier'         => 'bi-truck',
        'project'          => 'bi-diagram-3',
        'item'             => 'bi-box',
        'item_category'    => 'bi-tags',
        'unit'             => 'bi-rulers',
        'warehouse'        => 'bi-building',
        'settings'         => 'bi-gear',
        'information'      => 'bi-info-circle',
        'request_budget'   => 'bi-wallet2',
        'request_po'       => 'bi-file-earmark-text',
    ];

    public function __construct()
    {
        // Akun tanpa izin Dashboard lengkap TAPI punya 'view_basic' (mis. Staff) boleh membuka Dashboard RINGKAS
        // (Pusat Informasi + Kalender Pembayaran saja -- lihat index()). Akun tanpa keduanya tidak diberi 403:
        // diarahkan ke menu pertama yang boleh dibuka.
        if (!empty($_SESSION['user_id']) && !can('dashboard', 'view') && !can('dashboard', 'view_basic')) {
            $landing = firstAccessibleMenuModule();
            if ($landing !== null) {
                header('Location: ' . route($landing));
                exit;
            }
        }
        if (!can('dashboard', 'view_basic') || can('dashboard', 'view')) {
            Middleware::requirePermission('dashboard', 'view');
        }
    }

    public function index()
    {
        // Dashboard RINGKAS: tanpa peringatan, KPI, grafik, dan aktivitas lintas modul -- hanya Pusat Informasi
        // dan Kalender Pembayaran Project (baca-saja, hanya persentase).
        if (!can('dashboard', 'view')) {
            $this->view('dashboard/index', [
                'dashboardLimited'  => true,
                'payCalendar'       => (new PaymentCalendar())->dashboardData(),
                'latestInformation' => can('information', 'view') ? (new Information())->recentActive(5) : [],
            ]);
            return;
        }

        $statModel = new DashboardStat();
        $stats = $statModel->getAllStats();
        $stats['po_belum_diproses'] = $statModel->poBelumDiproses();
        $stats['diterima_kemarin'] = $statModel->barangDiterimaKemarin();
        $stats['keluar_kemarin'] = $statModel->barangKeluarKemarin();

        $settingModel = new SystemSetting();
        $notifFlags = [
            'selisih_barang'    => $settingModel->getBool('notify_selisih_barang', true),
            'invoice_pending'   => $settingModel->getBool('notify_invoice_pending', true),
            'stok_minimum'      => $settingModel->getBool('notify_stok_minimum', true),
            'po_belum_diproses' => $settingModel->getBool('notify_po_belum_diproses', true),
        ];

        $recentActivities = (new ActivityLog())->listWithFilters();
        // Log Order Penjualan memuat nomor PO Customer & rincian pesanan -- jangan ditampilkan ke role yang
        // tidak boleh membuka modul itu (feed ini memang lintas modul).
        if (!can('sales_order', 'view')) {
            $recentActivities = array_values(array_filter($recentActivities, fn($a) => $a['module'] !== 'sales_order'));
        }
        $recentActivities = array_slice($recentActivities, 0, 8);
        foreach ($recentActivities as &$activity) {
            $activity['icon'] = self::ACTIVITY_ICONS[$activity['module']] ?? 'bi-info-circle';
        }
        unset($activity);

        $paymentProgress = null;
        if (hasRole([ROLE_SUPER_ADMIN, ROLE_ACCOUNTING, ROLE_PURCHASE, ROLE_DIREKTUR])) {
            $paymentProgress = (new Payment())->overallProgress();
        }

        $latestInformation = can('information', 'view') ? (new Information())->recentActive(5) : [];

        // Kalender Pembayaran Project: widget BACA-SAJA untuk semua user yang membuka Dashboard (hanya persentase,
        // tanpa nominal). Izin modul 'payment_calendar' tetap mengatur menu/halaman penuh & pengeditan.
        $payCalendar = (new PaymentCalendar())->dashboardData();

        $this->view('dashboard/index', [
            'payCalendar'        => $payCalendar,
            'stats'              => $stats,
            'notifFlags'         => $notifFlags,
            'recentActivities'   => $recentActivities,
            'paymentProgress'    => $paymentProgress,
            'latestInformation'  => $latestInformation,
            // Kartu "Peringatan & Informasi Penting" -- SUMBER SAMA dg lonceng
            // topbar (DashboardStat::activeAlerts): sudah difilter can(view) +
            // toggle notifikasi + count>0, jadi keduanya selalu identik.
            'alerts'             => $statModel->activeAlerts(),
        ]);
    }

    /**
     * Endpoint AJAX untuk filter periode grafik "Aktivitas Stok" (dipanggil dari
     * dashboard/index.php via fetch()). Tidak mengubah query dashboard utama --
     * dipisah supaya ganti periode tidak perlu reload seluruh halaman.
     */
    public function chartData()
    {
        Middleware::requirePermission('dashboard', 'view'); // data grafik hanya untuk Dashboard lengkap
        $period = $_GET['period'] ?? '7d';
        if (!in_array($period, ['7d', '30d', 'month', 'year'], true)) {
            $period = '7d';
        }

        $this->json((new DashboardStat())->chartData($period));
    }
}
