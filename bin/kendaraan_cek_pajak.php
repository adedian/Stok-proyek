<?php
/**
 * bin/kendaraan_cek_pajak.php  --  PEMERIKSAAN OTOMATIS PENGINGAT PAJAK KENDARAAN (CLI SAJA)
 * =========================================================================
 * Membuat pengingat H-5 (5 hari kalender sebelum jatuh tempo pajak), menandai yang lewat jatuh tempo sebagai
 * Terlambat, dan menutup pengingat lama yang pajaknya sudah diperpanjang. Aman dijalankan berulang
 * (tidak membuat notifikasi ganda: UNIQUE kendaraan + tanggal jatuh tempo). Zona waktu Asia/Jakarta.
 *
 * PEMAKAIAN
 *   php bin/kendaraan_cek_pajak.php                      pemeriksaan untuk HARI INI
 *   php bin/kendaraan_cek_pajak.php --date=2026-12-06    pemeriksaan seolah-olah hari ini 6 Des 2026 (uji)
 *   php bin/kendaraan_cek_pajak.php --dry-run            hanya tampilkan kandidat, tanpa menulis ke database
 *   php bin/kendaraan_cek_pajak.php --quiet              tanpa output bila tidak ada perubahan (untuk cron)
 *
 * CRON (cPanel > Cron Jobs, setiap hari 06:00 WIB -- sesuaikan path akun hosting):
 *   0 6 * * * /usr/local/bin/php /home/<akun>/stok-proyek/bin/kendaraan_cek_pajak.php --quiet >> /home/<akun>/stok-proyek/logs/kendaraan_cek_pajak.log 2>&1
 *
 * Exit code: 0 sukses | 1 argumen salah | 3 error.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("403 - hanya bisa dijalankan dari terminal / cron (CLI).\n");
}

require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/app/models/VehicleTax.php';

$args = array_slice($argv, 1);
$date = null;
$dry = false;
$quiet = false;
foreach ($args as $a) {
    if (strpos($a, '--date=') === 0) {
        $date = substr($a, 7);
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) {
            fwrite(STDERR, "Format --date harus YYYY-MM-DD.\n");
            exit(1);
        }
    } elseif ($a === '--dry-run') {
        $dry = true;
    } elseif ($a === '--quiet') {
        $quiet = true;
    } elseif ($a === '--help' || $a === '-h') {
        echo "php bin/kendaraan_cek_pajak.php [--date=YYYY-MM-DD] [--dry-run] [--quiet]\n";
        exit(0);
    } else {
        fwrite(STDERR, "Argumen tidak dikenal: {$a}\n");
        exit(1);
    }
}

try {
    $res = (new VehicleTax())->runAll($date, $dry);
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] GAGAL: ' . $e->getMessage() . "\n");
    exit(3);
}

$changed = $res['created'] + $res['late'] + $res['resolved'];
if ($quiet && !$dry && $changed === 0) {
    exit(0);
}
echo '[' . date('Y-m-d H:i:s') . '] Cek pajak kendaraan untuk tanggal ' . $res['today'] . ($dry ? ' (DRY-RUN)' : '') . ': '
    . "diperiksa {$res['checked']}, pengingat baru {$res['created']}, menjadi terlambat {$res['late']}, ditutup {$res['resolved']}\n";
foreach ($res['candidates'] as $c) {
    echo '  - ' . $c . "\n";
}
exit(0);
