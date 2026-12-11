<?php
/**
 * bin/kendaraan_import.php  --  IMPOR DATA AWAL KENDARAAN dari Excel "List Dokumen Kendaraan" (CLI SAJA)
 * =========================================================================
 * Sumber: sheet "List Kendaraan" (rekap: nama, no. polisi, pemilik, lokasi) + sheet detail per kendaraan
 * (daftar dokumen). Menghasilkan: vehicles (master), vehicle_documents (inventaris dokumen), vehicle_import_pending
 * (daftar MENUNGGU KONFIRMASI) dan vehicle_import_batches (jejak sumber + waktu + ringkasan).
 *
 * ATURAN
 *  - Default = DRY-RUN: hanya memvalidasi & mencetak laporan, TIDAK menulis apa pun. Tambah --apply untuk menyimpan.
 *  - Tidak menebak / memperbaiki data: sheet yang nopolnya tidak konsisten TIDAK dihubungkan ke kendaraan mana pun
 *    (disimpan sebagai "menunggu konfirmasi"; dihubungkan manual dari menu Data Kendaraan > Menunggu Konfirmasi).
 *  - Kendaraan yang sudah ada (nopol sama) TIDAK ditimpa. Baris rekap kembar disimpan sebagai satu kendaraan + catatan.
 *  - Aman diulang: kunci pencocokan = nopol (vehicles.plate_key); dokumen & item menunggu punya source_key unik.
 *
 * PEMAKAIAN
 *   php bin/kendaraan_import.php "D:/Data Downloads/List Dokumen Kendaraan.xlsx"            (dry-run: laporan validasi)
 *   php bin/kendaraan_import.php "D:/Data Downloads/List Dokumen Kendaraan.xlsx" --apply    (simpan ke database)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("403 - hanya bisa dijalankan dari terminal (CLI).\n");
}

require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/vendor/autoload.php';
require_once ROOT_PATH . '/app/models/VehicleDocument.php';

$apply = false;
$file = null;
foreach (array_slice($argv, 1) as $a) {
    if ($a === '--apply') {
        $apply = true;
    } elseif (strpos($a, '--') !== 0) {
        $file = $a;
    }
}
if ($file === null || !is_file($file)) {
    fwrite(STDERR, "Pemakaian: php bin/kendaraan_import.php <file.xlsx> [--apply]\n");
    exit(1);
}

function plateKey(string $p): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $p));
}
function cell($sheet, string $col, int $row): string
{
    $v = $sheet->getCell($col . $row)->getValue();
    return trim((string) ($v ?? ''));
}
function line(string $s = ''): void
{
    echo $s . "\n";
}

// ------------------------------------------------------------------ baca Excel
$wb = PhpOffice\PhpSpreadsheet\IOFactory::load($file);
$recap = null;
$detailSheets = [];
foreach ($wb->getAllSheets() as $sh) {
    if (strcasecmp(trim($sh->getTitle()), 'List Kendaraan') === 0) {
        $recap = $sh;
    } else {
        $detailSheets[] = $sh;
    }
}
if (!$recap) {
    fwrite(STDERR, "Sheet 'List Kendaraan' tidak ditemukan.\n");
    exit(1);
}

// Rekap: cari baris header ("No.") lalu baca baris data sampai habis.
$rows = [];
$hdrRow = null;
$maxRow = $recap->getHighestRow();
for ($r = 1; $r <= $maxRow; $r++) {
    if (strcasecmp(cell($recap, 'B', $r), 'No.') === 0) {
        $hdrRow = $r;
        break;
    }
}
if ($hdrRow === null) {
    fwrite(STDERR, "Baris header (No.) pada sheet rekap tidak ditemukan.\n");
    exit(1);
}
for ($r = $hdrRow + 1; $r <= $maxRow; $r++) {
    $name = cell($recap, 'C', $r);
    $plate = cell($recap, 'D', $r);
    if ($name === '' && $plate === '') {
        continue;
    }
    $rows[] = ['excel_row' => $r, 'no' => cell($recap, 'B', $r), 'name' => $name, 'plate' => $plate, 'owner' => cell($recap, 'E', $r), 'location' => cell($recap, 'F', $r)];
}

// Sheet detail
$details = [];
foreach ($detailSheets as $sh) {
    $title = trim($sh->getTitle());
    $d = ['sheet' => $title, 'name' => '', 'plate' => '', 'owner' => '', 'docs' => [], 'title_plate' => ''];
    if (preg_match('/\s-\s*([A-Z]{1,2}\s?\d{1,4}\s?[A-Z]{0,3})\s*$/i', $title, $m)) {
        $d['title_plate'] = trim($m[1]);
    }
    $inDocs = false;
    $mr = $sh->getHighestRow();
    for ($r = 1; $r <= $mr; $r++) {
        $b = cell($sh, 'B', $r);
        if ($b === '') {
            continue;
        }
        if ($inDocs) {
            $d['docs'][] = $b;
            continue;
        }
        $lab = mb_strtolower(rtrim($b, ' :'));
        if ($lab === 'nama kendaraan') {
            $d['name'] = cell($sh, 'D', $r);
        } elseif ($lab === 'no. polisi' || $lab === 'no polisi') {
            $d['plate'] = cell($sh, 'D', $r);
        } elseif ($lab === 'nama pemilik') {
            $d['owner'] = cell($sh, 'D', $r);
        } elseif ($lab === 'list dokumen') {
            $inDocs = true;
        }
    }
    $details[] = $d;
}

// ------------------------------------------------------------------ analisis rekap
$problems = ['duplikat' => [], 'nopol_tidak_konsisten' => [], 'tanpa_sheet' => [], 'konfirmasi' => [], 'catatan' => []];
$vehicles = []; // plate_key => data kendaraan unik (baris pertama)
$dupRows = [];  // plate_key => [baris kembar]
foreach ($rows as $row) {
    $k = plateKey($row['plate']);
    if ($k === '') {
        $problems['konfirmasi'][] = "Rekap baris Excel {$row['excel_row']} ({$row['name']}): No. Polisi kosong -> tidak diimpor.";
        continue;
    }
    if (!isset($vehicles[$k])) {
        $vehicles[$k] = $row + ['key' => $k, 'docs' => [], 'sheet' => null];
        continue;
    }
    $dupRows[$k][] = $row;
}
foreach ($dupRows as $k => $list) {
    $first = $vehicles[$k];
    $identical = true;
    foreach ($list as $dr) {
        foreach (['name', 'owner', 'location'] as $f) {
            if ($dr[$f] !== $first[$f]) {
                $identical = false;
            }
        }
    }
    $nos = array_map(fn($x) => 'No ' . $x['no'] . ' (baris ' . $x['excel_row'] . ')', array_merge([$first], $list));
    $problems['duplikat'][] = [
        'key' => $k, 'plate' => $first['plate'], 'name' => $first['name'], 'count' => count($list) + 1, 'identical' => $identical,
        'rows' => array_merge([$first], $list), 'text' => ($identical
            ? "{$first['name']} / {$first['plate']}: " . (count($list) + 1) . ' baris rekap IDENTIK di semua kolom (' . implode(', ', $nos) . '). Diimpor sebagai SATU kendaraan; kolom Excel tidak memuat pembeda (rangka/mesin/warna) sehingga tidak ada dasar membuat kendaraan terpisah.'
            : "{$first['name']} / {$first['plate']}: " . (count($list) + 1) . ' baris dengan No. Polisi sama tetapi isi kolom BERBEDA (' . implode(', ', $nos) . ') -> diimpor dari baris pertama saja, perlu konfirmasi.'),
    ];
}
// Nomor urut Excel yang janggal (hanya catatan: nomor urut BUKAN identitas)
$seen = [];
foreach ($rows as $row) {
    if ($row['no'] !== '' && isset($seen[$row['no']]) && plateKey($row['plate']) !== plateKey($seen[$row['no']]['plate'])) {
        $problems['catatan'][] = "Nomor urut Excel {$row['no']} dipakai dua kali ({$seen[$row['no']]['name']} baris {$seen[$row['no']]['excel_row']} dan {$row['name']} baris {$row['excel_row']}). Nomor urut tidak dipakai sebagai identitas; kendaraan dikenali dari No. Polisi.";
    }
    $seen[$row['no']] = $row;
}

// ------------------------------------------------------------------ analisis sheet dokumen
$claims = []; // plate_key => [indeks sheet] (hanya sheet yang konsisten: nopol judul == nopol isi)
foreach ($details as $i => $d) {
    if ($d['title_plate'] !== '' && plateKey($d['title_plate']) === plateKey($d['plate']) && plateKey($d['plate']) !== '') {
        $claims[plateKey($d['plate'])][] = $i;
    }
}
$stop = ['daihatsu', 'mobil', 'toyota', 'hyundai', 'mazda', 'mitsubishi', 'grandmax', 'baru', 'putih', 'silver'];
$tokens = function (string $s) use ($stop): array {
    $w = preg_split('/[^a-z0-9]+/', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY);
    return array_values(array_filter($w, fn($x) => strlen($x) >= 4 && !in_array($x, $stop, true)));
};
$pendingSheets = [];
foreach ($details as $i => $d) {
    $tp = plateKey($d['title_plate']);
    $cp = plateKey($d['plate']);
    $reasons = [];
    $docCount = count($d['docs']);
    if ($tp === '' || $cp === '') {
        $reasons[] = 'No. Polisi tidak terbaca dari nama sheet atau isi sheet.';
    } elseif ($tp !== $cp) {
        $reasons[] = "No. Polisi pada NAMA sheet ({$d['title_plate']}) berbeda dengan isi sheet ({$d['plate']}).";
        if (isset($vehicles[$cp])) {
            $reasons[] = "No. Polisi isi sheet ({$d['plate']}) milik kendaraan lain di rekap: {$vehicles[$cp]['name']}" . (isset($claims[$cp]) ? ' (yang sheet dokumennya sendiri sudah konsisten).' : '.');
        }
        if (isset($vehicles[$tp])) {
            $reasons[] = "No. Polisi pada nama sheet ({$d['title_plate']}) ada di rekap: {$vehicles[$tp]['name']}.";
        }
    } elseif (!isset($vehicles[$cp])) {
        $reasons[] = "No. Polisi sheet ({$d['plate']}) tidak ditemukan di rekap.";
    } elseif (count($claims[$cp] ?? []) > 1) {
        $reasons[] = "No. Polisi {$d['plate']} diklaim lebih dari satu sheet yang konsisten.";
    } elseif (mb_strtolower($d['owner']) !== mb_strtolower($vehicles[$cp]['owner'])) {
        $reasons[] = "Nama pemilik sheet ({$d['owner']}) berbeda dengan rekap ({$vehicles[$cp]['owner']}).";
    }
    if (!$reasons) {
        $vehicles[$cp]['docs'] = $d['docs'];
        $vehicles[$cp]['sheet'] = $d['sheet'];
        if (mb_strtolower($d['name']) !== mb_strtolower($vehicles[$cp]['name'])) {
            $problems['catatan'][] = "Sheet \"{$d['sheet']}\": nama kendaraan di sheet (\"{$d['name']}\") berbeda penulisan dengan rekap (\"{$vehicles[$cp]['name']}\"); No. Polisi & pemilik sama, jadi dihubungkan. Nama di master mengikuti rekap.";
        }
        continue;
    }
    // Kandidat kendaraan rekap yang mungkin terkait (INFORMASI saja, tidak dipakai menghubungkan).
    $cand = [];
    $dt = array_values(array_unique(array_filter($tokens($d['name'] . ' ' . $d['sheet']), fn($x) => !ctype_digit($x))));
    $need = max(1, min(2, count($dt)));
    foreach ($vehicles as $vk => $v) {
        if (count(array_intersect($dt, $tokens($v['name']))) >= $need) {
            $cand[] = "{$v['name']} - {$v['plate']} - {$v['owner']}";
        }
    }
    $problems['nopol_tidak_konsisten'][] = "Sheet \"{$d['sheet']}\" (isi: {$d['name']} / {$d['plate']} / {$d['owner']}, {$docCount} dokumen): " . implode(' ', $reasons)
        . ($cand ? ' Kemungkinan terkait (hanya petunjuk): ' . implode('; ', $cand) . '.' : '');
    $pendingSheets[] = ['detail' => $d, 'reasons' => $reasons, 'candidates' => $cand];
}
$linkedSheets = [];
foreach ($vehicles as $k => $v) {
    if ($v['sheet'] === null) {
        // apakah ada sheet menunggu yang menyebut kendaraan ini?
        $hint = [];
        foreach ($pendingSheets as $ps) {
            foreach ($ps['candidates'] as $c) {
                if (strpos($c, $v['name'] . ' - ' . $v['plate']) === 0) {
                    $hint[] = $ps['detail']['sheet'];
                }
            }
        }
        $problems['tanpa_sheet'][] = "{$v['name']} / {$v['plate']} / {$v['owner']}" . ($hint ? ' (ada sheet menunggu konfirmasi yang mungkin terkait: ' . implode('; ', $hint) . ')' : '');
    } else {
        $linkedSheets[] = $k;
    }
}

// ------------------------------------------------------------------ pencocokan dengan database
$pdo = getPDO();
$existing = [];
$q = $pdo->prepare('SELECT id, plate_number, import_batch_id, vehicle_name FROM vehicles WHERE plate_key = :k');
foreach ($vehicles as $k => $v) {
    $q->execute(['k' => $k]);
    $e = $q->fetch(PDO::FETCH_ASSOC);
    if ($e) {
        $existing[$k] = $e;
    }
}

// ------------------------------------------------------------------ laporan validasi
line('=== LAPORAN VALIDASI IMPOR KENDARAAN ===');
line('File    : ' . $file);
line('Mode    : ' . ($apply ? 'APPLY (menyimpan ke database)' : 'DRY-RUN (tidak menulis apa pun)'));
line();
line('Baris data di sheet "List Kendaraan" : ' . count($rows));
line('Kendaraan unik (berdasarkan No. Polisi): ' . count($vehicles));
line('Sheet dokumen                          : ' . count($details));
line();
line('--- 1. DATA VALID (kendaraan + sheet dokumen terhubung) ---');
foreach ($vehicles as $k => $v) {
    if ($v['sheet'] !== null) {
        line(sprintf('  OK  %-12s %-42s pemilik: %-30s sheet: %s (%d dokumen)', $v['plate'], $v['name'], $v['owner'], $v['sheet'], count($v['docs'])));
    }
}
line();
line('--- 2. DATA DUPLIKAT ---');
foreach ($problems['duplikat'] as $d) {
    line('  ' . $d['text']);
}
if (!$problems['duplikat']) {
    line('  (tidak ada)');
}
line();
line('--- 3. NOMOR POLISI TIDAK KONSISTEN (sheet dokumen TIDAK dihubungkan) ---');
foreach ($problems['nopol_tidak_konsisten'] as $t) {
    line('  ! ' . $t);
}
if (!$problems['nopol_tidak_konsisten']) {
    line('  (tidak ada)');
}
line();
line('--- 4. KENDARAAN TANPA SHEET DOKUMEN TERHUBUNG ---');
foreach ($problems['tanpa_sheet'] as $t) {
    line('  - ' . $t);
}
if (!$problems['tanpa_sheet']) {
    line('  (tidak ada)');
}
line();
line('--- 5. CATATAN / MEMERLUKAN KONFIRMASI ---');
foreach (array_merge($problems['konfirmasi'], $problems['catatan']) as $t) {
    line('  * ' . $t);
}
if (!$problems['konfirmasi'] && !$problems['catatan']) {
    line('  (tidak ada)');
}
line();
line('--- 6. PENCOCOKAN DENGAN DATABASE ---');
foreach ($vehicles as $k => $v) {
    if (isset($existing[$k])) {
        $e = $existing[$k];
        line('  ' . $v['plate'] . ' sudah ada di database (id ' . $e['id'] . ($e['import_batch_id'] ? ', hasil impor batch #' . $e['import_batch_id'] : ', diinput manual') . ') -> data master TIDAK diubah.');
    } else {
        line('  ' . $v['plate'] . ' baru -> akan dibuat.');
    }
}
line();

// ------------------------------------------------------------------ simpan (hanya --apply)
$sum = ['vehicles_found' => count($vehicles), 'vehicles_created' => 0, 'vehicles_existing' => count($existing), 'documents_created' => 0, 'documents_existing' => 0, 'pending_created' => 0, 'pending_existing' => 0];
$plan = ['docs' => [], 'pending' => []];

if (!$apply) {
    // Hitung rencana (tanpa menulis) agar laporan dry-run juga menunjukkan angka akhir.
    foreach ($vehicles as $k => $v) {
        $newVeh = !isset($existing[$k]);
        $sum['vehicles_created'] += $newVeh ? 1 : 0;
        $canDocs = $newVeh || !empty($existing[$k]['import_batch_id']);
        if ($canDocs && $v['sheet'] !== null) {
            foreach ($v['docs'] as $i => $lineText) {
                $sum['documents_created'] += $newVeh ? 1 : 0;
            }
        }
    }
    $sum['pending_created'] = count($pendingSheets) + count($problems['duplikat']);
    line('--- RINGKASAN RENCANA (dry-run) ---');
    line('Kendaraan akan dibuat      : ' . $sum['vehicles_created']);
    line('Dokumen akan dibuat        : ' . $sum['documents_created']);
    line('Menunggu konfirmasi (maks.): ' . $sum['pending_created']);
    line();
    line('Dry-run selesai. Jalankan ulang dengan --apply untuk menyimpan.');
    exit(0);
}

$hash = sha1_file($file);
$insBatch = $pdo->prepare('INSERT INTO vehicle_import_batches (source_file, file_hash, summary) VALUES (:f, :h, NULL)');
$insVeh = $pdo->prepare("INSERT INTO vehicles (vehicle_type, plate_number, plate_key, vehicle_name, owner_name, location, status, import_batch_id)
                         VALUES ('Lainnya', :p, :k, :n, :o, :l, 'tersedia', :b)");
$insDoc = $pdo->prepare('INSERT IGNORE INTO vehicle_documents (vehicle_id, doc_name, doc_type, doc_number, doc_year, notes, sort_order, source_sheet, source_text, source_key, import_batch_id)
                         VALUES (:v, :n, :t, :no, :y, :nt, :s, :ss, :st, :sk, :b)');
$insPend = $pdo->prepare('INSERT IGNORE INTO vehicle_import_pending (batch_id, kind, source_ref, title, reason, payload, source_key)
                          VALUES (:b, :k, :r, :t, :re, :p, :sk)');

$pdo->beginTransaction();
try {
    $insBatch->execute(['f' => basename($file), 'h' => $hash]);
    $batchId = (int) $pdo->lastInsertId();
    $vehIds = [];
    foreach ($vehicles as $k => $v) {
        if (isset($existing[$k])) {
            $vehIds[$k] = (int) $existing[$k]['id'];
            // Dokumen hanya untuk kendaraan hasil impor (re-run) -- kendaraan manual tidak disentuh.
            $docsAllowed = !empty($existing[$k]['import_batch_id']);
        } else {
            $insVeh->execute(['p' => $v['plate'], 'k' => $k, 'n' => $v['name'], 'o' => $v['owner'] !== '' ? $v['owner'] : null, 'l' => $v['location'] !== '' ? $v['location'] : null, 'b' => $batchId]);
            $vehIds[$k] = (int) $pdo->lastInsertId();
            $sum['vehicles_created']++;
            $docsAllowed = true;
        }
        if (!$docsAllowed || $v['sheet'] === null) {
            continue;
        }
        foreach ($v['docs'] as $i => $text) {
            $p = VehicleDocument::parseLine($text);
            $insDoc->execute([
                'v' => $vehIds[$k], 'n' => mb_substr($p['name'], 0, 300), 't' => $p['type'], 'no' => $p['number'], 'y' => $p['year'], 'nt' => $p['notes'],
                's' => $i + 1, 'ss' => $v['sheet'], 'st' => mb_substr($p['source'], 0, 400), 'sk' => sha1($v['sheet'] . '|' . $i . '|' . $p['source']), 'b' => $batchId,
            ]);
            $insDoc->rowCount() ? $sum['documents_created']++ : $sum['documents_existing']++;
        }
    }
    // Menunggu konfirmasi: sheet dokumen yang tidak dihubungkan
    foreach ($pendingSheets as $ps) {
        $d = $ps['detail'];
        $payload = json_encode(['sheet' => $d['sheet'], 'name' => $d['name'], 'plate' => $d['plate'], 'title_plate' => $d['title_plate'], 'owner' => $d['owner'], 'docs' => $d['docs'], 'candidates' => $ps['candidates']], JSON_UNESCAPED_UNICODE);
        $insPend->execute([
            'b' => $batchId, 'k' => 'sheet_dokumen', 'r' => 'Sheet "' . $d['sheet'] . '"', 't' => 'Dokumen sheet "' . $d['sheet'] . '" (' . count($d['docs']) . ' dokumen)',
            're' => implode(' ', $ps['reasons']), 'p' => $payload, 'sk' => sha1('sheet_dokumen|' . $d['sheet'] . '|' . $payload),
        ]);
        $insPend->rowCount() ? $sum['pending_created']++ : $sum['pending_existing']++;
    }
    // Menunggu konfirmasi: baris rekap kembar
    foreach ($problems['duplikat'] as $d) {
        $payload = json_encode(['plate' => $d['plate'], 'name' => $d['name'], 'identical' => $d['identical'], 'rows' => $d['rows']], JSON_UNESCAPED_UNICODE);
        $insPend->execute([
            'b' => $batchId, 'k' => 'baris_duplikat', 'r' => 'List Kendaraan, ' . $d['count'] . ' baris (No. Polisi ' . $d['plate'] . ')', 't' => $d['name'] . ' / ' . $d['plate'] . ': ' . $d['count'] . ' baris kembar',
            're' => $d['text'], 'p' => $payload, 'sk' => sha1('baris_duplikat|' . $d['key'] . '|' . $payload),
        ]);
        $insPend->rowCount() ? $sum['pending_created']++ : $sum['pending_existing']++;
    }
    $changed = $sum['vehicles_created'] + $sum['documents_created'] + $sum['pending_created'];
    if ($changed === 0) {
        $pdo->rollBack();
        line('Tidak ada data baru: semua kendaraan, dokumen, dan item menunggu konfirmasi sudah tercatat dari impor sebelumnya. Tidak ada yang diubah.');
        line('Ringkasan: ' . json_encode($sum));
        exit(0);
    }
    $pdo->prepare('UPDATE vehicle_import_batches SET summary = :s WHERE id = :id')->execute(['s' => json_encode($sum + ['file' => basename($file)], JSON_UNESCAPED_UNICODE), 'id' => $batchId]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'GAGAL, semua perubahan dibatalkan: ' . $e->getMessage() . "\n");
    exit(3);
}

line('--- HASIL IMPOR (batch #' . $batchId . ') ---');
line('Kendaraan di Excel (unik)    : ' . $sum['vehicles_found']);
line('Kendaraan dibuat             : ' . $sum['vehicles_created']);
line('Kendaraan sudah ada (dilewati): ' . $sum['vehicles_existing']);
line('Dokumen dibuat               : ' . $sum['documents_created'] . ' (sudah ada: ' . $sum['documents_existing'] . ')');
line('Menunggu konfirmasi dibuat   : ' . $sum['pending_created'] . ' (sudah ada: ' . $sum['pending_existing'] . ')');
exit(0);
