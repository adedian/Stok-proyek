<?php
/**
 * Matrix RBAC terpusat: module => action => daftar role_slug yang diizinkan.
 * Satu-satunya sumber kebenaran untuk hak akses -- dipakai oleh Middleware
 * (gate server-side), permission_helper (tampilkan/sembunyikan UI), dan
 * sidebar (menu mana yang muncul). Ubah aturan akses cukup di file ini.
 *
 * ================= REVISI 9 (2026-08-28) =================
 * Role baru menggantikan Finance/Gudang:
 *   super_admin     (SA) -- akses tertinggi, semua modul & aksi.
 *   purchase        (PU) -- PO, Penerimaan, Pengeluaran, Invoice Keluar, Kas (PIC terkait).
 *   accounting      (AC) -- SEMUA menu, View + Create + Edit. TIDAK PERNAH Delete.
 *   pic_project     (PP) -- Penerimaan, Pengeluaran, Kas (PIC terkait), Validasi, Laporan Kartu Stok.
 *   admin_project   (AP) -- Penerimaan, Pengeluaran, Kas (PIC terkait).
 *   project_manager (PM) -- Penerimaan, Pengeluaran, Kas (semua project), Validasi,
 *                            Laporan Kartu Stok. VIEW ONLY (tidak ada create/edit/delete).
 *
 * Dua aturan menyeluruh yang dijaga lewat matrix ini:
 *   - 'accounting' TIDAK PERNAH muncul di action delete/force_delete/delete_stock.
 *   - 'project_manager' TIDAK PERNAH muncul di action create/edit/delete/validate/restore.
 *
 * Visibilitas Kas per-PIC (Purchase/PIC Project/Admin Project hanya lihat Kas
 * milik PIC terkaitnya) BUKAN di file ini -- ditegakkan server-side di
 * CashController lewat mapping user_pic_assignments. File ini hanya menentukan
 * "boleh buka modul Kas / boleh membuat baris Kas" pada level modul.
 */

return [
    // 'view' = Dashboard LENGKAP (peringatan, KPI, grafik, aktivitas, Pusat Informasi, Kalender Pembayaran).
    // 'view_basic' = Dashboard RINGKAS: hanya Pusat Informasi + Kalender Pembayaran Project (mis. role Staff; migrasi 2026_12_16_d).
    // Akun dengan 'view' selalu memakai tampilan lengkap; 'view_basic' hanya berlaku bila tak punya 'view'.
    'dashboard' => [
        'view'       => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER],
        'view_basic' => [ROLE_SUPER_ADMIN, ROLE_STAFF],
    ],

    // Pengaturan akun MILIK SENDIRI -- setiap role yang login boleh akses.
    // AccountController hanya mengecek 'view' (halaman "Akun Saya" -- ubah
    // profil/password sendiri). Tidak ada action 'edit' terpisah.
    'account' => [
        'view' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER, ROLE_STAFF],
    ],

    // Langganan Web Push MILIK PERANGKAT SENDIRI -- sama polanya seperti 'account'
    // (setiap role yang login boleh atur notifikasi push di HP/browsernya sendiri).
    'push' => [
        'view' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER, ROLE_STAFF],
    ],

    'purchase_order' => [
        // Project Manager SENGAJA tidak lagi punya akses PO (Revisi 2026-09-09) --
        // PM tidak mengurus pembelian; menu PO disembunyikan untuk role ini.
        'view'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
        'create' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
        'delete' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE],
        // Setujui PO (kunci status/data -- lihat PurchaseOrderController::approve()
        // & assertApprovalLock()). Default hanya Super Admin -- bisa diperluas
        // lewat Hak Akses (Pengaturan Sistem) kalau dibutuhkan.
        'approve' => [ROLE_SUPER_ADMIN],
    ],

    'payment' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete' => [ROLE_SUPER_ADMIN],
    ],

    'goods_receipt' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER],
        'create' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        'delete' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE],
        // Terima barang dari SEMUA PO (tanpa harus ditunjuk sebagai Penerima Barang di PO-nya).
        // Default HANYA Super Admin; akun Nissa diberi PER AKUN lewat user_permissions --
        // migrasi 2026_11_06_goods_receipt_receive_any_nissa.php.
        'receive_any' => [ROLE_SUPER_ADMIN],
    ],

    'validation' => [
        'view'     => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_PROJECT_MANAGER],
        'validate' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT],
        // Validasi MANDIRI khusus barang Jenis Stok "Stok Lampu" pada penerimaan yang
        // diinput/diterima user itu sendiri (lihat GoodsReceiptItem::canSelfValidateLamp()).
        // SENGAJA tidak diberikan ke role mana pun selain Super Admin: dipasang PER AKUN
        // (akun Nissa) lewat user_permissions -- migrasi 2026_10_12_validation_lamp_nissa.php.
        'validate_lamp' => [ROLE_SUPER_ADMIN],
    ],

    'stock_out' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER],
        'create' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        'delete' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE],
        // Menerima mutasi barang antar gudang (Dalam Perjalanan -> Diterima): ikut role yang boleh menambah.
        'receive_transfer' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
    ],

    // Validasi Pengeluaran Barang -- SENGAJA cuma Super Admin di sini (tidak
    // ada role lain yang cocok: pemilik/"Gusti" bukan sebuah role, tapi SATU
    // user tertentu). Beri akses ke user itu lewat override per-user (User
    // Management > user terkait > Hak Akses), BUKAN dengan menambah role di
    // sini atau hardcode nama di controller -- permission_helper.php sudah
    // mendukung override allow per-user di atas matrix role ini.
    'stock_out_validation' => [
        'view'     => [ROLE_SUPER_ADMIN],
        'validate' => [ROLE_SUPER_ADMIN],
    ],

    'inventory' => [
        'view'     => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'complete' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete'   => [ROLE_SUPER_ADMIN], // hapus stock opname (draft)
        // Hapus baris kartu stok (Stok Barang) -- SENGAJA khusus Super Admin.
        'delete_stock' => [ROLE_SUPER_ADMIN],
    ],

    // Pembelian lapangan: Purchase & Accounting boleh catat, hanya hapus dibatasi.
    'offline_purchase' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PROJECT_MANAGER],
        'create' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
        'delete' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE],
    ],

    // 'view' = boleh buka modul Laporan sama sekali. Pembatasan granular
    // (role project/admin_project HANYA boleh Laporan Kartu Stok) ada di
    // ReportController::guardReportScope() -- SEMUA role aktif disertakan di
    // sini supaya Laporan Stok Barang bisa dibuka siapa saja yang sudah login
    // (revisi 2026-09-29); guardReportScope()/availableReports() otomatis
    // membatasi role di luar [super_admin,purchase,accounting] HANYA ke kartu
    // Stok Barang, jadi menambah role di sini tidak membuka laporan lain.
    'report' => [
        'view' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_PROJECT_MANAGER, ROLE_ADMIN_PROJECT],
        // Boleh melihat kolom HARGA di Laporan Stok Barang (Cetak/Export) +
        // memilih toggle Tampilkan/Tanpa harga. Role lain: output selalu tanpa harga.
        'stock_price' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        // Boleh membuka "Laporan Stok Barang" TANPA harus punya akses modul
        // Stok & Opname (inventory.view). Dipakai tim Purchase: lihat kartu stok
        // saja, output SELALU tanpa harga (stock_price di atas tetap SA & AC).
        // Role project & Accounting sudah dapat lewat jalur lain -- didaftarkan
        // di sini juga supaya matrix Hak Akses menampilkan kondisi sebenarnya.
        'stock_report' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_PROJECT_MANAGER, ROLE_ADMIN_PROJECT],
    ],

    // Tutup Bulan (Laporan -> Tutup Bulan) -- SUPER ADMIN ONLY, terkunci
    // (lihat PERMISSION_LOCKED_MODULES). Role lain tidak boleh menutup/membuka periode.
    'period_lock' => [
        'view'   => [ROLE_SUPER_ADMIN],
        'close'  => [ROLE_SUPER_ADMIN],
        'reopen' => [ROLE_SUPER_ADMIN],
    ],

    // Manajemen user -- khusus Super Admin. Tidak ada 'delete'.
    'user' => [
        'view'   => [ROLE_SUPER_ADMIN],
        'create' => [ROLE_SUPER_ADMIN],
        'edit'   => [ROLE_SUPER_ADMIN],
        'delete' => [ROLE_SUPER_ADMIN],
    ],

    // ================= Master Data =================
    // Accounting ditambahkan (Revisi Kas/Bank) supaya bisa membuka hub Master
    // Data untuk mengelola Kategori Kas/Master Bank/Master Rekening (submodul
    // yang memang sudah/akan mengizinkan Accounting) -- hub ini SEKARANG
    // menyaring kartu submodul sesuai can() masing-masing (lihat
    // app/views/master_data/index.php), jadi Accounting tidak melihat
    // submodul lain (Supplier/Client/dst) yang tetap Super Admin-only.
    'master_data' => [
        'view' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
    ],

    'master_kode' => [
        'view' => [ROLE_SUPER_ADMIN],
        'edit' => [ROLE_SUPER_ADMIN],
    ],

    // Accounting: FULL ACCESS Master Data (view/create/edit) -- revisi
    // 2026-09-29. TIDAK termasuk delete (aturan global "accounting tidak
    // pernah delete" tetap berlaku) dan TIDAK dibatasi per-project (akses
    // global, sama seperti Super Admin melihatnya).
    'supplier' => [
        'view'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create'    => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete'    => [ROLE_SUPER_ADMIN],
        'quick_add' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
    ],

    'project' => [
        'view'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create'    => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete'    => [ROLE_SUPER_ADMIN],
        // Tambah Project Cepat (tombol "+" di form transaksi) -- Super Admin saja;
        // Nissa diberi per akun lewat user_permissions (migrasi 2026_11_07).
        'quick_add' => [ROLE_SUPER_ADMIN],
        // Atur Project <-> User (siapa boleh membuka Kas project ini lewat
        // gerbang Project+Password). Sensitif -> Super Admin saja. TIDAK
        // termasuk full-access Master Data Accounting -- ini soal akses Kas,
        // beda konteks (lihat instruksi "jangan ubah akses Kas").
        'manage_access' => [ROLE_SUPER_ADMIN],
    ],

    'client' => [
        'view'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create'    => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete'    => [ROLE_SUPER_ADMIN],
        'quick_add' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
    ],

    // Invoice Keluar (AR/Sales Invoice) -- HME menagih ke client.
    // Project Manager SENGAJA tidak punya akses (Revisi 2026-09-09) -- PM tidak
    // mengurus penagihan; menu Invoice Keluar disembunyikan untuk role ini.
    'sales_invoice' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
        'create' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
        'delete' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE],
    ],

    // Surat Jalan -- dibuat dari baris Pengeluaran Barang, ikut role 'stock_out'.
    'delivery_note' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER],
        'create' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        // Edit Surat Jalan (menu Aksi di Pengeluaran Barang): default HANYA Super Admin;
        // akun Nissa diberi PER AKUN lewat user_permissions -- migrasi 2026_10_31_delivery_note_edit_nissa.php.
        'edit'   => [ROLE_SUPER_ADMIN],
        'delete' => [ROLE_SUPER_ADMIN],
    ],

    // Order Penjualan -- pesanan customer berdasarkan PO Customer.
    //   Purchase  : input/ubah/batalkan order, lihat stok & kekurangan (view/create/edit/cancel).
    //   Accounting: periksa stok & PROSES pemenuhan (potong stok lewat Pengeluaran Barang),
    //               terbitkan Invoice Keluar & Surat Jalan dari order ('process').
    //   Super Admin: semua, termasuk 'reverse' (koreksi/pembatalan pemenuhan yang sudah dikeluarkan).
    // Purchase SENGAJA tidak punya 'process' -- penerbitan dokumen & pengeluaran stok urusan Accounting.
    'sales_order' => [
        'view'    => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
        'create'  => [ROLE_SUPER_ADMIN, ROLE_PURCHASE],
        'edit'    => [ROLE_SUPER_ADMIN, ROLE_PURCHASE],
        'cancel'  => [ROLE_SUPER_ADMIN, ROLE_PURCHASE],
        'process' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'reverse' => [ROLE_SUPER_ADMIN],
        'print'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
    ],

    // Tanda Terima (tanda terima penagihan) -- mengemas beberapa Invoice Keluar.
    'collection_receipt' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
        'create' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
        'delete' => [ROLE_SUPER_ADMIN],
    ],

    // Form -- satu menu, beberapa jenis form (Pengiriman Dokumen, Kwitansi, Order Form, Pengajuan Bon Sementara)
    // yang dicetak dari isian. Modul mandiri (tanpa efek ke stok/kas/PO/invoice), jadi dibuka ke semua role
    // untuk lihat/buat/ubah/cetak; hapus (ke Tempat Sampah) khusus Super Admin. Bisa diubah di Hak Akses.
    'form' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER, ROLE_STAFF],
        'create' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER, ROLE_STAFF],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER, ROLE_STAFF],
        'delete' => [ROLE_SUPER_ADMIN],
        // view_all = lihat form SEMUA pembuat. Tanpa izin ini user hanya melihat/ubah/cetak form buatannya sendiri.
        // Hanya Super Admin + akun Nissa & Purwati (izin per akun, migrasi 2026_12_17_a) -- role lain TIDAK.
        'view_all' => [ROLE_SUPER_ADMIN],
    ],

    // ================= KAS (Revisi 9) =================
    // 'view'   -> boleh buka modul Kas (isi list dibatasi per-PIC di controller).
    // 'delete' -> Accounting & Project Manager SENGAJA tidak ada. Purchase/PIC
    //             Project/Admin Project hanya bisa hapus baris PIC terkaitnya
    //             (dicek assertCanTouch() di CashController). Hapus = soft-delete
    //             (masuk Trash), restore/permanent tetap di modul Trash (Super Admin).
    'cash' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER],
        'create' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        // Edit & hapus transaksi Kas: Super Admin, Accounting, tim Purchase, dan
        // tim Project (PIC Project & Admin Project) -- ter-scope PIC-nya sendiri.
        // Project Manager: lihat saja. Transaksi/edit/hapus di BULAN YANG SUDAH
        // DITUTUP tetap ditolak untuk semua (assertPeriodOpen di CashController).
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING, ROLE_PURCHASE, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        'delete' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING, ROLE_PURCHASE, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        // Kartu saldo Kas di halaman utama Kas. Super Admin & Accounting melihat
        // SEMUA divisi + Total Saldo. Purchase / PIC Project / Admin Project /
        // Project Manager melihat HANYA saldo divisi mereka sendiri (mis.
        // Purchase -> "Saldo Kas Purchase", role project -> "Saldo Kas Project").
        'view_balance' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING, ROLE_PURCHASE, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER],
        // Izin KHUSUS (scope ALL PURCHASE, bukan ALL KAS): Purchase biasa hanya Kas
        // dirinya; akun yang diberi izin ini (mis. Kepala Purchase) melihat Kas
        // SEMUA akun ber-role Purchase. Tidak diberikan ke role mana pun secara
        // default -- dipasang PER AKUN lewat Hak Akses > override user.
        'view_all_purchase' => [ROLE_SUPER_ADMIN],
        // "Cetak Terpilih" -> voucher BUKTI KAS KELUAR/MASUK (halaman Kas &
        // Laporan Kas). HANYA Super Admin & Accounting. Ditegakkan backend di
        // CashController::printVoucher() + disembunyikan di kedua view.
        'print_voucher' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
    ],

    // Master Kategori Kas -- Accounting boleh kelola (view/create/edit) tapi
    // TIDAK hapus (aturan global: Accounting no delete).
    'cash_category' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete' => [ROLE_SUPER_ADMIN],
    ],

    // Validasi Kas -- persetujuan transaksi Kas. Routing per-divisi ditegakkan
    // di CashValidationController (kasCanValidateDivision): accounting utk divisi
    // accounting, purchase utk purchase, project_manager utk project, super_admin
    // semua. pic_project & admin_project = PEMBUAT, bukan validator.
    'cash_validation' => [
        'view'     => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING, ROLE_PURCHASE, ROLE_PROJECT_MANAGER],
        'validate' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING, ROLE_PURCHASE, ROLE_PROJECT_MANAGER],
    ],

    // ================= BANK (Revisi Kas/Bank) =================
    // Modul Bank -- HANYA Super Admin & Accounting (analog "Kas" tapi tanpa
    // gerbang Project+Password, karena Accounting sudah exempt dari gerbang itu).
    'bank' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete' => [ROLE_SUPER_ADMIN],
    ],

    // Master Bank (Master Data > Master Bank) -- sumber dropdown Bank (Loan/HR).
    'master_bank' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete' => [ROLE_SUPER_ADMIN],
        // Quick-add dari modal form Transaksi Bank -- sama dengan siapa boleh
        // membuat transaksi Bank (bank.create), supaya tidak ada yang bisa
        // tambah Master Bank lewat modal tapi tidak bisa buka form Bank-nya.
        'quick_add' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
    ],

    // Master Rekening (Master Data > Master Rekening) -- sumber dropdown
    // Rekening pada transaksi Kas. Beda konsep dari Master Bank di atas.
    'master_rekening' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete' => [ROLE_SUPER_ADMIN],
        // Quick-add dari modal form Transaksi Bank -- sama dengan siapa boleh
        // membuat transaksi Bank (bank.create).
        'quick_add' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
    ],

    // Mapping User -> PIC (menentukan siapa lihat Kas siapa). Sensitif =
    // khusus Super Admin.
    'user_pic' => [
        'view'   => [ROLE_SUPER_ADMIN],
        'create' => [ROLE_SUPER_ADMIN],
        'edit'   => [ROLE_SUPER_ADMIN],
        'delete' => [ROLE_SUPER_ADMIN],
        // quick-add PIC dari form Kas -- siapa pun yang boleh membuat Kas.
        // Non-Super Admin hanya bisa mengaitkan PIC ke akunnya sendiri
        // (dipaksa di UserPicController::quickStore()).
        'quick_add' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
    ],

    'item' => [
        'view'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create'    => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete'    => [ROLE_SUPER_ADMIN],
        'quick_add' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
    ],

    'item_category' => [
        'view'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create'    => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete'    => [ROLE_SUPER_ADMIN],
    ],

    'unit' => [
        'view'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create'    => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete'    => [ROLE_SUPER_ADMIN],
        'quick_add' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
    ],

    'warehouse' => [
        'view'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create'    => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete'    => [ROLE_SUPER_ADMIN],
        'quick_add' => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING],
    ],

    'payment_method' => [
        'view'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create'    => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'      => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete'    => [ROLE_SUPER_ADMIN],
        'quick_add' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
    ],

    'signature' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete' => [ROLE_SUPER_ADMIN],
    ],

    'dp_percentage' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete' => [ROLE_SUPER_ADMIN],
    ],

    'settings' => [
        'view' => [ROLE_SUPER_ADMIN],
        'edit' => [ROLE_SUPER_ADMIN],
    ],

    // Pusat Informasi -- pengumuman/keterangan untuk seluruh pengguna.
    // Semua role yang login boleh lihat; kelola (tambah/ubah/hapus) khusus
    // Super Admin (bisa dibuka ke role lain lewat Hak Akses kalau diperlukan
    // nanti -- modul ini SENGAJA tidak dikunci di PERMISSION_LOCKED_MODULES).
    'information' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER, ROLE_STAFF],
        'create' => [ROLE_SUPER_ADMIN],
        'edit'   => [ROLE_SUPER_ADMIN],
        'delete' => [ROLE_SUPER_ADMIN],
    ],

    // Request Budget -- pengajuan budget project (modul mandiri, tanpa efek ke PO/Kas/Stok).
    // Alur: PIC/Admin Project buat+submit -> approval (Andy/Purchase ATAU Vicky/PM) ->
    // HANYA Andy yang boleh meneruskan ke Purwati/Nissa -> selesai.
    //
    // AKSES SENGAJA TIDAK DIBERIKAN LEWAT ROLE Purchase/PM/Accounting:
    //   - role PIC Project & Admin Project : buat/edit/submit/hapus request project mereka
    //   - Vicky (PM) & Andy (Purchase)     : lewat IZIN PER AKUN (user_permissions, lihat migrasi
    //     2026_10_03_b_request_budget_account_permissions.php) -- bukan karena role-nya.
    //   - Super Admin                      : semua.
    //   forward = meneruskan ke Purwati/Nissa (default hanya Super Admin + akun Andy).
    //   view_all = lihat semua project. admin_delete = hapus administratif (khusus Super Admin).
    'request_budget' => [
        'view'         => [ROLE_SUPER_ADMIN, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        'create'       => [ROLE_SUPER_ADMIN, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        'edit'         => [ROLE_SUPER_ADMIN, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        'delete'       => [ROLE_SUPER_ADMIN, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        'submit'       => [ROLE_SUPER_ADMIN, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        'approve'      => [ROLE_SUPER_ADMIN],
        'reject'       => [ROLE_SUPER_ADMIN],
        // purchase_process = tambah PO/Invoice/dokumen pendukung + tandai 'dilengkapi' (Andy/Super Admin).
        'purchase_process' => [ROLE_SUPER_ADMIN],
        'forward'      => [ROLE_SUPER_ADMIN],
        'complete'     => [ROLE_SUPER_ADMIN],
        'view_all'     => [ROLE_SUPER_ADMIN],
        'print'        => [ROLE_SUPER_ADMIN, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT],
        'admin_delete' => [ROLE_SUPER_ADMIN],
    ],

    // Request PO -- permintaan pembuatan PO (modul MANDIRI, tidak terhubung ke Request Budget/PO/Invoice/Kas).
    // Dibuat Purchase -> Menunggu Approval -> Disetujui/Ditolak oleh Andy -> selesai (STOP).
    // approve/reject SENGAJA hanya Super Admin lewat role: akun Andy mendapat izin approve/reject
    // PER AKUN (user_permissions, lihat migrasi 2026_10_06_b_request_po_permissions.php),
    // supaya Purchase lain tidak ikut bisa menyetujui. Role selain Purchase: tidak ada akses.
    'request_po' => [
        'view'    => [ROLE_SUPER_ADMIN, ROLE_PURCHASE],
        'create'  => [ROLE_SUPER_ADMIN, ROLE_PURCHASE],
        'edit'    => [ROLE_SUPER_ADMIN, ROLE_PURCHASE],
        'delete'  => [ROLE_SUPER_ADMIN, ROLE_PURCHASE],
        'submit'  => [ROLE_SUPER_ADMIN, ROLE_PURCHASE],
        'approve' => [ROLE_SUPER_ADMIN],
        'reject'  => [ROLE_SUPER_ADMIN],
    ],

    // Laporan Request Budget (menu Laporan) -- BUKAN bagian akses Request Budget biasa.
    // Hanya Accounting & Super Admin; hanya MELIHAT/cetak/export, tanpa hak mengubah workflow.
    'request_budget_report' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'print'  => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'export' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
    ],

    // Pengajuan Budget (Permintaan Otorisasi) -- daftar rencana pembayaran lintas rekening sumber
    // (Master Bank), modul MANDIRI (tidak menyentuh transaksi Bank/Kas/PO; saldo hanya dibaca).
    // AKSES SENGAJA TIDAK DIBERIKAN LEWAT ROLE: hanya akun Purwati & Nissa lewat IZIN PER AKUN
    // (user_permissions, lihat migrasi 2026_11_16_b_pengajuan_budget_permissions.php) -- role
    // Accounting/Finance lain (mis. akun "accounting") TIDAK ikut. Super Admin: semua.
    //   realize = tandai Direalisasikan (setelah itu pengajuan terkunci, tidak bisa dihapus/dibatalkan).
    //   cancel  = batalkan pengajuan (Draft/Diajukan) -- tetap tercatat di histori.
    'pengajuan_budget' => [
        'view'    => [ROLE_SUPER_ADMIN],
        'create'  => [ROLE_SUPER_ADMIN],
        'edit'    => [ROLE_SUPER_ADMIN],
        'delete'  => [ROLE_SUPER_ADMIN],
        'submit'  => [ROLE_SUPER_ADMIN],
        'realize' => [ROLE_SUPER_ADMIN],
        'cancel'  => [ROLE_SUPER_ADMIN],
        // Tombol "+" Tambah Cepat (Rekening Sumber, Rekening Tujuan, Kategori, Project) di form Pengajuan.
        // Per akun: Purwati & Nissa (migrasi 2026_11_26_a). Dipakai lewat Middleware::viaPengajuanQuickAdd().
        'quick_add' => [ROLE_SUPER_ADMIN],
    ],

    // Laporan Pengajuan Budget (Permintaan Otorisasi) -- akses sama: Purwati & Nissa saja.
    'pengajuan_budget_report' => [
        'view'   => [ROLE_SUPER_ADMIN],
        'print'  => [ROLE_SUPER_ADMIN],
        'export' => [ROLE_SUPER_ADMIN],
        // Edit saldo bank MANUAL (catatan terpisah dari ledger Kas/Bank, ada audit trail). Per akun: Purwati & Nissa.
        'edit_saldo' => [ROLE_SUPER_ADMIN],
    ],

    // Reimbursement (Laporan Biaya Reimburse) -- SEMUA akun boleh membuat & melihat pengajuannya SENDIRI.
    //   view_all = lihat seluruh pengajuan, review = periksa (Setujui/Tolak) lalu diteruskan ke Pengajuan Budget.
    //   view_all & review HANYA akun Nissa & Purwati (izin per akun, migrasi 2026_11_27_b) + Super Admin.
    //   edit/submit hanya berlaku untuk pengajuan milik sendiri yang masih Draft (ditegakkan di controller).
    'reimbursement' => [
        'view'     => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER, ROLE_STAFF],
        'create'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER, ROLE_STAFF],
        'edit'     => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER, ROLE_STAFF],
        'submit'   => [ROLE_SUPER_ADMIN, ROLE_PURCHASE, ROLE_ACCOUNTING, ROLE_PIC_PROJECT, ROLE_ADMIN_PROJECT, ROLE_PROJECT_MANAGER, ROLE_STAFF],
        'view_all' => [ROLE_SUPER_ADMIN],
        'review'   => [ROLE_SUPER_ADMIN],
        'delete'   => [ROLE_SUPER_ADMIN],
    ],

    // Pengajuan Fee -- modul MANDIRI (tanpa hubungan ke Pengajuan Budget). Alur: Dibuat -> Diajukan -> Diperiksa -> Disetujui/Ditolak.
    // Akses HANYA lewat izin per akun (migrasi 2026_11_27_b): Nissa = buat/ubah/ajukan, Purwati = periksa;
    // 'approve' (Disetujui) default Super Admin -- beri ke akun penyetuju lewat Hak Akses.
    'pengajuan_fee' => [
        'view'    => [ROLE_SUPER_ADMIN],
        'create'  => [ROLE_SUPER_ADMIN],
        'edit'    => [ROLE_SUPER_ADMIN],
        'submit'  => [ROLE_SUPER_ADMIN],
        'check'   => [ROLE_SUPER_ADMIN],
        'approve' => [ROLE_SUPER_ADMIN],
        'delete'  => [ROLE_SUPER_ADMIN],
    ],

    // Rekap PPN -- register faktur pajak PPN Masukan + PPN Keluaran dalam satu menu (acuan: sheet "PPN Masukan" & "PPN Keluaran").
    // Modul MANDIRI (diisi manual; "Tarik dari Invoice Keluar" hanya MEMBACA invoice). Akses:
    // HANYA Super Admin + akun Nissa & Purwati (izin per akun, migrasi 2026_11_29_b) -- tidak ada role yang otomatis
    // punya akses (Accounting & Direktur juga tidak). 'quick_add' = baris "+ Tambah baru" di dropdown Customer/Vendor/Project
    // (dipakai lewat Middleware::viaPengajuanQuickAdd, penanda _via=rekap_ppn).
    'rekap_ppn' => [
        'view'      => [ROLE_SUPER_ADMIN],
        'create'    => [ROLE_SUPER_ADMIN],
        'edit'      => [ROLE_SUPER_ADMIN],
        'delete'    => [ROLE_SUPER_ADMIN],
        'export'    => [ROLE_SUPER_ADMIN],
        'quick_add' => [ROLE_SUPER_ADMIN],
    ],

    // Kalender Pembayaran Project -- tabel project x bulan berisi PERSENTASE pembayaran (modul mandiri; tidak mengubah
    // Pembayaran PO/Invoice, laporan, maupun Master Project). Akses (lihat, catat pembayaran, ubah) HANYA Super Admin +
    // akun Nissa & Purwati (izin per akun, migrasi 2026_12_16_c) -- tidak ada role yang otomatis punya akses
    // (Accounting & Direktur juga tidak). Modul menampilkan SEMUA project (tanpa scope akses project).
    //   create = tambah project ke kalender + catat pembayaran; edit = ubah nominal kontrak & pembayaran;
    //   delete = hapus pembayaran / keluarkan project dari kalender (hanya bila tak punya riwayat pembayaran).
    'payment_calendar' => [
        'view'   => [ROLE_SUPER_ADMIN],
        'create' => [ROLE_SUPER_ADMIN],
        'edit'   => [ROLE_SUPER_ADMIN],
        'delete' => [ROLE_SUPER_ADMIN],
    ],

    // Master Rekening Tujuan (Master Data) -- penerima pembayaran untuk kolom Rekening Tujuan Pengajuan Budget.
    // Sama seperti Pengajuan Budget: akses HANYA lewat izin per akun (Purwati & Nissa) + Super Admin;
    // hapus khusus Super Admin. Lihat migrasi 2026_11_16_e_master_rekening_tujuan_permissions.php.
    'master_rekening_tujuan' => [
        'view'      => [ROLE_SUPER_ADMIN],
        'create'    => [ROLE_SUPER_ADMIN],
        'edit'      => [ROLE_SUPER_ADMIN],
        'delete'    => [ROLE_SUPER_ADMIN],
        'quick_add' => [ROLE_SUPER_ADMIN],
    ],

    // ===== KENDARAAN (modul baru, 2026-12-12) =====
    // 5 submenu = 5 modul izin supaya tiap halaman bisa dibuka/ditutup sendiri lewat Pengaturan Sistem > Hak Akses.
    // Default: Super Admin semua; Accounting lihat/tambah/ubah (tak pernah hapus); Direktur otomatis hanya-baca.
    // Role lain TIDAK punya akses sampai diberikan lewat Hak Akses (migrasi 2026_12_12_b menanam baris role_permissions).
    //   kendaraan        : Data Kendaraan (master). 'delete' = Nonaktifkan kendaraan (histori tak pernah dihapus).
    //   kendaraan_pinjam : Peminjaman + checklist serah terima. 'return' = catat pengembalian.
    //   kendaraan_aktivitas: SATU menu Aktivitas (kategori Servis / Perpanjangan Surat-Pajak / Serah Terima Surat dipilih di
    //                      dalam form Tambah Aktivitas). 'delete' = hapus lunak (histori terjaga). Menggantikan modul lama
    //                      kendaraan_servis + kendaraan_pajak (migrasi 2026_12_13_a menyalin izin lama).
    //   kendaraan_riwayat: Riwayat Aktivitas gabungan.
    //   kendaraan_laporan: Laporan Kendaraan (menu Laporan): rekap 4 menu. 'export' = Excel/PDF. Hanya-baca.
    'kendaraan' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete' => [ROLE_SUPER_ADMIN],
    ],
    'kendaraan_pinjam' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'return' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'print'  => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
    ],
    'kendaraan_aktivitas' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'create' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'edit'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'delete' => [ROLE_SUPER_ADMIN],
    ],
    'kendaraan_riwayat' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
    ],
    'kendaraan_laporan' => [
        'view'   => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
        'export' => [ROLE_SUPER_ADMIN, ROLE_ACCOUNTING],
    ],

    // Tempat Sampah -- administratif lintas modul, khusus Super Admin.
    'trash' => [
        'view'         => [ROLE_SUPER_ADMIN],
        'restore'      => [ROLE_SUPER_ADMIN],
        'force_delete' => [ROLE_SUPER_ADMIN],
    ],
];
