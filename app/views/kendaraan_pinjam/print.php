<?php
/**
 * Cetak "CHECKLIST SERAH TERIMA KENDARAAN" -- meniru GRANDMAX1.pdf: header PT Hexa Multi Energi, judul, identitas kendaraan &
 * peminjam, tabel inspeksi (NO | AREA INSPEKSI | KONDISI Baik/Rusak | KETERANGAN, 25 baris), ilustrasi kendaraan (dengan titik
 * kerusakan), Keterangan Tambahan, pernyataan tanggung jawab peminjam (TEKS ASLI dipertahankan), tempat & tanggal, tanda
 * tangan PT. HEXA MULTI ENERGI + PEMINJAM KENDARAAN.
 * Variabel: $loan, $phase (serah_terima | pengembalian), $checks (no => baris), $photos
 */
$isReturn = $phase === VehicleLoan::PHASE_RETURN;
$marks = VehicleLoan::decodeMarks($isReturn ? $loan['return_marks'] : $loan['handover_marks']);
$notes = $isReturn ? $loan['return_notes'] : $loan['handover_notes'];
$place = $loan['handover_place'] ?: 'Surabaya';
$docDate = $isReturn ? $loan['returned_date'] : ($loan['handover_date'] ?: $loan['start_date']);
$signCompany = $isReturn ? $loan['return_sign_company_file'] : $loan['sign_company_file'];
$signBorrower = $isReturn ? $loan['return_sign_borrower_file'] : $loan['sign_borrower_file'];
$companySigner = $isReturn ? $loan['return_sign_company_name'] : $loan['sign_company_name'];
$rows = [];
for ($no = 1; $no <= VehicleLoan::LAST_ROW; $no++) {
    $c = $checks[$no] ?? null;
    $rows[$no] = ['name' => $c['item_name'] ?? (($isReturn || $no > 16) ? '' : VehicleLoan::STANDARD_ITEMS[$no]), 'cond' => $c['item_condition'] ?? '', 'note' => $c['notes'] ?? ''];
}
?>
<style>
    .kp-sheet { background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif; font-size: 10.5px; max-width: 215mm; margin: 0 auto 24px; padding: 10mm 12mm; box-sizing: border-box; }
    .kp-head { width: 100%; border-collapse: collapse; border-bottom: 2px solid #000; margin-bottom: 14px; }
    .kp-head td { vertical-align: middle; padding: 0 0 6px; }
    .kp-head img { height: 52px; width: auto; }
    .kp-co { text-align: left; font-family: "Times New Roman", serif; font-size: 10px; line-height: 1.3; width: 38%; }
    .kp-co b { font-size: 10.5px; }
    .kp-title { text-align: center; font-weight: 700; font-size: 14px; margin: 0 0 14px; letter-spacing: .2px; }
    .kp-info { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    .kp-info td { padding: 1px 3px; vertical-align: top; font-size: 10.5px; }
    .kp-info td.l { width: 118px; } .kp-info td.s { width: 10px; }
    .kp-main { display: flex; gap: 12px; align-items: flex-start; }
    .kp-tbl { border-collapse: collapse; width: 53%; flex: 0 0 53%; }
    .kp-tbl th, .kp-tbl td { border: 1px solid #000; padding: 0 3px; height: 17px; font-size: 10px; text-align: center; }
    .kp-tbl td.area { text-align: center; }
    .kp-tbl td.note { text-align: left; font-size: 9px; }
    .kp-ill { position: relative; flex: 1 1 auto; }
    .kp-ill img { width: 100%; display: block; }
    .kp-ill .m { position: absolute; transform: translate(-50%, -50%); width: 14px; height: 14px; border-radius: 50%; background: rgba(220,0,0,.85); color: #fff; font-size: 8px; line-height: 14px; text-align: center; font-weight: 700; border: 1px solid #fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .kp-text { margin-top: 10px; font-size: 10.5px; }
    .kp-stmt { margin-top: 14px; font-size: 10.5px; line-height: 1.5; }
    .kp-date { text-align: right; margin: 14px 8% 0 0; }
    .kp-sign { width: 100%; border-collapse: collapse; margin-top: 4px; text-align: center; }
    .kp-sign td { width: 50%; vertical-align: bottom; }
    .kp-sign .sp { height: 78px; vertical-align: middle; }
    .kp-sign img { max-height: 70px; max-width: 80%; }
    .kp-foot { margin-top: 10px; font-size: 8px; color: #888; text-align: right; }
    .kp-photos { margin-top: 16px; page-break-before: always; }
    .kp-photos .g { display: flex; flex-wrap: wrap; gap: 8px; }
    .kp-photos img { height: 150px; width: auto; max-width: 230px; object-fit: cover; border: 1px solid #999; }
    @page { margin: 8mm 8mm 8mm 8mm; }
    @media print { .kp-sheet { max-width: none; margin: 0; padding: 0; } }
</style>

<div class="d-flex justify-content-end gap-2 mb-3 no-print">
    <button type="button" class="btn btn-dark btn-sm" onclick="window.print()"><i class="bi bi-printer"></i> Cetak</button>
    <a href="<?= route('kendaraan_pinjam', 'detail', ['id' => (int) $loan['id']]) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali</a>
</div>

<div class="kp-sheet print-page">
    <table class="kp-head">
        <tr>
            <td><img src="<?= assetUrl('/assets/img/logo-hme-lengkap.png') ?>" alt="PT Hexa Multi Energi"></td>
            <td class="kp-co"><b>PT HEXA MULTI ENERGI</b><br>Ruko North Junction Blok RA-25 Citraland, Jl. Taman Puspa Raya, Sambikerep, Surabaya, Jawa Timur<br>+62317437168</td>
        </tr>
    </table>

    <div class="kp-title"><?= $isReturn ? 'CHECKLIST PENGEMBALIAN KENDARAAN' : 'CHECKLIST SERAH TERIMA KENDARAAN' ?></div>

    <table class="kp-info">
        <tr>
            <td class="l">JENIS KENDARAAN</td><td class="s">:</td><td><?= e($loan['snap_vehicle_type']) ?></td>
            <td class="l">TGL MULAI PEMAKAIAN</td><td class="s">:</td><td><?= e(date('d/m/Y', strtotime($loan['start_date']))) ?> &nbsp;&nbsp;&nbsp;S/D&nbsp;&nbsp; <?= e(date('d/m/Y', strtotime($loan['end_date']))) ?></td>
        </tr>
        <tr>
            <td class="l">NO POLISI</td><td class="s">:</td><td><?= e($loan['snap_plate_number']) ?></td>
            <td class="l">NAMA PEMINJAM</td><td class="s">:</td><td><?= e($loan['borrower_name']) ?></td>
        </tr>
        <tr>
            <td class="l">TYPE KENDARAAN</td><td class="s">:</td><td><?= e($loan['snap_model_type']) ?></td>
            <td class="l">MASA PEMAKAIAN</td><td class="s">:</td><td><?= e($loan['usage_period']) ?><?= $isReturn && $loan['returned_date'] ? ' (dikembalikan ' . e(date('d/m/Y', strtotime($loan['returned_date']))) . ')' : '' ?></td>
        </tr>
    </table>

    <div class="kp-main">
        <table class="kp-tbl">
            <thead>
                <tr><th rowspan="2" style="width:22px">NO</th><th rowspan="2">AREA INSPKSI</th><th colspan="2">KONDISI</th><th rowspan="2" style="width:70px">KETERANGAN</th></tr>
                <tr><th style="width:36px">BAIK</th><th style="width:36px">RUSAK</th></tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $no => $r): ?>
                <tr>
                    <td><?= $no ?></td>
                    <td class="area"><?= e($r['name']) ?></td>
                    <td><?= $r['cond'] === 'baik' ? '&#10003;' : '' ?></td>
                    <td><?= $r['cond'] === 'rusak' ? '&#10003;' : '' ?></td>
                    <td class="note"><?= e($r['note']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div class="kp-ill">
            <img src="<?= assetUrl('/assets/img/kendaraan-ilustrasi.png') ?>" alt="Ilustrasi kendaraan">
            <?php foreach ($marks as $i => $m): ?><span class="m" style="left:<?= (float) $m['x'] ?>%;top:<?= (float) $m['y'] ?>%"><?= $i + 1 ?></span><?php endforeach; ?>
        </div>
    </div>

    <div class="kp-text">Keterangan Tambahan : <?= nl2br(e((string) $notes)) ?></div>

    <div class="kp-stmt">Dengan Diserahkanya Mobil Tersebut Oleh PT. HEXA MULTI ENERGI Kepada Peminjam, Maka Segala Resiko Atas Mobil Tersebut Mulai Saat Di Tanda Tanganinya Cheklist Serah Terima Kendaraan Tersebut Akan Menjadi Tanggung Jawab Peminjam Dan Segala Bentuk Kerugian Akan Di Bebankan Kepada Peminjam.</div>

    <div class="kp-date"><?= e($place) ?>, <?= e(formatTanggal($docDate)) ?></div>
    <table class="kp-sign">
        <tr>
            <td class="sp"><?= $signCompany ? '<img src="' . e(fileUrl($signCompany)) . '" alt="">' : '' ?></td>
            <td class="sp"><?= $signBorrower ? '<img src="' . e(fileUrl($signBorrower)) . '" alt="">' : '' ?></td>
        </tr>
        <tr>
            <td>PT.HEXA MULTI ENERGI<?= $companySigner ? '<br><u>' . e($companySigner) . '</u>' : '' ?></td>
            <td>PEMINJAM KENDARAAN<br><u><?= e($loan['borrower_name']) ?></u></td>
        </tr>
    </table>
    <div class="kp-foot">Dicetak: <?= e(printedAtLabel()) ?> oleh <?= e(printedByLabel()) ?> &middot; <?= e(VehicleLoan::code($loan)) ?></div>

    <?php if ($photos): ?>
        <div class="kp-photos">
            <div style="font-weight:700;margin-bottom:6px">Dokumentasi Foto Kondisi (<?= e(VehicleLoan::code($loan)) ?> &middot; <?= e($loan['snap_plate_number']) ?>)</div>
            <div class="g"><?php foreach ($photos as $ph): ?><img src="<?= e(fileUrl($ph['file_path'])) ?>" alt="Foto kondisi"><?php endforeach; ?></div>
        </div>
    <?php endif; ?>
</div>
