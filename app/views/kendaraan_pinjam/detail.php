<?php
/** Detail Peminjaman. Variabel: $loan, $handoverChecks, $returnChecks, $handoverPhotos, $returnPhotos, $today */
$id = (int) $loan['id'];
$returned = $loan['status'] === VehicleLoan::DIKEMBALIKAN;
$late = !$returned && $loan['end_date'] < $today;
$sign = function (?string $file, string $label) {
    echo '<div class="text-center"><div class="small text-muted mb-1">' . e($label) . '</div>'
        . ($file ? '<img src="' . e(fileUrl($file)) . '" alt="Tanda tangan ' . e($label) . '" class="kdr-sign-img">' : '<div class="text-muted small border rounded py-4">Tidak ada tanda tangan digital</div>') . '</div>';
};
$gallery = function (array $photos) {
    if (!$photos) { echo '<div class="text-muted small">Tidak ada foto.</div>'; return; }
    echo '<div class="kdr-gallery">';
    foreach ($photos as $p) {
        echo '<div><a href="' . e(fileUrl($p['file_path'])) . '" target="_blank"><img src="' . e(fileUrl($p['file_path'])) . '" alt="Foto kondisi"></a>'
            . ($p['caption'] ? '<div class="cap">' . e($p['caption']) . '</div>' : '') . '</div>';
    }
    echo '</div>';
};
$condBadge = fn($c) => $c ? '<span class="badge bg-' . ($c['item_condition'] === 'baik' ? 'success' : 'danger') . '">' . ($c['item_condition'] === 'baik' ? 'Baik' : 'Rusak') . '</span>' : '<span class="text-muted">-</span>';
?>
<link rel="stylesheet" href="<?= assetUrl('/assets/css/kendaraan.css') ?>">
<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Peminjaman <?= e(VehicleLoan::code($loan)) ?>
            <span class="badge bg-<?= e(VehicleLoan::statusBadge($loan['status'])) ?> fs-6 align-middle"><?= e(VehicleLoan::statusLabel($loan['status'])) ?></span>
            <?php if ($late): ?><span class="badge bg-danger fs-6 align-middle">Lewat tenggat</span><?php endif; ?></h4>
        <small class="text-muted"><?= e($loan['snap_plate_number']) ?> &middot; <?= e($loan['borrower_name']) ?> &middot; <?= e(formatTanggalRentang($loan['start_date'], $loan['end_date'])) ?></small>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if (!$returned && can('kendaraan_pinjam', 'return')): ?><a href="<?= route('kendaraan_pinjam', 'kembali', ['id' => $id]) ?>" class="btn btn-success"><i class="bi bi-box-arrow-in-left"></i> Catat Pengembalian</a><?php endif; ?>
        <?php if (can('kendaraan_pinjam', 'print')): ?>
            <a href="<?= route('kendaraan_pinjam', 'print', ['id' => $id]) ?>" target="_blank" class="btn btn-outline-dark"><i class="bi bi-printer"></i> Cetak Serah Terima</a>
            <?php if ($returned): ?><a href="<?= route('kendaraan_pinjam', 'print', ['id' => $id, 'phase' => 'pengembalian']) ?>" target="_blank" class="btn btn-outline-dark"><i class="bi bi-printer"></i> Cetak Pengembalian</a><?php endif; ?>
        <?php endif; ?>
        <?php if (can('kendaraan', 'view')): ?><a href="<?= route('kendaraan', 'detail', ['id' => (int) $loan['vehicle_id']]) ?>" class="btn btn-outline-secondary">Kendaraan</a><?php endif; ?>
        <a href="<?= route('kendaraan_pinjam') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
    </div>
</div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="card-section-title mb-2">Data Peminjaman</div>
    <div class="row g-2">
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Jenis Kendaraan</span><?= e($loan['snap_vehicle_type']) ?></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">No. Polisi</span><?= e($loan['snap_plate_number']) ?></div>
        <div class="col-12 col-md-6"><span class="text-muted small d-block">Tipe Kendaraan</span><?= e($loan['snap_model_type'] ?: '-') ?></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Nama Peminjam</span><?= e($loan['borrower_name']) ?></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Tgl Mulai - Selesai</span><?= e(formatTanggalRentang($loan['start_date'], $loan['end_date'])) ?></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Masa Pemakaian</span><?= e($loan['usage_period'] ?: '-') ?></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Keperluan</span><?= e($loan['purpose'] ?: '-') ?></div>
        <?php if ($returned): ?>
            <div class="col-6 col-md-3"><span class="text-muted small d-block">Dikembalikan pada</span><?= e(formatTanggal($loan['returned_date'])) ?></div>
            <div class="col-6 col-md-3"><span class="text-muted small d-block">Kondisi saat kembali</span><span class="badge bg-<?= $loan['return_condition'] === 'layak' ? 'success' : 'warning' ?>"><?= $loan['return_condition'] === 'layak' ? 'Layak pakai' : 'Perlu servis' ?></span></div>
        <?php endif; ?>
    </div>
</div></div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="card-section-title mb-2">Checklist Serah Terima<?= $returned ? ' &amp; Pengembalian' : '' ?></div>
    <div class="table-responsive">
        <table class="table table-bordered align-middle mb-0 kdr-check-table">
            <thead class="table-light text-center">
                <tr><th style="width:42px">No</th><th>Area Inspeksi</th><th style="width:90px">Serah Terima</th><th>Keterangan</th>
                <?php if ($returned): ?><th style="width:90px">Pengembalian</th><th>Keterangan</th><?php endif; ?></tr>
            </thead>
            <tbody>
            <?php foreach ($handoverChecks as $no => $c): $rc = $returnChecks[$no] ?? null; ?>
                <tr>
                    <td data-label="No" class="text-center text-muted"><?= (int) $no ?></td>
                    <td data-label="Area Inspeksi"><?= e($c['item_name']) ?></td>
                    <td data-label="Serah Terima" class="text-center"><?= $condBadge($c) ?></td>
                    <td data-label="Keterangan"><?= e($c['notes'] ?? '') ?></td>
                    <?php if ($returned): ?><td data-label="Pengembalian" class="text-center"><?= $condBadge($rc) ?></td><td data-label="Keterangan"><?= e($rc['notes'] ?? '') ?></td><?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="row g-3 mt-1">
        <div class="col-md-6"><span class="text-muted small d-block">Keterangan Tambahan (serah terima)</span><?= nl2br(e($loan['handover_notes'] ?: '-')) ?></div>
        <?php if ($returned): ?><div class="col-md-6"><span class="text-muted small d-block">Keterangan Pengembalian</span><?= nl2br(e($loan['return_notes'] ?: '-')) ?></div><?php endif; ?>
    </div>
</div></div>

<div class="row g-3 mb-3">
    <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
        <div class="card-section-title mb-2">Kondisi Saat Serah Terima</div>
        <?php $marksJson = $loan['handover_marks']; require __DIR__ . '/_marks_view.php'; ?>
        <div class="mt-3"><?php $gallery($handoverPhotos); ?></div>
    </div></div></div>
    <?php if ($returned): ?>
    <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
        <div class="card-section-title mb-2">Kondisi Saat Pengembalian</div>
        <?php $marksJson = $loan['return_marks']; require __DIR__ . '/_marks_view.php'; ?>
        <div class="mt-3"><?php $gallery($returnPhotos); ?></div>
    </div></div></div>
    <?php endif; ?>
</div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="card-section-title mb-2">Tanda Tangan</div>
    <div class="row g-3">
        <div class="col-6 col-md-3"><?php $sign($loan['sign_company_file'], 'PT. HEXA MULTI ENERGI (serah terima)' . ($loan['sign_company_name'] ? ' - ' . $loan['sign_company_name'] : '')); ?></div>
        <div class="col-6 col-md-3"><?php $sign($loan['sign_borrower_file'], 'Peminjam (serah terima)'); ?></div>
        <?php if ($returned): ?>
            <div class="col-6 col-md-3"><?php $sign($loan['return_sign_company_file'], 'PT. HEXA MULTI ENERGI (pengembalian)' . ($loan['return_sign_company_name'] ? ' - ' . $loan['return_sign_company_name'] : '')); ?></div>
            <div class="col-6 col-md-3"><?php $sign($loan['return_sign_borrower_file'], 'Peminjam (pengembalian)'); ?></div>
        <?php endif; ?>
    </div>
</div></div>
