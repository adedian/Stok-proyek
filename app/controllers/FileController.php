<?php
require_once ROOT_PATH . '/core/Controller.php';
require_once ROOT_PATH . '/core/Middleware.php';

/**
 * FileController
 * Penyaji file upload SENSITIF (bukti pembayaran, invoice supplier, bukti
 * pembelian offline) lewat kontrol akses -- BUKAN link langsung ke
 * public/uploads/. Nama file di disk acak 32-hex, tapi tetap wajib login +
 * role yang berhak sebelum file di-stream.
 *
 * File non-sensitif (foto barang, logo, tanda tangan, foto profil, surat jalan)
 * tetap dilayani langsung oleh web server -- lihat fileUrl() di functions.php.
 */
class FileController extends Controller
{
    /**
     * Folder upload sensitif -> MODUL yang izin 'view'-nya menentukan siapa
     * boleh melihat file di folder itu. Pakai matrix permission yang sama
     * dengan halaman modulnya (config/permissions.php + override per-user)
     * lewat can() -- BUKAN daftar role hardcode (dulu masih menyebut role
     * 'finance'/'gudang' yang sudah dinonaktifkan, sehingga Accounting/
     * Purchase malah tidak bisa melihat bukti/invoice yang mereka unggah).
     */
    private const GATED = [
        'payments'           => 'payment',
        'bukti_pembelian'    => 'offline_purchase',
        'invoice_penerimaan' => 'goods_receipt',
        'invoice'            => 'sales_invoice',
        'bukti_kas'          => 'cash',
    ];

    public function __construct()
    {
        Middleware::requireLogin();
    }

    public function show(): void
    {
        $rel = ltrim((string) ($_GET['path'] ?? ''), '/');

        // Pola ketat: uploads/<folder>/<32 hex>.<ext>. Menutup path traversal,
        // null byte, dan nama file di luar konvensi sistem.
        if (!preg_match('#^uploads/([a-z0-9_]+)/([a-f0-9]{32})\.(jpg|jpeg|png|webp|pdf)$#', $rel, $m)) {
            $this->deny(404);
        }
        $folder = $m[1];

        // Dokumen Request Budget (PO/Invoice/pendukung): boleh dibuka oleh yang berhak melihat REQUEST-nya
        // (scope project, lewat RequestBudget::canView) ATAU oleh pengakses Laporan Request Budget
        // (Accounting/Super Admin). Pemilik file dicari dari DB -> tidak bisa ditebak lewat nama file.
        if ($folder === 'request_budget') {
            require_once ROOT_PATH . '/app/models/RequestBudget.php';
            $rbm = new RequestBudget();
            $rbId = $rbm->requestIdByFilePath($rel);
            if (!$rbId) {
                $this->deny(404);
            }
            $allowed = can('request_budget_report', 'view');
            if (!$allowed && can('request_budget', 'view')) {
                $rbRow = $rbm->find($rbId);
                $allowed = $rbRow && $rbm->canView($rbRow);
            }
            if (!$allowed) {
                $this->deny(403);
            }
        } elseif ($folder === 'reimbursement') {
            // Bukti Reimbursement: hanya pengaju pemilik reimbursement itu atau pemeriksa ('view_all'). Pemilik file dicari dari DB.
            // Foto yang baru diunggah tapi form-nya belum tersimpan (tertunda) hanya terlihat oleh pengunggahnya
            // (tercatat di session) -- belum ada barisnya di DB.
            $isPending = isset($_SESSION['reimb_pending_proofs'][$rel]);
            if (!$isPending) {
                require_once ROOT_PATH . '/app/models/Reimbursement.php';
                $rm = new Reimbursement();
                $rid = $rm->reimbursementIdByFilePath($rel);
                $rrow = $rid ? $rm->findWithRelations($rid) : null;
                if (!$rrow) {
                    $this->deny(404);
                }
                if (!Reimbursement::canViewRow($rrow)) {
                    $this->deny(403);
                }
            }
        } elseif ($folder === 'kendaraan') {
            // Lampiran modul Kendaraan (foto kendaraan/kondisi/servis, bukti bayar pajak, dokumen, tanda tangan digital):
            // boleh dibuka oleh akun yang berhak melihat SALAH SATU halaman modul Kendaraan. Berkas tak dikenal DB -> 404.
            $allowed = false;
            foreach (['kendaraan', 'kendaraan_pinjam', 'kendaraan_servis', 'kendaraan_pajak', 'kendaraan_riwayat'] as $kmod) {
                if (can($kmod, 'view')) {
                    $allowed = true;
                    break;
                }
            }
            if (!$allowed) {
                $this->deny(403);
            }
            require_once ROOT_PATH . '/app/models/Vehicle.php';
            if (!(new Vehicle())->fileIsKnown($rel)) {
                $this->deny(404);
            }
        } elseif (!isset(self::GATED[$folder])) {
            // Folder publik tidak seharusnya lewat sini -- arahkan balik ke URL langsung.
            header('Location: ' . BASE_URL . '/' . $rel);
            exit;
        }

        if (!in_array($folder, ['request_budget', 'reimbursement', 'kendaraan'], true) && !can(self::GATED[$folder], 'view')) {
            $this->deny(403);
        }

        $base = realpath(UPLOAD_PATH);
        $full = realpath(UPLOAD_PATH . '/' . substr($rel, strlen('uploads/')));
        if ($base === false || $full === false || strncmp($full, $base . DIRECTORY_SEPARATOR, strlen($base) + 1) !== 0 || !is_file($full)) {
            $this->deny(404);
        }

        $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
        $types = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png', 'webp' => 'image/webp',
            'pdf' => 'application/pdf',
        ];

        // Bersihkan buffer apa pun supaya biner tidak tercampur output lain.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
        header('Content-Length: ' . filesize($full));
        header('Content-Disposition: inline; filename="' . basename($full) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=300, no-transform');
        header('Referrer-Policy: no-referrer');
        readfile($full);
        exit;
    }

    private function deny(int $code): void
    {
        http_response_code($code);
        if ($code === 403 && is_file(ROOT_PATH . '/app/views/errors/403.php')) {
            require ROOT_PATH . '/app/views/errors/403.php';
        } else {
            echo $code === 403 ? 'Akses ditolak.' : 'File tidak ditemukan.';
        }
        exit;
    }
}
