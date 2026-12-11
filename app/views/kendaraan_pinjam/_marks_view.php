<?php
/** Ilustrasi kendaraan hanya-baca dengan titik kerusakan tersimpan. Variabel: $marksJson */
$mk = VehicleLoan::decodeMarks($marksJson ?? null);
?>
<div class="kdr-marks readonly">
    <img src="<?= assetUrl('/assets/img/kendaraan-ilustrasi.png') ?>" alt="Ilustrasi kendaraan" draggable="false">
    <div class="kdr-marks-layer">
        <?php foreach ($mk as $i => $m): ?><span class="kdr-mark" style="left:<?= (float) $m['x'] ?>%;top:<?= (float) $m['y'] ?>%"><?= $i + 1 ?></span><?php endforeach; ?>
    </div>
</div>
<div class="small text-muted mt-1"><?= $mk ? count($mk) . ' titik kerusakan ditandai.' : 'Tidak ada titik kerusakan ditandai.' ?></div>
