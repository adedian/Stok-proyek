<?php
require_once ROOT_PATH . '/core/Model.php';

/**
 * VehicleDocument -- inventaris dokumen per kendaraan (nama, jenis, nomor, tahun, keterangan) + scan/foto asli opsional.
 * Data awal berasal dari impor Excel "List Dokumen Kendaraan"; file fisik diunggah belakangan lewat detail kendaraan.
 * Baris hanya bertambah/diubah dari layar (hapus = hapus baris daftar + berkasnya, tidak memengaruhi aktivitas lain).
 */
class VehicleDocument extends Model
{
    protected string $table = 'vehicle_documents';

    /** Jenis dokumen yang ditawarkan di form (boleh diketik bebas). */
    public const TYPES = [
        'Kartu Uji Berkala (KIR)', 'Surat Lulus Uji KIR', 'Pendaftaran KIR', 'STNK', 'BPKB', 'Surat Kuasa',
        'Hasil Cek Fisik', 'Plat Rangka / Nomor Rangka', 'Faktur / Kwitansi', 'Surat Keterangan / Pernyataan', 'Lainnya',
    ];

    public function forVehicle(int $vehicleId): array
    {
        return $this->db->fetchAll('SELECT * FROM vehicle_documents WHERE vehicle_id = :v ORDER BY sort_order, id', ['v' => $vehicleId]);
    }

    public function nextSort(int $vehicleId): int
    {
        return (int) ($this->db->fetchOne('SELECT COALESCE(MAX(sort_order), 0) + 1 AS n FROM vehicle_documents WHERE vehicle_id = :v', ['v' => $vehicleId])['n'] ?? 1);
    }

    /**
     * Uraikan satu baris "List Dokumen" Excel menjadi kolom terstruktur TANPA mengubah teksnya:
     *   name   = isi baris tanpa awalan penomoran "1. " (teks selebihnya apa adanya, termasuk "(2 ply)")
     *   type   = jenis hasil pencocokan kata kunci (bukan tebakan bebas; tak cocok -> 'Lainnya')
     *   number = nomor dokumen hanya bila tertulis jelas ("No. SB 270145 K", "Plat Rangka <no>", "KIR A-154")
     *   year   = tahun hanya bila tepat SATU tahun tertulis di baris (rentang "2017 - 2019 & 2025" -> kosong)
     *   notes  = isi tanda kurung ("2 ply"), bila ada
     */
    public static function parseLine(string $line): array
    {
        $src = trim($line);
        $name = trim(preg_replace('/^\s*\d+\s*[.)]\s*/u', '', $src));

        $number = null;
        if (preg_match('/\bNo(?:\.\s*|\s+)((?=[A-Z0-9 \-\/]*\d)[A-Z0-9][A-Z0-9 \-\/]*[A-Z0-9])\s*(?:\(|$)/iu', $name, $m)) {
            $number = trim($m[1]);
        } elseif (preg_match('/Plat\s+Rangka\s+([A-Z0-9]{8,})/iu', $name, $m)) {
            $number = $m[1];
        } elseif (preg_match('/Pendaftaran\s+KIR\s+([A-Z]-\d+)/iu', $name, $m)) {
            $number = $m[1];
        }

        $year = null;
        if (preg_match_all('/(?<![\dA-Za-z])((?:19|20)\d{2})(?![\dA-Za-z])/u', $name, $ym)) {
            $years = array_values(array_unique($ym[1]));
            if (count($years) === 1) {
                $year = (int) $years[0];
            }
        }

        $notes = null;
        if (preg_match('/\(([^)]*)\)/u', $name, $nm) && trim($nm[1]) !== '') {
            $notes = trim($nm[1]);
        }

        return ['name' => $name, 'type' => self::classify($name), 'number' => $number, 'year' => $year, 'notes' => $notes, 'source' => $src];
    }

    public static function classify(string $name): string
    {
        $n = mb_strtolower($name);
        $rules = [
            ['kartu uji berkala', 'Kartu Uji Berkala (KIR)'],
            ['tidak lulus', 'Surat Keterangan / Pernyataan'],
            ['lulus uji', 'Surat Lulus Uji KIR'],
            ['lulus kir', 'Surat Lulus Uji KIR'],
            ['bukti pendaftaran kir', 'Pendaftaran KIR'],
            ['surat kuasa', 'Surat Kuasa'],
            ['cek fisik', 'Hasil Cek Fisik'],
            ['plat rangka', 'Plat Rangka / Nomor Rangka'],
            ['bpkb', 'BPKB'],
            ['stnk', 'STNK'],
            ['kwitansi', 'Faktur / Kwitansi'],
            ['faktur', 'Faktur / Kwitansi'],
            ['surat kehilangan', 'Surat Keterangan / Pernyataan'],
            ['surat pernyataan', 'Surat Keterangan / Pernyataan'],
            ['surat pelepasan', 'Surat Keterangan / Pernyataan'],
            ['surat mutasi', 'Surat Keterangan / Pernyataan'],
            ['surat keterangan', 'Surat Keterangan / Pernyataan'],
        ];
        foreach ($rules as [$kw, $type]) {
            if (mb_strpos($n, $kw) !== false) {
                return $type;
            }
        }
        return 'Lainnya';
    }
}
