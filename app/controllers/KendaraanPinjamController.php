<?php
require_once ROOT_PATH . '/app/controllers/KendaraanBaseController.php';
require_once ROOT_PATH . '/app/models/VehicleLoan.php';

/**
 * Peminjaman Kendaraan -- data peminjaman + checklist serah terima (16 item baku + baris bebas s/d 25, Baik/Rusak +
 * keterangan), penanda kerusakan pada ilustrasi, foto kondisi, tanda tangan digital 2 pihak, cetak "CHECKLIST SERAH
 * TERIMA KENDARAAN" (acuan GRANDMAX1.pdf), serta pengembalian (checklist pengembalian + dokumentasi).
 *
 * Gerbang izin: 'kendaraan_pinjam' (view / create / return / print). Satu kendaraan = maksimal SATU peminjaman aktif:
 * ditegakkan di VehicleLoan::createHandover() (SELECT ... FOR UPDATE + UNIQUE di DB).
 */
class KendaraanPinjamController extends KendaraanBaseController
{
    private VehicleLoan $model;

    public function __construct()
    {
        parent::__construct();
        Middleware::requirePermission('kendaraan_pinjam', 'view');
        $this->model = new VehicleLoan();
    }

    // =================== Daftar ===================

    public function index()
    {
        $vm = new Vehicle();
        $filters = [
            'q' => is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',
            'status' => is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '',
            'vehicle_id' => (int) ($_GET['vehicle_id'] ?? 0),
            'date_from' => (is_string($_GET['date_from'] ?? null) && isValidDateString($_GET['date_from'])) ? $_GET['date_from'] : '',
            'date_to' => (is_string($_GET['date_to'] ?? null) && isValidDateString($_GET['date_to'])) ? $_GET['date_to'] : '',
        ];
        $total = $this->model->countFiltered($filters);
        $pg = paginationInfo($total, (int) ($_GET['page'] ?? 1));
        $this->view('kendaraan_pinjam/list', [
            'pageTitle' => 'Peminjaman Kendaraan',
            'rows' => $this->model->listPaginated($filters, $pg['perPage'], $pg['offset']),
            'filters' => $filters,
            'pagination' => $pg,
            'baseQuery' => http_build_query(array_filter(['module' => 'kendaraan_pinjam'] + $filters)),
            'vehicles' => $vm->options(null, true),
            'today' => date('Y-m-d'),
        ]);
    }

    // =================== Peminjaman baru ===================

    public function create()
    {
        Middleware::requirePermission('kendaraan_pinjam', 'create');
        $this->renderForm(null, []);
    }

    public function store()
    {
        Middleware::requirePermission('kendaraan_pinjam', 'create');
        $this->requirePost('kendaraan_pinjam');

        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
        $vm = new Vehicle();
        $vehicle = $vehicleId ? $vm->find($vehicleId) : null;
        $errors = [];
        if (!$vehicle) {
            $errors[] = 'Pilih kendaraan dari Data Kendaraan.';
        } else {
            // Pemeriksaan awal (pesan cepat); pemeriksaan MENGIKAT dilakukan lagi di dalam transaksi dengan kunci baris.
            try {
                VehicleLoan::assertBorrowable($vehicle, $this->model->activeLoanOf($vehicleId));
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }

        $borrower = $this->str('borrower_name', 120);
        $start = $this->date('start_date');
        $end = $this->date('end_date');
        if ($borrower === '') {
            $errors[] = 'Nama peminjam wajib diisi.';
        }
        if ($start === '' || $end === '') {
            $errors[] = 'Tanggal mulai dan selesai pemakaian wajib diisi dengan benar.';
        } elseif ($end < $start) {
            $errors[] = 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.';
        }
        [$checks, $checkErrors] = $this->collectChecks(null);
        $errors = array_merge($errors, $checkErrors);
        $hDate = $this->date('handover_date') ?: date('Y-m-d');

        if ($errors) {
            setFlash('error', implode(' ', $errors));
            $this->renderForm($vehicle ?: null, $_POST);
            return;
        }

        $uploaded = [];
        try {
            $signCompany = $this->saveSignature('sign_company_data');
            $signBorrower = $this->saveSignature('sign_borrower_data');
            $uploaded = array_filter([$signCompany, $signBorrower]);
            $photoPaths = $this->uploadMany('photos');
            $uploaded = array_merge($uploaded, $photoPaths);
        } catch (RuntimeException $e) {
            $this->cleanup($uploaded);
            setFlash('error', $e->getMessage());
            $this->renderForm($vehicle, $_POST);
            return;
        }

        $captions = $_POST['photo_caption'] ?? '';
        $photos = [];
        foreach ($photoPaths as $p) {
            $photos[] = ['file_path' => $p, 'caption' => is_string($captions) ? mb_substr(trim($captions), 0, 150) : null];
        }

        try {
            $id = $this->model->createHandover($vehicleId, [
                'borrower_name' => $borrower,
                'start_date' => $start,
                'end_date' => $end,
                'usage_period' => VehicleLoan::usagePeriod($start, $end),
                'purpose' => $this->str('purpose', 255) ?: null,
                'handover_notes' => is_string($_POST['handover_notes'] ?? null) ? (mb_substr(trim($_POST['handover_notes']), 0, 2000) ?: null) : null,
                'handover_place' => $this->str('handover_place', 60) ?: 'Surabaya',
                'handover_date' => $hDate,
                'handover_marks' => $this->marksJson('handover_marks'),
                'sign_company_name' => $this->str('sign_company_name', 120) ?: null,
                'sign_company_file' => $signCompany,
                'sign_borrower_file' => $signBorrower,
            ], $checks, $photos);
        } catch (RuntimeException $e) {
            $this->cleanup($uploaded);
            setFlash('error', $e->getMessage());
            $this->renderForm($vehicle, $_POST);
            return;
        } catch (Throwable $e) {
            $this->cleanup($uploaded);
            error_log('KendaraanPinjam store error: ' . $e->getMessage());
            $dup = ($e instanceof PDOException && ($e->errorInfo[1] ?? 0) === 1062);
            setFlash('error', $dup ? "Kendaraan {$vehicle['plate_number']} baru saja dipinjam oleh pengguna lain." : 'Gagal menyimpan peminjaman. Silakan coba lagi.');
            $this->renderForm($vehicle, $_POST);
            return;
        }

        $code = VehicleLoan::code(['id' => $id]);
        $this->logAct('kendaraan_pinjam', 'create', "Peminjaman {$code} (#{$id}): {$vehicle['plate_number']} oleh {$borrower}, {$start} s/d {$end}");
        setFlash('success', "Peminjaman {$code} tersimpan. Kendaraan {$vehicle['plate_number']} kini berstatus Sedang Dipinjam.");
        $this->redirect('kendaraan_pinjam', 'detail', ['id' => $id]);
    }

    // =================== Detail ===================

    public function detail()
    {
        $loan = $this->load();
        $id = (int) $loan['id'];
        $this->view('kendaraan_pinjam/detail', [
            'pageTitle' => 'Detail Peminjaman',
            'loan' => $loan,
            'handoverChecks' => $this->model->checks($id, VehicleLoan::PHASE_HANDOVER),
            'returnChecks' => $this->model->checks($id, VehicleLoan::PHASE_RETURN),
            'handoverPhotos' => (new Vehicle())->loanAttachments($id, VehicleLoan::PHASE_HANDOVER),
            'returnPhotos' => (new Vehicle())->loanAttachments($id, VehicleLoan::PHASE_RETURN),
            'today' => date('Y-m-d'),
        ]);
    }

    // =================== Pengembalian ===================

    public function kembali()
    {
        Middleware::requirePermission('kendaraan_pinjam', 'return');
        $loan = $this->load();
        if ($loan['status'] !== VehicleLoan::AKTIF) {
            setFlash('warning', 'Peminjaman ini sudah dikembalikan.');
            $this->redirect('kendaraan_pinjam', 'detail', ['id' => (int) $loan['id']]);
        }
        $this->renderReturnForm($loan, null);
    }

    public function kembaliStore()
    {
        Middleware::requirePermission('kendaraan_pinjam', 'return');
        $loan = $this->load();
        $id = (int) $loan['id'];
        $this->requirePost('kendaraan_pinjam');
        if ($loan['status'] !== VehicleLoan::AKTIF) {
            setFlash('warning', 'Peminjaman ini sudah dikembalikan.');
            $this->redirect('kendaraan_pinjam', 'detail', ['id' => $id]);
        }

        $errors = [];
        $rDate = $this->date('returned_date');
        $cond = $this->str('return_condition', 20);
        if ($rDate === '') {
            $errors[] = 'Tanggal pengembalian wajib diisi dengan benar.';
        } elseif ($rDate < $loan['start_date']) {
            $errors[] = 'Tanggal pengembalian tidak boleh lebih awal dari tanggal mulai pemakaian.';
        }
        if (!in_array($cond, [VehicleLoan::RETURN_LAYAK, VehicleLoan::RETURN_SERVIS], true)) {
            $errors[] = 'Pilih kondisi kendaraan saat dikembalikan (layak pakai / perlu servis).';
        }
        $base = [];
        foreach ($this->model->checks($id, VehicleLoan::PHASE_HANDOVER) as $no => $row) {
            $base[$no] = $row['item_name'];
        }
        [$checks, $checkErrors] = $this->collectChecks($base);
        $errors = array_merge($errors, $checkErrors);
        if ($errors) {
            setFlash('error', implode(' ', $errors));
            $this->renderReturnForm($loan, $_POST);
            return;
        }

        $uploaded = [];
        try {
            $signCompany = $this->saveSignature('sign_company_data');
            $signBorrower = $this->saveSignature('sign_borrower_data');
            $uploaded = array_filter([$signCompany, $signBorrower]);
            $photoPaths = $this->uploadMany('photos');
            $uploaded = array_merge($uploaded, $photoPaths);
        } catch (RuntimeException $e) {
            $this->cleanup($uploaded);
            setFlash('error', $e->getMessage());
            $this->renderReturnForm($loan, $_POST);
            return;
        }
        $captions = $_POST['photo_caption'] ?? '';
        $photos = [];
        foreach ($photoPaths as $p) {
            $photos[] = ['file_path' => $p, 'caption' => is_string($captions) ? mb_substr(trim($captions), 0, 150) : null];
        }

        try {
            $this->model->createReturn($id, [
                'returned_date' => $rDate,
                'return_condition' => $cond,
                'return_notes' => is_string($_POST['return_notes'] ?? null) ? (mb_substr(trim($_POST['return_notes']), 0, 2000) ?: null) : null,
                'return_marks' => $this->marksJson('return_marks'),
                'return_sign_company_name' => $this->str('sign_company_name', 120) ?: null,
                'return_sign_company_file' => $signCompany,
                'return_sign_borrower_file' => $signBorrower,
            ], $checks, $photos);
        } catch (RuntimeException $e) {
            $this->cleanup($uploaded);
            setFlash('error', $e->getMessage());
            $this->redirect('kendaraan_pinjam', 'detail', ['id' => $id]);
        } catch (Throwable $e) {
            $this->cleanup($uploaded);
            error_log('KendaraanPinjam kembaliStore error: ' . $e->getMessage());
            setFlash('error', 'Gagal menyimpan pengembalian. Silakan coba lagi.');
            $this->renderReturnForm($loan, $_POST);
            return;
        }

        $code = VehicleLoan::code($loan);
        $this->logAct('kendaraan_pinjam', 'return', "Pengembalian {$code} (#{$id}): {$loan['snap_plate_number']} pada {$rDate}, kondisi " . ($cond === VehicleLoan::RETURN_LAYAK ? 'layak' : 'perlu servis'));
        setFlash('success', $cond === VehicleLoan::RETURN_LAYAK
            ? "Pengembalian {$code} tersimpan. Kendaraan {$loan['snap_plate_number']} kembali berstatus Tersedia."
            : "Pengembalian {$code} tersimpan. Kendaraan {$loan['snap_plate_number']} ditandai Sedang Servis (perlu servis) sampai servis dicatat selesai.");
        $this->redirect('kendaraan_pinjam', 'detail', ['id' => $id]);
    }

    // =================== Cetak ===================

    public function print()
    {
        Middleware::requirePermission('kendaraan_pinjam', 'print');
        $loan = $this->load();
        $id = (int) $loan['id'];
        $phase = (($_GET['phase'] ?? '') === 'pengembalian' && $loan['status'] === VehicleLoan::DIKEMBALIKAN) ? VehicleLoan::PHASE_RETURN : VehicleLoan::PHASE_HANDOVER;
        $this->logAct('kendaraan_pinjam', 'print', 'Cetak checklist ' . ($phase === VehicleLoan::PHASE_RETURN ? 'pengembalian' : 'serah terima') . ' ' . VehicleLoan::code($loan) . " (#{$id})");
        $this->view('kendaraan_pinjam/print', [
            'pageTitle' => 'Cetak Checklist Serah Terima Kendaraan',
            'loan' => $loan,
            'phase' => $phase,
            'checks' => $this->model->checks($id, $phase),
            'photos' => (new Vehicle())->loanAttachments($id, $phase),
        ]);
    }

    // =================== Pembantu ===================

    private function load(): array
    {
        $loan = $this->model->findFull((int) ($_GET['id'] ?? 0));
        if (!$loan) {
            http_response_code(404);
            echo 'Data peminjaman tidak ditemukan.';
            exit;
        }
        return $loan;
    }

    private function renderForm(?array $vehicle, array $posted): void
    {
        $vm = new Vehicle();
        $preId = (int) ($posted['vehicle_id'] ?? ($_GET['vehicle_id'] ?? 0));
        $this->view('kendaraan_pinjam/form', [
            'pageTitle' => 'Peminjaman Kendaraan Baru',
            'vehicles' => $vm->options([Vehicle::TERSEDIA]),
            'preselect' => $preId ?: ($vehicle['id'] ?? 0),
            'posted' => $posted,
            'defaultBorrower' => currentUserName(),
        ]);
    }

    private function renderReturnForm(array $loan, ?array $posted): void
    {
        $id = (int) $loan['id'];
        $this->view('kendaraan_pinjam/return', [
            'pageTitle' => 'Pengembalian Kendaraan',
            'loan' => $loan,
            'handoverChecks' => $this->model->checks($id, VehicleLoan::PHASE_HANDOVER),
            'posted' => $posted,
        ]);
    }

    /**
     * Baca & validasi checklist dari POST (chk_name[no], chk_cond[no], chk_note[no], no = 1..25).
     * $baseNames: untuk pengembalian -- nama baris diambil dari checklist serah terima (tak bisa diubah).
     * @return array{0:array,1:string[]} [baris siap simpan, error]
     */
    private function collectChecks(?array $baseNames): array
    {
        $names = (isset($_POST['chk_name']) && is_array($_POST['chk_name'])) ? $_POST['chk_name'] : [];
        $conds = (isset($_POST['chk_cond']) && is_array($_POST['chk_cond'])) ? $_POST['chk_cond'] : [];
        $notes = (isset($_POST['chk_note']) && is_array($_POST['chk_note'])) ? $_POST['chk_note'] : [];
        $rows = [];
        $errors = [];
        for ($no = 1; $no <= VehicleLoan::LAST_ROW; $no++) {
            if ($baseNames !== null) {
                $name = $baseNames[$no] ?? '';
            } elseif ($no <= 16) {
                $name = VehicleLoan::STANDARD_ITEMS[$no];
            } else {
                $name = is_string($names[$no] ?? null) ? mb_substr(trim($names[$no]), 0, 80) : '';
            }
            $cond = is_string($conds[$no] ?? null) ? $conds[$no] : '';
            $cond = in_array($cond, ['baik', 'rusak'], true) ? $cond : '';
            $note = is_string($notes[$no] ?? null) ? mb_substr(trim($notes[$no]), 0, 255) : '';

            if ($name === '') {
                if ($cond !== '' || $note !== '') {
                    $errors[] = "Baris {$no}: isi nama area inspeksi terlebih dahulu.";
                }
                continue;
            }
            if ($cond === '') {
                $errors[] = "Baris {$no} ({$name}): pilih kondisi Baik atau Rusak.";
                continue;
            }
            if ($cond === 'rusak' && $note === '') {
                $errors[] = "Baris {$no} ({$name}): isi keterangan kerusakan.";
                continue;
            }
            $rows[] = ['item_no' => $no, 'item_name' => $name, 'item_condition' => $cond, 'notes' => $note];
        }
        if (count($errors) > 3) {
            $errors = array_merge(array_slice($errors, 0, 3), ['(dan ' . (count($errors) - 3) . ' kesalahan checklist lainnya)']);
        }
        return [$rows, $errors];
    }
}
