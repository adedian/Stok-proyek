<?php
require_once ROOT_PATH . '/core/Model.php';
require_once ROOT_PATH . '/app/models/Vehicle.php';

/**
 * VehicleActivity -- identitas SATU aktivitas kendaraan (menu "Aktivitas").
 *
 * Kategori: servis | perpanjangan (surat/pajak) | serah_terima (surat). Baris ini hanya memegang identitas
 * (kategori + kendaraan + pembuat + waktu); data rincinya tetap di tabel per kategori, dihubungkan lewat kolom
 * activity_id: vehicle_services, vehicle_renewals, vehicle_handovers. Tanggal, status, dan deskripsi pada daftar
 * DIHITUNG dari tabel rinci (satu sumber kebenaran, tidak ada salinan yang bisa tidak sinkron).
 * Hapus = hapus lunak (deleted_at), baris rinci & lampiran tetap tersimpan.
 */
class VehicleActivity extends Model
{
    protected string $table = 'vehicle_activities';
    protected bool $softDelete = true;

    public const SERVIS = 'servis';
    public const PERPANJANGAN = 'perpanjangan';
    public const SERAH_TERIMA = 'serah_terima';

    public const CATEGORIES = [
        self::SERVIS => 'Servis Kendaraan',
        self::PERPANJANGAN => 'Perpanjangan Surat/Pajak',
        self::SERAH_TERIMA => 'Serah Terima Surat',
    ];
    public const CATEGORY_BADGES = [self::SERVIS => 'info', self::PERPANJANGAN => 'primary', self::SERAH_TERIMA => 'secondary'];
    public const CATEGORY_ICONS = [self::SERVIS => 'bi-tools', self::PERPANJANGAN => 'bi-file-earmark-check', self::SERAH_TERIMA => 'bi-arrow-left-right'];

    public static function categoryLabel(?string $c): string
    {
        return self::CATEGORIES[$c] ?? (string) $c;
    }

    public static function code(array $a): string
    {
        return 'AKT-' . str_pad((string) (int) ($a['activity_id'] ?? $a['id']), 4, '0', STR_PAD_LEFT);
    }

    public function createHeader(string $category, int $vehicleId): int
    {
        if (!isset(self::CATEGORIES[$category])) {
            throw new InvalidArgumentException('Kategori aktivitas tidak dikenal.');
        }
        return $this->create(['category' => $category, 'vehicle_id' => $vehicleId, 'created_by' => currentUserId()]);
    }

    private const SELECT = "a.id, a.category, a.vehicle_id, a.created_by, a.created_at,
            v.plate_number, v.vehicle_type, v.brand, v.model_type, v.vehicle_name,
            u.full_name AS creator_name,
            s.id AS service_id, s.service_date, s.service_type, s.workshop, s.status AS service_status, s.total_cost,
            r.id AS renewal_id, r.paid_date, r.doc_type AS renewal_doc_type, r.doc_label, r.new_expiry_date, r.amount AS renewal_amount,
            h.id AS handover_id, h.handover_date, h.doc_type AS handover_doc_type, h.doc_name, h.doc_form, h.from_party, h.to_party,
            COALESCE(s.service_date, r.paid_date, h.handover_date) AS act_date,
            CASE a.category WHEN 'servis' THEN s.status ELSE 'selesai' END AS act_status";

    private const FROM = " FROM vehicle_activities a
            JOIN vehicles v ON v.id = a.vehicle_id
            LEFT JOIN users u ON u.id = a.created_by
            LEFT JOIN vehicle_services s ON s.activity_id = a.id AND s.deleted_at IS NULL
            LEFT JOIN vehicle_renewals r ON r.activity_id = a.id
            LEFT JOIN vehicle_handovers h ON h.activity_id = a.id AND h.deleted_at IS NULL";

    private function filterSql(array $f, array &$p): string
    {
        $w = ['a.deleted_at IS NULL'];
        if (($f['category'] ?? '') !== '' && isset(self::CATEGORIES[$f['category']])) {
            $w[] = 'a.category = :cat';
            $p['cat'] = $f['category'];
        }
        if (!empty($f['vehicle_id'])) {
            $w[] = 'a.vehicle_id = :vid';
            $p['vid'] = (int) $f['vehicle_id'];
        }
        if (($f['date_from'] ?? '') !== '') {
            $w[] = 'COALESCE(s.service_date, r.paid_date, h.handover_date) >= :df';
            $p['df'] = $f['date_from'];
        }
        if (($f['date_to'] ?? '') !== '') {
            $w[] = 'COALESCE(s.service_date, r.paid_date, h.handover_date) <= :dt';
            $p['dt'] = $f['date_to'];
        }
        if (($f['q'] ?? '') !== '') {
            $cols = ['v.plate_number', 'v.plate_key', 'v.vehicle_name', 'v.brand', 'v.model_type', 's.service_type', 's.workshop', 's.description',
                'r.doc_label', 'r.notes', 'h.doc_name', 'h.doc_number', 'h.purpose', 'h.from_party', 'h.to_party'];
            $parts = [];
            foreach ($cols as $i => $c) {
                $parts[] = "{$c} LIKE :q{$i}";
                $p['q' . $i] = '%' . ($c === 'v.plate_key' ? Vehicle::normalizePlate($f['q']) : $f['q']) . '%';
            }
            $w[] = '(' . implode(' OR ', $parts) . ')';
        }
        return ' WHERE ' . implode(' AND ', $w);
    }

    public function countFiltered(array $f): int
    {
        $p = [];
        return (int) ($this->db->fetchOne('SELECT COUNT(*) AS c' . self::FROM . $this->filterSql($f, $p), $p)['c'] ?? 0);
    }

    public function listPaginated(array $f, int $limit, int $offset): array
    {
        $p = [];
        $sql = 'SELECT ' . self::SELECT . self::FROM . $this->filterSql($f, $p)
            . ' ORDER BY act_date DESC, a.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        return $this->db->fetchAll($sql, $p);
    }

    /** Satu aktivitas lengkap (identitas + kolom ringkas rinci + data kendaraan), atau null. */
    public function findFull(int $id): ?array
    {
        $r = $this->db->fetchOne('SELECT ' . self::SELECT . self::FROM . ' WHERE a.id = :id AND a.deleted_at IS NULL', ['id' => $id]);
        return $r ?: null;
    }

    /** Ringkasan satu baris untuk daftar. */
    public static function describe(array $a): string
    {
        switch ($a['category']) {
            case self::SERVIS:
                return trim(($a['service_type'] ?? '') . (($a['workshop'] ?? '') !== '' ? ' di ' . $a['workshop'] : ''));
            case self::PERPANJANGAN:
                $label = ($a['renewal_doc_type'] ?? '') === 'lainnya' && trim((string) ($a['doc_label'] ?? '')) !== ''
                    ? $a['doc_label'] : (Vehicle::DOC_TYPES[$a['renewal_doc_type'] ?? ''] ?? (string) ($a['renewal_doc_type'] ?? ''));
                return $label . ' diperpanjang sampai ' . (!empty($a['new_expiry_date']) ? formatTanggal($a['new_expiry_date']) : '-');
            default:
                $form = ($a['doc_form'] ?? '') === 'salinan' ? 'salinan' : 'asli';
                return ($a['doc_name'] ?? '') . ' (' . $form . '): ' . ($a['from_party'] ?? '') . ' → ' . ($a['to_party'] ?? '');
        }
    }

    public static function statusLabel(string $cat, string $status): string
    {
        return $cat === self::SERVIS ? VehicleService::statusLabel($status) : 'Selesai';
    }

    public static function statusBadge(string $cat, string $status): string
    {
        return $cat === self::SERVIS ? VehicleService::statusBadge($status) : 'success';
    }
}
