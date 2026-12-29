<?php
require_once ROOT_PATH . '/core/Model.php';
require_once ROOT_PATH . '/app/models/CodeConfig.php';

/**
 * Master Bank -- sumber dropdown Bank (Loan/HR) untuk modul Bank. Pola
 * identik CashCategory/MasterRekening.
 */
class MasterBank extends Model
{
    protected string $table = 'master_banks';
    protected bool $softDelete = true;

    public array $jenisLabels = [
        'loan' => 'Loan',
        'hr'   => 'HR',
        'kas'  => 'Kas',
    ];

    /**
     * Prefix No Bukti transaksi Bank. Dasarnya per Mutasi (Master Kode 'bank_masuk' / 'bank_keluar',
     * default BM / BK). Bank berjenis LOAN mendapat huruf "L" di belakangnya: Masuk -> BML, Keluar -> BKL
     * (urutan nomor terpisah dari BM/BK). Bank berjenis KAS (Kas Besar) mendapat huruf "K" di depannya:
     * Masuk -> KBM, Keluar -> KBK (urutan nomor juga terpisah). Bank HR tetap BM / BK. Jenis dibaca dari database.
     */
    public function noBuktiPrefix(string $mutasi, int $bankId): string
    {
        $entityType = $mutasi === 'masuk' ? 'bank_masuk' : 'bank_keluar';
        $base = $mutasi === 'masuk' ? 'BM' : 'BK';
        $cfg = (new CodeConfig())->getConfig($entityType);
        if ($cfg && $cfg['prefix'] !== '') {
            $base = $cfg['prefix'];
        }
        $bank = $bankId > 0 ? $this->find($bankId) : null;
        $jenis = $bank['jenis'] ?? '';
        if ($jenis === 'loan') {
            return $base . 'L';
        }
        if ($jenis === 'kas') {
            return 'K' . $base;
        }
        return $base;
    }

    /**
     * Palet warna otomatis Permintaan Otorisasi (urutan = kuning, hijau, peach, oranye seperti
     * spreadsheet referensi, lalu warna lain) -- dipakai bila kolom `warna` rekening kosong,
     * sehingga rekening BARU otomatis dapat warna sendiri (berdasarkan id, stabil).
     */
    public const AUTO_COLORS = ['#FFFF00', '#92D050', '#FCE4D6', '#F4B084', '#BDD7EE', '#D9C3E8', '#FFD966', '#C6E0B4', '#F8CBAD', '#B4C7E7'];

    public static function reportColor(array $bank): string
    {
        $w = (string) ($bank['warna'] ?? '');
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $w)) {
            return strtoupper($w);
        }
        $idx = max(0, ((int) ($bank['id'] ?? 1)) - 1) % count(self::AUTO_COLORS);
        return self::AUTO_COLORS[$idx];
    }

    /** Warna teks (hitam/putih) yang terbaca di atas latar $hex. */
    public static function textColorOn(string $hex): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6) {
            return '#000000';
        }
        $lum = 0.299 * hexdec(substr($hex, 0, 2)) + 0.587 * hexdec(substr($hex, 2, 2)) + 0.114 * hexdec(substr($hex, 4, 2));
        return $lum < 140 ? '#FFFFFF' : '#000000';
    }

    /** Label rekening untuk laporan: "No. Rekening - Nama Bank" bila nomor ada, selain itu "Nama Bank". */
    public static function reportLabel(array $bank): string
    {
        $no = trim((string) ($bank['no_rekening'] ?? ''));
        $name = (string) ($bank['bank_name'] ?? '');
        return $no !== '' ? $name . ' - ' . $no : $name;
    }

    /**
     * Rekening Tujuan (teks bebas/snapshot) -> id Master Bank kalau penerimanya rekening perusahaan SENDIRI
     * (pindah dana), selain itu null. Urutan:
     *   1. nomor rekening di teks sama persis dgn No. Rekening Master Bank (spasi/strip diabaikan);
     *   2. penerima memuat nama perusahaan DAN seluruh kata nama bank ("... Hexa Multi Energi - HR - BCA ..."
     *      -> "BCA hr") -- berlaku walau No. Rekening di Master Bank kosong / salah ketik.
     * Hasil yang ambigu (lebih dari satu rekening sama kuat) = null: saldo tidak ditebak.
     * @param array $banks baris master_banks (id, bank_name, no_rekening)
     */
    public static function matchOwnAccount(string $tujuan, array $banks, string $companyName): ?int
    {
        preg_match_all('/\d(?:[ .\-]?\d)*/', $tujuan, $m);
        $numbers = array_map(fn($n) => preg_replace('/\D/', '', $n), $m[0]);
        $hit = [];
        foreach ($banks as $b) {
            $no = preg_replace('/\D/', '', (string) ($b['no_rekening'] ?? ''));
            if (strlen($no) >= 6 && in_array($no, $numbers, true)) {
                $hit[] = (int) $b['id'];
            }
        }
        if ($hit) {
            return count($hit) === 1 ? $hit[0] : null;
        }

        $words = fn(string $s) => preg_split('/[^a-z0-9]+/', strtolower($s), -1, PREG_SPLIT_NO_EMPTY);
        $company = implode(' ', array_diff($words($companyName), ['pt', 'cv']));
        $text = ' ' . implode(' ', $words($tujuan)) . ' ';
        if ($company === '' || !str_contains($text, " {$company} ")) {
            return null;
        }
        $rest = $words(str_replace(" {$company} ", ' ', $text));
        $best = 0;
        foreach ($banks as $b) {
            $name = $words((string) $b['bank_name']);
            if (!$name || array_diff($name, $rest) || count($name) < $best) {
                continue;
            }
            if (count($name) > $best) {
                $best = count($name);
                $hit = [];
            }
            $hit[] = (int) $b['id'];
        }
        return count($hit) === 1 ? $hit[0] : null;
    }

    public function activeList(): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM master_banks WHERE deleted_at IS NULL AND is_active = 1 ORDER BY bank_name ASC"
        );
    }

    /**
     * Pilihan Bank di form: rekening AKTIF + (saat edit) bank yang sudah tersimpan di transaksi itu
     * walau kini nonaktif, supaya membuka/menyimpan transaksi lama tidak mengganti bank diam-diam.
     */
    public function activeListWith(?int $includeId): array
    {
        if (!$includeId) {
            return $this->activeList();
        }
        return $this->db->fetchAll(
            "SELECT * FROM master_banks
              WHERE (deleted_at IS NULL AND is_active = 1) OR id = :inc
              ORDER BY bank_name ASC",
            ['inc' => $includeId]
        );
    }

    /**
     * Pilihan Bank di FILTER daftar/laporan: rekening aktif + rekening nonaktif/terhapus yang masih
     * punya transaksi (histori tetap bisa difilter). Baris nonaktif diberi 'inactive' = 1.
     */
    public function filterList(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT mb.*, (mb.is_active = 0 OR mb.deleted_at IS NOT NULL) AS inactive
               FROM master_banks mb
              WHERE (mb.deleted_at IS NULL AND mb.is_active = 1)
                 OR EXISTS (SELECT 1 FROM bank_transactions bt WHERE bt.bank_id = mb.id AND bt.deleted_at IS NULL)
              ORDER BY mb.bank_name ASC"
        );
        return $rows;
    }

    public function kodeExists(string $kode, ?int $excludeId = null): bool
    {
        $sql = "SELECT id FROM master_banks WHERE bank_code = :kode AND deleted_at IS NULL";
        $params = ['kode' => $kode];
        if ($excludeId) {
            $sql .= " AND id != :exclude_id";
            $params['exclude_id'] = $excludeId;
        }
        return (bool) $this->db->fetchOne($sql, $params);
    }

    public function countFiltered(array $filters): int
    {
        [$sql, $params] = $this->buildListQuery($filters, true);
        $result = $this->db->fetchOne($sql, $params);
        return (int) ($result['total'] ?? 0);
    }

    public function listPaginated(array $filters, string $sort, string $dir, int $limit, int $offset): array
    {
        [$sql, $params] = $this->buildListQuery($filters);
        $sort = in_array($sort, ['bank_code', 'bank_name', 'jenis', 'created_at'], true) ? $sort : 'bank_name';
        $dir = strtolower($dir) === 'desc' ? 'DESC' : 'ASC';
        $sql .= " ORDER BY {$sort} {$dir} LIMIT {$limit} OFFSET {$offset}";
        return $this->db->fetchAll($sql, $params);
    }

    private function buildListQuery(array $filters, bool $countOnly = false): array
    {
        $select = $countOnly ? 'SELECT COUNT(*) AS total' : 'SELECT *';
        $sql = "{$select} FROM master_banks WHERE deleted_at IS NULL";
        $params = [];
        if (!empty($filters['keyword'])) {
            [$ssSql, $ssParams] = SmartSearch::clause(
                $filters['keyword'],
                ['bank_name'],
                ['bank_code'],
                'mbkw'
            );
            if ($ssSql !== '') {
                $sql .= " AND {$ssSql}";
                $params += $ssParams;
            }
        }
        if (!empty($filters['jenis']) && in_array($filters['jenis'], ['loan', 'hr'], true)) {
            $sql .= " AND jenis = :jenis";
            $params['jenis'] = $filters['jenis'];
        }
        return [$sql, $params];
    }
}
