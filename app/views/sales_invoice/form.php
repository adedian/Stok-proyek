<?php
$isEdit = $mode === 'edit';
$actionUrl = $isEdit ? 'update' : 'store';
$items = $items ?? [];
if (empty($items)) {
    $items = [['description' => '', 'qty' => '', 'unit' => '', 'unit_price' => '']];
}
$isDraftInvoice = $isEdit && ($invoice['status'] ?? 'final') === 'draft';
// Invoice yang terbit dari Order Penjualan (hanya Draft yang sampai ke form ini, lihat SalesInvoice::editBlock()):
// nomor, customer, PO Customer, barang/satuan/harga terkunci ke order; hanya qty (<= sisa tertagih), baris, termin, PPN, tanggal, dll. yang diedit.
$soLinked = $isEdit && !empty($invoice['sales_order_id']);
$orderLines = $orderLines ?? [];
$orderLineMap = [];
foreach ($orderLines as $ol) {
    $orderLineMap[(int) $ol['so_item_id']] = $ol;
}
$terms = $terms ?? [];
if (empty($terms)) {
    $terms = [['label' => '', 'percentage' => '', 'dp_percentage_id' => null, 'due_date' => '']];
}
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= $isEdit ? 'Edit' : 'Tambah' ?> Invoice Keluar</h4>
        <small class="text-muted">
            <?php if ($isEdit): ?>
                No. Invoice: <strong><?= e($invoice['invoice_number']) ?></strong>
            <?php else: ?>
                Nomor invoice dibuat otomatis saat disimpan
            <?php endif; ?>
        </small>
    </div>
    <a href="<?= BASE_URL ?>/sales_invoice" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Kembali
    </a>
</div>

<form method="POST" action="<?= BASE_URL ?>/index.php?module=sales_invoice&action=<?= $actionUrl ?>" id="salesInvoiceForm">
    <?= csrfField() ?>
    <?php if ($isEdit): ?>
        <input type="hidden" name="id" value="<?= (int) $invoice['id'] ?>">
        <?php /* Penanda versi baris: server menolak simpan bila invoice sudah diubah pengguna/tab lain sejak halaman ini dibuka. */ ?>
        <input type="hidden" name="row_version" value="<?= e($invoice['updated_at'] ?? '') ?>">
    <?php endif; ?>

    <?php if ($soLinked): ?>
        <div class="alert alert-info small">
            <i class="bi bi-bag-check"></i> Draft ini berasal dari Order Penjualan
            <strong><?= e($invoice['sales_order_number'] ?? '') ?></strong> (PO Customer <strong><?= e($invoice['sales_order_po_number'] ?? '') ?></strong>).
            Nomor invoice, customer, PO Customer, barang, satuan &amp; harga mengikuti order dan terkunci.
            Qty boleh diubah selama tidak melebihi barang yang sudah dikeluarkan dan belum ditagih; baris boleh dihapus atau ditambah dari barang order.
            Order Penjualan <u>tidak perlu dibatalkan</u>.
        </div>
    <?php endif; ?>

    <?php if ($isDraftInvoice): ?>
        <div class="alert alert-secondary small">
            <i class="bi bi-file-earmark"></i> Invoice ini masih <strong>Draft</strong> &mdash; belum dihitung sebagai tagihan.
            Lengkapi lalu klik <strong>Simpan &amp; Terbitkan</strong>, atau <strong>Simpan sebagai Draft</strong> untuk melanjutkan nanti.
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">No. Invoice <span class="text-danger">*</span></label>
                    <?php if ($isEdit): ?>
                        <input type="text" name="invoice_number" id="invoice_number" class="form-control<?= $soLinked ? ' bg-light' : '' ?>" maxlength="50"
                               value="<?= e($invoice['invoice_number'] ?? '') ?>" autocomplete="off" <?= $soLinked ? 'readonly' : '' ?> required>
                        <div class="form-text"><?= $soLinked ? 'Nomor dipertahankan (invoice dari Order Penjualan).' : 'Boleh dikoreksi, harus unik (maks. 50 karakter).' ?></div>
                    <?php else: ?>
                        <?php $numberPreviews = $numberPreviews ?? []; ?>
                        <input type="text" id="invoice_number" class="form-control bg-light" readonly tabindex="-1"
                               value="<?= e($numberPreviews['project'] ?? '') ?>"
                               data-preview-project="<?= e($numberPreviews['project'] ?? '') ?>"
                               data-preview-lampu="<?= e($numberPreviews['lampu'] ?? '') ?>"
                               data-preview-proforma-project="<?= e($numberPreviews['proforma_project'] ?? '') ?>"
                               data-preview-proforma-lampu="<?= e($numberPreviews['proforma_lampu'] ?? '') ?>">
                        <div class="form-text">Otomatis, ditetapkan saat disimpan (mengikuti Jenis Invoice, Jenis Dokumen &amp; tanggal).</div>
                    <?php endif; ?>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Jenis Invoice <span class="text-danger">*</span></label>
                    <?php $invoiceType = $invoice['invoice_type'] ?? 'project'; ?>
                    <select name="invoice_type" id="invoiceTypeSelect" class="form-select" <?= $isEdit ? 'disabled' : '' ?> required>
                        <option value="project" <?= $invoiceType === 'project' ? 'selected' : '' ?>>Project (INV.HME)</option>
                        <option value="lampu" <?= $invoiceType === 'lampu' ? 'selected' : '' ?>>Lampu (FKT.HME)</option>
                    </select>
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="invoice_type" value="<?= e($invoiceType) ?>">
                        <div class="form-text">Jenis invoice tidak bisa diganti setelah dibuat.</div>
                    <?php else: ?>
                        <div class="form-text">Menentukan format nomor: Project = .../INV.HME/..., Lampu = .../FKT.HME/... (urutan terpisah).</div>
                    <?php endif; ?>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Jenis Dokumen <span class="text-danger">*</span></label>
                    <?php $documentKind = $invoice['document_kind'] ?? 'invoice'; ?>
                    <select name="document_kind" id="documentKindSelect" class="form-select" required>
                        <option value="invoice" <?= $documentKind === 'invoice' ? 'selected' : '' ?>>Invoice</option>
                        <option value="proforma" <?= $documentKind === 'proforma' ? 'selected' : '' ?>>Proforma Invoice</option>
                    </select>
                    <?php if ($isEdit): ?>
                        <div class="form-text">Menentukan judul cetak. Nomor tidak berubah otomatis; koreksi di kolom No. Invoice bila perlu.</div>
                    <?php else: ?>
                        <div class="form-text">Menentukan judul cetak. Proforma Invoice memakai nomor sendiri (Project = .../ProINV.HME/..., Lampu = .../ProFKT.HME/...).</div>
                    <?php endif; ?>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Kategori Invoice <span class="text-danger">*</span></label>
                    <?php
                        $invoiceCategory = $invoice['invoice_category'] ?? 'barang';
                        $categoryLocked = $isEdit && (!empty($invoice['delivery_note_id']) || !empty($invoice['sales_order_id']));
                    ?>
                    <select name="invoice_category" id="invoiceCategorySelect" class="form-select" <?= $categoryLocked ? 'disabled' : '' ?> required>
                        <option value="barang" <?= $invoiceCategory === 'barang' ? 'selected' : '' ?>>Invoice Barang</option>
                        <option value="jasa" <?= $invoiceCategory === 'jasa' ? 'selected' : '' ?>>Invoice Jasa</option>
                    </select>
                    <?php if ($categoryLocked): ?>
                        <input type="hidden" name="invoice_category" value="<?= e($invoiceCategory) ?>">
                        <div class="form-text">Tidak bisa diganti karena invoice diterbitkan dari Surat Jalan.</div>
                    <?php else: ?>
                        <div class="form-text">Invoice Jasa: baris item berupa deskripsi jasa (tanpa Master Barang &amp; Surat Jalan).</div>
                    <?php endif; ?>
                </div>
                <?php if ($isEdit): ?>
                    <?php if (!empty($invoice['delivery_note_id'])): ?>
                        <div class="col-12">
                            <label class="form-label">Surat Jalan yang Diterbitkan Invoice</label>
                            <div class="form-control-plaintext fw-semibold"><i class="bi bi-truck"></i> <?= e($invoice['linked_delivery_number']) ?></div>
                            <div class="form-text">Surat Jalan tidak bisa diganti setelah invoice dibuat.</div>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <?php $deliveryNotes = $deliveryNotes ?? []; ?>
                    <div class="col-12 d-none" id="dnLinkWrap">
                        <label class="form-label" for="dnLinkSelect">Surat Jalan yang Diterbitkan Invoice <span class="text-muted small">(opsional)</span></label>
                        <select name="delivery_note_id" id="dnLinkSelect" class="form-select" disabled>
                            <option value="">-- Pilih Surat Jalan (cari No. Surat Jalan / customer / PO) --</option>
                            <?php foreach ($deliveryNotes as $dn): ?>
                                <option value="<?= (int) $dn['id'] ?>">
                                    <?= e($dn['delivery_number'] . ' | ' . $dn['client_name'] . ' | ' . formatTanggal($dn['delivery_date']) . (!empty($dn['po_number']) ? ' | PO: ' . $dn['po_number'] : '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text" id="dnLinkHint">Client &amp; baris item terisi otomatis dari Surat Jalan yang dipilih. Hanya Surat Jalan tujuan Client yang belum punya invoice yang ditampilkan.</div>
                        <div id="dnLinkError" class="small text-danger mt-1 d-none"></div>
                    </div>
                <?php endif; ?>
                <div class="col-md-4">
                    <label class="form-label">Client <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <?php if ($soLinked): ?><input type="hidden" name="client_id" value="<?= (int) $invoice['client_id'] ?>"><?php endif; ?>
                        <select <?= $soLinked ? 'disabled' : 'name="client_id"' ?> id="client_id" class="form-select" required>
                            <option value="">-- Pilih Client --</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" <?= (int) ($invoice['client_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                                    <?= e($c['client_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (canQuickAdd('client')): ?>
                            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#modalQuickAddClient" title="Tambah Client Cepat">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Project <span class="text-muted small">(opsional)</span></label>
                    <div class="input-group">
                        <select name="project_id" id="si_project_id" class="form-select">
                            <option value="">-- Tanpa Project --</option>
                            <?php foreach ($projects as $p): ?>
                                <option value="<?= (int) $p['id'] ?>" <?= (int) ($invoice['project_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>>
                                    <?= e($p['project_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (canQuickAdd('project')): ?>
                            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#modalQuickAddProject" title="Tambah Project Cepat">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tanggal Invoice <span class="text-danger">*</span></label>
                    <input type="date" name="invoice_date" <?= !$isEdit ? BackDate::minAttr('sales_invoice') : '' ?> id="invoiceDate" class="form-control"
                           value="<?= e($invoice['invoice_date'] ?? date('Y-m-d')) ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Tempo <span class="text-muted small">(hari, opsional)</span></label>
                    <input type="number" name="tempo" id="invoiceTempo" class="form-control"
                           value="<?= e($invoice['tempo'] ?? '') ?>" min="0" step="1" placeholder="mis. 30">
                    <div class="form-text">Otomatis mengisi Jatuh Tempo di Termin Tagihan.</div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">No. Kontrak <span class="text-muted small">(opsional)</span></label>
                    <input type="text" name="contract_number" class="form-control<?= $soLinked ? ' bg-light' : '' ?>" value="<?= e($invoice['contract_number'] ?? '') ?>" <?= $soLinked ? 'readonly' : '' ?>>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tanggal Kontrak</label>
                    <input type="date" name="contract_date" class="form-control<?= $soLinked ? ' bg-light' : '' ?>" value="<?= e($invoice['contract_date'] ?? '') ?>" <?= $soLinked ? 'readonly' : '' ?>>
                </div>
                <div class="col-md-3">
                    <label class="form-label">No. Faktur Pajak <span class="text-muted small">(opsional)</span></label>
                    <input type="text" name="tax_invoice_number" class="form-control" value="<?= e($invoice['tax_invoice_number'] ?? '') ?>">
                </div>
                <?php
                    // Perlakuan PPN: hanya 2 pilihan. Baru -> default Tidak Termasuk PPN (PPN ditambahkan, seperti
                    // perilaku aplikasi sebelumnya). Termasuk PPN = harga sudah memuat PPN -> PPN tidak dihitung/dicetak.
                    $ppnMode = $invoice['ppn_mode'] ?? 'tidak_termasuk';
                    $ppnValue = (float) ($invoice['ppn_percent'] ?? 11);
                    if ($ppnValue <= 0) { $ppnValue = 11; }
                ?>
                <div class="col-md-5">
                    <label class="form-label d-block">Perlakuan PPN <span class="text-danger">*</span></label>
                    <div class="btn-group" role="group" aria-label="Perlakuan PPN" id="ppnModeGroup">
                        <input type="radio" class="btn-check" name="ppn_mode" id="ppnModeIncl" value="termasuk" autocomplete="off" <?= $ppnMode === 'termasuk' ? 'checked' : '' ?>>
                        <label class="btn btn-outline-primary" for="ppnModeIncl">Include PPN</label>
                        <input type="radio" class="btn-check" name="ppn_mode" id="ppnModeExcl" value="tidak_termasuk" autocomplete="off" <?= $ppnMode === 'tidak_termasuk' ? 'checked' : '' ?>>
                        <label class="btn btn-outline-primary" for="ppnModeExcl">Exclude PPN</label>
                    </div>
                    <div class="form-text" id="ppnModeHint">
                        Include: harga sudah memuat PPN &mdash; PPN tidak dihitung &amp; tidak dicetak. Exclude: Subtotal/DPP = harga &divide; (1 + PPN%), mis. &divide; 1,11 &mdash; total sama dengan Include.
                    </div>
                </div>
                <div class="col-md-3" id="ppnPercentWrap">
                    <label class="form-label" for="ppnPercent">PPN (%)</label>
                    <input type="number" name="ppn_percent" id="ppnPercent" class="form-control"
                           value="<?= e(rtrim(rtrim(number_format($ppnValue, 2, '.', ''), '0'), '.')) ?>" min="0" max="100" step="0.01" <?= $ppnMode === 'termasuk' ? 'disabled' : '' ?>>
                    <div class="form-text">Berlaku untuk semua baris termin di bawah.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="form-label mb-0 fw-semibold">Baris Item</label>
                <?php if ($soLinked): ?>
                    <?php /* Baris invoice dari Order hanya boleh berupa barang order: tombol Tambah Baris bebas disembunyikan, diganti picker di bawah. */ ?>
                    <button type="button" class="btn btn-sm btn-outline-primary d-none" id="btnAddRow">
                        <i class="bi bi-plus-lg"></i> Tambah Baris
                    </button>
                    <div class="input-group input-group-sm" style="max-width: 460px;">
                        <select id="orderLinePicker" class="form-select">
                            <option value="">-- Tambah barang dari Order Penjualan --</option>
                            <?php foreach ($orderLines as $ol): ?>
                                <option value="<?= (int) $ol['so_item_id'] ?>"><?= e($ol['item_name']) ?> (maks. <?= e(rtrim(rtrim(number_format($ol['max_qty'], 2, '.', ''), '0'), '.') ?: '0') ?> <?= e($ol['unit']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-outline-primary" id="btnAddOrderLine"><i class="bi bi-plus-lg"></i> Tambah dari Order</button>
                    </div>
                <?php else: ?>
                <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddRow" data-inline-add="#itemTableBody">
                    <i class="bi bi-plus-lg"></i> Tambah Baris
                </button>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 entry-cards">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 260px;">Barang / Deskripsi</th>
                            <th style="width: 100px;">Qty</th>
                            <th style="width: 110px;">Satuan</th>
                            <th style="width: 160px;">Harga Satuan</th>
                            <th style="width: 160px;" class="text-end">Subtotal</th>
                            <th style="width: 40px;"></th>
                        </tr>
                    </thead>
                    <tbody id="itemTableBody">
                        <?php $itemCatalog = $itemCatalog ?? []; ?>
                        <?php foreach ($items as $item): ?>
                            <?php
                                $selectedItemId = (int) ($item['item_id'] ?? 0);
                                $selectedItemCode = '';
                                if ($selectedItemId) {
                                    foreach ($itemCatalog as $ic) {
                                        if ((int) $ic['id'] === $selectedItemId) {
                                            $selectedItemCode = $ic['item_code'];
                                            break;
                                        }
                                    }
                                }
                            ?>
                            <?php
                                $rowSoId = $soLinked ? (int) ($item['sales_order_item_id'] ?? 0) : 0;
                                $rowSoLine = $rowSoId ? ($orderLineMap[$rowSoId] ?? null) : null;
                            ?>
                            <tr class="item-row">
                                <td>
                                    <div class="input-group input-group-sm mb-1<?= $soLinked ? ' d-none' : '' ?>">
                                        <select class="form-select item-select">
                                            <option value="">-- Pilih dari Master Barang (opsional) --</option>
                                            <?php foreach ($itemCatalog as $ic): ?>
                                                <option value="<?= (int) $ic['id'] ?>" data-unit="<?= e($ic['unit_name']) ?>" data-itemcode="<?= e($ic['item_code']) ?>"
                                                    <?= $selectedItemId === (int) $ic['id'] ? 'selected' : '' ?>>
                                                    <?= e($ic['item_name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php if (canQuickAdd('item')): ?>
                                            <button type="button" class="btn btn-outline-secondary btn-quick-add-item" title="Tambah Barang Baru">
                                                <i class="bi bi-plus-lg"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted item-code-hint mb-1"><?= $selectedItemCode !== '' ? 'Kode: ' . e($selectedItemCode) : '' ?></div>
                                    <input type="hidden" name="item_id[]" class="item-id-input" value="<?= $selectedItemId ?: '' ?>">
                                    <input type="hidden" name="so_item_id[]" class="so-item-id-input" value="<?= $rowSoId ?: '' ?>">
                                    <input type="text" name="description[]" class="form-control form-control-sm description-input" value="<?= e($item['description']) ?>" placeholder="Deskripsi pekerjaan/barang (boleh diedit bebas)" required>
                                </td>
                                <td><input type="number" name="qty[]" class="form-control form-control-sm qty-input" value="<?= e($item['qty']) ?>" min="0.01" step="0.01"
                                           <?= $rowSoLine ? 'max="' . e($rowSoLine['max_qty']) . '" title="Maks. ' . e($rowSoLine['max_qty']) . ' (sudah dikeluarkan, belum ditagih di invoice lain)"' : '' ?> required></td>
                                <td><input type="text" name="unit[]" class="form-control form-control-sm unit-input<?= $soLinked ? ' bg-light' : '' ?>" list="unitOptions" value="<?= e($item['unit']) ?>" placeholder="Pilih/ketik satuan" <?= $soLinked ? 'readonly' : '' ?> required></td>
                                <td><input type="text" name="unit_price[]" class="form-control form-control-sm price-input currency-input<?= $soLinked ? ' bg-light' : '' ?>" inputmode="numeric"
                                           value="<?= $item['unit_price'] !== '' ? number_format((float) $item['unit_price'], 2, '.', ',') : '' ?>" placeholder="0" <?= $soLinked ? 'readonly' : '' ?> required></td>
                                <td class="text-end subtotal-cell">Rp 0.00</td>
                                <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger btn-remove-row"><i class="bi bi-trash"></i></button></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="4" class="text-end fw-semibold">Jumlah</td>
                            <td class="text-end fw-semibold" id="sumSubtotal">Rp 0.00</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <datalist id="unitOptions">
                <?php
                    // Satuan barang fisik dari Master Satuan + satuan jasa yang umum
                    // dipakai di Invoice Keluar (bukan barang gudang, jadi tidak masuk
                    // Master Satuan) -- dropdown-with-free-text (bukan <select> kaku)
                    // supaya "ls" dkk tetap bisa diketik walau belum ada di master.
                    $serviceUnits = ['ls', 'jam', 'hari', 'bulan', 'paket'];
                    $unitNames = array_unique(array_merge(array_column($units, 'unit_name'), $serviceUnits));
                ?>
                <?php foreach ($unitNames as $u): ?>
                    <option value="<?= e($u) ?>">
                <?php endforeach; ?>
            </datalist>
            <template id="itemSelectOptionsTemplate">
                <option value="">-- Pilih dari Master Barang (opsional) --</option>
                <?php foreach ($itemCatalog as $ic): ?>
                    <option value="<?= (int) $ic['id'] ?>" data-unit="<?= e($ic['unit_name']) ?>" data-itemcode="<?= e($ic['item_code']) ?>"><?= e($ic['item_name']) ?></option>
                <?php endforeach; ?>
            </template>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div>
                    <label class="form-label mb-0 fw-semibold">Termin Tagihan</label>
                    <div class="small text-muted">Pecah tagihan invoice ini jadi beberapa tahap (mis. Termin 1 30%, Progress 40%, Pelunasan 30%). Total persentase maks. 100%.</div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddTerm" data-inline-add="#termTableBody">
                    <i class="bi bi-plus-lg"></i> Tambah Termin
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 entry-cards">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 170px;">Persentase</th>
                            <th style="width: 180px;">Label</th>
                            <th style="width: 140px;">Jatuh Tempo</th>
                            <th style="width: 130px;" class="text-end">Nominal</th>
                            <th style="width: 120px;" class="text-end d-none">PPN</th>
                            <th style="width: 130px;" class="text-end">Total</th>
                            <th style="width: 40px;"></th>
                        </tr>
                    </thead>
                    <tbody id="termTableBody">
                        <?php foreach ($terms as $term): ?>
                            <?php $termManual = isset($term['use_percentage']) && (int) $term['use_percentage'] === 0; ?>
                            <tr class="term-row">
                                <td>
                                    <div class="input-group input-group-sm flex-nowrap">
                                        <span class="input-group-text" title="Centang bila nominal termin dihitung dari persentase. Tidak dicentang: nominal diisi manual.">
                                            <input type="checkbox" class="form-check-input mt-0 term-use-pct" <?= $termManual ? '' : 'checked' ?> aria-label="Pakai persentase">
                                        </span>
                                        <input type="number" name="term_percentage[]" class="form-control form-control-sm term-percentage-input" value="<?= $termManual ? '' : e($term['percentage'] ?? '') ?>" min="0.01" max="100" step="0.01" placeholder="<?= $termManual ? 'tanpa persentase' : 'mis. 30' ?>" <?= $termManual ? 'readonly' : 'required' ?>>
                                    </div>
                                    <input type="hidden" name="term_use_pct[]" class="term-use-pct-flag" value="<?= $termManual ? '0' : '1' ?>">
                                </td>
                                <td><input type="text" name="term_label[]" class="form-control form-control-sm term-label-input" value="<?= e($term['label'] ?? '') ?>" placeholder="mis. Termin 1, Pelunasan" required></td>
                                <td><input type="date" name="term_due_date[]" class="form-control form-control-sm term-duedate-input" value="<?= e($term['due_date'] ?? '') ?>" readonly tabindex="-1"></td>
                                <td class="text-end term-amount-cell">
                                    <span class="term-amount-text<?= $termManual ? ' d-none' : '' ?>">Rp 0.00</span>
                                    <input type="number" name="term_amount[]" class="form-control form-control-sm text-end term-amount-input<?= $termManual ? '' : ' d-none' ?>" value="<?= $termManual ? e($term['amount'] ?? '') : '' ?>" min="0" step="0.01" placeholder="Nominal" aria-label="Nominal termin (manual)">
                                </td>
                                <td class="text-end term-ppn-cell d-none">Rp 0.00</td>
                                <td class="text-end fw-semibold term-total-cell">Rp 0.00</td>
                                <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger btn-remove-term"><i class="bi bi-trash"></i></button></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-light">
                            <td colspan="3" class="text-end fw-bold">Total Keseluruhan</td>
                            <td class="text-end fw-bold" id="sumTermAmount">Rp 0.00</td>
                            <td class="text-end fw-bold d-none" id="sumTermPpn">Rp 0.00</td>
                            <td class="text-end fw-bold" id="sumTermTotal">Rp 0.00</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div id="termPercentWarning" class="small mt-2"></div>

            <?php /* Ringkasan perhitungan (realtime). Baris DPP & PPN hanya tampil bila PPN dihitung. */ ?>
            <div class="d-flex justify-content-end mt-3">
                <table class="table table-sm mb-0" style="max-width: 340px;" id="invoiceSummary">
                    <tr class="ppn-col"><td class="text-muted">Subtotal / DPP</td><td class="text-end" id="sumDpp">Rp 0.00</td></tr>
                    <tr class="d-none"><td class="text-muted" id="sumPpnLabel">PPN</td><td class="text-end" id="sumPpnNominal">Rp 0.00</td></tr>
                    <tr class="fw-bold"><td>Total Invoice</td><td class="text-end" id="sumInvoiceTotal">Rp 0.00</td></tr>
                </table>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Tanda Tangan</label>
                    <?php $curSigner = Signature::normalizeInvoiceSigner($invoice['signer'] ?? null); ?>
                    <select name="signer" class="form-select">
                        <?php foreach (($signerOptions ?? []) as $sk => $sl): ?>
                            <option value="<?= e($sk) ?>" <?= $curSigner === $sk ? 'selected' : '' ?>><?= e($sl) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Pilih penandatangan invoice: Purwati atau Ronny (nama + jabatan dicetak, tanpa gambar tanda tangan).</div>
                </div>
                <div class="col-12">
                    <label class="form-label">Catatan</label>
                    <textarea name="notes" class="form-control" rows="2"><?= e($invoice['notes'] ?? '') ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        <?php /* Tombol pertama = tombol bawaan saat tekan Enter, jadi harus "Simpan" (final), bukan Draft. */ ?>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-save"></i> <?= $isDraftInvoice ? 'Simpan &amp; Terbitkan' : 'Simpan' ?>
        </button>
        <?php if (!$isEdit || $isDraftInvoice): ?>
            <?php /* formnovalidate: draft boleh belum lengkap; Client & Tanggal tetap diperiksa server. */ ?>
            <button type="submit" name="save_mode" value="draft" formnovalidate class="btn btn-outline-secondary"
                    title="Simpan dulu tanpa menerbitkan: belum dihitung sebagai tagihan & belum bisa dibuatkan Tanda Terima">
                <i class="bi bi-file-earmark"></i> Simpan sebagai Draft
            </button>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/sales_invoice" class="btn btn-light border">Batal</a>
    </div>
</form>

<?php if (canQuickAdd('client')): ?>
    <?php $quickAddClientTargetId = 'client_id'; ?>
    <?php require ROOT_PATH . '/app/views/partials/quick_add_client_modal.php'; ?>
<?php endif; ?>

<?php if (canQuickAdd('project')): ?>
    <?php $quickAddProjectTargetId = 'si_project_id'; ?>
    <?php require ROOT_PATH . '/app/views/partials/quick_add_project_modal.php'; ?>
<?php endif; ?>

<?php if (canQuickAdd('item')): ?>
    <?php require ROOT_PATH . '/app/views/partials/quick_add_item_modal.php'; ?>
<?php endif; ?>

<script>
(function () {
    const tableBody = document.getElementById('itemTableBody');
    const termTableBody = document.getElementById('termTableBody');
    const ppnInput = document.getElementById('ppnPercent');
    const invoiceDateInput = document.getElementById('invoiceDate');
    const tempoInput = document.getElementById('invoiceTempo');

    function round2(n) { return Math.round((n + Number.EPSILON) * 100) / 100; }

    // ---------- Perlakuan PPN ----------
    // 'termasuk' (Include PPN) | 'tidak_termasuk' (Exclude PPN).
    // Rumus (SATU sumber di backend: SalesInvoice::calculateTotals(); angka di layar hanya preview):
    //   termasuk       : harga sudah memuat PPN -> PPN tidak dihitung/ditampilkan; Total = harga
    //   tidak_termasuk : dasar bruto -> Total = Jumlah x %, DPP = Total / (1 + PPN%), PPN = Total - DPP
    //                    (Total Exclude == Total Include). Invoice dari Order Penjualan tetap dasar NET
    //                    (PPN ditambahkan: Total = DPP + PPN) -- lihat grossBasis.
    //                    Invoice dari Surat Jalan Order Penjualan juga dasar NET (total harus sama dengan Order):
    //                    grossBasis diubah false saat Surat Jalan dari order dipilih (lihat setOrderBasis()).
    let grossBasis = <?= $soLinked ? 'false' : 'true' ?>;
    function setOrderBasis(fromOrder) {
        grossBasis = !fromOrder;
        const incl = document.getElementById('ppnModeIncl');
        const excl = document.getElementById('ppnModeExcl');
        if (incl) { incl.disabled = !!fromOrder; }
        if (fromOrder && excl && !excl.checked) { excl.checked = true; applyPpnMode(); }
    }
    const ppnModeRadios = document.querySelectorAll('input[name="ppn_mode"]');
    function ppnMode() {
        const checked = document.querySelector('input[name="ppn_mode"]:checked');
        return checked ? checked.value : 'tidak_termasuk';
    }
    function applyPpnMode() {
        const mode = ppnMode();
        // Field PPN hanya aktif bila PPN dihitung. disabled = tidak ikut terkirim (backend memaksa 0 untuk Termasuk PPN).
        ppnInput.disabled = (mode === 'termasuk');
        if (mode === 'tidak_termasuk' && (parseFloat(ppnInput.value) || 0) <= 0) { ppnInput.value = '11'; }
        // Kolom/baris PPN di tabel termin & ringkasan disembunyikan untuk Termasuk PPN.
        document.querySelectorAll('.ppn-col').forEach(function (el) { el.classList.toggle('d-none', mode === 'termasuk'); });
        recalcAll();
    }
    ppnModeRadios.forEach(function (r) { r.addEventListener('change', applyPpnMode); });

    function formatRupiah(num) {
        return 'Rp ' + Number(num || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    /**
     * Jatuh Tempo = Tanggal Invoice + Tempo (hari) -- TIDAK ada field "Jatuh
     * Tempo" tersendiri di form atas (sengaja dihapus atas permintaan user);
     * hasilnya langsung dipakai untuk mengisi kolom "Jatuh Tempo" tiap baris
     * Termin Tagihan di bawah. Murni date arithmetic (bukan berbasis jam/
     * timestamp) -- backend (SalesInvoiceController::computeDueDate()) tetap
     * MENGHITUNG ULANG sales_invoices.jatuh_tempo sendiri saat simpan, nilai
     * di layar sini tidak pernah dikirim/dipercaya langsung.
     * Return null kalau tanggal/tempo belum valid.
     */
    function computeDueDate() {
        const dateVal = invoiceDateInput.value;
        const tempoVal = tempoInput.value.trim();
        if (!dateVal || tempoVal === '') {
            return null;
        }
        const tempo = parseInt(tempoVal, 10);
        if (isNaN(tempo) || tempo < 0) {
            return null;
        }
        const parts = dateVal.split('-').map(Number);
        const d = new Date(parts[0], parts[1] - 1, parts[2]);
        d.setDate(d.getDate() + tempo);
        return d;
    }

    function refreshDueDate() {
        const d = computeDueDate();
        // Jatuh Tempo Termin BUKAN input manual (readonly, lihat form) -- SELALU
        // disamakan dengan Tanggal Invoice + Tempo di SEMUA baris, termasuk yang
        // sudah pernah terisi (beda dari perilaku "isi kalau kosong" sebelumnya).
        // Kosong lagi kalau Tempo/Tanggal belum valid -- konsisten dengan backend
        // (SalesInvoiceController::collectInput() juga selalu memakai nilai ini,
        // mengabaikan apapun yang tersimpan/terkirim dari field ini sebelumnya).
        const iso = d ? (d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0')) : '';
        termTableBody.querySelectorAll('.term-duedate-input').forEach(function (input) {
            input.value = iso;
        });
    }

    invoiceDateInput.addEventListener('change', refreshDueDate);
    tempoInput.addEventListener('input', refreshDueDate);

    function recalcRow(row) {
        const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
        const price = parseFloat((row.querySelector('.price-input').value || '').replace(/,/g, '')) || 0;
        const subtotal = qty * price;
        row.querySelector('.subtotal-cell').textContent = formatRupiah(subtotal);
        return subtotal;
    }

    // Rumus (lihat SalesInvoiceController::calculateTotals() -- backend menghitung
    // ulang persis rumus yang sama saat save, angka di sini murni preview UX):
    //   Jumlah        = SUM(subtotal item)
    //   Nominal termin = Jumlah x %termin
    //   PPN termin     = Nominal termin x PPN%   (BUKAN dari Jumlah)
    //   Total termin   = Nominal termin + PPN termin
    let currentSubtotal = 0;
    function recalcAll() {
        let subtotal = 0;
        tableBody.querySelectorAll('.item-row').forEach(function (row) {
            subtotal += recalcRow(row);
        });
        currentSubtotal = subtotal;
        document.getElementById('sumSubtotal').textContent = formatRupiah(subtotal);

        const mode = ppnMode();
        // Termasuk PPN: PPN tidak dihitung sama sekali. Tidak Termasuk PPN: PPN = Nominal x PPN%, ditambahkan di atas harga.
        const ppnPercent = mode === 'termasuk' ? 0 : (parseFloat(ppnInput.value) || 0);
        let sumAmount = 0, sumPpn = 0, sumTotal = 0;

        let sumPercentage = 0;
        termTableBody.querySelectorAll('.term-row').forEach(function (row) {
            // Tanpa centang persentase = nominal diketik manual (persentase = nominal / Jumlah, hanya info).
            const usePct = row.querySelector('.term-use-pct').checked;
            let pct, amount;
            let ppnAmount, total;
            const grossExclude = grossBasis && mode === 'tidak_termasuk' && ppnPercent > 0;
            if (usePct) {
                pct = parseFloat(row.querySelector('.term-percentage-input').value) || 0;
                if (grossExclude) {
                    total = round2(subtotal * pct / 100);
                    amount = round2(total / (1 + ppnPercent / 100));
                    ppnAmount = round2(total - amount);
                } else {
                    amount = round2(subtotal * pct / 100);
                    ppnAmount = round2(amount * ppnPercent / 100);
                    total = round2(amount + ppnAmount);
                }
            } else {
                // Nominal manual = DPP; PPN = DPP x PPN%; persentase info = bagian dari Jumlah.
                amount = round2(parseFloat(row.querySelector('.term-amount-input').value) || 0);
                ppnAmount = round2(amount * ppnPercent / 100);
                total = round2(amount + ppnAmount);
                pct = subtotal > 0 ? (grossExclude ? total : amount) / subtotal * 100 : 0;
            }

            row.querySelector('.term-amount-text').textContent = formatRupiah(amount);
            row.querySelector('.term-ppn-cell').textContent = formatRupiah(ppnAmount);
            row.querySelector('.term-total-cell').textContent = formatRupiah(total);

            sumPercentage += pct;
            sumAmount += amount;
            sumPpn += ppnAmount;
            sumTotal += total;
        });

        document.getElementById('sumTermAmount').textContent = formatRupiah(sumAmount);
        document.getElementById('sumTermPpn').textContent = formatRupiah(sumPpn);
        document.getElementById('sumTermTotal').textContent = formatRupiah(sumTotal);

        document.getElementById('sumDpp').textContent = formatRupiah(sumAmount);
        document.getElementById('sumPpnNominal').textContent = formatRupiah(sumPpn);
        document.getElementById('sumPpnLabel').textContent = 'PPN (' + (Math.round(ppnPercent * 100) / 100) + '%)';
        document.getElementById('sumInvoiceTotal').textContent = formatRupiah(sumTotal);

        // Peringatan total persentase -- SOFT warning kalau belum 100% (boleh
        // simpan, backend tidak menolak), error tegas kalau lebih dari 100%
        // (backend MEMANG menolak >100.01%, lihat SalesInvoiceController::
        // validateInput() -- ini cuma preview lebih awal supaya user tidak
        // perlu submit dulu baru tahu).
        const pctRounded = Math.round(sumPercentage * 100) / 100;
        const warningEl = document.getElementById('termPercentWarning');
        if (pctRounded > 100.01) {
            warningEl.className = 'small mt-2 text-danger fw-semibold';
            warningEl.textContent = 'Total persentase termin ' + pctRounded + '% -- melebihi 100%, tidak bisa disimpan.';
        } else if (pctRounded < 99.99) {
            warningEl.className = 'small mt-2 text-warning-emphasis fw-semibold';
            warningEl.textContent = 'Total persentase termin invoice ini ' + pctRounded + '%. Hanya informasi, tetap bisa disimpan (sisanya bisa ditagih di invoice lain).';
        } else {
            warningEl.className = 'small mt-2 text-success';
            warningEl.textContent = 'Total persentase termin 100%.';
        }
    }

    tableBody.addEventListener('input', function (e) {
        if (e.target.classList.contains('qty-input') || e.target.classList.contains('price-input')) {
            recalcAll();
        }
    });
    ppnInput.addEventListener('input', recalcAll);

    termTableBody.addEventListener('input', function (e) {
        if (e.target.classList.contains('term-percentage-input') || e.target.classList.contains('term-amount-input')) {
            recalcAll();
        }
    });

    // Checkbox "pakai persentase": tidak dicentang -> kolom persentase mati
    // (readonly, bukan disabled, supaya index array POST tetap sejajar) & kolom
    // Nominal berubah jadi input manual (term_amount[]). Flag 1/0 dikirim lewat
    // hidden term_use_pct[] karena checkbox tak tercentang tidak ikut terkirim.
    // keepValues = true untuk baris yang baru dimuat (jangan timpa nominal tersimpan).
    function applyTermPctMode(row, keepValues) {
        const cb = row.querySelector('.term-use-pct');
        const input = row.querySelector('.term-percentage-input');
        const amountInput = row.querySelector('.term-amount-input');
        const amountText = row.querySelector('.term-amount-text');
        row.querySelector('.term-use-pct-flag').value = cb.checked ? '1' : '0';
        if (cb.checked) {
            input.readOnly = false;
            input.required = true;
            input.placeholder = 'mis. 30';
            amountInput.classList.add('d-none');
            amountText.classList.remove('d-none');
        } else {
            if (!keepValues) {
                // Nominal awal = nominal yang sedang tampil (dari persentase), atau Jumlah penuh bila belum ada persentase.
                const pct = parseFloat(input.value);
                amountInput.value = round2(pct > 0 ? currentSubtotal * pct / 100 : currentSubtotal) || '';
                input.value = '';
            }
            input.readOnly = true;
            input.required = false;
            input.placeholder = 'tanpa persentase';
            amountInput.classList.remove('d-none');
            amountText.classList.add('d-none');
        }
    }
    termTableBody.addEventListener('change', function (e) {
        if (e.target.classList.contains('term-use-pct')) {
            applyTermPctMode(e.target.closest('.term-row'), false);
            const ai = e.target.closest('.term-row').querySelector('.term-amount-input');
            if (!e.target.checked) { ai.focus(); }
            recalcAll();
        }
    });

    termTableBody.addEventListener('click', function (e) {
        const removeBtn = e.target.closest('.btn-remove-term');
        if (removeBtn) {
            const rows = termTableBody.querySelectorAll('.term-row');
            if (rows.length <= 1) {
                alert('Minimal harus ada 1 baris termin.');
                return;
            }
            removeBtn.closest('.term-row').remove();
            recalcAll();
        }
    });

    document.getElementById('btnAddTerm').addEventListener('click', function () {
        const tr = document.createElement('tr');
        tr.className = 'term-row';
        tr.innerHTML =
            '<td><div class="input-group input-group-sm flex-nowrap">' +
                '<span class="input-group-text" title="Centang bila nominal termin dihitung dari persentase"><input type="checkbox" class="form-check-input mt-0 term-use-pct" checked aria-label="Pakai persentase"></span>' +
                '<input type="number" name="term_percentage[]" class="form-control form-control-sm term-percentage-input" min="0.01" max="100" step="0.01" placeholder="mis. 30" required></div>' +
                '<input type="hidden" name="term_use_pct[]" class="term-use-pct-flag" value="1"></td>' +
            '<td><input type="text" name="term_label[]" class="form-control form-control-sm term-label-input" placeholder="mis. Termin 1, Pelunasan" required></td>' +
            '<td><input type="date" name="term_due_date[]" class="form-control form-control-sm term-duedate-input" readonly tabindex="-1"></td>' +
            '<td class="text-end term-amount-cell"><span class="term-amount-text">Rp 0.00</span>' +
                '<input type="number" name="term_amount[]" class="form-control form-control-sm text-end term-amount-input d-none" min="0" step="0.01" placeholder="Nominal" aria-label="Nominal termin (manual)"></td>' +
            '<td class="text-end term-ppn-cell d-none">Rp 0.00</td>' +
            '<td class="text-end fw-semibold term-total-cell">Rp 0.00</td>' +
            '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger btn-remove-term"><i class="bi bi-trash"></i></button></td>';
        termTableBody.appendChild(tr);
        refreshDueDate(); // isi Jatuh Tempo baris baru ini dari Tempo utama (kalau sudah dihitung)
        recalcAll();
    });

    const itemSelectOptionsHtml = document.getElementById('itemSelectOptionsTemplate').innerHTML;
    const hasQuickAddItem = document.getElementById('modalQuickAddItem') !== null;

    // Barang dipilih dari dropdown -> isi item_id[]/description[]/unit[] +
    // hint kode barang. Deskripsi & satuan tetap boleh diedit manual setelahnya
    // (dropdown ini cuma prefill, bukan field wajib -- baris jasa freetext tetap
    // valid tanpa memilih apapun di sini).
    tableBody.addEventListener('change', function (e) {
        if (!e.target.classList.contains('item-select')) {
            return;
        }
        const select = e.target;
        const row = select.closest('.item-row');
        const opt = select.options[select.selectedIndex];
        const idInput = row.querySelector('.item-id-input');
        const descInput = row.querySelector('.description-input');
        const unitInput = row.querySelector('.unit-input');
        const codeHint = row.querySelector('.item-code-hint');

        if (opt.value) {
            idInput.value = opt.value;
            descInput.value = opt.textContent.trim();
            unitInput.value = opt.dataset.unit || '';
            codeHint.textContent = opt.dataset.itemcode ? ('Kode: ' + opt.dataset.itemcode) : '';
        } else {
            idInput.value = '';
            codeHint.textContent = '';
        }
    });

    tableBody.addEventListener('click', function (e) {
        const removeBtn = e.target.closest('.btn-remove-row');
        if (removeBtn) {
            const rows = tableBody.querySelectorAll('.item-row');
            if (rows.length <= 1) {
                alert('Minimal harus ada 1 baris item.');
                return;
            }
            removeBtn.closest('.item-row').remove();
            recalcAll();
            return;
        }

        const quickAddBtn = e.target.closest('.btn-quick-add-item');
        if (quickAddBtn && hasQuickAddItem) {
            window.__quickAddItemTarget = quickAddBtn.closest('.item-row').querySelector('.item-select');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalQuickAddItem')).show();
        }
    });

    document.getElementById('btnAddRow').addEventListener('click', function () {
        const tr = document.createElement('tr');
        tr.className = 'item-row';
        tr.innerHTML =
            '<td>' +
                '<div class="input-group input-group-sm mb-1">' +
                    '<select class="form-select item-select">' + itemSelectOptionsHtml + '</select>' +
                    (hasQuickAddItem ? '<button type="button" class="btn btn-outline-secondary btn-quick-add-item" title="Tambah Barang Baru"><i class="bi bi-plus-lg"></i></button>' : '') +
                '</div>' +
                '<div class="small text-muted item-code-hint mb-1"></div>' +
                '<input type="hidden" name="item_id[]" class="item-id-input" value="">' +
                '<input type="hidden" name="so_item_id[]" class="so-item-id-input" value="">' +
                '<input type="text" name="description[]" class="form-control form-control-sm description-input" placeholder="Deskripsi pekerjaan/barang (boleh diedit bebas)" required>' +
            '</td>' +
            '<td><input type="number" name="qty[]" class="form-control form-control-sm qty-input" min="0.01" step="0.01" required></td>' +
            '<td><input type="text" name="unit[]" class="form-control form-control-sm unit-input" list="unitOptions" placeholder="Pilih/ketik satuan" required></td>' +
            '<td><input type="text" name="unit_price[]" class="form-control form-control-sm price-input currency-input" inputmode="numeric" placeholder="0" required></td>' +
            '<td class="text-end subtotal-cell">Rp 0.00</td>' +
            '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger btn-remove-row"><i class="bi bi-trash"></i></button></td>';
        tableBody.appendChild(tr);
    });

    // ---------- Invoice dari Order Penjualan: tambah baris hanya dari barang order ----------
    // (Backend tetap memvalidasi ulang: barang, satuan, harga & batas qty diambil dari order, bukan dari angka di layar.)
    const orderLines = <?= json_encode(array_values($orderLines), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const orderPickerBtn = document.getElementById('btnAddOrderLine');
    if (orderPickerBtn) {
        const picker = document.getElementById('orderLinePicker');
        orderPickerBtn.addEventListener('click', function () {
            const line = orderLines.find(function (l) { return String(l.so_item_id) === picker.value; });
            if (!line) { alert('Pilih barang dari Order Penjualan terlebih dahulu.'); return; }
            document.getElementById('btnAddRow').click();
            const rows = tableBody.querySelectorAll('.item-row');
            const row = rows[rows.length - 1];
            row.querySelector('.item-select').closest('.input-group').classList.add('d-none');
            row.querySelector('.item-code-hint').classList.add('d-none');
            row.querySelector('.item-id-input').value = line.item_id || '';
            row.querySelector('.so-item-id-input').value = line.so_item_id;
            row.querySelector('.description-input').value = line.description;
            const unit = row.querySelector('.unit-input');
            unit.value = line.unit; unit.readOnly = true; unit.classList.add('bg-light');
            const price = row.querySelector('.price-input');
            price.value = Number(line.unit_price || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            price.readOnly = true; price.classList.add('bg-light');
            const qty = row.querySelector('.qty-input');
            qty.max = line.max_qty; qty.value = line.max_qty;
            picker.value = '';
            if (typeof window.resyncSearchableSelect === 'function') { window.resyncSearchableSelect(picker); }
            recalcAll();
        });
    }

    // ---------- Kategori Invoice: Barang / Jasa ----------
    // Jasa = baris item hanya deskripsi bebas (picker Master Barang disembunyikan & item_id dikosongkan).
    const categorySelect = document.getElementById('invoiceCategorySelect');
    const isJasa = function () { return categorySelect && categorySelect.value === 'jasa'; };

    function applyCategoryToRow(row) {
        const jasa = isJasa();
        const group = row.querySelector('.item-select') ? row.querySelector('.item-select').closest('.input-group') : null;
        if (group) { group.classList.toggle('d-none', jasa); }
        const hint = row.querySelector('.item-code-hint');
        if (hint) { hint.classList.toggle('d-none', jasa); }
        const desc = row.querySelector('.description-input');
        if (desc) {
            desc.placeholder = jasa ? 'Deskripsi jasa / pekerjaan' : 'Deskripsi pekerjaan/barang (boleh diedit bebas)';
        }
        if (jasa) {
            const idInput = row.querySelector('.item-id-input');
            if (idInput) { idInput.value = ''; }
            if (hint) { hint.textContent = ''; }
            const sel = row.querySelector('.item-select');
            if (sel && sel.value) {
                sel.value = '';
                if (typeof window.resyncSearchableSelect === 'function') { window.resyncSearchableSelect(sel); }
            }
        }
    }
    function applyCategory() {
        tableBody.querySelectorAll('.item-row').forEach(applyCategoryToRow);
    }
    if (categorySelect) {
        categorySelect.addEventListener('change', applyCategory);
        // Baris baru (tombol Tambah Baris / "+" di sebelah hapus) ikut kategori yang aktif.
        new MutationObserver(function (muts) {
            muts.forEach(function (m) {
                m.addedNodes.forEach(function (n) {
                    if (n.nodeType === 1 && n.classList.contains('item-row')) { applyCategoryToRow(n); }
                });
            });
        }).observe(tableBody, { childList: true });
        applyCategory();
    }

    // ---------- Surat Jalan (khusus Jenis Invoice = Lampu & Kategori = Barang) ----------
    const typeSelect = document.getElementById('invoiceTypeSelect');

    // Preview nomor otomatis ikut Jenis Invoice (hanya form Tambah).
    const numberPreview = document.getElementById('invoice_number');
    const kindSelect = document.getElementById('documentKindSelect');
    if (numberPreview && typeSelect && numberPreview.dataset.previewProject !== undefined) {
        const refreshNumberPreview = function () {
            if (kindSelect && kindSelect.value === 'proforma') {
                numberPreview.value = (typeSelect.value === 'lampu'
                    ? numberPreview.dataset.previewProformaLampu
                    : numberPreview.dataset.previewProformaProject) || '';
                return;
            }
            numberPreview.value = (typeSelect.value === 'lampu'
                ? numberPreview.dataset.previewLampu
                : numberPreview.dataset.previewProject) || '';
        };
        typeSelect.addEventListener('change', refreshNumberPreview);
        if (kindSelect) { kindSelect.addEventListener('change', refreshNumberPreview); }
        refreshNumberPreview();
    }

    const dnWrap = document.getElementById('dnLinkWrap');
    const dnSelect = document.getElementById('dnLinkSelect');
    if (dnWrap && dnSelect && typeSelect) {
        const dnHint = document.getElementById('dnLinkHint');
        const dnErr = document.getElementById('dnLinkError');
        const clientSelect = document.getElementById('client_id');
        const dnHintDefault = dnHint.textContent;
        let dnSeq = 0;

        function resync(sel) {
            if (typeof window.resyncSearchableSelect === 'function') { window.resyncSearchableSelect(sel); }
        }
        function showDnError(msg) {
            dnErr.textContent = msg || '';
            dnErr.classList.toggle('d-none', !msg);
        }
        function clearDnSelect() {
            dnSelect.value = '';
            resync(dnSelect);
            dnHint.textContent = dnHintDefault;
        }
        // Lepas kunci harga/qty & ikatan order dari baris yang tadinya diisi dari Surat Jalan order.
        function releaseLocks() {
            if (!<?= $soLinked ? 'true' : 'false' ?>) { setOrderBasis(false); recalcAll(); }
            tableBody.querySelectorAll('.item-row').forEach(function (row) {
                row.querySelector('.so-item-id-input').value = '';
                const price = row.querySelector('.price-input');
                price.readOnly = false; price.classList.remove('bg-light');
                row.querySelector('.qty-input').removeAttribute('max');
            });
        }
        function applyType() {
            const lampu = typeSelect.value === 'lampu' && !isJasa();
            dnWrap.classList.toggle('d-none', !lampu);
            dnSelect.disabled = !lampu;      // disabled = tidak ikut terkirim
            if (!lampu && dnSelect.value) { clearDnSelect(); releaseLocks(); }
            showDnError('');
        }
        typeSelect.addEventListener('change', applyType);
        if (categorySelect) { categorySelect.addEventListener('change', applyType); }
        applyType();

        function money(n) { return Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

        function fillRow(row, it) {
            const sel = row.querySelector('.item-select');
            sel.value = it.item_id ? String(it.item_id) : '';
            if (it.item_id && sel.value === String(it.item_id)) {
                sel.dispatchEvent(new Event('change', { bubbles: true }));   // isi hint kode barang
            }
            resync(sel);
            row.querySelector('.item-id-input').value = it.item_id || '';
            row.querySelector('.so-item-id-input').value = it.sales_order_item_id || '';
            row.querySelector('.description-input').value = it.description;
            row.querySelector('.unit-input').value = it.unit;
            const qty = row.querySelector('.qty-input');
            qty.value = it.qty;
            const price = row.querySelector('.price-input');
            price.value = money(it.unit_price);
            if (it.sales_order_item_id) {
                qty.max = it.qty;                       // tidak boleh melebihi qty pada Surat Jalan
                price.readOnly = true; price.classList.add('bg-light');   // harga mengikuti Order Penjualan
            } else {
                qty.removeAttribute('max');
                price.readOnly = false; price.classList.remove('bg-light');
            }
        }

        function applyDeliveryNote(j) {
            const dn = j.delivery_note;
            if (clientSelect) {
                clientSelect.value = String(dn.client_id);
                resync(clientSelect);
                clientSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            let rows = tableBody.querySelectorAll('.item-row');
            for (let i = rows.length - 1; i >= 1; i--) { rows[i].remove(); }
            for (let i = 1; i < j.items.length; i++) { document.getElementById('btnAddRow').click(); }
            rows = tableBody.querySelectorAll('.item-row');
            j.items.forEach(function (it, i) { fillRow(rows[i], it); });

            setOrderBasis(!!dn.from_order);
            if (dn.from_order) {
                const cn = document.querySelector('[name="contract_number"]');
                const cd = document.querySelector('[name="contract_date"]');
                if (cn && !cn.value) { cn.value = dn.po_number || ''; }
                if (cd && !cd.value) { cd.value = dn.po_date || ''; }
                if (dn.ppn_percent !== null) { ppnInput.value = dn.ppn_percent; }
            }
            dnHint.textContent = 'Terisi dari Surat Jalan ' + dn.delivery_number + ' (' + dn.client_name + ')' +
                (dn.from_order ? ' - Order Penjualan ' + dn.order_number + ', harga mengikuti order.' : '. Isi Harga Satuan manual.');
            recalcAll();
        }

        dnSelect.addEventListener('change', function () {
            const id = dnSelect.value;
            showDnError('');
            if (!id) { dnHint.textContent = dnHintDefault; releaseLocks(); return; }
            const seq = ++dnSeq;
            dnHint.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Mengambil data Surat Jalan...';
            fetch('<?= BASE_URL ?>/index.php?module=sales_invoice&action=ajaxDeliveryNote&id=' + encodeURIComponent(id),
                  { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw new Error(j.error || 'Gagal memuat Surat Jalan.'); } return j; }); })
                .then(function (j) {
                    if (seq !== dnSeq) { return; }
                    const hasData = Array.prototype.some.call(tableBody.querySelectorAll('.description-input'), function (i) { return i.value.trim() !== ''; });
                    if (!hasData) { applyDeliveryNote(j); return; }
                    confirmAction('Baris item yang sudah diisi akan diganti dengan barang dari Surat Jalan ' + j.delivery_note.delivery_number + '. Lanjutkan?', 'Ya, ganti').then(function (ok) {
                        if (seq !== dnSeq) { return; }
                        if (ok) { applyDeliveryNote(j); } else { clearDnSelect(); }
                    });
                })
                .catch(function (e) {
                    if (seq !== dnSeq) { return; }
                    clearDnSelect();
                    showDnError(e.message);
                });
        });
    }

    applyPpnMode();   // sinkronkan field/kolom PPN dengan pilihan tersimpan + hitung awal
    refreshDueDate();
})();
</script>
