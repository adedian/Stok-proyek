<?php
require_once ROOT_PATH . '/app/controllers/KendaraanBaseController.php';
require_once ROOT_PATH . '/app/models/VehicleService.php';

/**
 * Servis Kendaraan -- form servis (kendaraan dari master, jenis, bengkel, km, keluhan/pekerjaan, komponen + biaya per
 * komponen, total otomatis, catatan), unggah BANYAK foto (sebelum / proses / setelah / nota), riwayat per kendaraan dengan
 * filter kendaraan & periode. Status kendaraan: "Sedang Servis" selama servis berstatus Proses, kembali Tersedia setelah
 * selesai bila tidak ada aktivitas lain (VehicleService + Vehicle::recomputeStatus).
 * Gerbang izin: 'kendaraan_servis' (view / create / edit / delete).
 */
class KendaraanServisController extends KendaraanBaseController
{
    private VehicleService $model;

    private const PHOTO_FIELDS = [
        'photos_sebelum' => 'sebelum',
        'photos_proses' => 'proses',
        'photos_setelah' => 'setelah',
        'photos_nota' => 'nota',
    ];
    public const KIND_LABELS = ['sebelum' => 'Sebelum Servis', 'proses' => 'Proses Servis', 'setelah' => 'Setelah Servis', 'nota' => 'Nota / Bukti Bayar'];

    public function __construct()
    {
        parent::__construct();
        Middleware::requirePermission('kendaraan_servis', 'view');
        $this->model = new VehicleService();
    }

    // =================== Daftar / riwayat ===================

    public function index()
    {
        $filters = [
            'vehicle_id' => (int) ($_GET['vehicle_id'] ?? 0),
            'status' => is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '',
            'q' => is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',
            'date_from' => (is_string($_GET['date_from'] ?? null) && isValidDateString($_GET['date_from'])) ? $_GET['date_from'] : '',
            'date_to' => (is_string($_GET['date_to'] ?? null) && isValidDateString($_GET['date_to'])) ? $_GET['date_to'] : '',
        ];
        $total = $this->model->countFiltered($filters);
        $pg = paginationInfo($total, (int) ($_GET['page'] ?? 1));
        $this->view('kendaraan_servis/list', [
            'pageTitle' => 'Servis Kendaraan',
            'rows' => $this->model->listPaginated($filters, $pg['perPage'], $pg['offset']),
            'totalCost' => $this->model->totalCostFiltered($filters),
            'filters' => $filters,
            'pagination' => $pg,
            'baseQuery' => http_build_query(array_filter(['module' => 'kendaraan_servis'] + $filters)),
            'vehicles' => (new Vehicle())->options(null, true),
        ]);
    }

    // =================== Tambah ===================

    public function create()
    {
        Middleware::requirePermission('kendaraan_servis', 'create');
        $this->renderForm('create', null, [], null);
    }

    public function store()
    {
        Middleware::requirePermission('kendaraan_servis', 'create');
        $this->requirePost('kendaraan_servis');
        [$data, $items, $errors] = $this->collect(null);
        if ($errors) {
            setFlash('error', implode(' ', $errors));
            $this->renderForm('create', null, $items, $_POST);
            return;
        }
        try {
            $photos = $this->uploadPhotos();
        } catch (RuntimeException $e) {
            setFlash('error', $e->getMessage());
            $this->renderForm('create', null, $items, $_POST);
            return;
        }
        try {
            $id = $this->model->createService($data, $items, $photos);
        } catch (RuntimeException $e) {
            $this->cleanup(array_column($photos, 'file_path'));
            setFlash('error', $e->getMessage());
            $this->renderForm('create', null, $items, $_POST);
            return;
        } catch (Throwable $e) {
            $this->cleanup(array_column($photos, 'file_path'));
            error_log('KendaraanServis store error: ' . $e->getMessage());
            setFlash('error', 'Gagal menyimpan servis. Silakan coba lagi.');
            $this->renderForm('create', null, $items, $_POST);
            return;
        }
        $this->logAct('kendaraan_servis', 'create', "Servis #{$id} kendaraan #{$data['vehicle_id']} ({$data['service_type']}), " . count($items) . ' komponen, ' . count($photos) . ' foto');
        setFlash('success', 'Servis berhasil disimpan' . ($data['status'] === VehicleService::PROSES ? '. Kendaraan kini berstatus Sedang Servis.' : '.'));
        $this->redirect('kendaraan_servis', 'detail', ['id' => $id]);
    }

    // =================== Ubah ===================

    public function edit()
    {
        Middleware::requirePermission('kendaraan_servis', 'edit');
        $s = $this->load();
        $this->renderForm('edit', $s, $this->model->items((int) $s['id']), null);
    }

    public function update()
    {
        Middleware::requirePermission('kendaraan_servis', 'edit');
        $s = $this->load();
        $id = (int) $s['id'];
        $this->requirePost('kendaraan_servis');
        [$data, $items, $errors] = $this->collect($s);
        if ($errors) {
            setFlash('error', implode(' ', $errors));
            $this->renderForm('edit', $s, $items, $_POST);
            return;
        }
        try {
            $photos = $this->uploadPhotos();
        } catch (RuntimeException $e) {
            setFlash('error', $e->getMessage());
            $this->renderForm('edit', $s, $items, $_POST);
            return;
        }
        // Foto lama yang dicentang hapus (hanya milik servis ini)
        $delFiles = [];
        $delIds = (isset($_POST['del_att']) && is_array($_POST['del_att'])) ? array_map('intval', $_POST['del_att']) : [];
        $vm = new Vehicle();
        try {
            $pdo = getPDO();
            $pdo->beginTransaction();
            $this->model->updateService($id, $data, $items, $photos);
            foreach ($delIds as $aid) {
                $att = $vm->findAttachment($aid);
                if ($att && (int) $att['service_id'] === $id) {
                    $vm->deleteAttachment($aid);
                    $delFiles[] = $att['file_path'];
                }
            }
            $pdo->commit();
        } catch (RuntimeException $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->cleanup(array_column($photos, 'file_path'));
            setFlash('error', $e->getMessage());
            $this->renderForm('edit', $s, $items, $_POST);
            return;
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->cleanup(array_column($photos, 'file_path'));
            error_log('KendaraanServis update error: ' . $e->getMessage());
            setFlash('error', 'Gagal menyimpan perubahan servis.');
            $this->renderForm('edit', $s, $items, $_POST);
            return;
        }
        $this->cleanup($delFiles);
        $this->logAct('kendaraan_servis', 'update', "Servis #{$id} diubah");
        setFlash('success', 'Data servis diperbarui.');
        $this->redirect('kendaraan_servis', 'detail', ['id' => $id]);
    }

    // =================== Detail, selesai, hapus ===================

    public function detail()
    {
        $s = $this->load();
        $id = (int) $s['id'];
        $this->view('kendaraan_servis/detail', [
            'pageTitle' => 'Detail Servis',
            's' => $s,
            'items' => $this->model->items($id),
            'photos' => (new Vehicle())->serviceAttachments($id),
        ]);
    }

    public function finish()
    {
        Middleware::requirePermission('kendaraan_servis', 'edit');
        $s = $this->load();
        $id = (int) $s['id'];
        $this->requirePost('kendaraan_servis');
        $d = $this->date('finished_date') ?: date('Y-m-d');
        try {
            $this->model->finish($id, $d);
        } catch (RuntimeException $e) {
            setFlash('error', $e->getMessage());
            $this->redirect('kendaraan_servis', 'detail', ['id' => $id]);
        } catch (Throwable $e) {
            error_log('KendaraanServis finish error: ' . $e->getMessage());
            setFlash('error', 'Gagal menandai servis selesai.');
            $this->redirect('kendaraan_servis', 'detail', ['id' => $id]);
        }
        $status = (new Vehicle())->find((int) $s['vehicle_id'])['status'] ?? '';
        $this->logAct('kendaraan_servis', 'complete', "Servis #{$id} selesai ({$d}); status kendaraan: {$status}");
        setFlash('success', 'Servis ditandai selesai. Status kendaraan sekarang: ' . Vehicle::statusLabel($status) . '.');
        $this->redirect('kendaraan_servis', 'detail', ['id' => $id]);
    }

    public function delete()
    {
        Middleware::requirePermission('kendaraan_servis', 'delete');
        $s = $this->load();
        $id = (int) $s['id'];
        $this->requirePost('kendaraan_servis');
        try {
            $this->model->softDeleteService($id);
        } catch (Throwable $e) {
            error_log('KendaraanServis delete error: ' . $e->getMessage());
            setFlash('error', 'Gagal menghapus servis.');
            $this->redirect('kendaraan_servis', 'detail', ['id' => $id]);
        }
        $this->logAct('kendaraan_servis', 'delete', "Servis #{$id} ({$s['plate_number']}) dihapus (data & foto tetap tersimpan di database)");
        setFlash('success', 'Servis dihapus dari daftar (data tetap tersimpan sebagai arsip).');
        $this->redirect('kendaraan_servis', 'index');
    }

    // =================== Pembantu ===================

    private function load(): array
    {
        $s = $this->model->findFull((int) ($_GET['id'] ?? 0));
        if (!$s) {
            http_response_code(404);
            echo 'Data servis tidak ditemukan.';
            exit;
        }
        return $s;
    }

    private function renderForm(string $mode, ?array $s, array $items, ?array $posted): void
    {
        $vm = new Vehicle();
        $this->view('kendaraan_servis/form', [
            'pageTitle' => $mode === 'edit' ? 'Ubah Servis' : 'Catat Servis Kendaraan',
            'mode' => $mode,
            's' => $s,
            'items' => $items,
            'posted' => $posted,
            'vehicles' => $vm->options(null, false),
            'preselect' => (int) ($posted['vehicle_id'] ?? ($s['vehicle_id'] ?? ($_GET['vehicle_id'] ?? 0))),
            'photos' => $s ? $vm->serviceAttachments((int) $s['id']) : [],
        ]);
    }

    /** @return array<int,array{file_path:string,kind:string,caption:?string}> */
    private function uploadPhotos(): array
    {
        $out = [];
        try {
            foreach (self::PHOTO_FIELDS as $field => $kind) {
                foreach ($this->uploadMany($field, $kind === 'nota' ? self::DOC_EXT : self::IMG_EXT) as $p) {
                    $out[] = ['file_path' => $p, 'kind' => $kind, 'caption' => null];
                }
            }
        } catch (RuntimeException $e) {
            $this->cleanup(array_column($out, 'file_path'));
            throw $e;
        }
        return $out;
    }

    /** @return array{0:array,1:array,2:string[]} [header, komponen, error] */
    private function collect(?array $current): array
    {
        $errors = [];
        $vehicleId = $current ? (int) $current['vehicle_id'] : (int) ($_POST['vehicle_id'] ?? 0);
        $vehicle = $vehicleId ? (new Vehicle())->find($vehicleId) : null;
        if (!$vehicle) {
            $errors[] = 'Pilih kendaraan dari Data Kendaraan.';
        }
        $date = $this->date('service_date');
        if ($date === '') {
            $errors[] = 'Tanggal servis wajib diisi dengan benar.';
        }
        $type = $this->str('service_type', 80);
        if ($type === '') {
            $errors[] = 'Jenis servis wajib diisi.';
        }
        $status = $this->str('status', 10) === VehicleService::PROSES ? VehicleService::PROSES : VehicleService::SELESAI;
        $km = $this->str('odometer_km', 9);
        if ($km !== '' && !ctype_digit($km)) {
            $errors[] = 'Kilometer harus berupa angka.';
        }
        $finished = $this->date('finished_date');
        if ($status === VehicleService::SELESAI) {
            $finished = $finished ?: $date;
            if ($finished !== '' && $date !== '' && $finished < $date) {
                $errors[] = 'Tanggal selesai tidak boleh lebih awal dari tanggal servis.';
            }
        } else {
            $finished = '';
        }

        $names = (isset($_POST['part_name']) && is_array($_POST['part_name'])) ? array_values($_POST['part_name']) : [];
        $qtys = (isset($_POST['part_qty']) && is_array($_POST['part_qty'])) ? array_values($_POST['part_qty']) : [];
        $costs = (isset($_POST['part_cost']) && is_array($_POST['part_cost'])) ? array_values($_POST['part_cost']) : [];
        $items = [];
        foreach ($names as $i => $nm) {
            $nm = is_string($nm) ? mb_substr(trim($nm), 0, 150) : '';
            $costRaw = is_string($costs[$i] ?? null) ? $costs[$i] : '';
            $qtyRaw = is_string($qtys[$i] ?? null) ? $qtys[$i] : '';
            $cost = parseCurrencyInput($costRaw);
            if ($nm === '' && $cost <= 0) {
                continue;
            }
            if ($nm === '') {
                $errors[] = 'Baris komponen ' . ($i + 1) . ': nama komponen wajib diisi.';
                continue;
            }
            $qty = $qtyRaw === '' ? 1.0 : parseQtyInput($qtyRaw);
            if ($qty <= 0 || $qty > 99999) {
                $errors[] = "Komponen \"{$nm}\": jumlah tidak valid.";
                continue;
            }
            if ($cost < 0 || $cost > VehicleService::MAX_COST) {
                $errors[] = "Komponen \"{$nm}\": biaya tidak valid.";
                continue;
            }
            $items[] = ['part_name' => $nm, 'qty' => $qty, 'cost' => $cost, 'part_cost_raw' => $costRaw];
            if (count($items) > 100) {
                $errors[] = 'Terlalu banyak komponen (maksimal 100).';
                break;
            }
        }
        $desc = is_string($_POST['description'] ?? null) ? mb_substr(trim($_POST['description']), 0, 3000) : '';
        $notes = is_string($_POST['notes'] ?? null) ? mb_substr(trim($_POST['notes']), 0, 2000) : '';

        $data = [
            'vehicle_id' => $vehicleId,
            'service_date' => $date,
            'service_type' => $type,
            'workshop' => $this->str('workshop', 120) ?: null,
            'odometer_km' => $km !== '' ? (int) $km : null,
            'description' => $desc !== '' ? $desc : null,
            'notes' => $notes !== '' ? $notes : null,
            'status' => $status,
            'finished_date' => $finished !== '' ? $finished : null,
        ];
        if ($current) {
            unset($data['vehicle_id']); // kendaraan servis tidak bisa dipindah
        }
        return [$data, $items, $errors];
    }
}
