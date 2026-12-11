<?php
/** Detail Perpanjangan. Variabel: $r */
$file = function (?string $path, string $label) {
    if (!$path) { return '<span class="text-muted">-</span>'; }
    $isPdf = str_ends_with($path, '.pdf');
    return '<a href="' . e(fileUrl($path)) . '" target="_blank" class="text-decoration-none">' . ($isPdf ? '<i class="bi bi-file-earmark-pdf"></i> Buka PDF' : '<img src="' . e(fileUrl($path)) . '" alt="' . e($label) . '" style="max-height:140px;border-radius:8px;border:1px solid #dee2e6">') . '</a>';
};
?>
<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Perpanjangan <?= e(VehicleRenewal::docLabel($r)) ?> &mdash; <?= e($r['plate_number']) ?></h4>
        <small class="text-muted">Dibayar <?= e(formatTanggal($r['paid_date'])) ?></small>
    </div>
    <div class="d-flex gap-2">
        <?php if (can('kendaraan', 'view')): ?><a href="<?= route('kendaraan', 'detail', ['id' => (int) $r['vehicle_id']]) ?>" class="btn btn-outline-secondary">Kendaraan</a><?php endif; ?>
        <a href="<?= route('kendaraan_pajak') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
    </div>
</div>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="row g-3">
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Kendaraan</span><?= e($r['plate_number']) ?><div class="small text-muted"><?= e(Vehicle::modelLabel($r) ?: $r['vehicle_type']) ?></div></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Jenis Dokumen</span><?= e(VehicleRenewal::docLabel($r)) ?></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Tanggal Bayar</span><?= e(formatTanggal($r['paid_date'])) ?></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Nominal</span><?= (float) $r['amount'] > 0 ? e(formatRupiah($r['amount'])) : '-' ?></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Berakhir Sebelumnya</span><?= $r['prev_expiry_date'] ? e(formatTanggal($r['prev_expiry_date'])) : '-' ?></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Berakhir Terbaru</span><strong><?= e(formatTanggal($r['new_expiry_date'])) ?></strong></div>
        <div class="col-12 col-md-6"><span class="text-muted small d-block">Keterangan</span><?= e($r['notes'] ?: '-') ?></div>
        <div class="col-md-6"><span class="text-muted small d-block mb-1">Bukti Bayar</span><?= $file($r['proof_file'], 'Bukti bayar') ?></div>
        <div class="col-md-6"><span class="text-muted small d-block mb-1">Dokumen Terbaru</span><?= $file($r['new_doc_file'], 'Dokumen terbaru') ?></div>
    </div>
</div></div>
