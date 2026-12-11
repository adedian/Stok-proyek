<?php
require_once ROOT_PATH . '/core/Model.php';
require_once ROOT_PATH . '/app/models/Vehicle.php';

/**
 * VehicleHandover -- aktivitas "Serah Terima Surat": perpindahan dokumen kendaraan (asli/salinan) dari satu pihak ke pihak lain.
 * Satu baris = satu aktivitas (vehicle_activities lewat activity_id). Bukti dokumen = lampiran (vehicle_attachments.handover_id).
 * Hapus lunak. Tidak mengubah master kendaraan maupun status kendaraan.
 */
class VehicleHandover extends Model
{
    protected string $table = 'vehicle_handovers';
    protected bool $softDelete = true;

    public const FORMS = ['asli' => 'Asli', 'salinan' => 'Salinan'];
    /** Saran jenis dokumen (juga dipakai klasifikasi dokumen hasil impor). */
    public const DOC_KINDS = ['STNK', 'BPKB', 'Kartu Uji Berkala (KIR)', 'Surat Lulus Uji KIR', 'Faktur / Kwitansi', 'Polis Asuransi', 'Surat Keterangan / Pernyataan', 'Lainnya'];

    public function findByActivity(int $activityId): ?array
    {
        return $this->db->fetchOne('SELECT * FROM vehicle_handovers WHERE activity_id = :a AND deleted_at IS NULL', ['a' => $activityId]) ?: null;
    }

    public function forVehicle(int $vehicleId): array
    {
        return $this->db->fetchAll('SELECT * FROM vehicle_handovers WHERE vehicle_id = :v AND deleted_at IS NULL ORDER BY handover_date DESC, id DESC', ['v' => $vehicleId]);
    }

    public function attachments(int $handoverId): array
    {
        return $this->db->fetchAll('SELECT * FROM vehicle_attachments WHERE handover_id = :h ORDER BY id', ['h' => $handoverId]);
    }

    /** Simpan serah terima baru + lampiran (dalam transaksi pemanggil bila ada). */
    public function createHandover(array $d, array $files): int
    {
        $vm = new Vehicle();
        $id = $this->create(array_merge($d, ['created_by' => currentUserId()]));
        foreach ($files as $f) {
            $vm->addAttachment(['vehicle_id' => (int) $d['vehicle_id'], 'handover_id' => $id, 'kind' => 'bukti_dokumen', 'file_path' => $f]);
        }
        return $id;
    }

    public function updateHandover(int $id, array $d, array $files): void
    {
        $cur = $this->find($id);
        if (!$cur) {
            throw new RuntimeException('Data serah terima tidak ditemukan.');
        }
        $this->updateById($id, $d);
        $vm = new Vehicle();
        foreach ($files as $f) {
            $vm->addAttachment(['vehicle_id' => (int) $cur['vehicle_id'], 'handover_id' => $id, 'kind' => 'bukti_dokumen', 'file_path' => $f]);
        }
    }
}
