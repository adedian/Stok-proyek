<?php
/** Form Pengembalian Kendaraan. Variabel: $loan, $handoverChecks, $posted (null = baru) */
$p = $posted ?? [];
$h = fn(string $k, $def = '') => is_string($p[$k] ?? null) ? $p[$k] : $def;
$names = [];
foreach ($handoverChecks as $no => $c) { $names[$no] = $c['item_name']; }
?>
<link rel="stylesheet" href="<?= assetUrl('/assets/css/kendaraan.css') ?>">
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Pengembalian Kendaraan &mdash; <?= e(VehicleLoan::code($loan)) ?></h4>
        <small class="text-muted"><?= e($loan['snap_plate_number']) ?> (<?= e($loan['snap_model_type'] ?: $loan['snap_vehicle_type']) ?>) &middot; dipinjam <?= e($loan['borrower_name']) ?> &middot; <?= e(formatTanggalRentang($loan['start_date'], $loan['end_date'])) ?></small>
    </div>
    <a href="<?= route('kendaraan_pinjam', 'detail', ['id' => (int) $loan['id']]) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
</div>

<form method="POST" action="<?= route('kendaraan_pinjam', 'kembaliStore', ['id' => (int) $loan['id']]) ?>" enctype="multipart/form-data" id="kdrReturnForm" novalidate>
    <?= csrfField() ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="card-section-title mb-2">Pengembalian</div>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Tanggal Dikembalikan <span class="text-danger">*</span></label>
                <input type="date" name="returned_date" class="form-control" min="<?= e($loan['start_date']) ?>" required value="<?= e($h('returned_date', date('Y-m-d'))) ?>"></div>
            <div class="col-md-8"><label class="form-label">Kondisi Kendaraan saat Dikembalikan <span class="text-danger">*</span></label>
                <div class="d-flex gap-3 flex-wrap pt-1">
                    <div class="form-check"><input class="form-check-input" type="radio" name="return_condition" id="rcLayak" value="layak" <?= $h('return_condition') === 'layak' ? 'checked' : '' ?>><label class="form-check-label" for="rcLayak">Layak pakai &mdash; kendaraan kembali <strong>Tersedia</strong></label></div>
                    <div class="form-check"><input class="form-check-input" type="radio" name="return_condition" id="rcServis" value="perlu_servis" <?= $h('return_condition') === 'perlu_servis' ? 'checked' : '' ?>><label class="form-check-label" for="rcServis">Perlu servis &mdash; kendaraan ditandai <strong>Sedang Servis</strong></label></div>
                </div>
            </div>
        </div>
    </div></div>

    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="card-section-title mb-2">Checklist Pengembalian</div>
        <?php $tableId = 'kdrCheckReturn'; $freeNames = false; $compare = $handoverChecks; $posted = $p; require __DIR__ . '/_checklist_form.php'; ?>
        <div class="mt-3"><label class="form-label">Keterangan Pengembalian</label>
            <textarea name="return_notes" class="form-control" rows="2" maxlength="2000"><?= e($h('return_notes')) ?></textarea></div>
    </div></div>

    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="card-section-title mb-2">Dokumentasi Kondisi saat Pengembalian</div>
        <?php $marksTarget = 'return_marks'; $marksInitial = $h('return_marks', '[]') ?: '[]'; require __DIR__ . '/_marks.php'; ?>
        <div class="mt-3"><label class="form-label">Foto kondisi saat pengembalian (boleh lebih dari satu)</label>
            <input type="file" name="photos[]" class="form-control" accept="image/jpeg,image/png,image/webp" multiple data-kdr-shrink></div>
    </div></div>

    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="card-section-title mb-2">Tanda Tangan Pengembalian</div>
        <?php $companyNameValue = $h('sign_company_name'); $borrowerLabel = 'PEMINJAM KENDARAAN'; require __DIR__ . '/_sign_pads.php'; ?>
    </div></div>

    <div class="d-flex gap-2 justify-content-end mb-4">
        <a href="<?= route('kendaraan_pinjam', 'detail', ['id' => (int) $loan['id']]) ?>" class="btn btn-outline-secondary">Batal</a>
        <button type="submit" class="btn btn-success"><i class="bi bi-save"></i> Simpan Pengembalian</button>
    </div>
</form>
<script src="<?= assetUrl('/assets/js/kendaraan.js') ?>"></script>
<script>
document.getElementById('kdrReturnForm').addEventListener('submit', function (e) {
    var f = this, msg = '', anyRusak = false;
    if (!f.returned_date.value) { msg = 'Tanggal pengembalian wajib diisi.'; }
    else if (!f.querySelector('input[name="return_condition"]:checked')) { msg = 'Pilih kondisi kendaraan saat dikembalikan.'; }
    else {
        for (var no = 1; no <= 25 && !msg; no++) {
            var radios = f.querySelectorAll('input[name="chk_cond[' + no + ']"]');
            if (!radios.length) { continue; }
            var val = '';
            radios.forEach(function (r) { if (r.checked) { val = r.value; } });
            if (!val) { msg = 'Checklist baris ' + no + ': pilih Baik atau Rusak.'; }
            else if (val === 'rusak') { anyRusak = true; if (!f.querySelector('input[name="chk_note[' + no + ']"]').value.trim()) { msg = 'Checklist baris ' + no + ': isi keterangan kerusakan.'; } }
        }
    }
    if (!msg && anyRusak && f.querySelector('#rcLayak').checked && !window.confirm('Ada item berstatus Rusak tetapi kondisi dipilih "Layak pakai". Lanjutkan?')) { e.preventDefault(); return; }
    if (msg) { e.preventDefault(); alert(msg); }
});
</script>
