<?php
/** Data Kendaraan. Variabel: $rows, $filters, $pagination, $baseQuery, $today */
$canCreate = can('kendaraan', 'create');
$canEdit = can('kendaraan', 'edit');
$canLoan = can('kendaraan_pinjam', 'create');
$taxBadge = function (?string $due) use ($today) {
    if (!$due) {
        return '<span class="text-muted">-</span>';
    }
    $d = VehicleTax::daysLeft($due, $today);
    $cls = $d < 0 ? 'danger' : ($d <= VehicleTax::REMIND_DAYS ? 'warning' : 'success');
    $tip = $d < 0 ? 'Terlambat' : ($d <= VehicleTax::REMIND_DAYS ? 'Segera jatuh tempo' : '');
    return e(formatTanggal($due)) . ($tip !== '' ? ' <span class="badge bg-' . $cls . '">' . e($tip) . '</span>' : '');
};
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Data Kendaraan</h4>
        <small class="text-muted">Master kendaraan perusahaan. Status mengikuti kondisi aktual (dipinjam / servis) dan diperbarui otomatis.</small>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if (!empty($pendingCount)): ?><a href="<?= route('kendaraan', 'pending') ?>" class="btn btn-outline-warning"><i class="bi bi-hourglass-split"></i> Menunggu Konfirmasi Impor <span class="badge bg-warning text-dark"><?= (int) $pendingCount ?></span></a><?php endif; ?>
        <?php if ($canCreate): ?>
            <a href="<?= route('kendaraan', 'create') ?>" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Tambah Kendaraan</a>
        <?php endif; ?>
    </div>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="GET" action="<?= route('kendaraan') ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label class="form-label small text-muted mb-1">Cari (nama / nopol / pemilik / lokasi / merek)</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($filters['q']) ?>" placeholder="mis. L 1234 AB atau Grand Max">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <?php foreach (Vehicle::STATUS_LABELS as $k => $l): ?>
                        <option value="<?= e($k) ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Jenis</label>
                <select name="vehicle_type" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <?php foreach (Vehicle::VEHICLE_TYPES as $t): ?>
                        <option value="<?= e($t) ?>" <?= $filters['vehicle_type'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Pajak</label>
                <select name="tax" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <option value="dekat" <?= $filters['tax'] === 'dekat' ? 'selected' : '' ?>>Segera jatuh tempo / terlambat</option>
                </select>
            </div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary w-100" title="Filter"><i class="bi bi-search"></i></button>
                <a href="<?= route('kendaraan') ?>" class="btn btn-sm btn-outline-secondary w-100" title="Reset"><i class="bi bi-x-circle"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-wide">
                <thead class="table-light">
                    <tr>
                        <th style="width:50px">No</th>
                        <th>Nama Kendaraan</th>
                        <th>No. Polisi</th>
                        <th>Pemilik</th>
                        <th>Lokasi</th>
                        <th>Pajak s/d</th>
                        <th>Status</th>
                        <th class="text-center">Dokumen</th>
                        <th class="text-center no-print">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="9" class="p-0">
                            <div class="empty-state">
                                <i class="bi bi-car-front empty-icon"></i>
                                <div class="empty-title"><?= array_filter($filters) ? 'Tidak ada kendaraan yang sesuai dengan pencarian.' : 'Belum ada data kendaraan.' ?></div>
                                <?php if ($canCreate): ?><a href="<?= route('kendaraan', 'create') ?>" class="btn btn-sm btn-primary"><i class="bi bi-plus-circle"></i> Tambah Kendaraan</a><?php endif; ?>
                            </div>
                        </td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $n => $r): $id = (int) $r['id']; ?>
                        <tr>
                            <td data-label="No" class="text-muted"><?= (int) $pagination['offset'] + $n + 1 ?></td>
                            <td data-label="Nama Kendaraan"><a href="<?= route('kendaraan', 'detail', ['id' => $id]) ?>" class="text-decoration-none"><?= e(Vehicle::modelLabel($r) ?: $r['vehicle_type']) ?></a></td>
                            <td data-label="No. Polisi" class="fw-semibold text-nowrap"><?= e($r['plate_number']) ?></td>
                            <td data-label="Pemilik"><?= e(($r['owner_name'] ?? '') !== '' ? $r['owner_name'] : '-') ?></td>
                            <td data-label="Lokasi"><?= e(($r['location'] ?? '') !== '' ? $r['location'] : '-') ?></td>
                            <td data-label="Pajak s/d"><?= $taxBadge($r['tax_due_date']) ?></td>
                            <td data-label="Status"><span class="badge bg-<?= e(Vehicle::statusBadge($r['status'])) ?>"><?= e(Vehicle::statusLabel($r['status'])) ?></span></td>
                            <td data-label="Dokumen" class="text-center"><?= (int) $r['doc_count'] > 0 ? '<span class="badge bg-secondary">' . (int) $r['doc_count'] . '</span>' : '<span class="text-muted">0</span>' ?></td>
                            <td class="text-center no-print" data-label="Aksi">
                                <a href="<?= route('kendaraan', 'detail', ['id' => $id]) ?>" class="btn btn-sm btn-outline-secondary" title="Detail"><i class="bi bi-eye"></i></a>
                                <?php if ($canEdit): ?><a href="<?= route('kendaraan', 'edit', ['id' => $id]) ?>" class="btn btn-sm btn-outline-primary" title="Ubah"><i class="bi bi-pencil"></i></a><?php endif; ?>
                                <?php if ($canLoan && $r['status'] === Vehicle::TERSEDIA): ?><a href="<?= route('kendaraan_pinjam', 'create', ['vehicle_id' => $id]) ?>" class="btn btn-sm btn-outline-warning" title="Pinjam"><i class="bi bi-key"></i></a><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require ROOT_PATH . '/app/views/partials/pagination.php'; ?>
