<?php
/**
 * Detail Form -- isian satu form ditampilkan rapi per jenis.
 * Butuh: $form (baris + 'd'), $d (isian ter-decode), $creatorName.
 */
$type   = $form['form_type'];
$money  = fn($v) => 'Rp ' . number_format((float) $v, 2, ',', '.');
$qtyFmt = fn($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
$val    = function ($v) {
    $v = trim((string) $v);
    return $v === '' ? '<span class="text-muted">-</span>' : nl2br(e($v));
};
$row = function (string $label, $value, bool $raw = false) use ($val) {
    echo '<div class="row py-2 border-bottom mx-0"><div class="col-sm-4 col-lg-3 text-muted small">' . e($label)
        . '</div><div class="col-sm-8 col-lg-9">' . ($raw ? $value : $val($value)) . '</div></div>';
};
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h4 class="mb-0"><?= ($form['form_number'] ?? '') !== '' ? e($form['form_number']) : e(FormDocument::typeLabel($type)) ?></h4>
        <small class="text-muted">Detail Form &middot; <?= e(FormDocument::typeLabel($type)) ?></small>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (can('form', 'create')): ?>
            <a href="<?= BASE_URL ?>/form/create" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Tambah Form</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/form/print/<?= (int) $form['id'] ?>" class="btn btn-outline-dark" target="_blank">
            <i class="bi bi-printer"></i> Cetak
        </a>
        <?php if (can('form', 'edit')): ?>
            <a href="<?= BASE_URL ?>/form/edit/<?= (int) $form['id'] ?>" class="btn btn-outline-primary">
                <i class="bi bi-pencil"></i> Edit
            </a>
        <?php endif; ?>
        <?php if (can('form', 'delete')): ?>
            <form method="POST" action="<?= BASE_URL ?>/index.php?module=form&action=delete"
                  class="js-confirm-delete" data-message="Hapus form &quot;<?= e($form['summary']) ?>&quot;?">
                <?= csrfField() ?>
                <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i> Hapus</button>
            </form>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/form" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
    </div>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="card-section-title mb-2">Informasi Dokumen</div>
        <?php
        $row('Jenis Form', e(FormDocument::typeLabel($type)), true);
        $row('No. Dokumen', $form['form_number'] ?? '');
        $row('Ringkasan', $form['summary'] ?? '');
        $row('Dibuat oleh', $creatorName ?? '');
        $row('Dibuat pada', formatTanggal($form['created_at']) . ' ' . date('H:i', strtotime((string) $form['created_at'])), true);
        if (!empty($form['updated_at']) && $form['updated_at'] !== $form['created_at']) {
            $row('Terakhir diubah', formatTanggal($form['updated_at']) . ' ' . date('H:i', strtotime((string) $form['updated_at'])), true);
        }
        ?>
    </div>
</div>

<?php if ($type === 'pengiriman'): ?>
    <div class="row g-3 mb-3">
        <?php foreach (['to' => 'Kepada', 'from' => 'Pengirim'] as $p => $title): ?>
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="card-section-title mb-2"><?= e($title) ?></div>
                        <?php
                        $row('Nama', $d["{$p}_name"] ?? '');
                        $row('Perusahaan', $d["{$p}_company"] ?? '');
                        $row('Alamat', $d["{$p}_address"] ?? '');
                        $row('Kota', $d["{$p}_city"] ?? '');
                        $row('Kode Pos', $d["{$p}_postal_code"] ?? '');
                        $row('No. Telp', $d["{$p}_phone"] ?? '');
                        ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

<?php elseif ($type === 'kwitansi'): ?>
    <?php $kwAmount = (float) ($d['amount'] ?? 0); ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="card-section-title mb-2">Isi Kwitansi</div>
            <?php
            $row('Sudah terima dari', $d['received_from'] ?? '');
            $row('Jumlah uang', '<strong>' . e($money($kwAmount)) . '</strong>', true);
            $row('Terbilang', ucwords(terbilang($kwAmount)) . ' Rupiah');
            $row('Untuk pembayaran', $d['purpose'] ?? '');
            $row('Kota', $d['city'] ?? '');
            $row('Tanggal', !empty($d['form_date']) ? formatTanggal($d['form_date']) : '');
            $row('Penandatangan', $d['signer_name'] ?? '');
            ?>
        </div>
    </div>

<?php elseif ($type === 'order_form'): ?>
    <?php
    $ofItems = $d['items'] ?? [];
    $ofSubtotal = 0.0;
    foreach ($ofItems as &$ofIt) {
        $ofIt['amount'] = round((float) $ofIt['qty'] * (float) $ofIt['price'], 2);
        $ofSubtotal += $ofIt['amount'];
    }
    unset($ofIt);
    $ofTax = round($ofSubtotal * (float) ($d['tax_percent'] ?? 0) / 100, 2);
    $ofTotal = $ofSubtotal + $ofTax;
    $payLabel = ['cash' => 'Cash', 'transfer' => 'Transfer'][$d['payment'] ?? ''] ?? '';
    ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="card-section-title mb-2">Data Pemesan</div>
            <?php
            $row('Tanggal', !empty($d['order_date']) ? formatTanggal($d['order_date']) : '');
            $row('Nama', $d['name'] ?? '');
            $row('Telepon', $d['phone'] ?? '');
            $row('Email', $d['email'] ?? '');
            $row('Alamat', $d['address'] ?? '');
            $row('Pembayaran', $payLabel);
            $row('Catatan', $d['notes'] ?? '');
            ?>
        </div>
    </div>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body p-0">
            <div class="card-section-title px-3 pt-3 mb-2">Daftar Barang</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr><th style="width:50px;">No</th><th class="text-end">Qty</th><th>Deskripsi</th><th class="text-end">Harga</th><th class="text-end">Jumlah</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ofItems as $i => $it): ?>
                            <tr>
                                <td data-label="No"><?= $i + 1 ?></td>
                                <td data-label="Qty" class="text-end"><?= e($qtyFmt($it['qty'])) ?></td>
                                <td data-label="Deskripsi"><?= e($it['description']) ?></td>
                                <td data-label="Harga" class="text-end text-nowrap"><?= e($money($it['price'])) ?></td>
                                <td data-label="Jumlah" class="text-end text-nowrap"><?= e($money($it['amount'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr><td colspan="4" class="text-end text-muted">Subtotal</td><td class="text-end text-nowrap"><?= e($money($ofSubtotal)) ?></td></tr>
                        <?php if ($ofTax > 0): ?>
                            <tr><td colspan="4" class="text-end text-muted">Pajak (<?= e($qtyFmt($d['tax_percent'] ?? 0)) ?>%)</td><td class="text-end text-nowrap"><?= e($money($ofTax)) ?></td></tr>
                        <?php endif; ?>
                        <tr class="fw-bold"><td colspan="4" class="text-end">Total</td><td class="text-end text-nowrap"><?= e($money($ofTotal)) ?></td></tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

<?php elseif ($type === 'bon_sementara'): ?>
    <?php
    $bonItems = $d['items'] ?? [];
    $bonTotal = 0.0;
    foreach ($bonItems as $bi) {
        $bonTotal += (float) $bi['amount'];
    }
    ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="card-section-title mb-2">Data Pengajuan</div>
            <?php
            $row('Nama', $d['name'] ?? '');
            $row('Jabatan', $d['position'] ?? '');
            $row('Keperluan', $d['purpose'] ?? '');
            $row('Tgl. Pengajuan', !empty($d['request_date']) ? formatTanggal($d['request_date']) : '');
            $row('Kota', $d['city'] ?? '');
            $row('Disetujui', $d['approved_by'] ?? '');
            $row('Mengetahui', $d['known_by'] ?? '');
            $row('Dibuat', $d['made_by'] ?? '');
            ?>
        </div>
    </div>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body p-0">
            <div class="card-section-title px-3 pt-3 mb-2">Estimasi Rincian Pengeluaran</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr><th style="width:50px;">No</th><th>Rincian</th><th class="text-end">Total</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bonItems as $i => $it): ?>
                            <tr>
                                <td data-label="No"><?= $i + 1 ?></td>
                                <td data-label="Rincian"><?= nl2br(e($it['description'])) ?></td>
                                <td data-label="Total" class="text-end text-nowrap"><?= e($money($it['amount'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="fw-bold"><td colspan="2" class="text-end">Total Pengeluaran</td><td class="text-end text-nowrap"><?= e($money($bonTotal)) ?></td></tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

<?php elseif ($type === 'tanda_terima'): ?>
    <?php $ttItems = $d['items'] ?? []; ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="card-section-title mb-2">Penerima</div>
            <?php
            $row('Kepada', $d['to_name'] ?? '');
            $row('Alamat', $d['address'] ?? '');
            ?>
        </div>
    </div>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body p-0">
            <div class="card-section-title px-3 pt-3 mb-2">Dokumen yang Diterima</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr><th style="width:50px;">No</th><th>Jenis Dokumen</th><th>Jumlah</th><th>Keterangan</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ttItems as $i => $it): ?>
                            <tr>
                                <td data-label="No"><?= $i + 1 ?></td>
                                <td data-label="Jenis Dokumen"><?= e($it['document'] ?? '') ?></td>
                                <td data-label="Jumlah"><?= e($it['qty'] ?? '') ?></td>
                                <td data-label="Keterangan"><?= e($it['note'] ?? '') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>
