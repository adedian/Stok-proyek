<?php
/** Detail Kendaraan (bertab). Variabel: $v, $activeLoan, $taxNotes, $renewals, $documents, $loans, $services, $handovers, $activity, $af, $pagination, $baseQuery, $today */
$id = (int) $v['id'];
$active = $v['status'] !== Vehicle::TIDAK_AKTIF;
$taxLeft = $v['tax_due_date'] ? VehicleTax::daysLeft($v['tax_due_date'], $today) : null;
$stnkLeft = $v['stnk_due_date'] ? VehicleTax::daysLeft($v['stnk_due_date'], $today) : null;
$postForm = function (string $action, string $label, string $icon, string $cls, string $confirm) use ($id) {
    echo '<form method="POST" action="' . e(route('kendaraan', $action, ['id' => $id])) . '" class="d-inline kdr-confirm" data-message="' . e($confirm) . '">'
        . csrfField() . '<button type="submit" class="btn ' . $cls . '"><i class="bi ' . e($icon) . '"></i> ' . e($label) . '</button></form> ';
};
$dateCell = function (?string $d, ?int $left) {
    if (!$d) {
        return '<span class="text-muted">Belum diisi</span>';
    }
    $cls = $left < 0 ? 'danger' : ($left <= VehicleTax::REMIND_DAYS ? 'warning' : 'success');
    return '<strong>' . e(formatTanggal($d)) . '</strong> <span class="badge bg-' . $cls . '">' . e($left < 0 ? 'Terlambat ' . abs($left) . ' hari' : ($left === 0 ? 'Hari ini' : $left . ' hari lagi')) . '</span>';
};
$canEditVeh = can('kendaraan', 'edit');
$tabs = ['info' => 'Informasi Kendaraan', 'dokumen' => 'Dokumen Kendaraan (' . count($documents) . ')', 'pinjam' => 'Riwayat Peminjaman', 'servis' => 'Riwayat Servis',
    'perpanjangan' => 'Riwayat Perpanjangan Pajak/Surat', 'serah' => 'Serah Terima Surat', 'aktivitas' => 'Semua Aktivitas'];
$tab = is_string($_GET['tab'] ?? null) && isset($tabs[$_GET['tab']]) ? $_GET['tab']
    : ((isset($_GET['page']) || ($af['type'] ?? '') !== '' || ($af['date_from'] ?? '') !== '' || ($af['date_to'] ?? '') !== '') ? 'aktivitas' : 'info');
$actLink = fn($aid, string $label) => (!empty($aid) && can('kendaraan_aktivitas', 'view')) ? '<a href="' . e(route('kendaraan_aktivitas', 'detail', ['id' => (int) $aid])) . '" class="text-decoration-none">' . e($label) . '</a>' : e($label);
$info = [
    'Nama Kendaraan' => $v['vehicle_name'] ?? null, 'Nama Pemilik' => $v['owner_name'] ?? null, 'Lokasi' => $v['location'] ?? null,
    'Jenis Kendaraan' => $v['vehicle_type'], 'Merek' => $v['brand'], 'Tipe / Model' => $v['model_type'], 'Tahun' => $v['year'],
    'Warna' => $v['color'], 'No. Rangka' => $v['chassis_no'], 'No. Mesin' => $v['engine_no'],
];
?>
<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0"><?= e($v['plate_number']) ?> <span class="badge bg-<?= e(Vehicle::statusBadge($v['status'])) ?> fs-6 align-middle"><?= e(Vehicle::statusLabel($v['status'])) ?></span></h4>
        <small class="text-muted"><?= e(Vehicle::modelLabel($v) ?: $v['vehicle_type']) ?><?= $v['year'] ? ' &middot; ' . (int) $v['year'] : '' ?><?= !empty($v['owner_name']) ? ' &middot; ' . e($v['owner_name']) : '' ?><?= !empty($v['location']) ? ' &middot; ' . e($v['location']) : '' ?></small>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if (can('kendaraan', 'edit')): ?><a href="<?= route('kendaraan', 'edit', ['id' => $id]) ?>" class="btn btn-outline-primary"><i class="bi bi-pencil"></i> Ubah</a><?php endif; ?>
        <?php if (can('kendaraan_pinjam', 'create') && $v['status'] === Vehicle::TERSEDIA): ?><a href="<?= route('kendaraan_pinjam', 'create', ['vehicle_id' => $id]) ?>" class="btn btn-warning"><i class="bi bi-key"></i> Pinjam</a><?php endif; ?>
        <?php if (can('kendaraan_aktivitas', 'create') && $active): ?><a href="<?= route('kendaraan_aktivitas', 'create', ['vehicle_id' => $id]) ?>" class="btn btn-outline-info"><i class="bi bi-plus-circle"></i> Tambah Aktivitas</a><?php endif; ?>
        <?php if (can('kendaraan', 'delete')): ?>
            <?php $active ? $postForm('toggleStatus', 'Nonaktifkan', 'bi-slash-circle', 'btn-outline-danger', 'Nonaktifkan kendaraan ' . $v['plate_number'] . '? Histori tetap tersimpan, kendaraan tidak bisa dipinjam/diservis lagi sampai diaktifkan kembali.')
                      : $postForm('toggleStatus', 'Aktifkan Kembali', 'bi-check-circle', 'btn-outline-success', 'Aktifkan kembali kendaraan ' . $v['plate_number'] . '?'); ?>
        <?php endif; ?>
        <a href="<?= route('kendaraan') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
    </div>
</div>

<?php if ($active && $taxLeft !== null && $taxLeft <= VehicleTax::REMIND_DAYS): ?>
    <div class="alert alert-<?= $taxLeft < 0 ? 'danger' : 'warning' ?> py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-exclamation-triangle-fill"></i> <strong>Pajak <?= $taxLeft < 0 ? 'TERLAMBAT' : 'segera jatuh tempo' ?>:</strong>
            <?= e(Vehicle::modelLabel($v) ?: $v['vehicle_type']) ?> (<?= e($v['plate_number']) ?>) jatuh tempo <?= e(formatTanggal($v['tax_due_date'])) ?> &mdash; <?= e(VehicleTax::daysLabel($taxLeft)) ?>.</span>
        <?php if (can('kendaraan_aktivitas', 'create')): ?><a href="<?= route('kendaraan_aktivitas', 'create', ['category' => 'perpanjangan', 'vehicle_id' => $id]) ?>" class="btn btn-sm btn-dark">Perpanjang Sekarang</a><?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($activeLoan): ?>
    <div class="alert alert-warning py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-key-fill"></i> Sedang dipinjam oleh <strong><?= e($activeLoan['borrower_name']) ?></strong> (<?= e(formatTanggalRentang($activeLoan['start_date'], $activeLoan['end_date'])) ?>)<?= $activeLoan['end_date'] < $today ? ' &mdash; <strong class="text-danger">melewati tanggal selesai</strong>' : '' ?>.</span>
        <?php if (can('kendaraan_pinjam', 'view')): ?><a href="<?= route('kendaraan_pinjam', 'detail', ['id' => (int) $activeLoan['id']]) ?>" class="btn btn-sm btn-dark">Lihat Peminjaman</a><?php endif; ?>
    </div>
<?php endif; ?>

<ul class="nav nav-tabs mb-3 flex-nowrap overflow-auto" id="kdrTabs" role="tablist">
    <?php foreach ($tabs as $k => $label): ?>
        <li class="nav-item" role="presentation"><button type="button" class="nav-link text-nowrap <?= $tab === $k ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#kdrTab-<?= e($k) ?>" role="tab"><?= e($label) ?></button></li>
    <?php endforeach; ?>
</ul>
<div class="tab-content">
<div class="tab-pane fade <?= $tab === 'info' ? 'show active' : '' ?>" id="kdrTab-info" role="tabpanel">
<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="card-section-title mb-2">Data Kendaraan</div>
            <div class="row g-2">
                <?php foreach ($info as $label => $val): ?>
                    <div class="col-6 col-md-4"><span class="text-muted small d-block"><?= e($label) ?></span><?= e(($val === null || $val === '') ? '-' : (string) $val) ?></div>
                <?php endforeach; ?>
                <div class="col-12 col-md-8"><span class="text-muted small d-block">Info Dokumen Lain</span><?= nl2br(e($v['other_docs'] ?: '-')) ?></div>
                <div class="col-12"><span class="text-muted small d-block">Catatan</span><?= nl2br(e($v['notes'] ?: '-')) ?></div>
            </div>
        </div></div>
    </div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="card-section-title mb-2">Masa Berlaku</div>
            <div class="mb-2"><span class="text-muted small d-block">Pajak berakhir</span><?= $dateCell($v['tax_due_date'], $taxLeft) ?></div>
            <div class="mb-2"><span class="text-muted small d-block">STNK berakhir</span><?= $dateCell($v['stnk_due_date'], $stnkLeft) ?></div>
            <?php if (!empty($v['photo_file'])): ?>
                <img src="<?= e(fileUrl($v['photo_file'])) ?>" alt="Foto kendaraan" class="img-fluid rounded border mt-2">
            <?php endif; ?>
        </div></div>
    </div>
</div>

</div>

<!-- ============ DOKUMEN KENDARAAN ============ -->
<div class="tab-pane fade <?= $tab === 'dokumen' ? 'show active' : '' ?>" id="kdrTab-dokumen" role="tabpanel">
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
        <div class="card-section-title mb-0">Dokumen Kendaraan</div>
        <?php if ($canEditVeh): ?><button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#kdrDocModal" data-doc='{}'><i class="bi bi-plus-circle"></i> Tambah Dokumen</button><?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 table-wide">
            <thead class="table-light"><tr><th style="width:44px">No</th><th>Nama Dokumen</th><th>Jenis</th><th>Nomor</th><th>Tahun</th><th>Keterangan</th><th>Berkas</th><?php if ($canEditVeh): ?><th class="text-center">Aksi</th><?php endif; ?></tr></thead>
            <tbody>
            <?php if (!$documents): ?><tr><td colspan="8" class="text-center text-muted py-4">Belum ada dokumen tercatat untuk kendaraan ini.</td></tr><?php endif; ?>
            <?php foreach ($documents as $n => $d): ?>
                <tr>
                    <td data-label="No" class="text-muted"><?= $n + 1 ?></td>
                    <td data-label="Nama Dokumen"><?= e($d['doc_name']) ?></td>
                    <td data-label="Jenis"><?= e($d['doc_type'] ?: '-') ?></td>
                    <td data-label="Nomor"><?= e($d['doc_number'] ?: '-') ?></td>
                    <td data-label="Tahun"><?= $d['doc_year'] ? (int) $d['doc_year'] : '-' ?></td>
                    <td data-label="Keterangan"><?= e($d['notes'] ?: '-') ?></td>
                    <td data-label="Berkas"><?= $d['file_path'] ? '<a href="' . e(fileUrl($d['file_path'])) . '" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-paperclip"></i> Buka</a>' : '<span class="text-muted small">Belum ada scan</span>' ?></td>
                    <?php if ($canEditVeh): ?>
                    <td data-label="Aksi" class="text-center text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-primary" title="Ubah / unggah scan" data-bs-toggle="modal" data-bs-target="#kdrDocModal" data-doc="<?= e(json_encode(['id' => (int) $d['id'], 'doc_name' => $d['doc_name'], 'doc_type' => $d['doc_type'], 'doc_number' => $d['doc_number'], 'doc_year' => $d['doc_year'], 'notes' => $d['notes']], JSON_UNESCAPED_UNICODE)) ?>"><i class="bi bi-pencil"></i></button>
                        <form method="POST" action="<?= e(route('kendaraan', 'docDelete', ['id' => $id])) ?>" class="d-inline kdr-confirm" data-message="Hapus dokumen ini dari daftar kendaraan? Berkas scan (bila ada) ikut terhapus.">
                            <?= csrfField() ?><input type="hidden" name="doc_id" value="<?= (int) $d['id'] ?>"><button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="form-text mt-2">Daftar ini mencatat dokumen apa adanya (nama, nomor, tahun, keterangan). Scan/foto aslinya dapat diunggah belakangan lewat tombol ubah.</div>
</div></div>
</div>

<!-- ============ RIWAYAT PEMINJAMAN ============ -->
<div class="tab-pane fade <?= $tab === 'pinjam' ? 'show active' : '' ?>" id="kdrTab-pinjam" role="tabpanel">
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="card-section-title mb-2">Riwayat Peminjaman</div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0 table-wide">
        <thead class="table-light"><tr><th>Peminjam</th><th>Mulai</th><th>Selesai</th><th>Status</th><th class="text-center">Aksi</th></tr></thead>
        <tbody>
        <?php if (!$loans): ?><tr><td colspan="5" class="text-center text-muted py-4">Belum ada riwayat peminjaman.</td></tr><?php endif; ?>
        <?php foreach ($loans as $l): ?>
            <tr>
                <td data-label="Peminjam"><?= e($l['borrower_name']) ?></td>
                <td data-label="Mulai"><?= e(formatTanggal($l['start_date'])) ?></td>
                <td data-label="Selesai"><?= e(formatTanggal($l['end_date'])) ?></td>
                <td data-label="Status"><?= e(VehicleLoan::statusLabel($l['status'])) ?></td>
                <td data-label="Aksi" class="text-center"><?php if (can('kendaraan_pinjam', 'view')): ?><a href="<?= route('kendaraan_pinjam', 'detail', ['id' => (int) $l['id']]) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div></div>
</div>

<!-- ============ RIWAYAT SERVIS ============ -->
<div class="tab-pane fade <?= $tab === 'servis' ? 'show active' : '' ?>" id="kdrTab-servis" role="tabpanel">
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="card-section-title mb-2">Riwayat Servis</div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0 table-wide">
        <thead class="table-light"><tr><th>Tanggal</th><th>Jenis Servis</th><th>Bengkel</th><th>Status</th><th class="text-end">Biaya</th></tr></thead>
        <tbody>
        <?php if (!$services): ?><tr><td colspan="5" class="text-center text-muted py-4">Belum ada riwayat servis.</td></tr><?php endif; ?>
        <?php foreach ($services as $sv): ?>
            <tr>
                <td data-label="Tanggal"><?= $actLink($sv['activity_id'] ?? null, formatTanggal($sv['service_date'])) ?></td>
                <td data-label="Jenis Servis"><?= e($sv['service_type']) ?></td>
                <td data-label="Bengkel"><?= e($sv['workshop'] ?: '-') ?></td>
                <td data-label="Status"><?= e(VehicleService::statusLabel($sv['status'])) ?></td>
                <td data-label="Biaya" class="text-end"><?= e(formatRupiah($sv['total_cost'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div></div>
</div>

<!-- ============ RIWAYAT PERPANJANGAN ============ -->
<div class="tab-pane fade <?= $tab === 'perpanjangan' ? 'show active' : '' ?>" id="kdrTab-perpanjangan" role="tabpanel">
<?php if (empty($renewals)): ?><div class="card border-0 shadow-sm mb-3"><div class="card-body text-center text-muted py-4">Belum ada riwayat perpanjangan pajak/surat.</div></div><?php endif; ?>
<?php if (!empty($renewals)): ?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="card-section-title mb-2">Riwayat Perpanjangan Pajak / Surat</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Dokumen</th><th>Tgl Bayar</th><th>Berakhir Sebelumnya</th><th>Berakhir Terbaru</th><th class="text-end">Nominal</th></tr></thead>
                <tbody>
                <?php foreach ($renewals as $r): ?>
                    <tr>
                        <td data-label="Dokumen"><?= $actLink($r['activity_id'] ?? null, VehicleRenewal::docLabel($r)) ?></td>
                        <td data-label="Tgl Bayar"><?= e(formatTanggal($r['paid_date'])) ?></td>
                        <td data-label="Berakhir Sebelumnya"><?= $r['prev_expiry_date'] ? e(formatTanggal($r['prev_expiry_date'])) : '-' ?></td>
                        <td data-label="Berakhir Terbaru"><?= e(formatTanggal($r['new_expiry_date'])) ?></td>
                        <td data-label="Nominal" class="text-end"><?= (float) $r['amount'] > 0 ? e(formatRupiah($r['amount'])) : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>
</div>

<!-- ============ SERAH TERIMA SURAT ============ -->
<div class="tab-pane fade <?= $tab === 'serah' ? 'show active' : '' ?>" id="kdrTab-serah" role="tabpanel">
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="card-section-title mb-2">Serah Terima Surat</div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0 table-wide">
        <thead class="table-light"><tr><th>Tanggal</th><th>Dokumen</th><th>Status</th><th>Menyerahkan</th><th>Menerima</th><th>Tujuan</th></tr></thead>
        <tbody>
        <?php if (!$handovers): ?><tr><td colspan="6" class="text-center text-muted py-4">Belum ada serah terima surat.</td></tr><?php endif; ?>
        <?php foreach ($handovers as $h): ?>
            <tr>
                <td data-label="Tanggal"><?= $actLink($h['activity_id'] ?? null, formatTanggal($h['handover_date'])) ?></td>
                <td data-label="Dokumen"><?= e($h['doc_name']) ?><?= $h['doc_number'] ? ' <span class="text-muted small">(' . e($h['doc_number']) . ')</span>' : '' ?></td>
                <td data-label="Status"><?= e(VehicleHandover::FORMS[$h['doc_form']] ?? $h['doc_form']) ?></td>
                <td data-label="Menyerahkan"><?= e($h['from_party']) ?></td>
                <td data-label="Menerima"><?= e($h['to_party']) ?></td>
                <td data-label="Tujuan"><?= e($h['purpose']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div></div>
</div>

<!-- ============ SEMUA AKTIVITAS ============ -->
<div class="tab-pane fade <?= $tab === 'aktivitas' ? 'show active' : '' ?>" id="kdrTab-aktivitas" role="tabpanel">
<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="card-section-title mb-2">Riwayat Aktivitas Kendaraan</div>
        <form method="GET" action="<?= route('kendaraan', 'detail', ['id' => $id]) ?>" class="row g-2 align-items-end mb-3"><input type="hidden" name="tab" value="aktivitas">
            <div class="col-12 col-md-4">
                <label class="form-label small text-muted mb-1">Jenis Aktivitas</label>
                <select name="a_type" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <?php foreach (Vehicle::ACTIVITY_TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $af['type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3"><label class="form-label small text-muted mb-1">Dari</label><input type="date" name="a_from" class="form-control form-control-sm" value="<?= e($af['date_from']) ?>"></div>
            <div class="col-6 col-md-3"><label class="form-label small text-muted mb-1">Sampai</label><input type="date" name="a_to" class="form-control form-control-sm" value="<?= e($af['date_to']) ?>"></div>
            <div class="col-12 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary w-100" title="Filter"><i class="bi bi-search"></i></button>
                <a href="<?= route('kendaraan', 'detail', ['id' => $id, 'tab' => 'aktivitas']) ?>" class="btn btn-sm btn-outline-secondary w-100" title="Reset"><i class="bi bi-x-circle"></i></a>
            </div>
        </form>
        <?php $showVehicle = false; $offset = (int) $pagination['offset']; require __DIR__ . '/_activity_table.php'; ?>
    </div>
</div>
<?php require ROOT_PATH . '/app/views/partials/pagination.php'; ?>
</div>
</div><!-- /tab-content -->

<?php if ($canEditVeh): ?>
<div class="modal fade" id="kdrDocModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <form method="POST" action="<?= e(route('kendaraan', 'docSave', ['id' => $id])) ?>" enctype="multipart/form-data" id="kdrDocForm">
            <?= csrfField() ?><input type="hidden" name="doc_id" value="0">
            <div class="modal-header"><h5 class="modal-title" id="kdrDocTitle">Tambah Dokumen</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12"><label class="form-label">Nama Dokumen <span class="text-danger">*</span></label><input type="text" name="doc_name" class="form-control" maxlength="300" required></div>
                    <div class="col-md-6"><label class="form-label">Jenis</label><input type="text" name="doc_type" class="form-control" list="kdrDocTypes" maxlength="60"><datalist id="kdrDocTypes"><?php foreach (VehicleDocument::TYPES as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist></div>
                    <div class="col-md-4"><label class="form-label">Nomor Dokumen</label><input type="text" name="doc_number" class="form-control" maxlength="100"></div>
                    <div class="col-md-2"><label class="form-label">Tahun</label><input type="text" name="doc_year" class="form-control" inputmode="numeric" maxlength="4"></div>
                    <div class="col-12"><label class="form-label">Keterangan</label><input type="text" name="doc_notes" class="form-control" maxlength="500"></div>
                    <div class="col-12"><label class="form-label">Scan / Foto Dokumen (opsional)</label><input type="file" name="doc_file" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf" data-kdr-shrink><div class="form-text">Saat ubah: unggah berkas baru hanya bila ingin mengganti yang lama.</div></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button></div>
        </form>
    </div></div>
</div>
<script src="<?= assetUrl('/assets/js/kendaraan.js') ?>"></script>
<script>
document.getElementById('kdrDocModal').addEventListener('show.bs.modal', function (ev) {
    var d = {}; try { d = JSON.parse(ev.relatedTarget.getAttribute('data-doc') || '{}'); } catch (e) {}
    var f = document.getElementById('kdrDocForm');
    f.reset();
    f.elements.doc_id.value = d.id || 0;
    ['doc_name', 'doc_type', 'doc_number', 'doc_year'].forEach(function (k) { f.elements[k].value = d[k] || ''; });
    f.elements.doc_notes.value = d.notes || '';
    document.getElementById('kdrDocTitle').textContent = d.id ? 'Ubah Dokumen' : 'Tambah Dokumen';
});
</script>
<?php endif; ?>
<script>
document.querySelectorAll('form.kdr-confirm').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.message || 'Lanjutkan?')) { e.preventDefault(); } });
});
</script>
