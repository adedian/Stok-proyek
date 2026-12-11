<?php
/** Riwayat Servis. Variabel: $rows, $totalCost, $filters, $pagination, $baseQuery, $vehicles */
$canCreate = can('kendaraan_servis', 'create');
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Servis Kendaraan</h4>
        <small class="text-muted">Riwayat servis per kendaraan: tanggal, jenis, bengkel, biaya dan foto bukti.</small>
    </div>
    <?php if ($canCreate): ?><a href="<?= route('kendaraan_servis', 'create') ?>" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Catat Servis</a><?php endif; ?>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="GET" action="<?= route('kendaraan_servis') ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small text-muted mb-1">Kendaraan</label>
                <select name="vehicle_id" class="form-select form-select-sm">
                    <option value="">Semua kendaraan</option>
                    <?php foreach ($vehicles as $v): ?><option value="<?= (int) $v['id'] ?>" <?= (int) $filters['vehicle_id'] === (int) $v['id'] ? 'selected' : '' ?>><?= e(Vehicle::optionLabel($v)) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <option value="proses" <?= $filters['status'] === 'proses' ? 'selected' : '' ?>>Dalam Proses</option>
                    <option value="selesai" <?= $filters['status'] === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                </select>
            </div>
            <div class="col-6 col-md-2"><label class="form-label small text-muted mb-1">Dari</label><input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>"></div>
            <div class="col-6 col-md-2"><label class="form-label small text-muted mb-1">Sampai</label><input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>"></div>
            <div class="col-6 col-md-3 d-flex gap-2">
                <input type="text" name="q" class="form-control form-control-sm" placeholder="jenis / bengkel / pekerjaan" value="<?= e($filters['q']) ?>">
                <button type="submit" class="btn btn-sm btn-outline-primary" title="Filter"><i class="bi bi-search"></i></button>
                <a href="<?= route('kendaraan_servis') ?>" class="btn btn-sm btn-outline-secondary" title="Reset"><i class="bi bi-x-circle"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-wide">
                <thead class="table-light"><tr>
                    <th style="width:50px">No</th><th>Tanggal</th><th>No. Polisi</th><th>Jenis Servis</th><th>Bengkel</th><th>Deskripsi</th><th class="text-end">Total Biaya</th><th class="text-center">Foto</th><th>Status</th><th class="text-center no-print">Aksi</th>
                </tr></thead>
                <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="10" class="p-0"><div class="empty-state"><i class="bi bi-tools empty-icon"></i><div class="empty-title"><?= array_filter($filters) ? 'Tidak ada servis yang sesuai.' : 'Belum ada riwayat servis.' ?></div></div></td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $n => $r): $id = (int) $r['id']; ?>
                    <tr>
                        <td data-label="No" class="text-muted"><?= (int) $pagination['offset'] + $n + 1 ?></td>
                        <td data-label="Tanggal"><a href="<?= route('kendaraan_servis', 'detail', ['id' => $id]) ?>" class="text-decoration-none fw-semibold"><?= e(formatTanggal($r['service_date'])) ?></a></td>
                        <td data-label="No. Polisi"><span class="fw-semibold"><?= e($r['plate_number']) ?></span><div class="small text-muted"><?= e(Vehicle::modelLabel($r) ?: $r['vehicle_type']) ?></div></td>
                        <td data-label="Jenis Servis"><?= e($r['service_type']) ?></td>
                        <td data-label="Bengkel"><?= e($r['workshop'] ?: '-') ?></td>
                        <td data-label="Deskripsi"><?= e(mb_strimwidth((string) $r['description'], 0, 70, '...')) ?></td>
                        <td data-label="Total Biaya" class="text-end"><?= e(formatRupiah($r['total_cost'])) ?></td>
                        <td data-label="Foto" class="text-center"><?= (int) $r['photo_count'] > 0 ? '<i class="bi bi-image"></i> ' . (int) $r['photo_count'] : '<span class="text-muted">-</span>' ?></td>
                        <td data-label="Status"><span class="badge bg-<?= e(VehicleService::statusBadge($r['status'])) ?>"><?= e(VehicleService::statusLabel($r['status'])) ?></span></td>
                        <td class="text-center no-print" data-label="Aksi">
                            <a href="<?= route('kendaraan_servis', 'detail', ['id' => $id]) ?>" class="btn btn-sm btn-outline-secondary" title="Detail"><i class="bi bi-eye"></i></a>
                            <?php if (can('kendaraan_servis', 'edit')): ?><a href="<?= route('kendaraan_servis', 'edit', ['id' => $id]) ?>" class="btn btn-sm btn-outline-primary" title="Ubah"><i class="bi bi-pencil"></i></a><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                <tfoot><tr class="table-light fw-semibold"><td colspan="6" class="text-end">Total biaya (sesuai filter)</td><td class="text-end"><?= e(formatRupiah($totalCost)) ?></td><td colspan="3"></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>
<?php require ROOT_PATH . '/app/views/partials/pagination.php'; ?>
