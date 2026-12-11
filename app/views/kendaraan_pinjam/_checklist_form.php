<?php
/**
 * Tabel checklist EDITABLE (nomor 1-25): Baik / Rusak + keterangan.
 * Variabel: $names (no => nama area; kosong utk baris bebas boleh diisi), $freeNames (true = baris 17-25 nama bisa diketik),
 *           $posted (isi POST untuk mengisi ulang), $compare (no => baris checklist serah terima, utk kolom pembanding), $tableId
 */
$freeNames = $freeNames ?? true;
$compare = $compare ?? [];
$posted = $posted ?? [];
$pc = (isset($posted['chk_cond']) && is_array($posted['chk_cond'])) ? $posted['chk_cond'] : [];
$pn = (isset($posted['chk_note']) && is_array($posted['chk_note'])) ? $posted['chk_note'] : [];
$pnm = (isset($posted['chk_name']) && is_array($posted['chk_name'])) ? $posted['chk_name'] : [];
?>
<div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
    <div class="small text-muted">Pilih kondisi tiap area. Keterangan <strong>wajib</strong> bila Rusak.</div>
    <button type="button" class="btn btn-sm btn-outline-success kdr-all-good" data-scope="<?= e($tableId) ?>"><i class="bi bi-check2-all"></i> Tandai semua Baik</button>
</div>
<div class="table-responsive">
    <table class="table table-bordered align-middle mb-0 kdr-check-table" id="<?= e($tableId) ?>">
        <thead class="table-light text-center">
            <tr>
                <th rowspan="2" style="width:42px">No</th>
                <th rowspan="2">Area Inspeksi</th>
                <?php if ($compare): ?><th rowspan="2" style="width:90px">Saat Serah Terima</th><?php endif; ?>
                <th colspan="2" style="width:150px">Kondisi</th>
                <th rowspan="2">Keterangan</th>
            </tr>
            <tr><th style="width:70px">Baik</th><th style="width:70px">Rusak</th></tr>
        </thead>
        <tbody>
            <?php for ($no = 1; $no <= VehicleLoan::LAST_ROW; $no++):
                $isStd = $no <= 16;
                $name = $isStd ? VehicleLoan::STANDARD_ITEMS[$no] : ($names[$no] ?? ($pnm[$no] ?? ''));
                $name = is_string($name) ? $name : '';
                $cond = is_string($pc[$no] ?? null) ? $pc[$no] : '';
                $note = is_string($pn[$no] ?? null) ? $pn[$no] : '';
                $cmp = $compare[$no] ?? null;
                $nameReadonly = $isStd || !$freeNames;
            ?>
                <tr>
                    <td data-label="No" class="text-center text-muted"><?= $no ?></td>
                    <td data-label="Area Inspeksi">
                        <?php if ($nameReadonly): ?>
                            <?= e($name) ?>
                        <?php else: ?>
                            <input type="text" name="chk_name[<?= $no ?>]" class="form-control form-control-sm kdr-extra-name" maxlength="80" value="<?= e($name) ?>" placeholder="(isian bebas)">
                        <?php endif; ?>
                    </td>
                    <?php if ($compare): ?>
                        <td data-label="Saat Serah Terima" class="text-center small">
                            <?php if ($cmp): ?><span class="badge bg-<?= $cmp['item_condition'] === 'baik' ? 'success' : 'danger' ?>"><?= $cmp['item_condition'] === 'baik' ? 'Baik' : 'Rusak' ?></span><?php else: ?>-<?php endif; ?>
                        </td>
                    <?php endif; ?>
                    <?php if ($nameReadonly && $name === ''): ?>
                        <td data-label="Baik" class="text-center"></td><td data-label="Rusak" class="text-center"></td><td data-label="Keterangan"></td>
                    <?php else: ?>
                        <td data-label="Baik" class="text-center"><input class="form-check-input" type="radio" name="chk_cond[<?= $no ?>]" value="baik" <?= $cond === 'baik' ? 'checked' : '' ?>></td>
                        <td data-label="Rusak" class="text-center"><input class="form-check-input" type="radio" name="chk_cond[<?= $no ?>]" value="rusak" <?= $cond === 'rusak' ? 'checked' : '' ?>></td>
                        <td data-label="Keterangan"><input type="text" name="chk_note[<?= $no ?>]" class="form-control form-control-sm" maxlength="255" value="<?= e($note) ?>"></td>
                    <?php endif; ?>
                </tr>
            <?php endfor; ?>
        </tbody>
    </table>
</div>
