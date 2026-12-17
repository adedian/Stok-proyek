<?php

/**
 * Helper hak akses (RBAC).
 *
 * SUMBER ATURAN (sejak 2026-09-01, izin bisa diedit lewat UI):
 *   1. config/permissions.php  -- DEFAULT / seed / fallback, dan SATU-SATUNYA
 *      sumber untuk modul terkunci (settings, user, trash).
 *   2. tabel role_permissions  -- matrix per-role yang bisa dicentang admin di
 *      Pengaturan Sistem > Hak Akses. Menang atas file untuk modul tak terkunci.
 *   3. tabel user_permissions  -- override allow/deny PER-USER di atas role-nya
 *      (panel "Hak Akses" di form User Management).
 *
 * Dipakai controller (lewat Middleware::requirePermission), view (sembunyikan
 * tombol), dan sidebar (menu mana yang muncul) -- semuanya lewat can().
 */

/**
 * Modul yang izinnya TIDAK BISA diubah lewat UI dan TIDAK BISA di-override
 * per-user -- selalu dibaca dari config/permissions.php (Super Admin only).
 */
const PERMISSION_LOCKED_MODULES = ['settings', 'user', 'trash', 'period_lock'];

/** Role yang izinnya bisa diedit di matrix (super_admin selalu full-access). */
function permissionEditableRoleSlugs(): array
{
    return ['purchase', 'accounting', 'pic_project', 'admin_project', 'project_manager', 'direktur', 'staff'];
}

/** Matrix statis config/permissions.php (di-cache per request). */
function permissionFileMatrix(): array
{
    static $matrix = null;
    if ($matrix === null) {
        $matrix = require ROOT_PATH . '/config/permissions.php';
        // Direktur: VIEW ONLY -- otomatis boleh SEMUA aksi baca di modul tak terkunci; tak pernah boleh tambah/ubah/hapus/dll.
        foreach ($matrix as $module => $actions) {
            // Rekap PPN & Kalender Pembayaran Project: hanya Super Admin + akun Nissa/Purwati -- Direktur TIDAK otomatis ikut.
            if (permissionIsLockedModule($module) || in_array($module, ['rekap_ppn', 'payment_calendar'], true)) {
                continue;
            }
            foreach ($actions as $action => $roles) {
                // Form: view_all hanya Super Admin + Nissa/Purwati -- Direktur tidak otomatis ikut.
                if ($module === 'form' && $action === 'view_all') {
                    continue;
                }
                if (in_array($action, permissionReadOnlyActions(), true)) {
                    $matrix[$module][$action][] = ROLE_DIREKTUR;
                }
            }
        }
    }
    return $matrix;
}

/** Aksi yang hanya MEMBACA/MENCETAK (tanpa mengubah data) -- dasar hak akses role Direktur. */
function permissionReadOnlyActions(): array
{
    return ['view', 'view_all', 'view_all_purchase', 'view_balance', 'print', 'export', 'print_voucher', 'stock_price', 'stock_report'];
}

/**
 * Daftar semua pasangan module => [action, ...] yang dikenal aplikasi.
 * Sumbernya file (bukan DB) -- file tetap definisi kanonik "aksi apa saja yang
 * ada", DB hanya menentukan siapa boleh.
 */
function permissionActionCatalog(): array
{
    static $catalog = null;
    if ($catalog === null) {
        $catalog = [];
        foreach (permissionFileMatrix() as $module => $actions) {
            $catalog[$module] = array_keys($actions);
        }
    }
    return $catalog;
}

function permissionIsLockedModule(string $module): bool
{
    return in_array($module, PERMISSION_LOCKED_MODULES, true);
}

/**
 * Label tampilan module & action untuk halaman Hak Akses (Pengaturan Sistem)
 * dan panel Hak Akses di form User Management. Satu sumber supaya konsisten.
 * return: ['modules' => [slug => label], 'actions' => [slug => label]]
 */
function permissionLabelMaps(): array
{
    return [
        'modules' => [
            'dashboard' => 'Dashboard', 'account' => 'Akun Saya', 'push' => 'Notifikasi Push', 'purchase_order' => 'Purchase Order',
            'payment' => 'Pembayaran', 'goods_receipt' => 'Penerimaan Barang', 'validation' => 'Validasi Barang',
            'stock_out' => 'Pengeluaran Barang', 'stock_out_validation' => 'Validasi Pengeluaran Barang',
            'inventory' => 'Stok & Opname', 'offline_purchase' => 'Pembelian Offline',
            'sales_order' => 'Order Penjualan', 'sales_invoice' => 'Invoice Keluar', 'delivery_note' => 'Surat Jalan', 'collection_receipt' => 'Tanda Terima', 'form' => 'Form',
            'cash' => 'Kas / Bank', 'cash_validation' => 'Validasi Kas', 'cash_category' => 'Kategori Biaya', 'user_pic' => 'PIC Kas',
            'bank' => 'Bank', 'master_bank' => 'Master Bank', 'master_rekening' => 'Master Rekening',
            'report' => 'Laporan', 'user' => 'User Management', 'master_data' => 'Master Data', 'master_kode' => 'Master Kode',
            'supplier' => 'Supplier', 'client' => 'Client', 'project' => 'Project', 'item' => 'Barang',
            'item_category' => 'Kategori Barang', 'unit' => 'Satuan', 'warehouse' => 'Gudang',
            'payment_method' => 'Metode Pembayaran', 'signature' => 'Tanda Tangan', 'dp_percentage' => 'Persentase DP',
            'settings' => 'Pengaturan Sistem', 'trash' => 'Tempat Sampah', 'period_lock' => 'Tutup Bulan',
            'information' => 'Pusat Informasi', 'request_budget' => 'Request Budget', 'request_budget_report' => 'Laporan Request Budget', 'request_po' => 'Request PO',
            'pengajuan_budget' => 'Pengajuan Budget (Form)', 'pengajuan_budget_report' => 'Laporan Pengajuan Budget', 'master_rekening_tujuan' => 'Master Rekening Tujuan',
            'reimbursement' => 'Reimbursement', 'pengajuan_fee' => 'Pengajuan Fee', 'rekap_ppn' => 'Rekap PPN', 'payment_calendar' => 'Kalender Pembayaran Project',
            'kendaraan' => 'Kendaraan - Data Kendaraan', 'kendaraan_pinjam' => 'Kendaraan - Peminjaman', 'kendaraan_aktivitas' => 'Kendaraan - Aktivitas',
            'kendaraan_riwayat' => 'Kendaraan - Riwayat Aktivitas', 'kendaraan_laporan' => 'Kendaraan - Laporan',
        ],
        'actions' => [
            'view' => 'Lihat', 'view_basic' => 'Lihat Dashboard Ringkas (Pusat Informasi + Kalender Pembayaran)', 'create' => 'Tambah', 'edit' => 'Ubah', 'delete' => 'Hapus',
            'approve' => 'Approve', 'validate' => 'Validasi', 'validate_lamp' => 'Validasi Mandiri Barang Lampu', 'quick_add' => 'Quick Add', 'complete' => 'Selesaikan',
            'restore' => 'Restore', 'force_delete' => 'Hapus Permanen', 'delete_stock' => 'Hapus Kartu Stok',
            'view_balance' => 'Lihat Saldo', 'close' => 'Tutup Periode', 'reopen' => 'Buka Kembali',
            'stock_price' => 'Lihat Harga (Laporan Stok)', 'stock_report' => 'Buka Laporan Stok Barang',
            'print_voucher' => 'Cetak Voucher Terpilih', 'manage_access' => 'Atur Akses Project',
            'submit' => 'Ajukan (Submit)', 'reject' => 'Tolak', 'forward' => 'Teruskan ke Purwati/Nissa', 'purchase_process' => 'Proses Purchase (PO/Invoice/Dokumen)', 'export' => 'Export',
            'view_all' => 'Lihat Semua Project / Pengajuan', 'view_all_purchase' => 'Lihat Semua Kas Purchase', 'print' => 'Cetak', 'admin_delete' => 'Hapus Administratif',
            'realize' => 'Tandai Direalisasikan', 'edit_saldo' => 'Edit Saldo Bank Manual',
            'review' => 'Periksa (Setujui/Tolak)', 'check' => 'Periksa (Pengajuan Fee)',
            'return' => 'Catat Pengembalian', 'receive_any' => 'Terima Barang dari Semua PO', 'receive_transfer' => 'Terima Mutasi Antar Gudang', 'cancel' => 'Batalkan', 'process' => 'Proses Pemenuhan (Stok/Invoice/Surat Jalan)', 'reverse' => 'Koreksi Pemenuhan',
        ],
    ];
}

/**
 * Label modul untuk Riwayat Aktivitas (Audit Log). Pakai label Hak Akses,
 * plus modul yang muncul di log tapi bukan modul berizin (auth, dst).
 */
function activityLogModuleLabel(string $slug): string
{
    static $extra = [
        'auth'         => 'Autentikasi',
        'invoice'      => 'Invoice (lama)',
        'stock_opname' => 'Stok Opname',
    ];
    $maps = permissionLabelMaps()['modules'];
    return $maps[$slug] ?? $extra[$slug] ?? ucwords(str_replace('_', ' ', $slug));
}

/**
 * Label aksi untuk Riwayat Aktivitas. Map singkat untuk aksi umum; sisanya
 * (mostly event teknis: kas_login, access_denied, dst) di-Title-Case-kan
 * supaya tidak tampil sebagai slug mentah.
 */
function activityLogActionLabel(string $slug): string
{
    static $map = [
        'view' => 'Lihat', 'create' => 'Tambah', 'update' => 'Ubah', 'delete' => 'Hapus',
        'restore' => 'Pulihkan', 'force_delete' => 'Hapus Permanen', 'quick_add' => 'Tambah Cepat',
        'complete' => 'Selesaikan', 'approve' => 'Setujui', 'reject' => 'Tolak',
        'submit' => 'Ajukan', 'forward' => 'Teruskan ke Purwati/Nissa', 'revise' => 'Revisi',
        'print' => 'Cetak', 'admin_delete' => 'Hapus Administratif',
        'close' => 'Tutup Periode', 'reopen' => 'Buka Periode',
        'login' => 'Login', 'logout' => 'Logout', 'login_failed' => 'Login Gagal',
        'toggle_status' => 'Ubah Status', 'change_password' => 'Ganti Password',
        'update_profile' => 'Ubah Profil', 'access_denied' => 'Akses Ditolak',
        'kas_login' => 'Verifikasi Kas', 'kas_logout' => 'Keluar Sesi Kas',
        'kas_login_failed' => 'Verifikasi Kas Gagal', 'kas_view_balance' => 'Lihat Saldo Kas',
        'activate' => 'Aktifkan', 'deactivate' => 'Nonaktifkan',
        'purge' => 'Bersihkan Log', 'validate' => 'Validasi', 'upload' => 'Unggah Lampiran',
        'cancel' => 'Batalkan', 'process' => 'Proses Pemenuhan', 'reverse' => 'Koreksi Pemenuhan',
        'check_stock' => 'Periksa Stok', 'issue_invoice' => 'Terbitkan Invoice', 'void_invoice' => 'Batalkan Invoice',
        'backdate_reject' => 'Tanggal Mundur Ditolak', 'unrealize' => 'Batalkan Realisasi',
    ];
    return $map[$slug] ?? ucwords(str_replace('_', ' ', $slug));
}

/**
 * Matrix hasil baca tabel role_permissions.
 * return: ['managed' => bool, 'roles' => [module][action] => [role_slug,...]]
 * managed=false kalau tabel belum ada / kosong / error -> pemanggil fallback ke file.
 */
function permissionDbMatrix(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = ['managed' => false, 'roles' => []];
    try {
        require_once ROOT_PATH . '/app/models/RolePermission.php';
        $rows = (new RolePermission())->allRows();
        if (!$rows) {
            return $cache;
        }
        $roles = [];
        foreach ($rows as $r) {
            if ((int) $r['allowed'] === 1) {
                $roles[$r['module']][$r['action']][] = $r['role_slug'];
            }
        }
        $cache = ['managed' => true, 'roles' => $roles];
    } catch (Throwable $e) {
        error_log('permissionDbMatrix gagal, fallback ke config/permissions.php: ' . $e->getMessage());
        $cache = ['managed' => false, 'roles' => []];
    }
    return $cache;
}

/**
 * Daftar role_slug yang diizinkan untuk satu module+action.
 * Module/action tak terdaftar => tidak ada yang boleh (fail closed).
 * Super Admin selalu ikut disertakan untuk modul tak terkunci.
 */
function permissionRoles(string $module, string $action): array
{
    if (permissionIsLockedModule($module)) {
        return permissionFileMatrix()[$module][$action] ?? [];
    }

    $db = permissionDbMatrix();
    if ($db['managed']) {
        $roles = $db['roles'][$module][$action] ?? [];
        if (!in_array(ROLE_SUPER_ADMIN, $roles, true)) {
            $roles[] = ROLE_SUPER_ADMIN;
        }
        return $roles;
    }

    return permissionFileMatrix()[$module][$action] ?? [];
}

/**
 * Apakah SEBUAH role (mengabaikan override per-user) boleh $action di $module.
 * Dipakai form/controller User Management untuk menghitung "default role".
 */
function roleAllows(string $roleSlug, string $module, string $action): bool
{
    if ($roleSlug === ROLE_SUPER_ADMIN) {
        return true;
    }
    return in_array($roleSlug, permissionRoles($module, $action), true);
}

/** [ "module.action" => 'allow'|'deny' ] override milik satu user (di-cache). */
function userPermissionMap(int $userId): array
{
    static $cache = [];
    if (array_key_exists($userId, $cache)) {
        return $cache[$userId];
    }

    $map = [];
    try {
        require_once ROOT_PATH . '/app/models/UserPermission.php';
        $map = (new UserPermission())->mapForUser($userId);
    } catch (Throwable $e) {
        error_log('userPermissionMap gagal: ' . $e->getMessage());
        $map = [];
    }

    $cache[$userId] = $map;
    return $map;
}

/**
 * Apakah user yang sedang login boleh melakukan $action di $module.
 * Urutan: Super Admin -> modul terkunci (role dari file) -> override user
 * (deny/allow) -> matrix role (DB/file).
 */
function can(string $module, string $action): bool
{
    $role = currentUserRole();
    if (!$role) {
        return false;
    }
    if ($role === ROLE_SUPER_ADMIN) {
        return true;
    }

    if (permissionIsLockedModule($module)) {
        return in_array($role, permissionFileMatrix()[$module][$action] ?? [], true);
    }

    $userId = currentUserId();
    if ($userId) {
        $effect = userPermissionMap($userId)["{$module}.{$action}"] ?? null;
        if ($effect === 'deny') {
            return false;
        }
        if ($effect === 'allow') {
            return true;
        }
    }

    return in_array($role, permissionRoles($module, $action), true);
}

/**
 * Versi can() yang TIDAK bergantung sesi login -- dipakai push_helper.php
 * untuk menentukan siapa saja (dari daftar SEMUA user aktif) yang berhak
 * menerima notifikasi push suatu event, di luar konteks request user yang
 * sedang login. Logikanya sengaja disalin persis dari can() (bukan dipanggil
 * ulang) supaya tidak diam-diam ikut baca session/currentUserId().
 */
function canForUser(int $userId, ?string $role, string $module, string $action): bool
{
    $role = roleAlias($role); // Finance diperlakukan sebagai Accounting
    if (!$role) {
        return false;
    }
    if ($role === ROLE_SUPER_ADMIN) {
        return true;
    }

    if (permissionIsLockedModule($module)) {
        return in_array($role, permissionFileMatrix()[$module][$action] ?? [], true);
    }

    $effect = userPermissionMap($userId)["{$module}.{$action}"] ?? null;
    if ($effect === 'deny') {
        return false;
    }
    if ($effect === 'allow') {
        return true;
    }

    return in_array($role, permissionRoles($module, $action), true);
}

function canView(string $module): bool
{
    return can($module, 'view');
}

function canCreate(string $module): bool
{
    return can($module, 'create');
}

function canEdit(string $module): bool
{
    return can($module, 'edit');
}

function canDelete(string $module): bool
{
    return can($module, 'delete');
}

function canApprove(string $module): bool
{
    return can($module, 'approve');
}

function canValidate(string $module): bool
{
    return can($module, 'validate');
}

function canQuickAdd(string $module): bool
{
    return can($module, 'quick_add');
}

/**
 * Tolak akses server-side dengan 403 + catat ke activity log. Dipakai untuk
 * pembatasan yang LEBIH HALUS dari matrix module/action -- mis. row-level
 * (user hanya boleh baris Kas milik PIC terkaitnya) atau scope laporan.
 * Selalu berhenti (exit) setelah dipanggil.
 */
function denyAccess(string $reason = 'Akses ditolak'): void
{
    $module = $_GET['module'] ?? '-';
    $action = $_GET['action'] ?? '-';
    if (class_exists('ActivityLog')) {
        (new ActivityLog())->log(
            currentUserId(),
            $module,
            'access_denied',
            "{$reason} (module={$module}&action={$action}, role=" . (currentUserRole() ?? '-') . ')'
        );
    }
    http_response_code(403);
    require ROOT_PATH . '/app/views/errors/403.php';
    exit;
}
