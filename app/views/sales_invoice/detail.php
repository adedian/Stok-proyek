<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><?= e($invoice['invoice_number']) ?></h4>
        <small class="text-muted">Detail Invoice Keluar</small>
    </div>
    <div class="d-flex gap-2">
        <?php if (can('sales_invoice', 'create')): ?>
            <a href="<?= BASE_URL ?>/sales_invoice/create" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Tambah Invoice</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/sales_invoice/print?ids=<?= (int) $invoice['id'] ?>"
           class="btn btn-outline-dark" target="_blank">
            <i class="bi bi-printer"></i> Cetak Invoice
        </a>
        <?php if (can('sales_invoice', 'edit') && empty($editBlock)): ?>
            <a href="<?= BASE_URL ?>/sales_invoice/edit/<?= (int) $invoice['id'] ?>" class="btn btn-outline-primary">
                <i class="bi bi-pencil"></i> Edit
            </a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/sales_invoice" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
    </div>
</div>

<?php if (!empty($invoice['sales_order_id'])): ?>
    <div class="alert alert-secondary small mb-3">
        <i class="bi bi-bag-check"></i> Invoice ini diterbitkan dari Order Penjualan
        <a href="<?= BASE_URL ?>/sales_order/detail/<?= (int) $invoice['sales_order_id'] ?>" class="fw-semibold"><?= e($invoice['sales_order_number']) ?></a>
        (PO Customer <strong><?= e($invoice['sales_order_po_number']) ?></strong>).
        <?php if (($invoice['status'] ?? 'final') === 'draft' && empty($editBlock)): ?>
            Selama masih Draft dan belum ada pembayaran, invoice bisa diedit langsung tanpa membatalkan Order Penjualan.
        <?php else: ?>
            Jumlah barangnya terikat ke pemenuhan order.
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if (!empty($editBlock) && can('sales_invoice', 'edit')): ?>
    <div class="alert alert-warning small mb-3">
        <i class="bi bi-lock-fill"></i> <strong><?= e($editBlock['title']) ?></strong><br>
        <?= e($editBlock['message']) ?>
    </div>
<?php endif; ?>

<?php if (($invoice['status'] ?? 'final') === 'draft'): ?>
    <div class="alert alert-secondary small mb-3">
        <i class="bi bi-file-earmark"></i> Invoice ini masih <strong>Draft</strong> &mdash; belum dihitung sebagai tagihan dan belum bisa dibuatkan Tanda Terima.
        <?php if (can('sales_invoice', 'edit') && empty($editBlock)): ?>
            Buka <a href="<?= BASE_URL ?>/sales_invoice/edit/<?= (int) $invoice['id'] ?>" class="fw-semibold">Edit</a> lalu klik <strong>Simpan &amp; Terbitkan</strong> untuk menerbitkannya.
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($isBilled): ?>
    <div class="alert alert-info small mb-3">
        <i class="bi bi-info-circle"></i> Invoice ini sudah tercatat di sebuah Tanda Terima.
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <div class="row g-3 mb-2">
                    <div class="col-md-3">
                        <div class="text-muted small">Jenis Invoice</div>
                        <div class="fw-semibold">
                            <span class="badge <?= $invoice['invoice_type'] === 'lampu' ? 'text-bg-warning' : 'text-bg-info' ?>">
                                <?= $invoice['invoice_type'] === 'lampu' ? 'Lampu' : 'Project' ?>
                            </span>
                            <span class="badge <?= ($invoice['invoice_category'] ?? 'barang') === 'jasa' ? 'text-bg-success' : 'text-bg-primary' ?>">
                                <?= ($invoice['invoice_category'] ?? 'barang') === 'jasa' ? 'Invoice Jasa' : 'Invoice Barang' ?>
                            </span>
                            <?php if (($invoice['document_kind'] ?? 'invoice') === 'proforma'): ?>
                                <span class="badge text-bg-secondary">Proforma Invoice</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted small">Client</div>
                        <div class="fw-semibold"><?= e($invoice['client_name']) ?> (<?= e($invoice['client_code']) ?>)</div>
                        <?php if (!empty($invoice['client_address'])): ?>
                            <div class="text-muted small"><?= nl2br(e($invoice['client_address'])) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Project</div>
                        <div class="fw-semibold"><?= e($invoice['project_name'] ?? '-') ?></div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted small">Tanggal Invoice</div>
                        <div class="fw-semibold"><?= formatTanggal($invoice['invoice_date']) ?></div>
                    </div>
                    <div class="col-md-2">
                        <div class="text-muted small">Tempo</div>
                        <div class="fw-semibold"><?= !empty($invoice['tempo']) || $invoice['tempo'] === '0' ? (int) $invoice['tempo'] . ' hari' : '-' ?></div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted small">Jatuh Tempo</div>
                        <div class="fw-semibold"><?= !empty($invoice['jatuh_tempo']) ? formatTanggal($invoice['jatuh_tempo']) : '-' ?></div>
                    </div>
                    <?php if (!empty($invoice['delivery_note_id'])): ?>
                        <div class="col-md-4">
                            <div class="text-muted small">Surat Jalan</div>
                            <div class="fw-semibold">
                                <a href="<?= BASE_URL ?>/delivery_note/print/<?= (int) $invoice['delivery_note_id'] ?>" target="_blank" class="text-decoration-none">
                                    <i class="bi bi-truck"></i> <?= e($invoice['linked_delivery_number']) ?>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="col-md-4">
                        <div class="text-muted small">No. Kontrak</div>
                        <div class="fw-semibold"><?= e($invoice['contract_number'] ?? '-') ?></div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">No. Faktur Pajak</div>
                        <div class="fw-semibold"><?= e($invoice['tax_invoice_number'] ?? '-') ?></div>
                    </div>
                    <?php
                        $ppnMode = $invoice['ppn_mode'] ?? 'tidak_termasuk';
                        $showPpn = $ppnMode !== 'termasuk';
                    ?>
                    <div class="col-md-4">
                        <div class="text-muted small">Perlakuan PPN</div>
                        <div class="fw-semibold">
                            <?php if ($ppnMode === 'termasuk'): ?>
                                Include PPN
                            <?php else: ?>
                                Exclude PPN (PPN <?= e(formatPercent($invoice['ppn_percent'])) ?>%)
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="table-responsive mt-2">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Deskripsi</th>
                                <th class="text-end">Qty</th>
                                <th>Satuan</th>
                                <th class="text-end">Harga Satuan</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $it): ?>
                                <tr>
                                    <td><?= e($it['description']) ?></td>
                                    <td class="text-end"><?= number_format((float) $it['qty'], 2, ',', '.') ?></td>
                                    <td><?= e($it['unit']) ?></td>
                                    <td class="text-end"><?= formatRupiah($it['unit_price']) ?></td>
                                    <td class="text-end"><?= formatRupiah($it['subtotal']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr><td colspan="4" class="text-end fw-semibold">Jumlah</td><td class="text-end fw-semibold"><?= formatRupiah($invoice['subtotal']) ?></td></tr>
                            <tr class="table-light"><td colspan="4" class="text-end fw-bold">Total (semua termin)</td><td class="text-end fw-bold"><?= formatRupiah($invoice['total_amount']) ?></td></tr>
                        </tfoot>
                    </table>
                </div>

                <?php if (!empty($invoice['notes'])): ?>
                    <div class="mt-3">
                        <div class="text-muted small">Catatan</div>
                        <div><?= nl2br(e($invoice['notes'])) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <label class="form-label mb-2 fw-semibold">Termin Tagihan</label>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 entry-cards">
                        <thead class="table-light">
                            <tr>
                                <th>Label</th>
                                <th class="text-end">%</th>
                                <th>Jatuh Tempo</th>
                                <th class="text-end">Nominal</th>
                                <?php if ($showPpn): ?><th class="text-end">PPN</th><?php endif; ?>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($terms as $t): ?>
                                <tr>
                                    <td><?= e($t['label']) ?></td>
                                    <td class="text-end"><?= (int) ($t['use_percentage'] ?? 1) === 1 ? formatPercent($t['percentage']) . '%' : '-' ?></td>
                                    <td><?= !empty($t['due_date']) ? formatTanggal($t['due_date']) : '-' ?></td>
                                    <td class="text-end"><?= formatRupiah($t['amount']) ?></td>
                                    <?php if ($showPpn): ?><td class="text-end"><?= formatRupiah($t['ppn_amount']) ?></td><?php endif; ?>
                                    <td class="text-end fw-semibold"><?= formatRupiah($t['total_amount']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <div class="text-muted small">Tanda Tangan</div>
                <div class="fw-semibold"><?= e($invoice['signature_name'] ?? '-') ?></div>
                <?php if (!empty($invoice['signature_position'])): ?>
                    <div class="text-muted small"><?= e($invoice['signature_position']) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
