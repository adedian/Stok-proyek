<?php

/**
 * Format angka ke Rupiah. Format nominal baru: koma = pemisah ribuan,
 * titik = pemisah desimal, selalu 2 digit desimal (mis. "Rp 15,000.73").
 * SATU-SATUNYA formatter nominal di seluruh sistem -- jangan buat formatter
 * baru per modul, semua tempat yang menampilkan uang pakai fungsi ini.
 */
function formatRupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 2, '.', ',');
}

/**
 * Mata uang yang boleh dipilih di Purchase Order (kode ISO 3 huruf) -- SATU sumber
 * (belum ada Master Mata Uang). Mata uang hanyalah LABEL: tidak ada kurs/konversi.
 * Urutan = urutan dropdown; yang pertama = default.
 */
function poCurrencies(): array
{
    return ['IDR', 'USD', 'EUR', 'SGD', 'JPY', 'MYR'];
}

/** true kalau $code kode mata uang yang sah (case-insensitive, tanpa trim ajaib). */
function isValidCurrency($code): bool
{
    return is_string($code) && in_array(strtoupper($code), poCurrencies(), true);
}

/**
 * Normalisasi kode mata uang: kosong/null -> 'IDR' (default). Nilai TIDAK dikenal
 * juga jatuh ke 'IDR' di sini (dipakai untuk TAMPILAN data lama); validasi input
 * form yang menolak nilai asing ada di PurchaseOrderController::validatePoInput().
 */
function normalizeCurrency($code): string
{
    $code = strtoupper(trim((string) $code));
    return isValidCurrency($code) ? $code : poCurrencies()[0];
}

/**
 * Prefix TAMPILAN nominal untuk sebuah mata uang: IDR -> "Rp" (konvensi Rupiah),
 * mata uang lain -> kodenya ("USD", "EUR", ...). Nilai yang DISIMPAN tetap kode ISO
 * ('IDR'); ini hanya label tampilan. Versi JS: currencyPrefix() di purchase_order/form.php.
 */
function currencyPrefix($currency = 'IDR'): string
{
    $code = normalizeCurrency($currency);
    return $code === 'IDR' ? 'Rp' : $code;
}

/**
 * Format nominal dengan prefix mata uang, mis. "Rp 1,500,000.00" / "USD 1,500,000.00".
 * Formatter angka SAMA PERSIS dengan formatRupiah() (koma ribuan, titik desimal,
 * 2 digit) -- hanya prefix yang berganti; nilai TIDAK dikonversi.
 */
function formatMoney($angka, $currency = 'IDR'): string
{
    return currencyPrefix($currency) . ' ' . number_format((float) $angka, 2, '.', ',');
}

/**
 * Format persentase tanpa nol desimal berlebihan: 50.00 -> "50", 11.50 -> "11.5".
 * Dipakai untuk label "Tagihan (DP 50%)"/"PPN (11%)" di Invoice Keluar supaya
 * tidak menampilkan "50.00%" -- selalu dibangun dari ANGKA (dp_percentage/
 * ppn_percent), bukan dari nama bebas master, supaya label selalu konsisten.
 */
function formatPercent($value): string
{
    return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
}

/**
 * Format tanggal Indonesia: 2026-08-13 -> 13 Agustus 2026
 */
function formatTanggal(?string $date): string
{
    if (empty($date)) {
        return '-';
    }
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    $ts = strtotime($date);
    return date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

/**
 * Rentang tanggal: "10 Desember 2026 s/d 12 Desember 2026". Tanpa tanggal akhir (atau sama
 * dengan awal) -> satu tanggal saja.
 */
function formatTanggalRentang(?string $start, ?string $end = null): string
{
    if (empty($end) || $end === $start) {
        return formatTanggal($start);
    }
    return formatTanggal($start) . ' s/d ' . formatTanggal($end);
}

/**
 * Format tanggal Indonesia lengkap dengan nama hari: "Selasa, 18 Agustus 2026".
 * Dipakai untuk badge tanggal di dashboard.
 */
function formatTanggalLengkap(?string $date = null): string
{
    $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $ts = $date ? strtotime($date) : time();
    return $hari[(int) date('w', $ts)] . ', ' . formatTanggal(date('Y-m-d', $ts));
}

/**
 * Notes kecil "Tanggal & Jam: dd-mm-YYYY HH:MM WIB" untuk pojok kanan bawah
 * setiap hasil print/export (Revisi 7 #14) -- pakai date() biasa karena
 * date_default_timezone_set('Asia/Jakarta') sudah di-set global di config.php,
 * jadi server time = WIB, tidak perlu konversi timezone manual.
 */
function printedAtLabel(): string
{
    return date('d-m-Y H:i') . ' WIB';
}

/**
 * Notes kecil "Dicetak oleh: [nama user login]" -- SELALU dari akun yang sedang
 * login (currentUserName()), jangan pernah hardcode.
 */
function printedByLabel(): string
{
    return currentUserName();
}

/**
 * Waktu relatif ("5 menit lalu", "2 jam lalu") untuk feed aktivitas terbaru.
 * Jatuh balik ke tanggal lengkap kalau sudah lebih dari 7 hari.
 */
function waktuLalu(string $datetime): string
{
    $diff = time() - strtotime($datetime);
    if ($diff < 60) {
        return 'Baru saja';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' menit lalu';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' jam lalu';
    }
    if ($diff < 7 * 86400) {
        return floor($diff / 86400) . ' hari lalu';
    }
    return formatTanggal(substr($datetime, 0, 10));
}

/**
 * "Sidik jari" isi halaman untuk fitur realtime: dua render halaman yang datanya sama harus
 * menghasilkan sidik jari yang sama. Bagian yang SELALU berubah dibuang dulu -- <script> inline
 * dan teks waktu relatif ("5 menit lalu") -- supaya tidak memicu muat-ulang palsu.
 */
function pageSignature(string $html): string
{
    $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html) ?? $html;
    $html = preg_replace('/\d+\s+(menit|jam|hari)\s+lalu/iu', 'X lalu', $html) ?? $html;
    $html = preg_replace('/Baru saja/u', 'X lalu', $html) ?? $html;
    $html = preg_replace('/\s+/', ' ', $html) ?? $html;
    return md5($html);
}

/**
 * Escape output HTML (cegah XSS) -- selalu bungkus data dinamis dengan ini di view
 */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * URL asset lokal (public/assets/...) + query string versi berdasarkan filemtime().
 * Server tidak mengirim header Cache-Control untuk file statis, jadi browser bisa
 * saja terus memakai CSS/JS/gambar versi lama (heuristic caching) walau filenya
 * sudah diubah di server -- pernah menyebabkan tampilan rusak (CSS baru belum
 * dipakai) dan bug lama seolah muncul lagi (JS lama masih jalan). Query string
 * ?v=<mtime> otomatis berubah tiap file di-edit, jadi browser wajib ambil versi
 * baru tanpa perlu hard refresh manual. Dipakai untuk SEMUA <link>/<script>/<img>
 * yang menunjuk ke public/assets/ (bukan CDN eksternal, itu sudah versioned lewat URL-nya).
 */
function assetUrl(string $relativePath): string
{
    $fullPath = ROOT_PATH . '/public' . $relativePath;
    $version = file_exists($fullPath) ? filemtime($fullPath) : time();
    return BASE_URL . $relativePath . '?v=' . $version;
}

/**
 * URL bundel CSS aplikasi (public/assets/css/app.php) -- menggabung 15 file
 * CSS jadi 1 request. ?v = mtime terbesar dari semua file CSS, jadi cache
 * batal otomatis begitu salah satu CSS diubah.
 */
function cssAppBundleUrl(): string
{
    static $url = null;
    if ($url !== null) {
        return $url;
    }
    $dir = ROOT_PATH . '/public/assets/css';
    $latest = 0;
    foreach (glob($dir . '/*.css') ?: [] as $f) {
        $m = filemtime($f);
        if ($m !== false && $m > $latest) {
            $latest = $m;
        }
    }
    return $url = BASE_URL . '/assets/css/app.php?v=' . ($latest ?: time());
}

/**
 * URL untuk menampilkan file upload. Folder SENSITIF (bukti pembayaran, invoice
 * supplier, bukti pembelian offline) dialihkan lewat FileController yang
 * mengecek login + role; folder lain (foto barang, logo, tanda tangan, foto
 * profil, surat jalan) tetap dilayani langsung oleh web server seperti sebelumnya.
 *
 * $relPath = nilai yang tersimpan di DB, mis. 'uploads/payments/ab12...jpg'.
 * Aman dipakai untuk semua path upload -- yang tidak diproteksi menghasilkan
 * URL yang identik dengan cara lama (BASE_URL . '/' . path).
 */
function fileUrl(?string $relPath): string
{
    $relPath = ltrim((string) $relPath, '/');
    if ($relPath === '') {
        return '';
    }

    static $gated = ['payments', 'bukti_pembelian', 'invoice_penerimaan', 'invoice', 'request_budget', 'bukti_kas', 'reimbursement'];
    if (preg_match('#^uploads/([a-z0-9_]+)/#', $relPath, $m) && in_array($m[1], $gated, true)) {
        return route('file', 'show', ['path' => $relPath]);
    }
    return BASE_URL . '/' . $relPath;
}

/**
 * Susun URL bersih ke sebuah module/action.
 *   route('dashboard')                          -> {BASE_URL}/dashboard
 *   route('purchase_order')                     -> {BASE_URL}/purchase_order
 *   route('purchase_order', 'create')           -> {BASE_URL}/purchase_order/create
 *   route('purchase_order', 'edit', ['id'=>5])  -> {BASE_URL}/purchase_order/edit/5
 *   route('settings', 'index', ['tab'=>'bank']) -> {BASE_URL}/settings?tab=bank
 *   route('report', 'exportPdf', ['type'=>'po'])
 *                                               -> {BASE_URL}/report/exportPdf?type=po
 *
 * `id` numerik jadi segmen path; param lain jadi query string. Router tetap
 * menerima format lama (index.php?module=..&action=..) sebagai fallback.
 */
function route(string $module, string $action = 'index', array $params = []): string
{
    $path = '/' . rawurlencode($module);

    $idSegment = '';
    if (isset($params['id']) && ctype_digit((string) $params['id'])) {
        $idSegment = '/' . $params['id'];
        unset($params['id']);
    }

    if ($action !== 'index' || $idSegment !== '') {
        $path .= '/' . rawurlencode($action);
    }
    $path .= $idSegment;

    $query = $params ? '?' . http_build_query($params) : '';

    return BASE_URL . $path . $query;
}

/**
 * Kirim header keamanan HTTP ke SETIAP response. Dipanggil sekali di
 * public/index.php sebelum routing. CSP sengaja mengizinkan 'unsafe-inline'
 * dan cdn.jsdelivr.net karena aplikasi memakai <script>/style inline serta
 * Bootstrap/SweetAlert2/Chart.js dari CDN itu -- selebihnya dikunci.
 */
function sendSecurityHeaders(): void
{
    if (headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=()');
    header_remove('X-Powered-By');

    $csp = "default-src 'self'; "
        . "base-uri 'self'; "
        . "object-src 'none'; "
        . "frame-ancestors 'self'; "
        . "form-action 'self'; "
        . "img-src 'self' data: blob:; "
        . "media-src 'self'; "
        . "font-src 'self' data: https://cdn.jsdelivr.net; "
        . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
        . "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
        . "connect-src 'self'";
    header('Content-Security-Policy: ' . $csp);

    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

/**
 * Generate & simpan CSRF token ke session
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Cetak hidden input CSRF -- dipakai di dalam <form>
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . csrfToken() . '">';
}

/**
 * Validasi CSRF token dari request POST. Panggil di awal setiap action store/update/delete.
 */
function verifyCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (empty($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        // 403: kode standar untuk request yang ditolak validasi keamanan.
        // (419 non-standar dan disulap jadi "500" oleh sebagian SAPI/Apache.)
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        die('Sesi form tidak valid atau kadaluarsa. Silakan muat ulang halaman lalu coba lagi.');
    }
}

/**
 * Simpan flash message ke session untuk ditampilkan sekali di halaman berikutnya
 */
function setFlash(string $type, string $message, ?string $title = null): void
{
    // $title (opsional): judul toast, pesan tampil sebagai teks di bawahnya (mis. penolakan Back Date).
    $_SESSION['flash'] = ['type' => $type, 'message' => $message] + ($title !== null ? ['title' => $title] : []);
}

function getFlash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Hitung info pagination server-side (halaman valid, offset, dst) -- dipakai
 * seragam di semua list Master Data. $page di-clamp ke rentang yang valid.
 */
function paginationInfo(int $totalRows, int $page, int $perPage = 15): array
{
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $page = max(1, min($page, $totalPages));
    return [
        'currentPage' => $page,
        'totalPages'  => $totalPages,
        'totalRows'   => $totalRows,
        'perPage'     => $perPage,
        'offset'      => ($page - 1) * $perPage,
    ];
}

/**
 * Panah kecil penanda kolom yang sedang di-sort, dipakai di header tabel
 * Master Data yang bisa di-sort. Kembalikan string kosong kalau bukan kolom aktif.
 */
function sortIndicator(string $column, string $activeSort, string $activeDir): string
{
    if ($column !== $activeSort) {
        return '';
    }
    return $activeDir === 'asc' ? ' ▲' : ' ▼';
}

/**
 * Parse keyword pencarian kode master (SUP-0001, ITM-00001, dst) supaya toleran
 * terhadap spasi/strip/huruf besar-kecil/padding angka. Contoh: "sup 01", "SUP01",
 * "SUP-01", "sup-0001" semua harus bisa menemukan "SUP-0001".
 * Return null kalau keyword tidak berbentuk [huruf][angka] (berarti bukan pencarian
 * kode -- pencarian nama biasa tetap jalan lewat LIKE terpisah).
 */
function parseCodeSearchTerm(string $keyword): ?array
{
    $trimmed = trim($keyword);
    if (!preg_match('/^([A-Za-z]+)[\s\-]*0*(\d+)$/', $trimmed, $m)) {
        return null;
    }
    return ['prefix' => strtoupper($m[1]), 'number' => (int) $m[2]];
}

/**
 * Bangun fragment SQL + parameter untuk pencarian kode fleksibel di atas, dipakai
 * seragam oleh semua model master data (Item/Supplier/Project/Client). $column
 * harus nama kolom kode yang sudah aman (bukan input user), format "PREFIX-00001".
 */
function codeSearchClause(string $column, string $keyword, string $paramPrefix): array
{
    $parsed = parseCodeSearchTerm($keyword);
    if ($parsed === null) {
        return ['', []];
    }
    $sql = " OR ({$column} LIKE :{$paramPrefix}_prefix AND "
        . "CAST(SUBSTRING_INDEX({$column}, '-', -1) AS UNSIGNED) = :{$paramPrefix}_number)";
    return [$sql, [
        "{$paramPrefix}_prefix" => $parsed['prefix'] . '-%',
        "{$paramPrefix}_number" => $parsed['number'],
    ]];
}

// Batas wajar input angka transaksi (di bawah kapasitas kolom DECIMAL(15,2)/(18,2) -- MariaDB
// non-strict di produksi akan memotong diam-diam nilai yang kebesaran, jadi ditolak di aplikasi).
const INPUT_MAX_QTY        = 1000000000;       // 1 miliar satuan
const INPUT_MAX_PRICE      = 1000000000000;    // Rp 1 triliun per satuan
const INPUT_MAX_LINE_TOTAL = 10000000000000;   // Rp 10 triliun per baris
const INPUT_MAX_TEMPO_DAYS = 3650;             // 10 tahun

/**
 * Tanggal "Y-m-d" yang benar-benar ada di kalender. Menolak 'abc', '', '0000-00-00',
 * '2026-02-30', nilai non-string (array), dan tahun di luar 1900-2100. Produksi berjalan
 * dengan sql_mode non-strict, jadi tanpa cek ini tanggal ngawur tersimpan sebagai 0000-00-00.
 */
function isValidDateString($value): bool
{
    if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
        return false;
    }
    $y = (int) $m[1];
    return $y >= 1900 && $y <= 2100 && checkdate((int) $m[2], (int) $m[3], $y);
}

/**
 * Parameter query yang SELALU berupa nilai tunggal (pencarian/filter/paging/id). Kalau
 * dikirim berbentuk array (?keyword[]=x) dianggap tidak ada, supaya halaman tetap tampil
 * normal dan bukan TypeError -> HTTP 500. Parameter yang sah berupa array (ids, bank_ids,
 * project_ids, rekening_ids, dst) SENGAJA tidak termasuk daftar ini.
 */
function normalizeScalarQueryParams(): void
{
    static $scalar = [
        'id', 'keyword', 'q', 'status', 'sort', 'dir', 'page', 'date_from', 'date_to', 'period', 'tab', 'type', 'from',
        'project_id', 'po_id', 'sales_invoice_id', 'offline_purchase_id', 'client_id', 'category_id', 'requester_id',
        'purchase_user_id', 'source', 'stock_type', 'stock_scope', 'stock_filter', 'mutasi', 'pic', 'invoice_type', 'invoice_category',
        'vendor', 'validated', 'requester', 'po_number', 'number', 'module_filter', 'path',
    ];
    foreach ($scalar as $key) {
        if (isset($_GET[$key]) && is_array($_GET[$key])) {
            unset($_GET[$key], $_REQUEST[$key]);
        }
    }
}

/**
 * Bersihkan input harga/nominal format baru (mis. "15,000.73") jadi angka murni
 * (15000.73) sebelum disimpan ke database. Dipakai di setiap controller yang
 * menerima input rupiah dari field .currency-input (lihat
 * public/assets/js/currency-input.js).
 *
 * ATURAN PARSING (jangan diubah tanpa audit ulang -- lihat requirement #13 revisi
 * timezone/nominal): KOMA SELALU pemisah ribuan (dibuang), TITIK SELALU pemisah
 * desimal (dipertahankan, maks 2 digit). Ini beda dari parser lama yang membuang
 * SEMUA karakter non-digit (termasuk titik dan koma) -- sengaja tidak dipakai lagi
 * karena tidak bisa membedakan "15.50" (lima belas koma lima puluh) dari "1550".
 */
function parseCurrencyInput($raw): float
{
    $str = trim((string) $raw);
    if ($str === '') {
        return 0.0;
    }

    // Koma = pemisah ribuan -> buang semua.
    $str = str_replace(',', '', $str);

    // Titik = pemisah desimal. Kalau ternyata ada lebih dari satu titik (input
    // lama/tidak rapi), anggap titik-titik sebelumnya sebagai pemisah ribuan juga
    // dan pertahankan hanya titik TERAKHIR sebagai desimal -- supaya tidak pernah
    // menghasilkan angka acak dari input yang membingungkan.
    if (substr_count($str, '.') > 1) {
        $lastDot = strrpos($str, '.');
        $str = str_replace('.', '', substr($str, 0, $lastDot)) . substr($str, $lastDot);
    }

    if (!is_numeric($str)) {
        $str = preg_replace('/[^0-9.\-]/', '', $str);
    }

    return ($str === '' || !is_numeric($str)) ? 0.0 : round((float) $str, 2);
}

/**
 * Parse input KURS (nilai tukar) -> float, atau null kalau BUKAN angka yang sah.
 * Kurs memakai FORMAT INDONESIA (beda dari nominal, yang koma-ribuan/titik-desimal):
 * TITIK = pemisah ribuan, KOMA = pemisah desimal -- "16.500" = 16500, "12,75" = 12.75,
 * "16.500,75" = 16500.75. Titik hanya sah sebagai pengelompokan TEPAT 3 digit; bentuk
 * seperti "16.5" / "1.2.3" DITOLAK (null) -- bukan diam-diam ditafsir jadi 16,5 --
 * supaya salah ketik tidak menyimpan kurs yang keliru. Tidak dibulatkan ke 2 desimal
 * (sampai 6 desimal). Teks/array/kosong -> null. Versi JS: data-format="id" di
 * public/assets/js/currency-input.js (HARUS sinkron).
 */
function parseKursInput($raw): ?float
{
    if (is_int($raw) || is_float($raw)) {
        return round((float) $raw, 6); // angka asli dari kode (bukan teks form)
    }
    if (!is_string($raw)) {
        return null;
    }
    $s = trim($raw);
    if ($s === '' || !preg_match('/^-?(\d{1,3}(\.\d{3})+|\d+)(,\d+)?$/', $s)) {
        return null;
    }
    $s = str_replace(',', '.', str_replace('.', '', $s));
    return round((float) $s, 6);
}

/**
 * Konversi nominal mata uang PO ke Rupiah: nominal x kurs, dibulatkan 2 desimal (half-up).
 * Dipakai backend sebagai SATU-SATUNYA sumber nilai amount_idr (nilai dari browser tidak
 * dipercaya). Memakai bcmath bila ada (tanpa galat float pada nominal besar); fallback round().
 */
function convertToIdr($amount, $kurs): float
{
    if (function_exists('bcmul')) {
        $a = number_format((float) $amount, 2, '.', '');
        $k = number_format((float) $kurs, 6, '.', '');
        $p = bcmul($a, $k, 8);
        // half-up ke 2 desimal (bcmath memotong, bukan membulatkan)
        $half = bcadd($p, ($p[0] === '-' ? '-0.005' : '0.005'), 8);
        return (float) bcadd($half, '0', 2);
    }
    return round((float) $amount * (float) $kurs, 2);
}

/** Tampilan kurs format Indonesia, tanpa nol di belakang (16500 -> "16.500", 12.75 -> "12,75"). */
function formatKurs($kurs): string
{
    $s = number_format((float) $kurs, 6, ',', '.');
    return rtrim(rtrim($s, '0'), ',');
}

/**
 * Jumlahkan kolom nominal laporan PER MATA UANG. Baris yang membawa 'currency' (laporan
 * berbasis PO) dikelompokkan per kode; laporan tanpa kolom currency -> satu grup '' (Rupiah).
 * Nominal berbeda mata uang TIDAK PERNAH dijumlahkan jadi satu angka (tanpa kurs).
 *
 * @return array<string,float> kode (atau '') => jumlah
 */
function reportSumByCurrency(array $rows, string $field): array
{
    $sums = [];
    foreach ($rows as $r) {
        $cur = !empty($r['currency']) ? normalizeCurrency($r['currency']) : '';
        $sums[$cur] = ($sums[$cur] ?? 0.0) + (float) ($r[$field] ?? 0);
    }
    return $sums ?: ['' => 0.0];
}

/** Teks baris TOTAL laporan: satu mata uang -> "USD 1,000.00"; campuran -> "IDR 1,000.00 | USD 500.00". */
/**
 * Kelompokkan baris laporan berurutan menurut kolom kunci (mis. category_id), dipakai bersama
 * layar, PDF, dan Excel supaya pengelompokannya SAMA. Baris diasumsikan sudah terurut per
 * kelompok oleh model; urutan baris & kelompok dipertahankan. Kunci kosong (null) = 'none'.
 *
 * @param array $groupBy ['id' => kolom kunci, 'label' => kolom nama kelompok]
 * @return array<int, array{key: string, name: string, rows: array}>
 */
function reportGroupRows(array $rows, array $groupBy): array
{
    $groups = [];
    foreach ($rows as $r) {
        $k = $r[$groupBy['id']] ?? null;
        $k = ($k === null || $k === '') ? 'none' : (string) $k;
        if (!isset($groups[$k])) {
            $groups[$k] = ['key' => $k, 'name' => (string) ($r[$groupBy['label']] ?? ''), 'rows' => []];
        }
        $groups[$k]['rows'][] = $r;
    }
    return array_values($groups);
}

function formatReportTotal(array $rows, string $field, string $format = 'rupiah'): string
{
    if ($format === 'idr') {
        // Kolom yang SELALU Rupiah (mis. Nominal IDR hasil konversi kurs): dijumlah satu angka.
        return formatRupiah(array_sum(array_map(fn($r) => (float) ($r[$field] ?? 0), $rows)));
    }
    $parts = [];
    foreach (reportSumByCurrency($rows, $field) as $cur => $sum) {
        $parts[] = $cur === '' ? formatRupiah($sum) : formatMoney($sum, $cur);
    }
    return implode(' | ', $parts);
}

/**
 * Bersihkan input QTY (bukan uang) yang mungkin diketik pakai koma desimal
 * ala Indonesia (mis. "0,5") -- beda konvensi dari parseCurrencyInput() di
 * atas (koma = ribuan, dipakai field .currency-input). Semua kolom qty di
 * app ini DITAMPILKAN dengan format Indonesia (number_format($x,2,',','.')),
 * jadi wajar user mengetik ulang dengan koma -- kalau field qty masih
 * <input type="number">, browser menganggap "0,5" INVALID dan mengirim value
 * KOSONG, bukan salah parse -- baris/qty itu jadi hilang diam-diam (root
 * cause bug "qty 0,5 jadi 0" di Penerimaan Barang/Stok Opname). Field qty
 * yang butuh desimal HARUS pakai <input type="text" inputmode="decimal">
 * + fungsi ini di controller, BUKAN type="number".
 */
function parseQtyInput($raw): float
{
    $str = trim((string) $raw);
    if ($str === '') {
        return 0.0;
    }

    if (strpos($str, ',') !== false) {
        // Ada koma -> koma dianggap DESIMAL (konvensi Indonesia), titik (kalau
        // ada) dianggap pemisah ribuan dan dibuang.
        $str = str_replace('.', '', $str);
        $str = str_replace(',', '.', $str);
    }

    if (!is_numeric($str)) {
        $str = preg_replace('/[^0-9.\-]/', '', $str);
    }

    return ($str === '' || !is_numeric($str)) ? 0.0 : (float) $str;
}

/**
 * Format satu nilai kolom laporan sesuai tipenya -- dipakai bareng oleh
 * tampilan tabel, export CSV, dan export PDF di modul Laporan supaya konsisten.
 */
function formatReportValue($value, string $format = 'text', ?array $row = null): string
{
    if ($value === null || $value === '') {
        return '-';
    }
    switch ($format) {
        case 'rupiah':
            // Laporan berbasis PO: baris membawa 'currency' (mata uang PO) -> prefix
            // mengikuti mata uang PO, nilai TIDAK dikonversi. Laporan lain (tanpa
            // kolom currency) tetap "Rp".
            if ($row !== null && !empty($row['currency'])) {
                return formatMoney($value, $row['currency']);
            }
            return formatRupiah($value);
        case 'date':
            return formatTanggal($value);
        case 'number':
            return number_format((float) $value, 2, ',', '.');
        case 'datetime':
            return formatTanggal(substr((string) $value, 0, 10)) . ' ' . substr((string) $value, 11, 5);
        case 'percent':
            return formatPercent($value) . '%';
        case 'percent_full':
            // Persentase presisi penuh dari Money::percent() (string titik) -> tampil koma Indonesia,
            // tanpa pembulatan ke 2 desimal: selisih kecil tetap terlihat (99,9999926%, bukan 100%).
            return str_replace('.', ',', (string) $value) . '%';
        case 'kurs':
            return formatKurs($value); // format Indonesia (16.500 / 12,75)
        case 'idr':
            return formatRupiah($value); // selalu Rupiah (nilai hasil konversi), bukan mata uang baris
        default:
            return (string) $value;
    }
}

/**
 * Peta Jenis Stok (items.stock_type) => label tampilan. SUMBER TUNGGAL dipakai
 * Master Data > Barang, Stok Opname, Penerimaan Barang, dan Laporan Stok Barang
 * supaya "Kategori / Jenis Stok" konsisten di seluruh aplikasi.
 */
/**
 * Nama barang untuk Laporan Stok (layar/PDF/Excel): ditambah gudang bucket-nya, karena stok kini
 * tersimpan per gudang dan satu barang bisa punya beberapa baris saldo (satu per gudang).
 */
function stockReportItemLabel(array $row): string
{
    $name = (string) ($row['item_name'] ?? '');
    $wh = trim((string) ($row['warehouse_name'] ?? ''));
    return $wh !== '' ? $name . ' [' . $wh . ']' : $name;
}

/**
 * Urutan baris Cetak Detail Laporan Stok (PDF + Excel) -- KRONOLOGIS dari atas ke bawah:
 * semua transaksi semua barang diurutkan menurut TANGGAL (lama -> baru), bukan dikelompokkan
 * per barang. Tanggal yang sama: nama barang -> gudang -> project -> urutan asli (tanggal+id),
 * jadi rantai saldo awal/akhir satu barang tetap berurutan. Baris "Saldo Akhir" tiap barang
 * ($line === null) diletakkan tepat setelah transaksi TERAKHIR barang itu.
 *
 * @param array $groups keluaran Inventory::stockDetailReport()
 * @return array daftar [$group, $line|null]
 */
function stockDetailSequence(array $groups): array
{
    $items = [];
    foreach ($groups as $gi => $g) {
        $name = strtolower((string) $g['item_name']);
        $wh   = strtolower((string) ($g['warehouse_name'] ?? ''));
        $prj  = strtolower((string) ($g['project_name'] ?? ''));
        $lastDay = '';
        foreach ($g['lines'] as $li => $line) {
            $lastDay = substr((string) $line['transaction_date'], 0, 10);
            $items[] = [[$lastDay, $name, $wh, $prj, $gi, $li], $g, $line];
        }
        if ($lastDay !== '') {
            $items[] = [[$lastDay, $name, $wh, $prj, $gi, PHP_INT_MAX], $g, null];
        }
    }
    usort($items, fn(array $a, array $b): int => $a[0] <=> $b[0]);
    return array_map(fn(array $it): array => [$it[1], $it[2]], $items);
}

function stockTypeLabels(): array
{
    return [
        'stok_proyek'      => 'Stok Proyek',
        'stok_lampu'       => 'Stok Lampu',
        'inventory_kantor' => 'Inventory Kantor',
    ];
}

/** Label satu Jenis Stok; kembalikan key apa adanya kalau tak dikenal. */
function stockTypeLabel(?string $key): string
{
    return stockTypeLabels()[$key] ?? (string) $key;
}

/** Normalisasi input jadi salah satu key stock_type yang valid. */
function normalizeStockType($value, string $default = 'stok_proyek'): string
{
    $value = is_string($value) ? trim($value) : '';
    return array_key_exists($value, stockTypeLabels()) ? $value : $default;
}

/**
 * Angka -> kata Indonesia ("terbilang"). Dipakai di voucher cetak Kas
 * (BUKTI KAS KELUAR / MASUK). Menangani nilai NEGATIF ("minus ...") dan
 * pecahan 2 desimal ("... koma xx"). Hasil huruf kecil; pemanggil boleh
 * ucfirst() sendiri.
 *
 *   terbilang(15000)     => "lima belas ribu"
 *   terbilang(-5000)     => "minus lima ribu"
 *   terbilang(1500.5)    => "seribu lima ratus koma lima puluh"
 *   terbilang(157099119.67) => "... sembilan belas koma enam puluh tujuh"
 */
function terbilang($number): string
{
    $number = (float) $number;
    $prefix = '';
    if ($number < 0) {
        $prefix = 'minus ';
        $number = abs($number);
    }

    // Bulatkan ke sen DULU (bukan floor + selisih float) supaya 157099119.67 tidak jadi ...66 / ...67 acak.
    $cents = (int) round($number * 100);
    $int   = intdiv($cents, 100);
    $frac  = $cents % 100;

    $words = trim(preg_replace('/\s+/', ' ', _terbilangInt($int)));
    if ($words === '') {
        $words = 'nol';
    }

    // Pecahan dibaca sebagai BILANGAN 2 digit, bukan digit per digit: .67 = "enam puluh tujuh"
    // (bukan "enam tujuh"), .50 = "lima puluh", .05 = "nol lima".
    if ($frac > 0) {
        $fracWords = trim(preg_replace('/\s+/', ' ', _terbilangInt($frac)));
        $words .= ' koma ' . ($frac < 10 ? 'nol ' : '') . $fracWords;
    }

    return $prefix . $words;
}

/** Bagian bilangan bulat untuk terbilang() -- rekursif, gaya Indonesia. */
function _terbilangInt(int $n): string
{
    $satuan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

    if ($n < 12) {
        return ' ' . $satuan[$n];
    }
    if ($n < 20) {
        return _terbilangInt($n - 10) . ' belas';
    }
    if ($n < 100) {
        return _terbilangInt((int) ($n / 10)) . ' puluh' . _terbilangInt($n % 10);
    }
    if ($n < 200) {
        return ' seratus' . _terbilangInt($n - 100);
    }
    if ($n < 1000) {
        return _terbilangInt((int) ($n / 100)) . ' ratus' . _terbilangInt($n % 100);
    }
    if ($n < 2000) {
        return ' seribu' . _terbilangInt($n - 1000);
    }
    if ($n < 1000000) {
        return _terbilangInt((int) ($n / 1000)) . ' ribu' . _terbilangInt($n % 1000);
    }
    if ($n < 1000000000) {
        return _terbilangInt((int) ($n / 1000000)) . ' juta' . _terbilangInt($n % 1000000);
    }
    if ($n < 1000000000000) {
        return _terbilangInt((int) ($n / 1000000000)) . ' miliar' . _terbilangInt($n % 1000000000);
    }
    return _terbilangInt((int) ($n / 1000000000000)) . ' triliun' . _terbilangInt($n % 1000000000000);
}

/**
 * Saran prefix Kas (2-4 huruf) dari sebuah nama, MENGHINDARI daftar prefix
 * yang sudah dipakai ($taken, uppercase). Bukan otoritatif -- form tetap
 * memvalidasi keunikan lewat UserPicAssignment::prefixExists() + UNIQUE index.
 * Contoh: "Ade" + taken ["AD"] -> "ADE"; "Adam" + ["AD","ADE"] -> "ADA".
 */
function suggestKasPrefix(string $name, array $taken = []): string
{
    $taken = array_map('strtoupper', $taken);
    $clean = strtoupper(preg_replace('/[^A-Za-z]/', '', $name));
    if ($clean === '') {
        $clean = 'PIC';
    }

    $cands = [];
    $cands[] = substr($clean, 0, 2);
    if (strlen($clean) >= 3) {
        $cands[] = substr($clean, 0, 3);
        $cands[] = substr($clean, 0, 1) . substr($clean, -2);
    }
    if (strlen($clean) >= 4) {
        $cands[] = substr($clean, 0, 4);
    }
    $cands[] = substr($clean, 0, 1) . substr($clean, -1);

    foreach ($cands as $c) {
        if (strlen($c) >= 2 && preg_match('/^[A-Z][A-Z0-9]{1,5}$/', $c) && !in_array($c, $taken, true)) {
            return $c;
        }
    }
    // Semua kandidat bentrok -> tambahkan angka.
    $base = substr($clean, 0, 2);
    for ($i = 2; $i <= 99; $i++) {
        $c = $base . $i;
        if (strlen($c) <= 6 && !in_array($c, $taken, true)) {
            return $c;
        }
    }
    return $base . '9';
}
