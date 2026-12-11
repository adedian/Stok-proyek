<?php
/**
 * Tabel riwayat aktivitas gabungan (peminjaman, pengembalian, servis, perpanjangan pajak/surat).
 * Variabel: $activity, $showVehicle (bool, tampilkan kolom kendaraan), $offset (nomor urut awal)
 */
$showVehicle = $showVehicle ?? false;
$offset = $offset ?? 0;
?>
<div class="table-responsive">
    <table class="table table-hover align-middle mb-0 table-wide">
        <thead class="table-light">
            <tr>
                <th style="width:50px">No</th>
                <th>Tanggal</th>
                <?php if ($showVehicle): ?><th>Kendaraan</th><?php endif; ?>
                <th>Aktivitas</th>
                <th>Keterangan</th>
                <th class="text-end">Biaya</th>
                <th class="text-center no-print">Rincian</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($activity)): ?>
                <tr><td colspan="<?= $showVehicle ? 7 : 6 ?>" class="p-0">
                    <div class="empty-state"><i class="bi bi-clock-history empty-icon"></i><div class="empty-title">Belum ada aktivitas yang sesuai.</div></div>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($activity as $n => $a): $url = Vehicle::activityUrl($a); ?>
                <tr>
                    <td data-label="No" class="text-muted"><?= (int) $offset + $n + 1 ?></td>
                    <td data-label="Tanggal"><?= e(formatTanggal($a['act_date'])) ?></td>
                    <?php if ($showVehicle): ?>
                        <td data-label="Kendaraan"><a href="<?= route('kendaraan', 'detail', ['id' => (int) $a['vehicle_id']]) ?>" class="fw-semibold text-decoration-none"><?= e($a['plate_number']) ?></a>
                            <div class="small text-muted"><?= e(Vehicle::modelLabel($a) ?: $a['vehicle_type']) ?></div></td>
                    <?php endif; ?>
                    <td data-label="Aktivitas"><span class="badge bg-<?= e(Vehicle::activityBadge($a['act_type'])) ?>"><?= e(Vehicle::ACTIVITY_TYPES[$a['act_type']] ?? $a['act_type']) ?></span></td>
                    <td data-label="Keterangan"><?= e($a['summary']) ?></td>
                    <td data-label="Biaya" class="text-end"><?= $a['amount'] !== null && (float) $a['amount'] > 0 ? e(formatRupiah($a['amount'])) : '<span class="text-muted">-</span>' ?></td>
                    <td data-label="Rincian" class="text-center no-print"><?= $url ? '<a href="' . e($url) . '" class="btn btn-sm btn-outline-secondary" title="Rincian"><i class="bi bi-eye"></i></a>' : '' ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
