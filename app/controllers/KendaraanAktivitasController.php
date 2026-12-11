<?php
require_once ROOT_PATH . '/app/controllers/KendaraanBaseController.php';
require_once ROOT_PATH . '/app/models/VehicleActivity.php';
require_once ROOT_PATH . '/app/models/VehicleService.php';
require_once ROOT_PATH . '/app/models/VehicleRenewal.php';
require_once ROOT_PATH . '/app/models/VehicleHandover.php';
require_once ROOT_PATH . '/app/models/VehicleTax.php';

/**
 * Aktivitas Kendaraan -- SATU menu & satu halaman daftar untuk tiga kategori: Servis Kendaraan, Perpanjangan Surat/Pajak,
 * Serah Terima Surat. Kategori dipilih di dalam form Tambah Aktivitas (form berubah dinamis di browser; di server hanya
 * field milik kategori terpilih yang dibaca & disimpan, field kategori lain DIABAIKAN).
 *
 * Penyimpanan: satu baris identitas di vehicle_activities + satu baris rinci di tabel kategori (vehicle_services /
 * vehicle_renewals / vehicle_handovers) lewat activity_id, semuanya satu transaksi. Aturan bisnis tiap kategori tidak
 * berubah: servis memengaruhi status kendaraan (VehicleService + recomputeStatus); perpanjangan memperbarui tanggal
 * berakhir di master + menutup pengingat pajak lama (VehicleRenewal::renew); serah terima surat hanya mencatat.
 *
 * Ubah: kategori & kendaraan terkunci. Perpanjangan hanya boleh mengubah nominal/keterangan/berkas (tanggal & jenis
 * sudah memengaruhi master -> riwayat tidak ditimpa). Hapus (lunak): servis & serah terima; perpanjangan tidak.
 * Gerbang izin: 'kendaraan_aktivitas' (view / create / edit / delete).
 */
class KendaraanAktivitasController extends KendaraanBaseController
{
    private VehicleActivity $model;

    private const SERVICE_PHOTO_FIELDS = [
        'photos_sebelum' => 'sebelum',
        'photos_proses' => 'proses',
        'photos_setelah' => 'setelah',
        'photos_nota' => 'nota',
    ];
    public const KIND_LABELS = ['sebelum' => 'Sebelum Servis', 'proses' => 'Proses Servis', 'setelah' => 'Setelah Servis', 'nota' => 'Nota / Bukti Bayar'];

    public function __construct()
    {
        parent::__construct();
        Middleware::requirePermission('kendaraan_aktivitas', 'view');
        $this->model = new VehicleActivity();
    }

    // =================== Daftar ===================

    public function index()
    {
        $filters = [
            'category' => is_string($_GET['category'] ?? null) && isset(VehicleActivity::CATEGORIES[$_GET['category']]) ? $_GET['category'] : '',
            'vehicle_id' => (int) ($_GET['vehicle_id'] ?? 0),
            'q' => is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '',
            'date_from' => (is_string($_GET['date_from'] ?? null) && isValidDateString($_GET['date_from'])) ? $_GET['date_from'] : '',
            'date_to' => (is_string($_GET['date_to'] ?? null) && isValidDateString($_GET['date_to'])) ? $_GET['date_to'] : '',
        ];
        $total = $this->model->countFiltered($filters);
        $pg = paginationInfo($total, (int) ($_GET['page'] ?? 1), 20);
        $this->view('kendaraan_aktivitas/list', [
            'pageTitle' => 'Aktivitas Kendaraan',
            'rows' => $this->model->listPaginated($filters, $pg['perPage'], $pg['offset']),
            'filters' => $filters,
            'pagination' => $pg,
            'baseQuery' => http_build_query(array_filter(['module' => 'kendaraan_aktivitas'] + $filters)),
            'vehicles' => (new Vehicle())->options(null, true),
        ]);
    }

    // =================== Tambah ===================

    public function create()
    {
        Middleware::requirePermission('kendaraan_aktivitas', 'create');
        $cat = is_string($_GET['category'] ?? null) && isset(VehicleActivity::CATEGORIES[$_GET['category']]) ? $_GET['category'] : '';
        $this->renderForm('create', null, ['category' => $cat, 'vehicle_id' => (string) (int) ($_GET['vehicle_id'] ?? 0)]);
    }

    public function store()
    {
        Middleware::requirePermission('kendaraan_aktivitas', 'create');
        $this->requirePost('kendaraan_aktivitas');

        $cat = $this->str('category', 20);
        if (!isset(VehicleActivity::CATEGORIES[$cat])) {
            setFlash('error', 'Pilih kategori aktivitas terlebih dahulu.');
            $this->renderForm('create', null, $_POST);
            return;
        }
        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
        $vehicle = $vehicleId ? (new Vehicle())->find($vehicleId) : null;
        $errors = [];
        if (!$vehicle) {
            $errors[] = 'Pilih kendaraan dari Data Kendaraan.';
        }
        // Validasi & kumpulkan HANYA field kategori terpilih.
        $data = [];
        $extra = [];
        $errors = array_merge($errors, $this->collectFor($cat, null, $vehicle, $data, $extra));
        if ($errors) {
            setFlash('error', implode(' ', $errors));
            $this->renderForm('create', null, $_POST, $extra['items'] ?? []);
            return;
        }

        $uploaded = [];
        try {
            $uploaded = $this->uploadFor($cat, $extra);
        } catch (RuntimeException $e) {
            setFlash('error', $e->getMessage());
            $this->renderForm('create', null, $_POST, $extra['items'] ?? []);
            return;
        }

        $pdo = getPDO();
        try {
            $pdo->beginTransaction();
            $aid = $this->model->createHeader($cat, $vehicleId);
            $detailId = $this->saveNew($cat, $aid, $vehicleId, $data, $extra, $uploaded);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->cleanup($this->uploadedPaths($uploaded));
            if (!($e instanceof RuntimeException)) {
                error_log('KendaraanAktivitas store error: ' . $e->getMessage());
            }
            setFlash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal menyimpan aktivitas. Silakan coba lagi.');
            $this->renderForm('create', null, $_POST, $extra['items'] ?? []);
            return;
        }
        $label = VehicleActivity::categoryLabel($cat);
        $this->logAct('kendaraan_aktivitas', 'create', "Aktivitas {$label} #{$aid} kendaraan {$vehicle['plate_number']} (detail #{$detailId})");
        setFlash('success', "Aktivitas {$label} berhasil disimpan." . $this->createNote($cat, $data));
        $this->redirect('kendaraan_aktivitas', 'detail', ['id' => $aid]);
    }

    // =================== Ubah ===================

    public function edit()
    {
        Middleware::requirePermission('kendaraan_aktivitas', 'edit');
        $a = $this->load();
        $this->renderForm('edit', $a, null);
    }

    public function update()
    {
        Middleware::requirePermission('kendaraan_aktivitas', 'edit');
        $a = $this->load();
        $aid = (int) $a['id'];
        $cat = $a['category'];
        $this->requirePost('kendaraan_aktivitas');

        $vehicle = (new Vehicle())->find((int) $a['vehicle_id']);
        $data = [];
        $extra = [];
        $errors = $this->collectFor($cat, $a, $vehicle, $data, $extra);
        if ($errors) {
            setFlash('error', implode(' ', $errors));
            $this->renderForm('edit', $a, $_POST, $extra['items'] ?? []);
            return;
        }
        $uploaded = [];
        try {
            $uploaded = $this->uploadFor($cat, $extra);
        } catch (RuntimeException $e) {
            setFlash('error', $e->getMessage());
            $this->renderForm('edit', $a, $_POST, $extra['items'] ?? []);
            return;
        }

        $delFiles = [];
        $pdo = getPDO();
        try {
            $pdo->beginTransaction();
            $delFiles = $this->saveEdit($cat, $a, $data, $extra, $uploaded);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->cleanup($this->uploadedPaths($uploaded));
            if (!($e instanceof RuntimeException)) {
                error_log('KendaraanAktivitas update error: ' . $e->getMessage());
            }
            setFlash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal menyimpan perubahan aktivitas.');
            $this->renderForm('edit', $a, $_POST, $extra['items'] ?? []);
            return;
        }
        $this->cleanup($delFiles);
        $this->logAct('kendaraan_aktivitas', 'update', 'Aktivitas ' . VehicleActivity::categoryLabel($cat) . " #{$aid} diubah");
        setFlash('success', 'Aktivitas diperbarui.');
        $this->redirect('kendaraan_aktivitas', 'detail', ['id' => $aid]);
    }

    // =================== Detail, selesai, hapus ===================

    public function detail()
    {
        $a = $this->load();
        $vm = new Vehicle();
        $view = ['pageTitle' => 'Detail Aktivitas', 'a' => $a, 'vehicle' => $vm->find((int) $a['vehicle_id'])];
        switch ($a['category']) {
            case VehicleActivity::SERVIS:
                $sm = new VehicleService();
                $view['s'] = $sm->findFull((int) $a['service_id']);
                $view['items'] = $sm->items((int) $a['service_id']);
                $view['photos'] = $vm->serviceAttachments((int) $a['service_id']);
                break;
            case VehicleActivity::PERPANJANGAN:
                $view['r'] = (new VehicleRenewal())->findFull((int) $a['renewal_id']);
                break;
            default:
                $hm = new VehicleHandover();
                $view['h'] = $hm->find((int) $a['handover_id']);
                $view['files'] = $hm->attachments((int) $a['handover_id']);
        }
        $this->view('kendaraan_aktivitas/detail', $view);
    }

    /** Tandai servis (kategori servis) selesai. */
    public function finish()
    {
        Middleware::requirePermission('kendaraan_aktivitas', 'edit');
        $a = $this->load();
        $aid = (int) $a['id'];
        $this->requirePost('kendaraan_aktivitas');
        if ($a['category'] !== VehicleActivity::SERVIS) {
            setFlash('error', 'Hanya aktivitas Servis yang dapat ditandai selesai.');
            $this->redirect('kendaraan_aktivitas', 'detail', ['id' => $aid]);
        }
        $d = $this->date('finished_date') ?: date('Y-m-d');
        try {
            (new VehicleService())->finish((int) $a['service_id'], $d);
        } catch (RuntimeException $e) {
            setFlash('error', $e->getMessage());
            $this->redirect('kendaraan_aktivitas', 'detail', ['id' => $aid]);
        } catch (Throwable $e) {
            error_log('KendaraanAktivitas finish error: ' . $e->getMessage());
            setFlash('error', 'Gagal menandai servis selesai.');
            $this->redirect('kendaraan_aktivitas', 'detail', ['id' => $aid]);
        }
        $status = (new Vehicle())->find((int) $a['vehicle_id'])['status'] ?? '';
        $this->logAct('kendaraan_aktivitas', 'complete', "Servis (aktivitas #{$aid}) selesai ({$d}); status kendaraan: {$status}");
        setFlash('success', 'Servis ditandai selesai. Status kendaraan sekarang: ' . Vehicle::statusLabel($status) . '.');
        $this->redirect('kendaraan_aktivitas', 'detail', ['id' => $aid]);
    }

    public function delete()
    {
        Middleware::requirePermission('kendaraan_aktivitas', 'delete');
        $a = $this->load();
        $aid = (int) $a['id'];
        $this->requirePost('kendaraan_aktivitas');
        if ($a['category'] === VehicleActivity::PERPANJANGAN) {
            setFlash('error', 'Perpanjangan tidak dapat dihapus: riwayat masa berlaku hanya bertambah (tanggal berakhir di Data Kendaraan sudah mengikutinya).');
            $this->redirect('kendaraan_aktivitas', 'detail', ['id' => $aid]);
        }
        $pdo = getPDO();
        try {
            $pdo->beginTransaction();
            if ($a['category'] === VehicleActivity::SERVIS) {
                (new VehicleService())->softDeleteService((int) $a['service_id']);
            } else {
                (new VehicleHandover())->deleteById((int) $a['handover_id']);
            }
            $this->model->deleteById($aid);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('KendaraanAktivitas delete error: ' . $e->getMessage());
            setFlash('error', 'Gagal menghapus aktivitas.');
            $this->redirect('kendaraan_aktivitas', 'detail', ['id' => $aid]);
        }
        $this->logAct('kendaraan_aktivitas', 'delete', 'Aktivitas ' . VehicleActivity::categoryLabel($a['category']) . " #{$aid} ({$a['plate_number']}) dihapus (data & lampiran tetap tersimpan di database)");
        setFlash('success', 'Aktivitas dihapus dari daftar (data tetap tersimpan sebagai arsip).');
        $this->redirect('kendaraan_aktivitas', 'index');
    }

    // =================== Pembantu umum ===================

    private function load(): array
    {
        $a = $this->model->findFull((int) ($_GET['id'] ?? 0));
        if (!$a) {
            http_response_code(404);
            echo 'Aktivitas tidak ditemukan.';
            exit;
        }
        return $a;
    }

    /**
     * Tampilkan form. $posted = isi kiriman (validasi gagal) atau data awal (tambah). Mode edit tanpa $posted memuat
     * seluruh isian yang tersimpan sesuai kategorinya.
     */
    private function renderForm(string $mode, ?array $a, ?array $posted, array $postedItems = []): void
    {
        $vm = new Vehicle();
        $vehicles = $vm->options(null, false);
        $map = [];
        foreach ($vehicles as $v) {
            $map[(int) $v['id']] = ['plate' => $v['plate_number'], 'model' => Vehicle::modelLabel($v) ?: $v['vehicle_type'], 'tax' => $v['tax_due_date'], 'stnk' => $v['stnk_due_date']];
        }
        $view = [
            'pageTitle' => $mode === 'edit' ? 'Ubah Aktivitas' : 'Tambah Aktivitas',
            'mode' => $mode, 'a' => $a, 'posted' => $posted, 'vehicles' => $vehicles, 'vehicleMap' => $map,
            's' => null, 'items' => $postedItems, 'photos' => [], 'r' => null, 'h' => null, 'files' => [],
        ];
        if ($a) {
            // Kendaraan aktivitas yang sedang diubah harus tetap ada di dropdown walau kini Tidak Aktif.
            if (!isset($map[(int) $a['vehicle_id']]) && ($cur = $vm->find((int) $a['vehicle_id']))) {
                $vehicles[] = $cur;
                $view['vehicles'] = $vehicles;
                $map[(int) $cur['id']] = ['plate' => $cur['plate_number'], 'model' => Vehicle::modelLabel($cur) ?: $cur['vehicle_type'], 'tax' => $cur['tax_due_date'], 'stnk' => $cur['stnk_due_date']];
                $view['vehicleMap'] = $map;
            }
            switch ($a['category']) {
                case VehicleActivity::SERVIS:
                    $sm = new VehicleService();
                    $view['s'] = $sm->findFull((int) $a['service_id']);
                    if (!$postedItems) {
                        $view['items'] = $sm->items((int) $a['service_id']);
                    }
                    $view['photos'] = $vm->serviceAttachments((int) $a['service_id']);
                    break;
                case VehicleActivity::PERPANJANGAN:
                    $view['r'] = (new VehicleRenewal())->findFull((int) $a['renewal_id']);
                    break;
                default:
                    $hm = new VehicleHandover();
                    $view['h'] = $hm->find((int) $a['handover_id']);
                    $view['files'] = $hm->attachments((int) $a['handover_id']);
            }
        }
        $this->view('kendaraan_aktivitas/form', $view);
    }

    private function createNote(string $cat, array $d): string
    {
        if ($cat === VehicleActivity::SERVIS && ($d['status'] ?? '') === VehicleService::PROSES) {
            return ' Kendaraan kini berstatus Sedang Servis.';
        }
        if ($cat === VehicleActivity::PERPANJANGAN) {
            return ' Masa berlaku di Data Kendaraan sudah diperbarui.';
        }
        return '';
    }

    /** @param array<string,mixed> $uploaded @return string[] */
    private function uploadedPaths(array $uploaded): array
    {
        $out = [];
        foreach ($uploaded as $v) {
            if (is_array($v)) {
                foreach ($v as $x) {
                    $out[] = is_array($x) ? ($x['file_path'] ?? null) : $x;
                }
            } else {
                $out[] = $v;
            }
        }
        return array_values(array_filter($out));
    }

    // =================== Validasi + unggah per kategori ===================

    /**
     * Baca & validasi field milik $cat saja. Hasil di $data (kolom tabel rinci) dan $extra (komponen servis dll).
     * @return string[] daftar error
     */
    private function collectFor(string $cat, ?array $current, ?array $vehicle, array &$data, array &$extra): array
    {
        switch ($cat) {
            case VehicleActivity::SERVIS:
                return $this->collectServis($current, $data, $extra);
            case VehicleActivity::PERPANJANGAN:
                return $this->collectPerpanjangan($current, $vehicle, $data, $extra);
            default:
                return $this->collectSerahTerima($current, $data, $extra);
        }
    }

    private function uploadFor(string $cat, array &$extra): array
    {
        $out = [];
        try {
            if ($cat === VehicleActivity::SERVIS) {
                $photos = [];
                foreach (self::SERVICE_PHOTO_FIELDS as $field => $kind) {
                    foreach ($this->uploadMany($field, $kind === 'nota' ? self::DOC_EXT : self::IMG_EXT) as $p) {
                        $photos[] = ['file_path' => $p, 'kind' => $kind, 'caption' => null];
                    }
                }
                $out['photos'] = $photos;
            } elseif ($cat === VehicleActivity::PERPANJANGAN) {
                $out['proof'] = $this->uploadOne('rn_proof');
                $out['new_doc'] = $this->uploadOne('rn_new_doc');
            } else {
                $out['files'] = $this->uploadMany('ho_proofs', self::DOC_EXT);
            }
        } catch (RuntimeException $e) {
            $this->cleanup($this->uploadedPaths($out));
            throw $e;
        }
        return $out;
    }

    private function collectServis(?array $cur, array &$data, array &$extra): array
    {
        $errors = [];
        $date = $this->date('sv_date');
        if ($date === '') {
            $errors[] = 'Tanggal servis wajib diisi dengan benar.';
        }
        $type = $this->str('sv_type', 80);
        if ($type === '') {
            $errors[] = 'Jenis servis wajib diisi.';
        }
        $status = $this->str('sv_status', 10) === VehicleService::PROSES ? VehicleService::PROSES : VehicleService::SELESAI;
        $km = $this->str('sv_km', 9);
        if ($km !== '' && !ctype_digit($km)) {
            $errors[] = 'Kilometer harus berupa angka.';
        }
        $finished = $this->date('sv_finished');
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
        $desc = is_string($_POST['sv_desc'] ?? null) ? mb_substr(trim($_POST['sv_desc']), 0, 3000) : '';
        $notes = is_string($_POST['sv_notes'] ?? null) ? mb_substr(trim($_POST['sv_notes']), 0, 2000) : '';
        $data = [
            'service_date' => $date,
            'service_type' => $type,
            'workshop' => $this->str('sv_workshop', 120) ?: null,
            'odometer_km' => $km !== '' ? (int) $km : null,
            'description' => $desc !== '' ? $desc : null,
            'notes' => $notes !== '' ? $notes : null,
            'status' => $status,
            'finished_date' => $finished !== '' ? $finished : null,
        ];
        $extra['items'] = $items;
        $extra['del_att'] = (isset($_POST['del_att']) && is_array($_POST['del_att'])) ? array_map('intval', $_POST['del_att']) : [];
        return $errors;
    }

    private function collectPerpanjangan(?array $cur, ?array $vehicle, array &$data, array &$extra): array
    {
        $errors = [];
        $amount = parseCurrencyInput($_POST['rn_amount'] ?? '');
        if ($amount < 0 || $amount > 999999999999) {
            $errors[] = 'Nominal tidak valid.';
        }
        $notes = $this->str('rn_notes', 500);
        if ($cur) {
            // Ubah: hanya nominal, keterangan & berkas (jenis dokumen/tanggal sudah memengaruhi Data Kendaraan).
            $data = ['amount' => $amount, 'notes' => $notes !== '' ? $notes : null];
            return $errors;
        }
        if ($vehicle && $vehicle['status'] === Vehicle::TIDAK_AKTIF) {
            $errors[] = 'Kendaraan berstatus Tidak Aktif. Aktifkan kembali dulu bila ingin mencatat perpanjangan.';
        }
        $docType = $this->str('rn_doc_type', 20);
        if (!isset(Vehicle::DOC_TYPES[$docType])) {
            $errors[] = 'Pilih jenis dokumen.';
        }
        $label = $this->str('rn_doc_label', 80);
        if ($docType === 'lainnya' && $label === '') {
            $errors[] = 'Isi nama dokumen untuk jenis "Dokumen Lainnya".';
        }
        $paid = $this->date('rn_paid_date');
        $new = $this->date('rn_new_expiry');
        $prev = $this->date('rn_prev_expiry');
        if ($paid === '') {
            $errors[] = 'Tanggal pengurusan wajib diisi dengan benar.';
        }
        if ($new === '') {
            $errors[] = 'Masa berlaku terbaru wajib diisi dengan benar.';
        }
        if (!empty($_POST['rn_prev_expiry']) && $prev === '') {
            $errors[] = 'Masa berlaku lama tidak valid.';
        }
        if ($vehicle && isset(Vehicle::DOC_TYPES[$docType]) && $prev === '') {
            $col = VehicleRenewal::masterColumn($docType);
            $prev = $col ? (string) ($vehicle[$col] ?? '') : '';
        }
        if ($new !== '' && $prev !== '' && $new <= $prev) {
            $errors[] = 'Masa berlaku terbaru harus lebih baru dari masa berlaku lama.';
        }
        $data = [
            'doc_type' => $docType,
            'doc_label' => $docType === 'lainnya' ? $label : null,
            'paid_date' => $paid,
            'prev_expiry_date' => $prev !== '' ? $prev : null,
            'new_expiry_date' => $new,
            'amount' => $amount,
            'notes' => $notes !== '' ? $notes : null,
        ];
        return $errors;
    }

    private function collectSerahTerima(?array $cur, array &$data, array &$extra): array
    {
        $errors = [];
        $date = $this->date('ho_date');
        if ($date === '') {
            $errors[] = 'Tanggal serah terima wajib diisi dengan benar.';
        }
        $kind = $this->str('ho_doc_type', 60);
        if ($kind === '') {
            $errors[] = 'Jenis dokumen wajib diisi.';
        }
        $name = $this->str('ho_doc_name', 200);
        if ($name === '') {
            $errors[] = 'Nama dokumen wajib diisi.';
        }
        $form = $this->str('ho_doc_form', 10);
        if (!isset(VehicleHandover::FORMS[$form])) {
            $errors[] = 'Pilih status dokumen: Asli atau Salinan.';
        }
        $from = $this->str('ho_from', 150);
        if ($from === '') {
            $errors[] = 'Pihak yang menyerahkan wajib diisi.';
        }
        $to = $this->str('ho_to', 150);
        if ($to === '') {
            $errors[] = 'Pihak yang menerima wajib diisi.';
        }
        $purpose = $this->str('ho_purpose', 255);
        if ($purpose === '') {
            $errors[] = 'Tujuan penyerahan wajib diisi.';
        }
        $notes = is_string($_POST['ho_notes'] ?? null) ? mb_substr(trim($_POST['ho_notes']), 0, 2000) : '';
        $data = [
            'handover_date' => $date,
            'doc_type' => $kind,
            'doc_name' => $name,
            'doc_number' => $this->str('ho_doc_number', 100) ?: null,
            'doc_form' => isset(VehicleHandover::FORMS[$form]) ? $form : 'asli',
            'from_party' => $from,
            'to_party' => $to,
            'purpose' => $purpose,
            'notes' => $notes !== '' ? $notes : null,
        ];
        $extra['del_att'] = (isset($_POST['del_att']) && is_array($_POST['del_att'])) ? array_map('intval', $_POST['del_att']) : [];
        return $errors;
    }

    // =================== Simpan per kategori (di dalam transaksi pemanggil) ===================

    private function saveNew(string $cat, int $aid, int $vehicleId, array $data, array $extra, array $uploaded): int
    {
        switch ($cat) {
            case VehicleActivity::SERVIS:
                return (new VehicleService())->createService($data + ['vehicle_id' => $vehicleId, 'activity_id' => $aid], $extra['items'], $uploaded['photos'] ?? []);
            case VehicleActivity::PERPANJANGAN:
                return (new VehicleRenewal())->renew($vehicleId, $data + ['activity_id' => $aid, 'proof_file' => $uploaded['proof'] ?? null, 'new_doc_file' => $uploaded['new_doc'] ?? null]);
            default:
                return (new VehicleHandover())->createHandover($data + ['vehicle_id' => $vehicleId, 'activity_id' => $aid], $uploaded['files'] ?? []);
        }
    }

    /** @return string[] berkas lama yang harus dihapus dari disk setelah commit */
    private function saveEdit(string $cat, array $a, array $data, array $extra, array $uploaded): array
    {
        $vm = new Vehicle();
        $del = [];
        switch ($cat) {
            case VehicleActivity::SERVIS:
                $sid = (int) $a['service_id'];
                (new VehicleService())->updateService($sid, $data, $extra['items'], $uploaded['photos'] ?? []);
                foreach ($extra['del_att'] as $attId) {
                    $att = $vm->findAttachment($attId);
                    if ($att && (int) $att['service_id'] === $sid) {
                        $vm->deleteAttachment($attId);
                        $del[] = $att['file_path'];
                    }
                }
                return $del;
            case VehicleActivity::PERPANJANGAN:
                $rm = new VehicleRenewal();
                $rid = (int) $a['renewal_id'];
                $old = $rm->find($rid);
                $upd = $data;
                if (!empty($uploaded['proof'])) {
                    $upd['proof_file'] = $uploaded['proof'];
                    $del[] = $old['proof_file'] ?? null;
                }
                if (!empty($uploaded['new_doc'])) {
                    $upd['new_doc_file'] = $uploaded['new_doc'];
                    $del[] = $old['new_doc_file'] ?? null;
                }
                $rm->updateById($rid, $upd);
                return array_values(array_filter($del));
            default:
                $hm = new VehicleHandover();
                $hid = (int) $a['handover_id'];
                $hm->updateHandover($hid, $data, $uploaded['files'] ?? []);
                foreach ($extra['del_att'] as $attId) {
                    $att = $vm->findAttachment($attId);
                    if ($att && (int) $att['handover_id'] === $hid) {
                        $vm->deleteAttachment($attId);
                        $del[] = $att['file_path'];
                    }
                }
                return $del;
        }
    }
}
