<?php
/**
 * Ilustrasi kendaraan (tampak samping, belakang, depan, atas) dengan penanda kerusakan: klik gambar untuk menambah titik
 * bernomor, klik titik untuk menghapus. Variabel: $marksTarget (nama input hidden), $marksInitial (JSON titik awal)
 */
$marksInitial = $marksInitial ?? '[]';
?>
<div class="kdr-marks-wrap">
    <div class="small text-muted mb-1">Klik pada gambar untuk menandai bagian yang rusak/lecet (klik titik lagi untuk menghapus). Titik: <strong class="kdr-marks-count">0</strong></div>
    <div class="kdr-marks" data-target="<?= e($marksTarget) ?>" data-initial="<?= e($marksInitial) ?>">
        <img src="<?= assetUrl('/assets/img/kendaraan-ilustrasi.png') ?>" alt="Ilustrasi kendaraan: samping, belakang, depan, atas" draggable="false">
        <div class="kdr-marks-layer"></div>
    </div>
    <input type="hidden" name="<?= e($marksTarget) ?>" value="">
    <button type="button" class="btn btn-sm btn-outline-secondary mt-2 kdr-marks-clear"><i class="bi bi-eraser"></i> Hapus semua titik</button>
</div>
