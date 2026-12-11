<?php
/** Form Peminjaman Kendaraan baru. Variabel: $vehicles (hanya yang Tersedia), $preselect, $posted, $defaultBorrower */
$h = fn(string $k, $def = '') => is_string($posted[$k] ?? null) ? $posted[$k] : $def;
$todayStr = date('Y-m-d');
?>
<link rel="stylesheet" href="<?= assetUrl('/assets/css/kendaraan.css') ?>">
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Peminjaman Kendaraan Baru</h4>
        <small class="text-muted">Pilih kendaraan &rarr; isi data &rarr; checklist serah terima &rarr; dokumentasi &amp; tanda tangan &rarr; simpan. Status kendaraan otomatis menjadi Sedang Dipinjam.</small>
    </div>
    <a href="<?= route('kendaraan_pinjam') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
</div>

<?php if (empty($vehicles)): ?>
    <div class="alert alert-warning">Tidak ada kendaraan berstatus <strong>Tersedia</strong> saat ini. Kendaraan yang sedang dipinjam / diservis / tidak aktif tidak dapat dipinjam.</div>
<?php endif; ?>

<form method="POST" action="<?= route('kendaraan_pinjam', 'store') ?>" enctype="multipart/form-data" id="kdrLoanForm" novalidate>
    <?= csrfField() ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="card-section-title mb-2">A. Data Peminjaman</div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Kendaraan (No. Polisi) <span class="text-danger">*</span></label>
                    <select name="vehicle_id" id="kdrVehicle" class="form-select" required>
                        <option value="">-- Pilih kendaraan tersedia --</option>
                        <?php foreach ($vehicles as $v): ?>
                            <option value="<?= (int) $v['id'] ?>"
                                <?= (int) $preselect === (int) $v['id'] ? 'selected' : '' ?>><?= e(Vehicle::optionLabel($v)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Nama Peminjam <span class="text-danger">*</span></label>
                    <input type="text" name="borrower_name" class="form-control" maxlength="120" required value="<?= e($h('borrower_name', $defaultBorrower)) ?>">
                </div>
                <div class="col-md-4"><label class="form-label">Jenis Kendaraan</label><input type="text" id="kdrType" class="form-control" readonly></div>
                <div class="col-md-4"><label class="form-label">No. Polisi</label><input type="text" id="kdrPlate" class="form-control" readonly></div>
                <div class="col-md-4"><label class="form-label">Tipe Kendaraan</label><input type="text" id="kdrModel" class="form-control" readonly></div>
                <div class="col-md-4">
                    <label class="form-label">Tanggal Mulai Pemakaian <span class="text-danger">*</span></label>
                    <input type="date" name="start_date" id="kdrStart" class="form-control" required value="<?= e($h('start_date', $todayStr)) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tanggal Selesai (s/d) <span class="text-danger">*</span></label>
                    <input type="date" name="end_date" id="kdrEnd" class="form-control" required value="<?= e($h('end_date', $todayStr)) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Masa Pemakaian</label>
                    <input type="text" id="kdrPeriod" class="form-control" readonly>
                </div>
                <div class="col-12">
                    <label class="form-label">Keperluan / Keterangan</label>
                    <input type="text" name="purpose" class="form-control" maxlength="255" value="<?= e($h('purpose')) ?>" placeholder="mis. survei lokasi proyek">
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="card-section-title mb-2">B. Checklist Serah Terima Kendaraan</div>
            <?php $tableId = 'kdrCheckHandover'; $names = []; $freeNames = true; $compare = []; require __DIR__ . '/_checklist_form.php'; ?>
            <div class="mt-3">
                <label class="form-label">Keterangan Tambahan</label>
                <textarea name="handover_notes" class="form-control" rows="2" maxlength="2000"><?= e($h('handover_notes')) ?></textarea>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="card-section-title mb-2">C. Dokumentasi Kondisi Kendaraan</div>
            <?php $marksTarget = 'handover_marks'; $marksInitial = $h('handover_marks', '[]') ?: '[]'; require __DIR__ . '/_marks.php'; ?>
            <div class="mt-3">
                <label class="form-label">Foto kondisi saat serah terima (boleh lebih dari satu)</label>
                <input type="file" name="photos[]" class="form-control" accept="image/jpeg,image/png,image/webp" multiple data-kdr-shrink>
                <div class="form-text">Foto otomatis dikecilkan/dikompres. Maksimal 12 foto, 5 MB per foto.</div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="card-section-title mb-2">D. Tempat, Tanggal &amp; Tanda Tangan</div>
            <div class="row g-3 mb-3">
                <div class="col-md-4"><label class="form-label">Tempat</label><input type="text" name="handover_place" class="form-control" maxlength="60" value="<?= e($h('handover_place', 'Surabaya')) ?>"></div>
                <div class="col-md-4"><label class="form-label">Tanggal Serah Terima</label><input type="date" name="handover_date" class="form-control" value="<?= e($h('handover_date', $todayStr)) ?>"></div>
            </div>
            <?php $companyNameValue = $h('sign_company_name'); $borrowerLabel = 'PEMINJAM KENDARAAN'; require __DIR__ . '/_sign_pads.php'; ?>
        </div>
    </div>

    <div class="d-flex gap-2 justify-content-end mb-4">
        <a href="<?= route('kendaraan_pinjam') ?>" class="btn btn-outline-secondary">Batal</a>
        <button type="submit" class="btn btn-primary" <?= empty($vehicles) ? 'disabled' : '' ?>><i class="bi bi-save"></i> Simpan Peminjaman</button>
    </div>
</form>
<script src="<?= assetUrl('/assets/js/kendaraan.js') ?>"></script>
<script>
(function () {
    var sel = document.getElementById('kdrVehicle'), s = document.getElementById('kdrStart'), en = document.getElementById('kdrEnd');
    var VEH = <?= json_encode(array_column(array_map(fn($v) => ['id' => (int) $v['id'], 'type' => $v['vehicle_type'], 'plate' => $v['plate_number'], 'model' => Vehicle::modelLabel($v)], $vehicles), null, 'id'), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    function vehicle() {
        var o = VEH[sel.value] || {};
        document.getElementById('kdrType').value = o.type || '';
        document.getElementById('kdrPlate').value = o.plate || '';
        document.getElementById('kdrModel').value = o.model || '';
    }
    function period() {
        var out = '';
        if (s.value && en.value) {
            var d = Math.round((new Date(en.value) - new Date(s.value)) / 86400000) + 1;
            out = d >= 1 ? d + ' hari' : 'tanggal selesai lebih awal dari mulai';
        }
        document.getElementById('kdrPeriod').value = out;
    }
    sel.addEventListener('change', vehicle); s.addEventListener('change', function () { en.min = s.value; period(); }); en.addEventListener('change', period);
    vehicle(); period(); en.min = s.value;
    document.getElementById('kdrLoanForm').addEventListener('submit', function (e) {
        var f = this, msg = '';
        if (!f.vehicle_id.value) { msg = 'Pilih kendaraan terlebih dahulu.'; }
        else if (!f.borrower_name.value.trim()) { msg = 'Nama peminjam wajib diisi.'; }
        else if (!s.value || !en.value) { msg = 'Tanggal mulai dan selesai wajib diisi.'; }
        else if (en.value < s.value) { msg = 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.'; }
        else {
            for (var no = 1; no <= 25 && !msg; no++) {
                var radios = f.querySelectorAll('input[name="chk_cond[' + no + ']"]');
                if (!radios.length) { continue; }
                var val = '';
                radios.forEach(function (r) { if (r.checked) { val = r.value; } });
                var nameEl = f.querySelector('input[name="chk_name[' + no + ']"]');
                if (nameEl && !nameEl.value.trim() && !val) { continue; }
                if (!val) { msg = 'Checklist baris ' + no + ': pilih Baik atau Rusak.'; }
                else if (val === 'rusak' && !f.querySelector('input[name="chk_note[' + no + ']"]').value.trim()) { msg = 'Checklist baris ' + no + ': isi keterangan kerusakan.'; }
            }
        }
        if (msg) { e.preventDefault(); alert(msg); }
    });
})();
</script>
