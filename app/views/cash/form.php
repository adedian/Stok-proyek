<?php
/** @var string $mode @var array|null $cash @var array $items @var array $categories @var array $picOptions
 *  @var array $projects @var array $units @var array $rekeningOptions
 *  @var bool $kasProjectGated @var bool $kasProjectRequired */
$isEdit = $mode === 'edit';
$actionUrl = $isEdit ? 'update' : 'store';
$val = static fn(string $k, $d = '') => e($cash[$k] ?? $d);
$curPic = $cash['pic'] ?? '';
$noBuktiPreview = $noBuktiPreview ?? ($cash['no_bukti'] ?? '');
// Partial baris memakai $cashCategories / $units / $projects.
$cashCategories = $categories;
$rekeningOptions = $rekeningOptions ?? [];
$kasProjectGated = $kasProjectGated ?? false;
$kasProjectRequired = $kasProjectRequired ?? false;
$curProjectId = $cash['project_id'] ?? '';
$curRekeningId = $cash['rekening_id'] ?? '';
?>
<style>
/* Rincian item Kas: di layar sempit (<768px) tiap baris jadi kartu bertumpuk,
   bukan tabel yang meluber ke samping. Hanya menyasar #itemTable form ini --
   tidak menyentuh CSS/tabel modul lain. */
@media (max-width: 767.98px) {
    .rincian-head { align-items: flex-start !important; }
    .rincian-head > #btnAddItem { flex: 1 1 100%; }

    #itemTable { border: 0; }
    #itemTable thead { display: none; }
    #itemTable tbody, #itemTable tfoot,
    #itemTable tr.item-row, #itemTable tfoot tr { display: block; width: 100%; }

    #itemTable tr.item-row {
        position: relative;
        border: 1px solid #dee2e6;
        border-radius: .5rem;
        padding: .6rem .75rem .75rem;
        margin-bottom: .625rem;
        background: #fff;
    }
    #itemTable tr.item-row > td {
        display: block;
        width: 100% !important;
        border: 0;
        padding: .4rem 0 0;
        text-align: left !important;
    }
    #itemTable tr.item-row > td::before {
        content: attr(data-label);
        display: block;
        font-size: .7rem;
        font-weight: 600;
        letter-spacing: .02em;
        text-transform: uppercase;
        color: #6c757d;
        margin-bottom: .15rem;
    }
    /* Kolom stok yang tidak berlaku untuk kategori baris ini (Project/Supplier/
       Satuan pada baris non-stok) -- sembunyikan seluruh selnya di mobile
       supaya kartu tidak penuh label "-". Di desktop sel tetap ada demi
       kesejajaran kolom tabel. */
    #itemTable tr.item-row > td.cell-na { display: none; }

    #itemTable tr.item-row > td.subtotal-cell { font-weight: 600; }
    #itemTable tr.item-row > td.cell-remove { padding-top: .6rem; }
    #itemTable tr.item-row > td.cell-remove::before { content: none; }
    #itemTable tr.item-row > td.cell-remove .btn-remove-row { width: 100%; }

    #itemTable tfoot td { display: block; border: 0; padding: 0; text-align: left !important; }
    #itemTable tfoot td:empty { display: none; }
    #itemTable tfoot tr {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        border-top: 2px solid #dee2e6;
        margin-top: .25rem;
        padding-top: .6rem;
    }
}
</style>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><?= $isEdit ? 'Edit' : 'Tambah' ?> Kas</h4>
    <div class="d-flex gap-2">
        <?php if ($isEdit && can('cash', 'create')): ?>
            <a href="<?= BASE_URL ?>/cash/create" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Tambah Kas</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/cash" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
    </div>
</div>

<?php if ($isEdit && ($cash['validation_status'] ?? '') === 'ditolak'): ?>
    <div class="alert alert-danger d-flex gap-2 align-items-start" role="alert">
        <i class="bi bi-x-octagon-fill fs-5 flex-shrink-0"></i>
        <div>
            <div class="fw-semibold">
                Transaksi ini DITOLAK
                <?php if (!empty($cash['validated_by_name'])): ?>oleh <?= e($cash['validated_by_name']) ?><?php endif; ?>
                <?php if (!empty($cash['validated_at'])): ?> &middot; <?= formatTanggal($cash['validated_at']) ?><?php endif; ?>
            </div>
            <?php if (!empty($cash['validation_note'])): ?>
                <div class="mt-1">Alasan: <em>&ldquo;<?= e($cash['validation_note']) ?>&rdquo;</em></div>
            <?php endif; ?>
            <div class="small text-danger-emphasis mt-1">
                Perbaiki sesuai catatan di atas, lalu simpan &mdash; status otomatis kembali ke <strong>Menunggu</strong> untuk divalidasi ulang.
            </div>
        </div>
    </div>
<?php endif; ?>

<form method="POST" action="<?= BASE_URL ?>/index.php?module=cash&action=<?= $actionUrl ?>" id="cashForm" enctype="multipart/form-data">
    <?= csrfField() ?>
    <?php if ($isEdit): ?>
        <input type="hidden" name="id" value="<?= (int) $cash['id'] ?>">
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Tanggal <span class="text-danger">*</span></label>
                    <input type="date" name="trx_date" class="form-control"
                           value="<?= $val('trx_date', date('Y-m-d')) ?>" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label">PIC <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <select name="pic" id="cash_pic" class="form-select" required>
                            <option value="">-- Pilih PIC --</option>
                            <?php foreach ($picOptions as $p): ?>
                                <option value="<?= e($p) ?>" <?= $curPic === $p ? 'selected' : '' ?>><?= e($p) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#modalQuickAddPic" title="Tambah PIC Cepat">
                            <i class="bi bi-plus-lg"></i>
                        </button>
                    </div>
                    <div class="form-text">Sumber: Master Data &rarr; PIC Kas.</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label">No Bukti</label>
                    <input type="text" id="cash_no_bukti" class="form-control bg-light"
                           value="<?= e($noBuktiPreview) ?>"
                           placeholder="<?= $isEdit ? '' : 'otomatis saat disimpan' ?>" readonly>
                    <div class="form-text" id="cash_no_bukti_hint">
                        <?php if ($isEdit): ?>
                            Nomor tidak berubah saat transaksi diedit.
                        <?php else: ?>
                            Dibuat otomatis mengikuti <strong>Prefix Kas</strong> milik PIC yang dipilih.
                        <?php endif; ?>
                    </div>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Mutasi <span class="text-danger">*</span></label>
                    <select name="mutasi" class="form-select" required>
                        <option value="">-- Pilih --</option>
                        <option value="masuk"  <?= ($cash['mutasi'] ?? '') === 'masuk' ? 'selected' : '' ?>>Masuk</option>
                        <option value="keluar" <?= ($cash['mutasi'] ?? '') === 'keluar' ? 'selected' : '' ?>>Keluar</option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Project<?= $kasProjectRequired ? ' <span class="text-danger">*</span>' : '' ?></label>
                    <select name="project_id" class="form-select" <?= $kasProjectRequired ? 'required' : '' ?>>
                        <option value="">-- <?= $kasProjectRequired ? 'Pilih Project' : 'Tanpa Project' ?> --</option>
                        <?php foreach ($projects as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= (string) $curProjectId === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['project_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($kasProjectGated): ?>
                        <div class="form-text">
                            Hanya Project yang diberikan akses ke akun Anda.
                            <?= !$kasProjectRequired ? ' Kosongkan untuk mencatat sebagai Kas Purchase (tanpa Project).' : '' ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Rekening</label>
                    <select name="rekening_id" class="form-select">
                        <option value="">-- Tanpa Rekening --</option>
                        <?php foreach ($rekeningOptions as $r): ?>
                            <option value="<?= (int) $r['id'] ?>" <?= (string) $curRekeningId === (string) $r['id'] ? 'selected' : '' ?>><?= e($r['nama_rekening']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Opsional. Sumber: Master Data &rarr; Master Rekening.</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="cash_proof_file">Bukti Foto</label>
                    <input type="file" name="proof_file" id="cash_proof_file" class="form-control"
                           accept="image/jpeg,image/png,image/webp,application/pdf">
                    <div class="form-text">
                        Opsional. Foto nota/kwitansi atau PDF &mdash; JPG, PNG, WEBP, atau PDF, maks. 5 MB
                        (di HP bisa langsung ambil foto dari kamera).
                    </div>
                    <div id="cash_proof_preview" class="mt-2 d-none">
                        <img src="" alt="Pratinjau bukti" class="img-thumbnail" style="max-height:140px;">
                    </div>
                    <?php if ($isEdit && !empty($cash['proof_file'])): ?>
                        <?php $curProofUrl = fileUrl($cash['proof_file']); ?>
                        <?php $curProofIsPdf = strtolower(pathinfo($cash['proof_file'], PATHINFO_EXTENSION)) === 'pdf'; ?>
                        <div class="mt-2 p-2 border rounded bg-light small">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <i class="bi bi-paperclip"></i>
                                <span>Bukti saat ini:</span>
                                <a href="<?= e($curProofUrl) ?>" target="_blank" rel="noopener">
                                    <?= $curProofIsPdf ? 'lihat PDF' : 'lihat foto' ?>
                                </a>
                            </div>
                            <?php if (!$curProofIsPdf): ?>
                                <a href="<?= e($curProofUrl) ?>" target="_blank" rel="noopener">
                                    <img src="<?= e($curProofUrl) ?>" alt="Bukti saat ini" class="img-thumbnail mt-2" style="max-height:120px;">
                                </a>
                            <?php endif; ?>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" name="remove_proof" value="1" id="cash_remove_proof">
                                <label class="form-check-label" for="cash_remove_proof">Hapus bukti ini</label>
                            </div>
                            <div class="text-muted mt-1">Pilih file baru di atas untuk mengganti bukti.</div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2 rincian-head">
                <h6 class="mb-0">Rincian</h6>
                <button type="button" id="btnAddItem" data-inline-add="#itemTableBody" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-plus-circle"></i> Tambah Baris
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle" id="itemTable">
                    <thead class="table-light">
                        <tr>
                            <th>Uraian</th>
                            <th>Kategori</th>
                            <th>Barang</th>
                            <th>Project</th>
                            <th>Supplier</th>
                            <th>Satuan</th>
                            <th>Qty</th>
                            <th>Harga Satuan (Rp)</th>
                            <th class="text-end">Jumlah</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="itemTableBody">
                        <?php if (!empty($items)): ?>
                            <?php foreach ($items as $item): ?>
                                <?php include ROOT_PATH . '/app/views/cash/_item_row.php'; ?>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <?php $item = null; include ROOT_PATH . '/app/views/cash/_item_row.php'; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="8" class="text-end fw-bold">Total Nominal</td>
                            <td class="text-end fw-bold" id="grandTotal">Rp 0.00</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button>
        <a href="<?= BASE_URL ?>/cash" class="btn btn-light border">Batal</a>
    </div>
</form>

<?php require ROOT_PATH . '/app/views/partials/quick_add_pic_modal.php'; ?>
<?php if (canQuickAdd('item')): ?>
    <?php $itemCategories = $itemCategories ?? []; ?>
    <?php require ROOT_PATH . '/app/views/partials/quick_add_item_modal.php'; ?>
<?php endif; ?>
<?php if (canQuickAdd('project')): ?>
    <?php $quickAddProjectDynamic = true; ?>
    <?php require ROOT_PATH . '/app/views/partials/quick_add_project_modal.php'; ?>
<?php endif; ?>

<script>
(function () {
    const tableBody = document.getElementById('itemTableBody');
    const btnAddItem = document.getElementById('btnAddItem');
    const grandTotalEl = document.getElementById('grandTotal');
    let rowIndex = tableBody.querySelectorAll('.item-row').length;

    function formatRupiah(num) {
        return 'Rp ' + Number(num || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function recalcRow(row) {
        const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
        const price = parseFloat((row.querySelector('.price-input').value || '').replace(/,/g, '')) || 0;
        const subtotal = qty * price;
        row.querySelector('.subtotal-cell').textContent = formatRupiah(subtotal);
        return subtotal;
    }
    function recalcAll() {
        let total = 0;
        tableBody.querySelectorAll('.item-row').forEach(function (row) { total += recalcRow(row); });
        grandTotalEl.textContent = formatRupiah(total);
    }

    // Aktifkan/matikan satu field stok + placeholder "—" pendampingnya.
    function setField(field, na, on, req) {
        if (!field) return;
        field.disabled = !on;
        field.required = !!(on && req);
        field.classList.toggle('d-none', !on);
        if (!on) field.value = '';
        if (na) na.classList.toggle('d-none', on);
        const cell = field.closest('td');
        if (cell) cell.classList.toggle('cell-na', !on);
        // Field select (mis. Satuan) yang sudah di-enhance Choices.js (searchable-select.js)
        // punya salinan state sendiri -- .disabled native yang diubah langsung di atas
        // TIDAK otomatis kelihatan di widget-nya (dropdown jadi tidak bisa dibuka walau
        // terlihat aktif). Resync supaya widget ikut mode enabled/disabled yang benar.
        if (field.tagName === 'SELECT' && window.resyncSearchableSelect) {
            window.resyncSearchableSelect(field);
        }
    }

    // Barang picker (select + tombol "+") pakai wrapper .barang-wrap -- tombol
    // ikut sembunyi. Nilai id disalin ke hidden .barang-id-input.
    function setBarang(row, on) {
        const wrap = row.querySelector('.barang-wrap');
        const sel = row.querySelector('.barang-select');
        const na = row.querySelector('.barang-na');
        const idInput = row.querySelector('.barang-id-input');
        if (!wrap || !sel) return;
        wrap.classList.toggle('d-none', !on);
        if (na) na.classList.toggle('d-none', on);
        const cell = wrap.closest('td');
        if (cell) cell.classList.toggle('cell-na', !on);
        sel.disabled = !on;
        sel.required = on;
        if (!on) { sel.value = ''; if (idInput) idInput.value = ''; }
        if (window.resyncSearchableSelect) window.resyncSearchableSelect(sel);
    }

    // Project picker (select + tombol "+") pakai wrapper .project-wrap supaya
    // tombol "+" ikut sembunyi saat kolom Project tidak aktif.
    function setProject(row, on, req) {
        const wrap = row.querySelector('.project-wrap');
        const sel = row.querySelector('.project-select');
        const na = row.querySelector('.proj-na');
        if (!wrap || !sel) return;
        wrap.classList.toggle('d-none', !on);
        if (na) na.classList.toggle('d-none', on);
        const cell = wrap.closest('td');
        if (cell) cell.classList.toggle('cell-na', !on);
        sel.disabled = !on;
        sel.required = !!(on && req);
        if (!on) sel.value = '';
        if (window.resyncSearchableSelect) window.resyncSearchableSelect(sel);
    }

    // Kategori baris menentukan kolom stok mana yang aktif:
    //  affects_stock -> Barang (wajib) + Satuan (wajib) + Supplier (opsional)
    //  scope 'proyek' -> Project (wajib)
    //  kategori non-stok terpilih (mis. Biaya Operasional) -> Project (opsional)
    function applyRowCategory(row) {
        const sel = row.querySelector('.category-select');
        const opt = sel.options[sel.selectedIndex];
        const catChosen = !!(opt && opt.value);
        const isStock = !!(opt && opt.dataset.affectsStock === '1');
        const isProyek = isStock && opt.dataset.scope === 'proyek';
        const showProject = isProyek || (catChosen && !isStock);
        setBarang(row, isStock);
        setField(row.querySelector('.unit-select'),     row.querySelector('.unit-na'), isStock, true);
        setField(row.querySelector('.supplier-input'),  row.querySelector('.sup-na'),  isStock, false);
        setProject(row, showProject, isProyek);
        row.classList.toggle('stock-row', isStock);
        const hint = row.querySelector('.cat-hint');
        if (hint) hint.classList.toggle('d-none', !isStock);
    }

    // Barang dipilih -> simpan id ke hidden, prefill Satuan bila masih kosong.
    function onBarangChange(row) {
        const sel = row.querySelector('.barang-select');
        const opt = sel.options[sel.selectedIndex];
        const idInput = row.querySelector('.barang-id-input');
        if (idInput) idInput.value = opt && opt.value ? opt.value : '';
        const unitSel = row.querySelector('.unit-select');
        if (opt && opt.dataset.unit && unitSel && !unitSel.value) {
            const match = Array.prototype.find.call(unitSel.options, function (o) { return o.value === opt.dataset.unit; });
            if (match) unitSel.value = opt.dataset.unit;
        }
    }

    tableBody.addEventListener('input', function (e) {
        if (e.target.classList.contains('qty-input') || e.target.classList.contains('price-input')) {
            recalcAll();
        }
    });
    tableBody.addEventListener('change', function (e) {
        if (e.target.classList.contains('category-select')) {
            applyRowCategory(e.target.closest('.item-row'));
        } else if (e.target.classList.contains('barang-select')) {
            onBarangChange(e.target.closest('.item-row'));
        }
    });
    tableBody.addEventListener('click', function (e) {
        const quickAddBtn = e.target.closest('.btn-quick-add-item');
        if (quickAddBtn) {
            window.__quickAddItemTarget = quickAddBtn.closest('.item-row').querySelector('.barang-select');
            const modalEl = document.getElementById('modalQuickAddItem');
            if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
            return;
        }
        const quickAddProjBtn = e.target.closest('.btn-quick-add-project');
        if (quickAddProjBtn) {
            window.__quickAddProjectTarget = quickAddProjBtn.closest('.item-row').querySelector('.project-select');
            const modalEl = document.getElementById('modalQuickAddProject');
            if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
            return;
        }
        const removeBtn = e.target.closest('.btn-remove-row');
        if (removeBtn) {
            if (tableBody.querySelectorAll('.item-row').length <= 1) {
                alert('Minimal harus ada 1 baris rincian.');
                return;
            }
            removeBtn.closest('.item-row').remove();
            recalcAll();
        }
    });
    btnAddItem.addEventListener('click', function () {
        rowIndex++;
        fetch('<?= BASE_URL ?>/index.php?module=cash&action=ajaxItemRow&index=' + rowIndex)
            .then(function (res) { return res.json(); })
            .then(function (data) {
                tableBody.insertAdjacentHTML('beforeend', data.html);
                const newRow = tableBody.querySelector('.item-row:last-child');
                if (newRow) applyRowCategory(newRow);
                recalcAll();
            })
            .catch(function () { alert('Gagal menambahkan baris. Silakan coba lagi.'); });
    });

    tableBody.querySelectorAll('.item-row').forEach(applyRowCategory);
    recalcAll();
})();
</script>

<script>
// Bukti Foto: cek ukuran (maks 5 MB) sebelum kirim + pratinjau gambar yang dipilih.
// Validasi resmi tetap di server (handleFileUpload) -- ini hanya pelayanan cepat.
(function () {
    var input = document.getElementById('cash_proof_file');
    var box = document.getElementById('cash_proof_preview');
    if (!input || !box) { return; }
    var img = box.querySelector('img');
    var MAX = 5 * 1024 * 1024;
    input.addEventListener('change', function () {
        box.classList.add('d-none');
        var f = input.files && input.files[0];
        if (!f) { return; }
        if (f.size > MAX) {
            alert('Ukuran file bukti maksimal 5 MB. File yang dipilih ' + (f.size / 1048576).toFixed(1) + ' MB.');
            input.value = '';
            return;
        }
        if (f.type && f.type.indexOf('image/') === 0 && window.URL) {
            if (img.dataset.blob) { URL.revokeObjectURL(img.dataset.blob); }
            var u = URL.createObjectURL(f);
            img.dataset.blob = u;
            img.src = u;
            box.classList.remove('d-none');
        }
    });
})();
</script>

<?php if (!$isEdit): ?>
<script>
// Pratinjau No Bukti otomatis saat PIC dipilih (Tambah Kas). Nomor RESMI tetap
// dibuat server-side saat disimpan -- ini hanya label bantu.
(function () {
    var picSel = document.getElementById('cash_pic');
    var out  = document.getElementById('cash_no_bukti');
    var hint = document.getElementById('cash_no_bukti_hint');
    if (!picSel || !out) { return; }

    function refresh() {
        var pic = picSel.value;
        if (!pic) { out.value = ''; out.placeholder = 'otomatis saat disimpan'; return; }
        fetch('<?= BASE_URL ?>/index.php?module=cash&action=previewNoBukti&pic=' + encodeURIComponent(pic))
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d && d.preview) {
                    out.value = d.preview;
                    if (hint) hint.classList.remove('text-danger');
                } else {
                    out.value = '';
                    out.placeholder = 'otomatis saat disimpan';
                    if (hint && d && d.error) {
                        hint.textContent = d.error;
                        hint.classList.add('text-danger');
                    }
                }
            })
            .catch(function () { /* diamkan -- nomor tetap dibuat server saat simpan */ });
    }

    picSel.addEventListener('change', refresh);
    if (picSel.value) { refresh(); }
})();
</script>
<?php endif; ?>
