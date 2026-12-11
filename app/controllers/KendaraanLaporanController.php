<?php
require_once ROOT_PATH . '/app/controllers/KendaraanBaseController.php';
require_once ROOT_PATH . '/app/models/VehicleLoan.php';
require_once ROOT_PATH . '/app/models/VehicleService.php';
require_once ROOT_PATH . '/app/models/VehicleRenewal.php';
require_once ROOT_PATH . '/app/models/VehicleTax.php';
require_once ROOT_PATH . '/app/models/SystemSetting.php';

/**
 * Laporan Kendaraan (menu Laporan) -- rekap 4 menu Kendaraan dalam satu halaman:
 *   Data Kendaraan | Peminjaman Kendaraan | Servis Kendaraan | Perpanjangan Surat/Pajak.
 * Bagian atas = kartu ringkasan 4 menu (angka mengikuti filter Kendaraan + Periode), bawah = tabel rinci tab terpilih
 * (filter khusus tab, paginasi) + Export Excel / PDF (semua baris sesuai filter, tanpa paginasi).
 * Hanya-baca: tidak ada aksi yang mengubah data. Gerbang izin: modul 'kendaraan_laporan' (view / export).
 * Data diambil lewat model yang sama dengan menu aslinya (satu sumber kebenaran filter).
 */
class KendaraanLaporanController extends KendaraanBaseController
{
    private const TABS = [
        'kendaraan'  => ['label' => 'Data Kendaraan',          'icon' => 'bi-car-front'],
        'peminjaman' => ['label' => 'Peminjaman Kendaraan',    'icon' => 'bi-key'],
        'servis'     => ['label' => 'Servis Kendaraan',        'icon' => 'bi-tools'],
        'pajak'      => ['label' => 'Perpanjangan Surat/Pajak', 'icon' => 'bi-file-earmark-check'],
    ];
    private const ALL_ROWS = 1000000;

    public function __construct()
    {
        parent::__construct();
        Middleware::requirePermission('kendaraan_laporan', 'view');
    }

    // ------------------------------------------------------------------
    // Filter
    // ------------------------------------------------------------------

    private function qStr(string $key, int $max = 255): string
    {
        return is_string($_GET[$key] ?? null) ? mb_substr(trim($_GET[$key]), 0, $max) : '';
    }

    private function qDate(string $key): string
    {
        $v = $this->qStr($key, 10);
        return ($v !== '' && isValidDateString($v)) ? $v : '';
    }

    private function filters(): array
    {
        $tab = $this->qStr('tab', 20);
        return [
            'tab'          => isset(self::TABS[$tab]) ? $tab : 'kendaraan',
            'vehicle_id'   => (int) ($_GET['vehicle_id'] ?? 0),
            'date_from'    => $this->qDate('date_from'),
            'date_to'      => $this->qDate('date_to'),
            'q'            => $this->qStr('q', 100),
            'status'       => $this->qStr('status', 20),
            'vehicle_type' => $this->qStr('vehicle_type', 60),
            'doc_type'     => $this->qStr('doc_type', 20),
        ];
    }

    /** Filter yang dikirim ke model tab: hanya yang relevan dengan tab itu. */
    private function tabFilter(string $tab, array $f): array
    {
        switch ($tab) {
            case 'kendaraan':
                // Master tidak punya "periode"; satu kendaraan dipilih = hanya kendaraan itu (lewat pencarian nopol).
                return ['q' => $f['q'], 'status' => $f['status'], 'vehicle_type' => $f['vehicle_type']];
            case 'peminjaman':
                return ['vehicle_id' => $f['vehicle_id'], 'status' => $f['status'], 'q' => $f['q'], 'date_from' => $f['date_from'], 'date_to' => $f['date_to']];
            case 'servis':
                return ['vehicle_id' => $f['vehicle_id'], 'status' => $f['status'], 'q' => $f['q'], 'date_from' => $f['date_from'], 'date_to' => $f['date_to']];
            default: // pajak
                return ['vehicle_id' => $f['vehicle_id'], 'doc_type' => $f['doc_type'], 'date_from' => $f['date_from'], 'date_to' => $f['date_to']];
        }
    }

    /** Filter untuk kartu ringkasan: hanya Kendaraan + Periode (supaya 4 kartu selalu sebanding). */
    private function summaryFilter(array $f): array
    {
        return ['vehicle_id' => $f['vehicle_id'], 'date_from' => $f['date_from'], 'date_to' => $f['date_to']];
    }

    // ------------------------------------------------------------------
    // Data tiap tab (kolom + baris)
    // ------------------------------------------------------------------

    /** Baris tab. $limit null = semua (untuk export). */
    private function tabRows(string $tab, array $f, ?int $limit, int $offset = 0): array
    {
        $tf = $this->tabFilter($tab, $f);
        $limit = $limit ?? self::ALL_ROWS;
        switch ($tab) {
            case 'kendaraan':
                // Armada kecil: ambil semua yang cocok, persempit ke satu kendaraan bila dipilih, lalu potong halaman di PHP.
                $all = (new Vehicle())->listPaginated($tf, self::ALL_ROWS, 0);
                if ($f['vehicle_id'] > 0) {
                    $all = array_values(array_filter($all, static fn($r) => (int) $r['id'] === $f['vehicle_id']));
                }
                $slice = $limit >= self::ALL_ROWS ? $all : array_slice($all, $offset, $limit);
                return [count($all), array_map([$this, 'shapeVehicle'], $slice)];
            case 'peminjaman':
                $m = new VehicleLoan();
                return [$m->countFiltered($tf), array_map([$this, 'shapeLoan'], $m->listPaginated($tf, $limit, $offset))];
            case 'servis':
                $m = new VehicleService();
                return [$m->countFiltered($tf), array_map([$this, 'shapeService'], $m->listPaginated($tf, $limit, $offset))];
            default:
                $m = new VehicleRenewal();
                return [$m->countFiltered($tf), array_map([$this, 'shapeRenewal'], $m->listPaginated($tf, $limit, $offset))];
        }
    }

    private function dueText(?string $date): string
    {
        if (!$date) {
            return '-';
        }
        $d = VehicleTax::daysLeft($date, date('Y-m-d'));
        return formatTanggal($date) . ($d < 0 ? ' (terlambat ' . abs($d) . ' hari)' : ($d === 0 ? ' (hari ini)' : ' (' . $d . ' hari lagi)'));
    }

    private function shapeVehicle(array $r): array
    {
        return [
            'plate_number' => $r['plate_number'],
            'vehicle_type' => $r['vehicle_type'],
            'model'        => Vehicle::modelLabel($r) ?: '-',
            'year'         => $r['year'] ?: '-',
            'color'        => $r['color'] ?: '-',
            'chassis_no'   => $r['chassis_no'] ?: '-',
            'engine_no'    => $r['engine_no'] ?: '-',
            'tax_due'      => $r['status'] === Vehicle::TIDAK_AKTIF ? ($r['tax_due_date'] ? formatTanggal($r['tax_due_date']) : '-') : $this->dueText($r['tax_due_date']),
            'stnk_due'     => $r['stnk_due_date'] ? formatTanggal($r['stnk_due_date']) : '-',
            'status'       => Vehicle::statusLabel($r['status']),
            '_raw_status'  => $r['status'],
        ];
    }

    private function shapeLoan(array $r): array
    {
        $late = $r['status'] === VehicleLoan::AKTIF && $r['end_date'] < date('Y-m-d');
        return [
            'code'          => VehicleLoan::code($r),
            'plate_number'  => $r['plate_number'],
            'model'         => Vehicle::modelLabel($r) ?: $r['vehicle_type'],
            'borrower_name' => $r['borrower_name'],
            'start_date'    => $r['start_date'],
            'end_date'      => $r['end_date'],
            'usage_period'  => $r['usage_period'] ?: '-',
            'purpose'       => $r['purpose'] ?: '-',
            'returned_date' => $r['returned_date'],
            'condition'     => $r['return_condition'] === VehicleLoan::RETURN_SERVIS ? 'Perlu servis' : ($r['return_condition'] === VehicleLoan::RETURN_LAYAK ? 'Layak pakai' : '-'),
            'status'        => VehicleLoan::statusLabel($r['status']) . ($late ? ' (lewat jadwal)' : ''),
            '_raw_status'   => $r['status'],
            '_late'         => $late,
        ];
    }

    private function shapeService(array $r): array
    {
        return [
            'service_date'  => $r['service_date'],
            'plate_number'  => $r['plate_number'],
            'model'         => Vehicle::modelLabel($r) ?: $r['vehicle_type'],
            'service_type'  => $r['service_type'],
            'workshop'      => $r['workshop'] ?: '-',
            'odometer_km'   => $r['odometer_km'] !== null && $r['odometer_km'] !== '' ? number_format((int) $r['odometer_km'], 0, ',', '.') . ' km' : '-',
            'description'   => $r['description'] ?: '-',
            'status'        => VehicleService::statusLabel($r['status']),
            'finished_date' => $r['finished_date'],
            'total_cost'    => (float) $r['total_cost'],
            '_raw_status'   => $r['status'],
        ];
    }

    private function shapeRenewal(array $r): array
    {
        $label = Vehicle::DOC_TYPES[$r['doc_type']] ?? $r['doc_type'];
        if ($r['doc_type'] === 'lainnya' && trim((string) $r['doc_label']) !== '') {
            $label .= ' - ' . $r['doc_label'];
        }
        return [
            'paid_date'       => $r['paid_date'],
            'plate_number'    => $r['plate_number'],
            'model'           => Vehicle::modelLabel($r) ?: $r['vehicle_type'],
            'doc'             => $label,
            'prev_expiry'     => $r['prev_expiry_date'],
            'new_expiry'      => $r['new_expiry_date'],
            'amount'          => (float) $r['amount'],
            'notes'           => $r['notes'] ?: '-',
        ];
    }

    private function columns(string $tab): array
    {
        switch ($tab) {
            case 'kendaraan':
                return [
                    ['field' => 'plate_number', 'label' => 'No. Polisi', 'format' => 'text', 'width' => 14],
                    ['field' => 'vehicle_type', 'label' => 'Jenis', 'format' => 'text', 'width' => 14],
                    ['field' => 'model', 'label' => 'Merek / Tipe', 'format' => 'text', 'width' => 26],
                    ['field' => 'year', 'label' => 'Tahun', 'format' => 'text', 'width' => 8],
                    ['field' => 'color', 'label' => 'Warna', 'format' => 'text', 'width' => 12],
                    ['field' => 'chassis_no', 'label' => 'No. Rangka', 'format' => 'text', 'width' => 20],
                    ['field' => 'engine_no', 'label' => 'No. Mesin', 'format' => 'text', 'width' => 18],
                    ['field' => 'tax_due', 'label' => 'Pajak Berakhir', 'format' => 'text', 'width' => 28],
                    ['field' => 'stnk_due', 'label' => 'STNK Berakhir', 'format' => 'text', 'width' => 18],
                    ['field' => 'status', 'label' => 'Status', 'format' => 'text', 'width' => 16],
                ];
            case 'peminjaman':
                return [
                    ['field' => 'code', 'label' => 'No. Peminjaman', 'format' => 'text', 'width' => 14],
                    ['field' => 'plate_number', 'label' => 'No. Polisi', 'format' => 'text', 'width' => 14],
                    ['field' => 'model', 'label' => 'Kendaraan', 'format' => 'text', 'width' => 26],
                    ['field' => 'borrower_name', 'label' => 'Peminjam', 'format' => 'text', 'width' => 20],
                    ['field' => 'start_date', 'label' => 'Mulai', 'format' => 'date', 'width' => 16],
                    ['field' => 'end_date', 'label' => 'Selesai', 'format' => 'date', 'width' => 16],
                    ['field' => 'usage_period', 'label' => 'Masa Pakai', 'format' => 'text', 'width' => 12],
                    ['field' => 'purpose', 'label' => 'Keperluan', 'format' => 'text', 'width' => 26],
                    ['field' => 'returned_date', 'label' => 'Dikembalikan', 'format' => 'date', 'width' => 16],
                    ['field' => 'condition', 'label' => 'Kondisi Kembali', 'format' => 'text', 'width' => 16],
                    ['field' => 'status', 'label' => 'Status', 'format' => 'text', 'width' => 24],
                ];
            case 'servis':
                return [
                    ['field' => 'service_date', 'label' => 'Tanggal', 'format' => 'date', 'width' => 16],
                    ['field' => 'plate_number', 'label' => 'No. Polisi', 'format' => 'text', 'width' => 14],
                    ['field' => 'model', 'label' => 'Kendaraan', 'format' => 'text', 'width' => 26],
                    ['field' => 'service_type', 'label' => 'Jenis Servis', 'format' => 'text', 'width' => 20],
                    ['field' => 'workshop', 'label' => 'Bengkel', 'format' => 'text', 'width' => 20],
                    ['field' => 'odometer_km', 'label' => 'Kilometer', 'format' => 'text', 'align' => 'end', 'width' => 12],
                    ['field' => 'description', 'label' => 'Deskripsi', 'format' => 'text', 'width' => 30],
                    ['field' => 'status', 'label' => 'Status', 'format' => 'text', 'width' => 14],
                    ['field' => 'finished_date', 'label' => 'Selesai', 'format' => 'date', 'width' => 16],
                    ['field' => 'total_cost', 'label' => 'Total Biaya', 'format' => 'rupiah', 'align' => 'end', 'sum' => true, 'width' => 18],
                ];
            default:
                return [
                    ['field' => 'paid_date', 'label' => 'Tgl Bayar', 'format' => 'date', 'width' => 16],
                    ['field' => 'plate_number', 'label' => 'No. Polisi', 'format' => 'text', 'width' => 14],
                    ['field' => 'model', 'label' => 'Kendaraan', 'format' => 'text', 'width' => 26],
                    ['field' => 'doc', 'label' => 'Jenis Dokumen', 'format' => 'text', 'width' => 28],
                    ['field' => 'prev_expiry', 'label' => 'Berakhir Sebelumnya', 'format' => 'date', 'width' => 18],
                    ['field' => 'new_expiry', 'label' => 'Berakhir Terbaru', 'format' => 'date', 'width' => 18],
                    ['field' => 'amount', 'label' => 'Nominal', 'format' => 'rupiah', 'align' => 'end', 'sum' => true, 'width' => 18],
                    ['field' => 'notes', 'label' => 'Keterangan', 'format' => 'text', 'width' => 30],
                ];
        }
    }

    // ------------------------------------------------------------------
    // Ringkasan 4 menu
    // ------------------------------------------------------------------

    private function summary(array $f): array
    {
        $sf = $this->summaryFilter($f);
        $today = date('Y-m-d');

        // --- Data Kendaraan (posisi saat ini; tidak dipengaruhi periode) ---
        $vehicles = (new Vehicle())->listPaginated([], self::ALL_ROWS, 0);
        if ($sf['vehicle_id'] > 0) {
            $vehicles = array_values(array_filter($vehicles, static fn($r) => (int) $r['id'] === $sf['vehicle_id']));
        }
        $byStatus = array_fill_keys(array_keys(Vehicle::STATUS_LABELS), 0);
        $taxNear = 0;
        $taxLate = 0;
        foreach ($vehicles as $v) {
            $byStatus[$v['status']] = ($byStatus[$v['status']] ?? 0) + 1;
            if ($v['status'] !== Vehicle::TIDAK_AKTIF && $v['tax_due_date']) {
                $d = VehicleTax::daysLeft($v['tax_due_date'], $today);
                if ($d < 0) { $taxLate++; } elseif ($d <= VehicleTax::REMIND_DAYS) { $taxNear++; }
            }
        }

        // --- Peminjaman ---
        $loans = (new VehicleLoan())->listPaginated($sf, self::ALL_ROWS, 0);
        $loanActive = 0;
        $loanDone = 0;
        $loanLate = 0;
        foreach ($loans as $l) {
            if ($l['status'] === VehicleLoan::AKTIF) {
                $loanActive++;
                if ($l['end_date'] < $today) { $loanLate++; }
            } else {
                $loanDone++;
            }
        }

        // --- Servis ---
        $servModel = new VehicleService();
        $servs = $servModel->listPaginated($sf, self::ALL_ROWS, 0);
        $servProses = 0;
        foreach ($servs as $s) {
            if ($s['status'] === VehicleService::PROSES) { $servProses++; }
        }

        // --- Perpanjangan ---
        $rens = (new VehicleRenewal())->listPaginated($sf, self::ALL_ROWS, 0);
        $renTotal = 0.0;
        $renByType = [];
        foreach ($rens as $r) {
            $renTotal += (float) $r['amount'];
            $renByType[$r['doc_type']] = ($renByType[$r['doc_type']] ?? 0) + 1;
        }

        return [
            'kendaraan' => [
                'total' => count($vehicles), 'byStatus' => $byStatus, 'taxNear' => $taxNear, 'taxLate' => $taxLate,
            ],
            'peminjaman' => [
                'total' => count($loans), 'active' => $loanActive, 'done' => $loanDone, 'late' => $loanLate,
            ],
            'servis' => [
                'total' => count($servs), 'proses' => $servProses, 'done' => count($servs) - $servProses, 'cost' => $servModel->totalCostFiltered($sf),
            ],
            'pajak' => [
                'total' => count($rens), 'amount' => $renTotal, 'byType' => $renByType,
            ],
        ];
    }

    // ------------------------------------------------------------------
    // Halaman + export
    // ------------------------------------------------------------------

    public function index()
    {
        $f = $this->filters();
        // Paginasi layar: hanya satu halaman untuk tab terpilih.
        $totalRows = $this->tabRowsCount($f['tab'], $f);
        $pg = paginationInfo($totalRows, (int) ($_GET['page'] ?? 1), 20);
        [, $pageRows] = $this->tabRows($f['tab'], $f, $pg['perPage'], $pg['offset']);

        $qf = array_filter($f, static fn($v) => $v !== '' && $v !== 0 && $v !== null);
        $this->view('kendaraan_laporan/index', [
            'pageTitle'  => 'Laporan Kendaraan',
            'tabs'       => self::TABS,
            'filters'    => $f,
            'summary'    => $this->summary($f),
            'columns'    => $this->columns($f['tab']),
            'rows'       => $pageRows,
            'pagination' => $pg,
            'baseQuery'  => http_build_query(['module' => 'kendaraan_laporan'] + $qf),
            'exportParams' => $qf,
            'vehicles'   => (new Vehicle())->options(null, true),
            'types'      => Vehicle::VEHICLE_TYPES,
            'sumTotals'  => $this->sumTotals($f),
        ]);
    }

    private function tabRowsCount(string $tab, array $f): int
    {
        // Hitung lewat jalur yang sama dengan tabRows() supaya konsisten (termasuk penyempitan satu kendaraan).
        [$total] = $this->tabRows($tab, $f, 1, 0);
        return (int) $total;
    }

    /** Total kolom 'sum' atas SEMUA baris sesuai filter (bukan hanya halaman ini). */
    private function sumTotals(array $f): array
    {
        $cols = array_filter($this->columns($f['tab']), static fn($c) => !empty($c['sum']));
        if (!$cols) {
            return [];
        }
        [, $all] = $this->tabRows($f['tab'], $f, null, 0);
        $out = [];
        foreach ($cols as $c) {
            $out[$c['field']] = array_sum(array_column($all, $c['field']));
        }
        return $out;
    }

    private function exportData(): array
    {
        Middleware::requirePermission('kendaraan_laporan', 'export');
        $f = $this->filters();
        [, $rows] = $this->tabRows($f['tab'], $f, null, 0);
        $title = 'Laporan ' . self::TABS[$f['tab']]['label'];
        $company = (new SystemSetting())->getGroup('company');
        $companyName = ($company['company_name'] ?? '') ?: 'Perusahaan';
        if ($f['tab'] === 'kendaraan') {
            $period = 'Posisi per ' . formatTanggal(date('Y-m-d'));
        } else {
            $period = 'Periode : ' . ($f['date_from'] ? formatTanggal($f['date_from']) : 'Awal') . ' - ' . ($f['date_to'] ? formatTanggal($f['date_to']) : 'Sekarang');
        }
        return [$f, $title, $companyName, $period, $rows];
    }

    public function exportExcel(): void
    {
        [$f, $title, $companyName, $period, $rows] = $this->exportData();
        $this->logAct('kendaraan_laporan', 'export', "Export Excel {$title} (" . count($rows) . ' baris)');
        streamExcelReport($title, $companyName, $period, $this->columns($f['tab']), $rows, 'laporan_kendaraan_' . $f['tab'] . '_' . date('Ymd_His'));
    }

    public function exportPdf(): void
    {
        [$f, $title, $companyName, $period, $rows] = $this->exportData();
        $this->logAct('kendaraan_laporan', 'export', "Export PDF {$title} (" . count($rows) . ' baris)');
        ob_start();
        $columns = $this->columns($f['tab']);
        $groupBy = null;
        $footnote = $companyName . ' - ' . $period;
        require ROOT_PATH . '/app/views/report/_pdf_table.php';
        $html = ob_get_clean();
        streamPdf($html, 'laporan_kendaraan_' . $f['tab'] . '_' . date('Ymd_His'));
    }
}
