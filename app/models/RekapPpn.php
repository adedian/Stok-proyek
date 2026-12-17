<?php
require_once ROOT_PATH . '/core/Model.php';

/**
 * RekapPpn -- register PPN Masukan + PPN Keluaran (acuan: sheet "PPN Masukan" & "PPN Keluaran" pada Pengajuan fee.xlsx).
 *
 * RUMUS (persis Excel; nominal dibulatkan per sen tiap baris):
 *   PPN MASUKAN (input: DPP)
 *     DPP Nilai Lain = DPP x 11/12                 (Excel: =H2*11/12)
 *     PPN            = DPP Nilai Lain x 12%        (Excel: =I2*12%)   -> sama dengan DPP x 11%
 *     Jumlah         = DPP + PPN                   (Excel: =H2+J2)
 *   PPN KELUARAN (input: Qty, Harga Satuan yang SUDAH termasuk PPN 11%; Pricelist opsional)
 *     Subtotal       = Harga Satuan x Qty          (Excel: =K2*H2)
 *     DPP            = Qty x (Harga Satuan / 1,11) (Excel: =H2*(K2/1.11))
 *     DPP Nilai Lain = DPP x 11/12                 (Excel: =M2*11/12)
 *     PPN            = DPP Nilai Lain x 12%        (Excel: =N2*12%)
 *     Total          = DPP + PPN                   (Excel: =M2+O2) -> sama dengan Subtotal
 *     Diskon %       = (Pricelist - Harga Satuan) / Pricelist   (Excel: =((I2-K2)/I2)*100%) -- hanya tampilan.
 *   PPN Keluaran dihitung dari Subtotal agar Total selalu = Subtotal tanpa selisih sen: DPP = round(Subtotal / 1,11, 2),
 *   PPN = Subtotal - DPP (selisih dengan Excel < Rp 0,01 per baris).
 *
 * RINGKASAN per masa (blok di bawah sheet "PPN Masukan"):
 *   Pajak Keluaran, Pajak Masukan, PPN Kurang (Lebih) Bayar = Keluaran - Masukan, dikurangi Lebih Bayar masa sebelumnya
 *   (kompensasi) = PPN yang harus disetor. Lebih Bayar masa sebelumnya TERBAWA OTOMATIS (lebih bayar bulan lalu -> kompensasi
 *   bulan ini, berantai; lihat carryFor()) dan bisa ditimpa manual per masa (ppn_periods.carry_manual). Di Excel selisihnya dihitung Masukan - Keluaran sehingga tanda minus berarti
 *   "kurang bayar"; di sistem dibalik supaya angka positif = harus disetor, negatif = lebih bayar.
 *   Pajak Keluaran HANYA menghitung faktur berstatus 'lengkap'; 'draft' (mis. hasil tarik Invoice Keluar yang belum punya
 *   No. Faktur Pajak / NPWP) ditampilkan terpisah sebagai catatan dan belum dihitung.
 *
 * Master: Customer = clients (kolom npwp), Vendor = suppliers, Project = projects. Kolom nama di tabel Rekap PPN tetap
 * disimpan sebagai salinan (dokumen pajak tidak berubah bila master diganti nama); *_id menautkan ke master.
 */
class RekapPpn extends Model
{
    protected string $table = 'ppn_masukan';
    protected bool $softDelete = true;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_LENGKAP = 'lengkap';
    public const STATUS_LABELS = [self::STATUS_DRAFT => 'Draft', self::STATUS_LENGKAP => 'Lengkap'];

    public const MAX_AMOUNT = 999999999999.0;
    public const PPN_DIVISOR = 1.11;

    public const MONTHS = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];

    public static function monthName(int $m): string
    {
        return self::MONTHS[$m] ?? '';
    }

    private static function r2(float $x): float
    {
        return round($x + 0.0, 2);
    }

    // =================== Rumus ===================

    public static function computeMasukan(float $dpp): array
    {
        $dnl = self::r2($dpp * 11 / 12);
        $ppn = self::r2($dpp * 11 / 100);   // = DPP Nilai Lain x 12% (tanpa pembulatan antara)
        return ['dpp' => self::r2($dpp), 'dpp_nilai_lain' => $dnl, 'ppn_amount' => $ppn, 'total_amount' => self::r2($dpp + $ppn)];
    }

    public static function computeKeluaranRow(float $qty, float $unitPrice): array
    {
        $subtotal = self::r2($qty * $unitPrice);
        $dpp = self::r2($subtotal / self::PPN_DIVISOR);
        return [
            'subtotal'       => $subtotal,
            'dpp'            => $dpp,
            'dpp_nilai_lain' => self::r2($dpp * 11 / 12),
            'ppn_amount'     => self::r2($subtotal - $dpp),
            'total_amount'   => $subtotal,
        ];
    }

    /** Diskon % tampilan: (Pricelist - Harga) / Pricelist x 100; null bila pricelist kosong. */
    public static function discountPercent($pricelist, $unitPrice): ?float
    {
        $pl = (float) $pricelist;
        return $pl > 0 ? round(($pl - (float) $unitPrice) / $pl * 100, 2) : null;
    }

    /** Jumlahkan baris keluaran -> total header. */
    public static function sumKeluaran(array $rows): array
    {
        $t = ['total_subtotal' => 0.0, 'total_dpp' => 0.0, 'total_dpp_nilai_lain' => 0.0, 'total_ppn' => 0.0, 'total_amount' => 0.0];
        foreach ($rows as $r) {
            $t['total_subtotal'] += $r['subtotal'];
            $t['total_dpp'] += $r['dpp'];
            $t['total_dpp_nilai_lain'] += $r['dpp_nilai_lain'];
            $t['total_ppn'] += $r['ppn_amount'];
            $t['total_amount'] += $r['total_amount'];
        }
        return array_map(fn($v) => self::r2($v), $t);
    }

    // =================== Periode ===================

    /** Masa terbaru yang punya data (Masukan atau Keluaran); bila belum ada data, bulan berjalan. */
    public function latestPeriod(): array
    {
        $a = $this->db->fetchOne("SELECT tahun, masa FROM ppn_masukan WHERE deleted_at IS NULL ORDER BY tahun DESC, masa DESC LIMIT 1");
        $b = $this->db->fetchOne("SELECT YEAR(entry_date) AS tahun, MONTH(entry_date) AS masa FROM ppn_keluaran WHERE deleted_at IS NULL ORDER BY entry_date DESC LIMIT 1");
        $best = null;
        foreach ([$a, $b] as $p) {
            if ($p && ($best === null || ((int) $p['tahun'] * 100 + (int) $p['masa']) > ((int) $best['tahun'] * 100 + (int) $best['masa']))) {
                $best = $p;
            }
        }
        return $best ? ['tahun' => (int) $best['tahun'], 'masa' => (int) $best['masa']] : ['tahun' => (int) date('Y'), 'masa' => (int) date('n')];
    }

    /**
     * Faktur yang TERAKHIR DIINPUT (Masukan atau Keluaran, termasuk Draft/hasil tarik): tab + masa-nya. Dipakai sebagai tampilan
     * awal halaman utama supaya data yang baru disimpan langsung terlihat -- "masa terbaru menurut tanggal" menyembunyikan data
     * yang diinput untuk masa lebih lama, dan tab Keluaran tidak pernah jadi tampilan awal. Null bila belum ada data sama sekali.
     */
    public function latestEntry(): ?array
    {
        $a = $this->db->fetchOne("SELECT 'masukan' AS tab, tahun, masa, created_at, id FROM ppn_masukan WHERE deleted_at IS NULL ORDER BY created_at DESC, id DESC LIMIT 1");
        $b = $this->db->fetchOne("SELECT 'keluaran' AS tab, YEAR(entry_date) AS tahun, MONTH(entry_date) AS masa, created_at, id FROM ppn_keluaran WHERE deleted_at IS NULL ORDER BY created_at DESC, id DESC LIMIT 1");
        $best = $a;
        if ($b && (!$a || (string) $b['created_at'] >= (string) $a['created_at'])) {
            $best = $b;
        }
        return $best ? ['tab' => $best['tab'], 'tahun' => (int) $best['tahun'], 'masa' => (int) $best['masa']] : null;
    }

    /** Tahun-tahun yang punya data + tahun berjalan, terbaru dulu (untuk dropdown filter). */
    public function years(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT tahun AS y FROM ppn_masukan WHERE deleted_at IS NULL
             UNION SELECT YEAR(entry_date) FROM ppn_keluaran WHERE deleted_at IS NULL"
        );
        $years = array_map(fn($r) => (int) $r['y'], $rows);
        $years[] = (int) date('Y');
        $years = array_values(array_unique($years));
        rsort($years);
        return $years;
    }

    public function getPeriod(int $tahun, int $masa): array
    {
        $r = $this->db->fetchOne("SELECT * FROM ppn_periods WHERE tahun = :t AND masa = :m", ['t' => $tahun, 'm' => $masa]);
        return $r ?: ['tahun' => $tahun, 'masa' => $masa, 'lebih_bayar_sebelumnya' => '0.00', 'notes' => null];
    }

    /** $manual = false -> angka kompensasi diabaikan dan masa ini mengikuti hitungan otomatis dari masa sebelumnya. */
    public function savePeriod(int $tahun, int $masa, float $lebihBayar, bool $manual, ?string $notes, ?int $userId): void
    {
        $this->db->query(
            "INSERT INTO ppn_periods (tahun, masa, lebih_bayar_sebelumnya, carry_manual, notes, updated_by)
             VALUES (:t, :m, :lb, :cm, :n, :u)
             ON DUPLICATE KEY UPDATE lebih_bayar_sebelumnya = VALUES(lebih_bayar_sebelumnya), carry_manual = VALUES(carry_manual),
                                     notes = VALUES(notes), updated_by = VALUES(updated_by)",
            ['t' => $tahun, 'm' => $masa, 'lb' => $manual ? $lebihBayar : 0, 'cm' => $manual ? 1 : 0, 'n' => $notes, 'u' => $userId]
        );
    }

    /**
     * Kompensasi (lebih bayar masa sebelumnya) untuk satu masa, dihitung BERANTAI dari masa paling awal yang punya data:
     *   carry(m) = isian manual masa m bila ada, selain itu max(0, -setor(m-1)),  setor(m) = selisih(m) - carry(m).
     * Jadi lebih bayar November otomatis menjadi kompensasi Desember, dan sisanya terus dibawa ke bulan-bulan berikutnya
     * sampai habis terpakai. Kembali: ['amount' => dipakai, 'auto' => hitungan otomatis, 'manual' => bool].
     */
    public function carryFor(int $tahun, int $masa): array
    {
        $ppn = [];   // 'YYYY-MM' => [masukan, keluaran lengkap]
        foreach ($this->db->fetchAll("SELECT tahun AS y, masa AS m, SUM(ppn_amount) AS v FROM ppn_masukan WHERE deleted_at IS NULL GROUP BY tahun, masa") as $r) {
            $ppn[sprintf('%04d-%02d', $r['y'], $r['m'])][0] = (float) $r['v'];
        }
        foreach ($this->db->fetchAll("SELECT YEAR(entry_date) AS y, MONTH(entry_date) AS m, SUM(total_ppn) AS v FROM ppn_keluaran
                                       WHERE deleted_at IS NULL AND status = 'lengkap' GROUP BY YEAR(entry_date), MONTH(entry_date)") as $r) {
            $ppn[sprintf('%04d-%02d', $r['y'], $r['m'])][1] = (float) $r['v'];
        }
        $periods = [];
        foreach ($this->db->fetchAll("SELECT tahun, masa, lebih_bayar_sebelumnya, carry_manual FROM ppn_periods") as $r) {
            $periods[sprintf('%04d-%02d', $r['tahun'], $r['masa'])] = $r;
        }
        $target = sprintf('%04d-%02d', $tahun, $masa);
        $keys = array_keys($ppn + $periods);
        sort($keys);
        $start = $keys ? min($keys[0], $target) : $target;

        [$y, $m] = array_map('intval', explode('-', $start));
        $auto = 0.0;
        $used = 0.0;
        $manual = false;
        for ($guard = 0; $guard < 1200; $guard++) {
            $key = sprintf('%04d-%02d', $y, $m);
            $p = $periods[$key] ?? null;
            $manual = $p && (int) $p['carry_manual'] === 1;
            $used = $manual ? (float) $p['lebih_bayar_sebelumnya'] : $auto;
            if ($key >= $target) {
                break;
            }
            $selisih = self::r2(($ppn[$key][1] ?? 0.0) - ($ppn[$key][0] ?? 0.0));
            $auto = max(0.0, self::r2($used - $selisih));   // -(selisih - used)
            if (++$m > 12) {
                $m = 1;
                $y++;
            }
        }
        return ['amount' => $used, 'auto' => $auto, 'manual' => $manual];
    }

    /** Ringkasan setoran. $masa = 0 -> seluruh tahun (tanpa kompensasi). */
    public function summary(int $tahun, int $masa): array
    {
        $mWhere = $masa > 0 ? ' AND masa = :m' : '';
        $kWhere = $masa > 0 ? ' AND MONTH(entry_date) = :m' : '';
        $p = ['t' => $tahun] + ($masa > 0 ? ['m' => $masa] : []);
        $mk = $this->db->fetchOne("SELECT COUNT(*) AS n, COALESCE(SUM(dpp),0) AS dpp, COALESCE(SUM(ppn_amount),0) AS ppn, COALESCE(SUM(total_amount),0) AS total
                                     FROM ppn_masukan WHERE deleted_at IS NULL AND tahun = :t{$mWhere}", $p);
        $kl = $this->db->fetchOne("SELECT COUNT(*) AS n, COALESCE(SUM(total_dpp),0) AS dpp, COALESCE(SUM(total_ppn),0) AS ppn, COALESCE(SUM(total_amount),0) AS total
                                     FROM ppn_keluaran WHERE deleted_at IS NULL AND status = 'lengkap' AND YEAR(entry_date) = :t{$kWhere}", $p);
        $dr = $this->db->fetchOne("SELECT COUNT(*) AS n, COALESCE(SUM(total_ppn),0) AS ppn
                                     FROM ppn_keluaran WHERE deleted_at IS NULL AND status = 'draft' AND YEAR(entry_date) = :t{$kWhere}", $p);
        $period = $masa > 0 ? $this->getPeriod($tahun, $masa) : null;
        $ci = $masa > 0 ? $this->carryFor($tahun, $masa) : ['amount' => 0.0, 'auto' => 0.0, 'manual' => false];
        $carry = $ci['amount'];
        $selisih = self::r2((float) $kl['ppn'] - (float) $mk['ppn']);
        return [
            'masukan'  => $mk,
            'keluaran' => $kl,
            'draft'    => $dr,                        // faktur keluaran Draft -- belum dihitung
            'selisih'  => $selisih,                       // Keluaran - Masukan (positif = kurang bayar)
            'carry'    => $carry,
            'carry_auto'   => $ci['auto'],                // hitungan otomatis dari lebih bayar masa sebelumnya
            'carry_manual' => $ci['manual'],              // true = diisi manual (menimpa otomatis)
            'setor'    => self::r2($selisih - $carry),    // yang harus disetor (negatif = lebih bayar)
            'period'   => $period,
        ];
    }

    // =================== Master (dropdown) ===================

    private const MASTERS = [
        'clients'   => ['name' => 'client_name', 'npwp' => 'npwp', 'extra' => "status = 'active'"],
        'suppliers' => ['name' => 'supplier_name', 'npwp' => 'npwp', 'extra' => "status = 'active'"],
        'projects'  => ['name' => 'project_name', 'npwp' => null, 'extra' => "status <> 'closed'"],
    ];

    /** Pilihan dropdown dari master (aktif saja): [['id','name','npwp'], ...]. */
    public function masterOptions(string $table): array
    {
        $m = self::MASTERS[$table];
        $npwp = $m['npwp'] ? "COALESCE({$m['npwp']}, '')" : "''";
        return $this->db->fetchAll("SELECT id, {$m['name']} AS name, {$npwp} AS npwp FROM {$table} WHERE deleted_at IS NULL AND {$m['extra']} ORDER BY {$m['name']}");
    }

    /** Satu baris master (apa pun statusnya, asal belum dihapus) atau null. */
    public function masterRow(string $table, int $id): ?array
    {
        $m = self::MASTERS[$table];
        $npwp = $m['npwp'] ? "COALESCE({$m['npwp']}, '')" : "''";
        $r = $this->db->fetchOne("SELECT id, {$m['name']} AS name, {$npwp} AS npwp FROM {$table} WHERE id = :id AND deleted_at IS NULL", ['id' => $id]);
        return $r ?: null;
    }

    /** Isi NPWP di Master Customer bila masih kosong (dipakai opsi "Simpan NPWP ke master"). */
    public function fillClientNpwp(int $clientId, string $npwp): bool
    {
        return $this->db->update('clients', ['npwp' => $npwp], "id = :pk AND (npwp IS NULL OR npwp = '') AND deleted_at IS NULL", ['pk' => $clientId]) > 0;
    }

    // =================== Tarik dari Invoice Keluar ===================

    private function pullFilter(int $tahun, int $masa, array &$params): string
    {
        $w = "si.deleted_at IS NULL AND si.document_kind = 'invoice' AND si.status = 'final' AND si.ppn_amount > 0 AND YEAR(si.invoice_date) = :t";
        $params['t'] = $tahun;
        if ($masa > 0) {
            $w .= ' AND MONTH(si.invoice_date) = :m';
            $params['m'] = $masa;
        }
        return $w;
    }

    /** Invoice Keluar (final, ber-PPN) pada periode yang BELUM ditarik ke PPN Keluaran. */
    public function pullableInvoices(int $tahun, int $masa): array
    {
        $params = [];
        $w = $this->pullFilter($tahun, $masa, $params);
        return $this->db->fetchAll(
            "SELECT si.id, si.invoice_number, si.invoice_date, si.tax_invoice_number, si.dpp_amount, si.ppn_amount, si.total_amount,
                    c.client_name, COALESCE(c.npwp, '') AS client_npwp
               FROM sales_invoices si JOIN clients c ON c.id = si.client_id
              WHERE {$w}
                AND NOT EXISTS (SELECT 1 FROM ppn_keluaran k WHERE k.sales_invoice_id = si.id AND k.deleted_at IS NULL)
              ORDER BY si.invoice_date, si.id",
            $params
        );
    }

    /** Periode (tahun, masa) Invoice Keluar final ber-PPN terbaru yang BELUM ditarik; null bila tidak ada. */
    public function latestPullablePeriod(): ?array
    {
        $r = $this->db->fetchOne(
            "SELECT YEAR(si.invoice_date) AS tahun, MONTH(si.invoice_date) AS masa FROM sales_invoices si
              WHERE si.deleted_at IS NULL AND si.document_kind = 'invoice' AND si.status = 'final' AND si.ppn_amount > 0
                AND NOT EXISTS (SELECT 1 FROM ppn_keluaran k WHERE k.sales_invoice_id = si.id AND k.deleted_at IS NULL)
              ORDER BY si.invoice_date DESC LIMIT 1"
        );
        return $r ? ['tahun' => (int) $r['tahun'], 'masa' => (int) $r['masa']] : null;
    }

    /** Jumlah invoice pada periode yang sudah pernah ditarik (info di halaman tarik). */
    public function pulledCount(int $tahun, int $masa): int
    {
        $params = [];
        $w = $this->pullFilter($tahun, $masa, $params);
        return (int) $this->db->fetchOne(
            "SELECT COUNT(*) AS n FROM sales_invoices si
              WHERE {$w} AND EXISTS (SELECT 1 FROM ppn_keluaran k WHERE k.sales_invoice_id = si.id AND k.deleted_at IS NULL)",
            $params
        )['n'];
    }

    /**
     * Bangun header + baris PPN Keluaran dari satu Invoice Keluar, atau null bila tidak layak ditarik / sudah ditarik.
     * Tiap barang invoice menjadi satu baris; nilai ditagih (DPP + PPN invoice, sudah memperhitungkan DP/termin) dibagi
     * ke barang menurut porsi subtotalnya, lalu menjadi "harga satuan termasuk PPN". Status = lengkap bila No. Faktur Pajak
     * (dari invoice) dan NPWP (dari Master Customer) sama-sama ada; selain itu draft. Faktur ganda dikosongkan (draft).
     */
    public function buildFromInvoice(int $invoiceId, int $userId): ?array
    {
        $inv = $this->db->fetchOne(
            "SELECT si.*, c.client_name, COALESCE(c.npwp, '') AS client_npwp
               FROM sales_invoices si JOIN clients c ON c.id = si.client_id
              WHERE si.id = :id AND si.deleted_at IS NULL AND si.document_kind = 'invoice' AND si.status = 'final' AND si.ppn_amount > 0",
            ['id' => $invoiceId]
        );
        if (!$inv || $this->db->fetchOne("SELECT id FROM ppn_keluaran WHERE sales_invoice_id = :id AND deleted_at IS NULL LIMIT 1", ['id' => $invoiceId])) {
            return null;
        }
        $billed = (float) $inv['dpp_amount'] + (float) $inv['ppn_amount'];
        $sub = (float) $inv['subtotal'];
        $src = $this->db->fetchAll("SELECT description, qty, subtotal FROM sales_invoice_items WHERE sales_invoice_id = :id ORDER BY id", ['id' => $invoiceId]);

        $items = [];
        if ($src && $sub > 0) {
            foreach ($src as $it) {
                $qty = (float) $it['qty'] > 0 ? (float) $it['qty'] : 1.0;
                $price = self::r2(((float) $it['subtotal'] / $sub * $billed) / $qty);
                $items[] = ['item_name' => mb_substr((string) $it['description'], 0, 255), 'qty' => $qty, 'pricelist' => null, 'unit_price' => $price]
                    + self::computeKeluaranRow($qty, $price);
            }
        } else {
            $items[] = ['item_name' => 'Invoice ' . $inv['invoice_number'], 'qty' => 1.0, 'pricelist' => null, 'unit_price' => self::r2($billed)]
                + self::computeKeluaranRow(1.0, self::r2($billed));
        }

        $faktur = trim((string) ($inv['tax_invoice_number'] ?? ''));
        if ($faktur !== '' && (!preg_match('/^[0-9.\-\s]{1,40}$/', $faktur) || $this->keluaranDuplicate($faktur))) {
            $faktur = '';
        }
        $npwp = trim((string) $inv['client_npwp']);
        $header = [
            'entry_date'       => $inv['invoice_date'],
            'invoice_number'   => $inv['invoice_number'],
            'faktur_number'    => $faktur !== '' ? $faktur : null,
            'customer_name'    => $inv['client_name'],
            'client_id'        => (int) $inv['client_id'],
            'npwp'             => $npwp !== '' ? $npwp : null,
            'notes'            => null,
            'status'           => ($faktur !== '' && $npwp !== '') ? self::STATUS_LENGKAP : self::STATUS_DRAFT,
            'sales_invoice_id' => $invoiceId,
            'created_by'       => $userId,
        ] + self::sumKeluaran($items);
        return [$header, $items];
    }

    // =================== PPN Masukan ===================

    private function masukanWhere(array $f, array &$params): string
    {
        $w = 'deleted_at IS NULL';
        if ($f['tahun'] > 0) {
            $w .= ' AND tahun = :tahun';
            $params['tahun'] = $f['tahun'];
        }
        if ($f['masa'] > 0) {
            $w .= ' AND masa = :masa';
            $params['masa'] = $f['masa'];
        }
        if ($f['q'] !== '') {
            $w .= ' AND (faktur_number LIKE :q1 OR vendor_name LIKE :q2 OR npwp LIKE :q3 OR project_name LIKE :q4 OR notes LIKE :q5)';
            foreach (range(1, 5) as $i) {
                $params["q{$i}"] = '%' . $f['q'] . '%';
            }
        }
        return $w;
    }

    public function masukanList(array $f): array
    {
        $params = [];
        $w = $this->masukanWhere($f, $params);
        return $this->db->fetchAll("SELECT * FROM ppn_masukan WHERE {$w} ORDER BY faktur_date, id", $params);
    }

    public function findMasukan(int $id)
    {
        return $this->find($id);
    }

    /** Faktur dengan nomor sama (aktif) -- peringatan duplikat; $exceptId mengabaikan baris yang sedang diedit. */
    public function masukanDuplicate(string $faktur, int $exceptId = 0): bool
    {
        return (bool) $this->db->fetchOne(
            "SELECT id FROM ppn_masukan WHERE deleted_at IS NULL AND faktur_number = :f AND id <> :id LIMIT 1",
            ['f' => $faktur, 'id' => $exceptId]
        );
    }

    public function vendorNames(): array
    {
        return array_column($this->db->fetchAll("SELECT DISTINCT vendor_name FROM ppn_masukan WHERE deleted_at IS NULL ORDER BY vendor_name"), 'vendor_name');
    }

    /** NPWP terakhir dipakai per nama vendor/customer (untuk isi otomatis di form). */
    public function npwpByVendor(): array
    {
        $out = [];
        foreach ($this->db->fetchAll("SELECT vendor_name, npwp FROM ppn_masukan WHERE deleted_at IS NULL AND npwp IS NOT NULL AND npwp <> '' ORDER BY id") as $r) {
            $out[$r['vendor_name']] = $r['npwp'];
        }
        return $out;
    }

    public function projectNames(): array
    {
        return array_column($this->db->fetchAll("SELECT DISTINCT project_name FROM ppn_masukan WHERE deleted_at IS NULL AND project_name IS NOT NULL AND project_name <> '' ORDER BY project_name"), 'project_name');
    }

    // =================== PPN Keluaran ===================

    private function keluaranWhere(array $f, array &$params): string
    {
        $w = 'k.deleted_at IS NULL';
        if ($f['tahun'] > 0) {
            $w .= ' AND YEAR(k.entry_date) = :tahun';
            $params['tahun'] = $f['tahun'];
        }
        if ($f['masa'] > 0) {
            $w .= ' AND MONTH(k.entry_date) = :masa';
            $params['masa'] = $f['masa'];
        }
        if (($f['status'] ?? '') !== '' && isset(self::STATUS_LABELS[$f['status']])) {
            $w .= ' AND k.status = :status';
            $params['status'] = $f['status'];
        }
        if ($f['q'] !== '') {
            $w .= ' AND (k.invoice_number LIKE :q1 OR k.faktur_number LIKE :q2 OR k.customer_name LIKE :q3 OR k.npwp LIKE :q4 OR k.notes LIKE :q5
                         OR EXISTS (SELECT 1 FROM ppn_keluaran_items i WHERE i.ppn_keluaran_id = k.id AND i.item_name LIKE :q6))';
            foreach (range(1, 6) as $i) {
                $params["q{$i}"] = '%' . $f['q'] . '%';
            }
        }
        return $w;
    }

    /** Header keluaran + item-nya (tiap header punya kunci 'items'). */
    public function keluaranList(array $f): array
    {
        $params = [];
        $w = $this->keluaranWhere($f, $params);
        $rows = $this->db->fetchAll("SELECT k.* FROM ppn_keluaran k WHERE {$w} ORDER BY k.entry_date, k.id", $params);
        if (!$rows) {
            return [];
        }
        $byId = [];
        foreach ($rows as $i => $r) {
            $rows[$i]['items'] = [];
            $byId[(int) $r['id']] = $i;
        }
        $ids = implode(',', array_map('intval', array_keys($byId)));
        foreach ($this->db->fetchAll("SELECT * FROM ppn_keluaran_items WHERE ppn_keluaran_id IN ({$ids}) ORDER BY id") as $it) {
            $rows[$byId[(int) $it['ppn_keluaran_id']]]['items'][] = $it;
        }
        return $rows;
    }

    public function findKeluaran(int $id)
    {
        return $this->db->fetchOne("SELECT * FROM ppn_keluaran WHERE id = :id AND deleted_at IS NULL", ['id' => $id]);
    }

    public function keluaranItems(int $id): array
    {
        return $this->db->fetchAll("SELECT * FROM ppn_keluaran_items WHERE ppn_keluaran_id = :id ORDER BY id", ['id' => $id]);
    }

    public function keluaranDuplicate(string $faktur, int $exceptId = 0): bool
    {
        return $faktur !== '' && (bool) $this->db->fetchOne(
            "SELECT id FROM ppn_keluaran WHERE deleted_at IS NULL AND faktur_number = :f AND id <> :id LIMIT 1",
            ['f' => $faktur, 'id' => $exceptId]
        );
    }

    public function customerNames(): array
    {
        return array_column($this->db->fetchAll("SELECT DISTINCT customer_name FROM ppn_keluaran WHERE deleted_at IS NULL ORDER BY customer_name"), 'customer_name');
    }

    public function npwpByCustomer(): array
    {
        $out = [];
        foreach ($this->db->fetchAll("SELECT customer_name, npwp FROM ppn_keluaran WHERE deleted_at IS NULL AND npwp IS NOT NULL AND npwp <> '' ORDER BY id") as $r) {
            $out[$r['customer_name']] = $r['npwp'];
        }
        return $out;
    }

    public function createKeluaran(array $header, array $items): int
    {
        $id = $this->db->insert('ppn_keluaran', $header);
        $this->replaceKeluaranItems($id, $items);
        return $id;
    }

    public function updateKeluaran(int $id, array $header, array $items): void
    {
        $this->db->update('ppn_keluaran', $header, 'id = :pk', ['pk' => $id]);
        $this->replaceKeluaranItems($id, $items);
    }

    private function replaceKeluaranItems(int $id, array $items): void
    {
        $this->db->query("DELETE FROM ppn_keluaran_items WHERE ppn_keluaran_id = :id", ['id' => $id]);
        foreach ($items as $it) {
            $this->db->insert('ppn_keluaran_items', [
                'ppn_keluaran_id' => $id,
                'item_name'       => $it['item_name'],
                'qty'             => $it['qty'],
                'pricelist'       => $it['pricelist'],
                'unit_price'      => $it['unit_price'],
                'subtotal'        => $it['subtotal'],
                'dpp'             => $it['dpp'],
                'dpp_nilai_lain'  => $it['dpp_nilai_lain'],
                'ppn_amount'      => $it['ppn_amount'],
                'total_amount'    => $it['total_amount'],
            ]);
        }
    }

    public function softDeleteKeluaran(int $id, ?int $userId): int
    {
        return $this->db->update('ppn_keluaran', ['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => $userId], 'id = :pk AND deleted_at IS NULL', ['pk' => $id]);
    }

    public function softDeleteMasukan(int $id, ?int $userId): int
    {
        return $this->db->update('ppn_masukan', ['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => $userId], 'id = :pk AND deleted_at IS NULL', ['pk' => $id]);
    }
}
