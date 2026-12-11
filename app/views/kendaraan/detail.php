<?php
/** Detail Kendaraan. Variabel: $v, $activeLoan, $taxNotes, $renewals, $activity, $af, $pagination, $baseQuery, $today */
$id = (int) $v['id'];
$active = $v['status'] !== Vehicle::TIDAK_AKTIF;
$taxLeft = $v['tax_due_date'] ? VehicleTax::daysLeft($v['tax_due_date'], $today) : null;
$stnkLeft = $v['stnk_due_date'] ? VehicleTax::daysLeft($v['stnk_due_date'], $today) : null;
$postForm = function (string $action, string $label, string $icon, string $cls, string $confirm) use ($id) {
    echo '<form method="POST" action="' . e(route('kendaraan', $action, ['id' => $id])) . '" class="d-inline kdr-confirm" data-message="' . e($confirm) . '">'
        . csrfField() . '<button type="submit" class="btn ' . $cls . '"><i class="bi ' . e($icon) . '"></i> ' . e($label) . '</button></form> ';
};
$dateCell = function (?string $d, ?int $left) {
    if (!$d) {
        return '<span class="text-muted">Belum diisi</span>';
    }
    $cls = $left < 0 ? 'danger' : ($left <= VehicleTax::REMIND_DAYS ? 'warning' : 'success');
    return '<strong>' . e(formatTanggal($d)) . '</strong> <span class="badge bg-' . $cls . '">' . e($left < 0 ? 'Terlambat ' . abs($left) . ' hari' : ($left === 0 ? 'Hari ini' : $left . ' hari lagi')) . '</span>';
};
$info = [
    'Jenis Kendaraan' => $v['vehicle_type'], 'Merek' => $v['brand'], 'Tipe / Model' => $v['model_type'], 'Tahun' => $v['year'],
    'Warna' => $v['color'], 'No. Rangka' => $v['chassis_no'], 'No. Mesin' => $v['engine_no'],
];
?>
<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0"><?= e($v['plate_number']) ?> <span class="badge bg-<?= e(Vehicle::statusBadge($v['status'])) ?> fs-6 align-middle"><?= e(Vehicle::statusLabel($v['status'])) ?></span></h4>
        <small class="text-muted"><?= e(Vehicle::modelLabel($v) ?: $v['vehicle_type']) ?><?= $v['year'] ? ' &middot; ' . (int) $v['year'] : '' ?></small>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if (can('kendaraan', 'edit')): ?><a href="<?= route('kendaraan', 'edit', ['id' => $id]) ?>" class="btn btn-outline-primary"><i class="bi bi-pencil"></i> Ubah</a><?php endif; ?>
        <?php if (can('kendaraan_pinjam', 'create') && $v['status'] === Vehicle::TERSEDIA): ?><a href="<?= route('kendaraan_pinjam', 'create', ['vehicle_id' => $id]) ?>" class="btn btn-warning"><i class="bi bi-key"></i> Pinjam</a><?php endif; ?>
        <?php if (can('kendaraan_servis', 'create') && $active): ?><a href="<?= route('kendaraan_servis', 'create', ['vehicle_id' => $id]) ?>" class="btn btn-outline-info"><i class="bi bi-tools"></i> Catat Servis</a><?php endif; ?>
        <?php if (can('kendaraan_pajak', 'create') && $active): ?><a href="<?= route('kendaraan_pajak', 'create', ['vehicle_id' => $id]) ?>" class="btn btn-outline-success"><i class="bi bi-file-earmark-check"></i> Perpanjang Surat/Pajak</a><?php endif; ?>
        <?php if (can('kendaraan', 'delete')): ?>
            <?php $active ? $postForm('toggleStatus', 'Nonaktifkan', 'bi-slash-circle', 'btn-outline-danger', 'Nonaktifkan kendaraan ' . $v['plate_number'] . '? Histori tetap tersimpan, kendaraan tidak bisa dipinjam/diservis lagi sampai diaktifkan kembali.')
                      : $postForm('toggleStatus', 'Aktifkan Kembali', 'bi-check-circle', 'btn-outline-success', 'Aktifkan kembali kendaraan ' . $v['plate_number'] . '?'); ?>
        <?php endif; ?>
        <a href="<?= route('kendaraan') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
    </div>
</div>

<?php if ($active && $taxLeft !== null && $taxLeft <= VehicleTax::REMIND_DAYS): ?>
    <div class="alert alert-<?= $taxLeft < 0 ? 'danger' : 'warning' ?> py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-exclamation-triangle-fill"></i> <strong>Pajak <?= $taxLeft < 0 ? 'TERLAMBAT' : 'segera jatuh tempo' ?>:</strong>
            <?= e(Vehicle::modelLabel($v) ?: $v['vehicle_type']) ?> (<?= e($v['plate_number']) ?>) jatuh tempo <?= e(formatTanggal($v['tax_due_date'])) ?> &mdash; <?= e(VehicleTax::daysLabel($taxLeft)) ?>.</span>
        <?php if (can('kendaraan_pajak', 'create')): ?><a href="<?= route('kendaraan_pajak', 'create', ['vehicle_id' => $id]) ?>" class="btn btn-sm btn-dark">Perpanjang Sekarang</a><?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($activeLoan): ?>
    <div class="alert alert-warning py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-key-fill"></i> Sedang dipinjam oleh <strong><?= e($activeLoan['borrower_name']) ?></strong> (<?= e(formatTanggalRentang($activeLoan['start_date'], $activeLoan['end_date'])) ?>)<?= $activeLoan['end_date'] < $today ? ' &mdash; <strong class="text-danger">melewati tanggal selesai</strong>' : '' ?>.</span>
        <?php if (can('kendaraan_pinjam', 'view')): ?><a href="<?= route('kendaraan_pinjam', 'detail', ['id' => (int) $activeLoan['id']]) ?>" class="btn btn-sm btn-dark">Lihat Peminjaman</a><?php endif; ?>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="card-section-title mb-2">Data Kendaraan</div>
            <div class="row g-2">
                <?php foreach ($info as $label => $val): ?>
                    <div class="col-6 col-md-4"><span class="text-muted small d-block"><?= e($label) ?></span><?= e(($val === null || $val === '') ? '-' : (string) $val) ?></div>
                <?php endforeach; ?>
                <div class="col-12 col-md-8"><span class="text-muted small d-block">Info Dokumen Lain</span><?= nl2br(e($v['other_docs'] ?: '-')) ?></div>
                <div class="col-12"><span class="text-muted small d-block">Catatan</span><?= nl2br(e($v['notes'] ?: '-')) ?></div>
            </div>
        </div></div>
    </div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="card-section-title mb-2">Masa Berlaku</div>
            <div class="mb-2"><span class="text-muted small d-block">Pajak berakhir</span><?= $dateCell($v['tax_due_date'], $taxLeft) ?></div>
            <div class="mb-2"><span class="text-muted small d-block">STNK berakhir</span><?= $dateCell($v['stnk_due_date'], $stnkLeft) ?></div>
            <?php if (!empty($v['photo_file'])): ?>
                <img src="<?= e(fileUrl($v['photo_file'])) ?>" alt="Foto kendaraan" class="img-fluid rounded border mt-2">
            <?php endif; ?>
        </div></div>
    </div>
</div>

<?php if (!empty($renewals)): ?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="card-section-title mb-2">Riwayat Masa Berlaku (Perpanjangan)</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Dokumen</th><th>Tgl Bayar</th><th>Berakhir Sebelumnya</th><th>Berakhir Terbaru</th><th class="text-end">Nominal</th></tr></thead>
                <tbody>
                <?php foreach ($renewals as $r): ?>
                    <tr>
                        <td data-label="Dokumen"><?= can('kendaraan_pajak', 'view') ? '<a href="' . e(route('kendaraan_pajak', 'detail', ['id' => (int) $r['id']])) . '" class="text-decoration-none">' . e(VehicleRenewal::docLabel($r)) . '</a>' : e(VehicleRenewal::docLabel($r)) ?></td>
                        <td data-label="Tgl Bayar"><?= e(formatTanggal($r['paid_date'])) ?></td>
                        <td data-label="Berakhir Sebelumnya"><?= $r['prev_expiry_date'] ? e(formatTanggal($r['prev_expiry_date'])) : '-' ?></td>
                        <td data-label="Berakhir Terbaru"><?= e(formatTanggal($r['new_expiry_date'])) ?></td>
                        <td data-label="Nominal" class="text-end"><?= (float) $r['amount'] > 0 ? e(formatRupiah($r['amount'])) : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="card-section-title mb-2">Riwayat Aktivitas Kendaraan</div>
        <form method="GET" action="<?= route('kendaraan', 'detail', ['id' => $id]) ?>" class="row g-2 align-items-end mb-3">
            <div class="col-12 col-md-4">
                <label class="form-label small text-muted mb-1">Jenis Aktivitas</label>
                <select name="a_type" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <?php foreach (Vehicle::ACTIVITY_TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $af['type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3"><label class="form-label small text-muted mb-1">Dari</label><input type="date" name="a_from" class="form-control form-control-sm" value="<?= e($af['date_from']) ?>"></div>
            <div class="col-6 col-md-3"><label class="form-label small text-muted mb-1">Sampai</label><input type="date" name="a_to" class="form-control form-control-sm" value="<?= e($af['date_to']) ?>"></div>
            <div class="col-12 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary w-100" title="Filter"><i class="bi bi-search"></i></button>
                <a href="<?= route('kendaraan', 'detail', ['id' => $id]) ?>" class="btn btn-sm btn-outline-secondary w-100" title="Reset"><i class="bi bi-x-circle"></i></a>
            </div>
        </form>
        <?php $showVehicle = false; $offset = (int) $pagination['offset']; require __DIR__ . '/_activity_table.php'; ?>
    </div>
</div>
<?php require ROOT_PATH . '/app/views/partials/pagination.php'; ?>
<script>
document.querySelectorAll('form.kdr-confirm').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.message || 'Lanjutkan?')) { e.preventDefault(); } });
});
</script>
