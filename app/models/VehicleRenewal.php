<?php
require_once ROOT_PATH . '/core/Model.php';
require_once ROOT_PATH . '/app/models/Vehicle.php';
require_once ROOT_PATH . '/app/models/VehicleTax.php';

/**
 * VehicleRenewal -- riwayat perpanjangan pajak / STNK / dokumen lain.
 *
 * Setiap perpanjangan = SATU baris riwayat baru (tidak pernah menimpa/menghapus masa berlaku sebelumnya). Di transaksi
 * yang sama, tanggal berakhir di Master Kendaraan diperbarui (Pajak Tahunan -> tax_due_date; STNK & STNK 5 Tahunan ->
 * stnk_due_date; dokumen lain tidak menyentuh master) dan pengingat pajak lama ditutup (VehicleTax).
 */
class VehicleRenewal extends Model
{
    protected string $table = 'vehicle_renewals';

    private function filterSql(array $f, array &$p): string
    {
        $w = [];
        if (!empty($f['vehicle_id'])) {
            $w[] = 'r.vehicle_id = :vid';
            $p['vid'] = (int) $f['vehicle_id'];
        }
        if (($f['doc_type'] ?? '') !== '' && isset(Vehicle::DOC_TYPES[$f['doc_type']])) {
            $w[] = 'r.doc_type = :dt0';
            $p['dt0'] = $f['doc_type'];
        }
        if (($f['date_from'] ?? '') !== '') {
            $w[] = 'r.paid_date >= :df';
            $p['df'] = $f['date_from'];
        }
        if (($f['date_to'] ?? '') !== '') {
            $w[] = 'r.paid_date <= :dt';
            $p['dt'] = $f['date_to'];
        }
        return $w ? ' WHERE ' . implode(' AND ', $w) : '';
    }

    public function countFiltered(array $f): int
    {
        $p = [];
        return (int) ($this->db->fetchOne('SELECT COUNT(*) AS c FROM vehicle_renewals r' . $this->filterSql($f, $p), $p)['c'] ?? 0);
    }

    public function listPaginated(array $f, int $limit, int $offset): array
    {
        $p = [];
        $sql = 'SELECT r.*, v.plate_number, v.vehicle_type, v.brand, v.model_type, v.vehicle_name FROM vehicle_renewals r JOIN vehicles v ON v.id = r.vehicle_id'
            . $this->filterSql($f, $p) . ' ORDER BY r.paid_date DESC, r.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        return $this->db->fetchAll($sql, $p);
    }

    public function findFull(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT r.*, v.plate_number, v.vehicle_type, v.brand, v.model_type, v.vehicle_name, v.tax_due_date, v.stnk_due_date FROM vehicle_renewals r
               JOIN vehicles v ON v.id = r.vehicle_id WHERE r.id = :id',
            ['id' => $id]
        ) ?: null;
    }

    public function forVehicle(int $vehicleId): array
    {
        return $this->db->fetchAll('SELECT * FROM vehicle_renewals WHERE vehicle_id = :v ORDER BY paid_date DESC, id DESC', ['v' => $vehicleId]);
    }

    public static function docLabel(array $r): string
    {
        if ($r['doc_type'] === 'lainnya' && trim((string) ($r['doc_label'] ?? '')) !== '') {
            return $r['doc_label'];
        }
        return Vehicle::DOC_TYPES[$r['doc_type']] ?? $r['doc_type'];
    }

    /**
     * Simpan perpanjangan + perbarui master + tutup pengingat lama, SATU transaksi.
     * prev_expiry_date diambil dari master TERKINI (di bawah kunci baris) bila tidak diisi pemanggil.
     */
    public function renew(int $vehicleId, array $d): int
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
            $col = self::masterColumn($d['doc_type']);
            if (($d['prev_expiry_date'] ?? null) === null && $col !== null) {
                $d['prev_expiry_date'] = $v[$col];
            }
            $id = $this->create(array_merge($d, ['vehicle_id' => $vehicleId, 'created_by' => currentUserId()]));
            if ($col !== null) {
                $vm->updateById($vehicleId, [$col => $d['new_expiry_date']]);
            }
            if ($d['doc_type'] === 'pajak_tahunan') {
                // Pengingat periode lama ditutup; bila tanggal baru sudah dekat, pengingat periode baru dibuat.
                (new VehicleTax())->syncVehicle($vehicleId, null, $id);
            }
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

    /** Kolom Master Kendaraan yang ikut diperbarui oleh jenis dokumen ini (null = tidak ada). */
    public static function masterColumn(string $docType): ?string
    {
        if ($docType === 'pajak_tahunan') {
            return 'tax_due_date';
        }
        if ($docType === 'stnk' || $docType === 'stnk_5_tahunan') {
            return 'stnk_due_date';
        }
        return null;
    }
}
