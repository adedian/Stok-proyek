<?php
require_once ROOT_PATH . '/core/Controller.php';
require_once ROOT_PATH . '/core/Middleware.php';
require_once ROOT_PATH . '/app/models/ActivityLog.php';
require_once ROOT_PATH . '/app/models/Vehicle.php';

/**
 * Basis bersama controller modul Kendaraan (BUKAN modul routable: tidak ada di whitelist Router).
 * Berisi pembantu upload banyak foto, tanda tangan digital (canvas -> PNG), titik kerusakan, dan validasi umum --
 * dipakai KendaraanController, KendaraanPinjamController, KendaraanServisController, KendaraanPajakController.
 *
 * Semua berkas disimpan di uploads/kendaraan/ (folder TERGATING lewat FileController: wajib login + izin lihat salah
 * satu halaman Kendaraan; .htaccess menolak akses langsung). Nama berkas acak 32 hex dari handleFileUpload().
 */
abstract class KendaraanBaseController extends Controller
{
    protected const UPLOAD_DIR = 'kendaraan';
    protected const IMG_EXT = ['jpg', 'jpeg', 'png', 'webp'];
    protected const DOC_EXT = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
    protected const MAX_FILES_PER_FIELD = 12;
    protected const MAX_UPLOAD_MB = 5;

    protected ActivityLog $activityLog;

    public function __construct()
    {
        $this->activityLog = new ActivityLog();
    }

    protected function logAct(string $module, string $action, string $detail): void
    {
        $this->activityLog->log(currentUserId(), $module, $action, $detail);
    }

    protected function requirePost(string $module, string $redirectAction = 'index'): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->redirect($module, $redirectAction);
        }
        // Kiriman (form + foto) melebihi post_max_size -> PHP mengosongkan $_POST & $_FILES (CSRF tampak kadaluarsa).
        if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            setFlash('error', 'Ukuran data yang dikirim melebihi batas server (' . ini_get('post_max_size')
                . '). Pilih foto yang lebih kecil atau kurangi jumlah foto per simpan.');
            $this->redirect($module, $redirectAction);
        }
        verifyCsrf();
    }

    /** Nilai teks POST tunggal, dipangkas & dibatasi panjang. Array/bukan-string -> ''. */
    protected function str(string $key, int $max = 255): string
    {
        $v = $_POST[$key] ?? '';
        if (!is_string($v)) {
            return '';
        }
        return mb_substr(trim($v), 0, $max);
    }

    /** Tanggal POST yang sah (Y-m-d) atau ''. */
    protected function date(string $key): string
    {
        $v = $_POST[$key] ?? '';
        return (is_string($v) && isValidDateString($v)) ? $v : '';
    }

    // ------------------------------------------------------------------
    // Upload
    // ------------------------------------------------------------------

    /**
     * Unggah SEMUA berkas dari <input type="file" name="$field[]" multiple>. Tiap berkas divalidasi & dikompres lewat
     * handleFileUpload(). Gagal di tengah -> berkas yang sudah terunggah dibuang lalu RuntimeException dilempar.
     * @return string[] path relatif (uploads/kendaraan/<hex>.<ext>)
     */
    protected function uploadMany(string $field, array $allowedExt = self::IMG_EXT): array
    {
        if (empty($_FILES[$field]) || !isset($_FILES[$field]['name'])) {
            return [];
        }
        $f = $_FILES[$field];
        $names = is_array($f['name']) ? $f['name'] : [$f['name']];
        $paths = [];
        try {
            $n = 0;
            foreach ($names as $i => $name) {
                $err = is_array($f['error']) ? ($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) : $f['error'];
                if ($err === UPLOAD_ERR_NO_FILE || $name === '') {
                    continue;
                }
                if (++$n > self::MAX_FILES_PER_FIELD) {
                    throw new RuntimeException('Terlalu banyak berkas pada satu kolom (maksimal ' . self::MAX_FILES_PER_FIELD . ').');
                }
                $_FILES['_kdr_one'] = [
                    'name' => $name,
                    'type' => is_array($f['type']) ? ($f['type'][$i] ?? '') : $f['type'],
                    'tmp_name' => is_array($f['tmp_name']) ? ($f['tmp_name'][$i] ?? '') : $f['tmp_name'],
                    'error' => $err,
                    'size' => is_array($f['size']) ? ($f['size'][$i] ?? 0) : $f['size'],
                ];
                $p = handleFileUpload('_kdr_one', self::UPLOAD_DIR, $allowedExt, self::MAX_UPLOAD_MB);
                unset($_FILES['_kdr_one']);
                if ($p) {
                    $paths[] = $p;
                }
            }
        } catch (RuntimeException $e) {
            unset($_FILES['_kdr_one']);
            $this->cleanup($paths);
            throw $e;
        }
        return $paths;
    }

    /** Unggah satu berkas dari input tunggal (opsional). Mengembalikan path atau null. */
    protected function uploadOne(string $field, array $allowedExt = self::DOC_EXT): ?string
    {
        return handleFileUpload($field, self::UPLOAD_DIR, $allowedExt, self::MAX_UPLOAD_MB);
    }

    protected function cleanup(array $paths): void
    {
        foreach ($paths as $p) {
            if ($p) {
                deleteUploadedFile($p);
            }
        }
    }

    /**
     * Tanda tangan digital: data URL PNG dari canvas -> berkas PNG di uploads/kendaraan/.
     * Validasi: awalan data:image/png;base64, ukuran <= 400 KB, benar-benar PNG & dimensi wajar; digambar ulang lewat GD
     * (membuang metadata/payload tersembunyi) dengan latar putih. Kanvas kosong (semua putih) -> null.
     */
    protected function saveSignature(string $postKey): ?string
    {
        $raw = $_POST[$postKey] ?? '';
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        if (strncmp($raw, 'data:image/png;base64,', 22) !== 0) {
            throw new RuntimeException('Format tanda tangan tidak valid.');
        }
        $bin = base64_decode(substr($raw, 22), true);
        if ($bin === false || strlen($bin) < 100 || strlen($bin) > 400 * 1024) {
            throw new RuntimeException('Tanda tangan tidak valid atau terlalu besar.');
        }
        $info = @getimagesizefromstring($bin);
        if (!$info || $info[2] !== IMAGETYPE_PNG || $info[0] < 20 || $info[1] < 20 || $info[0] > 1600 || $info[1] > 900) {
            throw new RuntimeException('Tanda tangan tidak valid.');
        }
        $src = @imagecreatefromstring($bin);
        if (!$src) {
            throw new RuntimeException('Tanda tangan tidak dapat dibaca.');
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $dst = imagecreatetruecolor($w, $h);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
        imagedestroy($src);

        // Kanvas kosong? (tidak ada piksel non-putih pada sampel)
        $ink = false;
        for ($y = 0; $y < $h && !$ink; $y += 3) {
            for ($x = 0; $x < $w; $x += 3) {
                if ((imagecolorat($dst, $x, $y) & 0xFFFFFF) < 0xF0F0F0) {
                    $ink = true;
                    break;
                }
            }
        }
        if (!$ink) {
            imagedestroy($dst);
            return null;
        }

        $dir = UPLOAD_PATH . '/' . self::UPLOAD_DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            imagedestroy($dst);
            throw new RuntimeException('Gagal menyiapkan folder penyimpanan.');
        }
        $name = bin2hex(random_bytes(16)) . '.png';
        $ok = imagepng($dst, $dir . '/' . $name, 6);
        imagedestroy($dst);
        if (!$ok) {
            throw new RuntimeException('Gagal menyimpan tanda tangan.');
        }
        return 'uploads/' . self::UPLOAD_DIR . '/' . $name;
    }

    /** Titik kerusakan dari JSON POST -> JSON bersih untuk disimpan (maks VehicleLoan::MAX_MARKS titik, 0-100%). */
    protected function marksJson(string $postKey): ?string
    {
        require_once ROOT_PATH . '/app/models/VehicleLoan.php';
        $raw = $_POST[$postKey] ?? '';
        if (!is_string($raw) || $raw === '' || strlen($raw) > 8000) {
            return null;
        }
        $clean = VehicleLoan::decodeMarks($raw);
        $out = [];
        foreach ($clean as $i => $m) {
            $out[] = ['x' => round($m['x'], 2), 'y' => round($m['y'], 2), 'n' => $i + 1];
        }
        return $out ? json_encode($out) : null;
    }
}
