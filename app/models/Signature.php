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
     * Penandatangan TETAP untuk Invoice Keluar: semua invoice ditandatangani Purwati
     * (akun username 'purwati'), tidak lagi dipilih per invoice. Yang dicetak NAMA + jabatan
     * "Finance" (tanpa gambar TTD); ruang TTD dibiarkan kosong untuk tanda tangan basah.
     * Mengembalikan null bila akun tidak ditemukan (cetak jatuh ke pilihan lama).
     */
    public function invoiceSigner(): ?array
    {
        static $cache = false;
        if ($cache !== false) {
            return $cache;
        }
        $user = $this->db->fetchOne(
            "SELECT id, full_name FROM users WHERE username = 'purwati' AND deleted_at IS NULL LIMIT 1"
        );
        if (!$user) {
            return $cache = null;
        }
        return $cache = [
            'signature_name'     => $user['full_name'],
            'signature_position' => 'Finance',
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
