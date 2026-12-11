<?php
require_once ROOT_PATH . '/core/Model.php';

/**
 * Vehicle -- master Data Kendaraan + lampiran + riwayat aktivitas gabungan.
 *
 * STATUS = kondisi aktual kendaraan:
 *   tersedia | dipinjam (ada peminjaman AKTIF) | servis (ada servis berstatus "proses") | tidak_aktif (dinonaktifkan manual).
 * Status dipelihara oleh recomputeStatus() yang dipanggil di dalam transaksi tiap peminjaman/servis berubah, jadi
 * "Tersedia" hanya kembali bila TIDAK ada aktivitas lain yang berlangsung. Kendaraan tidak pernah dihapus (histori
 * peminjaman/servis/pajak tetap utuh): menghapus = menonaktifkan (tidak_aktif).
 */
class Vehicle extends Model
{
    protected string $table = 'vehicles';

    public const TERSEDIA = 'tersedia';
    public const DIPINJAM = 'dipinjam';
    public const SERVIS = 'servis';
    public const TIDAK_AKTIF = 'tidak_aktif';

    public const STATUS_LABELS = [
        self::TERSEDIA => 'Tersedia',
        self::DIPINJAM => 'Sedang Dipinjam',
        self::SERVIS => 'Sedang Servis',
        self::TIDAK_AKTIF => 'Tidak Aktif',
    ];
    public const STATUS_BADGES = [
        self::TERSEDIA => 'success',
        self::DIPINJAM => 'warning',
        self::SERVIS => 'info',
        self::TIDAK_AKTIF => 'secondary',
    ];

    /** Jenis kendaraan yang ditawarkan di form (bisa diketik bebas lewat daftar saran). */
    public const VEHICLE_TYPES = ['Mobil', 'Minibus / Van', 'Pick Up', 'Truk', 'Sepeda Motor', 'Lainnya'];

    public const DOC_TYPES = [
        'pajak_tahunan' => 'Pajak Tahunan',
        'stnk' => 'STNK',
        'stnk_5_tahunan' => 'Perpanjangan STNK 5 Tahunan',
        'lainnya' => 'Dokumen Lainnya',
    ];

    public static function statusLabel(?string $s): string
    {
        return self::STATUS_LABELS[$s] ?? (string) $s;
    }

    public static function statusBadge(?string $s): string
    {
        return self::STATUS_BADGES[$s] ?? 'secondary';
    }

    /** Nopol dinormalkan: huruf besar, tanpa spasi/tanda baca -- dipakai sebagai kunci unik & pencarian. */
    public static function normalizePlate(string $plate): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $plate));
    }

    /** "Daihatsu Grand Max Minibus" -- merek + tipe (untuk tampilan/cetak). */
    public static function modelLabel(array $v): string
    {
        // Nama Kendaraan (diisi manual / hasil impor Excel) dipakai apa adanya bila ada; selain itu merek + tipe.
        $n = trim((string) ($v['vehicle_name'] ?? ''));
        if ($n !== '') {
            return $n;
        }
        return trim(trim((string) ($v['brand'] ?? '')) . ' ' . trim((string) ($v['model_type'] ?? '')));
    }

    /** Label singkat di dropdown: "L 1234 AB - Daihatsu Grand Max (Mobil)". */
    public static function optionLabel(array $v): string
    {
        $m = self::modelLabel($v);
        return $v['plate_number'] . ($m !== '' ? ' - ' . $m : '') . ' (' . $v['vehicle_type'] . ')';
    }

    // ------------------------------------------------------------------
    // Daftar & pencarian
    // ------------------------------------------------------------------

    private function filterSql(array $f, array &$p): string
    {
        $w = [];
        if (($f['q'] ?? '') !== '') {
            $w[] = "(v.plate_number LIKE :q1 OR v.plate_key LIKE :q2 OR v.vehicle_name LIKE :q8 OR v.owner_name LIKE :q9 OR v.location LIKE :q10 OR v.brand LIKE :q3 OR v.model_type LIKE :q4 OR v.vehicle_type LIKE :q5 OR v.chassis_no LIKE :q6 OR v.engine_no LIKE :q7)";
            $like = '%' . $f['q'] . '%';
            $likeKey = '%' . self::normalizePlate($f['q']) . '%';
            $p['q1'] = $like;
            $p['q2'] = $likeKey === '%%' ? $like : $likeKey;
            $p['q3'] = $like;
            $p['q4'] = $like;
            $p['q5'] = $like;
            $p['q6'] = $like;
            $p['q7'] = $like;
            $p['q8'] = $like;
            $p['q9'] = $like;
            $p['q10'] = $like;
        }
        if (($f['status'] ?? '') !== '' && isset(self::STATUS_LABELS[$f['status']])) {
            $w[] = 'v.status = :st';
            $p['st'] = $f['status'];
        }
        if (($f['vehicle_type'] ?? '') !== '') {
            $w[] = 'v.vehicle_type = :vt';
            $p['vt'] = $f['vehicle_type'];
        }
        if (($f['tax'] ?? '') === 'dekat') {
            $w[] = "v.status <> 'tidak_aktif' AND v.tax_due_date IS NOT NULL AND v.tax_due_date <= DATE_ADD(CURDATE(), INTERVAL 5 DAY)";
        }
        return $w ? ' WHERE ' . implode(' AND ', $w) : '';
    }

    public function countFiltered(array $f): int
    {
        $p = [];
        $sql = 'SELECT COUNT(*) AS c FROM vehicles v' . $this->filterSql($f, $p);
        return (int) ($this->db->fetchOne($sql, $p)['c'] ?? 0);
    }

    public function listPaginated(array $f, int $limit, int $offset): array
    {
        $p = [];
        $sql = 'SELECT v.*, (SELECT COUNT(*) FROM vehicle_documents d WHERE d.vehicle_id = v.id) AS doc_count FROM vehicles v' . $this->filterSql($f, $p)
            . ' ORDER BY (v.status = \'tidak_aktif\') ASC, v.plate_number ASC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        return $this->db->fetchAll($sql, $p);
    }

    /** Kendaraan untuk dropdown. $onlyStatus: daftar status yang boleh (null = semua yang belum nonaktif). */
    public function options(?array $onlyStatus = null, bool $includeInactive = false): array
    {
        $w = [];
        $p = [];
        if ($onlyStatus) {
            $ph = [];
            foreach (array_values($onlyStatus) as $i => $s) {
                $ph[] = ':s' . $i;
                $p['s' . $i] = $s;
            }
            $w[] = 'status IN (' . implode(',', $ph) . ')';
        } elseif (!$includeInactive) {
            $w[] = "status <> 'tidak_aktif'";
        }
        return $this->db->fetchAll('SELECT * FROM vehicles' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY plate_number', $p);
    }

    public function plateExists(string $plateKey, int $exceptId = 0): bool
    {
        $r = $this->db->fetchOne('SELECT id FROM vehicles WHERE plate_key = :k AND id <> :id LIMIT 1', ['k' => $plateKey, 'id' => $exceptId]);
        return $r !== null;
    }

    // ------------------------------------------------------------------
    // Status
    // ------------------------------------------------------------------

    /**
     * Hitung ulang status kendaraan dari kondisi aktual. HARUS dipanggil di dalam transaksi pemanggil (tidak membuka
     * transaksi sendiri). Kendaraan tidak_aktif tidak diubah di sini (hanya Aktifkan/Nonaktifkan manual).
     */
    public function recomputeStatus(int $vehicleId): string
    {
        $v = $this->db->fetchOne('SELECT status FROM vehicles WHERE id = :id', ['id' => $vehicleId]);
        if (!$v) {
            return '';
        }
        if ($v['status'] === self::TIDAK_AKTIF) {
            return self::TIDAK_AKTIF;
        }
        $loan = $this->db->fetchOne("SELECT id FROM vehicle_loans WHERE vehicle_id = :id AND status = 'aktif' LIMIT 1", ['id' => $vehicleId]);
        if ($loan) {
            $new = self::DIPINJAM;
        } else {
            $svc = $this->db->fetchOne("SELECT id FROM vehicle_services WHERE vehicle_id = :id AND status = 'proses' AND deleted_at IS NULL LIMIT 1", ['id' => $vehicleId]);
            $new = $svc ? self::SERVIS : self::TERSEDIA;
            if (!$svc) {
                // Dikembalikan dengan kondisi "perlu servis" dan belum ada servis SELESAI sesudahnya -> tetap
                // "Sedang Servis" (menunggu servis): kendaraan baru Tersedia lagi bila layak / sudah diservis.
                $lastLoan = $this->db->fetchOne(
                    "SELECT id, return_condition, returned_date FROM vehicle_loans WHERE vehicle_id = :id AND status = 'dikembalikan' ORDER BY returned_date DESC, id DESC LIMIT 1",
                    ['id' => $vehicleId]
                );
                if ($lastLoan && $lastLoan['return_condition'] === 'perlu_servis') {
                    $done = $this->db->fetchOne(
                        "SELECT id FROM vehicle_services WHERE vehicle_id = :id AND status = 'selesai' AND deleted_at IS NULL AND service_date >= :d LIMIT 1",
                        ['id' => $vehicleId, 'd' => $lastLoan['returned_date']]
                    );
                    if (!$done) {
                        $new = self::SERVIS;
                    }
                }
            }
        }
        if ($new !== $v['status']) {
            $this->db->update('vehicles', ['status' => $new], 'id = :pk', ['pk' => $vehicleId]);
        }
        return $new;
    }

    /** Kunci baris kendaraan (SELECT ... FOR UPDATE) -- serialisasi pinjam/servis bersamaan. Wajib di dalam transaksi. */
    public function lockForUpdate(int $vehicleId): ?array
    {
        $r = $this->db->fetchOne('SELECT * FROM vehicles WHERE id = :id FOR UPDATE', ['id' => $vehicleId]);
        return $r ?: null;
    }

    // ------------------------------------------------------------------
    // Lampiran
    // ------------------------------------------------------------------

    public function addAttachment(array $d): int
    {
        return $this->db->insert('vehicle_attachments', [
            'vehicle_id' => (int) $d['vehicle_id'],
            'loan_id' => $d['loan_id'] ?? null,
            'loan_phase' => $d['loan_phase'] ?? null,
            'service_id' => $d['service_id'] ?? null,
            'handover_id' => $d['handover_id'] ?? null,
            'kind' => $d['kind'] ?? 'foto',
            'file_path' => $d['file_path'],
            'caption' => ($d['caption'] ?? '') !== '' ? mb_substr((string) $d['caption'], 0, 150) : null,
            'created_by' => currentUserId(),
        ]);
    }

    public function loanAttachments(int $loanId, ?string $phase = null): array
    {
        $sql = 'SELECT * FROM vehicle_attachments WHERE loan_id = :l';
        $p = ['l' => $loanId];
        if ($phase !== null) {
            $sql .= ' AND loan_phase = :ph';
            $p['ph'] = $phase;
        }
        return $this->db->fetchAll($sql . ' ORDER BY id', $p);
    }

    public function serviceAttachments(int $serviceId): array
    {
        return $this->db->fetchAll('SELECT * FROM vehicle_attachments WHERE service_id = :s ORDER BY id', ['s' => $serviceId]);
    }

    public function findAttachment(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM vehicle_attachments WHERE id = :id', ['id' => $id]) ?: null;
    }

    public function deleteAttachment(int $id): void
    {
        $this->db->query('DELETE FROM vehicle_attachments WHERE id = :id', ['id' => $id]);
    }

    /** Apakah path file ini tercatat di salah satu kolom file modul Kendaraan (dipakai FileController). */
    public function fileIsKnown(string $rel): bool
    {
        $checks = [
            'SELECT 1 FROM vehicles WHERE photo_file = :p LIMIT 1',
            'SELECT 1 FROM vehicle_attachments WHERE file_path = :p LIMIT 1',
            'SELECT 1 FROM vehicle_documents WHERE file_path = :p LIMIT 1',
            'SELECT 1 FROM vehicle_renewals WHERE proof_file = :p OR new_doc_file = :p2 LIMIT 1',
            'SELECT 1 FROM vehicle_loans WHERE sign_company_file = :p OR sign_borrower_file = :p2 OR return_sign_company_file = :p3 OR return_sign_borrower_file = :p4 LIMIT 1',
        ];
        foreach ($checks as $sql) {
            $params = ['p' => $rel];
            foreach (['p2', 'p3', 'p4'] as $k) {
                if (strpos($sql, ':' . $k) !== false) {
                    $params[$k] = $rel;
                }
            }
            if ($this->db->fetchOne($sql, $params)) {
                return true;
            }
        }
        return false;
    }

    // ------------------------------------------------------------------
    // Riwayat aktivitas gabungan (peminjaman, pengembalian, servis, perpanjangan pajak/surat)
    // ------------------------------------------------------------------

    public const ACTIVITY_TYPES = [
        'peminjaman' => 'Peminjaman',
        'pengembalian' => 'Pengembalian',
        'servis' => 'Servis',
        'perpanjangan_pajak' => 'Perpanjangan Pajak',
        'perpanjangan_surat' => 'Perpanjangan Surat',
        'serah_terima_surat' => 'Serah Terima Surat',
    ];

    private function activityUnionSql(): string
    {
        return "
            SELECT 'peminjaman' AS act_type, l.start_date AS act_date, l.vehicle_id, l.id AS ref_id,
                   CONCAT('Dipinjam oleh ', l.borrower_name, ' (', DATE_FORMAT(l.start_date, '%d/%m/%Y'), ' s/d ', DATE_FORMAT(l.end_date, '%d/%m/%Y'), ')') AS summary,
                   NULL AS amount, l.created_at AS sort_ts
              FROM vehicle_loans l
            UNION ALL
            SELECT 'pengembalian', l.returned_date, l.vehicle_id, l.id,
                   CONCAT('Dikembalikan oleh ', l.borrower_name, ' - kondisi ', IF(l.return_condition = 'layak', 'layak pakai', 'perlu servis')),
                   NULL, l.updated_at
              FROM vehicle_loans l WHERE l.status = 'dikembalikan' AND l.returned_date IS NOT NULL
            UNION ALL
            SELECT 'servis', s.service_date, s.vehicle_id, s.activity_id,
                   CONCAT(s.service_type, IF(s.workshop IS NULL OR s.workshop = '', '', CONCAT(' di ', s.workshop)), IF(s.status = 'proses', ' (dalam proses)', '')),
                   s.total_cost, s.created_at
              FROM vehicle_services s WHERE s.deleted_at IS NULL AND s.activity_id IS NOT NULL
            UNION ALL
            SELECT IF(r.doc_type = 'pajak_tahunan', 'perpanjangan_pajak', 'perpanjangan_surat'), r.paid_date, r.vehicle_id, r.activity_id,
                   CONCAT(IF(r.doc_type = 'lainnya', COALESCE(NULLIF(r.doc_label, ''), 'Dokumen lainnya'),
                             CASE r.doc_type WHEN 'pajak_tahunan' THEN 'Pajak Tahunan' WHEN 'stnk' THEN 'STNK' ELSE 'Perpanjangan STNK 5 Tahunan' END),
                          ' diperpanjang sampai ', DATE_FORMAT(r.new_expiry_date, '%d/%m/%Y')),
                   r.amount, r.created_at
              FROM vehicle_renewals r WHERE r.activity_id IS NOT NULL
            UNION ALL
            SELECT 'serah_terima_surat', h.handover_date, h.vehicle_id, h.activity_id,
                   CONCAT(h.doc_name, ' (', IF(h.doc_form = 'salinan', 'salinan', 'asli'), '): ', h.from_party, ' -> ', h.to_party),
                   NULL, h.created_at
              FROM vehicle_handovers h WHERE h.deleted_at IS NULL";
    }

    private function activityWhere(array $f, array &$p): string
    {
        $w = [];
        if (!empty($f['vehicle_id'])) {
            $w[] = 'a.vehicle_id = :vid';
            $p['vid'] = (int) $f['vehicle_id'];
        }
        if (($f['type'] ?? '') !== '' && isset(self::ACTIVITY_TYPES[$f['type']])) {
            $w[] = 'a.act_type = :atype';
            $p['atype'] = $f['type'];
        }
        if (($f['date_from'] ?? '') !== '') {
            $w[] = 'a.act_date >= :df';
            $p['df'] = $f['date_from'];
        }
        if (($f['date_to'] ?? '') !== '') {
            $w[] = 'a.act_date <= :dt';
            $p['dt'] = $f['date_to'];
        }
        return $w ? ' WHERE ' . implode(' AND ', $w) : '';
    }

    public function countActivity(array $f): int
    {
        $p = [];
        $sql = 'SELECT COUNT(*) AS c FROM (' . $this->activityUnionSql() . ') a' . $this->activityWhere($f, $p);
        return (int) ($this->db->fetchOne($sql, $p)['c'] ?? 0);
    }

    public function activity(array $f, int $limit, int $offset): array
    {
        $p = [];
        $sql = 'SELECT a.*, v.plate_number, v.vehicle_type, v.brand, v.model_type, v.vehicle_name FROM (' . $this->activityUnionSql() . ') a'
            . ' JOIN vehicles v ON v.id = a.vehicle_id' . $this->activityWhere($f, $p)
            . ' ORDER BY a.act_date DESC, a.sort_ts DESC, a.ref_id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        return $this->db->fetchAll($sql, $p);
    }

    /** URL halaman rincian tiap jenis aktivitas (null kalau pengguna tak berhak membukanya). */
    public static function activityUrl(array $a): ?string
    {
        switch ($a['act_type']) {
            case 'peminjaman':
            case 'pengembalian':
                return can('kendaraan_pinjam', 'view') ? route('kendaraan_pinjam', 'detail', ['id' => (int) $a['ref_id']]) : null;
            default: // servis, perpanjangan, serah terima: semuanya satu menu Aktivitas (ref_id = id aktivitas)
                return can('kendaraan_aktivitas', 'view') ? route('kendaraan_aktivitas', 'detail', ['id' => (int) $a['ref_id']]) : null;
        }
    }

    public static function activityBadge(string $type): string
    {
        return ['peminjaman' => 'warning', 'pengembalian' => 'success', 'servis' => 'info', 'perpanjangan_pajak' => 'primary', 'perpanjangan_surat' => 'secondary', 'serah_terima_surat' => 'dark'][$type] ?? 'secondary';
    }
}
