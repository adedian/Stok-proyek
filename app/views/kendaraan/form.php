<?php
/** Form Data Kendaraan (tambah/ubah). Variabel: $mode, $v (null saat tambah), $posted (isi POST saat gagal validasi) */
$isEdit = $mode === 'edit';
$h = fn(string $k, $def = '') => $posted !== null ? (is_string($posted[$k] ?? null) ? $posted[$k] : $def) : ($v[$k] ?? $def);
$action = $isEdit ? route('kendaraan', 'update', ['id' => (int) $v['id']]) : route('kendaraan', 'store');
$back = $isEdit ? route('kendaraan', 'detail', ['id' => (int) $v['id']]) : route('kendaraan');
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0"><?= $isEdit ? 'Ubah Kendaraan ' . e($v['plate_number']) : 'Tambah Kendaraan' ?></h4>
        <small class="text-muted">Status kendaraan tidak diisi manual: mengikuti peminjaman &amp; servis. Tanggal berakhir pajak dipakai untuk pengingat H-5.</small>
    </div>
    <a href="<?= e($back) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
</div>

<form method="POST" action="<?= e($action) ?>" enctype="multipart/form-data" id="kdrForm" novalidate>
    <?= csrfField() ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="card-section-title mb-2">Identitas Kendaraan</div>
            <div class="row g-3">
                <div class="col-md-12">
                    <label class="form-label">Nama Kendaraan</label>
                    <input type="text" name="vehicle_name" class="form-control" maxlength="150" value="<?= e($h('vehicle_name')) ?>" placeholder="mis. Daihatsu Grandmax - Pick Up Putih">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Nama Pemilik</label>
                    <input type="text" name="owner_name" class="form-control" maxlength="150" value="<?= e($h('owner_name')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Lokasi</label>
                    <input type="text" name="location" class="form-control" maxlength="150" value="<?= e($h('location')) ?>" placeholder="mis. PT Hexa Multi Energi - Proyek">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Jenis Kendaraan <span class="text-danger">*</span></label>
                    <input type="text" name="vehicle_type" class="form-control" list="kdrTypes" maxlength="60" required value="<?= e($h('vehicle_type')) ?>" placeholder="mis. Mobil">
                    <datalist id="kdrTypes"><?php foreach (Vehicle::VEHICLE_TYPES as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Nomor Polisi <span class="text-danger">*</span></label>
                    <input type="text" name="plate_number" class="form-control text-uppercase" maxlength="20" required value="<?= e($h('plate_number')) ?>" placeholder="mis. L 1234 AB" autocomplete="off">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tahun</label>
                    <input type="number" name="year" class="form-control" min="1950" max="<?= (int) date('Y') + 1 ?>" value="<?= e($h('year')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Merek</label>
                    <input type="text" name="brand" class="form-control" maxlength="60" value="<?= e($h('brand')) ?>" placeholder="mis. Daihatsu">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tipe / Model</label>
                    <input type="text" name="model_type" class="form-control" maxlength="80" value="<?= e($h('model_type')) ?>" placeholder="mis. Grand Max Minibus">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Warna</label>
                    <input type="text" name="color" class="form-control" maxlength="40" value="<?= e($h('color')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">No. Rangka</label>
                    <input type="text" name="chassis_no" class="form-control" maxlength="40" value="<?= e($h('chassis_no')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">No. Mesin</label>
                    <input type="text" name="engine_no" class="form-control" maxlength="40" value="<?= e($h('engine_no')) ?>">
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="card-section-title mb-2">Masa Berlaku Dokumen</div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Tanggal Berakhir Pajak</label>
                    <input type="date" name="tax_due_date" class="form-control" value="<?= e($h('tax_due_date')) ?>">
                    <div class="form-text">Pengingat muncul otomatis 5 hari sebelum tanggal ini.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tanggal Berakhir STNK</label>
                    <input type="date" name="stnk_due_date" class="form-control" value="<?= e($h('stnk_due_date')) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Info Dokumen Lain</label>
                    <textarea name="other_docs" class="form-control" rows="2" maxlength="2000" placeholder="BPKB, KIR, asuransi, dll."><?= e($h('other_docs')) ?></textarea>
                </div>
                <div class="col-12">
                    <label class="form-label">Catatan</label>
                    <textarea name="notes" class="form-control" rows="2" maxlength="2000"><?= e($h('notes')) ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="card-section-title mb-2">Foto Kendaraan</div>
            <?php if ($isEdit && !empty($v['photo_file'])): ?>
                <div class="mb-2 d-flex align-items-center gap-3 flex-wrap">
                    <img src="<?= e(fileUrl($v['photo_file'])) ?>" alt="Foto kendaraan" style="max-height:110px;border-radius:8px;border:1px solid #dee2e6">
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="remove_photo" value="1" id="rmPhoto"><label class="form-check-label" for="rmPhoto">Hapus foto ini</label></div>
                </div>
            <?php endif; ?>
            <input type="file" name="photo_file" class="form-control" accept="image/jpeg,image/png,image/webp" data-kdr-shrink>
            <div class="form-text">JPG / PNG / WebP, otomatis dikompres (maks. 5 MB).</div>
        </div>
    </div>

    <div class="d-flex gap-2 justify-content-end">
        <a href="<?= e($back) ?>" class="btn btn-outline-secondary">Batal</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button>
    </div>
</form>
<script src="<?= assetUrl('/assets/js/kendaraan.js') ?>"></script>
<script>
document.getElementById('kdrForm').addEventListener('submit', function (e) {
    var f = this, msg = '';
    if (!f.vehicle_type.value.trim()) { msg = 'Jenis kendaraan wajib diisi.'; }
    else if (!f.plate_number.value.trim()) { msg = 'Nomor polisi wajib diisi.'; }
    if (msg) { e.preventDefault(); alert(msg); }
});
</script>
