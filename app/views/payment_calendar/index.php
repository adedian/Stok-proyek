<?php
/**
 * Kalender Pembayaran Project -- tabel Project x Januari..Desember (hanya PERSENTASE, tanpa nominal di sel).
 * Variabel: $tahun (0 = semua tahun), $years, $allYears, $projectId, $calendarProjects, $entries, $sums, $available
 */
$canCreate = can('payment_calendar', 'create');
$totalCols = count($years) * 12;
?>
<style>
    .pcal-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .pcal-table { border-collapse: separate; border-spacing: 0; width: 100%; margin: 0; }
    .pcal-table th, .pcal-table td { border: 1px solid var(--bs-border-color, #dee2e6); border-width: 0 1px 1px 0; padding: .4rem .35rem; text-align: center; white-space: nowrap; font-size: .85rem; }
    .pcal-table thead th { background: #f1f4f9; font-weight: 600; }
    .pcal-table thead tr:first-child th { border-top-width: 1px; }
    .pcal-table th:first-child, .pcal-table td:first-child { border-left-width: 1px; }
    .pcal-table .pcal-name { position: sticky; left: 0; z-index: 2; background: #fff; text-align: left; min-width: 170px; max-width: 240px; white-space: normal; padding-left: .6rem; box-shadow: 2px 0 0 rgba(0,0,0,.05); }
    .pcal-table thead .pcal-name { background: #f1f4f9; z-index: 3; }
    .pcal-table .pcal-m { min-width: 52px; }
    .pcal-table .pcal-year { background: #e4eaf4 !important; font-size: .95rem; }
    .pcal-table td.pcal-has { background: #e8f3ff; color: #0b4f9c; font-weight: 600; }
    .pcal-table td.pcal-empty { color: #b8bec8; }
    .pcal-table td.pcal-total { min-width: 72px; font-weight: 700; background: #f8fafc; }
    .pcal-table td.pcal-over { background: #fde8e8; color: #b42318; }
    .pcal-table tbody tr:hover td:not(.pcal-has):not(.pcal-over) { background: #fafbfd; }
    .pcal-table tbody tr:hover .pcal-name { background: #fafbfd; }
    .pcal-yr-edge { border-left: 2px solid #9aa7bd !important; }
    @media (max-width: 575.98px) { .pcal-table .pcal-name { min-width: 120px; max-width: 140px; font-size: .8rem; } .pcal-table th, .pcal-table td { font-size: .78rem; } }
</style>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Kalender Pembayaran Project</h4>
        <small class="text-muted">Persentase pembayaran tiap project per bulan, dihitung otomatis dari transaksi pembayaran terhadap nominal kontrak.</small>
    </div>
    <?php if ($canCreate): ?>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#pcalAddModal"><i class="bi bi-plus-circle"></i> Tambah Project</button>
    <?php endif; ?>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="GET" action="<?= BASE_URL ?>/payment_calendar" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small text-muted mb-1">Tahun</label>
                <select name="tahun" class="form-select form-select-sm" data-no-search>
                    <option value="0">Semua tahun (<?= (int) $allYears[0] ?><?= count($allYears) > 1 ? ' - ' . (int) end($allYears) : '' ?>)</option>
                    <?php foreach ($allYears as $y): ?>
                        <option value="<?= (int) $y ?>" <?= (int) $y === $tahun ? 'selected' : '' ?>><?= (int) $y ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label small text-muted mb-1">Project</label>
                <select name="project_id" class="form-select form-select-sm">
                    <option value="0">Semua project</option>
                    <?php foreach ($calendarProjects as $cp): ?>
                        <option value="<?= (int) $cp['project_id'] ?>" <?= (int) $cp['project_id'] === $projectId ? 'selected' : '' ?>>
                            <?= e($cp['project_code'] . ' - ' . $cp['project_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary w-100"><i class="bi bi-funnel"></i> Terapkan</button>
                <a href="<?= BASE_URL ?>/payment_calendar" class="btn btn-sm btn-outline-secondary w-100"><i class="bi bi-x-circle"></i> Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0 p-md-2">
        <div class="pcal-scroll">
            <table class="table-sm pcal-table" data-no-cards>
                <thead>
                    <tr>
                        <th rowspan="2" class="pcal-name align-middle">Nama Project</th>
                        <?php foreach ($years as $i => $y): ?>
                            <th colspan="12" class="pcal-year <?= $i > 0 ? 'pcal-yr-edge' : '' ?>"><?= (int) $y ?></th>
                        <?php endforeach; ?>
                        <th rowspan="2" class="align-middle pcal-yr-edge" title="Total terbayar sepanjang waktu (semua tahun)">Total</th>
                    </tr>
                    <tr>
                        <?php foreach ($years as $i => $y): ?>
                            <?php foreach (PaymentCalendar::MONTH_SHORT as $m => $label): ?>
                                <th class="pcal-m <?= $i > 0 && $m === 1 ? 'pcal-yr-edge' : '' ?>"><?= e($label) ?></th>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$entries): ?>
                        <tr><td colspan="<?= $totalCols + 2 ?>" class="text-center text-muted py-4">
                            <?= $projectId ? 'Project tidak ada di kalender.' : 'Belum ada project di kalender.' ?>
                            <?php if ($canCreate && !$projectId): ?> Klik <strong>Tambah Project</strong> untuk memulai.<?php endif; ?>
                        </td></tr>
                    <?php endif; ?>
                    <?php foreach ($entries as $en): ?>
                        <?php
                        $cid = (int) $en['id'];
                        $totalText = PaymentCalendar::pctText($en['total_paid'], $en['contract_amount']);
                        $isOver = Money::cmp($en['total_paid'], $en['contract_amount']) > 0;
                        ?>
                        <tr>
                            <td class="pcal-name">
                                <a href="<?= e(route('payment_calendar', 'show', ['id' => $cid])) ?>" class="fw-semibold text-decoration-none" title="Detail &amp; riwayat pembayaran"><?= e($en['project_name']) ?></a>
                                <div class="text-muted" style="font-size:.7rem"><?= e($en['project_code']) ?></div>
                            </td>
                            <?php foreach ($years as $i => $y): ?>
                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                    <?php
                                    $sum = $sums[$cid][$y][$m] ?? null;
                                    $txt = $sum !== null ? PaymentCalendar::pctText($sum, $en['contract_amount']) : '';
                                    ?>
                                    <?php if ($txt !== ''): ?>
                                        <td class="pcal-has <?= $i > 0 && $m === 1 ? 'pcal-yr-edge' : '' ?>"><?= e($txt) ?>%</td>
                                    <?php else: ?>
                                        <td class="pcal-empty <?= $i > 0 && $m === 1 ? 'pcal-yr-edge' : '' ?>">-</td>
                                    <?php endif; ?>
                                <?php endfor; ?>
                            <?php endforeach; ?>
                            <td class="pcal-total pcal-yr-edge <?= $isOver ? 'pcal-over' : '' ?>" <?= $isOver ? 'title="Total pembayaran melebihi nominal kontrak"' : '' ?>>
                                <?= $totalText !== '' ? e($totalText) . '%' : '-' ?><?= $isOver ? ' <i class="bi bi-exclamation-triangle-fill"></i>' : '' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<p class="small text-muted mt-2 mb-0">
    Sel menampilkan total pembayaran pada bulan itu &divide; nominal kontrak (pembayaran dalam bulan yang sama dijumlahkan). Klik nama project untuk detail, nominal kontrak, dan riwayat pembayaran.
</p>

<?php if ($canCreate): ?>
<div class="modal fade" id="pcalAddModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <form method="POST" action="<?= e(route('payment_calendar', 'store')) ?>">
            <?= csrfField() ?>
            <div class="modal-header"><h5 class="modal-title">Tambah Project ke Kalender</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Project <span class="text-danger">*</span></label>
                    <select name="project_id" class="form-select" required>
                        <option value="">-- Pilih dari Master Project --</option>
                        <?php foreach ($available as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"><?= e($p['project_code'] . ' - ' . $p['project_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text"><?= $available ? 'Hanya project di Master Project yang belum ada di kalender.' : 'Semua project di Master Project sudah ada di kalender.' ?></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Nominal Kontrak <span class="text-danger">*</span></label>
                    <input type="text" name="contract_amount" class="form-control text-end currency-input" inputmode="decimal" required placeholder="0">
                    <div class="form-text">Dasar perhitungan persentase. Bisa diubah kapan saja; persentase dihitung ulang, riwayat pembayaran tetap.</div>
                </div>
                <div>
                    <label class="form-label">Catatan</label>
                    <input type="text" name="notes" class="form-control" maxlength="255">
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button></div>
        </form>
    </div></div>
</div>
<?php endif; ?>
