<?php
/**
 * Laporan Kendaraan: rekap 4 menu (Data Kendaraan, Peminjaman, Servis, Perpanjangan Surat/Pajak).
 * Variabel: $tabs, $filters, $summary, $columns, $rows, $pagination, $baseQuery, $exportParams, $vehicles, $types, $sumTotals
 */
$tab = $filters['tab'];
$canExport = can('kendaraan_laporan', 'export');
$S = $summary;
$tabUrl = static function (string $t) use ($filters): string {
    $p = array_filter($filters, static fn($v) => $v !== '' && $v !== 0 && $v !== null);
    // Filter khusus tab tidak dibawa ke tab lain (status/jenis berbeda artinya per tab).
    unset($p['status'], $p['vehicle_type'], $p['doc_type'], $p['q']);
    $p['tab'] = $t;
    return route('kendaraan_laporan', 'index', $p);
};
$statusOptions = [];
if ($tab === 'kendaraan') { $statusOptions = Vehicle::STATUS_LABELS; }
elseif ($tab === 'peminjaman') { $statusOptions = ['aktif' => 'Sedang Dipinjam', 'dikembalikan' => 'Sudah Dikembalikan']; }
elseif ($tab === 'servis') { $statusOptions = ['proses' => 'Dalam Proses', 'selesai' => 'Selesai']; }
$hasFilter = (bool) array_filter([$filters['vehicle_id'], $filters['date_from'], $filters['date_to'], $filters['q'], $filters['status'], $filters['vehicle_type'], $filters['doc_type']]);
$badgeFor = static function (string $tab, array $r): string {
    if ($tab === 'kendaraan') { return Vehicle::statusBadge($r['_raw_status']); }
    if ($tab === 'peminjaman') { return !empty($r['_late']) ? 'danger' : VehicleLoan::statusBadge($r['_raw_status']); }
    return VehicleService::statusBadge($r['_raw_status']);
};
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Laporan Kendaraan</h4>
        <small class="text-muted">Rekap Data Kendaraan, Peminjaman, Servis, dan Perpanjangan Surat/Pajak. Ringkasan mengikuti filter Kendaraan &amp; Periode.</small>
    </div>
    <div class="d-flex gap-2 no-print">
        <?php if ($canExport): ?>
            <a href="<?= route('kendaraan_laporan', 'exportExcel', $exportParams) ?>" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel"></i> Excel</a>
            <a href="<?= route('kendaraan_laporan', 'exportPdf', $exportParams) ?>" class="btn btn-outline-danger"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/report" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Daftar Laporan</a>
    </div>
</div>

<div class="card border-0 shadow-sm mb-3 no-print">
    <div class="card-body">
        <form method="GET" action="<?= route('kendaraan_laporan') ?>" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="<?= e($tab) ?>">
            <div class="col-12 col-md-3">
                <label class="form-label small text-muted mb-1">Kendaraan</label>
                <select name="vehicle_id" class="form-select form-select-sm">
                    <option value="">Semua kendaraan</option>
                    <?php foreach ($vehicles as $v): ?><option value="<?= (int) $v['id'] ?>" <?= (int) $filters['vehicle_id'] === (int) $v['id'] ? 'selected' : '' ?>><?= e(Vehicle::optionLabel($v)) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2"><label class="form-label small text-muted mb-1">Dari Tanggal</label><input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>"></div>
            <div class="col-6 col-md-2"><label class="form-label small text-muted mb-1">Sampai Tanggal</label><input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>"></div>
            <?php if ($statusOptions): ?>
                <div class="col-6 col-md-2">
                    <label class="form-label small text-muted mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm" data-no-search>
                        <option value="">Semua</option>
                        <?php foreach ($statusOptions as $k => $lbl): ?><option value="<?= e($k) ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <?php if ($tab === 'kendaraan'): ?>
                <div class="col-6 col-md-2">
                    <label class="form-label small text-muted mb-1">Jenis</label>
                    <select name="vehicle_type" class="form-select form-select-sm" data-no-search>
                        <option value="">Semua</option>
                        <?php foreach ($types as $t): ?><option value="<?= e($t) ?>" <?= $filters['vehicle_type'] === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
                    </select>
                </div>
            <?php elseif ($tab === 'pajak'): ?>
                <div class="col-6 col-md-3">
                    <label class="form-label small text-muted mb-1">Jenis Dokumen</label>
                    <select name="doc_type" class="form-select form-select-sm" data-no-search>
                        <option value="">Semua</option>
                        <?php foreach (Vehicle::DOC_TYPES as $k => $lbl): ?><option value="<?= e($k) ?>" <?= $filters['doc_type'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <?php if ($tab !== 'pajak'): ?>
                <div class="col-12 col-md-3"><label class="form-label small text-muted mb-1">Cari</label><input type="text" name="q" class="form-control form-control-sm" placeholder="<?= $tab === 'kendaraan' ? 'nopol / merek / tipe / rangka' : ($tab === 'peminjaman' ? 'peminjam / nopol' : 'jenis / bengkel / pekerjaan') ?>" value="<?= e($filters['q']) ?>"></div>
            <?php endif; ?>
            <div class="col-12 col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search"></i> Tampilkan</button>
                <a href="<?= route('kendaraan_laporan', 'index', ['tab' => $tab]) ?>" class="btn btn-sm btn-outline-secondary" title="Reset"><i class="bi bi-x-circle"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Rekap 4 menu: klik kartu = buka rincinya di bawah -->
<div class="row g-3 mb-3">
    <div class="col-12 col-md-6 col-xl-3">
        <a href="<?= e($tabUrl('kendaraan')) ?>" class="card border-0 shadow-sm h-100 text-decoration-none kdr-sum <?= $tab === 'kendaraan' ? 'kdr-sum-active' : '' ?>">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="small text-muted fw-semibold text-uppercase me-2">Data Kendaraan</div><i class="bi bi-car-front fs-4 text-primary"></i>
                </div>
                <div class="fs-2 fw-bold text-dark lh-1 my-2"><?= (int) $S['kendaraan']['total'] ?> <span class="fs-6 fw-normal text-muted">kendaraan</span></div>
                <div class="small text-muted">
                    <span class="badge bg-success"><?= (int) $S['kendaraan']['byStatus']['tersedia'] ?></span> Tersedia
                    <span class="badge bg-warning text-dark ms-1"><?= (int) $S['kendaraan']['byStatus']['dipinjam'] ?></span> Dipinjam<br>
                    <span class="badge bg-info text-dark mt-1"><?= (int) $S['kendaraan']['byStatus']['servis'] ?></span> Servis
                    <span class="badge bg-secondary ms-1"><?= (int) $S['kendaraan']['byStatus']['tidak_aktif'] ?></span> Tidak aktif
                </div>
                <?php if ($S['kendaraan']['taxNear'] || $S['kendaraan']['taxLate']): ?>
                    <div class="small mt-2 text-danger"><i class="bi bi-exclamation-triangle"></i> Pajak: <?= (int) $S['kendaraan']['taxLate'] ?> terlambat, <?= (int) $S['kendaraan']['taxNear'] ?> segera jatuh tempo</div>
                <?php endif; ?>
            </div>
        </a>
    </div>
    <div class="col-12 col-md-6 col-xl-3">
        <a href="<?= e($tabUrl('peminjaman')) ?>" class="card border-0 shadow-sm h-100 text-decoration-none kdr-sum <?= $tab === 'peminjaman' ? 'kdr-sum-active' : '' ?>">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="small text-muted fw-semibold text-uppercase me-2">Peminjaman Kendaraan</div><i class="bi bi-key fs-4 text-primary"></i>
                </div>
                <div class="fs-2 fw-bold text-dark lh-1 my-2"><?= (int) $S['peminjaman']['total'] ?> <span class="fs-6 fw-normal text-muted">peminjaman</span></div>
                <div class="small text-muted">
                    <span class="badge bg-warning text-dark"><?= (int) $S['peminjaman']['active'] ?></span> Sedang dipinjam
                    <span class="badge bg-success ms-1"><?= (int) $S['peminjaman']['done'] ?></span> Dikembalikan
                </div>
                <?php if ($S['peminjaman']['late']): ?>
                    <div class="small mt-2 text-danger"><i class="bi bi-exclamation-triangle"></i> <?= (int) $S['peminjaman']['late'] ?> lewat jadwal belum kembali</div>
                <?php endif; ?>
            </div>
        </a>
    </div>
    <div class="col-12 col-md-6 col-xl-3">
        <a href="<?= e($tabUrl('servis')) ?>" class="card border-0 shadow-sm h-100 text-decoration-none kdr-sum <?= $tab === 'servis' ? 'kdr-sum-active' : '' ?>">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="small text-muted fw-semibold text-uppercase me-2">Servis Kendaraan</div><i class="bi bi-tools fs-4 text-primary"></i>
                </div>
                <div class="fs-2 fw-bold text-dark lh-1 my-2"><?= (int) $S['servis']['total'] ?> <span class="fs-6 fw-normal text-muted">servis</span></div>
                <div class="small text-muted">
                    <span class="badge bg-info text-dark"><?= (int) $S['servis']['proses'] ?></span> Dalam proses
                    <span class="badge bg-success ms-1"><?= (int) $S['servis']['done'] ?></span> Selesai
                </div>
                <div class="small mt-2 text-dark">Total biaya: <strong><?= e(formatRupiah($S['servis']['cost'])) ?></strong></div>
            </div>
        </a>
    </div>
    <div class="col-12 col-md-6 col-xl-3">
        <a href="<?= e($tabUrl('pajak')) ?>" class="card border-0 shadow-sm h-100 text-decoration-none kdr-sum <?= $tab === 'pajak' ? 'kdr-sum-active' : '' ?>">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="small text-muted fw-semibold text-uppercase me-2">Perpanjangan Surat/Pajak</div><i class="bi bi-file-earmark-check fs-4 text-primary"></i>
                </div>
                <div class="fs-2 fw-bold text-dark lh-1 my-2"><?= (int) $S['pajak']['total'] ?> <span class="fs-6 fw-normal text-muted">perpanjangan</span></div>
                <div class="small text-muted">
                    <?php if ($S['pajak']['byType']): foreach ($S['pajak']['byType'] as $dt => $n): ?>
                        <span class="badge bg-light text-dark border"><?= (int) $n ?></span> <?= e(Vehicle::DOC_TYPES[$dt] ?? $dt) ?><br>
                    <?php endforeach; else: ?>Belum ada perpanjangan.<?php endif; ?>
                </div>
                <div class="small mt-2 text-dark">Total nominal: <strong><?= e(formatRupiah($S['pajak']['amount'])) ?></strong></div>
            </div>
        </a>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white border-0 pt-3">
        <ul class="nav nav-tabs card-header-tabs no-print kdr-tabs">
            <?php foreach ($tabs as $k => $t): ?>
                <li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="<?= e($tabUrl($k)) ?>"><i class="bi <?= e($t['icon']) ?>"></i> <?= e($t['label']) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-wide">
                <thead class="table-light"><tr>
                    <th style="width:50px">No</th>
                    <?php foreach ($columns as $c): ?><th class="<?= ($c['align'] ?? '') === 'end' ? 'text-end' : '' ?>"><?= e($c['label']) ?></th><?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="<?= count($columns) + 1 ?>" class="p-0"><div class="empty-state"><i class="bi <?= e($tabs[$tab]['icon']) ?> empty-icon"></i><div class="empty-title"><?= $hasFilter ? 'Tidak ada data yang sesuai filter.' : 'Belum ada data.' ?></div></div></td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $n => $r): ?>
                    <tr>
                        <td data-label="No" class="text-muted"><?= (int) $pagination['offset'] + $n + 1 ?></td>
                        <?php foreach ($columns as $c): $f = $c['field']; ?>
                            <td data-label="<?= e($c['label']) ?>" class="<?= ($c['align'] ?? '') === 'end' ? 'text-end' : '' ?>">
                                <?php if ($f === 'status'): ?>
                                    <span class="badge bg-<?= e($badgeFor($tab, $r)) ?>"><?= e($r['status']) ?></span>
                                <?php elseif ($f === 'plate_number'): ?>
                                    <span class="fw-semibold"><?= e($r[$f]) ?></span>
                                <?php else: ?>
                                    <?= e(formatReportValue($r[$f] ?? null, $c['format'] ?? 'text', $r)) ?>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if (!empty($rows) && $sumTotals): ?>
                <tfoot><tr class="table-light fw-semibold">
                    <?php
                    $firstSum = null;
                    foreach ($columns as $i => $c) { if (!empty($c['sum'])) { $firstSum = $i; break; } }
                    ?>
                    <td colspan="<?= (int) $firstSum + 1 ?>" class="text-end">Total (seluruh data sesuai filter)</td>
                    <?php foreach (array_slice($columns, (int) $firstSum) as $c): ?>
                        <td class="text-end"><?= !empty($c['sum']) ? e(formatRupiah($sumTotals[$c['field']] ?? 0)) : '' ?></td>
                    <?php endforeach; ?>
                </tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>
<?php require ROOT_PATH . '/app/views/partials/pagination.php'; ?>

<style>
    .kdr-sum { transition: box-shadow .15s, transform .15s; border: 2px solid transparent !important; }
    .kdr-sum:hover { transform: translateY(-1px); box-shadow: 0 .4rem 1rem rgba(0,0,0,.1) !important; }
    .kdr-sum-active { border-color: var(--brand-600, #0a66cc) !important; }
    .kdr-tabs .nav-link { color: #495057; }
    .kdr-tabs .nav-link.active { font-weight: 600; color: var(--brand-700, #0a58ca); }
    @media (max-width: 767.98px) { .kdr-tabs { flex-wrap: nowrap; overflow-x: auto; white-space: nowrap; } }
</style>
