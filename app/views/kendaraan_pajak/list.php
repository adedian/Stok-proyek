<?php
/** Riwayat Perpanjangan + pengingat aktif. Variabel: $rows, $filters, $pagination, $baseQuery, $vehicles, $reminders, $today */
$canCreate = can('kendaraan_pajak', 'create');
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Perpanjangan Surat / Pajak</h4>
        <small class="text-muted">Riwayat perpanjangan pajak, STNK dan dokumen lain. Pengingat pajak muncul otomatis 5 hari sebelum jatuh tempo.</small>
    </div>
    <?php if ($canCreate): ?><a href="<?= route('kendaraan_pajak', 'create') ?>" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Catat Perpanjangan</a><?php endif; ?>
</div>

<?php if ($reminders): ?>
<div class="card border-0 shadow-sm mb-3 border-start border-4 border-warning">
    <div class="card-body">
        <div class="card-section-title mb-2"><i class="bi bi-bell-fill text-warning"></i> Pengingat Pajak Aktif (<?= count($reminders) ?>)</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Kendaraan</th><th>No. Polisi</th><th>Jatuh Tempo</th><th>Sisa Hari</th><th class="text-center">Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($reminders as $n): ?>
                    <tr>
                        <td data-label="Kendaraan"><?= e(Vehicle::modelLabel($n) ?: $n['vehicle_type']) ?></td>
                        <td data-label="No. Polisi" class="fw-semibold"><?= e($n['plate_number']) ?></td>
                        <td data-label="Jatuh Tempo"><?= e(formatTanggal($n['due_date'])) ?></td>
                        <td data-label="Sisa Hari"><span class="badge bg-<?= $n['late'] ? 'danger' : 'warning' ?>"><?= $n['late'] ? 'Terlambat' : 'Segera' ?></span> <?= e(VehicleTax::daysLabel((int) $n['days_left'])) ?></td>
                        <td class="text-center" data-label="Aksi">
                            <?php if ($canCreate): ?><a href="<?= route('kendaraan_pajak', 'create', ['vehicle_id' => (int) $n['vehicle_id']]) ?>" class="btn btn-sm btn-dark">Perpanjang</a><?php endif; ?>
                            <?php if (can('kendaraan', 'view')): ?><a href="<?= route('kendaraan', 'detail', ['id' => (int) $n['vehicle_id']]) ?>" class="btn btn-sm btn-outline-secondary">Detail</a><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="GET" action="<?= route('kendaraan_pajak') ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small text-muted mb-1">Kendaraan</label>
                <select name="vehicle_id" class="form-select form-select-sm">
                    <option value="">Semua kendaraan</option>
                    <?php foreach ($vehicles as $v): ?><option value="<?= (int) $v['id'] ?>" <?= (int) $filters['vehicle_id'] === (int) $v['id'] ? 'selected' : '' ?>><?= e(Vehicle::optionLabel($v)) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small text-muted mb-1">Jenis Dokumen</label>
                <select name="doc_type" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <?php foreach (Vehicle::DOC_TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $filters['doc_type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2"><label class="form-label small text-muted mb-1">Bayar dari</label><input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>"></div>
            <div class="col-6 col-md-2"><label class="form-label small text-muted mb-1">Sampai</label><input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>"></div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary w-100" title="Filter"><i class="bi bi-search"></i></button>
                <a href="<?= route('kendaraan_pajak') ?>" class="btn btn-sm btn-outline-secondary w-100" title="Reset"><i class="bi bi-x-circle"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-wide">
                <thead class="table-light"><tr><th style="width:50px">No</th><th>Tgl Bayar</th><th>No. Polisi</th><th>Dokumen</th><th>Berakhir Sebelumnya</th><th>Berakhir Terbaru</th><th class="text-end">Nominal</th><th class="text-center no-print">Aksi</th></tr></thead>
                <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="8" class="p-0"><div class="empty-state"><i class="bi bi-file-earmark-check empty-icon"></i><div class="empty-title"><?= array_filter($filters) ? 'Tidak ada data yang sesuai.' : 'Belum ada riwayat perpanjangan.' ?></div></div></td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $n => $r): $id = (int) $r['id']; ?>
                    <tr>
                        <td data-label="No" class="text-muted"><?= (int) $pagination['offset'] + $n + 1 ?></td>
                        <td data-label="Tgl Bayar"><a href="<?= route('kendaraan_pajak', 'detail', ['id' => $id]) ?>" class="text-decoration-none fw-semibold"><?= e(formatTanggal($r['paid_date'])) ?></a></td>
                        <td data-label="No. Polisi"><span class="fw-semibold"><?= e($r['plate_number']) ?></span><div class="small text-muted"><?= e(Vehicle::modelLabel($r) ?: $r['vehicle_type']) ?></div></td>
                        <td data-label="Dokumen"><?= e(VehicleRenewal::docLabel($r)) ?></td>
                        <td data-label="Berakhir Sebelumnya"><?= $r['prev_expiry_date'] ? e(formatTanggal($r['prev_expiry_date'])) : '-' ?></td>
                        <td data-label="Berakhir Terbaru"><?= e(formatTanggal($r['new_expiry_date'])) ?></td>
                        <td data-label="Nominal" class="text-end"><?= (float) $r['amount'] > 0 ? e(formatRupiah($r['amount'])) : '-' ?></td>
                        <td class="text-center no-print" data-label="Aksi"><a href="<?= route('kendaraan_pajak', 'detail', ['id' => $id]) ?>" class="btn btn-sm btn-outline-secondary" title="Detail"><i class="bi bi-eye"></i></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require ROOT_PATH . '/app/views/partials/pagination.php'; ?>
