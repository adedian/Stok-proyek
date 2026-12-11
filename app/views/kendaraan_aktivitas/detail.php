<?php
/**
 * Detail Aktivitas -- isi menyesuaikan kategori. Variabel: $a, $vehicle, serta (servis) $s,$items,$photos |
 * (perpanjangan) $r | (serah terima) $h,$files
 */
$id = (int) $a['id'];
$cat = $a['category'];
$canEdit = can('kendaraan_aktivitas', 'edit');
$canDelete = can('kendaraan_aktivitas', 'delete') && $cat !== VehicleActivity::PERPANJANGAN;
$file = function (?string $path, string $label) {
    if (!$path) { return '<span class="text-muted">-</span>'; }
    $isPdf = str_ends_with($path, '.pdf');
    return '<a href="' . e(fileUrl($path)) . '" target="_blank" class="text-decoration-none">' . ($isPdf ? '<i class="bi bi-file-earmark-pdf"></i> Buka PDF' : '<img src="' . e(fileUrl($path)) . '" alt="' . e($label) . '" style="max-height:140px;border-radius:8px;border:1px solid #dee2e6">') . '</a>';
};
$fld = fn(string $label, string $html, string $col = 'col-6 col-md-3') => '<div class="' . $col . '"><span class="text-muted small d-block">' . e($label) . '</span>' . $html . '</div>';
?>
<link rel="stylesheet" href="<?= assetUrl('/assets/css/kendaraan.css') ?>">
<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0"><?= e(VehicleActivity::code($a)) ?> &middot; <?= e(VehicleActivity::categoryLabel($cat)) ?>
            <span class="badge bg-<?= e(VehicleActivity::statusBadge($cat, $a['act_status'])) ?> fs-6 align-middle"><?= e(VehicleActivity::statusLabel($cat, $a['act_status'])) ?></span></h4>
        <small class="text-muted"><?= e(formatTanggal($a['act_date'])) ?> &middot; <?= e($a['plate_number']) ?> &middot; <?= e(VehicleActivity::describe($a)) ?></small>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if ($cat === VehicleActivity::SERVIS && $a['act_status'] === VehicleService::PROSES && $canEdit): ?>
            <form method="POST" action="<?= route('kendaraan_aktivitas', 'finish', ['id' => $id]) ?>" class="d-inline kdr-confirm" data-message="Tandai servis ini selesai? Kendaraan kembali Tersedia bila tidak ada aktivitas lain.">
                <?= csrfField() ?><input type="hidden" name="finished_date" value="<?= e(date('Y-m-d')) ?>">
                <button type="submit" class="btn btn-success"><i class="bi bi-check2-circle"></i> Tandai Selesai</button>
            </form>
        <?php endif; ?>
        <?php if ($canEdit): ?><a href="<?= route('kendaraan_aktivitas', 'edit', ['id' => $id]) ?>" class="btn btn-outline-primary"><i class="bi bi-pencil"></i> Ubah</a><?php endif; ?>
        <?php if ($canDelete): ?>
            <form method="POST" action="<?= route('kendaraan_aktivitas', 'delete', ['id' => $id]) ?>" class="d-inline kdr-confirm" data-message="Hapus aktivitas ini dari daftar? Data tetap tersimpan sebagai arsip di database.">
                <?= csrfField() ?><button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i> Hapus</button>
            </form>
        <?php endif; ?>
        <?php if (can('kendaraan', 'view')): ?><a href="<?= route('kendaraan', 'detail', ['id' => (int) $a['vehicle_id']]) ?>" class="btn btn-outline-secondary">Kendaraan</a><?php endif; ?>
        <a href="<?= route('kendaraan_aktivitas') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
    </div>
</div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="card-section-title mb-2">Kendaraan</div>
    <div class="row g-2">
        <?= $fld('No. Polisi', e($a['plate_number'])) ?>
        <?= $fld('Kendaraan', e(Vehicle::modelLabel($a) ?: $a['vehicle_type'])) ?>
        <?= $fld('Dibuat oleh', e($a['creator_name'] ?: '-')) ?>
        <?= $fld('Dibuat pada', e(formatTanggal($a['created_at']))) ?>
    </div>
</div></div>

<?php if ($cat === VehicleActivity::SERVIS):
    $totalItems = array_sum(array_map(fn($i) => (float) $i['cost'], $items));
    $byKind = [];
    foreach ($photos as $ph) { $byKind[$ph['kind']][] = $ph; } ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="card-section-title mb-2">Data Servis</div>
        <div class="row g-2">
            <?= $fld('Tanggal Servis', e(formatTanggal($s['service_date']))) ?>
            <?= $fld('Jenis Servis', e($s['service_type'])) ?>
            <?= $fld('Bengkel', e($s['workshop'] ?: '-')) ?>
            <?= $fld('Kilometer', $s['odometer_km'] !== null ? e(number_format((int) $s['odometer_km'], 0, ',', '.')) . ' km' : '-') ?>
            <?= $fld('Selesai pada', $s['finished_date'] ? e(formatTanggal($s['finished_date'])) : '-') ?>
            <?= $fld('Total Biaya', '<strong>' . e(formatRupiah($s['total_cost'])) . '</strong>', 'col-12 col-md-9') ?>
            <?= $fld('Deskripsi Pekerjaan / Keluhan', nl2br(e($s['description'] ?: '-')), 'col-12') ?>
            <?= $fld('Keterangan', nl2br(e($s['notes'] ?: '-')), 'col-12') ?>
        </div>
    </div></div>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="card-section-title mb-2">Spare Part / Komponen &amp; Biaya</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th style="width:50px">No</th><th>Komponen</th><th class="text-end">Jumlah</th><th class="text-end">Biaya</th></tr></thead>
                <tbody>
                <?php if (!$items): ?><tr><td colspan="4" class="text-muted text-center py-3">Tidak ada komponen dicatat.</td></tr><?php endif; ?>
                <?php foreach ($items as $n => $it): ?>
                    <tr><td data-label="No"><?= $n + 1 ?></td><td data-label="Komponen"><?= e($it['part_name']) ?></td><td data-label="Jumlah" class="text-end"><?= e(rtrim(rtrim(number_format((float) $it['qty'], 2, ',', '.'), '0'), ',')) ?></td><td data-label="Biaya" class="text-end"><?= e(formatRupiah($it['cost'])) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr class="table-light fw-semibold"><td colspan="3" class="text-end">Total</td><td class="text-end"><?= e(formatRupiah($totalItems)) ?></td></tr></tfoot>
            </table>
        </div>
    </div></div>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="card-section-title mb-2">Bukti Foto</div>
        <?php if (!$photos): ?><div class="text-muted small">Belum ada foto.</div><?php endif; ?>
        <?php foreach (KendaraanAktivitasController::KIND_LABELS as $kind => $label): if (empty($byKind[$kind])) { continue; } ?>
            <div class="fw-semibold small mb-1"><?= e($label) ?></div>
            <div class="kdr-gallery mb-3">
                <?php foreach ($byKind[$kind] as $ph): $isPdf = str_ends_with($ph['file_path'], '.pdf'); ?>
                    <div><a href="<?= e(fileUrl($ph['file_path'])) ?>" target="_blank"><?= $isPdf ? '<span class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf"></i> Buka PDF</span>' : '<img src="' . e(fileUrl($ph['file_path'])) . '" alt="' . e($label) . '">' ?></a></div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div></div>

<?php elseif ($cat === VehicleActivity::PERPANJANGAN): ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="card-section-title mb-2">Data Perpanjangan</div>
        <div class="row g-3">
            <?= $fld('Jenis Dokumen', e(VehicleRenewal::docLabel($r))) ?>
            <?= $fld('Tanggal Pengurusan', e(formatTanggal($r['paid_date']))) ?>
            <?= $fld('Masa Berlaku Lama', $r['prev_expiry_date'] ? e(formatTanggal($r['prev_expiry_date'])) : '-') ?>
            <?= $fld('Masa Berlaku Terbaru', '<strong>' . e(formatTanggal($r['new_expiry_date'])) . '</strong>') ?>
            <?= $fld('Nominal', (float) $r['amount'] > 0 ? e(formatRupiah($r['amount'])) : '-') ?>
            <?= $fld('Keterangan', e($r['notes'] ?: '-'), 'col-12 col-md-9') ?>
            <?= $fld('Bukti Pembayaran', $file($r['proof_file'], 'Bukti bayar'), 'col-md-6') ?>
            <?= $fld('Dokumen Terbaru', $file($r['new_doc_file'], 'Dokumen terbaru'), 'col-md-6') ?>
        </div>
    </div></div>

<?php else: ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="card-section-title mb-2">Data Serah Terima Dokumen</div>
        <div class="row g-3">
            <?= $fld('Tanggal Serah Terima', e(formatTanggal($h['handover_date']))) ?>
            <?= $fld('Jenis Dokumen', e($h['doc_type'])) ?>
            <?= $fld('Nama Dokumen', e($h['doc_name'])) ?>
            <?= $fld('Nomor Dokumen', e($h['doc_number'] ?: '-')) ?>
            <?= $fld('Status Dokumen', '<span class="badge bg-' . ($h['doc_form'] === 'asli' ? 'dark' : 'secondary') . '">' . e(VehicleHandover::FORMS[$h['doc_form']] ?? $h['doc_form']) . '</span>') ?>
            <?= $fld('Pihak yang Menyerahkan', e($h['from_party']), 'col-6 col-md-4') ?>
            <?= $fld('Pihak yang Menerima', e($h['to_party']), 'col-6 col-md-4') ?>
            <?= $fld('Tujuan Penyerahan', e($h['purpose']), 'col-12') ?>
            <?= $fld('Keterangan', nl2br(e($h['notes'] ?: '-')), 'col-12') ?>
        </div>
    </div></div>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="card-section-title mb-2">Bukti Dokumen</div>
        <?php if (!$files): ?><div class="text-muted small">Belum ada bukti dokumen.</div><?php endif; ?>
        <div class="kdr-gallery">
            <?php foreach ($files as $f): $isPdf = str_ends_with($f['file_path'], '.pdf'); ?>
                <div><a href="<?= e(fileUrl($f['file_path'])) ?>" target="_blank"><?= $isPdf ? '<span class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf"></i> Buka PDF</span>' : '<img src="' . e(fileUrl($f['file_path'])) . '" alt="Bukti dokumen">' ?></a></div>
            <?php endforeach; ?>
        </div>
    </div></div>
<?php endif; ?>
<script>
document.querySelectorAll('form.kdr-confirm').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.message || 'Lanjutkan?')) { e.preventDefault(); } });
});
</script>
