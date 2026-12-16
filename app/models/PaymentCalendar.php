<?php
require_once ROOT_PATH . '/core/Model.php';
require_once ROOT_PATH . '/app/helpers/money_helper.php';

/**
 * PaymentCalendar -- Kalender Pembayaran Project.
 *
 * Tabel: payment_calendar_projects (project + nominal kontrak) dan payment_calendar_payments (transaksi pembayaran).
 * Project mengacu ke Master Project (projects) -- tidak ada master/duplikat baru.
 *
 * PERSENTASE tidak pernah disimpan: tiap bulan = SUM(pembayaran bulan itu) / nominal kontrak x 100, dihitung saat tampil
 * lewat Money::percent() (per sen, pembulatan half-up 2 desimal, tak pernah menampilkan 100% bila belum persis lunas).
 * Pembayaran dalam bulan & project yang sama otomatis dijumlahkan; ubah/hapus pembayaran atau ubah nominal kontrak
 * langsung tercermin tanpa menyentuh riwayat.
 */
class PaymentCalendar extends Model
{
    protected string $table = 'payment_calendar_projects';

    public const MAX_AMOUNT = 999999999999.0;
    public const MIN_YEAR = 2000;
    public const MAX_YEAR = 2100;

    public const MONTH_SHORT = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
    public const MONTH_LONG = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];

    // =================== Kalender ===================

    /**
     * Baris kalender (satu per project) + total terbayar sepanjang waktu + jumlah transaksi.
     * $projectId > 0 = hanya project itu.
     */
    public function entries(int $projectId = 0): array
    {
        $where = $projectId > 0 ? 'WHERE c.project_id = :pid' : '';
        $params = $projectId > 0 ? ['pid' => $projectId] : [];
        return $this->db->fetchAll(
            "SELECT c.id, c.project_id, c.contract_amount, c.notes,
                    p.project_code, p.project_name, p.deleted_at AS project_deleted_at,
                    COALESCE(SUM(pay.amount), 0) AS total_paid, COUNT(pay.id) AS payment_count
               FROM payment_calendar_projects c
               JOIN projects p ON p.id = c.project_id
          LEFT JOIN payment_calendar_payments pay ON pay.calendar_id = c.id
               {$where}
           GROUP BY c.id, c.project_id, c.contract_amount, c.notes, p.project_code, p.project_name, p.deleted_at
           ORDER BY p.project_name ASC, c.id ASC",
            $params
        );
    }

    /**
     * Jumlah pembayaran per bulan untuk rentang tahun: [calendar_id][tahun][bulan] => "decimal string".
     */
    public function monthlySums(int $yearFrom, int $yearTo): array
    {
        $rows = $this->db->fetchAll(
            "SELECT calendar_id, YEAR(payment_date) AS y, MONTH(payment_date) AS m, SUM(amount) AS total
               FROM payment_calendar_payments
              WHERE payment_date >= :from AND payment_date <= :to
           GROUP BY calendar_id, YEAR(payment_date), MONTH(payment_date)",
            ['from' => sprintf('%04d-01-01', $yearFrom), 'to' => sprintf('%04d-12-31', $yearTo)]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['calendar_id']][(int) $r['y']][(int) $r['m']] = (string) $r['total'];
        }
        return $out;
    }

    /**
     * Semua tahun yang tampil di kalender, otomatis: dari tahun pembayaran paling awal sampai paling akhir
     * (berurutan, tahun tanpa pembayaran di tengahnya ikut), selalu memuat tahun ini. Tahun baru muncul sendiri begitu
     * ada pembayaran bertanggal tahun itu -- tanpa mengubah struktur database.
     */
    public function yearRange(): array
    {
        $row = $this->db->fetchOne("SELECT MIN(YEAR(payment_date)) AS mn, MAX(YEAR(payment_date)) AS mx FROM payment_calendar_payments");
        $now = (int) date('Y');
        $min = max(self::MIN_YEAR, min($now, (int) ($row['mn'] ?? $now)));
        $max = min(self::MAX_YEAR, max($now, (int) ($row['mx'] ?? $now)));
        return range($min, $max);
    }

    // =================== Project ===================

    public function findEntry(int $id)
    {
        return $this->db->fetchOne(
            "SELECT c.*, p.project_code, p.project_name, p.deleted_at AS project_deleted_at,
                    COALESCE((SELECT SUM(amount) FROM payment_calendar_payments WHERE calendar_id = c.id), 0) AS total_paid
               FROM payment_calendar_projects c JOIN projects p ON p.id = c.project_id
              WHERE c.id = :id",
            ['id' => $id]
        );
    }

    public function projectInCalendar(int $projectId): bool
    {
        return (bool) $this->db->fetchOne("SELECT id FROM payment_calendar_projects WHERE project_id = :p", ['p' => $projectId]);
    }

    /** Project Master (belum dihapus) yang BELUM ada di kalender -- untuk dropdown Tambah Project. */
    public function availableProjects(): array
    {
        return $this->db->fetchAll(
            "SELECT p.id, p.project_code, p.project_name
               FROM projects p
              WHERE p.deleted_at IS NULL
                AND NOT EXISTS (SELECT 1 FROM payment_calendar_projects c WHERE c.project_id = p.id)
              ORDER BY p.project_name ASC"
        );
    }

    public function projectExists(int $projectId): bool
    {
        return (bool) $this->db->fetchOne("SELECT id FROM projects WHERE id = :id AND deleted_at IS NULL", ['id' => $projectId]);
    }

    public function removeEntry(int $id): void
    {
        $this->db->query("DELETE FROM payment_calendar_projects WHERE id = :id", ['id' => $id]);
    }

    // =================== Pembayaran ===================

    public function payments(int $calendarId): array
    {
        return $this->db->fetchAll(
            "SELECT pay.*, u.full_name AS created_by_name
               FROM payment_calendar_payments pay LEFT JOIN users u ON u.id = pay.created_by
              WHERE pay.calendar_id = :c ORDER BY pay.payment_date DESC, pay.id DESC",
            ['c' => $calendarId]
        );
    }

    public function findPayment(int $id)
    {
        return $this->db->fetchOne("SELECT * FROM payment_calendar_payments WHERE id = :id", ['id' => $id]);
    }

    public function addPayment(array $row): int
    {
        return $this->db->insert('payment_calendar_payments', $row);
    }

    public function updatePayment(int $id, array $row): void
    {
        $this->db->update('payment_calendar_payments', $row, 'id = :pk', ['pk' => $id]);
    }

    public function deletePayment(int $id): void
    {
        $this->db->query("DELETE FROM payment_calendar_payments WHERE id = :id", ['id' => $id]);
    }

    public function totalPaid(int $calendarId): string
    {
        $r = $this->db->fetchOne("SELECT COALESCE(SUM(amount), 0) AS t FROM payment_calendar_payments WHERE calendar_id = :c", ['c' => $calendarId]);
        return (string) ($r['t'] ?? '0');
    }

    /**
     * Data widget Dashboard (dilihat semua user): HANYA persentase -- nominal kontrak/pembayaran tidak ikut keluar.
     * @return array{years: int[], rows: array, lunas: int}
     */
    public function dashboardData(): array
    {
        $years = $this->yearRange();
        $sums = $this->monthlySums($years[0], end($years));
        $rows = [];
        $lunas = 0;
        foreach ($this->entries(0) as $en) {
            if ($en['project_deleted_at'] !== null) {
                continue;
            }
            $cid = (int) $en['id'];
            $months = [];
            foreach ($years as $y) {
                for ($m = 1; $m <= 12; $m++) {
                    $sum = $sums[$cid][$y][$m] ?? null;
                    $has = $sum !== null && Money::cents($sum) !== 0;
                    $months[$y][$m] = $has ? ['text' => Money::percent($sum, $en['contract_amount'])['text'], 'val' => Money::percent($sum, $en['contract_amount'])['bar']] : null;
                }
            }
            $status = Money::paymentStatus($en['total_paid'], $en['contract_amount']);
            $hasPaid = Money::cents($en['total_paid']) !== 0;
            $pct = $hasPaid ? Money::percent($en['total_paid'], $en['contract_amount']) : null;
            if ($status === Money::STATUS_PAID) {
                $lunas++;
            }
            $rows[] = [
                'id' => $cid, 'name' => $en['project_name'], 'code' => $en['project_code'], 'months' => $months,
                'total_text' => $pct ? $pct['text'] : '', 'total_bar' => $pct ? $pct['bar'] : 0.0, 'status' => $status,
            ];
        }
        return ['years' => $years, 'rows' => $rows, 'lunas' => $lunas];
    }

    // =================== Tampilan ===================

    /** Teks persentase ("10", "33,33", "100") atau '' bila tak ada pembayaran. */
    public static function pctText($paid, $contract): string
    {
        if (Money::cents($paid) === 0) {
            return '';
        }
        return Money::percent($paid, $contract)['text'];
    }
}
