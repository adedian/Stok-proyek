<?php
/** Form Perpanjangan Surat/Pajak. Variabel: $vehicles, $vehicleMap, $preselect, $posted */
$p = $posted ?? [];
$h = fn(string $k, $def = '') => is_string($p[$k] ?? null) ? $p[$k] : $def;
$docType = $h('doc_type', 'pajak_tahunan');
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Perpanjangan Surat / Pajak</h4>
        <small class="text-muted">Setelah disimpan, tanggal berakhir di Data Kendaraan diperbarui, pengingat pajak lama ditutup, dan riwayat masa berlaku sebelumnya tetap tersimpan.</small>
    </div>
    <a href="<?= route('kendaraan_pajak') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
</div>
<form method="POST" action="<?= route('kendaraan_pajak', 'store') ?>" enctype="multipart/form-data" id="kdrTaxForm" novalidate>
    <?= csrfField() ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Kendaraan <span class="text-danger">*</span></label>
                <select name="vehicle_id" id="kdrTaxVehicle" class="form-select" required>
                    <option value="">-- Pilih kendaraan --</option>
                    <?php foreach ($vehicles as $v): ?><option value="<?= (int) $v['id'] ?>" <?= (int) $preselect === (int) $v['id'] ? 'selected' : '' ?>><?= e(Vehicle::optionLabel($v)) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3"><label class="form-label">No. Polisi</label><input type="text" id="kdrTaxPlate" class="form-control" readonly></div>
            <div class="col-md-3"><label class="form-label">Kendaraan</label><input type="text" id="kdrTaxModel" class="form-control" readonly></div>
            <div class="col-md-4">
                <label class="form-label">Jenis Dokumen <span class="text-danger">*</span></label>
                <select name="doc_type" id="kdrTaxType" class="form-select" required>
                    <?php foreach (Vehicle::DOC_TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $docType === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4" id="kdrLabelWrap"><label class="form-label">Nama Dokumen <span class="text-danger">*</span></label><input type="text" name="doc_label" class="form-control" maxlength="80" value="<?= e($h('doc_label')) ?>" placeholder="mis. KIR / Asuransi"></div>
            <div class="col-md-4"><label class="form-label">Tanggal Bayar <span class="text-danger">*</span></label><input type="date" name="paid_date" class="form-control" required value="<?= e($h('paid_date', date('Y-m-d'))) ?>"></div>
            <div class="col-md-4"><label class="form-label">Tanggal Berakhir Sebelumnya</label><input type="date" name="prev_expiry_date" id="kdrTaxPrev" class="form-control" value="<?= e($h('prev_expiry_date')) ?>"><div class="form-text">Terisi otomatis dari Data Kendaraan.</div></div>
            <div class="col-md-4"><label class="form-label">Tanggal Berakhir Terbaru <span class="text-danger">*</span></label><input type="date" name="new_expiry_date" id="kdrTaxNew" class="form-control" required value="<?= e($h('new_expiry_date')) ?>"></div>
            <div class="col-md-4"><label class="form-label">Nominal (Rp)</label><input type="text" name="amount" class="form-control text-end currency-input" inputmode="decimal" placeholder="0" value="<?= e($h('amount')) ?>"></div>
            <div class="col-12"><label class="form-label">Keterangan</label><input type="text" name="notes" class="form-control" maxlength="500" value="<?= e($h('notes')) ?>"></div>
            <div class="col-md-6"><label class="form-label">Bukti Bayar (foto / PDF)</label><input type="file" name="proof_file" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf" data-kdr-shrink></div>
            <div class="col-md-6"><label class="form-label">Dokumen Terbaru (STNK / pajak baru, jika ada)</label><input type="file" name="new_doc_file" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf" data-kdr-shrink></div>
        </div>
    </div></div>
    <div class="d-flex gap-2 justify-content-end mb-4">
        <a href="<?= route('kendaraan_pajak') ?>" class="btn btn-outline-secondary">Batal</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Simpan Perpanjangan</button>
    </div>
</form>
<script src="<?= assetUrl('/assets/js/kendaraan.js') ?>"></script>
<script>
(function () {
    var MAP = <?= json_encode($vehicleMap, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    var sel = document.getElementById('kdrTaxVehicle'), type = document.getElementById('kdrTaxType'), prev = document.getElementById('kdrTaxPrev'), nw = document.getElementById('kdrTaxNew');
    var userEditedPrev = <?= $h('prev_expiry_date') !== '' ? 'true' : 'false' ?>;
    function fill() {
        var v = MAP[sel.value] || {};
        document.getElementById('kdrTaxPlate').value = v.plate || '';
        document.getElementById('kdrTaxModel').value = v.model || '';
        if (!userEditedPrev) { prev.value = type.value === 'pajak_tahunan' ? (v.tax || '') : (type.value === 'lainnya' ? '' : (v.stnk || '')); }
        document.getElementById('kdrLabelWrap').style.display = type.value === 'lainnya' ? '' : 'none';
        nw.min = prev.value || '';
    }
    prev.addEventListener('change', function () { userEditedPrev = true; nw.min = prev.value || ''; });
    sel.addEventListener('change', function () { userEditedPrev = false; fill(); });
    type.addEventListener('change', function () { userEditedPrev = false; fill(); });
    fill();
    document.getElementById('kdrTaxForm').addEventListener('submit', function (e) {
        var f = this, msg = '';
        if (!f.vehicle_id.value) { msg = 'Pilih kendaraan terlebih dahulu.'; }
        else if (!f.paid_date.value) { msg = 'Tanggal bayar wajib diisi.'; }
        else if (!nw.value) { msg = 'Tanggal berakhir terbaru wajib diisi.'; }
        else if (prev.value && nw.value <= prev.value) { msg = 'Tanggal berakhir terbaru harus lebih baru dari tanggal berakhir sebelumnya.'; }
        else if (type.value === 'lainnya' && !f.doc_label.value.trim()) { msg = 'Isi nama dokumen.'; }
        if (msg) { e.preventDefault(); alert(msg); }
    });
})();
</script>
