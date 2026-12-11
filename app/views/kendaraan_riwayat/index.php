<?php
/** Riwayat Aktivitas gabungan. Variabel: $activity, $filters, $pagination, $baseQuery, $vehicles */
?>
<div class="mb-3">
    <h4 class="mb-0">Riwayat Aktivitas Kendaraan</h4>
    <small class="text-muted">Gabungan peminjaman, pengembalian, servis, perpanjangan pajak dan perpanjangan surat. Riwayat tetap tersimpan walau kendaraan dinonaktifkan.</small>
</div>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="GET" action="<?= route('kendaraan_riwayat') ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small text-muted mb-1">Kendaraan</label>
                <select name="vehicle_id" class="form-select form-select-sm">
                    <option value="">Semua kendaraan</option>
                    <?php foreach ($vehicles as $v): ?><option value="<?= (int) $v['id'] ?>" <?= (int) $filters['vehicle_id'] === (int) $v['id'] ? 'selected' : '' ?>><?= e(Vehicle::optionLabel($v)) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small text-muted mb-1">Jenis Aktivitas</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <?php foreach (Vehicle::ACTIVITY_TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $filters['type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2"><label class="form-label small text-muted mb-1">Dari</label><input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>"></div>
            <div class="col-6 col-md-2"><label class="form-label small text-muted mb-1">Sampai</label><input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>"></div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary w-100" title="Filter"><i class="bi bi-search"></i></button>
                <a href="<?= route('kendaraan_riwayat') ?>" class="btn btn-sm btn-outline-secondary w-100" title="Reset"><i class="bi bi-x-circle"></i></a>
            </div>
        </form>
    </div>
</div>
<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <?php $showVehicle = true; $offset = (int) $pagination['offset']; require ROOT_PATH . '/app/views/kendaraan/_activity_table.php'; ?>
    </div>
</div>
<?php require ROOT_PATH . '/app/views/partials/pagination.php'; ?>
