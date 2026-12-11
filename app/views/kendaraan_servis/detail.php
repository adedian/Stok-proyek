<?php
/** Detail Servis. Variabel: $s, $items, $photos */
$id = (int) $s['id'];
$totalItems = array_sum(array_map(fn($i) => (float) $i['cost'], $items));
$byKind = [];
foreach ($photos as $ph) { $byKind[$ph['kind']][] = $ph; }
?>
<link rel="stylesheet" href="<?= assetUrl('/assets/css/kendaraan.css') ?>">
<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Servis <?= e($s['plate_number']) ?> <span class="badge bg-<?= e(VehicleService::statusBadge($s['status'])) ?> fs-6 align-middle"><?= e(VehicleService::statusLabel($s['status'])) ?></span></h4>
        <small class="text-muted"><?= e(formatTanggal($s['service_date'])) ?> &middot; <?= e($s['service_type']) ?><?= $s['workshop'] ? ' &middot; ' . e($s['workshop']) : '' ?></small>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if ($s['status'] === VehicleService::PROSES && can('kendaraan_servis', 'edit')): ?>
            <form method="POST" action="<?= route('kendaraan_servis', 'finish', ['id' => $id]) ?>" class="d-inline kdr-confirm" data-message="Tandai servis ini selesai? Kendaraan kembali Tersedia bila tidak ada aktivitas lain.">
                <?= csrfField() ?><input type="hidden" name="finished_date" value="<?= e(date('Y-m-d')) ?>">
                <button type="submit" class="btn btn-success"><i class="bi bi-check2-circle"></i> Tandai Selesai</button>
            </form>
        <?php endif; ?>
        <?php if (can('kendaraan_servis', 'edit')): ?><a href="<?= route('kendaraan_servis', 'edit', ['id' => $id]) ?>" class="btn btn-outline-primary"><i class="bi bi-pencil"></i> Ubah</a><?php endif; ?>
        <?php if (can('kendaraan_servis', 'delete')): ?>
            <form method="POST" action="<?= route('kendaraan_servis', 'delete', ['id' => $id]) ?>" class="d-inline kdr-confirm" data-message="Hapus servis ini dari daftar? Data tetap tersimpan sebagai arsip di database.">
                <?= csrfField() ?><button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i> Hapus</button>
            </form>
        <?php endif; ?>
        <?php if (can('kendaraan', 'view')): ?><a href="<?= route('kendaraan', 'detail', ['id' => (int) $s['vehicle_id']]) ?>" class="btn btn-outline-secondary">Kendaraan</a><?php endif; ?>
        <a href="<?= route('kendaraan_servis') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
    </div>
</div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="card-section-title mb-2">Data Servis</div>
    <div class="row g-2">
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Kendaraan</span><?= e($s['plate_number']) ?><div class="small text-muted"><?= e(Vehicle::modelLabel($s) ?: $s['vehicle_type']) ?></div></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Tanggal Servis</span><?= e(formatTanggal($s['service_date'])) ?></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Jenis Servis</span><?= e($s['service_type']) ?></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Bengkel</span><?= e($s['workshop'] ?: '-') ?></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Kilometer</span><?= $s['odometer_km'] !== null ? e(number_format((int) $s['odometer_km'], 0, ',', '.')) . ' km' : '-' ?></div>
        <div class="col-6 col-md-3"><span class="text-muted small d-block">Selesai pada</span><?= $s['finished_date'] ? e(formatTanggal($s['finished_date'])) : '-' ?></div>
        <div class="col-12 col-md-6"><span class="text-muted small d-block">Total Biaya</span><strong><?= e(formatRupiah($s['total_cost'])) ?></strong></div>
        <div class="col-12"><span class="text-muted small d-block">Deskripsi Pekerjaan / Keluhan</span><?= nl2br(e($s['description'] ?: '-')) ?></div>
        <div class="col-12"><span class="text-muted small d-block">Catatan</span><?= nl2br(e($s['notes'] ?: '-')) ?></div>
    </div>
</div></div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="card-section-title mb-2">Komponen / Spare Part</div>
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
    <?php foreach (KendaraanServisController::KIND_LABELS as $kind => $label): if (empty($byKind[$kind])) { continue; } ?>
        <div class="fw-semibold small mb-1"><?= e($label) ?></div>
        <div class="kdr-gallery mb-3">
            <?php foreach ($byKind[$kind] as $ph): $isPdf = str_ends_with($ph['file_path'], '.pdf'); ?>
                <div><a href="<?= e(fileUrl($ph['file_path'])) ?>" target="_blank"><?= $isPdf ? '<span class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf"></i> Buka PDF</span>' : '<img src="' . e(fileUrl($ph['file_path'])) . '" alt="' . e($label) . '">' ?></a></div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</div></div>
<script>
document.querySelectorAll('form.kdr-confirm').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.message || 'Lanjutkan?')) { e.preventDefault(); } });
});
</script>
