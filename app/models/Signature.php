<?php
require_once ROOT_PATH . '/core/Model.php';

class Signature extends Model
{
    protected string $table = 'signatures';
    protected bool $softDelete = true;

    public array $statusLabels = [
        'active'   => 'Aktif',
        'inactive' => 'Nonaktif',
    ];

    /**
     * Tanda tangan aktif untuk dipakai di dokumen cetak (PO, Penerimaan Barang).
     * Urut berdasarkan dibuat paling awal supaya urutan tampil di dokumen konsisten.
     */
    public function activeList(): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM signatures WHERE status = 'active' AND deleted_at IS NULL ORDER BY created_at ASC"
        );
    }

    /**
     * Cari satu tanda tangan aktif berdasarkan nama persis (dipakai untuk mencocokkan
     * nama Pembuat PO / Penerima Barang dengan Master Tanda Tangan, kalau ada).
     */
    public function findActiveByName(string $name)
    {
        return $this->db->fetchOne(
            "SELECT * FROM signatures WHERE status = 'active' AND deleted_at IS NULL AND name = :name LIMIT 1",
            ['name' => $name]
        );
    }

    /**
     * Tanda tangan MILIK sebuah akun (Revisi Kas/Bank -- kolom user_id, diatur
     * user sendiri lewat Profile > Tanda Tangan Saya). Dipakai PO untuk
     * auto-resolve signature_id dari user yang login (created_by), TIDAK
     * pernah dari input manual. Tidak difilter status='active' -- signature
     * milik sendiri tetap dipakai walau untuk suatu alasan dinonaktifkan.
     */
    public function findByUserId(int $userId)
    {
        return $this->db->fetchOne(
            "SELECT * FROM signatures WHERE user_id = :uid AND deleted_at IS NULL LIMIT 1",
            ['uid' => $userId]
        );
    }

    /**
     * Pilihan penandatangan Invoice Keluar: kunci => [username akun, jabatan yang dicetak].
     * Hanya dua orang ini yang boleh dipilih di form (dropdown). Yang dicetak NAMA + jabatan
     * (tanpa gambar TTD); ruang TTD dibiarkan kosong untuk tanda tangan basah.
     */
    public const INVOICE_SIGNERS = [
        'purwati' => ['username' => 'purwati', 'position' => 'Finance'],
        // 'name' = nama lengkap di cetak (sesuai Master Tanda Tangan); tanpa 'name' dipakai full_name akun.
        'ronny'   => ['username' => 'ronny',   'position' => 'Direktur', 'name' => 'Ronny Anthonius'],
    ];

    /** Penandatangan bawaan (dan untuk invoice lama yang kolom signer-nya NULL). */
    public const DEFAULT_INVOICE_SIGNER = 'purwati';

    /** Kunci penandatangan yang valid; selain itu jatuh ke bawaan (Purwati). */
    public static function normalizeInvoiceSigner($key): string
    {
        return (is_string($key) && isset(self::INVOICE_SIGNERS[$key])) ? $key : self::DEFAULT_INVOICE_SIGNER;
    }

    /** Opsi dropdown form: kunci => "Nama - Jabatan" (nama dari akun, fallback ke kunci). */
    public function invoiceSignerOptions(): array
    {
        $out = [];
        foreach (array_keys(self::INVOICE_SIGNERS) as $key) {
            $s = $this->invoiceSigner($key);
            $out[$key] = $s ? ($s['signature_name'] . ' - ' . $s['signature_position'])
                            : (ucfirst($key) . ' - ' . self::INVOICE_SIGNERS[$key]['position']);
        }
        return $out;
    }

    /**
     * Data penandatangan untuk cetak/detail Invoice Keluar. $key null/tak dikenal = Purwati.
     * Mengembalikan null bila akun tidak ditemukan (cetak jatuh ke pilihan lama).
     */
    public function invoiceSigner($key = null): ?array
    {
        static $cache = [];
        $key = self::normalizeInvoiceSigner($key);
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        $cfg = self::INVOICE_SIGNERS[$key];
        $user = $this->db->fetchOne(
            "SELECT id, full_name FROM users WHERE username = :u AND deleted_at IS NULL LIMIT 1",
            ['u' => $cfg['username']]
        );
        if (!$user) {
            return $cache[$key] = null;
        }
        return $cache[$key] = [
            'signature_name'     => $cfg['name'] ?? $user['full_name'],
            'signature_position' => $cfg['position'],
            'signature_image'    => '',
        ];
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
        $sort = in_array($sort, ['name', 'position', 'created_at'], true) ? $sort : 'name';
        $dir = strtolower($dir) === 'desc' ? 'DESC' : 'ASC';
        $sql .= " ORDER BY {$sort} {$dir} LIMIT {$limit} OFFSET {$offset}";
        return $this->db->fetchAll($sql, $params);
    }

    private function buildListQuery(array $filters, bool $countOnly = false): array
    {
        $select = $countOnly ? 'SELECT COUNT(*) AS total' : 'SELECT *';
        $sql = "{$select} FROM signatures WHERE deleted_at IS NULL";
        $params = [];
        if (!empty($filters['keyword'])) {
            [$ssSql, $ssParams] = SmartSearch::clause($filters['keyword'], ['name', 'position'], [], 'sigkw');
            if ($ssSql !== '') {
                $sql .= " AND {$ssSql}";
                $params += $ssParams;
            }
        }
        return [$sql, $params];
    }
}
