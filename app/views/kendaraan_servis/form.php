<?php
/** Form Servis (tambah/ubah). Variabel: $mode, $s, $items, $posted, $vehicles, $preselect, $photos */
$isEdit = $mode === 'edit';
$p = $posted ?? [];
$h = fn(string $k, $def = '') => $posted !== null ? (is_string($p[$k] ?? null) ? $p[$k] : $def) : ($s[$k] ?? $def);
$action = $isEdit ? route('kendaraan_servis', 'update', ['id' => (int) $s['id']]) : route('kendaraan_servis', 'store');
$back = $isEdit ? route('kendaraan_servis', 'detail', ['id' => (int) $s['id']]) : route('kendaraan_servis');
$status = $h('status', VehicleService::SELESAI);
$rows = $items ?: [['part_name' => '', 'qty' => 1, 'cost' => '', 'part_cost_raw' => '']];
$costText = function (array $it): string {
    if (isset($it['part_cost_raw'])) { return (string) $it['part_cost_raw']; }
    return ($it['cost'] === '' || $it['cost'] === null) ? '' : rtrim(rtrim(number_format((float) $it['cost'], 2, '.', ','), '0'), '.');
};
$qtyText = fn(array $it): string => rtrim(rtrim(number_format((float) ($it['qty'] ?? 1), 2, '.', ''), '0'), '.');
?>
<link rel="stylesheet" href="<?= assetUrl('/assets/css/kendaraan.css') ?>">
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0"><?= $isEdit ? 'Ubah Servis' : 'Catat Servis Kendaraan' ?></h4>
        <small class="text-muted">Pilih kendaraan, isi pekerjaan &amp; komponen yang diganti. Total biaya dihitung otomatis dari biaya tiap komponen.</small>
    </div>
    <a href="<?= e($back) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
</div>

<form method="POST" action="<?= e($action) ?>" enctype="multipart/form-data" id="kdrSvcForm" novalidate>
    <?= csrfField() ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="card-section-title mb-2">Data Servis</div>
        <div class="row g-3">
            <div class="col-md-5">
                <label class="form-label">Kendaraan <span class="text-danger">*</span></label>
                <?php if ($isEdit): ?>
                    <input type="text" class="form-control" readonly value="<?= e($s['plate_number'] . ' - ' . (Vehicle::modelLabel($s) ?: $s['vehicle_type'])) ?>">
                <?php else: ?>
                    <select name="vehicle_id" id="kdrSvcVehicle" class="form-select" required>
                        <option value="">-- Pilih kendaraan --</option>
                        <?php foreach ($vehicles as $v): ?><option value="<?= (int) $v['id'] ?>" <?= (int) $preselect === (int) $v['id'] ? 'selected' : '' ?>><?= e(Vehicle::optionLabel($v)) ?> &mdash; <?= e(Vehicle::statusLabel($v['status'])) ?></option><?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
            <div class="col-md-3"><label class="form-label">No. Polisi</label><input type="text" id="kdrSvcPlate" class="form-control" readonly value="<?= $isEdit ? e($s['plate_number']) : '' ?>"></div>
            <div class="col-md-4"><label class="form-label">Tanggal Servis <span class="text-danger">*</span></label><input type="date" name="service_date" class="form-control" required value="<?= e($h('service_date', date('Y-m-d'))) ?>"></div>
            <div class="col-md-4">
                <label class="form-label">Jenis Servis <span class="text-danger">*</span></label>
                <input type="text" name="service_type" class="form-control" list="kdrSvcTypes" maxlength="80" required value="<?= e($h('service_type')) ?>" placeholder="mis. Servis Berkala">
                <datalist id="kdrSvcTypes"><?php foreach (VehicleService::SERVICE_TYPES as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
            </div>
            <div class="col-md-5"><label class="form-label">Nama Bengkel</label><input type="text" name="workshop" class="form-control" maxlength="120" value="<?= e($h('workshop')) ?>"></div>
            <div class="col-md-3"><label class="form-label">Kilometer (opsional)</label><input type="text" name="odometer_km" class="form-control" inputmode="numeric" maxlength="9" value="<?= e($h('odometer_km')) ?>"></div>
            <div class="col-12"><label class="form-label">Deskripsi Pekerjaan / Keluhan</label><textarea name="description" class="form-control" rows="2" maxlength="3000"><?= e($h('description')) ?></textarea></div>
            <div class="col-md-4">
                <label class="form-label">Status Servis</label>
                <select name="status" id="kdrSvcStatus" class="form-select">
                    <option value="selesai" <?= $status === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                    <option value="proses" <?= $status === 'proses' ? 'selected' : '' ?>>Sedang diproses (kendaraan jadi Sedang Servis)</option>
                </select>
            </div>
            <div class="col-md-4" id="kdrFinWrap"><label class="form-label">Tanggal Selesai</label><input type="date" name="finished_date" class="form-control" value="<?= e($h('finished_date')) ?>"><div class="form-text">Kosong = sama dengan tanggal servis.</div></div>
        </div>
    </div></div>

    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div class="card-section-title mb-0">Komponen / Spare Part yang Diganti</div>
            <button type="button" class="btn btn-sm btn-outline-primary" id="kdrAddPart"><i class="bi bi-plus-circle"></i> Tambah Komponen</button>
        </div>
        <div class="table-responsive entry-cards-wrap">
            <table class="table table-bordered align-middle mb-0 entry-cards" id="kdrParts">
                <thead class="table-light"><tr><th style="width:42px">No</th><th>Nama Komponen</th><th style="width:110px">Jumlah</th><th style="width:190px">Biaya (Rp)</th><th style="width:50px"></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $it): ?>
                    <tr class="kdr-part">
                        <td data-label="No" class="text-center text-muted kdr-no"></td>
                        <td data-label="Nama Komponen"><input type="text" name="part_name[]" class="form-control form-control-sm" maxlength="150" value="<?= e($it['part_name']) ?>" placeholder="mis. Oli mesin"></td>
                        <td data-label="Jumlah"><input type="text" name="part_qty[]" class="form-control form-control-sm text-end" inputmode="decimal" value="<?= e($qtyText($it)) ?>"></td>
                        <td data-label="Biaya (Rp)"><input type="text" name="part_cost[]" class="form-control form-control-sm text-end currency-input kdr-cost" inputmode="decimal" placeholder="0" value="<?= e($costText($it)) ?>"></td>
                        <td data-label="" class="text-center"><button type="button" class="btn btn-sm btn-outline-danger kdr-del-part" title="Hapus baris"><i class="bi bi-trash"></i></button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr class="table-light fw-semibold"><td colspan="3" class="text-end">Total Biaya Servis</td><td class="text-end" id="kdrTotal">Rp 0</td><td></td></tr></tfoot>
            </table>
        </div>
        <div class="mt-3"><label class="form-label">Catatan</label><textarea name="notes" class="form-control" rows="2" maxlength="2000"><?= e($h('notes')) ?></textarea></div>
    </div></div>

    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="card-section-title mb-2">Bukti Foto</div>
        <?php if ($isEdit && $photos): ?>
            <div class="kdr-gallery mb-3">
                <?php foreach ($photos as $ph): $isPdf = str_ends_with($ph['file_path'], '.pdf'); ?>
                    <div class="text-center">
                        <a href="<?= e(fileUrl($ph['file_path'])) ?>" target="_blank"><?= $isPdf ? '<span class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf"></i> PDF</span>' : '<img src="' . e(fileUrl($ph['file_path'])) . '" alt="Foto servis">' ?></a>
                        <div class="cap"><?= e(KendaraanServisController::KIND_LABELS[$ph['kind']] ?? $ph['kind']) ?></div>
                        <label class="small text-danger"><input type="checkbox" name="del_att[]" value="<?= (int) $ph['id'] ?>"> hapus</label>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div class="row g-3">
            <?php foreach (['photos_sebelum' => 'Foto Sebelum Servis', 'photos_proses' => 'Foto Proses Servis', 'photos_setelah' => 'Foto Setelah Servis', 'photos_nota' => 'Nota / Bukti Bayar (foto atau PDF)'] as $f => $label): ?>
                <div class="col-md-6">
                    <label class="form-label"><?= e($label) ?></label>
                    <input type="file" name="<?= e($f) ?>[]" class="form-control" accept="<?= $f === 'photos_nota' ? 'image/jpeg,image/png,image/webp,application/pdf' : 'image/jpeg,image/png,image/webp' ?>" multiple data-kdr-shrink>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="form-text mt-2">Boleh memilih beberapa foto sekaligus pada tiap kolom. Foto dikecilkan/dikompres otomatis (maks. 12 berkas per kolom, 5 MB per berkas).</div>
    </div></div>

    <div class="d-flex gap-2 justify-content-end mb-4">
        <a href="<?= e($back) ?>" class="btn btn-outline-secondary">Batal</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Simpan Servis</button>
    </div>
</form>
<script src="<?= assetUrl('/assets/js/kendaraan.js') ?>"></script>
<script>
(function () {
    var body = document.querySelector('#kdrParts tbody'), form = document.getElementById('kdrSvcForm');
    var VEH = <?= json_encode(array_column(array_map(fn($v) => ['id' => (int) $v['id'], 'plate' => $v['plate_number']], $vehicles), null, 'id'), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    function num(s) { s = String(s || '').replace(/,/g, ''); var n = parseFloat(s); return isNaN(n) ? 0 : n; }
    function recalc() {
        var t = 0, i = 0;
        body.querySelectorAll('tr.kdr-part').forEach(function (tr) { i++; tr.querySelector('.kdr-no').textContent = i; t += num(tr.querySelector('.kdr-cost').value); });
        document.getElementById('kdrTotal').textContent = 'Rp ' + t.toLocaleString('id-ID', { maximumFractionDigits: 2 });
    }
    document.getElementById('kdrAddPart').addEventListener('click', function () {
        var tr = body.querySelector('tr.kdr-part').cloneNode(true);
        tr.querySelectorAll('input').forEach(function (inp) { inp.value = inp.name === 'part_qty[]' ? '1' : ''; });
        body.appendChild(tr); recalc(); tr.querySelector('input').focus();
    });
    body.addEventListener('click', function (e) {
        var b = e.target.closest('.kdr-del-part'); if (!b) { return; }
        if (body.querySelectorAll('tr.kdr-part').length > 1) { b.closest('tr').remove(); }
        else { b.closest('tr').querySelectorAll('input').forEach(function (inp) { inp.value = inp.name === 'part_qty[]' ? '1' : ''; }); }
        recalc();
    });
    body.addEventListener('input', recalc);
    var sel = document.getElementById('kdrSvcVehicle');
    if (sel) { var upd = function () { document.getElementById('kdrSvcPlate').value = (VEH[sel.value] || {}).plate || ''; }; sel.addEventListener('change', upd); upd(); }
    var st = document.getElementById('kdrSvcStatus'), fin = document.getElementById('kdrFinWrap');
    function togg() { fin.style.display = st.value === 'selesai' ? '' : 'none'; } st.addEventListener('change', togg); togg();
    form.addEventListener('submit', function (e) {
        var msg = '';
        if (sel && !sel.value) { msg = 'Pilih kendaraan terlebih dahulu.'; }
        else if (!form.service_date.value) { msg = 'Tanggal servis wajib diisi.'; }
        else if (!form.service_type.value.trim()) { msg = 'Jenis servis wajib diisi.'; }
        else {
            body.querySelectorAll('tr.kdr-part').forEach(function (tr, i) {
                var nm = tr.querySelector('[name="part_name[]"]').value.trim(), c = num(tr.querySelector('.kdr-cost').value);
                if (!msg && !nm && c > 0) { msg = 'Baris komponen ' + (i + 1) + ': nama komponen wajib diisi.'; }
            });
        }
        if (msg) { e.preventDefault(); alert(msg); }
    });
    recalc();
})();
</script>
