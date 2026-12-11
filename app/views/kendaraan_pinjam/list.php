<?php
/** Daftar Peminjaman. Variabel: $rows, $filters, $pagination, $baseQuery, $vehicles, $today */
$canCreate = can('kendaraan_pinjam', 'create');
$canReturn = can('kendaraan_pinjam', 'return');
$canPrint = can('kendaraan_pinjam', 'print');
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Peminjaman Kendaraan</h4>
        <small class="text-muted">Satu kendaraan hanya boleh memiliki satu peminjaman aktif. Checklist serah terima &amp; pengembalian tersimpan sebagai histori.</small>
    </div>
    <?php if ($canCreate): ?><a href="<?= route('kendaraan_pinjam', 'create') ?>" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Peminjaman Baru</a><?php endif; ?>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="GET" action="<?= route('kendaraan_pinjam') ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-3"><label class="form-label small text-muted mb-1">Cari (peminjam / nopol)</label><input type="text" name="q" class="form-control form-control-sm" value="<?= e($filters['q']) ?>"></div>
            <div class="col-6 col-md-3">
                <label class="form-label small text-muted mb-1">Kendaraan</label>
                <select name="vehicle_id" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <?php foreach ($vehicles as $v): ?><option value="<?= (int) $v['id'] ?>" <?= (int) $filters['vehicle_id'] === (int) $v['id'] ? 'selected' : '' ?>><?= e(Vehicle::optionLabel($v)) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <option value="aktif" <?= $filters['status'] === 'aktif' ? 'selected' : '' ?>>Sedang Dipinjam</option>
                    <option value="dikembalikan" <?= $filters['status'] === 'dikembalikan' ? 'selected' : '' ?>>Sudah Dikembalikan</option>
                </select>
            </div>
            <div class="col-6 col-md-2"><label class="form-label small text-muted mb-1">Dari</label><input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>"></div>
            <div class="col-6 col-md-2"><label class="form-label small text-muted mb-1">Sampai</label><input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>"></div>
            <div class="col-12 d-flex gap-2 justify-content-end">
                <button type="submit" class="btn btn-sm btn-outline-primary" title="Filter"><i class="bi bi-search"></i> Cari</button>
                <a href="<?= route('kendaraan_pinjam') ?>" class="btn btn-sm btn-outline-secondary" title="Reset"><i class="bi bi-x-circle"></i> Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-wide">
                <thead class="table-light"><tr>
                    <th style="width:50px">No</th><th>Kode</th><th>Kendaraan</th><th>Peminjam</th><th>Periode Pakai</th><th>Dikembalikan</th><th>Status</th><th class="text-center no-print">Aksi</th>
                </tr></thead>
                <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="8" class="p-0"><div class="empty-state"><i class="bi bi-key empty-icon"></i><div class="empty-title"><?= array_filter($filters) ? 'Tidak ada peminjaman yang sesuai.' : 'Belum ada peminjaman kendaraan.' ?></div></div></td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $n => $r): $id = (int) $r['id']; $late = $r['status'] === 'aktif' && $r['end_date'] < $today; ?>
                    <tr>
                        <td data-label="No" class="text-muted"><?= (int) $pagination['offset'] + $n + 1 ?></td>
                        <td data-label="Kode"><a href="<?= route('kendaraan_pinjam', 'detail', ['id' => $id]) ?>" class="fw-semibold text-decoration-none"><?= e(VehicleLoan::code($r)) ?></a></td>
                        <td data-label="Kendaraan"><span class="fw-semibold"><?= e($r['plate_number']) ?></span><div class="small text-muted"><?= e(Vehicle::modelLabel($r) ?: $r['vehicle_type']) ?></div></td>
                        <td data-label="Peminjam"><?= e($r['borrower_name']) ?></td>
                        <td data-label="Periode Pakai"><?= e(formatTanggalRentang($r['start_date'], $r['end_date'])) ?><div class="small text-muted"><?= e($r['usage_period'] ?? '') ?></div></td>
                        <td data-label="Dikembalikan"><?= $r['returned_date'] ? e(formatTanggal($r['returned_date'])) : '<span class="text-muted">-</span>' ?></td>
                        <td data-label="Status"><span class="badge bg-<?= e(VehicleLoan::statusBadge($r['status'])) ?>"><?= e(VehicleLoan::statusLabel($r['status'])) ?></span><?= $late ? ' <span class="badge bg-danger">Lewat tenggat</span>' : '' ?></td>
                        <td class="text-center no-print" data-label="Aksi">
                            <a href="<?= route('kendaraan_pinjam', 'detail', ['id' => $id]) ?>" class="btn btn-sm btn-outline-secondary" title="Detail"><i class="bi bi-eye"></i></a>
                            <?php if ($canReturn && $r['status'] === 'aktif'): ?><a href="<?= route('kendaraan_pinjam', 'kembali', ['id' => $id]) ?>" class="btn btn-sm btn-outline-success" title="Catat Pengembalian"><i class="bi bi-box-arrow-in-left"></i></a><?php endif; ?>
                            <?php if ($canPrint): ?><a href="<?= route('kendaraan_pinjam', 'print', ['id' => $id]) ?>" target="_blank" class="btn btn-sm btn-outline-dark" title="Cetak Checklist"><i class="bi bi-printer"></i></a><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require ROOT_PATH . '/app/views/partials/pagination.php'; ?>
