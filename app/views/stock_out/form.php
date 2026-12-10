<?php
$isEdit = $mode === 'edit';
$actionUrl = $isEdit ? 'update' : 'store';
// Tujuan "Client (Invoice)" hanya untuk Super Admin/Accounting/Purchase
// (ditegakkan juga di StockOutController). Role lain: hanya Project.
$canClientDest = $canClientDest ?? true;
$destType = $selectedDestinationType ?? 'project';
if ($destType === 'client' && !$canClientDest) {
    $destType = 'project';
}
$warehouses = $warehouses ?? [];
$selSrcWh = (int) ($selectedSourceWarehouseId ?? 0);
$selDstWh = (int) ($selectedDestWarehouseId ?? 0);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= $isEdit ? 'Edit' : 'Tambah' ?> Pengeluaran Barang</h4>
        <small class="text-muted">
            <?php if ($isEdit && !empty($stockOut['stock_out_number'])): ?>
                No. Dokumen: <strong><?= e($stockOut['stock_out_number']) ?></strong> &middot;
            <?php endif; ?>
            Stok akan otomatis berkurang setelah disimpan
        </small>
    </div>
    <div class="d-flex gap-2">
        <?php if ($isEdit && can('stock_out', 'create')): ?>
            <a href="<?= BASE_URL ?>/stock_out/create" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Tambah Pengeluaran</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/stock_out" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
    </div>
</div>

<form method="POST" action="<?= BASE_URL ?>/index.php?module=stock_out&action=<?= $actionUrl ?>" id="stockOutForm">
    <?= csrfField() ?>
    <?php if ($isEdit): ?>
        <input type="hidden" name="id" value="<?= (int) $stockOut['id'] ?>">
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label d-block">Tujuan Pengeluaran <span class="text-danger">*</span></label>
                    <div class="btn-group w-100" role="group">
                        <input type="radio" class="btn-check" name="destination_type" id="destTypeProject" value="project" autocomplete="off"
                               <?= $destType === 'project' ? 'checked' : '' ?> <?= $isEdit ? 'disabled' : '' ?>>
                        <label class="btn btn-outline-primary" for="destTypeProject">Project</label>

                        <?php if ($canClientDest): ?>
                        <input type="radio" class="btn-check" name="destination_type" id="destTypeClient" value="client" autocomplete="off"
                               <?= $destType === 'client' ? 'checked' : '' ?> <?= $isEdit ? 'disabled' : '' ?>>
                        <label class="btn btn-outline-primary" for="destTypeClient">Client</label>
                        <?php endif; ?>

                        <input type="radio" class="btn-check" name="destination_type" id="destTypeGudang" value="gudang" autocomplete="off"
                               <?= $destType === 'gudang' ? 'checked' : '' ?> <?= $isEdit ? 'disabled' : '' ?>>
                        <label class="btn btn-outline-primary" for="destTypeGudang">Gudang</label>
                    </div>
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="destination_type" value="<?= e($destType) ?>">
                    <?php endif; ?>
                </div>
                <div class="col-md-4" id="projectFieldWrap" style="<?= $destType !== 'project' ? 'display:none;' : '' ?>">
                    <label class="form-label">Project <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <select name="project_id" id="projectSelect" class="form-select"
                                <?= $destType === 'project' ? 'required' : '' ?> <?= $isEdit ? 'disabled' : '' ?>>
                            <option value="">-- Pilih Project --</option>
                            <?php foreach ($projects as $p): ?>
                                <option value="<?= (int) $p['id'] ?>" <?= (string) $selectedProjectId === (string) $p['id'] ? 'selected' : '' ?>>
                                    <?= e($p['project_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$isEdit && canQuickAdd('project')): ?>
                            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#modalQuickAddProject" title="Tambah Project Cepat">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        <?php endif; ?>
                    </div>
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="project_id" value="<?= (int) $selectedProjectId ?>">
                    <?php endif; ?>
                </div>
                <div class="col-md-4" id="invoiceFieldWrap" style="<?= $destType !== 'client' ? 'display:none;' : '' ?>">
                    <label class="form-label">Client (Invoice) <span class="text-danger">*</span></label>
                    <select name="sales_invoice_id" id="invoiceSelect" class="form-select"
                            <?= $destType === 'client' ? 'required' : '' ?> <?= $isEdit ? 'disabled' : '' ?>>
                        <option value="">-- Pilih Invoice --</option>
                        <?php foreach ($clientInvoices as $inv): ?>
                            <option value="<?= (int) $inv['id'] ?>" <?= (string) $selectedSalesInvoiceId === (string) $inv['id'] ? 'selected' : '' ?>>
                                <?= e($inv['invoice_number']) ?> &mdash; <?= e($inv['client_name']) ?>
                            </option>
                        <?php endforeach; ?>
                        <?php if ($isEdit && !empty($stockOut['sales_invoice_id']) && !in_array((int) $stockOut['sales_invoice_id'], array_column($clientInvoices, 'id'))): ?>
                            <option value="<?= (int) $stockOut['sales_invoice_id'] ?>" selected>
                                <?= e($stockOut['invoice_number']) ?> &mdash; <?= e($stockOut['client_name']) ?>
                            </option>
                        <?php endif; ?>
                    </select>
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="sales_invoice_id" value="<?= (int) $selectedSalesInvoiceId ?>">
                    <?php endif; ?>
                </div>

                <div class="col-md-8" id="warehouseFieldWrap" style="<?= $destType !== 'gudang' ? 'display:none;' : '' ?>">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label">Gudang Asal (Dikeluarkan dari Gudang) <span class="text-danger">*</span></label>
                            <select name="source_warehouse_id" id="srcWarehouseSelect" class="form-select"
                                    <?= $destType === 'gudang' ? 'required' : '' ?> <?= $isEdit ? 'disabled' : '' ?>>
                                <option value="">-- Pilih Gudang Asal --</option>
                                <?php foreach ($warehouses as $w): ?>
                                    <option value="<?= (int) $w['id'] ?>" <?= $selSrcWh === (int) $w['id'] ? 'selected' : '' ?>><?= e($w['warehouse_name']) ?></option>
                                <?php endforeach; ?>
                                <?php if ($isEdit && $selSrcWh && !in_array($selSrcWh, array_map('intval', array_column($warehouses, 'id')), true)): ?>
                                    <option value="<?= $selSrcWh ?>" selected><?= e($stockOut['source_warehouse_name'] ?? '-') ?> (nonaktif)</option>
                                <?php endif; ?>
                            </select>
                            <?php if ($isEdit): ?><input type="hidden" name="source_warehouse_id" value="<?= $selSrcWh ?>"><?php endif; ?>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Gudang Tujuan (Dikirim ke Mana) <span class="text-danger">*</span></label>
                            <select name="dest_warehouse_id" id="dstWarehouseSelect" class="form-select"
                                    <?= $destType === 'gudang' ? 'required' : '' ?> <?= $isEdit ? 'disabled' : '' ?>>
                                <option value="">-- Pilih Gudang Tujuan --</option>
                                <?php foreach ($warehouses as $w): ?>
                                    <option value="<?= (int) $w['id'] ?>" <?= $selDstWh === (int) $w['id'] ? 'selected' : '' ?>><?= e($w['warehouse_name']) ?></option>
                                <?php endforeach; ?>
                                <?php if ($isEdit && $selDstWh && !in_array($selDstWh, array_map('intval', array_column($warehouses, 'id')), true)): ?>
                                    <option value="<?= $selDstWh ?>" selected><?= e($stockOut['dest_warehouse_name'] ?? '-') ?> (nonaktif)</option>
                                <?php endif; ?>
                            </select>
                            <?php if ($isEdit): ?><input type="hidden" name="dest_warehouse_id" value="<?= $selDstWh ?>"><?php endif; ?>
                        </div>
                    </div>
                    <div class="form-text">Mutasi antar gudang: stok Gudang Asal berkurang saat disimpan (status <strong>Dalam Perjalanan</strong>); stok Gudang Tujuan bertambah setelah mutasi <strong>diterima</strong>.</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Tanggal Keluar <span class="text-danger">*</span></label>
                    <input type="date" name="out_date" <?= !$isEdit ? BackDate::minAttr('stock_out') : '' ?> class="form-control"
                           value="<?= e($stockOut['out_date'] ?? date('Y-m-d')) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">PIC <span class="text-danger">*</span></label>
                    <input type="text" name="pic_name" class="form-control"
                           value="<?= e($stockOut['pic_name'] ?? '') ?>" placeholder="Nama penanggung jawab" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tujuan <span class="text-danger">*</span></label>
                    <input type="text" name="destination" class="form-control"
                           value="<?= e($stockOut['destination'] ?? '') ?>" placeholder="Lokasi/area tujuan" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Keterangan</label>
                    <input type="text" name="notes" class="form-control"
                           value="<?= e($stockOut['notes'] ?? '') ?>" placeholder="Opsional">
                </div>
            </div>
        </div>
    </div>

    <?php if ($isEdit): ?>
        <?php /* ============ EDIT: seluruh barang pada dokumen ini (nomor yang sama) ============ */ ?>
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <label class="form-label">Barang pada dokumen ini <span class="text-danger">*</span></label>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 so-entry-table" id="soLinesTable">
                        <thead class="table-light">
                            <tr>
                                <th style="min-width: 220px;">Barang</th>
                                <th style="width: 170px;" class="text-end">Qty Keluar</th>
                                <th style="width: 44px;"></th>
                            </tr>
                        </thead>
                        <tbody id="soLinesBody">
                            <?php foreach (($docRows ?? []) as $line):
                                // Batas qty = stok saat ini + qty yang sudah dikeluarkan baris ini (dikembalikan dulu saat simpan).
                                $lineMax = (float) $line['qty_available'] + (float) $line['qty'];
                            ?>
                                <tr class="so-item-row so-line-row">
                                    <td data-label="Barang">
                                        <span class="fw-semibold"><?= e($line['item_name']) ?></span>
                                        <span class="text-muted small">(<?= e($line['unit']) ?>)</span>
                                        <?php if (($line['validation_status'] ?? '') === 'tervalidasi'): ?>
                                            <span class="badge text-bg-success ms-1">Tervalidasi</span>
                                        <?php endif; ?>
                                        <input type="hidden" name="line_id[]" value="<?= (int) $line['id'] ?>">
                                        <div class="form-text small">Stok tersedia: <strong><?= e(number_format($lineMax, 2, ',', '.')) ?> <?= e($line['unit']) ?></strong> (termasuk qty dokumen ini)</div>
                                    </td>
                                    <td data-label="Qty Keluar">
                                        <input type="number" name="line_qty[]" class="form-control form-control-sm text-end so-qty-input so-line-qty"
                                               value="<?= e((string) $line['qty']) ?>" min="0.01" max="<?= e((string) $lineMax) ?>" step="0.01" required>
                                    </td>
                                    <td class="text-center cell-remove">
                                        <button type="button" class="btn btn-sm btn-outline-danger so-line-remove" title="Hapus barang dari dokumen ini" tabindex="-1">
                                            <i class="bi bi-x-lg"></i><span class="d-md-none ms-1">Hapus baris</span>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="form-text mt-2">
                    Ubah Qty atau hapus barang; perubahan stok hanya sebesar selisihnya. Barang baru bisa ditambahkan di bawah &mdash; semuanya tetap
                    di dokumen <strong><?= e($stockOut['stock_out_number'] ?? '') ?></strong>, tidak membuat nomor baru.
                </div>
            </div>
        </div>
    <?php endif; ?>
        <?php /* ============ Daftar Barang: Tambah (wajib >=1) / Edit (barang TAMBAHAN, opsional) ============ */ ?>
        <style>
        /* Daftar Barang (form Tambah Pengeluaran) -- di HP tabel entri diubah
           jadi kartu supaya kolom Qty & tombol hapus tidak terpotong. Hanya
           menyasar #soItemsTable form ini. Pola sama dgn cash/form.php. */
        @media (max-width: 767.98px) {
            .so-items-head { flex-wrap: wrap; }
            .so-items-head > #soAddRowBtn { flex: 1 1 100%; margin-top: .4rem; }

            table.so-entry-table { border: 0; }
            table.so-entry-table thead { display: none; }
            table.so-entry-table tbody,
            table.so-entry-table tr.so-item-row { display: block; width: 100%; }

            table.so-entry-table tr.so-item-row {
                border: 1px solid #dee2e6;
                border-radius: .5rem;
                padding: .6rem .75rem .75rem;
                margin-bottom: .625rem;
                background: #fff;
            }
            table.so-entry-table tr.so-item-row > td {
                display: block;
                width: 100% !important;
                border: 0;
                padding: .4rem 0 0;
                text-align: left !important;
            }
            table.so-entry-table tr.so-item-row > td::before {
                content: attr(data-label);
                display: block;
                font-size: .7rem;
                font-weight: 600;
                letter-spacing: .02em;
                text-transform: uppercase;
                color: #6c757d;
                margin-bottom: .15rem;
            }
            table.so-entry-table tr.so-item-row > td .so-qty-input { text-align: left !important; }
            table.so-entry-table tr.so-item-row > td.cell-remove { padding-top: .6rem; }
            table.so-entry-table tr.so-item-row > td.cell-remove::before { content: none; }
            table.so-entry-table tr.so-item-row > td.cell-remove .so-remove-row,
            table.so-entry-table tr.so-item-row > td.cell-remove .so-line-remove { width: 100%; }
        }
        </style>
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2 so-items-head">
                    <label class="form-label mb-0">
                        <?php if ($isEdit): ?>Tambah Barang Lain <span class="text-muted fw-normal small">(opsional)</span>
                        <?php else: ?>Daftar Barang <span class="text-danger">*</span><?php endif; ?>
                    </label>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="soAddRowBtn" data-inline-add="#soItemsBody" disabled>
                        <i class="bi bi-plus-lg"></i> Tambah Baris
                    </button>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 so-entry-table" id="soItemsTable">
                        <thead class="table-light">
                            <tr>
                                <th style="min-width: 220px;">Barang</th>
                                <th style="width: 150px;" class="text-end">Qty Keluar</th>
                                <th style="width: 44px;"></th>
                            </tr>
                        </thead>
                        <tbody id="soItemsBody">
                            <tr class="so-item-row">
                                <td data-label="Barang">
                                    <select name="<?= $isEdit ? 'add_inventory_id[]' : 'inventory_id[]' ?>" class="form-select form-select-sm so-item-select" <?= $isEdit ? '' : 'required' ?> disabled>
                                        <option value="">-- Pilih Project / Client / Gudang Asal dulu --</option>
                                    </select>
                                    <div class="form-text so-stock-info small"></div>
                                </td>
                                <td data-label="Qty Keluar">
                                    <input type="number" name="<?= $isEdit ? 'add_qty[]' : 'qty[]' ?>" class="form-control form-control-sm text-end so-qty-input"
                                           min="0.01" step="0.01" <?= $isEdit ? '' : 'required' ?> disabled>
                                </td>
                                <td class="text-center cell-remove">
                                    <button type="button" class="btn btn-sm btn-outline-danger so-remove-row" title="Hapus baris" tabindex="-1">
                                        <i class="bi bi-x-lg"></i><span class="d-md-none ms-1">Hapus baris</span>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="form-text mt-2" id="soItemsHint">
                    <?php if ($isEdit): ?>
                        Memuat daftar barang...
                    <?php else: ?>
                        Memuat daftar barang...
                    <?php endif; ?>
                </div>
                <?php if ($isEdit): ?>
                    <div class="form-text">
                        <i class="bi bi-info-circle"></i>
                        Barang yang ditambahkan di sini masuk ke dokumen yang sama (nomor tidak berubah) dan stok langsung berkurang saat disimpan.
                    </div>
                <?php endif; ?>
            </div>
        </div>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-save"></i> Simpan
        </button>
        <a href="<?= BASE_URL ?>/stock_out" class="btn btn-light border">Batal</a>
    </div>
</form>

<?php if (!$isEdit && canQuickAdd('project')): ?>
    <?php $quickAddProjectTargetId = 'projectSelect'; ?>
    <?php require ROOT_PATH . '/app/views/partials/quick_add_project_modal.php'; ?>
<?php endif; ?>

<script>
(function () {
    const IS_EDIT = <?= $isEdit ? 'true' : 'false' ?>;
    // Edit: barang yang SUDAH ada di dokumen ini tidak ditawarkan lagi sebagai barang tambahan.
    const EXCLUDE_INVENTORY_IDS = <?= $isEdit ? json_encode(array_map(fn($r) => (string) $r['inventory_id'], $docRows ?? [])) : '[]' ?>;
    const projectSelect = document.getElementById('projectSelect');
    const invoiceSelect = document.getElementById('invoiceSelect');
    const projectFieldWrap = document.getElementById('projectFieldWrap');
    const invoiceFieldWrap = document.getElementById('invoiceFieldWrap');
    const destTypeRadios = document.querySelectorAll('input[name="destination_type"]');
    const warehouseFieldWrap = document.getElementById('warehouseFieldWrap');
    const srcWhSelect = document.getElementById('srcWarehouseSelect');
    const dstWhSelect = document.getElementById('dstWarehouseSelect');
    const destinationInput = document.querySelector('#stockOutForm input[name="destination"]');
    let autoDestination = '';
    function isGudangMode() {
        const checked = document.querySelector('input[name="destination_type"]:checked');
        return (checked ? checked.value : '<?= e($destType) ?>') === 'gudang';
    }
    const itemsBody = document.getElementById('soItemsBody');
    const addRowBtn = document.getElementById('soAddRowBtn');
    const itemsHint = document.getElementById('soItemsHint');
    const form = document.getElementById('stockOutForm');

    // Daftar barang tersedia saat ini (di-refresh via AJAX tiap ganti Project/Invoice).
    let currentItems = [];
    // Project tujuan saat daftar barang dimuat dari Project (null = mode Client/Invoice).
    let itemsProjectCtx = null;

    // Barang bukan milik project tujuan (milik project lain / Stok Kantor).
    function isForeign(item) {
        return itemsProjectCtx !== null && String(item.project_id || '') !== itemsProjectCtx;
    }

    function optionLabel(item) {
        const showOrigin = ('project_name' in item) || isForeign(item);
        const origin = showOrigin ? (', ' + (item.project_name || 'Stok Kantor')) : '';
        // Gudang tempat stok berada (mode Mutasi sudah disaring ke 1 gudang asal, jadi tak perlu diulang).
        const wh = (item.warehouse_name && !isGudangMode()) ? (', Gudang: ' + item.warehouse_name) : '';
        return item.item_name + ' (stok: '
            + parseFloat(item.qty_available).toLocaleString('id-ID') + ' ' + item.unit + origin + wh + ')';
    }

    function selectedElsewhere(exceptSelect) {
        const chosen = [];
        itemsBody.querySelectorAll('.so-item-select').forEach(function (sel) {
            if (sel !== exceptSelect && sel.value) { chosen.push(sel.value); }
        });
        return chosen;
    }

    // Isi ulang <option> sebuah <select> baris dari currentItems, jaga pilihan lama
    // kalau masih ada, dan disable opsi yang sudah dipakai baris lain.
    function renderRowOptions(sel) {
        const prev = sel.value;
        const taken = selectedElsewhere(sel);
        // Dropdown mati sampai Project/Client dipilih -- label eksplisit supaya tidak tampak rusak.
        sel.innerHTML = '<option value="">'
            + (currentItems.length ? '-- Pilih Barang --' : (isGudangMode()
                ? (srcWhSelect && srcWhSelect.value ? '-- Tidak ada barang di gudang ini --' : '-- Pilih Gudang Asal dulu --')
                : (itemsProjectCtx !== null ? '-- Tidak ada barang tersedia --' : '-- Pilih Project / Client dulu --')))
            + '</option>';
        currentItems.forEach(function (item) {
            const opt = document.createElement('option');
            opt.value = item.id;
            opt.dataset.qty = item.qty_available;
            opt.dataset.unit = item.unit;
            opt.textContent = optionLabel(item);
            if (String(item.id) === String(prev)) { opt.selected = true; }
            if (taken.indexOf(String(item.id)) !== -1) { opt.disabled = true; }
            sel.appendChild(opt);
        });
        sel.disabled = currentItems.length === 0;
        updateRowStock(sel.closest('.so-item-row'));
        if (window.resyncSearchableSelect) {
            window.resyncSearchableSelect(sel);
        }
    }

    function renderAllRows() {
        itemsBody.querySelectorAll('.so-item-select').forEach(renderRowOptions);
        addRowBtn.disabled = currentItems.length === 0;
    }

    function updateRowStock(row) {
        const sel = row.querySelector('.so-item-select');
        const qtyInput = row.querySelector('.so-qty-input');
        const info = row.querySelector('.so-stock-info');
        const opt = sel.options[sel.selectedIndex];
        qtyInput.disabled = sel.disabled;
        if (!opt || !opt.value) {
            info.textContent = '';
            qtyInput.removeAttribute('max');
            const staleWarn = row.querySelector('.so-foreign-warn');
            if (staleWarn) { staleWarn.remove(); }
            return;
        }
        const avail = parseFloat(opt.dataset.qty || '0');
        info.innerHTML = 'Stok tersedia: <strong>' + avail.toLocaleString('id-ID') + ' ' + (opt.dataset.unit || '') + '</strong>';
        qtyInput.setAttribute('max', avail);
        renderForeignWarning(row, sel);
    }

    // Peringatan bila barang yang dipilih bukan milik project tujuan: user harus
    // memilih "Tetap lanjutkan" atau "Ganti barang" sebelum form bisa disimpan.
    function renderForeignWarning(row, sel) {
        let box = row.querySelector('.so-foreign-warn');
        const item = currentItems.find(function (it) { return String(it.id) === String(sel.value); });
        if (!item || !isForeign(item) || row.dataset.foreignOk === String(item.id)) {
            if (box) { box.remove(); }
            if (item && isForeign(item)) {
                const info = row.querySelector('.so-stock-info');
                info.insertAdjacentHTML('beforeend', '<span class="badge text-bg-warning ms-1">Bukan barang project ini</span>');
            }
            return;
        }
        if (!box) {
            box = document.createElement('div');
            box.className = 'so-foreign-warn alert alert-warning py-2 px-3 mt-2 mb-0 small';
            row.querySelector('.so-stock-info').after(box);
        }
        const owner = item.project_name || 'Stok Kantor';
        box.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i>'
            + 'Barang <strong></strong> bukan milik project ini (milik: <strong></strong>). Tetap lanjutkan?'
            + '<div class="d-flex gap-2 mt-2">'
            + '<button type="button" class="btn btn-sm btn-warning so-foreign-continue">Tetap lanjutkan</button>'
            + '<button type="button" class="btn btn-sm btn-outline-secondary so-foreign-change">Ganti barang</button></div>';
        const strongs = box.querySelectorAll('strong');
        strongs[0].textContent = item.item_name;
        strongs[1].textContent = owner;
        box.querySelector('.so-foreign-continue').addEventListener('click', function () {
            row.dataset.foreignOk = String(item.id);
            updateRowStock(row);
        });
        box.querySelector('.so-foreign-change').addEventListener('click', function () {
            sel.value = '';
            delete row.dataset.foreignOk;
            updateRowStock(row);
            renderAllRows();
            if (window.resyncSearchableSelect) { window.resyncSearchableSelect(sel); }
            sel.focus();
        });
    }

    function newRow() {
        const first = itemsBody.querySelector('.so-item-row');
        const row = first.cloneNode(true);
        // Buang pembungkus dropdown pencarian yang ikut ter-kloning (kalau tidak, dropdown baris baru mati).
        if (window.stripChoicesFromClone) { window.stripChoicesFromClone(row); }
        delete row.dataset.foreignOk;
        const staleWarn = row.querySelector('.so-foreign-warn');
        if (staleWarn) { staleWarn.remove(); }
        row.querySelector('.so-item-select').value = '';
        row.querySelector('.so-qty-input').value = '';
        row.querySelector('.so-stock-info').textContent = '';
        wireRow(row);
        itemsBody.appendChild(row);
        renderRowOptions(row.querySelector('.so-item-select'));
        return row;
    }

    function wireRow(row) {
        const sel = row.querySelector('.so-item-select');
        sel.addEventListener('change', function () {
            updateRowStock(row);
            renderAllRows(); // segarkan opsi disabled di baris lain
        });
        row.querySelector('.so-remove-row').addEventListener('click', function () {
            if (itemsBody.querySelectorAll('.so-item-row').length <= 1) {
                sel.value = '';
                row.querySelector('.so-qty-input').value = '';
                updateRowStock(row);
                renderAllRows();
                return;
            }
            row.remove();
            renderAllRows();
        });
    }

    function resetItems(message) {
        currentItems = [];
        itemsProjectCtx = null;
        // buang semua baris kecuali satu
        itemsBody.querySelectorAll('.so-item-row').forEach(function (r, i) {
            if (i === 0) {
                r.querySelector('.so-item-select').value = '';
                r.querySelector('.so-qty-input').value = '';
            } else {
                r.remove();
            }
        });
        renderAllRows();
        itemsHint.textContent = message || '';
        loadAllItems(message);
    }

    // Dropdown barang aktif sejak awal: tanpa Project/Client, tampilkan semua barang ber-stok.
    function loadAllItems(loadedHint) {
        loadItems('<?= BASE_URL ?>/index.php?module=stock_out&action=ajaxItemsByProject&project_id=0',
            'Tidak ada barang dengan stok tersedia.', null, loadedHint);
    }

    function loadItems(url, emptyMessage, ctxProject, loadedHint) {
        itemsProjectCtx = ctxProject ? String(ctxProject) : null;
        fetch(url)
            .then(function (res) { return res.json(); })
            .then(function (data) {
                currentItems = (data.items || []).filter(function (it) {
                    return !(IS_EDIT && EXCLUDE_INVENTORY_IDS.indexOf(String(it.id)) !== -1);
                }).map(function (it) {
                    return {
                        id: it.id, item_name: it.item_name,
                        qty_available: it.qty_available, unit: it.unit,
                        project_id: it.project_id,
                        warehouse_id: it.warehouse_id, warehouse_name: it.warehouse_name,
                        project_name: ('project_name' in it) ? it.project_name : undefined
                    };
                });
                // hapus key project_name kalau memang tidak ada (biar 'in' akurat)
                currentItems.forEach(function (it) { if (it.project_name === undefined) delete it.project_name; });
                renderAllRows();
                itemsHint.textContent = currentItems.length ? (loadedHint || '') : emptyMessage;
            })
            .catch(function () { itemsHint.textContent = 'Gagal memuat daftar barang.'; });
    }

    function loadOfficeItems() {
        let url = '<?= BASE_URL ?>/index.php?module=stock_out&action=ajaxItemsByOffice';
        if (invoiceSelect.value) { url += '&sales_invoice_id=' + invoiceSelect.value; }
        loadItems(url, 'Tidak ada barang dengan stok tersedia.');
    }

    function applyDestinationType(type) {
        const isProject = type === 'project';
        const isClient = type === 'client';
        const isGudang = type === 'gudang';
        if (projectFieldWrap) projectFieldWrap.style.display = isProject ? '' : 'none';
        if (invoiceFieldWrap) invoiceFieldWrap.style.display = isClient ? '' : 'none';
        if (warehouseFieldWrap) warehouseFieldWrap.style.display = isGudang ? '' : 'none';
        projectSelect.required = isProject && !IS_EDIT;
        invoiceSelect.required = isClient && !IS_EDIT;
        if (srcWhSelect) srcWhSelect.required = isGudang && !IS_EDIT;
        if (dstWhSelect) dstWhSelect.required = isGudang && !IS_EDIT;
    }

    // Mutasi: daftar barang = stok di Gudang Asal saja.
    function loadWarehouseItems() {
        itemsProjectCtx = null;
        if (!srcWhSelect || !srcWhSelect.value) {
            currentItems = [];
            renderAllRows();
            itemsHint.textContent = 'Pilih Gudang Asal agar daftar barang di gudang tersebut tampil.';
            return;
        }
        loadItems('<?= BASE_URL ?>/index.php?module=stock_out&action=ajaxItemsByProject&project_id=0&warehouse_id=' + srcWhSelect.value,
            'Tidak ada barang dengan stok tersedia di gudang ini.', null, '');
    }

    // Gudang Tujuan tidak boleh sama dengan Gudang Asal.
    function syncDestOptions() {
        if (!srcWhSelect || !dstWhSelect || IS_EDIT) { return; }
        Array.prototype.forEach.call(dstWhSelect.options, function (opt) {
            opt.disabled = !!opt.value && opt.value === srcWhSelect.value;
        });
        if (dstWhSelect.value && dstWhSelect.value === srcWhSelect.value) { dstWhSelect.value = ''; }
        if (window.resyncSearchableSelect) { window.resyncSearchableSelect(dstWhSelect); }
    }

    destTypeRadios.forEach(function (radio) {
        radio.addEventListener('change', function () {
            applyDestinationType(this.value);
            // Pindah jenis tujuan = kosongkan pilihan barang lama (stok-nya bisa dari gudang/project lain).
            itemsBody.querySelectorAll('.so-item-row').forEach(function (r) { delete r.dataset.foreignOk; });
            if (this.value === 'gudang') {
                projectSelect.value = '';
                invoiceSelect.value = '';
                if (window.resyncSearchableSelect) {
                    window.resyncSearchableSelect(projectSelect);
                    window.resyncSearchableSelect(invoiceSelect);
                }
                itemsBody.querySelectorAll('.so-item-row').forEach(function (r, i) {
                    if (i === 0) { r.querySelector('.so-item-select').value = ''; r.querySelector('.so-qty-input').value = ''; }
                    else { r.remove(); }
                });
                loadWarehouseItems();
            } else if (this.value === 'client') {
                projectSelect.value = '';
                if (window.resyncSearchableSelect) { window.resyncSearchableSelect(projectSelect); }
                if (invoiceSelect.value) { loadOfficeItems(); } else { resetItems('Pilih Client (Invoice) agar barang yang cocok tampil paling atas.'); }
            } else {
                invoiceSelect.value = '';
                if (window.resyncSearchableSelect) { window.resyncSearchableSelect(invoiceSelect); }
                resetItems('Pilih Project agar barang milik project tujuan tampil paling atas.');
            }
        });
    });

    if (srcWhSelect && !IS_EDIT) {
        srcWhSelect.addEventListener('change', function () {
            syncDestOptions();
            itemsBody.querySelectorAll('.so-item-row').forEach(function (r, i) {
                if (i === 0) { r.querySelector('.so-item-select').value = ''; r.querySelector('.so-qty-input').value = ''; }
                else { r.remove(); }
            });
            loadWarehouseItems();
        });
        dstWhSelect.addEventListener('change', function () {
            // Isi "Tujuan" otomatis dengan nama gudang tujuan (tetap bisa diubah pengguna).
            const name = this.value ? this.options[this.selectedIndex].textContent.trim() : '';
            if (destinationInput && (destinationInput.value === '' || destinationInput.value === autoDestination)) {
                autoDestination = name ? ('Gudang ' + name.replace(/^Gudang\s+/i, '')) : '';
                destinationInput.value = autoDestination;
            }
        });
    }

    projectSelect.addEventListener('change', function () {
        // Konfirmasi "Tetap lanjutkan" berlaku per project; ganti project = tanya ulang.
        itemsBody.querySelectorAll('.so-item-row').forEach(function (r) { delete r.dataset.foreignOk; });
        if (!this.value) { resetItems('Pilih Project agar barang milik project tujuan tampil paling atas.'); return; }
        loadItems('<?= BASE_URL ?>/index.php?module=stock_out&action=ajaxItemsByProject&project_id=' + this.value,
            'Tidak ada barang dengan stok tersedia.', this.value);
    });

    invoiceSelect.addEventListener('change', function () {
        if (!this.value) { resetItems('Pilih Client (Invoice) agar barang yang cocok tampil paling atas.'); return; }
        loadOfficeItems();
    });

    addRowBtn.addEventListener('click', function () { newRow(); });

    form.addEventListener('submit', function (e) {
        if (isGudangMode() && !IS_EDIT && srcWhSelect.value && srcWhSelect.value === dstWhSelect.value) {
            e.preventDefault();
            alert('Gudang Asal dan Gudang Tujuan tidak boleh sama.');
            return;
        }
        const rows = Array.prototype.slice.call(itemsBody.querySelectorAll('.so-item-row'));
        let filled = 0;
        for (let i = 0; i < rows.length; i++) {
            const sel = rows[i].querySelector('.so-item-select');
            const qtyInput = rows[i].querySelector('.so-qty-input');
            if (!sel.value) { continue; }
            filled++;
            if (rows[i].querySelector('.so-foreign-warn')) {
                e.preventDefault();
                alert('Barang "' + sel.options[sel.selectedIndex].textContent + '" bukan milik project ini. Pilih "Tetap lanjutkan" atau "Ganti barang" dulu.');
                rows[i].querySelector('.so-foreign-warn').scrollIntoView({ block: 'center' });
                return;
            }
            const max = parseFloat(qtyInput.getAttribute('max') || 'Infinity');
            const qty = parseFloat(qtyInput.value || '0');
            if (qty <= 0) {
                e.preventDefault();
                alert('Qty keluar harus lebih dari 0 untuk "' + sel.options[sel.selectedIndex].textContent + '".');
                return;
            }
            if (qty > max) {
                e.preventDefault();
                alert('Qty keluar (' + qty + ') melebihi stok tersedia (' + max + ') untuk "' + sel.options[sel.selectedIndex].textContent + '".');
                return;
            }
        }
        const linesLeft = IS_EDIT ? document.querySelectorAll('#soLinesBody .so-line-row').length : 0;
        if (filled === 0 && linesLeft === 0) {
            e.preventDefault();
            alert(IS_EDIT ? 'Dokumen harus punya minimal 1 barang. Untuk membatalkan seluruh pengeluaran, gunakan Hapus.' : 'Pilih minimal 1 barang.');
        }
    });

    // Edit: hapus barang tersimpan dari dokumen (baris tidak terkirim -> server menghapus + mengembalikan stok)
    document.querySelectorAll('#soLinesBody .so-line-remove').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const row = btn.closest('.so-line-row');
            const name = row.querySelector('.fw-semibold').textContent.trim();
            if (confirm('Hapus "' + name + '" dari dokumen ini? Stoknya dikembalikan saat Anda menekan Simpan.')) {
                row.remove();
            }
        });
    });

    // init
    wireRow(itemsBody.querySelector('.so-item-row'));
    applyDestinationType('<?= e($destType) ?>');
    syncDestOptions();
    <?php if ($destType === 'gudang'): ?>
    loadWarehouseItems();
    <?php elseif ($selectedProjectId): ?>
    if (projectSelect.value) {
        loadItems('<?= BASE_URL ?>/index.php?module=stock_out&action=ajaxItemsByProject&project_id=' + projectSelect.value,
            'Tidak ada barang dengan stok tersedia.', projectSelect.value);
    }
    <?php elseif ($selectedSalesInvoiceId): ?>
    if (invoiceSelect.value) { loadOfficeItems(); }
    <?php else: ?>
    loadAllItems('Pilih Project atau Client (Invoice) agar barang milik tujuan tampil paling atas.');
    <?php endif; ?>
})();
</script>

<?php if ($isEdit): ?>
    <p class="text-muted small mt-3">
        <i class="bi bi-info-circle"></i>
        Tujuan Pengeluaran dan Project/Client tidak bisa diganti saat edit untuk menjaga konsistensi histori kartu stok.
        Hapus data ini dan buat pengeluaran baru jika tujuannya salah.
    </p>
<?php endif; ?>
