<?php
require_once ROOT_PATH . '/app/controllers/KendaraanBaseController.php';
require_once ROOT_PATH . '/app/models/VehicleRenewal.php';
require_once ROOT_PATH . '/app/models/VehicleTax.php';

/**
 * Perpanjangan Surat/Pajak -- catat perpanjangan Pajak Tahunan, STNK, STNK 5 Tahunan atau dokumen lain.
 * Setiap perpanjangan = riwayat tersendiri (tidak menimpa masa berlaku lama); tanggal berakhir di Master Kendaraan
 * diperbarui di transaksi yang sama dan pengingat pajak lama otomatis ditutup (VehicleRenewal::renew -> VehicleTax).
 * Halaman ini juga menampilkan pengingat pajak yang sedang aktif (H-5 / Terlambat).
 * Gerbang izin: 'kendaraan_pajak' (view / create).
 */
class KendaraanPajakController extends KendaraanBaseController
{
    private VehicleRenewal $model;

    public function __construct()
    {
        parent::__construct();
        Middleware::requirePermission('kendaraan_pajak', 'view');
        $this->model = new VehicleRenewal();
    }

    public function index()
    {
        $filters = [
            'vehicle_id' => (int) ($_GET['vehicle_id'] ?? 0),
            'doc_type' => is_string($_GET['doc_type'] ?? null) ? trim($_GET['doc_type']) : '',
            'date_from' => (is_string($_GET['date_from'] ?? null) && isValidDateString($_GET['date_from'])) ? $_GET['date_from'] : '',
            'date_to' => (is_string($_GET['date_to'] ?? null) && isValidDateString($_GET['date_to'])) ? $_GET['date_to'] : '',
        ];
        $total = $this->model->countFiltered($filters);
        $pg = paginationInfo($total, (int) ($_GET['page'] ?? 1));
        $this->view('kendaraan_pajak/list', [
            'pageTitle' => 'Perpanjangan Surat/Pajak',
            'rows' => $this->model->listPaginated($filters, $pg['perPage'], $pg['offset']),
            'filters' => $filters,
            'pagination' => $pg,
            'baseQuery' => http_build_query(array_filter(['module' => 'kendaraan_pajak'] + $filters)),
            'vehicles' => (new Vehicle())->options(null, true),
            'reminders' => (new VehicleTax())->activeForDisplay(),
            'today' => date('Y-m-d'),
        ]);
    }

    public function create()
    {
        Middleware::requirePermission('kendaraan_pajak', 'create');
        $this->renderForm(null);
    }

    public function store()
    {
        Middleware::requirePermission('kendaraan_pajak', 'create');
        $this->requirePost('kendaraan_pajak');

        $errors = [];
        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
        $vehicle = $vehicleId ? (new Vehicle())->find($vehicleId) : null;
        if (!$vehicle) {
            $errors[] = 'Pilih kendaraan dari Data Kendaraan.';
        } elseif ($vehicle['status'] === Vehicle::TIDAK_AKTIF) {
            $errors[] = 'Kendaraan berstatus Tidak Aktif. Aktifkan kembali dulu bila ingin mencatat perpanjangan.';
        }
        $docType = $this->str('doc_type', 20);
        if (!isset(Vehicle::DOC_TYPES[$docType])) {
            $errors[] = 'Pilih jenis dokumen.';
        }
        $label = $this->str('doc_label', 80);
        if ($docType === 'lainnya' && $label === '') {
            $errors[] = 'Isi nama dokumen untuk jenis "Dokumen Lainnya".';
        }
        $paid = $this->date('paid_date');
        $new = $this->date('new_expiry_date');
        $prev = $this->date('prev_expiry_date');
        if ($paid === '') {
            $errors[] = 'Tanggal bayar wajib diisi dengan benar.';
        }
        if ($new === '') {
            $errors[] = 'Tanggal berakhir terbaru wajib diisi dengan benar.';
        }
        if (!empty($_POST['prev_expiry_date']) && $prev === '') {
            $errors[] = 'Tanggal berakhir sebelumnya tidak valid.';
        }
        if ($vehicle && isset(Vehicle::DOC_TYPES[$docType]) && $prev === '') {
            $col = VehicleRenewal::masterColumn($docType);
            $prev = $col ? (string) ($vehicle[$col] ?? '') : '';
        }
        if ($new !== '' && $prev !== '' && $new <= $prev) {
            $errors[] = 'Tanggal berakhir terbaru harus lebih baru dari tanggal berakhir sebelumnya.';
        }
        $amount = parseCurrencyInput($_POST['amount'] ?? '');
        if ($amount < 0 || $amount > 999999999999) {
            $errors[] = 'Nominal tidak valid.';
        }

        if ($errors) {
            setFlash('error', implode(' ', $errors));
            $this->renderForm($_POST);
            return;
        }

        $uploaded = [];
        try {
            $proof = $this->uploadOne('proof_file');
            $uploaded[] = $proof;
            $newDoc = $this->uploadOne('new_doc_file');
            $uploaded[] = $newDoc;
        } catch (RuntimeException $e) {
            $this->cleanup($uploaded);
            setFlash('error', $e->getMessage());
            $this->renderForm($_POST);
            return;
        }

        try {
            $id = $this->model->renew($vehicleId, [
                'doc_type' => $docType,
                'doc_label' => $docType === 'lainnya' ? $label : null,
                'paid_date' => $paid,
                'prev_expiry_date' => $prev !== '' ? $prev : null,
                'new_expiry_date' => $new,
                'amount' => $amount,
                'notes' => $this->str('notes', 500) ?: null,
                'proof_file' => $proof,
                'new_doc_file' => $newDoc,
            ]);
        } catch (Throwable $e) {
            $this->cleanup($uploaded);
            error_log('KendaraanPajak store error: ' . $e->getMessage());
            setFlash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal menyimpan perpanjangan. Silakan coba lagi.');
            $this->renderForm($_POST);
            return;
        }

        $this->logAct('kendaraan_pajak', 'create', "Perpanjangan #{$id} " . Vehicle::DOC_TYPES[$docType] . " kendaraan {$vehicle['plate_number']}: berakhir " . ($prev ?: '-') . " -> {$new}");
        setFlash('success', Vehicle::DOC_TYPES[$docType] . " {$vehicle['plate_number']} diperpanjang sampai " . formatTanggal($new) . '. Masa berlaku di Data Kendaraan sudah diperbarui.');
        $this->redirect('kendaraan_pajak', 'detail', ['id' => $id]);
    }

    public function detail()
    {
        $r = $this->model->findFull((int) ($_GET['id'] ?? 0));
        if (!$r) {
            http_response_code(404);
            echo 'Data perpanjangan tidak ditemukan.';
            exit;
        }
        $this->view('kendaraan_pajak/detail', ['pageTitle' => 'Detail Perpanjangan', 'r' => $r]);
    }

    private function renderForm(?array $posted): void
    {
        $vehicles = (new Vehicle())->options(null, false);
        $map = [];
        foreach ($vehicles as $v) {
            $map[(int) $v['id']] = ['plate' => $v['plate_number'], 'model' => Vehicle::modelLabel($v) ?: $v['vehicle_type'], 'tax' => $v['tax_due_date'], 'stnk' => $v['stnk_due_date']];
        }
        $this->view('kendaraan_pajak/form', [
            'pageTitle' => 'Perpanjangan Surat/Pajak',
            'vehicles' => $vehicles,
            'vehicleMap' => $map,
            'preselect' => (int) ($posted['vehicle_id'] ?? ($_GET['vehicle_id'] ?? 0)),
            'posted' => $posted,
        ]);
    }
}
