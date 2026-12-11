<?php
/** Menunggu Konfirmasi Impor. Variabel: $rows, $vehicles */
$labels = ['menunggu' => ['Menunggu', 'warning'], 'selesai' => ['Selesai', 'success'], 'diabaikan' => ['Diabaikan', 'secondary']];
$kindLabel = ['sheet_dokumen' => 'Sheet dokumen tidak konsisten', 'baris_duplikat' => 'Baris rekap kembar', 'baris_kendaraan' => 'Baris kendaraan'];
$waiting = count(array_filter($rows, fn($r) => $r['status'] === 'menunggu'));
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Menunggu Konfirmasi Impor</h4>
        <small class="text-muted">Data dari Excel yang tidak dihubungkan otomatis karena tidak konsisten. Tidak ada yang ditebak: pilih sendiri kendaraan tujuannya, atau abaikan.</small>
    </div>
    <a href="<?= route('kendaraan') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Data Kendaraan</a>
</div>
<?php if (!$rows): ?>
    <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5"><i class="bi bi-check2-circle fs-1 d-block mb-2"></i>Tidak ada data menunggu konfirmasi.</div></div>
<?php endif; ?>
<?php foreach ($rows as $r): [$stLabel, $stCls] = $labels[$r['status']] ?? [$r['status'], 'secondary']; $d = $r['data']; ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <div>
                <div class="fw-semibold"><?= e($r['title']) ?></div>
                <small class="text-muted"><?= e($kindLabel[$r['kind']] ?? $r['kind']) ?> &middot; <?= e($r['source_ref']) ?> &middot; impor <?= e(formatTanggal(substr((string) $r['imported_at'], 0, 10))) ?> (<?= e($r['source_file']) ?>)</small>
            </div>
            <span class="badge bg-<?= e($stCls) ?>"><?= e($stLabel) ?></span>
        </div>
        <div class="alert alert-warning py-2 small mb-2"><i class="bi bi-exclamation-triangle"></i> <?= e($r['reason']) ?></div>

        <?php if ($r['kind'] === 'sheet_dokumen'): ?>
            <div class="small text-muted mb-1">Isi sheet: <?= e($d['name'] ?? '-') ?> &middot; No. Polisi isi <?= e($d['plate'] ?? '-') ?> &middot; pemilik <?= e($d['owner'] ?? '-') ?></div>
            <ol class="small mb-2"><?php foreach (($d['docs'] ?? []) as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ol>
        <?php elseif ($r['kind'] === 'baris_duplikat'): ?>
            <div class="small mb-2"><?= count($d['rows'] ?? []) ?> baris rekap dengan No. Polisi <strong><?= e($d['plate'] ?? '') ?></strong> (nomor urut Excel: <?= e(implode(', ', array_map(fn($x) => $x['no'], $d['rows'] ?? []))) ?>). Hanya satu kendaraan yang dibuat. Bila ternyata beberapa unit berbeda, tambahkan manual lewat Tambah Kendaraan dengan nopol/identitas yang benar.</div>
        <?php endif; ?>

        <?php if ($r['status'] === 'menunggu'): ?>
            <form method="POST" action="<?= e(route('kendaraan', 'resolvePending')) ?>" class="row g-2 align-items-end kdr-confirm" data-message="Proses data ini sesuai pilihan?">
                <?= csrfField() ?><input type="hidden" name="pending_id" value="<?= (int) $r['id'] ?>">
                <?php if ($r['kind'] === 'sheet_dokumen'): ?>
                    <div class="col-12 col-md-5">
                        <label class="form-label small text-muted mb-1">Hubungkan dokumen ke kendaraan</label>
                        <select name="vehicle_id" class="form-select form-select-sm"><option value="">-- pilih kendaraan --</option>
                            <?php foreach ($vehicles as $v): ?><option value="<?= (int) $v['id'] ?>"><?= e(Vehicle::optionLabel($v)) ?><?= !empty($v['owner_name']) ? ' - ' . e($v['owner_name']) : '' ?></option><?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="col-12 col-md-4"><label class="form-label small text-muted mb-1">Catatan (opsional)</label><input type="text" name="note" class="form-control form-control-sm" maxlength="400"></div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <?php if ($r['kind'] === 'sheet_dokumen'): ?><button type="submit" name="act" value="link" class="btn btn-sm btn-primary flex-fill">Hubungkan</button><?php else: ?><button type="submit" name="act" value="ack" class="btn btn-sm btn-primary flex-fill">Sudah Benar</button><?php endif; ?>
                    <button type="submit" name="act" value="ignore" class="btn btn-sm btn-outline-secondary flex-fill">Abaikan</button>
                </div>
            </form>
        <?php else: ?>
            <div class="small text-muted"><?= e($r['resolved_note'] ?: '') ?><?= $r['resolved_at'] ? ' (' . e($r['resolved_at']) . ')' : '' ?></div>
        <?php endif; ?>
    </div></div>
<?php endforeach; ?>
<script>
document.querySelectorAll('form.kdr-confirm').forEach(function (f) {
    f.addEventListener('submit', function (e) {
        var sub = e.submitter, act = sub ? sub.value : '';
        if (act === 'link') { var sel = f.elements.vehicle_id; if (sel && !sel.value) { e.preventDefault(); window.alert('Pilih kendaraan tujuan terlebih dahulu.'); return; } }
        if (!window.confirm(act === 'ignore' ? 'Abaikan data ini? Tidak ada yang dihubungkan ke kendaraan.' : (f.dataset.message || 'Lanjutkan?'))) { e.preventDefault(); }
    });
});
</script>
