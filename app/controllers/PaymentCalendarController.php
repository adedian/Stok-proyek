<?php
require_once ROOT_PATH . '/core/Controller.php';
require_once ROOT_PATH . '/core/Middleware.php';
require_once ROOT_PATH . '/app/models/PaymentCalendar.php';
require_once ROOT_PATH . '/app/models/ActivityLog.php';

/**
 * Kalender Pembayaran Project -- tabel Project x Januari..Desember berisi PERSENTASE pembayaran (tanpa nominal di sel).
 *
 * Project dipilih dari Master Project (tidak membuat/menyalin master). Nominal kontrak diketik manual (Master Project belum
 * punya nilai kontrak). Pembayaran disimpan terpisah (banyak per project); persentase SELALU dihitung dari transaksi
 * (lihat model PaymentCalendar), tak pernah diketik. Lebih bayar (total > kontrak) hanya DIPERINGATKAN: nominal yang
 * diinput tidak diubah/ditolak.
 *
 * Akses (config/permissions.php, modul 'payment_calendar'): view, create (tambah project & pembayaran),
 * edit (ubah nominal kontrak & pembayaran), delete (hapus pembayaran / keluarkan project dari kalender).
 * Modul ini tidak mengubah modul lain (Pembayaran PO/Invoice, laporan, Master Project).
 */
class PaymentCalendarController extends Controller
{
    private PaymentCalendar $model;
    private ActivityLog $activityLog;

    public function __construct()
    {
        Middleware::requirePermission('payment_calendar', 'view');
        $this->model = new PaymentCalendar();
        $this->activityLog = new ActivityLog();
    }

    // =================== Kalender ===================

    public function index()
    {
        // Semua tahun yang punya data tampil otomatis; ?tahun=YYYY mempersempit ke satu tahun.
        $allYears = $this->model->yearRange();
        $tahun = isset($_GET['tahun']) && is_scalar($_GET['tahun']) ? (int) $_GET['tahun'] : 0;
        $years = $tahun > 0 && in_array($tahun, $allYears, true) ? [$tahun] : $allYears;
        $tahun = count($years) === 1 && count($allYears) > 1 ? $years[0] : 0;
        $projectId = isset($_GET['project_id']) && is_scalar($_GET['project_id']) ? max(0, (int) $_GET['project_id']) : 0;

        $entries = $this->model->entries($projectId);
        $this->view('payment_calendar/index', [
            'pageTitle'    => 'Kalender Pembayaran Project',
            'tahun'        => $tahun,
            'years'        => $years,
            'allYears'     => $allYears,
            'projectId'    => $projectId,
            'calendarProjects' => $this->model->entries(0),
            'entries'      => $entries,
            'sums'         => $this->model->monthlySums($years[0], end($years)),
            'available'    => can('payment_calendar', 'create') ? $this->model->availableProjects() : [],
        ]);
    }

    // =================== Detail project + riwayat pembayaran ===================

    public function show()
    {
        $entry = $this->loadEntry((int) ($_GET['id'] ?? 0));
        $years = $this->model->yearRange();
        $this->view('payment_calendar/show', [
            'pageTitle' => 'Kalender Pembayaran - ' . $entry['project_name'],
            'entry'     => $entry,
            'payments'  => $this->model->payments((int) $entry['id']),
            'years'     => $years,
            'sums'      => $this->model->monthlySums($years[0], end($years)),
        ]);
    }

    // =================== Tambah / ubah / keluarkan project ===================

    public function store()
    {
        Middleware::requirePermission('payment_calendar', 'create');
        $this->requirePost();
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $amount = $this->parseAmount($_POST['contract_amount'] ?? '', 'Nominal kontrak', $err);
        $notes = $this->parseNotes($_POST['notes'] ?? '');
        if (!$this->model->projectExists($projectId)) {
            $err = 'Pilih project dari Master Project.';
        } elseif ($this->model->projectInCalendar($projectId)) {
            $err = 'Project ini sudah ada di Kalender Pembayaran.';
        }
        if ($err) {
            setFlash('error', $err);
            $this->redirect('payment_calendar', 'index');
        }
        try {
            $id = $this->model->create(['project_id' => $projectId, 'contract_amount' => $amount, 'notes' => $notes, 'created_by' => (int) currentUserId()]);
        } catch (Throwable $e) {
            error_log('PaymentCalendar store error: ' . $e->getMessage());
            setFlash('error', 'Gagal menambahkan project ke kalender. Silakan coba lagi.');
            $this->redirect('payment_calendar', 'index');
        }
        $entry = $this->model->findEntry((int) $id);
        $this->logAct('create', "Project {$entry['project_name']} ditambahkan ke kalender, nominal kontrak " . formatRupiah($amount));
        setFlash('success', "Project {$entry['project_name']} ditambahkan ke Kalender Pembayaran.");
        $this->redirect('payment_calendar', 'show', ['id' => $id]);
    }

    public function updateContract()
    {
        Middleware::requirePermission('payment_calendar', 'edit');
        $this->requirePost();
        $entry = $this->loadEntry((int) ($_POST['id'] ?? 0));
        $amount = $this->parseAmount($_POST['contract_amount'] ?? '', 'Nominal kontrak', $err);
        $notes = $this->parseNotes($_POST['notes'] ?? '');
        if ($err) {
            setFlash('error', $err);
            $this->redirect('payment_calendar', 'show', ['id' => $entry['id']]);
        }
        $this->model->updateById((int) $entry['id'], ['contract_amount' => $amount, 'notes' => $notes]);
        $this->logAct('update', "Nominal kontrak {$entry['project_name']}: " . formatRupiah($entry['contract_amount']) . ' -> ' . formatRupiah($amount));
        $this->flashWithOverpayCheck((int) $entry['id'], $amount, 'Nominal kontrak diperbarui; persentase dihitung ulang.');
        $this->redirect('payment_calendar', 'show', ['id' => $entry['id']]);
    }

    public function remove()
    {
        Middleware::requirePermission('payment_calendar', 'delete');
        $this->requirePost();
        $entry = $this->loadEntry((int) ($_POST['id'] ?? 0));
        if (Money::cents($entry['total_paid']) !== 0 || $this->model->payments((int) $entry['id'])) {
            setFlash('error', 'Project masih punya riwayat pembayaran. Hapus pembayarannya lebih dulu bila memang ingin dikeluarkan dari kalender.');
            $this->redirect('payment_calendar', 'show', ['id' => $entry['id']]);
        }
        $this->model->removeEntry((int) $entry['id']);
        $this->logAct('delete', "Project {$entry['project_name']} dikeluarkan dari kalender (nominal kontrak " . formatRupiah($entry['contract_amount']) . ')');
        setFlash('success', "Project {$entry['project_name']} dikeluarkan dari Kalender Pembayaran.");
        $this->redirect('payment_calendar', 'index');
    }

    // =================== Pembayaran ===================

    public function storePayment()
    {
        Middleware::requirePermission('payment_calendar', 'create');
        $this->requirePost();
        $entry = $this->loadEntry((int) ($_POST['id'] ?? 0));
        [$row, $err] = $this->collectPayment();
        if ($err) {
            setFlash('error', $err);
            $this->redirect('payment_calendar', 'show', ['id' => $entry['id']]);
        }
        $this->model->addPayment($row + ['calendar_id' => (int) $entry['id'], 'created_by' => (int) currentUserId()]);
        $this->logAct('create', "Pembayaran {$entry['project_name']}: " . formatRupiah($row['amount']) . " tgl {$row['payment_date']}");
        $this->flashWithOverpayCheck((int) $entry['id'], $entry['contract_amount'], 'Pembayaran ' . formatRupiah($row['amount']) . ' dicatat.');
        $this->redirect('payment_calendar', 'show', ['id' => $entry['id']]);
    }

    public function updatePayment()
    {
        Middleware::requirePermission('payment_calendar', 'edit');
        $this->requirePost();
        $pay = $this->model->findPayment((int) ($_POST['payment_id'] ?? 0));
        if (!$pay) {
            setFlash('error', 'Transaksi pembayaran tidak ditemukan.');
            $this->redirect('payment_calendar', 'index');
        }
        $entry = $this->loadEntry((int) $pay['calendar_id']);
        [$row, $err] = $this->collectPayment();
        if ($err) {
            setFlash('error', $err);
            $this->redirect('payment_calendar', 'show', ['id' => $entry['id']]);
        }
        $this->model->updatePayment((int) $pay['id'], $row);
        $this->logAct('update', "Pembayaran #{$pay['id']} {$entry['project_name']}: " . formatRupiah($pay['amount']) . " tgl {$pay['payment_date']} -> "
            . formatRupiah($row['amount']) . " tgl {$row['payment_date']}");
        $this->flashWithOverpayCheck((int) $entry['id'], $entry['contract_amount'], 'Pembayaran diperbarui.');
        $this->redirect('payment_calendar', 'show', ['id' => $entry['id']]);
    }

    public function deletePayment()
    {
        Middleware::requirePermission('payment_calendar', 'delete');
        $this->requirePost();
        $pay = $this->model->findPayment((int) ($_POST['payment_id'] ?? 0));
        if (!$pay) {
            setFlash('error', 'Transaksi pembayaran tidak ditemukan.');
            $this->redirect('payment_calendar', 'index');
        }
        $entry = $this->loadEntry((int) $pay['calendar_id']);
        $this->model->deletePayment((int) $pay['id']);
        $this->logAct('delete', "Pembayaran #{$pay['id']} {$entry['project_name']}: " . formatRupiah($pay['amount']) . " tgl {$pay['payment_date']} dihapus");
        setFlash('success', 'Pembayaran ' . formatRupiah($pay['amount']) . ' tanggal ' . formatTanggal($pay['payment_date']) . ' dihapus; persentase kalender diperbarui.');
        $this->redirect('payment_calendar', 'show', ['id' => $entry['id']]);
    }

    // =================== Helper ===================

    /** @return array{0: array, 1: ?string} [row, error] */
    private function collectPayment(): array
    {
        $date = is_string($_POST['payment_date'] ?? null) ? trim($_POST['payment_date']) : '';
        $amount = $this->parseAmount($_POST['amount'] ?? '', 'Nominal pembayaran', $err);
        if (!$err) {
            if (!isValidDateString($date)) {
                $err = 'Tanggal pembayaran tidak valid.';
            } else {
                $y = (int) substr($date, 0, 4);
                if ($y < PaymentCalendar::MIN_YEAR || $y > PaymentCalendar::MAX_YEAR) {
                    $err = 'Tanggal pembayaran harus antara tahun ' . PaymentCalendar::MIN_YEAR . ' dan ' . PaymentCalendar::MAX_YEAR . '.';
                }
            }
        }
        return [['payment_date' => $date, 'amount' => $amount, 'notes' => $this->parseNotes($_POST['notes'] ?? '')], $err];
    }

    /** Nominal > 0 dan <= batas; $err terisi bila tidak valid. */
    private function parseAmount($raw, string $label, &$err): float
    {
        $err = null;
        $amount = parseCurrencyInput(is_string($raw) ? trim($raw) : '');
        if ($amount <= 0) {
            $err = "{$label} harus lebih dari 0.";
        } elseif ($amount > PaymentCalendar::MAX_AMOUNT) {
            $err = "{$label} terlalu besar.";
        }
        return round($amount, 2);
    }

    private function parseNotes($raw): ?string
    {
        $s = mb_substr(is_string($raw) ? trim($raw) : '', 0, 255);
        return $s !== '' ? $s : null;
    }

    /** Sukses biasa; bila total pembayaran > kontrak -> toast peringatan (nominal TIDAK diubah). */
    private function flashWithOverpayCheck(int $calendarId, $contract, string $okMessage): void
    {
        $paid = $this->model->totalPaid($calendarId);
        if (Money::cmp($paid, $contract) > 0) {
            setFlash('warning', $okMessage . ' PERINGATAN: total pembayaran ' . formatRupiah($paid) . ' melebihi nominal kontrak '
                . formatRupiah($contract) . ' (kelebihan ' . formatRupiah(Money::sub($paid, $contract)) . '). Nominal tidak diubah; periksa kembali datanya.');
        } else {
            setFlash('success', $okMessage);
        }
    }

    private function loadEntry(int $id): array
    {
        $entry = $id > 0 ? $this->model->findEntry($id) : null;
        if (!$entry) {
            setFlash('error', 'Project kalender tidak ditemukan.');
            $this->redirect('payment_calendar', 'index');
        }
        return $entry;
    }

    private function requirePost(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('payment_calendar', 'index');
        }
        verifyCsrf();
    }

    private function logAct(string $action, string $detail): void
    {
        $this->activityLog->log(currentUserId(), 'payment_calendar', $action, $detail);
    }
}
