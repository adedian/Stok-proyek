<?php
require_once ROOT_PATH . '/core/Model.php';
require_once ROOT_PATH . '/app/models/Vehicle.php';

/**
 * VehicleLoan -- peminjaman kendaraan + checklist serah terima/pengembalian ("CHECKLIST SERAH TERIMA KENDARAAN",
 * acuan GRANDMAX1.pdf).
 *
 * ATURAN KERAS: satu kendaraan tidak boleh punya dua peminjaman AKTIF. Ditegakkan di tiga lapis:
 *   1. aplikasi : baris kendaraan dikunci SELECT ... FOR UPDATE di dalam transaksi, lalu status dicek;
 *   2. aplikasi : dicek lagi tidak ada baris vehicle_loans berstatus 'aktif' untuk kendaraan itu;
 *   3. database : kolom UNIQUE active_vehicle_id (= vehicle_id selagi aktif, NULL setelah kembali).
 */
class VehicleLoan extends Model
{
    protected string $table = 'vehicle_loans';

    public const AKTIF = 'aktif';
    public const DIKEMBALIKAN = 'dikembalikan';

    public const PHASE_HANDOVER = 'serah_terima';
    public const PHASE_RETURN = 'pengembalian';

    /** 16 item baku checklist (nomor 1-16) -- persis urutan GRANDMAX1.pdf. */
    public const STANDARD_ITEMS = [
        1 => 'Lampu Depan', 2 => 'Lampu Sein', 3 => 'Lampu Mundur', 4 => 'Lampu Rem', 5 => 'AC',
        6 => 'Bemper Depan', 7 => 'Bemper Belakang', 8 => 'Bodi Samping Kiri', 9 => 'Bodi Samping Kanan',
        10 => 'Bodi Atas Mobil', 11 => 'Spion Kiri', 12 => 'Spion Kanan', 13 => 'Wiper', 14 => 'Hand Rem',
        15 => 'Dongkrak Set Kunci Roda', 16 => 'Ban Serep',
    ];
    public const LAST_ROW = 25; // baris 17-25 = isian bebas
    public const MAX_MARKS = 60;

    public const RETURN_LAYAK = 'layak';
    public const RETURN_SERVIS = 'perlu_servis';

    public static function code(array $loan): string
    {
        return 'PJM-' . str_pad((string) (int) $loan['id'], 4, '0', STR_PAD_LEFT);
    }

    public static function statusLabel(string $s): string
    {
        return $s === self::AKTIF ? 'Sedang Dipinjam' : 'Sudah Dikembalikan';
    }

    public static function statusBadge(string $s): string
    {
        return $s === self::AKTIF ? 'warning' : 'success';
    }

    /** "5 hari" dari rentang tanggal (inklusif). */
    public static function usagePeriod(string $start, string $end): string
    {
        $d1 = new DateTimeImmutable($start);
        $d2 = new DateTimeImmutable($end);
        $days = (int) $d1->diff($d2)->days + 1;
        return $days . ' hari';
    }

    // ------------------------------------------------------------------
    // Baca
    // ------------------------------------------------------------------

    private function filterSql(array $f, array &$p): string
    {
        $w = [];
        if (!empty($f['vehicle_id'])) {
            $w[] = 'l.vehicle_id = :vid';
            $p['vid'] = (int) $f['vehicle_id'];
        }
        if (($f['status'] ?? '') === self::AKTIF || ($f['status'] ?? '') === self::DIKEMBALIKAN) {
            $w[] = 'l.status = :st';
            $p['st'] = $f['status'];
        }
        if (($f['q'] ?? '') !== '') {
            $w[] = '(l.borrower_name LIKE :q1 OR v.plate_number LIKE :q2 OR v.plate_key LIKE :q3)';
            $p['q1'] = '%' . $f['q'] . '%';
            $p['q2'] = '%' . $f['q'] . '%';
            $key = Vehicle::normalizePlate($f['q']);
            $p['q3'] = '%' . ($key !== '' ? $key : $f['q']) . '%';
        }
        if (($f['date_from'] ?? '') !== '') {
            $w[] = 'l.end_date >= :df';
            $p['df'] = $f['date_from'];
        }
        if (($f['date_to'] ?? '') !== '') {
            $w[] = 'l.start_date <= :dt';
            $p['dt'] = $f['date_to'];
        }
        return $w ? ' WHERE ' . implode(' AND ', $w) : '';
    }

    public function countFiltered(array $f): int
    {
        $p = [];
        $sql = 'SELECT COUNT(*) AS c FROM vehicle_loans l JOIN vehicles v ON v.id = l.vehicle_id' . $this->filterSql($f, $p);
        return (int) ($this->db->fetchOne($sql, $p)['c'] ?? 0);
    }

    public function listPaginated(array $f, int $limit, int $offset): array
    {
        $p = [];
        $sql = 'SELECT l.*, v.plate_number, v.vehicle_type, v.brand, v.model_type, v.vehicle_name FROM vehicle_loans l JOIN vehicles v ON v.id = l.vehicle_id'
            . $this->filterSql($f, $p) . ' ORDER BY (l.status = \'aktif\') DESC, l.start_date DESC, l.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        return $this->db->fetchAll($sql, $p);
    }

    public function findFull(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT l.*, v.plate_number, v.vehicle_type, v.brand, v.model_type, v.vehicle_name, v.status AS vehicle_status
               FROM vehicle_loans l JOIN vehicles v ON v.id = l.vehicle_id WHERE l.id = :id',
            ['id' => $id]
        ) ?: null;
    }

    /** Checklist satu fase, di-index nomor baris: [no => row]. */
    public function checks(int $loanId, string $phase): array
    {
        $rows = $this->db->fetchAll('SELECT * FROM vehicle_loan_checks WHERE loan_id = :l AND phase = :p ORDER BY item_no', ['l' => $loanId, 'p' => $phase]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['item_no']] = $r;
        }
        return $out;
    }

    public function activeLoanOf(int $vehicleId): ?array
    {
        return $this->db->fetchOne("SELECT * FROM vehicle_loans WHERE vehicle_id = :v AND status = 'aktif' LIMIT 1", ['v' => $vehicleId]) ?: null;
    }

    public function forVehicle(int $vehicleId): array
    {
        return $this->db->fetchAll('SELECT * FROM vehicle_loans WHERE vehicle_id = :v ORDER BY start_date DESC, id DESC', ['v' => $vehicleId]);
    }

    /** Peminjaman aktif yang sudah melewati tanggal selesai (untuk tanda "terlambat kembali"). */
    public function overdueCount(): int
    {
        return (int) ($this->db->fetchOne("SELECT COUNT(*) AS c FROM vehicle_loans WHERE status = 'aktif' AND end_date < CURDATE()")['c'] ?? 0);
    }

    // ------------------------------------------------------------------
    // Tulis (semua dipanggil pemanggil DI DALAM transaksi, kecuali dinyatakan lain)
    // ------------------------------------------------------------------

    /**
     * Simpan peminjaman baru + checklist serah terima + lampiran + ubah status kendaraan -- SATU transaksi.
     * Melempar RuntimeException berpesan ramah bila kendaraan tidak boleh dipinjam.
     *
     * @param array $d      data header peminjaman (kolom vehicle_loans)
     * @param array $checks daftar [item_no, item_name, item_condition, notes]
     * @param array $photos daftar [file_path, caption]
     */
    public function createHandover(int $vehicleId, array $d, array $checks, array $photos): int
    {
        $vm = new Vehicle();
        $pdo = getPDO();
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $v = $vm->lockForUpdate($vehicleId);
            if (!$v) {
                throw new RuntimeException('Kendaraan tidak ditemukan.');
            }
            self::assertBorrowable($v, $this->activeLoanOf($vehicleId));

            $id = $this->create(array_merge($d, [
                'vehicle_id' => $vehicleId,
                'active_vehicle_id' => $vehicleId,
                'status' => self::AKTIF,
                'snap_vehicle_type' => $v['vehicle_type'],
                'snap_plate_number' => $v['plate_number'],
                'snap_model_type' => Vehicle::modelLabel($v),
                'created_by' => currentUserId(),
            ]));
            $this->saveChecks($id, self::PHASE_HANDOVER, $checks);
            foreach ($photos as $ph) {
                $vm->addAttachment(['vehicle_id' => $vehicleId, 'loan_id' => $id, 'loan_phase' => self::PHASE_HANDOVER, 'kind' => 'kondisi', 'file_path' => $ph['file_path'], 'caption' => $ph['caption'] ?? null]);
            }
            $vm->recomputeStatus($vehicleId);
            if ($own) {
                $pdo->commit();
            }
            return $id;
        } catch (Throwable $e) {
            if ($own && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Lempar RuntimeException bila kendaraan tak bisa dipinjam sekarang. */
    public static function assertBorrowable(array $vehicle, ?array $activeLoan): void
    {
        if ($vehicle['status'] === Vehicle::TIDAK_AKTIF) {
            throw new RuntimeException("Kendaraan {$vehicle['plate_number']} berstatus Tidak Aktif dan tidak dapat dipinjam.");
        }
        if ($vehicle['status'] === Vehicle::DIPINJAM || $activeLoan) {
            throw new RuntimeException("Kendaraan {$vehicle['plate_number']} sedang dipinjam"
                . ($activeLoan ? ' oleh ' . $activeLoan['borrower_name'] : '') . ' dan belum dikembalikan.');
        }
        if ($vehicle['status'] === Vehicle::SERVIS) {
            throw new RuntimeException("Kendaraan {$vehicle['plate_number']} sedang dalam servis dan tidak dapat dipinjam sebelum servis selesai.");
        }
    }

    /** Catat pengembalian: tutup peminjaman, simpan checklist pengembalian + lampiran, hitung ulang status kendaraan. */
    public function createReturn(int $loanId, array $d, array $checks, array $photos): void
    {
        $vm = new Vehicle();
        $pdo = getPDO();
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $loan = $this->db->fetchOne('SELECT * FROM vehicle_loans WHERE id = :id FOR UPDATE', ['id' => $loanId]);
            if (!$loan) {
                throw new RuntimeException('Peminjaman tidak ditemukan.');
            }
            if ($loan['status'] !== self::AKTIF) {
                throw new RuntimeException('Peminjaman ini sudah dikembalikan sebelumnya.');
            }
            $vm->lockForUpdate((int) $loan['vehicle_id']);
            $this->updateById($loanId, array_merge($d, [
                'status' => self::DIKEMBALIKAN,
                'active_vehicle_id' => null,
                'returned_by' => currentUserId(),
            ]));
            $this->saveChecks($loanId, self::PHASE_RETURN, $checks);
            foreach ($photos as $ph) {
                $vm->addAttachment(['vehicle_id' => (int) $loan['vehicle_id'], 'loan_id' => $loanId, 'loan_phase' => self::PHASE_RETURN, 'kind' => 'kondisi', 'file_path' => $ph['file_path'], 'caption' => $ph['caption'] ?? null]);
            }
            $vm->recomputeStatus((int) $loan['vehicle_id']);
            if ($own) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($own && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private function saveChecks(int $loanId, string $phase, array $checks): void
    {
        foreach ($checks as $c) {
            $this->db->insert('vehicle_loan_checks', [
                'loan_id' => $loanId,
                'phase' => $phase,
                'item_no' => (int) $c['item_no'],
                'item_name' => $c['item_name'],
                'item_condition' => $c['item_condition'],
                'notes' => ($c['notes'] ?? '') !== '' ? $c['notes'] : null,
            ]);
        }
    }

    /** Titik kerusakan (JSON tersimpan) -> array [{x,y,n}], aman untuk dirender. */
    public static function decodeMarks(?string $json): array
    {
        if (!$json) {
            return [];
        }
        $a = json_decode($json, true);
        if (!is_array($a)) {
            return [];
        }
        $out = [];
        foreach ($a as $m) {
            if (is_array($m) && isset($m['x'], $m['y']) && is_numeric($m['x']) && is_numeric($m['y'])) {
                $out[] = ['x' => max(0, min(100, (float) $m['x'])), 'y' => max(0, min(100, (float) $m['y'])), 'n' => (int) ($m['n'] ?? count($out) + 1)];
            }
        }
        return array_slice($out, 0, self::MAX_MARKS);
    }
}
