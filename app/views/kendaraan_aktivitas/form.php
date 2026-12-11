<?php
/**
 * Form Tambah/Ubah Aktivitas -- SATU form, isi berubah mengikuti Kategori Aktivitas (tanpa pindah halaman).
 * Tiga <fieldset data-cat> (servis | perpanjangan | serah_terima); yang tidak aktif ber-atribut disabled+hidden sehingga
 * field-nya tidak ikut terkirim (kendaraan-aktivitas.js mengelola pergantian + konfirmasi bila sudah ada isian).
 * Variabel: $mode, $a, $posted, $vehicles, $vehicleMap, $s, $items, $photos, $r, $h, $files
 */
$isEdit = $mode === 'edit';
$P = $posted;
$cat = $isEdit ? $a['category'] : (is_string($P['category'] ?? null) && isset(VehicleActivity::CATEGORIES[$P['category']]) ? $P['category'] : '');
$vehicleSel = $isEdit ? (int) $a['vehicle_id'] : (int) ($P['vehicle_id'] ?? 0);
$today = date('Y-m-d');
/** nilai awal field: kiriman (bila ada) > data tersimpan > default */
$g = function (string $post, ?array $src, string $col, $def = '') use ($P) {
    if ($P !== null && array_key_exists($post, $P)) {
        return is_string($P[$post]) ? $P[$post] : $def;
    }
    $v = $src[$col] ?? null;
    return ($v === null || $v === '') ? $def : (string) $v;
};
$action = $isEdit ? route('kendaraan_aktivitas', 'update', ['id' => (int) $a['id']]) : route('kendaraan_aktivitas', 'store');
$back = $isEdit ? route('kendaraan_aktivitas', 'detail', ['id' => (int) $a['id']]) : route('kendaraan_aktivitas');
$sec = fn(string $c) => $cat === $c ? '' : ' disabled hidden';
$costText = function (array $it): string {
    if (isset($it['part_cost_raw'])) { return (string) $it['part_cost_raw']; }
    return ($it['cost'] === '' || $it['cost'] === null) ? '' : rtrim(rtrim(number_format((float) $it['cost'], 2, '.', ','), '0'), '.');
};
$qtyText = fn(array $it): string => rtrim(rtrim(number_format((float) ($it['qty'] ?? 1), 2, '.', ''), '0'), '.');
$rows = $items ?: [['part_name' => '', 'qty' => 1, 'cost' => '', 'part_cost_raw' => '']];
$docKinds = VehicleHandover::DOC_KINDS;
$amt = fn(string $v): string => (is_numeric($v) && (float) $v > 0 && $P === null) ? rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.') : ((is_numeric($v) && (float) $v == 0 && $P === null) ? '' : $v);
$lockRn = $isEdit ? ' disabled' : ''; // perpanjangan: jenis & tanggal terkunci saat ubah
?>
<link rel="stylesheet" href="<?= assetUrl('/assets/css/kendaraan.css') ?>">
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0"><?= $isEdit ? 'Ubah Aktivitas ' . e(VehicleActivity::code($a)) : 'Tambah Aktivitas' ?></h4>
        <small class="text-muted">Pilih kategori aktivitas, lalu isian di bawahnya menyesuaikan.</small>
    </div>
    <a href="<?= e($back) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
</div>

<form method="POST" action="<?= e($action) ?>" enctype="multipart/form-data" id="kdrActForm" novalidate data-edit="<?= $isEdit ? '1' : '0' ?>">
    <?= csrfField() ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="row g-3">
            <div class="col-md-5">
                <label class="form-label fw-semibold">Kategori Aktivitas <span class="text-danger">*</span></label>
                <?php if ($isEdit): ?>
                    <input type="text" class="form-control" readonly value="<?= e(VehicleActivity::categoryLabel($cat)) ?>">
                    <div class="form-text">Kategori tidak dapat diubah. Buat aktivitas baru bila kategorinya berbeda.</div>
                <?php else: ?>
                    <select name="category" id="kdrCat" class="form-select" data-no-search required>
                        <option value="">-- Pilih kategori aktivitas --</option>
                        <?php foreach (VehicleActivity::CATEGORIES as $k => $l): ?><option value="<?= e($k) ?>" <?= $cat === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
            <div class="col-md-4 kdr-act-common"<?= $cat === '' ? ' hidden' : '' ?>>
                <label class="form-label">Kendaraan <span class="text-danger">*</span></label>
                <?php if ($isEdit): ?>
                    <input type="text" class="form-control" readonly value="<?= e($a['plate_number'] . ' - ' . (Vehicle::modelLabel($a) ?: $a['vehicle_type'])) ?>">
                <?php else: ?>
                    <select name="vehicle_id" id="kdrActVehicle" class="form-select">
                        <option value="">-- Pilih kendaraan --</option>
                        <?php foreach ($vehicles as $v): ?><option value="<?= (int) $v['id'] ?>" <?= $vehicleSel === (int) $v['id'] ? 'selected' : '' ?>><?= e(Vehicle::optionLabel($v)) ?> &mdash; <?= e(Vehicle::statusLabel($v['status'])) ?></option><?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
            <div class="col-md-3 kdr-act-common"<?= $cat === '' ? ' hidden' : '' ?>>
                <label class="form-label">No. Polisi</label>
                <input type="text" id="kdrActPlate" class="form-control" readonly value="<?= $isEdit ? e($a['plate_number']) : '' ?>">
            </div>
        </div>
    </div></div>

    <div id="kdrActEmpty" class="text-muted text-center py-4"<?= $cat !== '' ? ' hidden' : '' ?>><i class="bi bi-arrow-up-circle fs-3 d-block mb-1"></i>Pilih kategori aktivitas di atas untuk menampilkan isian.</div>

    <!-- ================= SERVIS KENDARAAN ================= -->
    <fieldset data-cat="servis" class="kdr-sec border-0 p-0 m-0"<?= $sec('servis') ?>>
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="card-section-title mb-2">Data Servis</div>
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label">Tanggal Servis <span class="text-danger">*</span></label><input type="date" name="sv_date" class="form-control" data-default="<?= e($today) ?>" value="<?= e($g('sv_date', $s, 'service_date', $today)) ?>"></div>
                <div class="col-md-4">
                    <label class="form-label">Jenis Servis <span class="text-danger">*</span></label>
                    <input type="text" name="sv_type" class="form-control" list="kdrSvcTypes" maxlength="80" value="<?= e($g('sv_type', $s, 'service_type')) ?>" placeholder="mis. Servis Berkala">
                    <datalist id="kdrSvcTypes"><?php foreach (VehicleService::SERVICE_TYPES as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
                </div>
                <div class="col-md-4"><label class="form-label">Nama Bengkel</label><input type="text" name="sv_workshop" class="form-control" maxlength="120" value="<?= e($g('sv_workshop', $s, 'workshop')) ?>"></div>
                <div class="col-md-4"><label class="form-label">Kilometer (opsional)</label><input type="text" name="sv_km" class="form-control" inputmode="numeric" maxlength="9" value="<?= e($g('sv_km', $s, 'odometer_km')) ?>"></div>
                <div class="col-md-4">
                    <label class="form-label">Status Servis</label>
                    <select name="sv_status" id="kdrSvcStatus" class="form-select" data-no-search data-default="selesai">
                        <?php $st = $g('sv_status', $s, 'status', 'selesai'); ?>
                        <option value="selesai" <?= $st === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                        <option value="proses" <?= $st === 'proses' ? 'selected' : '' ?>>Sedang diproses (kendaraan jadi Sedang Servis)</option>
                    </select>
                </div>
                <div class="col-md-4" id="kdrFinWrap"><label class="form-label">Tanggal Selesai</label><input type="date" name="sv_finished" class="form-control" value="<?= e($g('sv_finished', $s, 'finished_date')) ?>"><div class="form-text">Kosong = sama dengan tanggal servis.</div></div>
                <div class="col-12"><label class="form-label">Deskripsi Pekerjaan / Keluhan</label><textarea name="sv_desc" class="form-control" rows="2" maxlength="3000"><?= e($g('sv_desc', $s, 'description')) ?></textarea></div>
            </div>
        </div></div>

        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="card-section-title mb-0">Spare Part / Komponen yang Diganti &amp; Biaya</div>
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
                            <td data-label="Jumlah"><input type="text" name="part_qty[]" class="form-control form-control-sm text-end" inputmode="decimal" data-default="1" value="<?= e($qtyText($it)) ?>"></td>
                            <td data-label="Biaya (Rp)"><input type="text" name="part_cost[]" class="form-control form-control-sm text-end currency-input kdr-cost" inputmode="decimal" placeholder="0" value="<?= e($costText($it)) ?>"></td>
                            <td data-label="" class="text-center"><button type="button" class="btn btn-sm btn-outline-danger kdr-del-part" title="Hapus baris"><i class="bi bi-trash"></i></button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr class="table-light fw-semibold"><td colspan="3" class="text-end">Total Biaya Servis</td><td class="text-end" id="kdrTotal">Rp 0</td><td></td></tr></tfoot>
                </table>
            </div>
            <div class="mt-3"><label class="form-label">Keterangan</label><textarea name="sv_notes" class="form-control" rows="2" maxlength="2000"><?= e($g('sv_notes', $s, 'notes')) ?></textarea></div>
        </div></div>

        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="card-section-title mb-2">Bukti Foto</div>
            <?php if ($isEdit && $photos): ?>
                <div class="kdr-gallery mb-3">
                    <?php foreach ($photos as $ph): $isPdf = str_ends_with($ph['file_path'], '.pdf'); ?>
                        <div class="text-center">
                            <a href="<?= e(fileUrl($ph['file_path'])) ?>" target="_blank"><?= $isPdf ? '<span class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf"></i> PDF</span>' : '<img src="' . e(fileUrl($ph['file_path'])) . '" alt="Foto servis">' ?></a>
                            <div class="cap"><?= e(KendaraanAktivitasController::KIND_LABELS[$ph['kind']] ?? $ph['kind']) ?></div>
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
            <div class="form-text mt-2">Boleh memilih beberapa foto sekaligus pada tiap kolom. Foto dikecilkan otomatis (maks. 12 berkas per kolom, 5 MB per berkas).</div>
        </div></div>
    </fieldset>

    <!-- ================= PERPANJANGAN SURAT / PAJAK ================= -->
    <fieldset data-cat="perpanjangan" class="kdr-sec border-0 p-0 m-0"<?= $sec('perpanjangan') ?>>
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="card-section-title mb-2">Data Perpanjangan</div>
            <?php if ($isEdit): ?><div class="alert alert-info py-2 small">Jenis dokumen dan tanggal tidak dapat diubah karena sudah memperbarui masa berlaku di Data Kendaraan. Nominal, keterangan, dan berkas masih bisa diubah.</div><?php endif; ?>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Jenis Dokumen <span class="text-danger">*</span></label>
                    <?php $dt = $g('rn_doc_type', $r, 'doc_type', 'pajak_tahunan'); ?>
                    <select name="rn_doc_type" id="kdrRnType" class="form-select" data-no-search data-default="pajak_tahunan"<?= $lockRn ?>>
                        <?php foreach (Vehicle::DOC_TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $dt === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4" id="kdrRnLabelWrap"><label class="form-label">Nama Dokumen <span class="text-danger">*</span></label><input type="text" name="rn_doc_label" class="form-control" maxlength="80" placeholder="mis. KIR / Asuransi" value="<?= e($g('rn_doc_label', $r, 'doc_label')) ?>"<?= $lockRn ?>></div>
                <div class="col-md-4"><label class="form-label">Tanggal Pengurusan <span class="text-danger">*</span></label><input type="date" name="rn_paid_date" class="form-control" data-default="<?= e($today) ?>" value="<?= e($g('rn_paid_date', $r, 'paid_date', $today)) ?>"<?= $lockRn ?>></div>
                <div class="col-md-4"><label class="form-label">Masa Berlaku Lama</label><input type="date" name="rn_prev_expiry" id="kdrRnPrev" class="form-control" value="<?= e($g('rn_prev_expiry', $r, 'prev_expiry_date')) ?>"<?= $lockRn ?>><?php if (!$isEdit): ?><div class="form-text">Terisi otomatis dari Data Kendaraan.</div><?php endif; ?></div>
                <div class="col-md-4"><label class="form-label">Masa Berlaku Terbaru <span class="text-danger">*</span></label><input type="date" name="rn_new_expiry" id="kdrRnNew" class="form-control" value="<?= e($g('rn_new_expiry', $r, 'new_expiry_date')) ?>"<?= $lockRn ?>></div>
                <div class="col-md-4"><label class="form-label">Nominal (Rp)</label><input type="text" name="rn_amount" class="form-control text-end currency-input" inputmode="decimal" placeholder="0" value="<?= e($amt($g('rn_amount', $r, 'amount'))) ?>"></div>
                <div class="col-12"><label class="form-label">Keterangan</label><input type="text" name="rn_notes" class="form-control" maxlength="500" value="<?= e($g('rn_notes', $r, 'notes')) ?>"></div>
                <div class="col-md-6">
                    <label class="form-label">Bukti Pembayaran (foto / PDF)</label>
                    <?php if ($isEdit && !empty($r['proof_file'])): ?><div class="small mb-1"><a href="<?= e(fileUrl($r['proof_file'])) ?>" target="_blank"><i class="bi bi-paperclip"></i> Berkas saat ini</a> &mdash; unggah baru untuk mengganti.</div><?php endif; ?>
                    <input type="file" name="rn_proof" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf" data-kdr-shrink>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Dokumen Terbaru (STNK / pajak baru, jika ada)</label>
                    <?php if ($isEdit && !empty($r['new_doc_file'])): ?><div class="small mb-1"><a href="<?= e(fileUrl($r['new_doc_file'])) ?>" target="_blank"><i class="bi bi-paperclip"></i> Berkas saat ini</a> &mdash; unggah baru untuk mengganti.</div><?php endif; ?>
                    <input type="file" name="rn_new_doc" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf" data-kdr-shrink>
                </div>
            </div>
        </div></div>
    </fieldset>

    <!-- ================= SERAH TERIMA SURAT ================= -->
    <fieldset data-cat="serah_terima" class="kdr-sec border-0 p-0 m-0"<?= $sec('serah_terima') ?>>
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="card-section-title mb-2">Data Serah Terima Dokumen</div>
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label">Tanggal Serah Terima <span class="text-danger">*</span></label><input type="date" name="ho_date" class="form-control" data-default="<?= e($today) ?>" value="<?= e($g('ho_date', $h, 'handover_date', $today)) ?>"></div>
                <div class="col-md-4">
                    <label class="form-label">Jenis Dokumen <span class="text-danger">*</span></label>
                    <input type="text" name="ho_doc_type" class="form-control" list="kdrHoKinds" maxlength="60" placeholder="mis. STNK / BPKB / KIR" value="<?= e($g('ho_doc_type', $h, 'doc_type')) ?>">
                    <datalist id="kdrHoKinds"><?php foreach ($docKinds as $k): ?><option value="<?= e($k) ?>"><?php endforeach; ?></datalist>
                </div>
                <div class="col-md-4"><label class="form-label">Nama Dokumen <span class="text-danger">*</span></label><input type="text" name="ho_doc_name" class="form-control" maxlength="200" placeholder="mis. Kartu Uji Berkala Kendaraan Bermotor" value="<?= e($g('ho_doc_name', $h, 'doc_name')) ?>"></div>
                <div class="col-md-4"><label class="form-label">Nomor Dokumen</label><input type="text" name="ho_doc_number" class="form-control" maxlength="100" value="<?= e($g('ho_doc_number', $h, 'doc_number')) ?>"></div>
                <div class="col-md-4">
                    <label class="form-label">Status Dokumen <span class="text-danger">*</span></label>
                    <?php $df = $g('ho_doc_form', $h, 'doc_form', 'asli'); ?>
                    <select name="ho_doc_form" class="form-select" data-no-search data-default="asli">
                        <?php foreach (VehicleHandover::FORMS as $k => $l): ?><option value="<?= e($k) ?>" <?= $df === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4"></div>
                <div class="col-md-6"><label class="form-label">Pihak yang Menyerahkan <span class="text-danger">*</span></label><input type="text" name="ho_from" class="form-control" maxlength="150" value="<?= e($g('ho_from', $h, 'from_party')) ?>"></div>
                <div class="col-md-6"><label class="form-label">Pihak yang Menerima <span class="text-danger">*</span></label><input type="text" name="ho_to" class="form-control" maxlength="150" value="<?= e($g('ho_to', $h, 'to_party')) ?>"></div>
                <div class="col-12"><label class="form-label">Tujuan Penyerahan <span class="text-danger">*</span></label><input type="text" name="ho_purpose" class="form-control" maxlength="255" placeholder="mis. Perpanjangan KIR" value="<?= e($g('ho_purpose', $h, 'purpose')) ?>"></div>
                <div class="col-12"><label class="form-label">Keterangan</label><textarea name="ho_notes" class="form-control" rows="2" maxlength="2000"><?= e($g('ho_notes', $h, 'notes')) ?></textarea></div>
                <div class="col-12">
                    <label class="form-label">Bukti Dokumen (foto / PDF, boleh beberapa)</label>
                    <?php if ($isEdit && $files): ?>
                        <div class="kdr-gallery mb-2">
                            <?php foreach ($files as $f): $isPdf = str_ends_with($f['file_path'], '.pdf'); ?>
                                <div class="text-center">
                                    <a href="<?= e(fileUrl($f['file_path'])) ?>" target="_blank"><?= $isPdf ? '<span class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf"></i> PDF</span>' : '<img src="' . e(fileUrl($f['file_path'])) . '" alt="Bukti dokumen">' ?></a>
                                    <label class="small text-danger d-block"><input type="checkbox" name="del_att[]" value="<?= (int) $f['id'] ?>"> hapus</label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <input type="file" name="ho_proofs[]" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf" multiple data-kdr-shrink>
                </div>
            </div>
        </div></div>
    </fieldset>

    <div class="d-flex gap-2 justify-content-end mb-4" id="kdrActButtons"<?= $cat === '' ? ' hidden' : '' ?>>
        <a href="<?= e($back) ?>" class="btn btn-outline-secondary">Batal</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Simpan Aktivitas</button>
    </div>
</form>
<script>window.KDR_ACT = { vehicles: <?= json_encode($vehicleMap, JSON_HEX_TAG | JSON_HEX_AMP) ?>, edit: <?= $isEdit ? 'true' : 'false' ?> };</script>
<script src="<?= assetUrl('/assets/js/kendaraan.js') ?>"></script>
<script src="<?= assetUrl('/assets/js/kendaraan-aktivitas.js') ?>"></script>
