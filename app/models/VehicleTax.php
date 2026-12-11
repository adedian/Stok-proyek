<?php
require_once ROOT_PATH . '/core/Model.php';
require_once ROOT_PATH . '/app/models/SystemSetting.php';

/**
 * VehicleTax -- pengingat jatuh tempo PAJAK kendaraan (H-5).
 *
 * ATURAN
 *   - Tanggal pengingat = tanggal jatuh tempo - 5 hari KALENDER (11 Des -> muncul 6 Des). Dihitung otomatis dari
 *     vehicles.tax_due_date, zona waktu Asia/Jakarta (config.php) -- tidak ada input tanggal pengingat manual.
 *   - Satu baris vehicle_tax_notifications per (kendaraan, tanggal jatuh tempo) = per periode pajak. UNIQUE di DB +
 *     INSERT IGNORE => pemeriksaan berulang (cron, buka aplikasi, simpan form) TIDAK PERNAH membuat notifikasi ganda.
 *   - Status: aktif (H-5 s/d hari jatuh tempo) | terlambat (lewat jatuh tempo) | selesai (pajak sudah diperpanjang /
 *     tanggal jatuh tempo berubah -> pengingat lama ditutup, tidak tampil lagi).
 *   - Kendaraan baru / tanggal pajak diubah: syncVehicle() dipanggil langsung saat disimpan, jadi pengingat langsung
 *     terhitung dari tanggalnya.
 *
 * PEMERIKSAAN OTOMATIS
 *   1. Cron: `php bin/kendaraan_cek_pajak.php` (lihat DEPLOY/laporan) -- terjadwal harian, memanggil runAll().
 *   2. Fallback saat aplikasi diakses: maybeRunThrottled() (dipanggil dari DashboardStat::activeAlerts) -- paling sering
 *      sekali per VehicleTax::THROTTLE_HOURS jam (klaim atomik di system_settings), aman dari balapan banyak request.
 *   Tampilan (lonceng/dashboard) selalu dihitung dari tanggal hari ini, jadi benar walau pemeriksaan belum berjalan.
 */
class VehicleTax extends Model
{
    protected string $table = 'vehicle_tax_notifications';

    public const REMIND_DAYS = 5;
    public const THROTTLE_HOURS = 3;
    private const SETTING_KEY = 'vehicle_tax_last_check';

    public static function remindDate(string $due): string
    {
        return (new DateTimeImmutable($due))->modify('-' . self::REMIND_DAYS . ' days')->format('Y-m-d');
    }

    /** Selisih hari kalender: (jatuh tempo - hari ini). Negatif = sudah lewat. */
    public static function daysLeft(string $due, string $today): int
    {
        $d = (new DateTimeImmutable($today))->diff(new DateTimeImmutable($due));
        return (int) $d->format('%r%a');
    }

    /**
     * Sinkronkan pengingat SATU kendaraan terhadap tax_due_date-nya per $today (default hari ini).
     * Aman dipanggil berulang. Mengembalikan ['created'=>n, 'late'=>n, 'resolved'=>n].
     */
    public function syncVehicle(int $vehicleId, ?string $today = null, ?int $renewalId = null): array
    {
        $today = $today ?? date('Y-m-d');
        $out = ['created' => 0, 'late' => 0, 'resolved' => 0];
        $v = $this->db->fetchOne('SELECT id, status, tax_due_date FROM vehicles WHERE id = :id', ['id' => $vehicleId]);
        if (!$v) {
            return $out;
        }
        $due = $v['tax_due_date'];

        // 1. Tutup pengingat yang periodenya tidak lagi sama dengan tanggal pajak sekarang (sudah diperpanjang/diubah).
        $open = $this->db->fetchAll("SELECT id, due_date FROM vehicle_tax_notifications WHERE vehicle_id = :v AND status IN ('aktif','terlambat')", ['v' => $vehicleId]);
        foreach ($open as $o) {
            if ($due === null || $o['due_date'] !== $due) {
                $this->db->update('vehicle_tax_notifications',
                    ['status' => 'selesai', 'resolved_at' => date('Y-m-d H:i:s'), 'resolved_renewal_id' => $renewalId],
                    'id = :pk', ['pk' => $o['id']]);
                $out['resolved']++;
            }
        }

        if ($due === null || $v['status'] === 'tidak_aktif') {
            return $out;
        }

        // 2. Periode pajak sekarang: buat (sekali) bila hari ini >= H-5; sesuaikan aktif/terlambat.
        if ($today >= self::remindDate($due)) {
            $status = $today > $due ? 'terlambat' : 'aktif';
            $stmt = $this->db->query(
                'INSERT IGNORE INTO vehicle_tax_notifications (vehicle_id, due_date, remind_date, status) VALUES (:v, :d, :r, :s)',
                ['v' => $vehicleId, 'd' => $due, 'r' => self::remindDate($due), 's' => $status]
            );
            if ($stmt->rowCount() === 1) {
                $out['created']++;
            } else {
                $row = $this->db->fetchOne('SELECT id, status, resolved_renewal_id FROM vehicle_tax_notifications WHERE vehicle_id = :v AND due_date = :d', ['v' => $vehicleId, 'd' => $due]);
                if ($row && $row['status'] !== $status && ($row['status'] !== 'selesai' || $row['resolved_renewal_id'] === null)) {
                    $this->db->update('vehicle_tax_notifications', ['status' => $status, 'resolved_at' => null], 'id = :pk', ['pk' => $row['id']]);
                    if ($status === 'terlambat') {
                        $out['late']++;
                    }
                }
            }
        }
        return $out;
    }

    /**
     * Periksa SEMUA kendaraan relevan (pajak <= hari ini + 5, atau masih punya pengingat terbuka).
     * $dryRun: tidak menulis apa pun, hanya melaporkan kandidat. Mengembalikan ringkasan + daftar kandidat.
     */
    public function runAll(?string $today = null, bool $dryRun = false): array
    {
        $today = $today ?? date('Y-m-d');
        $limit = (new DateTimeImmutable($today))->modify('+' . self::REMIND_DAYS . ' days')->format('Y-m-d');
        $ids = $this->db->fetchAll(
            "SELECT id FROM vehicles WHERE status <> 'tidak_aktif' AND tax_due_date IS NOT NULL AND tax_due_date <= :lim
             UNION
             SELECT vehicle_id FROM vehicle_tax_notifications WHERE status IN ('aktif','terlambat')",
            ['lim' => $limit]
        );
        $sum = ['today' => $today, 'checked' => count($ids), 'created' => 0, 'late' => 0, 'resolved' => 0, 'candidates' => []];
        foreach ($ids as $r) {
            $vid = (int) $r['id'];
            $v = $this->db->fetchOne('SELECT plate_number, tax_due_date, status FROM vehicles WHERE id = :id', ['id' => $vid]);
            if ($dryRun) {
                if ($v && $v['tax_due_date'] && $v['status'] !== 'tidak_aktif' && $today >= self::remindDate($v['tax_due_date'])) {
                    $sum['candidates'][] = $v['plate_number'] . ' jatuh tempo ' . $v['tax_due_date'] . ' (' . self::daysLeft($v['tax_due_date'], $today) . ' hari)';
                }
                continue;
            }
            $r2 = $this->syncVehicle($vid, $today);
            $sum['created'] += $r2['created'];
            $sum['late'] += $r2['late'];
            $sum['resolved'] += $r2['resolved'];
        }
        return $sum;
    }

    /**
     * Fallback pemeriksaan saat aplikasi diakses: paling sering sekali per THROTTLE_HOURS jam. Klaim atomik lewat
     * UPDATE bersyarat sehingga hanya SATU request yang menjalankan pemeriksaan. Tidak pernah melempar error.
     */
    public static function maybeRunThrottled(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        try {
            $pdo = getPDO();
            $now = date('Y-m-d H:i:s');
            $threshold = date('Y-m-d H:i:s', time() - self::THROTTLE_HOURS * 3600);
            $pdo->prepare("INSERT IGNORE INTO system_settings (setting_key, setting_value, setting_group) VALUES (:k, '', 'kendaraan')")
                ->execute(['k' => self::SETTING_KEY]);
            $claim = $pdo->prepare("UPDATE system_settings SET setting_value = :now WHERE setting_key = :k AND (setting_value IS NULL OR setting_value = '' OR setting_value < :th)");
            $claim->execute(['now' => $now, 'k' => self::SETTING_KEY, 'th' => $threshold]);
            if ($claim->rowCount() !== 1) {
                return;
            }
            (new self())->runAll();
        } catch (Throwable $e) {
            error_log('VehicleTax::maybeRunThrottled gagal: ' . $e->getMessage());
        }
    }

    /**
     * Pengingat yang sedang berlaku untuk ditampilkan (lonceng/dashboard/halaman): H-5 s/d terlambat, kendaraan aktif,
     * belum ditutup. Status & sisa hari dihitung dari $today (bukan dari kolom status tersimpan).
     */
    public function activeForDisplay(?string $today = null): array
    {
        $today = $today ?? date('Y-m-d');
        $rows = $this->db->fetchAll(
            "SELECT n.id, n.vehicle_id, n.due_date, n.remind_date, v.plate_number, v.vehicle_type, v.brand, v.model_type, v.vehicle_name
               FROM vehicle_tax_notifications n JOIN vehicles v ON v.id = n.vehicle_id
              WHERE n.status IN ('aktif','terlambat') AND v.status <> 'tidak_aktif' AND v.tax_due_date = n.due_date AND n.remind_date <= :t
              ORDER BY n.due_date ASC, v.plate_number ASC",
            ['t' => $today]
        );
        foreach ($rows as &$r) {
            $r['days_left'] = self::daysLeft($r['due_date'], $today);
            $r['late'] = $r['days_left'] < 0;
        }
        unset($r);
        return $rows;
    }

    /** Kalimat sisa hari: "5 hari lagi" / "hari ini" / "terlambat 3 hari". */
    public static function daysLabel(int $daysLeft): string
    {
        if ($daysLeft > 0) {
            return $daysLeft . ' hari lagi';
        }
        if ($daysLeft === 0) {
            return 'jatuh tempo hari ini';
        }
        return 'terlambat ' . abs($daysLeft) . ' hari';
    }

    /** Riwayat pengingat satu kendaraan (untuk halaman detail). */
    public function forVehicle(int $vehicleId): array
    {
        return $this->db->fetchAll('SELECT * FROM vehicle_tax_notifications WHERE vehicle_id = :v ORDER BY due_date DESC', ['v' => $vehicleId]);
    }
}
