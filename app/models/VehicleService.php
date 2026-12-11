<?php
require_once ROOT_PATH . '/core/Model.php';
require_once ROOT_PATH . '/app/models/Vehicle.php';

/**
 * VehicleService -- riwayat servis kendaraan (+ rincian komponen/spare part & biaya, + foto bukti di vehicle_attachments).
 *
 * Status: 'proses' (kendaraan "Sedang Servis") atau 'selesai'. Hapus = soft delete (deleted_at), baris & foto tetap ada.
 * Setiap perubahan dilakukan di dalam transaksi bersama pengunci baris kendaraan + recomputeStatus(), supaya status
 * kendaraan selalu cocok dengan kondisi aktual (kembali Tersedia hanya bila tidak ada aktivitas lain).
 */
class VehicleService extends Model
{
    protected string $table = 'vehicle_services';
    protected bool $softDelete = true;

    public const PROSES = 'proses';
    public const SELESAI = 'selesai';

    public const MAX_COST = 999999999999.0;

    /** Saran jenis servis di form. */
    public const SERVICE_TYPES = ['Servis Berkala', 'Ganti Oli', 'Perbaikan / Kerusakan', 'Ganti Ban', 'Ganti Aki', 'Kelistrikan', 'Bodi / Cat', 'Lainnya'];

    public static function statusLabel(string $s): string
    {
        return $s === self::PROSES ? 'Dalam Proses' : 'Selesai';
    }

    public static function statusBadge(string $s): string
    {
        return $s === self::PROSES ? 'info' : 'success';
    }

    private function filterSql(array $f, array &$p): string
    {
        $w = ['s.deleted_at IS NULL'];
        if (!empty($f['vehicle_id'])) {
            $w[] = 's.vehicle_id = :vid';
            $p['vid'] = (int) $f['vehicle_id'];
        }
        if (($f['status'] ?? '') === self::PROSES || ($f['status'] ?? '') === self::SELESAI) {
            $w[] = 's.status = :st';
            $p['st'] = $f['status'];
        }
        if (($f['date_from'] ?? '') !== '') {
            $w[] = 's.service_date >= :df';
            $p['df'] = $f['date_from'];
        }
        if (($f['date_to'] ?? '') !== '') {
            $w[] = 's.service_date <= :dt';
            $p['dt'] = $f['date_to'];
        }
        if (($f['q'] ?? '') !== '') {
            $w[] = '(s.service_type LIKE :q1 OR s.workshop LIKE :q2 OR s.description LIKE :q3)';
            $p['q1'] = '%' . $f['q'] . '%';
            $p['q2'] = '%' . $f['q'] . '%';
            $p['q3'] = '%' . $f['q'] . '%';
        }
        return ' WHERE ' . implode(' AND ', $w);
    }

    public function countFiltered(array $f): int
    {
        $p = [];
        $sql = 'SELECT COUNT(*) AS c FROM vehicle_services s JOIN vehicles v ON v.id = s.vehicle_id' . $this->filterSql($f, $p);
        return (int) ($this->db->fetchOne($sql, $p)['c'] ?? 0);
    }

    public function listPaginated(array $f, int $limit, int $offset): array
    {
        $p = [];
        $sql = 'SELECT s.*, v.plate_number, v.vehicle_type, v.brand, v.model_type, v.vehicle_name,
                       (SELECT COUNT(*) FROM vehicle_attachments a WHERE a.service_id = s.id) AS photo_count
                  FROM vehicle_services s JOIN vehicles v ON v.id = s.vehicle_id' . $this->filterSql($f, $p)
            . ' ORDER BY s.service_date DESC, s.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        return $this->db->fetchAll($sql, $p);
    }

    /** Total biaya seluruh hasil filter (bukan hanya halaman ini). */
    public function totalCostFiltered(array $f): float
    {
        $p = [];
        $sql = 'SELECT COALESCE(SUM(s.total_cost),0) AS t FROM vehicle_services s JOIN vehicles v ON v.id = s.vehicle_id' . $this->filterSql($f, $p);
        return (float) ($this->db->fetchOne($sql, $p)['t'] ?? 0);
    }

    public function findFull(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT s.*, v.plate_number, v.vehicle_type, v.brand, v.model_type, v.vehicle_name FROM vehicle_services s
               JOIN vehicles v ON v.id = s.vehicle_id WHERE s.id = :id AND s.deleted_at IS NULL',
            ['id' => $id]
        ) ?: null;
    }

    public function items(int $serviceId): array
    {
        return $this->db->fetchAll('SELECT * FROM vehicle_service_items WHERE service_id = :s ORDER BY sort_order, id', ['s' => $serviceId]);
    }

    public function forVehicle(int $vehicleId): array
    {
        return $this->db->fetchAll('SELECT * FROM vehicle_services WHERE vehicle_id = :v AND deleted_at IS NULL ORDER BY service_date DESC, id DESC', ['v' => $vehicleId]);
    }

    private function writeItems(int $serviceId, array $items): float
    {
        $this->db->query('DELETE FROM vehicle_service_items WHERE service_id = :s', ['s' => $serviceId]);
        $total = 0.0;
        foreach (array_values($items) as $i => $it) {
            $this->db->insert('vehicle_service_items', [
                'service_id' => $serviceId,
                'part_name' => $it['part_name'],
                'qty' => $it['qty'],
                'cost' => $it['cost'],
                'sort_order' => $i,
            ]);
            $total += (float) $it['cost'];
        }
        return round($total, 2);
    }

    /** Simpan servis baru. $photos = [[file_path, kind, caption], ...]. Mengembalikan id servis. */
    public function createService(array $d, array $items, array $photos): int
    {
        $vm = new Vehicle();
        $pdo = getPDO();
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $v = $vm->lockForUpdate((int) $d['vehicle_id']);
            if (!$v) {
                throw new RuntimeException('Kendaraan tidak ditemukan.');
            }
            self::assertServiceable($v, $d['status']);
            $id = $this->create(array_merge($d, ['total_cost' => 0, 'created_by' => currentUserId()]));
            $total = $this->writeItems($id, $items);
            $this->updateById($id, ['total_cost' => $total]);
            foreach ($photos as $ph) {
                $vm->addAttachment(['vehicle_id' => (int) $d['vehicle_id'], 'service_id' => $id, 'kind' => $ph['kind'], 'file_path' => $ph['file_path'], 'caption' => $ph['caption'] ?? null]);
            }
            $vm->recomputeStatus((int) $d['vehicle_id']);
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

    /** Ubah servis (kendaraan tidak bisa diganti): header, rincian komponen, foto baru. */
    public function updateService(int $id, array $d, array $items, array $photos): void
    {
        $vm = new Vehicle();
        $pdo = getPDO();
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $cur = $this->db->fetchOne('SELECT * FROM vehicle_services WHERE id = :id AND deleted_at IS NULL FOR UPDATE', ['id' => $id]);
            if (!$cur) {
                throw new RuntimeException('Data servis tidak ditemukan.');
            }
            $vid = (int) $cur['vehicle_id'];
            $v = $vm->lockForUpdate($vid);
            if (($d['status'] ?? $cur['status']) === self::PROSES && $cur['status'] !== self::PROSES) {
                self::assertServiceable($v, self::PROSES);
            }
            $total = $this->writeItems($id, $items);
            $this->updateById($id, array_merge($d, ['total_cost' => $total]));
            foreach ($photos as $ph) {
                $vm->addAttachment(['vehicle_id' => $vid, 'service_id' => $id, 'kind' => $ph['kind'], 'file_path' => $ph['file_path'], 'caption' => $ph['caption'] ?? null]);
            }
            $vm->recomputeStatus($vid);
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

    /** Tandai selesai: kendaraan kembali Tersedia bila tidak ada aktivitas lain. */
    public function finish(int $id, string $date): void
    {
        $vm = new Vehicle();
        $pdo = getPDO();
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $cur = $this->db->fetchOne('SELECT * FROM vehicle_services WHERE id = :id AND deleted_at IS NULL FOR UPDATE', ['id' => $id]);
            if (!$cur) {
                throw new RuntimeException('Data servis tidak ditemukan.');
            }
            if ($cur['status'] === self::SELESAI) {
                throw new RuntimeException('Servis ini sudah berstatus Selesai.');
            }
            $vm->lockForUpdate((int) $cur['vehicle_id']);
            $this->updateById($id, ['status' => self::SELESAI, 'finished_date' => $date]);
            $vm->recomputeStatus((int) $cur['vehicle_id']);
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

    /** Hapus lunak: baris & foto tetap tersimpan; status kendaraan dihitung ulang. */
    public function softDeleteService(int $id): void
    {
        $vm = new Vehicle();
        $pdo = getPDO();
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $cur = $this->db->fetchOne('SELECT * FROM vehicle_services WHERE id = :id AND deleted_at IS NULL FOR UPDATE', ['id' => $id]);
            if (!$cur) {
                throw new RuntimeException('Data servis tidak ditemukan.');
            }
            $vm->lockForUpdate((int) $cur['vehicle_id']);
            $this->deleteById($id);
            $vm->recomputeStatus((int) $cur['vehicle_id']);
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

    public static function assertServiceable(array $vehicle, string $newStatus): void
    {
        if ($newStatus !== self::PROSES) {
            return; // mencatat servis yang sudah selesai tidak mengubah status kendaraan
        }
        if ($vehicle['status'] === Vehicle::TIDAK_AKTIF) {
            throw new RuntimeException("Kendaraan {$vehicle['plate_number']} berstatus Tidak Aktif.");
        }
        if ($vehicle['status'] === Vehicle::DIPINJAM) {
            throw new RuntimeException("Kendaraan {$vehicle['plate_number']} sedang dipinjam; selesaikan pengembaliannya dulu sebelum servis dimulai.");
        }
    }
}
