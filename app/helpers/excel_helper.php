<?php

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Helper export Excel BERGAYA (modul Laporan) -- beda dari exportCsv() generik
 * (ReportController) yang cuma dump text/csv polos. Ini bikin file .xlsx ASLI
 * (judul + subjudul + periode di atas tabel, header kolom bold+border, sel
 * angka/rupiah/persen numerik asli bukan string) via PhpSpreadsheet, supaya
 * hasil unduhan langsung siap pakai tanpa perlu dirapikan manual dulu --
 * sesuai contoh "Laporan Rekap PO" yang diminta user.
 *
 * @param string $title       Judul laporan (baris 1, dicetak tebal oranye)
 * @param string $companyName Nama perusahaan (baris 2, biru)
 * @param string $periodText  Teks periode, mis. "Periode : 01 Agustus 2026 - 31 Agustus 2026" (baris 3, biru)
 * @param array  $columns     Definisi kolom SETELAH kolom "No" bawaan:
 *                             ['field'=>.., 'label'=>.., 'format'=>'text|date|number|rupiah|percent',
 *                              'align'=>'end' (opsional), 'width'=>int (opsional)]
 * @param array  $rows        Baris data, array asosiatif per baris (key = 'field' di atas)
 * @param string $filename    Nama file unduhan, TANPA ekstensi
 * @param array|null $groupBy ['id'=>kolom kunci,'label'=>kolom nama,'title'=>..,'unit'=>..] -- bila diisi, baris
 *                            dikelompokkan: band judul + header + isi (No mulai 1) + SUBTOTAL per kelompok,
 *                            lalu TOTAL KESELURUHAN. Tanpa ini: perilaku lama (satu tabel + TOTAL).
 * @param string|null $footnote Catatan kaki di bawah tabel (opsional)
 */
function streamExcelReport(string $title, string $companyName, string $periodText, array $columns, array $rows, string $filename, ?array $groupBy = null, ?string $footnote = null): void
{
    $colCount = count($columns) + 1; // +1 kolom "No"
    $lastColLetter = Coordinate::stringFromColumnIndex($colCount);

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    // --- 3 baris judul, merge selebar tabel ---
    $sheet->mergeCells("A1:{$lastColLetter}1");
    $sheet->setCellValue('A1', $title);
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('C55A11');
    $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A2:{$lastColLetter}2");
    $sheet->setCellValue('A2', $companyName);
    $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11)->getColor()->setRGB('0070C0');
    $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A3:{$lastColLetter}3");
    $sheet->setCellValue('A3', $periodText);
    $sheet->getStyle('A3')->getFont()->setSize(11)->getColor()->setRGB('0070C0');
    $sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    // --- Lebar kolom (sekali) ---
    $headerRow = 5;
    $sheet->getColumnDimension('A')->setWidth(5);
    $colIndex = 2;
    foreach ($columns as $col) {
        $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($colIndex))->setWidth($col['width'] ?? 18);
        $colIndex++;
    }

    // Header kolom -- ditulis ulang di tiap kelompok bila $groupBy.
    $writeHeader = function (int $hr) use ($sheet, $columns, $lastColLetter) {
        $sheet->setCellValue('A' . $hr, 'No');
        $ci = 2;
        foreach ($columns as $col) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($ci) . $hr, $col['label']);
            $ci++;
        }
        $range = "A{$hr}:{$lastColLetter}{$hr}";
        $sheet->getStyle($range)->getFont()->setBold(true);
        $sheet->getStyle($range)->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
    };

    // Baris data ($part = baris satu kelompok / seluruhnya); penomoran mulai 1.
    $writeRows = function (array $part, int $rowNum) use ($sheet, $columns): int {
        foreach ($part as $i => $row) {
            $sheet->setCellValue('A' . $rowNum, $i + 1);
            $sheet->getStyle('A' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $colIndex = 2;
            foreach ($columns as $col) {
                $letter = Coordinate::stringFromColumnIndex($colIndex);
                $cell = $letter . $rowNum;
                $value = $row[$col['field']] ?? null;

                switch ($col['format'] ?? 'text') {
                    case 'date':
                        $sheet->setCellValue($cell, $value ? formatTanggal($value) : '-');
                        break;
                    case 'datetime':
                        $sheet->setCellValue($cell, $value ? formatTanggal(substr((string) $value, 0, 10)) . ' ' . substr((string) $value, 11, 5) : '-');
                        break;
                    case 'number':
                        $sheet->setCellValue($cell, $value !== null ? (float) $value : 0);
                        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('#,##0.00');
                        break;
                    case 'rupiah':
                        $sheet->setCellValue($cell, $value !== null ? (float) $value : 0);
                        // Laporan berbasis PO: prefix = mata uang PO (label saja, nilai tidak dikonversi).
                        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('"' . (!empty($row['currency']) ? currencyPrefix($row['currency']) : 'Rp') . '" #,##0');
                        break;
                    case 'percent':
                        $sheet->setCellValue($cell, $value !== null ? (float) $value : 0);
                        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('0.00"%"');
                        break;
                    case 'percent_full':
                        // Teks (bukan angka) supaya presisi penuh tidak dipotong format sel: "99,9999926%".
                        $sheet->setCellValueExplicit($cell, formatReportValue($value, 'percent_full'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                        $sheet->getStyle($cell)->getAlignment()->setHorizontal('right');
                        break;
                    case 'idr':
                        // Selalu Rupiah (nilai hasil konversi kurs), bukan mata uang baris.
                        $sheet->setCellValue($cell, $value !== null ? (float) $value : 0);
                        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('"Rp" #,##0');
                        break;
                    case 'kurs':
                        // Kurs: ANGKA asli (mis. 16500), bukan teks -- teks "16.000" otomatis dibaca
                        // Excel sebagai 16. Pemisah ribuan/desimal mengikuti pengaturan regional Excel.
                        // Tanpa kurs (IDR) -> "-".
                        if ($value === null || $value === '') {
                            $sheet->setCellValue($cell, '-');
                        } else {
                            $sheet->setCellValue($cell, (float) $value);
                            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('#,##0.######');
                        }
                        break;
                    default:
                        $sheet->setCellValue($cell, $value !== null && $value !== '' ? $value : '-');
                }

                if (($col['align'] ?? '') === 'end') {
                    $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
                $colIndex++;
            }
            $rowNum++;
        }
        return $rowNum;
    };

    // Baris TOTAL/SUBTOTAL: SUM tiap kolom bertanda 'sum' dari $part yang SAMA dengan yang
    // ditampilkan (tanpa query ulang, supaya SUM selalu cocok dengan isi tabel). $label ditulis
    // di A (mode lama) atau di sel gabungan A..sebelum kolom 'sum' pertama (mode kelompok).
    $sumCols = array_filter($columns, fn($c) => !empty($c['sum']));
    $firstSumIdx = null;
    foreach ($columns as $i => $c) {
        if (!empty($c['sum'])) {
            $firstSumIdx = $i;
            break;
        }
    }
    $writeTotal = function (array $part, int $totalRow, string $label, bool $mergeLead, ?string $fill = null) use ($sheet, $columns, $lastColLetter, $firstSumIdx): void {
        if ($mergeLead && $firstSumIdx !== null) {
            $lead = Coordinate::stringFromColumnIndex($firstSumIdx + 1);   // kolom terakhir sebelum 'sum' pertama
            $sheet->mergeCells("A{$totalRow}:{$lead}{$totalRow}");
            $sheet->setCellValue('A' . $totalRow, $label);
            $sheet->getStyle('A' . $totalRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        } else {
            $sheet->setCellValue('A' . $totalRow, $label);
        }
        $sheet->getStyle('A' . $totalRow)->getFont()->setBold(true);

        $colIndex = 2;
        foreach ($columns as $col) {
            $letter = Coordinate::stringFromColumnIndex($colIndex);
            if (!empty($col['sum'])) {
                $sums = (($col['format'] ?? '') === 'idr')
                    ? ['' => array_sum(array_map(fn($r) => (float) ($r[$col['field']] ?? 0), $part))] // kolom Rupiah: satu angka
                    : reportSumByCurrency($part, $col['field']);
                $cell = $letter . $totalRow;
                if (count($sums) === 1) {
                    // Satu mata uang -> angka asli + format berprefix kode.
                    $cur = (string) array_key_first($sums);
                    $sheet->setCellValue($cell, (float) reset($sums));
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('"' . ($cur === '' ? 'Rp' : currencyPrefix($cur)) . '" #,##0');
                } else {
                    // Campuran mata uang: tidak dijumlahkan jadi satu angka (tanpa kurs) -- teks per mata uang.
                    $sheet->setCellValue($cell, formatReportTotal($part, $col['field']));
                }
                $sheet->getStyle($cell)->getFont()->setBold(true);
                $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
            $colIndex++;
        }
        $sheet->getStyle("A{$totalRow}:{$lastColLetter}{$totalRow}")
            ->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);
        if ($fill !== null) {
            $sheet->getStyle("A{$totalRow}:{$lastColLetter}{$totalRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($fill);
        }
    };

    $rowNum = $headerRow;
    if ($groupBy !== null && !empty($rows)) {
        foreach (reportGroupRows($rows, $groupBy) as $section) {
            // Band judul kelompok
            $sheet->mergeCells("A{$rowNum}:{$lastColLetter}{$rowNum}");
            $sheet->setCellValue('A' . $rowNum, ($groupBy['title'] ?? 'Kelompok') . ': ' . $section['name'] . '   (' . count($section['rows']) . ' ' . ($groupBy['unit'] ?? 'baris') . ')');
            $sheet->getStyle("A{$rowNum}:{$lastColLetter}{$rowNum}")->getFont()->setBold(true)->setSize(11)->getColor()->setRGB('FFFFFF');
            $sheet->getStyle("A{$rowNum}:{$lastColLetter}{$rowNum}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E79');
            $rowNum++;
            $writeHeader($rowNum);
            $rowNum++;
            $rowNum = $writeRows($section['rows'], $rowNum);
            if (!empty($sumCols)) {
                $writeTotal($section['rows'], $rowNum, 'Subtotal ' . $section['name'], true, 'E7F1FF');
                $rowNum++;
            }
        }
        if (!empty($sumCols)) {
            $writeTotal($rows, $rowNum, 'TOTAL KESELURUHAN', true);
            $rowNum++;
        }
    } else {
        $writeHeader($rowNum);
        $rowNum++;
        $rowNum = $writeRows($rows, $rowNum);
        if (!empty($sumCols) && !empty($rows)) {
            $writeTotal($rows, $rowNum, 'TOTAL', false);
            $rowNum++;
        }
    }

    $lastDataRow = max($rowNum - 1, $headerRow);
    $sheet->getStyle("A{$headerRow}:{$lastColLetter}{$lastDataRow}")
        ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

    if ($footnote !== null && $footnote !== '') {
        $fnRow = $lastDataRow + 2;
        $sheet->mergeCells("A{$fnRow}:{$lastColLetter}{$fnRow}");
        $sheet->setCellValue('A' . $fnRow, $footnote);
        $sheet->getStyle('A' . $fnRow)->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('6C757D');
        $sheet->getStyle('A' . $fnRow)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getRowDimension($fnRow)->setRowHeight(26);
    }

    $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
    $sheet->setTitle('Laporan');

    // --- Notes "[tgl jam WIB], [user cetak]" di POJOK KANAN BAWAH: pakai footer
    // cetak asli Excel (muncul di dasar SETIAP halaman saat di-print) + tetap
    // ditulis sebagai baris kecil rata kanan supaya kelihatan juga waktu file
    // cuma dibuka (tidak dicetak). ---
    _excelPrintFooter($sheet);

    $noteRow = $lastDataRow + 3 + ($footnote !== null && $footnote !== '' ? 2 : 0);
    $sheet->mergeCells("A{$noteRow}:{$lastColLetter}{$noteRow}");
    $sheet->setCellValue('A' . $noteRow, printedAtLabel() . ', ' . printedByLabel());
    $sheet->getStyle('A' . $noteRow)->getFont()->setSize(8)->getColor()->setRGB('999999');
    $sheet->getStyle('A' . $noteRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

/**
 * ============================================================
 * EXPORT EXCEL LAPORAN STOK BARANG -- Detail & Rekap (Revisi 8 #9-#13).
 *
 * Struktur, kolom, grouping, & angka WAJIB sama persis dengan cetak PDF-nya
 * (fastPdfStockDetail()/fastPdfStockRecap() di app/helpers/pdf_table_helper.php). Data
 * masuk lewat parameter $groups/$rows yang datang dari method model yang SAMA
 * dipakai PDF (Inventory::stockDetailReport()/stockRecapReport()), dengan
 * $filters yang identik -- jadi filter periode/barang/"Stok != 0"/dll otomatis
 * konsisten antara PDF & Excel, tidak ada query terpisah di sini.
 * ============================================================
 */

/** Qty numerik untuk sel Excel: bilangan bulat tanpa desimal, selain itu 2 desimal
 *  -- mencerminkan formatQtyPrint() di kedua template cetak PDF stok. */
function _stockExcelQty($sheet, string $cell, $value): void
{
    $sheet->setCellValue($cell, $value !== null ? (float) $value : 0);
    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('#,##0.###');
    $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
}

/** Sel uang "Dengan Harga" -- kosong (bukan 0) kalau harga tidak ada. */
function _stockExcelMoney($sheet, string $cell, $value): void
{
    if ($value === null || $value === '') {
        return;
    }
    $sheet->setCellValue($cell, (float) $value);
    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('#,##0');
    $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
}

/** 3 baris judul (judul/perusahaan/periode) di atas tabel -- identik gaya dengan
 *  streamExcelReport(). Return nomor baris header tabel (baris 5). */
function _stockExcelTitleBlock($sheet, string $title, string $companyName, string $periodText, string $lastColLetter): int
{
    $sheet->mergeCells("A1:{$lastColLetter}1");
    $sheet->setCellValue('A1', $title);
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('C55A11');
    $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A2:{$lastColLetter}2");
    $sheet->setCellValue('A2', $companyName);
    $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11)->getColor()->setRGB('0070C0');
    $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->mergeCells("A3:{$lastColLetter}3");
    $sheet->setCellValue('A3', $periodText);
    $sheet->getStyle('A3')->getFont()->setSize(11)->getColor()->setRGB('0070C0');
    $sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    return 5;
}

/**
 * Notes "[tgl jam WIB], [user cetak]" di POJOK KANAN BAWAH:
 * - footer cetak asli Excel (dasar SETIAP halaman saat di-print)
 * - + satu baris kecil rata kanan supaya kelihatan juga waktu file dibuka biasa.
 */
function _stockExcelNotes($sheet, int $startRow, string $lastColLetter): void
{
    _excelPrintFooter($sheet);

    $sheet->mergeCells("A{$startRow}:{$lastColLetter}{$startRow}");
    $sheet->setCellValue('A' . $startRow, printedAtLabel() . ', ' . printedByLabel());
    $sheet->getStyle('A' . $startRow)->getFont()->setSize(8)->getColor()->setRGB('999999');
    $sheet->getStyle('A' . $startRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
}

/** Set footer cetak asli Excel: bagian kanan (&R) berisi notes tanggal/jam/user. */
function _excelPrintFooter($sheet): void
{
    $text = str_replace('&', '&&', printedAtLabel() . ', ' . printedByLabel());
    $sheet->getHeaderFooter()->setOddFooter('&R&8&K808080' . $text);
    $sheet->getHeaderFooter()->setEvenFooter('&R&8&K808080' . $text);
}

function _stockExcelStream(Spreadsheet $spreadsheet, string $filename): void
{
    $spreadsheet->getActiveSheet()->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
    header('Cache-Control: max-age=0');
    (new Xlsx($spreadsheet))->save('php://output');
    exit;
}

/**
 * Blok kolom "Saldo Awal / In / Out / Saldo Akhir" (+ sub "Dengan Harga" bila
 * $showPrice) untuk Excel stok. $firstColIdx = index kolom pertama (1-based, A=1).
 * Return [$blocks, $C (map "key_1"/"key_2" -> huruf kolom), $lastColIdx].
 */
function _stockPriceBlocks(bool $showPrice, int $firstColIdx): array
{
    $defs = [['sa', 'Saldo Awal', ['Qty', 'Satuan'], [10, 8]]];
    if ($showPrice) { $defs[] = ['sa_h', 'Dengan Harga', ['Harga Satuan', 'Total'], [12, 13]]; }
    $defs[] = ['in', 'In', ['Qty', 'Satuan'], [10, 8]];
    if ($showPrice) { $defs[] = ['in_h', 'Dengan Harga', ['Harga Satuan', 'Total'], [12, 13]]; }
    $defs[] = ['out', 'Out', ['Qty', 'Satuan'], [10, 8]];
    if ($showPrice) { $defs[] = ['out_h', 'Dengan Harga', ['Harga Satuan', 'Total'], [12, 13]]; }
    $defs[] = ['akhir', 'Saldo Akhir', ['Qty', 'Satuan'], [10, 8]];
    if ($showPrice) { $defs[] = ['akhir_h', 'Dengan Harga', ['Harga Satuan', 'Total'], [12, 13]]; }

    $blocks = [];
    $C = [];
    $idx = $firstColIdx;
    foreach ($defs as [$key, $label, $subLabels, $widths]) {
        $c1 = Coordinate::stringFromColumnIndex($idx);
        $c2 = Coordinate::stringFromColumnIndex($idx + 1);
        $blocks[] = ['label' => $label, 'sub' => $subLabels, 'w' => $widths, 'c1' => $c1, 'c2' => $c2];
        $C[$key . '_1'] = $c1;
        $C[$key . '_2'] = $c2;
        $idx += 2;
    }
    return [$blocks, $C, $idx - 1];
}

/**
 * Excel DETAIL Stok -- cerminan fastPdfStockDetail() (pdf_table_helper.php).
 * $showPrice = false -> kolom & baris "Dengan Harga" / total nilai dihilangkan.
 */
function streamStockDetailExcel(array $groups, string $companyName, string $periodText, string $filename, bool $showPrice = true): void
{
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Detail Stok');

    [$blocks, $C, $lastIdx] = _stockPriceBlocks($showPrice, 5); // A-D info, blok mulai E
    $lastColLetter = Coordinate::stringFromColumnIndex($lastIdx);
    $colBeforeAkhir = Coordinate::stringFromColumnIndex(Coordinate::columnIndexFromString($C['akhir_1']) - 1);

    $headerRow = _stockExcelTitleBlock($sheet, 'Laporan Stok Barang - Detail', $companyName, $periodText, $lastColLetter);
    $sub = $headerRow + 1;

    foreach (['A' => 'Tanggal', 'B' => 'No Bukti', 'C' => 'Kode Barang', 'D' => 'Nama Barang'] as $col => $label) {
        $sheet->setCellValue($col . $headerRow, $label);
        $sheet->mergeCells("{$col}{$headerRow}:{$col}{$sub}");
    }
    foreach ($blocks as $b) {
        $sheet->setCellValue($b['c1'] . $headerRow, $b['label']);
        $sheet->mergeCells("{$b['c1']}{$headerRow}:{$b['c2']}{$headerRow}");
        $sheet->setCellValue($b['c1'] . $sub, $b['sub'][0]);
        $sheet->setCellValue($b['c2'] . $sub, $b['sub'][1]);
        $sheet->getColumnDimension($b['c1'])->setWidth($b['w'][0]);
        $sheet->getColumnDimension($b['c2'])->setWidth($b['w'][1]);
    }
    foreach (['A' => 15, 'B' => 15, 'C' => 15, 'D' => 30] as $c => $w) {
        $sheet->getColumnDimension($c)->setWidth($w);
    }
    $sheet->getStyle("A{$headerRow}:{$lastColLetter}{$sub}")->getFont()->setBold(true);
    $sheet->getStyle("A{$headerRow}:{$lastColLetter}{$sub}")->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);

    $row = $sub + 1;
    $firstDataRow = $row;
    $grandIn = 0.0;
    $grandOut = 0.0;
    $grandAkhir = 0.0;
    foreach ($groups as $g) {
        $grandIn    += (float) ($g['in_total_value'] ?? 0);
        $grandOut   += (float) ($g['out_total_value'] ?? 0);
        $grandAkhir += (float) ($g['saldo_akhir_value'] ?? 0);
    }
    // Urutan KRONOLOGIS seperti PDF; "Saldo Akhir" barang ($line === null) setelah transaksi terakhirnya.
    foreach (stockDetailSequence($groups) as [$g, $line]) {
        if ($line !== null) {
            $hasIn  = (float) $line['in_qty'] > 0;
            $hasOut = (float) $line['out_qty'] > 0;
            $priced = ($line['line_price'] ?? null) !== null;

            $sheet->setCellValue('A' . $row, formatTanggal(substr((string) $line['transaction_date'], 0, 10)));
            $sheet->setCellValue('B' . $row, $line['no_bukti'] !== '' ? $line['no_bukti'] : '-');
            $sheet->setCellValue('C' . $row, $g['item_code'] ?: '-');
            $sheet->setCellValue('D' . $row, stockReportItemLabel($g));

            _stockExcelQty($sheet, $C['sa_1'] . $row, $line['saldo_awal']);
            $sheet->setCellValue($C['sa_2'] . $row, $g['unit']);

            if ($hasIn) {
                _stockExcelQty($sheet, $C['in_1'] . $row, $line['in_qty']);
                $sheet->setCellValue($C['in_2'] . $row, $g['unit']);
                if ($showPrice && $priced) {
                    _stockExcelMoney($sheet, $C['in_h_1'] . $row, $line['line_price']);
                    _stockExcelMoney($sheet, $C['in_h_2'] . $row, $line['in_value']);
                }
            }
            if ($hasOut) {
                _stockExcelQty($sheet, $C['out_1'] . $row, $line['out_qty']);
                $sheet->setCellValue($C['out_2'] . $row, $g['unit']);
                if ($showPrice && $priced) {
                    _stockExcelMoney($sheet, $C['out_h_1'] . $row, $line['line_price']);
                    _stockExcelMoney($sheet, $C['out_h_2'] . $row, $line['out_value']);
                }
            }

            _stockExcelQty($sheet, $C['akhir_1'] . $row, $line['saldo_akhir']);
            $sheet->setCellValue($C['akhir_2'] . $row, $g['unit']);
            if ($showPrice && ($line['saldo_akhir_price'] ?? null) !== null) {
                _stockExcelMoney($sheet, $C['akhir_h_1'] . $row, $line['saldo_akhir_price']);
                _stockExcelMoney($sheet, $C['akhir_h_2'] . $row, $line['saldo_akhir_value']);
            }
            $row++;
            continue;
        }
        // Baris ringkasan "Saldo Akhir" per barang
        $sheet->setCellValue('A' . $row, 'Saldo Akhir - ' . ($g['item_code'] ?: $g['item_name']));
        $sheet->mergeCells("A{$row}:{$colBeforeAkhir}{$row}");
        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")->getFont()->setBold(true);
        $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        _stockExcelQty($sheet, $C['akhir_1'] . $row, $g['saldo_akhir']);
        $sheet->setCellValue($C['akhir_2'] . $row, $g['unit']);
        if ($showPrice && ($g['saldo_akhir_price'] ?? null) !== null) {
            _stockExcelMoney($sheet, $C['akhir_h_1'] . $row, $g['saldo_akhir_price']);
            _stockExcelMoney($sheet, $C['akhir_h_2'] . $row, $g['saldo_akhir_value']);
        }
        $row++;
    }
    if ($row === $firstDataRow) {
        $sheet->setCellValue('A' . $row, 'Tidak ada mutasi stok pada periode ini.');
        $sheet->mergeCells("A{$row}:{$lastColLetter}{$row}");
        $row++;
    } elseif ($showPrice) {
        $mergeEnd = Coordinate::stringFromColumnIndex(Coordinate::columnIndexFromString($C['in_h_2']) - 1);
        $sheet->setCellValue('A' . $row, 'TOTAL SALDO KESELURUHAN');
        $sheet->mergeCells("A{$row}:{$mergeEnd}{$row}");
        $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        _stockExcelMoney($sheet, $C['in_h_2'] . $row, $grandIn);
        _stockExcelMoney($sheet, $C['out_h_2'] . $row, $grandOut);
        _stockExcelMoney($sheet, $C['akhir_h_2'] . $row, $grandAkhir);
        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")->getFont()->setBold(true);
        $row++;
    }

    $lastDataRow = $row - 1;
    $sheet->getStyle("A{$headerRow}:{$lastColLetter}{$lastDataRow}")
        ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    _stockExcelNotes($sheet, $lastDataRow + 3, $lastColLetter);

    _stockExcelStream($spreadsheet, $filename);
}

/**
 * ============================================================
 * EXPORT EXCEL "TARIK SEMUA" (Revisi lanjutan poin 3) -- isi & pengelompokan
 * SAMA PERSIS dengan versi PDF (fastPdfCashGrouped() di pdf_table_helper.php), dibangun dari
 * $groups yang sama (CashController::buildGroupedByPic()), cuma beda format
 * output. Kolom: Tanggal | No Bukti | Project | Uraian | Masuk | Keluar,
 * dikelompokkan per PIC (judul grup + subtotal), lalu Grand Total di akhir.
 *
 * @param array $groups ['pic' => ['pic','rows'=>[...],'masuk','keluar']]
 * ============================================================
 */
function streamCashReportGroupedExcel(array $groups, string $companyName, string $periodText, string $filename, string $reportTitle = 'Laporan Kas'): void
{
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Tarik Semua');

    $lastColLetter = 'F'; // Tanggal|No Bukti|Project|Uraian|Masuk|Keluar
    $row = _stockExcelTitleBlock($sheet, $reportTitle, $companyName, $periodText, $lastColLetter);

    foreach (['A' => 12, 'B' => 16, 'C' => 22, 'D' => 40, 'E' => 16, 'F' => 16] as $c => $w) {
        $sheet->getColumnDimension($c)->setWidth($w);
    }
    $money = '#,##0;[Red]-#,##0';
    $grandMasuk = 0.0;
    $grandKeluar = 0.0;

    if (empty($groups)) {
        $sheet->mergeCells("A{$row}:{$lastColLetter}{$row}");
        $sheet->setCellValue('A' . $row, 'Tidak ada transaksi pada periode/filter ini.');
        $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $row++;
    }

    foreach ($groups as $g) {
        $sheet->mergeCells("A{$row}:{$lastColLetter}{$row}");
        $sheet->setCellValue('A' . $row, 'PIC: ' . mb_strtoupper($g['pic']));
        $sheet->getStyle('A' . $row)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle('A' . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('212529');
        $row++;

        $labels = ['A' => 'Tanggal', 'B' => 'No Bukti', 'C' => 'Project', 'D' => 'Uraian', 'E' => 'Masuk', 'F' => 'Keluar'];
        foreach ($labels as $col => $label) {
            $sheet->setCellValue($col . $row, $label);
        }
        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")->getFont()->setBold(true);
        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F1F3F5');
        $row++;

        foreach ($g['rows'] as $r) {
            $sheet->setCellValue('A' . $row, !empty($r['trx_date_full']) ? date('j-M-y', strtotime($r['trx_date_full'])) : '');
            $sheet->setCellValue('B' . $row, $r['no_bukti_full'] ?? '');
            $sheet->setCellValue('C' . $row, $r['project_name_full'] ?: '-');
            $sheet->setCellValue('D' . $row, $r['uraian']);
            if ((float) $r['masuk'] != 0.0) {
                $sheet->setCellValue('E' . $row, (float) $r['masuk']);
            }
            if ((float) $r['keluar'] != 0.0) {
                $sheet->setCellValue('F' . $row, (float) $r['keluar']);
            }
            $sheet->getStyle("E{$row}:F{$row}")->getNumberFormat()->setFormatCode($money);
            $row++;
        }

        $sheet->mergeCells("A{$row}:D{$row}");
        $sheet->setCellValue('A' . $row, 'Total PIC ' . mb_strtoupper($g['pic']));
        $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->setCellValue('E' . $row, (float) $g['masuk']);
        $sheet->setCellValue('F' . $row, (float) $g['keluar']);
        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")->getFont()->setBold(true);
        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8F9FA');
        $sheet->getStyle("E{$row}:F{$row}")->getNumberFormat()->setFormatCode($money);
        $grandMasuk += (float) $g['masuk'];
        $grandKeluar += (float) $g['keluar'];
        $row++;
        $row++; // spasi antar kelompok PIC
    }

    $lastDataRow = $row - 1;

    $row++;
    $sheet->mergeCells("A{$row}:D{$row}");
    $sheet->setCellValue('A' . $row, 'GRAND TOTAL');
    $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('212529');
    $sheet->setCellValue('E' . $row, $grandMasuk);
    $sheet->setCellValue('F' . $row, $grandKeluar);
    $sheet->getStyle("E{$row}:F{$row}")->getNumberFormat()->setFormatCode($money);
    $row++;
    $sheet->mergeCells("A{$row}:{$lastColLetter}{$row}");
    $sheet->setCellValue('A' . $row, 'Saldo: ' . number_format($grandMasuk - $grandKeluar, 0, ',', '.'));
    $sheet->getStyle('A' . $row)->getFont()->setBold(true);
    $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

    $sheet->getStyle("A5:{$lastColLetter}{$lastDataRow}")
        ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    _stockExcelNotes($sheet, $row + 3, $lastColLetter);

    _stockExcelStream($spreadsheet, $filename);
}

/**
 * ============================================================
 * EXPORT EXCEL LAPORAN KAS (Revisi 9, +PIC & judul dinamis Revisi Kas/Bank) --
 * format buku kas sesuai contoh user:
 * Tgl | No Bukti | Uraian | Qty | Satuan | Masuk | Keluar | Saldo Akhir | PIC,
 * dengan baris "Saldo Awal" di atas dan "Saldo Akhir" di bawah.
 *
 * @param array $ledger Hasil CashTransaction::reportLedger():
 *              ['saldo_awal'=>float, 'saldo_akhir'=>float, 'rows'=>[
 *                 ['trx_date','no_bukti','uraian','qty','satuan','masuk','keluar','saldo','pic'], ...]]
 * @param string $reportTitle Judul dinamis (mis. "LAPORAN KAS PEI HAI" / "LAPORAN KAS — SEMUA PROJECT")
 *               -- TIDAK hard-code nama project, dihitung di CashController::reportTitle().
 * ============================================================
 */
function streamCashReportExcel(array $ledger, string $companyName, string $periodText, string $filename, string $reportTitle = 'Laporan Kas'): void
{
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Laporan Kas');

    $lastColLetter = 'I'; // 9 kolom (+PIC)
    $headerRow = _stockExcelTitleBlock($sheet, $reportTitle, $companyName, $periodText, $lastColLetter);

    $labels = ['A' => 'Tgl', 'B' => 'No Bukti', 'C' => 'Uraian', 'D' => 'Qty', 'E' => 'Satuan', 'F' => 'Masuk', 'G' => 'Keluar', 'H' => 'Saldo Akhir', 'I' => 'PIC'];
    foreach ($labels as $col => $label) {
        $sheet->setCellValue($col . $headerRow, $label);
    }
    foreach (['A' => 12, 'B' => 16, 'C' => 40, 'D' => 10, 'E' => 15, 'F' => 16, 'G' => 16, 'H' => 18, 'I' => 14] as $c => $w) {
        $sheet->getColumnDimension($c)->setWidth($w);
    }
    $sheet->getStyle("A{$headerRow}:{$lastColLetter}{$headerRow}")->getFont()->setBold(true);
    $sheet->getStyle("A{$headerRow}:{$lastColLetter}{$headerRow}")->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

    $money = '#,##0';
    // Format nominal yang bisa bernilai negatif: minus + merah supaya koreksi
    // Kas kelihatan jelas di Excel.
    $moneyNeg = '#,##0;[Red]-#,##0';
    $row = $headerRow + 1;

    // >1 akun (Kas + Bank / beberapa Bank) -> 1 seksi per akun, lihat
    // CashController::groupLedgerByAccount(); selain itu 1 seksi datar.
    $grouped  = !empty($ledger['groups']);
    $sections = $grouped ? $ledger['groups'] : [[
        'label' => null, 'saldo_awal' => $ledger['saldo_awal'],
        'rows' => $ledger['rows'], 'saldo_akhir' => $ledger['saldo_akhir'],
    ]];

    foreach ($sections as $sec) {
        if ($sec['label'] !== null) {
            $sheet->setCellValue('A' . $row, $sec['label']);
            $sheet->mergeCells("A{$row}:I{$row}");
            $sheet->getStyle("A{$row}:I{$row}")->getFont()->setBold(true)->getColor()->setRGB('0A3A7A');
            $sheet->getStyle("A{$row}:I{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CFE2FF');
            $row++;
        }

        // Saldo Awal
        $sheet->setCellValue('A' . $row, 'Saldo Awal');
        $sheet->mergeCells("A{$row}:G{$row}");
        $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->setCellValue('H' . $row, (float) $sec['saldo_awal']);
        $sheet->getStyle('H' . $row)->getNumberFormat()->setFormatCode($moneyNeg);
        $sheet->getStyle("A{$row}:I{$row}")->getFont()->setBold(true);
        $row++;

        foreach ($sec['rows'] as $r) {
            $isBank = ($r['source'] ?? 'kas') === 'bank';
            $first  = !empty($r['is_first']);
            $sheet->setCellValue('A' . $row, $first && !empty($r['trx_date_full']) ? date('j-M-y', strtotime($r['trx_date_full'])) : '');
            $sheet->setCellValue('B' . $row, $first ? ($r['no_bukti_full'] ?? '') : '');
            $sheet->setCellValue('C' . $row, $r['uraian'] . ($isBank && !$grouped ? ' (' . $r['kategori'] . ')' : ''));
            if (!$isBank) {
                $sheet->setCellValue('D' . $row, (float) $r['qty']);
                $sheet->setCellValue('E' . $row, (float) $r['satuan']);
            }
            // Nominal Kas boleh negatif (koreksi/refund) -> tampilkan apa pun yang
            // bukan nol, termasuk nilai minus.
            if ((float) $r['masuk'] != 0.0) {
                $sheet->setCellValue('F' . $row, (float) $r['masuk']);
            }
            if ((float) $r['keluar'] != 0.0) {
                $sheet->setCellValue('G' . $row, (float) $r['keluar']);
            }
            $sheet->setCellValue('H' . $row, (float) $r['saldo']);
            $sheet->setCellValue('I' . $row, $first ? ($r['pic_full'] ?? '') : '');
            $sheet->getStyle("D{$row}")->getNumberFormat()->setFormatCode('#,##0.##');
            $sheet->getStyle("E{$row}:H{$row}")->getNumberFormat()->setFormatCode($moneyNeg);
            $row++;
        }

        if ($grouped) {
            $sheet->setCellValue('A' . $row, 'Saldo Akhir ' . $sec['label']);
            $sheet->mergeCells("A{$row}:E{$row}");
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->setCellValue('F' . $row, (float) $sec['masuk']);
            $sheet->setCellValue('G' . $row, (float) $sec['keluar']);
            $sheet->setCellValue('H' . $row, (float) $sec['saldo_akhir']);
            $sheet->getStyle("F{$row}:H{$row}")->getNumberFormat()->setFormatCode($moneyNeg);
            $sheet->getStyle("A{$row}:I{$row}")->getFont()->setBold(true);
            $sheet->getStyle("A{$row}:I{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F1F3F5');
            $row++;
        }
    }

    // Saldo Akhir
    $sheet->setCellValue('A' . $row, $grouped ? 'Total Saldo Akhir (semua akun)' : 'Saldo Akhir');
    $sheet->mergeCells("A{$row}:G{$row}");
    $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    $sheet->setCellValue('H' . $row, (float) $ledger['saldo_akhir']);
    $sheet->getStyle('H' . $row)->getNumberFormat()->setFormatCode($moneyNeg);
    $sheet->getStyle("A{$row}:I{$row}")->getFont()->setBold(true);

    $lastDataRow = $row;
    $sheet->getStyle("A{$headerRow}:{$lastColLetter}{$lastDataRow}")
        ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    _stockExcelNotes($sheet, $lastDataRow + 3, $lastColLetter);

    _stockExcelStream($spreadsheet, $filename);
}

/**
 * Excel REKAP Stok -- cerminan fastPdfStockRecap() (pdf_table_helper.php):
 * satu baris per barang, ringkasan Saldo Awal / In (total masuk) / Out (total
 * keluar) / Saldo Akhir (masing-masing Qty + Satuan).
 *
 * @param array $rows Hasil Inventory::stockRecapReport() -- item_code, item_name,
 *              unit, saldo_awal, mutasi_masuk, mutasi_keluar, saldo_akhir
 */
function streamStockRecapExcel(array $rows, string $companyName, string $periodText, string $filename, bool $showPrice = true): void
{
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Rekap Stok');

    [$blocks, $C, $lastIdx] = _stockPriceBlocks($showPrice, 4); // A-C info, blok mulai D
    $lastColLetter = Coordinate::stringFromColumnIndex($lastIdx);
    $colBeforeAkhir = Coordinate::stringFromColumnIndex(Coordinate::columnIndexFromString($C['akhir_1']) - 1);

    $headerRow = _stockExcelTitleBlock($sheet, 'Laporan Stok Barang - Rekap', $companyName, $periodText, $lastColLetter);
    $sub = $headerRow + 1;

    foreach (['A' => 'No', 'B' => 'Kode Barang', 'C' => 'Nama Barang'] as $col => $label) {
        $sheet->setCellValue($col . $headerRow, $label);
        $sheet->mergeCells("{$col}{$headerRow}:{$col}{$sub}");
    }
    foreach ($blocks as $b) {
        $sheet->setCellValue($b['c1'] . $headerRow, $b['label']);
        $sheet->mergeCells("{$b['c1']}{$headerRow}:{$b['c2']}{$headerRow}");
        $sheet->setCellValue($b['c1'] . $sub, $b['sub'][0]);
        $sheet->setCellValue($b['c2'] . $sub, $b['sub'][1]);
        $sheet->getColumnDimension($b['c1'])->setWidth($b['w'][0]);
        $sheet->getColumnDimension($b['c2'])->setWidth($b['w'][1]);
    }
    foreach (['A' => 6, 'B' => 15, 'C' => 32] as $c => $w) {
        $sheet->getColumnDimension($c)->setWidth($w);
    }
    $sheet->getStyle("A{$headerRow}:{$lastColLetter}{$sub}")->getFont()->setBold(true);
    $sheet->getStyle("A{$headerRow}:{$lastColLetter}{$sub}")->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);

    $row = $sub + 1;
    if (empty($rows)) {
        $sheet->setCellValue('A' . $row, 'Tidak ada data barang yang cocok dengan filter ini.');
        $sheet->mergeCells("A{$row}:{$lastColLetter}{$row}");
        $row++;
    }
    $grandIn = 0.0;
    $grandOut = 0.0;
    $grandAkhir = 0.0;
    foreach ($rows as $i => $r) {
        $priced = ($r['in_unit_price'] ?? null) !== null;
        $akhirPriced = ($r['saldo_akhir_price'] ?? null) !== null;
        $grandIn    += (float) ($r['in_value'] ?? 0);
        $grandOut   += (float) ($r['out_value'] ?? 0);
        $grandAkhir += (float) ($r['saldo_akhir_value'] ?? 0);

        $sheet->setCellValue('A' . $row, $i + 1);
        $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->setCellValue('B' . $row, $r['item_code'] ?: '-');
        $sheet->setCellValue('C' . $row, stockReportItemLabel($r));

        _stockExcelQty($sheet, $C['sa_1'] . $row, $r['saldo_awal']);
        $sheet->setCellValue($C['sa_2'] . $row, $r['unit']);

        _stockExcelQty($sheet, $C['in_1'] . $row, $r['mutasi_masuk']);
        $sheet->setCellValue($C['in_2'] . $row, $r['unit']);
        if ($showPrice && $priced) {
            _stockExcelMoney($sheet, $C['in_h_1'] . $row, $r['in_unit_price']);
            _stockExcelMoney($sheet, $C['in_h_2'] . $row, $r['in_value']);
        }

        _stockExcelQty($sheet, $C['out_1'] . $row, $r['mutasi_keluar']);
        $sheet->setCellValue($C['out_2'] . $row, $r['unit']);
        if ($showPrice && $akhirPriced && (float) $r['mutasi_keluar'] > 0) {
            _stockExcelMoney($sheet, $C['out_h_1'] . $row, $r['saldo_akhir_price']);
            _stockExcelMoney($sheet, $C['out_h_2'] . $row, $r['out_value']);
        }

        _stockExcelQty($sheet, $C['akhir_1'] . $row, $r['saldo_akhir']);
        $sheet->setCellValue($C['akhir_2'] . $row, $r['unit']);
        if ($showPrice && $akhirPriced) {
            _stockExcelMoney($sheet, $C['akhir_h_1'] . $row, $r['saldo_akhir_price']);
            _stockExcelMoney($sheet, $C['akhir_h_2'] . $row, $r['saldo_akhir_value']);
        }
        $row++;
    }

    if (!empty($rows) && $showPrice) {
        $mergeEnd = Coordinate::stringFromColumnIndex(Coordinate::columnIndexFromString($C['in_h_2']) - 1);
        $sheet->setCellValue('A' . $row, 'TOTAL SALDO KESELURUHAN');
        $sheet->mergeCells("A{$row}:{$mergeEnd}{$row}");
        $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        _stockExcelMoney($sheet, $C['in_h_2'] . $row, $grandIn);
        _stockExcelMoney($sheet, $C['out_h_2'] . $row, $grandOut);
        _stockExcelMoney($sheet, $C['akhir_h_2'] . $row, $grandAkhir);
        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")->getFont()->setBold(true);
        $row++;
    }

    $lastDataRow = $row - 1;
    $sheet->getStyle("A{$headerRow}:{$lastColLetter}{$lastDataRow}")
        ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    _stockExcelNotes($sheet, $lastDataRow + 3, $lastColLetter);

    _stockExcelStream($spreadsheet, $filename);
}

/**
 * Excel STOK TERSEDIA -- template "Laporan Stok Barang - Rekap" versi ringkas:
 * No, Kode Barang, Nama Barang, Stock Tersedia (Qty + Satuan). Tanpa harga &
 * tanpa baris periode. Cerminan fastPdfStockAvailable() (pdf_table_helper.php).
 *
 * @param array $rows Hasil Inventory::stockMutationReport() yang sudah disaring
 *              saldo_akhir > 0 -- item_code, item_name, unit, saldo_akhir
 */
function streamStockAvailableExcel(array $rows, string $companyName, string $filename): void
{
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Stok Tersedia');

    $headerRow = _stockExcelTitleBlock($sheet, 'Laporan Stok Barang - Rekap', $companyName, '', 'E');
    $sub = $headerRow + 1;

    foreach (['A' => 'No', 'B' => 'Kode Barang', 'C' => 'Nama Barang'] as $col => $label) {
        $sheet->setCellValue($col . $headerRow, $label);
        $sheet->mergeCells("{$col}{$headerRow}:{$col}{$sub}");
    }
    $sheet->setCellValue('D' . $headerRow, 'Stock Tersedia');
    $sheet->mergeCells("D{$headerRow}:E{$headerRow}");
    $sheet->setCellValue('D' . $sub, 'Qty');
    $sheet->setCellValue('E' . $sub, 'Satuan');
    foreach (['A' => 6, 'B' => 18, 'C' => 38, 'D' => 10, 'E' => 10] as $c => $w) {
        $sheet->getColumnDimension($c)->setWidth($w);
    }
    $sheet->getStyle("A{$headerRow}:E{$sub}")->getFont()->setBold(true);
    $sheet->getStyle("A{$headerRow}:E{$sub}")->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);

    $row = $sub + 1;
    if (empty($rows)) {
        $sheet->setCellValue('A' . $row, 'Tidak ada stok tersedia yang cocok dengan filter ini.');
        $sheet->mergeCells("A{$row}:E{$row}");
        $row++;
    }
    foreach ($rows as $i => $r) {
        $sheet->setCellValue('A' . $row, $i + 1);
        $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->setCellValue('B' . $row, $r['item_code'] ?: '-');
        $sheet->setCellValue('C' . $row, stockReportItemLabel($r));
        _stockExcelQty($sheet, 'D' . $row, $r['saldo_akhir']);
        $sheet->setCellValue('E' . $row, $r['unit']);
        $row++;
    }

    $lastDataRow = $row - 1;
    $sheet->getStyle("A{$headerRow}:E{$lastDataRow}")
        ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    _stockExcelNotes($sheet, $lastDataRow + 3, 'E');

    _stockExcelStream($spreadsheet, $filename);
}
