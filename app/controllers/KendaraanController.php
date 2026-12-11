<?php
require_once ROOT_PATH . '/app/controllers/KendaraanBaseController.php';
require_once ROOT_PATH . '/app/models/VehicleTax.php';
require_once ROOT_PATH . '/app/models/VehicleLoan.php';
require_once ROOT_PATH . '/app/models/VehicleService.php';
require_once ROOT_PATH . '/app/models/VehicleRenewal.php';
require_once ROOT_PATH . '/app/models/VehicleHandover.php';
require_once ROOT_PATH . '/app/models/VehicleDocument.php';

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
            'pendingCount' => can('kendaraan', 'edit') ? $this->pendingCount() : 0,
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
            'documents' => (new VehicleDocument())->forVehicle($id),
            'loans' => (new VehicleLoan())->forVehicle($id),
            'services' => (new VehicleService())->forVehicle($id),
            'handovers' => (new VehicleHandover())->forVehicle($id),
            'activity' => $this->model->activity($af, $pg['perPage'], $pg['offset']),
            'af' => $af,
            'pagination' => $pg,
            'baseQuery' => http_build_query(array_filter(['module' => 'kendaraan', 'action' => 'detail', 'id' => $id, 'a_type' => $af['type'], 'a_from' => $af['date_from'], 'a_to' => $af['date_to']])),
            'today' => date('Y-m-d'),
        ]);
    }

    // =================== Dokumen Kendaraan (inventaris + scan/foto asli) ===================

    /** Tambah / ubah satu dokumen kendaraan (doc_id kosong = tambah). Berkas scan/foto opsional (bisa diunggah belakangan). */
    public function docSave()
    {
        Middleware::requirePermission('kendaraan', 'edit');
        $v = $this->load();
        $id = (int) $v['id'];
        $this->requirePost('kendaraan', 'index');
        $dm = new VehicleDocument();
        $docId = (int) ($_POST['doc_id'] ?? 0);
        $cur = null;
        if ($docId) {
            $cur = $dm->find($docId);
            if (!$cur || (int) $cur['vehicle_id'] !== $id) {
                setFlash('error', 'Dokumen tidak ditemukan.');
                $this->redirect('kendaraan', 'detail', ['id' => $id, 'tab' => 'dokumen']);
            }
        }
        $name = $this->str('doc_name', 300);
        $year = $this->str('doc_year', 4);
        $errors = [];
        if ($name === '') {
            $errors[] = 'Nama dokumen wajib diisi.';
        }
        if ($year !== '' && (!ctype_digit($year) || (int) $year < 1950 || (int) $year > (int) date('Y') + 15)) {
            $errors[] = 'Tahun dokumen tidak valid.';
        }
        $file = null;
        if (!$errors) {
            try {
                $file = $this->uploadOne('doc_file');
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }
        if ($errors) {
            setFlash('error', implode(' ', $errors));
            $this->redirect('kendaraan', 'detail', ['id' => $id, 'tab' => 'dokumen']);
        }
        $data = [
            'doc_name' => $name,
            'doc_type' => $this->str('doc_type', 60) ?: null,
            'doc_number' => $this->str('doc_number', 100) ?: null,
            'doc_year' => $year !== '' ? (int) $year : null,
            'notes' => $this->str('doc_notes', 500) ?: null,
        ];
        try {
            if ($cur) {
                if ($file) {
                    $data['file_path'] = $file;
                }
                $dm->updateById($docId, $data);
                if ($file && !empty($cur['file_path'])) {
                    deleteUploadedFile($cur['file_path']);
                }
                $this->logAct('kendaraan', 'update', "Dokumen #{$docId} kendaraan {$v['plate_number']} diubah");
            } else {
                $docId = $dm->create($data + ['vehicle_id' => $id, 'file_path' => $file, 'sort_order' => $dm->nextSort($id), 'created_by' => currentUserId()]);
                $this->logAct('kendaraan', 'create', "Dokumen #{$docId} ({$name}) ditambahkan ke kendaraan {$v['plate_number']}");
            }
        } catch (Throwable $e) {
            $this->cleanup([$file]);
            error_log('Kendaraan docSave error: ' . $e->getMessage());
            setFlash('error', 'Gagal menyimpan dokumen.');
            $this->redirect('kendaraan', 'detail', ['id' => $id, 'tab' => 'dokumen']);
        }
        setFlash('success', 'Dokumen disimpan.');
        $this->redirect('kendaraan', 'detail', ['id' => $id, 'tab' => 'dokumen']);
    }

    public function docDelete()
    {
        Middleware::requirePermission('kendaraan', 'edit');
        $v = $this->load();
        $id = (int) $v['id'];
        $this->requirePost('kendaraan', 'index');
        $dm = new VehicleDocument();
        $doc = $dm->find((int) ($_POST['doc_id'] ?? 0));
        if (!$doc || (int) $doc['vehicle_id'] !== $id) {
            setFlash('error', 'Dokumen tidak ditemukan.');
            $this->redirect('kendaraan', 'detail', ['id' => $id, 'tab' => 'dokumen']);
        }
        $dm->forceDeleteById((int) $doc['id']);
        if (!empty($doc['file_path'])) {
            deleteUploadedFile($doc['file_path']);
        }
        $this->logAct('kendaraan', 'delete', "Dokumen #{$doc['id']} ({$doc['doc_name']}) dihapus dari kendaraan {$v['plate_number']}");
        setFlash('success', 'Dokumen dihapus dari daftar.');
        $this->redirect('kendaraan', 'detail', ['id' => $id, 'tab' => 'dokumen']);
    }

    // =================== Menunggu Konfirmasi Impor ===================

    private function pendingCount(): int
    {
        try {
            return (int) ((new Database())->fetchOne("SELECT COUNT(*) AS c FROM vehicle_import_pending WHERE status = 'menunggu'")['c'] ?? 0);
        } catch (Throwable $e) {
            return 0;
        }
    }

    /** Daftar data hasil impor Excel yang belum boleh dihubungkan otomatis (nopol tidak konsisten / baris kembar). */
    public function pending()
    {
        Middleware::requirePermission('kendaraan', 'edit');
        $db = new Database();
        $rows = $db->fetchAll("SELECT p.*, b.source_file, b.imported_at, u.plate_number AS resolved_plate FROM vehicle_import_pending p
            JOIN vehicle_import_batches b ON b.id = p.batch_id LEFT JOIN vehicles u ON u.id = p.resolved_vehicle_id
            ORDER BY (p.status = 'menunggu') DESC, p.id");
        foreach ($rows as &$r) {
            $r['data'] = json_decode((string) $r['payload'], true) ?: [];
        }
        unset($r);
        $this->view('kendaraan/pending', ['pageTitle' => 'Menunggu Konfirmasi Impor', 'rows' => $rows, 'vehicles' => $this->model->options(null, true)]);
    }

    public function resolvePending()
    {
        Middleware::requirePermission('kendaraan', 'edit');
        $this->requirePost('kendaraan', 'pending');
        $db = new Database();
        $p = $db->fetchOne('SELECT * FROM vehicle_import_pending WHERE id = :id', ['id' => (int) ($_POST['pending_id'] ?? 0)]);
        if (!$p || $p['status'] !== 'menunggu') {
            setFlash('error', 'Data tidak ditemukan atau sudah diproses.');
            $this->redirect('kendaraan', 'pending');
        }
        $act = $this->str('act', 10);
        $data = json_decode((string) $p['payload'], true) ?: [];
        $vehicleId = null;
        $note = $this->str('note', 400);
        $pdo = getPDO();
        try {
            $pdo->beginTransaction();
            if ($act === 'link' && $p['kind'] === 'sheet_dokumen') {
                $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
                $veh = $vehicleId ? $this->model->find($vehicleId) : null;
                if (!$veh) {
                    throw new RuntimeException('Pilih kendaraan tujuan dokumen.');
                }
                $dm = new VehicleDocument();
                $ins = $pdo->prepare('INSERT IGNORE INTO vehicle_documents (vehicle_id, doc_name, doc_type, doc_number, doc_year, notes, sort_order, source_sheet, source_text, source_key, import_batch_id, created_by)
                                      VALUES (:v, :n, :t, :no, :y, :nt, :s, :ss, :st, :sk, :b, :u)');
                $n = 0;
                foreach (($data['docs'] ?? []) as $i => $text) {
                    $d = VehicleDocument::parseLine((string) $text);
                    $ins->execute(['v' => $vehicleId, 'n' => mb_substr($d['name'], 0, 300), 't' => $d['type'], 'no' => $d['number'], 'y' => $d['year'], 'nt' => $d['notes'],
                        's' => $dm->nextSort($vehicleId), 'ss' => $data['sheet'] ?? null, 'st' => mb_substr($d['source'], 0, 400), 'sk' => sha1(($data['sheet'] ?? '') . '|' . $i . '|' . $d['source']),
                        'b' => (int) $p['batch_id'], 'u' => currentUserId()]);
                    $n += $ins->rowCount();
                }
                $note = trim("Dokumen ({$n}) dihubungkan ke {$veh['plate_number']}. " . $note);
                $status = 'selesai';
            } elseif ($act === 'ack' && $p['kind'] === 'baris_duplikat') {
                $status = 'selesai';
                $note = trim('Dikonfirmasi oleh pengguna. ' . $note);
            } elseif ($act === 'ignore') {
                $status = 'diabaikan';
            } else {
                throw new RuntimeException('Aksi tidak valid untuk data ini.');
            }
            $db->update('vehicle_import_pending', ['status' => $status, 'resolved_vehicle_id' => $vehicleId, 'resolved_note' => $note !== '' ? $note : null, 'resolved_by' => currentUserId(), 'resolved_at' => date('Y-m-d H:i:s')], 'id = :pk', ['pk' => (int) $p['id']]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (!($e instanceof RuntimeException)) {
                error_log('Kendaraan resolvePending error: ' . $e->getMessage());
            }
            setFlash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal memproses data.');
            $this->redirect('kendaraan', 'pending');
        }
        $this->logAct('kendaraan', 'update', "Impor menunggu konfirmasi #{$p['id']} ({$p['title']}): {$status}");
        setFlash('success', 'Data menunggu konfirmasi diproses.');
        $this->redirect('kendaraan', 'pending');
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
        $vname = $this->str('vehicle_name', 150);
        $owner = $this->str('owner_name', 150);
        $location = $this->str('location', 150);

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
            'vehicle_name' => $vname !== '' ? $vname : null,
            'owner_name' => $owner !== '' ? $owner : null,
            'location' => $location !== '' ? $location : null,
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
