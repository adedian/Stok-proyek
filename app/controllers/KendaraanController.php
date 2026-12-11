<?php
require_once ROOT_PATH . '/app/controllers/KendaraanBaseController.php';
require_once ROOT_PATH . '/app/models/VehicleTax.php';
require_once ROOT_PATH . '/app/models/VehicleLoan.php';
require_once ROOT_PATH . '/app/models/VehicleService.php';
require_once ROOT_PATH . '/app/models/VehicleRenewal.php';

/**
 * Data Kendaraan (master) -- tambah, ubah, detail (+ riwayat aktivitas gabungan), pencarian & filter,
 * nonaktifkan/aktifkan. Kendaraan TIDAK PERNAH dihapus: "hapus" = status Tidak Aktif, histori tetap utuh.
 * Gerbang izin: modul 'kendaraan' (view/create/edit/delete).
 */
class KendaraanController extends KendaraanBaseController
{
    private Vehicle $model;

    public function __construct()
    {
        parent::__construct();
        Middleware::requirePermission('kendaraan', 'view');
        $this->model = new Vehicle();
    }

    public function index()
    {
        $filters = [
            'q' => is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',
            'status' => is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '',
            'vehicle_type' => is_string($_GET['vehicle_type'] ?? null) ? trim($_GET['vehicle_type']) : '',
            'tax' => is_string($_GET['tax'] ?? null) ? trim($_GET['tax']) : '',
        ];
        $total = $this->model->countFiltered($filters);
        $pg = paginationInfo($total, (int) ($_GET['page'] ?? 1));
        $this->view('kendaraan/list', [
            'pageTitle' => 'Data Kendaraan',
            'rows' => $this->model->listPaginated($filters, $pg['perPage'], $pg['offset']),
            'filters' => $filters,
            'pagination' => $pg,
            'baseQuery' => http_build_query(array_filter(['module' => 'kendaraan'] + $filters)),
            'today' => date('Y-m-d'),
        ]);
    }

    public function create()
    {
        Middleware::requirePermission('kendaraan', 'create');
        $this->view('kendaraan/form', ['pageTitle' => 'Tambah Kendaraan', 'mode' => 'create', 'v' => null, 'posted' => null]);
    }

    public function store()
    {
        Middleware::requirePermission('kendaraan', 'create');
        $this->requirePost('kendaraan');
        [$data, $errors] = $this->collect(0);
        if ($errors) {
            setFlash('error', implode(' ', $errors));
            $this->view('kendaraan/form', ['pageTitle' => 'Tambah Kendaraan', 'mode' => 'create', 'v' => null, 'posted' => $_POST]);
            return;
        }
        $photo = null;
        try {
            $photo = $this->uploadOne('photo_file', self::IMG_EXT);
        } catch (RuntimeException $e) {
            setFlash('error', $e->getMessage());
            $this->view('kendaraan/form', ['pageTitle' => 'Tambah Kendaraan', 'mode' => 'create', 'v' => null, 'posted' => $_POST]);
            return;
        }
        $pdo = getPDO();
        try {
            $pdo->beginTransaction();
            $id = $this->model->create($data + ['photo_file' => $photo, 'status' => Vehicle::TERSEDIA, 'created_by' => (int) currentUserId()]);
            (new VehicleTax())->syncVehicle($id); // kendaraan baru dengan pajak sudah dekat -> pengingat langsung terhitung
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->cleanup([$photo]);
            error_log('Kendaraan store error: ' . $e->getMessage());
            setFlash('error', 'Gagal menyimpan kendaraan. Silakan coba lagi.');
            $this->view('kendaraan/form', ['pageTitle' => 'Tambah Kendaraan', 'mode' => 'create', 'v' => null, 'posted' => $_POST]);
            return;
        }
        $this->logAct('kendaraan', 'create', "Kendaraan {$data['plate_number']} (#{$id}) ditambahkan");
        setFlash('success', "Kendaraan {$data['plate_number']} berhasil ditambahkan.");
        $this->redirect('kendaraan', 'detail', ['id' => $id]);
    }

    public function edit()
    {
        Middleware::requirePermission('kendaraan', 'edit');
        $v = $this->load();
        $this->view('kendaraan/form', ['pageTitle' => 'Ubah Kendaraan', 'mode' => 'edit', 'v' => $v, 'posted' => null]);
    }

    public function update()
    {
        Middleware::requirePermission('kendaraan', 'edit');
        $v = $this->load();
        $id = (int) $v['id'];
        $this->requirePost('kendaraan');
        [$data, $errors] = $this->collect($id);
        $newPhoto = null;
        if (!$errors) {
            try {
                $newPhoto = $this->uploadOne('photo_file', self::IMG_EXT);
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }
        if ($errors) {
            setFlash('error', implode(' ', $errors));
            $this->view('kendaraan/form', ['pageTitle' => 'Ubah Kendaraan', 'mode' => 'edit', 'v' => $v, 'posted' => $_POST]);
            return;
        }
        if ($newPhoto) {
            $data['photo_file'] = $newPhoto;
        } elseif (!empty($_POST['remove_photo'])) {
            $data['photo_file'] = null;
        }
        $pdo = getPDO();
        try {
            $pdo->beginTransaction();
            $this->model->updateById($id, $data);
            (new VehicleTax())->syncVehicle($id); // tanggal pajak berubah -> pengingat lama ditutup / baru dihitung
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->cleanup([$newPhoto]);
            error_log('Kendaraan update error: ' . $e->getMessage());
            setFlash('error', 'Gagal menyimpan perubahan. Silakan coba lagi.');
            $this->view('kendaraan/form', ['pageTitle' => 'Ubah Kendaraan', 'mode' => 'edit', 'v' => $v, 'posted' => $_POST]);
            return;
        }
        if (($newPhoto || array_key_exists('photo_file', $data)) && !empty($v['photo_file'])) {
            deleteUploadedFile($v['photo_file']); // foto lama diganti/dihapus
        }
        $this->logAct('kendaraan', 'update', "Kendaraan {$data['plate_number']} (#{$id}) diubah");
        setFlash('success', 'Data kendaraan berhasil diperbarui.');
        $this->redirect('kendaraan', 'detail', ['id' => $id]);
    }

    /** Nonaktifkan / aktifkan kembali. Tidak boleh dinonaktifkan selagi dipinjam / diservis. */
    public function toggleStatus()
    {
        Middleware::requirePermission('kendaraan', 'delete');
        $v = $this->load();
        $this->requirePost('kendaraan');
        $id = (int) $v['id'];
        $pdo = getPDO();
        try {
            $pdo->beginTransaction();
            $cur = $this->model->lockForUpdate($id);
            if ($cur['status'] === Vehicle::TIDAK_AKTIF) {
                $this->model->updateById($id, ['status' => Vehicle::TERSEDIA]);
                $this->model->recomputeStatus($id);
                $msg = 'diaktifkan kembali';
            } elseif ($cur['status'] === Vehicle::DIPINJAM || $cur['status'] === Vehicle::SERVIS) {
                throw new RuntimeException('Kendaraan yang sedang dipinjam atau diservis tidak dapat dinonaktifkan. Selesaikan dulu aktivitasnya.');
            } else {
                $this->model->updateById($id, ['status' => Vehicle::TIDAK_AKTIF]);
                $msg = 'dinonaktifkan (histori tetap tersimpan)';
            }
            (new VehicleTax())->syncVehicle($id);
            $pdo->commit();
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', $e->getMessage());
            $this->redirect('kendaraan', 'detail', ['id' => $id]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Kendaraan toggleStatus error: ' . $e->getMessage());
            setFlash('error', 'Gagal mengubah status kendaraan.');
            $this->redirect('kendaraan', 'detail', ['id' => $id]);
        }
        $this->logAct('kendaraan', 'toggle_status', "Kendaraan {$v['plate_number']} (#{$id}) {$msg}");
        setFlash('success', "Kendaraan {$v['plate_number']} {$msg}.");
        $this->redirect('kendaraan', 'detail', ['id' => $id]);
    }

    public function detail()
    {
        $v = $this->load();
        $id = (int) $v['id'];
        $af = [
            'vehicle_id' => $id,
            'type' => is_string($_GET['a_type'] ?? null) ? trim($_GET['a_type']) : '',
            'date_from' => (is_string($_GET['a_from'] ?? null) && isValidDateString($_GET['a_from'])) ? $_GET['a_from'] : '',
            'date_to' => (is_string($_GET['a_to'] ?? null) && isValidDateString($_GET['a_to'])) ? $_GET['a_to'] : '',
        ];
        $total = $this->model->countActivity($af);
        $pg = paginationInfo($total, (int) ($_GET['page'] ?? 1), 10);
        $this->view('kendaraan/detail', [
            'pageTitle' => 'Detail Kendaraan',
            'v' => $v,
            'activeLoan' => (new VehicleLoan())->activeLoanOf($id),
            'taxNotes' => (new VehicleTax())->forVehicle($id),
            'renewals' => (new VehicleRenewal())->forVehicle($id),
            'activity' => $this->model->activity($af, $pg['perPage'], $pg['offset']),
            'af' => $af,
            'pagination' => $pg,
            'baseQuery' => http_build_query(array_filter(['module' => 'kendaraan', 'action' => 'detail', 'id' => $id, 'a_type' => $af['type'], 'a_from' => $af['date_from'], 'a_to' => $af['date_to']])),
            'today' => date('Y-m-d'),
        ]);
    }

    private function load(): array
    {
        $v = $this->model->find((int) ($_GET['id'] ?? 0));
        if (!$v) {
            http_response_code(404);
            echo 'Kendaraan tidak ditemukan.';
            exit;
        }
        return $v;
    }

    /** @return array{0:array,1:string[]} [data siap simpan, daftar error] */
    private function collect(int $exceptId): array
    {
        $errors = [];
        $type = $this->str('vehicle_type', 60);
        $plate = preg_replace('/\s+/', ' ', strtoupper($this->str('plate_number', 20)));
        $brand = $this->str('brand', 60);
        $modelType = $this->str('model_type', 80);
        $color = $this->str('color', 40);
        $chassis = $this->str('chassis_no', 40);
        $engine = $this->str('engine_no', 40);
        $taxDue = $this->date('tax_due_date');
        $stnkDue = $this->date('stnk_due_date');
        $year = $this->str('year', 4);

        if ($type === '') {
            $errors[] = 'Jenis kendaraan wajib diisi.';
        }
        if ($plate === '') {
            $errors[] = 'Nomor polisi wajib diisi.';
        } elseif (!preg_match('/^[A-Z0-9][A-Z0-9 \-]{1,19}$/', $plate)) {
            $errors[] = 'Nomor polisi hanya boleh huruf, angka, spasi dan tanda hubung.';
        } elseif ($this->model->plateExists(Vehicle::normalizePlate($plate), $exceptId)) {
            $errors[] = "Nomor polisi {$plate} sudah terdaftar.";
        }
        if ($year !== '' && (!ctype_digit($year) || (int) $year < 1950 || (int) $year > (int) date('Y') + 1)) {
            $errors[] = 'Tahun kendaraan tidak valid.';
        }
        foreach (['tax_due_date' => 'Tanggal berakhir pajak', 'stnk_due_date' => 'Tanggal berakhir STNK'] as $k => $label) {
            if (!empty($_POST[$k]) && $this->date($k) === '') {
                $errors[] = "{$label} tidak valid.";
            }
        }
        $other = is_string($_POST['other_docs'] ?? null) ? mb_substr(trim($_POST['other_docs']), 0, 2000) : '';
        $notes = is_string($_POST['notes'] ?? null) ? mb_substr(trim($_POST['notes']), 0, 2000) : '';

        return [[
            'vehicle_type' => $type,
            'plate_number' => $plate,
            'plate_key' => Vehicle::normalizePlate($plate),
            'brand' => $brand !== '' ? $brand : null,
            'model_type' => $modelType !== '' ? $modelType : null,
            'year' => $year !== '' ? (int) $year : null,
            'color' => $color !== '' ? $color : null,
            'chassis_no' => $chassis !== '' ? $chassis : null,
            'engine_no' => $engine !== '' ? $engine : null,
            'tax_due_date' => $taxDue !== '' ? $taxDue : null,
            'stnk_due_date' => $stnkDue !== '' ? $stnkDue : null,
            'other_docs' => $other !== '' ? $other : null,
            'notes' => $notes !== '' ? $notes : null,
        ], $errors];
    }
}
