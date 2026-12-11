<?php
/** Aktivitas Kendaraan (satu halaman). Variabel: $rows, $filters, $pagination, $baseQuery, $vehicles */
$canCreate = can('kendaraan_aktivitas', 'create');
$canEdit = can('kendaraan_aktivitas', 'edit');
$canDelete = can('kendaraan_aktivitas', 'delete');
$hasFilter = (bool) array_filter($filters);
$catUrl = static function (string $cat) use ($filters): string {
    $p = array_filter(['category' => $cat, 'vehicle_id' => $filters['vehicle_id'], 'q' => $filters['q'], 'date_from' => $filters['date_from'], 'date_to' => $filters['date_to']]);
    return route('kendaraan_aktivitas', 'index', $p);
};
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Aktivitas Kendaraan</h4>
        <small class="text-muted">Servis, perpanjangan surat/pajak, dan serah terima surat dalam satu daftar. Kategori dipilih di dalam form Tambah Aktivitas.</small>
    </div>
    <?php if ($canCreate): ?>
        <a href="<?= route('kendaraan_aktivitas', 'create', array_filter(['category' => $filters['category'], 'vehicle_id' => $filters['vehicle_id']])) ?>" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Tambah Aktivitas</a>
    <?php endif; ?>
</div>

<!-- Filter kategori: hanya menyaring daftar (bukan halaman/submenu lain) -->
<ul class="nav nav-pills mb-3 kdr-cat-filter">
    <li class="nav-item"><a class="nav-link <?= $filters['category'] === '' ? 'active' : '' ?>" href="<?= e($catUrl('')) ?>">Semua Aktivitas</a></li>
    <?php foreach (VehicleActivity::CATEGORIES as $k => $l): ?>
        <li class="nav-item"><a class="nav-link <?= $filters['category'] === $k ? 'active' : '' ?>" href="<?= e($catUrl($k)) ?>"><i class="bi <?= e(VehicleActivity::CATEGORY_ICONS[$k]) ?>"></i> <?= e($l) ?></a></li>
    <?php endforeach; ?>
</ul>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="GET" action="<?= route('kendaraan_aktivitas') ?>" class="row g-2 align-items-end">
            <input type="hidden" name="category" value="<?= e($filters['category']) ?>">
            <div class="col-12 col-md-3">
                <label class="form-label small text-muted mb-1">Kendaraan</label>
                <select name="vehicle_id" class="form-select form-select-sm">
                    <option value="">Semua kendaraan</option>
                    <?php foreach ($vehicles as $v): ?><option value="<?= (int) $v['id'] ?>" <?= (int) $filters['vehicle_id'] === (int) $v['id'] ? 'selected' : '' ?>><?= e(Vehicle::optionLabel($v)) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2"><label class="form-label small text-muted mb-1">Dari</label><input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>"></div>
            <div class="col-6 col-md-2"><label class="form-label small text-muted mb-1">Sampai</label><input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>"></div>
            <div class="col-12 col-md-5 d-flex gap-2">
                <input type="text" name="q" class="form-control form-control-sm" placeholder="cari nopol / deskripsi / bengkel / dokumen" value="<?= e($filters['q']) ?>">
                <button type="submit" class="btn btn-sm btn-outline-primary" title="Filter"><i class="bi bi-search"></i></button>
                <a href="<?= route('kendaraan_aktivitas', 'index', array_filter(['category' => $filters['category']])) ?>" class="btn btn-sm btn-outline-secondary" title="Reset"><i class="bi bi-x-circle"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-wide">
                <thead class="table-light"><tr>
                    <th style="width:50px">No</th><th>No. Aktivitas</th><th>Tanggal</th><th>Kategori</th><th>Kendaraan</th><th>No. Polisi</th><th>Deskripsi</th><th>Status</th><th>Dibuat Oleh</th><th class="text-center no-print">Aksi</th>
                </tr></thead>
                <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="10" class="p-0"><div class="empty-state"><i class="bi bi-activity empty-icon"></i><div class="empty-title"><?= $hasFilter ? 'Tidak ada aktivitas yang sesuai.' : 'Belum ada aktivitas kendaraan.' ?></div>
                        <?php if ($canCreate): ?><a href="<?= route('kendaraan_aktivitas', 'create') ?>" class="btn btn-sm btn-primary"><i class="bi bi-plus-circle"></i> Tambah Aktivitas</a><?php endif; ?></div></td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $n => $r): $id = (int) $r['id']; ?>
                    <tr>
                        <td data-label="No" class="text-muted"><?= (int) $pagination['offset'] + $n + 1 ?></td>
                        <td data-label="No. Aktivitas"><a href="<?= route('kendaraan_aktivitas', 'detail', ['id' => $id]) ?>" class="text-decoration-none fw-semibold"><?= e(VehicleActivity::code($r)) ?></a></td>
                        <td data-label="Tanggal"><?= e(formatTanggal($r['act_date'])) ?></td>
                        <td data-label="Kategori"><span class="badge bg-<?= e(VehicleActivity::CATEGORY_BADGES[$r['category']]) ?>"><?= e(VehicleActivity::categoryLabel($r['category'])) ?></span></td>
                        <td data-label="Kendaraan"><?= e(Vehicle::modelLabel($r) ?: $r['vehicle_type']) ?></td>
                        <td data-label="No. Polisi"><span class="fw-semibold"><?= e($r['plate_number']) ?></span></td>
                        <td data-label="Deskripsi"><?= e(mb_strimwidth(VehicleActivity::describe($r), 0, 90, '...')) ?></td>
                        <td data-label="Status"><span class="badge bg-<?= e(VehicleActivity::statusBadge($r['category'], $r['act_status'])) ?>"><?= e(VehicleActivity::statusLabel($r['category'], $r['act_status'])) ?></span></td>
                        <td data-label="Dibuat Oleh"><?= e($r['creator_name'] ?: '-') ?></td>
                        <td class="text-center no-print" data-label="Aksi">
                            <a href="<?= route('kendaraan_aktivitas', 'detail', ['id' => $id]) ?>" class="btn btn-sm btn-outline-secondary" title="Detail"><i class="bi bi-eye"></i></a>
                            <?php if ($canEdit): ?><a href="<?= route('kendaraan_aktivitas', 'edit', ['id' => $id]) ?>" class="btn btn-sm btn-outline-primary" title="Ubah"><i class="bi bi-pencil"></i></a><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require ROOT_PATH . '/app/views/partials/pagination.php'; ?>
