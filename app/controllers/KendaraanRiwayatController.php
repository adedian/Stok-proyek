<?php
require_once ROOT_PATH . '/app/controllers/KendaraanBaseController.php';

/**
 * Riwayat Aktivitas Kendaraan -- gabungan peminjaman, pengembalian, servis, perpanjangan pajak & perpanjangan surat,
 * urut tanggal, dengan filter kendaraan / jenis aktivitas / periode. Hanya-baca (gerbang izin 'kendaraan_riwayat'.view).
 */
class KendaraanRiwayatController extends KendaraanBaseController
{
    public function __construct()
    {
        parent::__construct();
        Middleware::requirePermission('kendaraan_riwayat', 'view');
    }

    public function index()
    {
        $vm = new Vehicle();
        $f = [
            'vehicle_id' => (int) ($_GET['vehicle_id'] ?? 0),
            'type' => is_string($_GET['type'] ?? null) ? trim($_GET['type']) : '',
            'date_from' => (is_string($_GET['date_from'] ?? null) && isValidDateString($_GET['date_from'])) ? $_GET['date_from'] : '',
            'date_to' => (is_string($_GET['date_to'] ?? null) && isValidDateString($_GET['date_to'])) ? $_GET['date_to'] : '',
        ];
        $total = $vm->countActivity($f);
        $pg = paginationInfo($total, (int) ($_GET['page'] ?? 1), 20);
        $this->view('kendaraan_riwayat/index', [
            'pageTitle' => 'Riwayat Aktivitas Kendaraan',
            'activity' => $vm->activity($f, $pg['perPage'], $pg['offset']),
            'filters' => $f,
            'pagination' => $pg,
            'baseQuery' => http_build_query(array_filter(['module' => 'kendaraan_riwayat'] + $f)),
            'vehicles' => $vm->options(null, true),
        ]);
    }
}
