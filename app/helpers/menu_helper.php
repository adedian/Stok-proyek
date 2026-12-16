<?php

/**
 * Struktur menu sidebar terpusat -- satu sumber kebenaran dipakai oleh
 * sidebar.php (render menu + grup) DAN header.php (breadcrumb "Grup / Halaman").
 * Role tiap menu tetap ditarik dari config/permissions.php lewat permissionRoles(),
 * sama seperti sebelumnya -- cuma sekarang didefinisikan sekali di sini.
 */
function appMenus(): array
{
    return [
        ['label' => 'Dashboard', 'module' => 'dashboard', 'icon' => 'bi-speedometer2', 'roles' => permissionRoles('dashboard', 'view'), 'active' => true, 'group' => null],
        ['label' => 'Pusat Informasi', 'module' => 'information', 'icon' => 'bi-info-circle', 'roles' => permissionRoles('information', 'view'), 'active' => true, 'group' => null],
        ['label' => 'Request PO', 'module' => 'request_po', 'icon' => 'bi-file-earmark-text', 'roles' => permissionRoles('request_po', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Purchase Order', 'module' => 'purchase_order', 'icon' => 'bi-cart-check', 'roles' => permissionRoles('purchase_order', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Pembayaran', 'module' => 'payment', 'icon' => 'bi-credit-card', 'roles' => permissionRoles('payment', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Request Budget', 'module' => 'request_budget', 'icon' => 'bi-wallet2', 'roles' => permissionRoles('request_budget', 'view'), 'active' => true, 'group' => 'Transaksi'],
        // Pengajuan Budget (Permintaan Otorisasi) -- hanya Purwati & Nissa (izin per akun) + Super Admin; tersembunyi untuk akun lain
        // lewat can(..., 'view'). Laporannya ada di menu Laporan (kartu "Pengajuan Budget").
        ['label' => 'Pengajuan Budget', 'module' => 'pengajuan_budget', 'icon' => 'bi-file-earmark-plus', 'roles' => permissionRoles('pengajuan_budget', 'view'), 'active' => true, 'group' => 'Transaksi'],
        // Reimbursement: semua akun (pengaju lihat miliknya; Nissa/Purwati periksa semua). Pengajuan Fee: izin per akun (Nissa/Purwati) + Super Admin.
        ['label' => 'Reimbursement', 'module' => 'reimbursement', 'icon' => 'bi-receipt', 'roles' => permissionRoles('reimbursement', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Pengajuan Fee', 'module' => 'pengajuan_fee', 'icon' => 'bi-percent', 'roles' => permissionRoles('pengajuan_fee', 'view'), 'active' => true, 'group' => 'Transaksi'],
        // "Bank" TIDAK lagi menu sendiri (revisi lanjutan) -- transaksi Bank
        // digabung tampil di menu Kas (CashController::index(), khusus
        // can('bank','view')). module tetap 'cash' supaya sidebar highlight benar.
        ['label' => 'Kas / Bank', 'module' => 'cash', 'icon' => 'bi-cash-coin', 'roles' => permissionRoles('cash', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Validasi Kas', 'module' => 'cash_validation', 'icon' => 'bi-cash-stack', 'roles' => permissionRoles('cash_validation', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Penerimaan Barang', 'module' => 'goods_receipt', 'icon' => 'bi-box-seam', 'roles' => permissionRoles('goods_receipt', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Validasi Barang', 'module' => 'validation', 'icon' => 'bi-check2-square', 'roles' => permissionRoles('validation', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Pengeluaran Barang', 'module' => 'stock_out', 'icon' => 'bi-box-arrow-up', 'roles' => permissionRoles('stock_out', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Validasi Pengeluaran Barang', 'module' => 'stock_out_validation', 'icon' => 'bi-patch-check', 'roles' => permissionRoles('stock_out_validation', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Stok & Opname', 'module' => 'inventory', 'icon' => 'bi-clipboard-data', 'roles' => permissionRoles('inventory', 'view'), 'active' => true, 'group' => 'Transaksi'],
        // Modul "Invoice" (AP, invoice masuk dari supplier -- InvoiceController,
        // InvoiceValidation, tabel invoices/invoice_validations) sempat cuma
        // disembunyikan dari sidebar (2026-08-24), lalu DIHAPUS TOTAL (2026-08-26,
        // sudah 0 data aktif sejak digantikan "Invoice Keluar" di bawah).
        ['label' => 'Order Penjualan', 'module' => 'sales_order', 'icon' => 'bi-bag-check', 'roles' => permissionRoles('sales_order', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Invoice Keluar', 'module' => 'sales_invoice', 'icon' => 'bi-cash-stack', 'roles' => permissionRoles('sales_invoice', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Tanda Terima', 'module' => 'collection_receipt', 'icon' => 'bi-journal-check', 'roles' => permissionRoles('collection_receipt', 'view'), 'active' => true, 'group' => 'Transaksi'],
        // Kalender Pembayaran Project: tabel project x bulan berisi PERSENTASE pembayaran (dihitung dari transaksi pembayaran).
        ['label' => 'Kalender Pembayaran Project', 'module' => 'payment_calendar', 'icon' => 'bi-calendar-check', 'roles' => permissionRoles('payment_calendar', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Form', 'module' => 'form', 'icon' => 'bi-journal-text', 'roles' => permissionRoles('form', 'view'), 'active' => true, 'group' => 'Transaksi'],
        ['label' => 'Pembelian Offline', 'module' => 'offline_purchase', 'icon' => 'bi-shop', 'roles' => permissionRoles('offline_purchase', 'view'), 'active' => true, 'group' => 'Transaksi'],
        // Kendaraan: SATU menu utama (induk, bisa dibuka-tutup) dengan 4 submenu; tiap submenu = modul izin sendiri.
        // 'group' dipakai breadcrumb ("Kendaraan / Data Kendaraan"); 'parent' = nama induk di sidebar (lihat menuParents()).
        ['label' => 'Data Kendaraan', 'module' => 'kendaraan', 'icon' => 'bi-car-front', 'roles' => permissionRoles('kendaraan', 'view'), 'active' => true, 'group' => 'Kendaraan', 'parent' => 'Kendaraan'],
        ['label' => 'Peminjaman Kendaraan', 'module' => 'kendaraan_pinjam', 'icon' => 'bi-key', 'roles' => permissionRoles('kendaraan_pinjam', 'view'), 'active' => true, 'group' => 'Kendaraan', 'parent' => 'Kendaraan'],
        // Aktivitas = SATU halaman (servis, perpanjangan surat/pajak, serah terima surat); kategori dipilih di form Tambah Aktivitas.
        ['label' => 'Aktivitas', 'module' => 'kendaraan_aktivitas', 'icon' => 'bi-activity', 'roles' => permissionRoles('kendaraan_aktivitas', 'view'), 'active' => true, 'group' => 'Kendaraan', 'parent' => 'Kendaraan'],
        ['label' => 'Riwayat Aktivitas', 'module' => 'kendaraan_riwayat', 'icon' => 'bi-clock-history', 'roles' => permissionRoles('kendaraan_riwayat', 'view'), 'active' => true, 'group' => 'Kendaraan', 'parent' => 'Kendaraan'],
        ['label' => 'Laporan', 'module' => 'report', 'icon' => 'bi-bar-chart-line', 'roles' => permissionRoles('report', 'view'), 'active' => true, 'group' => 'Laporan & Administrasi'],
        // Rekap PPN: register faktur pajak PPN Masukan + PPN Keluaran (satu menu, 2 tab + ringkasan setoran per masa).
        ['label' => 'Rekap PPN', 'module' => 'rekap_ppn', 'icon' => 'bi-percent', 'roles' => permissionRoles('rekap_ppn', 'view'), 'active' => true, 'group' => 'Laporan & Administrasi'],
        ['label' => 'User Management', 'module' => 'user', 'icon' => 'bi-people', 'roles' => permissionRoles('user', 'view'), 'active' => true, 'group' => 'Laporan & Administrasi'],
        ['label' => 'Master Data', 'module' => 'master_data', 'icon' => 'bi-database', 'roles' => permissionRoles('master_data', 'view'), 'active' => true, 'group' => 'Laporan & Administrasi'],
        ['label' => 'Tempat Sampah', 'module' => 'trash', 'icon' => 'bi-trash3', 'roles' => permissionRoles('trash', 'view'), 'active' => true, 'group' => 'Laporan & Administrasi'],
        ['label' => 'Pengaturan Sistem', 'module' => 'settings', 'icon' => 'bi-gear', 'roles' => permissionRoles('settings', 'view'), 'active' => true, 'group' => 'Laporan & Administrasi'],
    ];
}

/**
 * Menu induk sidebar: satu menu utama yang bila ditekan membuka/menutup submenu.
 * Key = nilai 'parent' pada appMenus(). Induk tampil hanya bila minimal satu submenu
 * boleh dilihat user (can(modul, 'view')).
 */
/**
 * Menu boleh tampil? Umumnya can(modul, 'view'); Dashboard juga tampil untuk akun dengan 'view_basic' (Dashboard ringkas).
 */
function menuVisible(array $menu): bool
{
    if ($menu['module'] === 'dashboard') {
        return can('dashboard', 'view') || can('dashboard', 'view_basic');
    }
    return can($menu['module'], 'view');
}

function menuParents(): array
{
    return [
        'Kendaraan' => ['icon' => 'bi-car-front-fill'],
    ];
}

/**
 * Halaman pendaratan akun yang TIDAK boleh membuka Dashboard (mis. role Staff): menu pertama di sidebar yang boleh
 * dilihat. null bila tak ada satu pun menu yang boleh dibuka.
 */
function firstAccessibleMenuModule(): ?string
{
    foreach (appMenus() as $menu) {
        if ($menu['module'] !== 'dashboard' && !empty($menu['active']) && can($menu['module'], 'view')) {
            return $menu['module'];
        }
    }
    return null;
}

function menuGroupForModule(string $module): ?string
{
    foreach (appMenus() as $menu) {
        if ($menu['module'] === $module) {
            return $menu['group'];
        }
    }
    return null;
}

function menuLabelForModule(string $module): ?string
{
    foreach (appMenus() as $menu) {
        if ($menu['module'] === $module) {
            return $menu['label'];
        }
    }
    return null;
}

/**
 * Subtitle role untuk topbar (mis. "Administrator" untuk Super Admin, "Warehouse"
 * untuk Gudang). Key-nya role_slug dari session (currentUserRole()) -- BUKAN
 * hardcode username, supaya benar-benar dinamis mengikuti siapa yang login.
 */
function roleSubtitle(?string $roleSlug): string
{
    $map = roleLabelMap();
    if ($roleSlug === ROLE_SUPER_ADMIN) {
        return 'Administrator';
    }
    return $map[$roleSlug] ?? '';
}

/**
 * Peta role_slug => label tampilan. Sumber tunggal dipakai topbar & tabel
 * matrix Permission di Pengaturan Sistem. Slug lama (finance/gudang) tetap
 * ada supaya data historis tetap terbaca kalau muncul.
 */
function roleLabelMap(): array
{
    return [
        ROLE_SUPER_ADMIN     => 'Super Admin',
        ROLE_DIREKTUR        => 'Direktur',
        ROLE_STAFF           => 'Staff',
        ROLE_PURCHASE        => 'Purchase',
        ROLE_ACCOUNTING      => 'Accounting',
        ROLE_PIC_PROJECT     => 'PIC Project',
        ROLE_ADMIN_PROJECT   => 'Admin Project',
        ROLE_PROJECT_MANAGER => 'Project Manager',
        ROLE_FINANCE         => 'Finance',
        ROLE_GUDANG          => 'Gudang (nonaktif)',
    ];
}
