<?php
/**
 * Detail satu project di Kalender Pembayaran: nominal kontrak, ringkasan, kalender setahun, riwayat pembayaran.
 * Variabel: $entry, $payments, $years (semua tahun otomatis), $sums
 */
$canCreate = can('payment_calendar', 'create');
$canEdit = can('payment_calendar', 'edit');
$canDelete = can('payment_calendar', 'delete');
$cid = (int) $entry['id'];
$contract = $entry['contract_amount'];
$paid = $entry['total_paid'];
$over = Money::cmp($paid, $contract) > 0;
$pct = Money::percent($paid, $contract);
$nf = fn($v) => number_format((float) $v, 2, '.', ',');
$remaining = Money::remaining($contract, $paid);
$excess = $over ? Money::sub($paid, $contract) : '0.00';
$yearSums = $sums[$cid] ?? [];
$jsonAttr = fn($a) => e(json_encode($a, JSON_UNESCAPED_UNICODE));
?>
<style>
    .pcal-sum .label { font-size: .75rem; color: #6b7280; }
    .pcal-sum .val { font-size: 1.25rem; font-weight: 700; white-space: nowrap; }
    @media (max-width: 575.98px) { .pcal-sum .val { font-size: .95rem; } }
    .pcal-months { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 6px; }
    .pcal-mcell { border: 1px solid #e3e8ef; border-radius: 8px; padding: .4rem .2rem; text-align: center; background: #fff; }
    .pcal-mcell .mn { font-size: .72rem; color: #6b7280; }
    .pcal-mcell .mv { font-weight: 700; color: #b8bec8; }
    .pcal-mcell.has { background: #e8f3ff; border-color: #b6d8ff; }
    .pcal-mcell.has .mv { color: #0b4f9c; }
    @media (max-width: 767.98px) { .pcal-months { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
</style>

<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <a href="<?= e(route('payment_calendar', 'index')) ?>" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Kembali ke Kalender</a>
        <h4 class="mb-0 mt-1"><?= e($entry['project_name']) ?></h4>
        <small class="text-muted"><?= e($entry['project_code']) ?><?= $entry['project_deleted_at'] ? ' &middot; <span class="text-danger">project sudah dihapus dari Master Project</span>' : '' ?><?= $entry['notes'] ? ' &middot; ' . e($entry['notes']) : '' ?></small>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if ($canEdit): ?>
            <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#pcalContractModal"><i class="bi bi-pencil-square"></i> Ubah Nominal Kontrak</button>
        <?php endif; ?>
        <?php if ($canCreate): ?>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#pcalPayModal" data-payment="{}"><i class="bi bi-plus-circle"></i> Tambah Pembayaran</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($over): ?>
    <div class="alert alert-danger py-2">
        <i class="bi bi-exclamation-triangle-fill"></i>
        Total pembayaran <strong>Rp <?= e($nf($paid)) ?></strong> melebihi nominal kontrak <strong>Rp <?= e($nf($contract)) ?></strong>
        (kelebihan Rp <?= e($nf($excess)) ?>). Nominal pembayaran tidak diubah otomatis &mdash; periksa kembali datanya.
    </div>
<?php endif; ?>

<div class="row g-3 mb-3 pcal-sum">
    <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body py-3">
        <div class="label">Nominal Kontrak</div><div class="val">Rp <?= e($nf($contract)) ?></div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body py-3">
        <div class="label">Total Dibayar</div><div class="val">Rp <?= e($nf($paid)) ?></div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body py-3">
        <div class="label">Persentase Terbayar</div><div class="val <?= $over ? 'text-danger' : '' ?>"><?= e($pct['text']) ?>%</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body py-3">
        <div class="label"><?= $over ? 'Kelebihan Bayar' : 'Sisa' ?></div><div class="val <?= $over ? 'text-danger' : '' ?>">Rp <?= e($nf($over ? $excess : $remaining)) ?></div></div></div></div>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="card-section-title mb-2">Persentase per Bulan <small class="text-muted fw-normal">(semua tahun otomatis)</small></div>
        <?php foreach (array_reverse($years) as $y): ?>
            <div class="small fw-semibold text-muted mt-2 mb-1"><?= (int) $y ?></div>
            <div class="pcal-months">
                <?php foreach (PaymentCalendar::MONTH_SHORT as $m => $label): ?>
                    <?php $txt = isset($yearSums[$y][$m]) ? PaymentCalendar::pctText($yearSums[$y][$m], $contract) : ''; ?>
                    <div class="pcal-mcell <?= $txt !== '' ? 'has' : '' ?>">
                        <div class="mn"><?= e($label) ?></div>
                        <div class="mv"><?= $txt !== '' ? e($txt) . '%' : '-' ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="card-section-title mb-2">Riwayat Pembayaran <small class="text-muted fw-normal">(<?= count($payments) ?> transaksi)</small></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Tanggal</th><th class="text-end">Nominal</th><th>Keterangan</th><th>Dicatat Oleh</th><?php if ($canEdit || $canDelete): ?><th class="text-end">Aksi</th><?php endif; ?></tr>
                </thead>
                <tbody>
                    <?php if (!$payments): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">Belum ada pembayaran.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($payments as $p): ?>
                        <tr>
                            <td><?= e(formatTanggal($p['payment_date'])) ?></td>
                            <td class="text-end"><?= e($nf($p['amount'])) ?></td>
                            <td><?= $p['notes'] !== null && $p['notes'] !== '' ? e($p['notes']) : '<span class="text-muted">-</span>' ?></td>
                            <td><?= e($p['created_by_name'] ?? '-') ?></td>
                            <?php if ($canEdit || $canDelete): ?>
                                <td class="text-end text-nowrap">
                                    <?php if ($canEdit): ?>
                                        <button type="button" class="btn btn-sm btn-outline-primary" title="Ubah" data-bs-toggle="modal" data-bs-target="#pcalPayModal"
                                                data-payment="<?= $jsonAttr(['id' => (int) $p['id'], 'date' => $p['payment_date'], 'amount' => $nf($p['amount']), 'notes' => $p['notes'] ?? '']) ?>"><i class="bi bi-pencil"></i></button>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <form method="POST" action="<?= e(route('payment_calendar', 'deletePayment')) ?>" class="d-inline pcal-confirm"
                                              data-message="<?= e('Hapus pembayaran Rp ' . $nf($p['amount']) . ' tanggal ' . formatTanggal($p['payment_date']) . '? Persentase kalender akan dihitung ulang.') ?>">
                                            <?= csrfField() ?><input type="hidden" name="payment_id" value="<?= (int) $p['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if ($payments): ?>
                    <tfoot><tr class="fw-semibold"><td>Total</td><td class="text-end"><?= e($nf($paid)) ?></td><td colspan="<?= ($canEdit || $canDelete) ? 3 : 2 ?>"></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
        <?php if ($canDelete && !$payments): ?>
            <form method="POST" action="<?= e(route('payment_calendar', 'remove')) ?>" class="mt-3 pcal-confirm"
                  data-message="<?= e('Keluarkan project ' . $entry['project_name'] . ' dari Kalender Pembayaran?') ?>">
                <?= csrfField() ?><input type="hidden" name="id" value="<?= $cid ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle"></i> Keluarkan Project dari Kalender</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($canEdit): ?>
<div class="modal fade" id="pcalContractModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <form method="POST" action="<?= e(route('payment_calendar', 'updateContract')) ?>">
            <?= csrfField() ?><input type="hidden" name="id" value="<?= $cid ?>">
            <div class="modal-header"><h5 class="modal-title">Ubah Nominal Kontrak</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Nominal Kontrak <span class="text-danger">*</span></label>
                    <input type="text" name="contract_amount" class="form-control text-end currency-input" inputmode="decimal" required value="<?= e($nf($contract)) ?>">
                    <div class="form-text">Persentase di kalender dihitung ulang dari nominal baru. Riwayat pembayaran tidak berubah.</div>
                </div>
                <div>
                    <label class="form-label">Catatan</label>
                    <input type="text" name="notes" class="form-control" maxlength="255" value="<?= e($entry['notes'] ?? '') ?>">
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button></div>
        </form>
    </div></div>
</div>
<?php endif; ?>

<?php if ($canCreate || $canEdit): ?>
<div class="modal fade" id="pcalPayModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <form method="POST" id="pcalPayForm" action="" data-store="<?= e(route('payment_calendar', 'storePayment')) ?>" data-update="<?= e(route('payment_calendar', 'updatePayment')) ?>">
            <?= csrfField() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="payment_id" value="0">
            <div class="modal-header"><h5 class="modal-title" id="pcalPayTitle">Tambah Pembayaran</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Tanggal Pembayaran <span class="text-danger">*</span></label>
                    <input type="date" name="payment_date" class="form-control" required min="2000-01-01" max="2100-12-31">
                </div>
                <div class="mb-3">
                    <label class="form-label">Nominal Pembayaran <span class="text-danger">*</span></label>
                    <input type="text" name="amount" class="form-control text-end currency-input" inputmode="decimal" required placeholder="0">
                    <div class="form-text" id="pcalPayHint"></div>
                </div>
                <div>
                    <label class="form-label">Keterangan</label>
                    <input type="text" name="notes" class="form-control" maxlength="255" placeholder="mis. Termin 1">
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button></div>
        </form>
    </div></div>
</div>
<script>
(function () {
    var modal = document.getElementById('pcalPayModal');
    var form = document.getElementById('pcalPayForm');
    var contract = <?= json_encode((float) $contract) ?>, paid = <?= json_encode((float) $paid) ?>;
    var editingAmount = 0;
    var hint = document.getElementById('pcalPayHint');
    function todayLocal() { var t = new Date(); return t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0') + '-' + String(t.getDate()).padStart(2, '0'); }
    function num(s) { return parseFloat(String(s || '').replace(/,/g, '')) || 0; }
    function fmt(n) { return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function updateHint() {
        var total = paid - editingAmount + num(form.elements.amount.value);
        if (num(form.elements.amount.value) > 0 && total > contract + 0.005) {
            hint.className = 'form-text text-danger';
            hint.textContent = 'Peringatan: total pembayaran jadi Rp ' + fmt(total) + ', melebihi nominal kontrak Rp ' + fmt(contract) + '. Tetap bisa disimpan.';
        } else {
            hint.className = 'form-text';
            hint.textContent = 'Total dibayar saat ini Rp ' + fmt(paid - editingAmount) + ' dari kontrak Rp ' + fmt(contract) + '.';
        }
    }
    modal.addEventListener('show.bs.modal', function (ev) {
        var d = {}; try { d = JSON.parse(ev.relatedTarget.getAttribute('data-payment') || '{}'); } catch (e) {}
        form.reset();
        form.action = d.id ? form.dataset.update : form.dataset.store;
        form.elements.payment_id.value = d.id || 0;
        form.elements.payment_date.value = d.date || todayLocal();
        form.elements.amount.value = d.amount || '';
        form.elements.notes.value = d.notes || '';
        editingAmount = d.id ? num(d.amount) : 0;
        document.getElementById('pcalPayTitle').textContent = d.id ? 'Ubah Pembayaran' : 'Tambah Pembayaran';
        updateHint();
    });
    form.elements.amount.addEventListener('input', updateHint);
})();
</script>
<?php endif; ?>
<script>
document.querySelectorAll('form.pcal-confirm').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.message || 'Lanjutkan?')) { e.preventDefault(); } });
});
</script>
