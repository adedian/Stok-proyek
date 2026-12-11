<?php
/** Dua kotak tanda tangan digital: PT Hexa Multi Energi + Peminjam Kendaraan. Variabel: $companyNameValue, $borrowerLabel */
?>
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label fw-semibold">PT. HEXA MULTI ENERGI</label>
        <div class="kdr-sign border rounded bg-white" data-target="sign_company_data"><canvas></canvas></div>
        <input type="hidden" name="sign_company_data" value="">
        <div class="d-flex justify-content-between align-items-center mt-1 gap-2">
            <input type="text" name="sign_company_name" class="form-control form-control-sm" maxlength="120" placeholder="Nama penanda tangan (opsional)" value="<?= e($companyNameValue ?? '') ?>">
            <button type="button" class="btn btn-sm btn-outline-secondary kdr-sign-clear flex-shrink-0"><i class="bi bi-eraser"></i> Ulang</button>
        </div>
    </div>
    <div class="col-md-6">
        <label class="form-label fw-semibold"><?= e($borrowerLabel ?? 'PEMINJAM KENDARAAN') ?></label>
        <div class="kdr-sign border rounded bg-white" data-target="sign_borrower_data"><canvas></canvas></div>
        <input type="hidden" name="sign_borrower_data" value="">
        <div class="d-flex justify-content-end mt-1">
            <button type="button" class="btn btn-sm btn-outline-secondary kdr-sign-clear"><i class="bi bi-eraser"></i> Ulang</button>
        </div>
    </div>
</div>
<div class="form-text mt-1">Tanda tangan bersifat opsional di sistem (bisa juga ditandatangani basah di kertas hasil cetak). Gunakan jari / mouse pada kotak.</div>
