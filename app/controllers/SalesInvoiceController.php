<?php
require_once ROOT_PATH . '/core/Controller.php';
require_once ROOT_PATH . '/core/Middleware.php';
require_once ROOT_PATH . '/app/models/SalesInvoice.php';
require_once ROOT_PATH . '/app/models/SalesInvoiceItem.php';
require_once ROOT_PATH . '/app/models/SalesInvoiceTerm.php';
require_once ROOT_PATH . '/app/models/Client.php';
require_once ROOT_PATH . '/app/models/Project.php';
require_once ROOT_PATH . '/app/models/Signature.php';
require_once ROOT_PATH . '/app/models/Unit.php';
require_once ROOT_PATH . '/app/models/SystemSetting.php';
require_once ROOT_PATH . '/app/models/CompanyBankAccount.php';
require_once ROOT_PATH . '/app/models/ActivityLog.php';
require_once ROOT_PATH . '/app/models/Item.php';
require_once ROOT_PATH . '/app/models/ItemCategory.php';
require_once ROOT_PATH . '/app/models/User.php';
require_once ROOT_PATH . '/app/models/DeliveryNote.php';
require_once ROOT_PATH . '/app/models/SalesOrder.php';

/**
 * SalesInvoiceController -- Invoice Keluar (AR, HME menagih ke client).
 * Terpisah dari InvoiceController (AP, invoice masuk dari supplier) -- lihat
 * migration 2026_08_24_sales_invoice_delivery_receipt.sql untuk konteksnya.
 */
class SalesInvoiceController extends Controller
{
    private SalesInvoice $invoiceModel;
    private SalesInvoiceItem $itemModel;
    private SalesInvoiceTerm $termModel;
    private Client $clientModel;
    private Project $projectModel;
    private Signature $signatureModel;
    private Unit $unitModel;
    private ActivityLog $activityLog;
    private Item $itemCatalogModel;
    private ItemCategory $itemCategoryModel;
    private User $userModel;
    private DeliveryNote $deliveryNoteModel;
    private SalesOrder $orderModel;

    public function __construct()
    {
        Middleware::requirePermission('sales_invoice', 'view');

        $this->invoiceModel      = new SalesInvoice();
        $this->itemModel         = new SalesInvoiceItem();
        $this->termModel         = new SalesInvoiceTerm();
        $this->clientModel       = new Client();
        $this->projectModel      = new Project();
        $this->signatureModel    = new Signature();
        $this->unitModel         = new Unit();
        $this->activityLog       = new ActivityLog();
        $this->itemCatalogModel  = new Item();
        $this->itemCategoryModel = new ItemCategory();
        $this->userModel         = new User();
        $this->deliveryNoteModel = new DeliveryNote();
        $this->orderModel        = new SalesOrder();
    }

    public function index()
    {
        $filters = [
            'keyword'        => trim($_GET['keyword'] ?? ''),
            'client_id'      => $_GET['client_id'] ?? '',
            'invoice_type'   => $_GET['invoice_type'] ?? '',
            'document_kind'  => $_GET['document_kind'] ?? '',
            'invoice_category' => $_GET['invoice_category'] ?? '',
            'date_from'      => $_GET['date_from'] ?? '',
            'date_to'        => $_GET['date_to'] ?? '',
            'billing_status' => $_GET['billing_status'] ?? '',
        ];

        $invoices = $this->invoiceModel->listWithRelations($filters);

        $this->view('sales_invoice/list', [
            'pageTitle' => 'Invoice Keluar',
            'invoices'  => $invoices,
            'summaries' => $this->invoiceModel->itemSummaries(array_column($invoices, 'id')),
            'filters'   => $filters,
            'clients'   => $this->clientModel->activeList(),
        ]);
    }

    public function create()
    {
        Middleware::requirePermission('sales_invoice', 'create');

        $this->view('sales_invoice/form', [
            'pageTitle' => 'Tambah Invoice Keluar',
            'mode'      => 'create',
            'invoice'   => null,
            'items'     => [],
            'clients'   => $this->clientModel->activeList(),
            'projects'  => $this->projectModel->activeList(),
            'signatures' => $this->signatureModel->activeList(),
            'signerOptions' => $this->signatureModel->invoiceSignerOptions(),
            'units'     => $this->unitModel->activeList(),
            'itemCatalog'    => $this->itemCatalogModel->activeList(),
            'itemCategories' => $this->itemCategoryModel->activeList(),
            'picUsers'       => $this->userModel->activeList(),
            // Surat Jalan yang bisa diterbitkan invoice (field muncul bila Jenis Invoice = Lampu).
            'deliveryNotes'  => $this->deliveryNoteModel->eligibleForInvoice(),
            // Preview nomor otomatis per jenis (tidak menaikkan counter).
            'numberPreviews' => [
                'project' => $this->invoiceModel->previewInvoiceNumber('project'),
                'lampu'   => $this->invoiceModel->previewInvoiceNumber('lampu'),
                // Jenis Dokumen = Proforma Invoice: urutan sendiri per Jenis Invoice (ProINV / ProFKT).
                'proforma_project' => $this->invoiceModel->previewInvoiceNumber('project', null, 'proforma'),
                'proforma_lampu'   => $this->invoiceModel->previewInvoiceNumber('lampu', null, 'proforma'),
            ],
        ]);
    }

    public function store()
    {
        Middleware::requirePermission('sales_invoice', 'create');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('sales_invoice', 'create');
        }
        verifyCsrf();

        // Invoice dari Surat Jalan Order Penjualan memakai dasar NET (PPN ditambahkan di atas harga order) supaya
        // totalnya SAMA dengan Order Penjualan; invoice biasa memakai dasar bruto (lihat SalesInvoice::calculateTotals()).
        $grossBasis = !$this->deliveryNoteFromOrder();
        [$data, $items, $terms] = $this->collectInput($grossBasis);
        if (!$grossBasis) {
            $data['ppn_mode'] = SalesInvoice::PPN_TIDAK_TERMASUK;   // order selalu "harga net + PPN"; Include PPN tidak berlaku
        }
        // Perlakuan PPN wajib salah satu dari 2 pilihan; mode kosong/tidak dikenal ditolak validateInput() dengan pesan jelas.
        // "Simpan sebagai Draft" (save_mode=draft): validasi dilonggarkan & invoice belum dihitung sebagai tagihan.
        $isDraft = $this->isDraftSave();
        $errors = $this->validateInput($data, $items, $terms, null, $isDraft);

        if (!empty($errors)) {
            setFlash('error', implode(' ', $errors));
            $this->redirect('sales_invoice', 'create');
        }
        $data['status'] = $isDraft ? SalesInvoice::DRAFT : SalesInvoice::FINAL;

        assertPeriodOpen('sales_invoice', $data['invoice_date'], 'sales_invoice', 'create');
        BackDate::enforce('sales_invoice', $data['invoice_date'], null, 'sales_invoice', 'create');

        // Jenis Lampu: invoice boleh diterbitkan dari sebuah Surat Jalan (relasi + validasi barang/qty).
        $linkErrors = $this->prepareDeliveryNoteLink($data, $items);
        if (!empty($linkErrors)) {
            setFlash('error', implode(' ', $linkErrors));
            $this->redirect('sales_invoice', 'create');
        }

        // Nomor dibuat OTOMATIS SEBELUM beginTransaction() -- DocumentNumber::next() punya
        // transaction atomic sendiri (SELECT...FOR UPDATE pada counter) dan PDO tidak
        // mendukung nested transaction. Kalau insert di bawah gagal, nomor tetap terpakai
        // (gap di sequence itu wajar; duplikat yang tidak boleh).
        try {
            $invoiceNumber = $this->invoiceModel->generateUniqueInvoiceNumber($data['invoice_type'], $data['invoice_date'], $data['document_kind']);
        } catch (Throwable $e) {
            error_log('SalesInvoice generate nomor error: ' . $e->getMessage());
            setFlash('error', 'Gagal membuat nomor invoice. Silakan coba lagi.');
            $this->redirect('sales_invoice', 'create');
        }
        $data['invoice_number'] = $invoiceNumber;

        $pdo = getPDO();
        try {
            $pdo->beginTransaction();

            $this->lockAndRecheckDeliveryNoteLink($data, $items);

            $totals = $this->calculateTotals($items, $terms, $data['ppn_percent'], $data['ppn_mode'], $grossBasis);
            $data['ppn_percent'] = $totals['ppn_percent'];   // 0 untuk Termasuk PPN

            $invoiceId = $this->invoiceModel->create(array_merge($data, [
                'dpp_amount'      => $totals['dpp'],
                'price_basis'     => $totals['price_basis'],
                'subtotal'        => $totals['subtotal'],
                'dp_percentage_id' => $totals['dp_percentage_id'],
                'dp_percentage'    => $totals['dp_percentage'],
                'dp_amount'        => $totals['dp_amount'],
                'ppn_amount'       => $totals['ppn_amount'],
                'total_amount'     => $totals['total'],
                'created_by'       => currentUserId(),
            ]));

            $this->saveItems($invoiceId, $items);
            $this->saveTerms($invoiceId, $totals['terms']);

            $this->activityLog->log(currentUserId(), 'sales_invoice', 'create',
                "Invoice Keluar {$invoiceNumber} dibuat" . ($isDraft ? ' sebagai Draft' : ''));

            $pdo->commit();

            // Draft belum jadi tagihan, jadi notifikasi baru dikirim saat diterbitkan (lihat update()).
            if (!$isDraft) {
                $this->notifyInvoicePending($invoiceNumber);
            }

            setFlash('success', $isDraft
                ? "Invoice Keluar {$invoiceNumber} disimpan sebagai Draft. Lengkapi lalu simpan lewat Edit untuk menerbitkannya."
                : 'Invoice Keluar berhasil disimpan.');
            $this->redirect('sales_invoice', 'detail', ['id' => $invoiceId]);
        } catch (DomainException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', $e->getMessage());
            $this->redirect('sales_invoice', 'create');
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('SalesInvoice store error: ' . $e->getMessage());
            setFlash('error', 'Gagal menyimpan Invoice Keluar. Silakan coba lagi.');
            $this->redirect('sales_invoice', 'create');
        }
    }

    public function detail()
    {
        $id = (int) ($_GET['id'] ?? 0);
        $invoice = $this->invoiceModel->findWithRelations($id);

        if (!$invoice) {
            setFlash('error', 'Invoice Keluar tidak ditemukan.');
            $this->redirect('sales_invoice', 'index');
        }

        $this->view('sales_invoice/detail', [
            'pageTitle' => 'Detail Invoice Keluar',
            'invoice'   => $invoice,
            'items'     => $this->itemModel->itemsByInvoice($id),
            'terms'     => $this->termModel->termsByInvoice($id),
            'isBilled'  => $this->invoiceModel->isBilled($id),
            // null = boleh diedit; selain itu alasan penolakan (tombol Edit disembunyikan & pesan ditampilkan).
            'editBlock' => $this->invoiceModel->editBlock($invoice),
        ]);
    }

    public function edit()
    {
        Middleware::requirePermission('sales_invoice', 'edit');

        $id = (int) ($_GET['id'] ?? 0);
        $invoice = $this->invoiceModel->findWithRelations($id);

        if (!$invoice) {
            setFlash('error', 'Invoice Keluar tidak ditemukan.');
            $this->redirect('sales_invoice', 'index');
        }
        $this->assertEditable($invoice);

        $order = null;
        $orderLines = [];
        if (!empty($invoice['sales_order_id'])) {
            $order = $this->orderModel->find((int) $invoice['sales_order_id']);
            $orderLines = array_values($this->orderLinesForInvoice($invoice));
        }

        $this->view('sales_invoice/form', [
            'pageTitle' => 'Edit Invoice Keluar',
            'mode'      => 'edit',
            'invoice'   => $invoice,
            'order'      => $order,
            'orderLines' => $orderLines,
            'items'     => $this->itemModel->itemsByInvoice($id),
            'terms'     => $this->termModel->termsByInvoice($id),
            'clients'   => $this->clientModel->activeList(),
            'projects'  => $this->projectModel->activeList(),
            'signatures' => $this->signatureModel->activeList(),
            'signerOptions' => $this->signatureModel->invoiceSignerOptions(),
            'units'     => $this->unitModel->activeList(),
            'itemCatalog'    => $this->itemCatalogForEdit($this->itemModel->itemsByInvoice($id)),
            'itemCategories' => $this->itemCategoryModel->activeList(),
            'picUsers'       => $this->userModel->activeList(),
        ]);
    }

    public function update()
    {
        Middleware::requirePermission('sales_invoice', 'edit');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('sales_invoice', 'index');
        }
        verifyCsrf();

        $id = (int) ($_POST['id'] ?? 0);
        $existing = $this->invoiceModel->find($id);

        if (!$existing) {
            setFlash('error', 'Invoice Keluar tidak ditemukan.');
            $this->redirect('sales_invoice', 'index');
        }
        // Gerbang backend (bukan sekadar tombol disembunyikan): Draft boleh; sudah ada pembayaran / dibatalkan /
        // final dari Order Penjualan ditolak (aturan di SalesInvoice::editBlock()).
        $this->assertEditable($existing);
        $soLinked = !empty($existing['sales_order_id']);

        [$data, $items, $terms] = $this->collectInput(!$soLinked);
        // Hanya invoice yang masih Draft yang boleh disimpan sebagai Draft lagi; invoice final tidak bisa "diturunkan".
        $wasDraft = ($existing['status'] ?? SalesInvoice::FINAL) === SalesInvoice::DRAFT;
        $isDraft = $wasDraft && $this->isDraftSave();

        // Jenis Invoice (project/lampu) TIDAK BOLEH berubah lewat edit -- nomor
        // yang sudah tersimpan sudah "mengunci" kodenya (INV.HME vs FKT.HME), jadi
        // apapun yang dikirim browser diabaikan & selalu dipertahankan dari data
        // asli. Field-nya di form.php memang <select disabled> (tidak terkirim),
        // ini lapisan pertahanan kedua supaya tidak bisa dipalsukan lewat request manual.
        $data['invoice_type'] = $existing['invoice_type'];
        // Invoice yang diterbitkan dari Surat Jalan wajib tetap Invoice Barang (field di form juga dikunci).
        if (!empty($existing['delivery_note_id']) || $soLinked) {
            $data['invoice_category'] = 'barang';
        }

        if ($soLinked) {
            // Invoice dari Order Penjualan: nomor, customer & rujukan PO Customer DIPERTAHANKAN (tidak dipercaya dari browser);
            // tiap baris tetap terikat ke baris order & qty dibatasi pemenuhan.
            $order = $this->orderModel->find((int) $existing['sales_order_id']);
            $data['invoice_number']  = $existing['invoice_number'];
            $data['client_id']       = (int) $existing['client_id'];
            $data['contract_number'] = $order['po_number'] ?? $existing['contract_number'];
            $data['contract_date']   = $order['po_date'] ?? $existing['contract_date'];
            try {
                $this->applyOrderLinkToItems($existing, $items);
            } catch (DomainException $e) {
                setFlash('error', $e->getMessage());
                $this->redirect('sales_invoice', 'edit', ['id' => $id]);
            }
        } else {
            // Invoice non-Order tidak punya ikatan ke baris order.
            foreach ($items as &$itRef) {
                $itRef['sales_order_item_id'] = null;
            }
            unset($itRef);
        }

        $errors = $this->validateInput($data, $items, $terms, $id, $isDraft);

        if (!empty($errors)) {
            setFlash('error', implode(' ', $errors));
            $this->redirect('sales_invoice', 'edit', ['id' => $id]);
        }
        $data['status'] = $isDraft ? SalesInvoice::DRAFT : SalesInvoice::FINAL;

        assertPeriodOpen('sales_invoice', $existing['invoice_date'], 'sales_invoice', 'edit', ['id' => $id]);
        assertPeriodOpen('sales_invoice', $data['invoice_date'], 'sales_invoice', 'edit', ['id' => $id]);
        BackDate::enforce('sales_invoice', $data['invoice_date'], $existing['invoice_date'], 'sales_invoice', 'edit', ['id' => $id]);

        $postedVersion = is_string($_POST['row_version'] ?? null) ? (string) $_POST['row_version'] : '';

        $pdo = getPDO();
        try {
            $pdo->beginTransaction();

            // Urutan kunci SAMA dengan penerbitan/pembatalan invoice di Order Penjualan: order dulu, baru invoice
            // (cegah deadlock). Semua pemeriksaan DIULANG di bawah kunci, sehingga dua pengguna tidak bisa saling menimpa.
            if ($soLinked) {
                $this->orderModel->lockForUpdate((int) $existing['sales_order_id']);
            }
            $locked = $this->invoiceModel->lockForUpdate($id);
            if (!$locked) {
                throw new DomainException('Invoice Keluar sudah tidak ada (dibatalkan/dihapus pengguna lain).');
            }
            if ($block = $this->invoiceModel->editBlock($locked)) {
                throw new DomainException($block['title'] . '. ' . $block['message']);
            }
            if ($postedVersion === '' || $postedVersion !== (string) $locked['updated_at']) {
                throw new DomainException('Invoice ini sudah diubah oleh pengguna lain atau di tab lain sejak halaman edit dibuka. Muat ulang halaman edit lalu ulangi perubahan Anda.');
            }
            if ($soLinked) {
                $this->applyOrderLinkToItems($locked, $items); // qty dicek ulang terhadap pemenuhan terbaru
            }

            $oldItems = $this->itemModel->itemsByInvoice($id);
            // Invoice dari Order Penjualan tetap pada dasar harga NET (PPN ditambahkan), sama seperti saat diterbitkan.
            $totals = $this->calculateTotals($items, $terms, $data['ppn_percent'], $data['ppn_mode'], !$soLinked);
            $data['ppn_percent'] = $totals['ppn_percent'];   // 0 untuk Termasuk PPN

            $this->invoiceModel->updateById($id, array_merge($data, [
                'dpp_amount'       => $totals['dpp'],
                'price_basis'      => $totals['price_basis'],
                'subtotal'         => $totals['subtotal'],
                'dp_percentage_id' => $totals['dp_percentage_id'],
                'dp_percentage'    => $totals['dp_percentage'],
                'dp_amount'        => $totals['dp_amount'],
                'ppn_amount'       => $totals['ppn_amount'],
                'total_amount'     => $totals['total'],
                'updated_at'       => date('Y-m-d H:i:s'),
            ]));

            $this->itemModel->deleteByInvoice($id);
            $this->saveItems($id, $items);

            $this->termModel->deleteByInvoice($id);
            $this->saveTerms($id, $totals['terms']);

            $logMsg = $data['invoice_number'] !== $existing['invoice_number']
                ? "Invoice Keluar {$existing['invoice_number']} diperbarui (nomor diubah menjadi {$data['invoice_number']})"
                : "Invoice Keluar {$existing['invoice_number']} diperbarui";
            if ($wasDraft && !$isDraft) {
                $logMsg .= ' dan diterbitkan (Draft -> Final)';
            } elseif ($isDraft) {
                $logMsg .= ' (tetap Draft)';
            }
            $changes = $this->describeChanges($locked, $oldItems, $items, $totals);
            if ($changes !== '') {
                $logMsg .= ". Perubahan: {$changes}";
            }
            $this->activityLog->log(currentUserId(), 'sales_invoice', 'update', mb_substr($logMsg, 0, 500));
            if ($soLinked) {
                // Riwayat juga di Order Penjualan, supaya perubahan invoice terlihat dari sisi order.
                $this->orderModel->addHistory((int) $existing['sales_order_id'], currentUserId(), 'edit_invoice',
                    mb_substr("Invoice {$existing['invoice_number']} diedit"
                        . ($wasDraft && !$isDraft ? ' dan diterbitkan' : ($isDraft ? ' (Draft)' : ''))
                        . ($changes !== '' ? ". {$changes}" : ''), 0, 500));
            }

            $pdo->commit();

            // Draft baru resmi jadi tagihan saat diterbitkan -> kirim notifikasi "belum tertagih" sekarang.
            if ($wasDraft && !$isDraft) {
                $this->notifyInvoicePending($data['invoice_number']);
            }

            setFlash('success', $isDraft
                ? 'Draft Invoice Keluar berhasil disimpan.'
                : ($wasDraft ? 'Invoice Keluar berhasil diterbitkan.' : 'Invoice Keluar berhasil diperbarui.'));
            $this->redirect('sales_invoice', 'detail', ['id' => $id]);
        } catch (DomainException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', $e->getMessage());
            $this->redirect('sales_invoice', 'edit', ['id' => $id]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('SalesInvoice update error: ' . $e->getMessage());
            setFlash('error', 'Gagal memperbarui Invoice Keluar.');
            $this->redirect('sales_invoice', 'edit', ['id' => $id]);
        }
    }

    public function delete()
    {
        Middleware::requirePermission('sales_invoice', 'delete');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('sales_invoice', 'index');
        }
        verifyCsrf();

        $id = (int) ($_POST['id'] ?? 0);
        $invoice = $this->invoiceModel->find($id);

        if (!$invoice) {
            setFlash('error', 'Invoice Keluar tidak ditemukan.');
            $this->redirect('sales_invoice', 'index');
        }

        if ($this->invoiceModel->isBilled($id)) {
            setFlash('error', 'Invoice ini sudah dipakai di sebuah Tanda Terima, tidak bisa dihapus.');
            $this->redirect('sales_invoice', 'detail', ['id' => $id]);
        }

        assertPeriodOpen('sales_invoice', $invoice['invoice_date'], 'sales_invoice', 'index');
        $res = $this->deleteOneRecord($id);
        setFlash($res === true ? 'success' : 'error',
            $res === true ? 'Invoice Keluar berhasil dihapus.' : 'Gagal menghapus Invoice Keluar.');
        $this->redirect('sales_invoice', 'index');
    }

    /**
     * Hapus 1 Invoice Keluar ke Tempat Sampah. true = sukses, string = alasan skip.
     * Dipakai delete() & rangeDelete().
     */
    private function deleteOneRecord(int $id)
    {
        $invoice = $this->invoiceModel->find($id);
        if (!$invoice) {
            return 'gagal';
        }
        // Soft-delete ke Tempat Sampah aman walau Invoice sudah masuk Tanda
        // Terima / periode terkunci (cuma set deleted_at). Gerbang isBilled &
        // Tutup Bulan tetap berlaku untuk hapus per-baris lewat delete().
        try {
            $this->invoiceModel->deleteById($id);
            $this->activityLog->log(currentUserId(), 'sales_invoice', 'delete', "Invoice Keluar {$invoice['invoice_number']} dihapus");
            return true;
        } catch (Throwable $e) {
            error_log('SalesInvoice deleteOneRecord error: ' . $e->getMessage());
            return 'gagal';
        }
    }

    /** Hapus semua Invoice Keluar dalam rentang tanggal ke Tempat Sampah -- KHUSUS Super Admin. */
    public function rangeDelete()
    {
        rangeDeleteGuardSuperAdmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('sales_invoice', 'index');
        }
        verifyCsrf();

        [$from, $to] = rangeDeleteReadDates();
        if ($err = rangeDeleteValidate($from, $to)) {
            setFlash('error', $err);
            $this->redirect('sales_invoice', 'index');
        }

        $deleted = 0;
        $skipped = [];
        foreach ($this->invoiceModel->idsByDateRange('invoice_date', $from, $to) as $id) {
            $r = $this->deleteOneRecord($id);
            if ($r === true) {
                $deleted++;
            } else {
                $skipped[$r] = ($skipped[$r] ?? 0) + 1;
            }
        }

        rangeDeleteLog('sales_invoice', $from, $to, $deleted, array_sum($skipped));
        rangeDeleteFlash($deleted, $skipped);
        $this->redirect('sales_invoice', 'index');
    }

    /**
     * Cetak 1/beberapa/semua Invoice Keluar dengan template yang identik --
     * pola persis PurchaseOrderController::print() (ids[] dari GET, di-refetch
     * & divalidasi server-side, ID yang tidak ditemukan diabaikan diam-diam).
     * Tanpa ?ids= sama sekali -> "Cetak Semua" ikut filter yang aktif saat itu.
     */
    public function print()
    {
        $idsParam = $_GET['ids'] ?? [];
        if (is_string($idsParam)) {
            $idsParam = explode(',', $idsParam);
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsParam), fn($id) => $id > 0)));

        if (!empty($ids)) {
            $invoices = [];
            foreach ($ids as $id) {
                $inv = $this->invoiceModel->findWithRelations($id);
                if ($inv) {
                    $invoices[] = $inv;
                }
            }
        } else {
            // "Cetak Semua" -- tetap ikut filter tanggal/keyword aktif, BUKAN seluruh tabel.
            $filters = [
                'keyword'      => trim($_GET['keyword'] ?? ''),
                'client_id'    => $_GET['client_id'] ?? '',
                'invoice_type' => $_GET['invoice_type'] ?? '',
                'document_kind' => $_GET['document_kind'] ?? '',
                'invoice_category' => $_GET['invoice_category'] ?? '',
                'date_from'    => $_GET['date_from'] ?? '',
                'date_to'      => $_GET['date_to'] ?? '',
            ];
            $rows = $this->invoiceModel->listWithRelations($filters);
            $invoices = [];
            foreach ($rows as $row) {
                $invoices[] = $this->invoiceModel->findWithRelations((int) $row['id']);
            }
        }

        if (empty($invoices)) {
            setFlash('error', 'Tidak ada Invoice Keluar untuk dicetak.');
            $this->redirect('sales_invoice', 'index');
        }

        foreach ($invoices as &$inv) {
            $inv['items'] = $this->itemModel->itemsByInvoice((int) $inv['id']);
            $inv['terms'] = $this->termModel->termsByInvoice((int) $inv['id']);
        }

        $this->view('sales_invoice/print', [
            'pageTitle'   => 'Cetak Invoice',
            'invoices'    => $invoices,
            'company'     => (new SystemSetting())->getGroup('company'),
            'bankAccount' => (new CompanyBankAccount())->activeAccount(),
        ]);
    }

    // ================= Invoice dari Surat Jalan (jenis Lampu) =================

    /** Barang + harga + data order dari sebuah Surat Jalan (dipanggil form saat Surat Jalan dipilih). */
    public function ajaxDeliveryNote()
    {
        Middleware::requirePermission('sales_invoice', 'create');
        $id = (int) ($_GET['id'] ?? 0);
        $dn = $this->deliveryNoteModel->findForInvoice($id);
        if (!$dn || $dn['destination_type'] !== 'client' || empty($dn['client_id'])) {
            $this->json(['error' => 'Surat Jalan tidak ditemukan atau tidak berujuan Client.'], 404);
        }
        if ($used = $this->deliveryNoteModel->activeInvoice($id)) {
            $this->json(['error' => "Surat Jalan ini sudah diterbitkan invoice {$used['invoice_number']}."], 409);
        }

        $fromOrder = !empty($dn['sales_order_id']);
        $orders = new SalesOrder();
        $items = [];
        foreach ($this->deliveryNoteModel->invoiceLines($id, $fromOrder) as $l) {
            $qty = (float) $l['qty'];
            $desc = $l['item_name'];
            if ($fromOrder) {
                // Tidak boleh menagih lebih dari yang sudah dikeluarkan & belum ditagih (invoice lain dari order yang sama ikut dihitung).
                $lid = (int) $l['sales_order_item_id'];
                $qty = min($qty, round($orders->fulfilledQty($lid) - $orders->invoicedQty($lid), 2));
                if (trim((string) $l['specification']) !== '') {
                    $desc .= ' - ' . preg_replace('/\s+/', ' ', trim($l['specification']));
                }
            }
            if ($qty <= SalesOrder::EPS) {
                continue;
            }
            $items[] = [
                'item_id'             => $l['item_id'] ? (int) $l['item_id'] : null,
                'sales_order_item_id' => $l['sales_order_item_id'] ? (int) $l['sales_order_item_id'] : null,
                'description'         => mb_substr($desc, 0, 255),
                'qty'                 => round($qty, 2),
                'unit'                => $l['unit'],
                'unit_price'          => (float) $l['unit_price'],
            ];
        }
        if (!$items) {
            $this->json(['error' => 'Seluruh barang pada Surat Jalan ini sudah ditagih di invoice lain.'], 409);
        }
        $this->json([
            'delivery_note' => [
                'id'              => (int) $dn['id'],
                'delivery_number' => $dn['delivery_number'],
                'client_id'       => (int) $dn['client_id'],
                'client_name'     => $dn['client_name'],
                'from_order'      => $fromOrder,
                'order_number'    => $dn['sales_order_number'],
                'po_number'       => $dn['po_number'],
                'po_date'         => $dn['po_date'],
                'ppn_percent'     => $fromOrder ? (float) $dn['order_ppn'] : null,
            ],
            'items' => $items,
        ]);
    }

    /** Apakah Surat Jalan yang dipilih di form (jenis Lampu) berasal dari Order Penjualan -> invoice ikut terikat ke order. */
    private function deliveryNoteFromOrder(): bool
    {
        $dnId = (int) ($_POST['delivery_note_id'] ?? 0);
        if ($dnId <= 0 || ($_POST['invoice_type'] ?? '') !== 'lampu' || ($_POST['invoice_category'] ?? '') === 'jasa') {
            return false;
        }
        $dn = $this->deliveryNoteModel->findForInvoice($dnId);
        return $dn && !empty($dn['sales_order_id']);
    }

    /**
     * Validasi (sebelum transaksi) Surat Jalan yang dipilih & ubah $data/$items sesuai aturannya.
     * Surat Jalan dari Order Penjualan: invoice ikut terikat ke order (sales_order_id + sales_order_item_id), harga
     * DIAMBIL dari order (bukan dari browser), dan qty tiap barang dibatasi qty pada Surat Jalan itu.
     */
    private function prepareDeliveryNoteLink(array &$data, array &$items): array
    {
        $dnId = (int) ($_POST['delivery_note_id'] ?? 0);
        if ($data['invoice_type'] !== 'lampu' || $data['invoice_category'] === 'jasa' || $dnId <= 0) {
            foreach ($items as &$itRef) {
                $itRef['sales_order_item_id'] = null;
            }
            unset($itRef);
            return [];
        }

        $dn = $this->deliveryNoteModel->findForInvoice($dnId);
        if (!$dn || $dn['destination_type'] !== 'client' || empty($dn['client_id'])) {
            return ['Surat Jalan tidak ditemukan atau tidak berujuan Client.'];
        }
        if ((int) $dn['client_id'] !== (int) $data['client_id']) {
            return ["Client invoice harus sama dengan customer pada Surat Jalan {$dn['delivery_number']} ({$dn['client_name']})."];
        }
        if ($used = $this->deliveryNoteModel->activeInvoice($dnId)) {
            return ["Surat Jalan {$dn['delivery_number']} sudah diterbitkan invoice {$used['invoice_number']}."];
        }
        $data['delivery_note_id'] = $dnId;

        if (empty($dn['sales_order_id'])) {
            foreach ($items as &$itRef) {
                $itRef['sales_order_item_id'] = null;
            }
            unset($itRef);
            return [];
        }

        $data['sales_order_id'] = (int) $dn['sales_order_id'];
        if (empty($data['contract_number'])) {
            $data['contract_number'] = $dn['po_number'];
            $data['contract_date'] = $dn['po_date'];
        }
        $lines = [];
        foreach ($this->deliveryNoteModel->invoiceLines($dnId, true) as $l) {
            $lines[(int) $l['sales_order_item_id']] = $l;
        }
        $perLine = [];
        foreach ($items as &$it) {
            $lid = (int) ($it['sales_order_item_id'] ?? 0);
            if ($lid <= 0 || !isset($lines[$lid])) {
                return ['Invoice dari Surat Jalan Order Penjualan hanya boleh berisi barang yang ada pada Surat Jalan tersebut. Pilih ulang Surat Jalan untuk memuat barangnya.'];
            }
            $perLine[$lid] = ($perLine[$lid] ?? 0.0) + $it['qty'];
            $it['item_id'] = (int) $lines[$lid]['item_id'];
            $it['unit_price'] = (float) $lines[$lid]['unit_price'];
            $it['subtotal'] = round($it['qty'] * $it['unit_price'], 2);
        }
        unset($it);
        foreach ($perLine as $lid => $sum) {
            if ($sum > (float) $lines[$lid]['qty'] + SalesOrder::EPS) {
                return ["Qty '{$lines[$lid]['item_name']}' (" . self::fmtQty($sum) . ') melebihi qty pada Surat Jalan (' . self::fmtQty((float) $lines[$lid]['qty']) . ').'];
            }
        }
        return [];
    }

    /**
     * Di dalam transaksi: kunci Surat Jalan (dan order) lalu cek ULANG -- dua pengguna yang menerbitkan invoice dari
     * Surat Jalan yang sama / menagih barang order yang sama diserialkan, yang kedua ditolak.
     * @throws DomainException
     */
    private function lockAndRecheckDeliveryNoteLink(array $data, array $items): void
    {
        if (empty($data['delivery_note_id'])) {
            return;
        }
        $dnId = (int) $data['delivery_note_id'];
        if (!$this->deliveryNoteModel->lockForUpdate($dnId)) {
            throw new DomainException('Surat Jalan tidak ditemukan.');
        }
        if ($used = $this->deliveryNoteModel->activeInvoice($dnId)) {
            throw new DomainException("Surat Jalan ini baru saja diterbitkan invoice {$used['invoice_number']}.");
        }
        if (empty($data['sales_order_id'])) {
            return;
        }
        $orders = new SalesOrder();
        $orders->lockForUpdate((int) $data['sales_order_id']);
        $perLine = [];
        foreach ($items as $it) {
            $lid = (int) $it['sales_order_item_id'];
            $perLine[$lid] = ($perLine[$lid] ?? 0.0) + $it['qty'];
        }
        foreach ($perLine as $lid => $sum) {
            $invoiceable = round($orders->fulfilledQty($lid) - $orders->invoicedQty($lid), 2);
            if ($sum > $invoiceable + SalesOrder::EPS) {
                throw new DomainException('Qty tagihan melebihi barang yang sudah dikeluarkan dan belum ditagih di invoice lain dari order ini (tersisa ' . self::fmtQty(max(0, $invoiceable)) . ').');
            }
        }
    }

    private static function fmtQty(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',') ?: '0';
    }

    // ================= Helper privat =================

    /** $grossBasis: dasar harga bruto (Exclude PPN dibagi 1+PPN%) -- false hanya untuk invoice dari Order Penjualan. */
    private function collectInput(bool $grossBasis = true): array
    {
        $invoiceType = $_POST['invoice_type'] ?? '';

        // Tempo/Jatuh Tempo TIDAK PERNAH dipercaya dari browser -- jatuh_tempo
        // SELALU dihitung ulang di sini dari invoice_date + tempo (lihat
        // computeDueDate()), sama seperti subtotal/total di calculateTotals().
        $tempoRaw = trim((string) ($_POST['tempo'] ?? ''));
        // Hanya angka, maks 4 digit & <= INPUT_MAX_TEMPO_DAYS (cegah overflow kolom INT / tanggal 0000-00-00).
        $tempo = ($tempoRaw !== '' && ctype_digit($tempoRaw) && strlen($tempoRaw) <= 4 && (int) $tempoRaw <= INPUT_MAX_TEMPO_DAYS)
            ? (int) $tempoRaw : null;
        $invoiceDate = is_string($_POST['invoice_date'] ?? '') ? ($_POST['invoice_date'] ?? '') : '';

        $invoiceNumberRaw = $_POST['invoice_number'] ?? '';
        $data = [
            // No. Invoice diketik manual; spasi berlebih dirapikan.
            'invoice_number'   => is_string($invoiceNumberRaw) ? trim(preg_replace('/\s+/', ' ', $invoiceNumberRaw)) : '',
            'client_id'        => (int) ($_POST['client_id'] ?? 0),
            'project_id'       => !empty($_POST['project_id']) ? (int) $_POST['project_id'] : null,
            // 'project' (INV.HME) vs 'lampu' (FKT.HME) -- kini hanya pengelompokan jenis, nomor diketik manual.
            'invoice_type'     => in_array($invoiceType, ['project', 'lampu'], true) ? $invoiceType : 'project',
            // 'invoice' vs 'proforma' -- mengubah judul cetak & (saat Tambah) kode/urutan nomor otomatis (ProINV.HME / ProFKT.HME).
            'document_kind'    => (($_POST['document_kind'] ?? '') === 'proforma') ? 'proforma' : 'invoice',
            // 'barang' vs 'jasa' -- Invoice Jasa tanpa Master Barang & tanpa Surat Jalan.
            'invoice_category' => (($_POST['invoice_category'] ?? '') === 'jasa') ? 'jasa' : 'barang',
            'invoice_date'     => $invoiceDate,
            'tempo'            => $tempo,
            'jatuh_tempo'      => $this->computeDueDate($invoiceDate, $tempo),
            'contract_number'  => trim($_POST['contract_number'] ?? '') ?: null,
            'contract_date'    => trim($_POST['contract_date'] ?? '') ?: null,
            // Perlakuan PPN: hanya 'termasuk' / 'tidak_termasuk' yang diterima; selain itu '' (ditolak validateInput()).
            'ppn_mode'         => in_array($_POST['ppn_mode'] ?? '', [SalesInvoice::PPN_TERMASUK, SalesInvoice::PPN_TIDAK_TERMASUK], true) ? $_POST['ppn_mode'] : '',
            'ppn_percent'      => is_numeric($_POST['ppn_percent'] ?? null) ? (float) $_POST['ppn_percent'] : 0.0,
            'tax_invoice_number' => trim($_POST['tax_invoice_number'] ?? '') ?: null,
            'signature_id'     => !empty($_POST['signature_id']) ? (int) $_POST['signature_id'] : null,
            // Penandatangan dari dropdown (hanya Purwati / Ronny; nilai lain -> Purwati).
            'signer'           => Signature::normalizeInvoiceSigner($_POST['signer'] ?? null),
            'notes'            => trim($_POST['notes'] ?? '') ?: null,
        ];

        $items = [];
        $itemIds = $_POST['item_id'] ?? [];
        $descriptions = $_POST['description'] ?? [];
        $qtys = $_POST['qty'] ?? [];
        $units = $_POST['unit'] ?? [];
        $prices = $_POST['unit_price'] ?? [];
        $soItemIds = is_array($_POST['so_item_id'] ?? null) ? $_POST['so_item_id'] : [];

        foreach ($descriptions as $i => $description) {
            $description = trim($description);
            if ($description === '') {
                continue;
            }
            $qty = (float) ($qtys[$i] ?? 0);
            $unitPrice = parseCurrencyInput($prices[$i] ?? 0);
            $items[] = [
                // item_id opsional -- baris item invoice BOLEH dari Master Barang
                // (dropdown "Pilih dari Master Barang") ATAU jasa/deskripsi bebas
                // (banyak invoice riil sudah pakai baris jasa freetext, mis. "Jasa
                // konsultasi teknis" -- lihat migration untuk audit datanya), jadi
                // item_id TIDAK boleh diwajibkan di sini.
                'item_id'     => ($data['invoice_category'] === 'barang' && !empty($itemIds[$i])) ? (int) $itemIds[$i] : null,
                // Hanya bermakna untuk invoice dari Surat Jalan Order Penjualan (divalidasi di prepareDeliveryNoteLink()).
                'sales_order_item_id' => !empty($soItemIds[$i]) ? (int) $soItemIds[$i] : null,
                'description' => $description,
                'qty'         => $qty,
                'unit'        => trim($units[$i] ?? ''),
                'unit_price'  => $unitPrice,
                'subtotal'    => round($qty * $unitPrice, 2),
            ];
        }

        // Termin (Revisi 10 Fase 5, dropdown Preset dihapus 2026-09-29):
        // label+percentage DIPERCAYA langsung dari input user -- sama seperti
        // description/unit_price baris item di atas. dp_percentage_id TIDAK
        // PERNAH terisi lagi dari form (dropdown preset yang dulu mengisinya
        // sudah dihapus) -- kolomnya TETAP ADA di skema (additive-only, jejak
        // audit invoice lama), sekarang selalu null untuk invoice baru.
        // Jatuh Tempo tiap baris Termin BUKAN input manual -- selalu ikut
        // Jatuh Tempo utama (Tanggal Invoice + Tempo). term_due_date[] yang
        // mungkin ikut terkirim dari browser (mis. field readonly yang
        // dimanipulasi lewat DevTools) SENGAJA diabaikan total di sini, tidak
        // pernah dipercaya -- satu-satunya sumber adalah computeDueDate().
        $terms = [];
        $termLabels = $_POST['term_label'] ?? [];
        $termPercentages = $_POST['term_percentage'] ?? [];

        // Checkbox "pakai persentase" per baris (hidden term_use_pct[] = 1/0).
        // Tidak dipakai (0) -> persentase TIDAK dibaca; NOMINAL termin diketik manual (term_amount[]).
        // percentage hanya diturunkan (nominal / Jumlah) untuk validasi total <= 100%.
        $termUsePct = $_POST['term_use_pct'] ?? [];
        $termAmounts = $_POST['term_amount'] ?? [];
        $itemsSubtotal = 0.0;
        foreach ($items as $it) {
            $itemsSubtotal += $it['subtotal'];
        }

        foreach ($termLabels as $i => $label) {
            $label = trim($label);
            $usePct = (string) ($termUsePct[$i] ?? '1') !== '0';
            $amount = ($usePct || !is_scalar($termAmounts[$i] ?? null)) ? 0.0 : parseCurrencyInput($termAmounts[$i]);
            // Nominal manual = DPP; pada dasar bruto + Exclude PPN, bagiannya dari Jumlah = DPP x (1 + PPN%).
            $manualBase = ($grossBasis && $data['ppn_mode'] === SalesInvoice::PPN_TIDAK_TERMASUK) ? $amount * (1 + $data['ppn_percent'] / 100) : $amount;
            $percentage = $usePct
                ? (float) ($termPercentages[$i] ?? 0)
                : ($itemsSubtotal > 0 ? $manualBase / $itemsSubtotal * 100 : 0.0);
            if ($label === '' && $percentage <= 0 && $amount <= 0) {
                continue;
            }
            $terms[] = [
                'dp_percentage_id' => null,
                'label'            => $label !== '' ? $label : 'Termin',
                'percentage'       => $percentage,
                'use_percentage'   => $usePct ? 1 : 0,
                'amount'           => $amount,
                'due_date'         => $data['jatuh_tempo'],
            ];
        }

        return [$data, $items, $terms];
    }

    /**
     * Jatuh Tempo = Tanggal Invoice + Tempo (hari), dihitung dengan DateTime
     * (date arithmetic, bukan manipulasi string/timestamp jam) supaya aman
     * lintas bulan/tahun & tidak kena isu jam/DST. Null kalau tanggal invoice
     * belum valid atau tempo tidak diisi (tempo opsional -- lihat validasi).
     */
    private function computeDueDate(string $invoiceDate, ?int $tempoDays): ?string
    {
        if ($tempoDays === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $invoiceDate)) {
            return null;
        }
        try {
            $date = new DateTime($invoiceDate);
        } catch (Exception $e) {
            return null;
        }
        $date->modify("+{$tempoDays} days");
        return $date->format('Y-m-d');
    }

    /** Tombol "Simpan sebagai Draft" mengirim save_mode=draft; tombol "Simpan" tidak. */
    private function isDraftSave(): bool
    {
        return ($_POST['save_mode'] ?? '') === 'draft';
    }

    /**
     * Push notification (best-effort, di luar transaction) -- SETIAP invoice final
     * otomatis "belum tertagih" (belum ada Tanda Terima), jadi ini aman dipicu 1x saat
     * invoice diterbitkan (bukan berulang seperti Stok Minimum yang butuh deteksi
     * ambang batas). Penerima: yang BOLEH BUAT Tanda Terima (collection_receipt.create),
     * bukan sekadar boleh lihat Invoice.
     */
    private function notifyInvoicePending(string $invoiceNumber): void
    {
        try {
            if ((new SystemSetting())->getBool('notify_invoice_pending', true)) {
                sendPushToModuleViewers(
                    'collection_receipt',
                    'Invoice Belum Tertagih',
                    "Invoice {$invoiceNumber} baru dibuat, belum ada Tanda Terima.",
                    route('sales_invoice', 'index', ['billing_status' => 'belum_tertagih']),
                    'create'
                );
            }
        } catch (Throwable $e) {
            error_log('Push invoice_pending gagal: ' . $e->getMessage());
        }
    }

    /**
     * $draft = true (Simpan sebagai Draft): hanya Client & Tanggal yang wajib; baris item/termin
     * boleh kosong atau belum lengkap (qty, satuan, persen) -- semuanya diperiksa penuh saat diterbitkan.
     * Batas wajar angka & total persen termin TETAP berlaku supaya data draft tidak merusak kolom.
     */
    private function validateInput(array $data, array $items, array $terms, ?int $excludeId = null, bool $draft = false): array
    {
        $errors = [];

        // Tambah (store): nomor dibuat otomatis, tidak divalidasi di sini.
        // Edit (update): nomor boleh dikoreksi manual, jadi wajib diisi + unik.
        if ($excludeId !== null) {
            if ($data['invoice_number'] === '') {
                $errors[] = 'No. Invoice wajib diisi.';
            } elseif (mb_strlen($data['invoice_number']) > 50) {
                $errors[] = 'No. Invoice maksimal 50 karakter.';
            } elseif ($this->invoiceModel->numberTaken($data['invoice_number'], $excludeId)) {
                $errors[] = "No. Invoice {$data['invoice_number']} sudah dipakai invoice lain (termasuk yang ada di Tempat Sampah).";
            }
        }

        if ($data['client_id'] <= 0 || !$this->clientModel->find($data['client_id'])) {
            $errors[] = 'Client wajib dipilih.';
        }
        if (!isValidDateString($data['invoice_date'])) {
            $errors[] = 'Tanggal invoice wajib diisi dengan tanggal yang valid.';
        }
        if (!empty($data['contract_date']) && !isValidDateString($data['contract_date'])) {
            $errors[] = 'Tanggal kontrak tidak valid.';
        }
        $tempoSubmitted = is_string($_POST['tempo'] ?? '') ? trim((string) ($_POST['tempo'] ?? '')) : 'x';
        if ($tempoSubmitted !== '' && $data['tempo'] === null) {
            $errors[] = 'Tempo harus berupa angka hari (0 sampai ' . INPUT_MAX_TEMPO_DAYS . '), tanpa huruf/simbol.';
        }
        if (!in_array($data['ppn_mode'], [SalesInvoice::PPN_TERMASUK, SalesInvoice::PPN_TIDAK_TERMASUK], true)) {
            $errors[] = 'Pilih perlakuan PPN: Include PPN atau Exclude PPN.';
        } elseif ($data['ppn_mode'] === SalesInvoice::PPN_TIDAK_TERMASUK && ($data['ppn_percent'] < 0 || $data['ppn_percent'] > 100)) {
            // Persentase PPN hanya relevan (dan hanya divalidasi) bila PPN dihitung.
            $errors[] = 'PPN harus antara 0 dan 100 persen.';
        }
        if (empty($items) && !$draft) {
            $errors[] = 'Minimal 1 baris item invoice wajib diisi.';
        }
        foreach ($items as $item) {
            if ($item['qty'] <= 0 && !$draft) {
                $errors[] = 'Qty setiap baris item harus lebih dari 0.';
                break;
            }
            if ($item['unit'] === '' && !$draft) {
                $errors[] = 'Satuan setiap baris item wajib diisi.';
                break;
            }
            if ($item['qty'] < 0) {
                $errors[] = 'Qty tidak boleh negatif.';
                break;
            }
            if ($item['qty'] > INPUT_MAX_QTY || $item['unit_price'] > INPUT_MAX_PRICE || $item['subtotal'] > INPUT_MAX_LINE_TOTAL) {
                $errors[] = 'Qty/harga/total pada salah satu baris item melebihi batas wajar.';
                break;
            }
        }

        if (empty($terms) && !$draft) {
            $errors[] = 'Minimal 1 baris termin tagihan wajib diisi.';
        }
        $percentageSum = 0.0;
        foreach ($terms as $term) {
            if (isset($term['use_percentage']) && (int) $term['use_percentage'] === 0) {
                if ($term['amount'] < 0 || ($term['amount'] <= 0 && !$draft) || $term['amount'] > INPUT_MAX_LINE_TOTAL) {
                    $errors[] = 'Nominal setiap baris termin (tanpa persentase) harus lebih dari 0 dan dalam batas wajar.';
                    break;
                }
            } elseif ($term['percentage'] < 0 || ($term['percentage'] <= 0 && !$draft)) {
                $errors[] = 'Persentase setiap baris termin harus lebih dari 0%.';
                break;
            }
            $percentageSum += $term['percentage'];
        }
        if ($percentageSum > 100.01) {
            $errors[] = 'Total persentase seluruh termin tidak boleh melebihi 100%.';
        }

        return $errors;
    }

    /**
     * Gerbang edit di backend. Aturan lengkap di SalesInvoice::editBlock(): Draft tanpa pembayaran boleh diedit
     * langsung (termasuk yang berasal dari Order Penjualan); sudah ada pembayaran / dibatalkan / final dari Order ditolak.
     */
    private function assertEditable(array $invoice): void
    {
        $block = $this->invoiceModel->editBlock($invoice);
        if ($block) {
            setFlash('error', "{$block['title']}. {$block['message']}");
            $this->redirect('sales_invoice', 'detail', ['id' => (int) $invoice['id']]);
        }
    }

    /**
     * Baris Order Penjualan yang boleh ditagih invoice ini, per sales_order_item_id. Batas qty = dikeluarkan -
     * ditagih di invoice LAIN (qty invoice ini sendiri tidak dihitung dua kali); bila invoice terbit dari Surat Jalan,
     * hanya barang pada Surat Jalan itu dan qty-nya dibatasi qty Surat Jalan. Harga selalu net_price order.
     */
    private function orderLinesForInvoice(array $invoice): array
    {
        $orderId = (int) $invoice['sales_order_id'];
        $invoiceId = (int) $invoice['id'];
        $dnQty = null;
        if (!empty($invoice['delivery_note_id'])) {
            $dnQty = [];
            foreach ($this->deliveryNoteModel->invoiceLines((int) $invoice['delivery_note_id'], true) as $l) {
                $dnQty[(int) $l['sales_order_item_id']] = (float) $l['qty'];
            }
        }
        $lines = [];
        foreach ($this->orderModel->itemsRaw($orderId) as $l) {
            $lid = (int) $l['id'];
            if ($dnQty !== null && !isset($dnQty[$lid])) {
                continue;
            }
            $max = round($this->orderModel->fulfilledQty($lid) - $this->orderModel->invoicedQty($lid, $invoiceId), 2);
            if ($dnQty !== null) {
                $max = min($max, $dnQty[$lid]);
            }
            $desc = $l['item_name'] . (trim((string) ($l['specification'] ?? '')) !== '' ? ' - ' . preg_replace('/\s+/', ' ', trim($l['specification'])) : '');
            $lines[$lid] = [
                'so_item_id'  => $lid,
                'item_id'     => $l['item_id'] ? (int) $l['item_id'] : null,
                'item_name'   => $l['item_name'],
                'description' => mb_substr($desc, 0, 255),
                'unit'        => $l['unit'],
                'unit_price'  => (float) $l['net_price'],
                'max_qty'     => max(0.0, $max),
            ];
        }
        return $lines;
    }

    /**
     * Invoice dari Order Penjualan: tiap baris WAJIB tetap terikat ke baris order (sales_order_item_id), barang/satuan/harga
     * diambil dari order, dan total qty per baris order tidak boleh melebihi yang sudah dikeluarkan dan belum ditagih invoice
     * lain. Dipanggil dua kali (sebelum validasi, lalu diulang di bawah kunci transaksi).
     * @throws DomainException
     */
    private function applyOrderLinkToItems(array $invoice, array &$items): void
    {
        $lines = $this->orderLinesForInvoice($invoice);
        $perLine = [];
        foreach ($items as &$it) {
            $lid = (int) ($it['sales_order_item_id'] ?? 0);
            if ($lid <= 0 || !isset($lines[$lid])) {
                throw new DomainException("Baris '{$it['description']}' tidak terhubung ke barang pada Order Penjualan invoice ini. Tambahkan barang lewat tombol \"Tambah dari Order\".");
            }
            $it['item_id']    = $lines[$lid]['item_id'];
            $it['unit']       = $lines[$lid]['unit'];
            $it['unit_price'] = $lines[$lid]['unit_price'];
            $it['subtotal']   = round($it['qty'] * $it['unit_price'], 2);
            $perLine[$lid] = ($perLine[$lid] ?? 0.0) + $it['qty'];
        }
        unset($it);
        foreach ($perLine as $lid => $sum) {
            if ($sum > $lines[$lid]['max_qty'] + SalesOrder::EPS) {
                throw new DomainException("Qty '{$lines[$lid]['item_name']}' (" . self::fmtQty($sum) . ') melebihi barang yang sudah dikeluarkan dan belum ditagih di invoice lain (tersisa '
                    . self::fmtQty($lines[$lid]['max_qty']) . ').');
            }
        }
    }

    /** Ringkasan perubahan untuk Riwayat Aktivitas / Riwayat Order (total + baris barang yang berubah). */
    private function describeChanges(array $before, array $oldItems, array $newItems, array $totals): string
    {
        $parts = [];
        if (abs((float) $before['total_amount'] - (float) $totals['total']) > 0.004) {
            $parts[] = 'total ' . formatRupiah((float) $before['total_amount']) . ' -> ' . formatRupiah((float) $totals['total']);
        }
        $key = fn(array $r) => !empty($r['sales_order_item_id']) ? 'so' . $r['sales_order_item_id'] : 'd' . mb_strtolower(trim((string) $r['description']));
        $old = [];
        $new = [];
        $names = [];
        foreach ($oldItems as $r) {
            $old[$key($r)] = ($old[$key($r)] ?? 0.0) + (float) $r['qty'];
            $names[$key($r)] = $r['description'];
        }
        foreach ($newItems as $r) {
            $new[$key($r)] = ($new[$key($r)] ?? 0.0) + (float) $r['qty'];
            $names[$key($r)] = $r['description'];
        }
        $diffs = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $k) {
            $o = $old[$k] ?? null;
            $n = $new[$k] ?? null;
            $label = mb_substr((string) $names[$k], 0, 40);
            if ($o === null) {
                $diffs[] = "+ {$label} (" . self::fmtQty($n) . ')';
            } elseif ($n === null) {
                $diffs[] = "- {$label}";
            } elseif (abs($o - $n) > 0.004) {
                $diffs[] = "{$label}: qty " . self::fmtQty($o) . ' -> ' . self::fmtQty($n);
            }
        }
        if ($diffs) {
            $parts[] = 'barang: ' . implode('; ', array_slice($diffs, 0, 6)) . (count($diffs) > 6 ? '; dst.' : '');
        }
        return implode(', ', $parts);
    }

    /** Rumus Invoice Keluar -- lihat SalesInvoice::calculateTotals() (satu sumber, juga dipakai Order Penjualan). */
    private function calculateTotals(array $items, array $terms, float $ppnPercent, string $ppnMode, bool $grossBasis = true): array
    {
        return SalesInvoice::calculateTotals($items, $terms, $ppnPercent, $ppnMode, $grossBasis);
    }

    private function saveTerms(int $invoiceId, array $computedTerms): void
    {
        foreach ($computedTerms as $term) {
            $this->termModel->create(array_merge($term, ['sales_invoice_id' => $invoiceId]));
        }
    }

    /**
     * Katalog Barang untuk dropdown "Pilih dari Master Barang" di form Edit:
     * daftar aktif + (kalau perlu) barang yang dipakai baris invoice ini sendiri
     * walau sudah dihapus/dinonaktifkan di master -- supaya dropdown tetap
     * menampilkan barang yang sedang tersimpan tanpa memaksa user mengganti
     * pilihannya.
     */
    private function itemCatalogForEdit(array $invoiceItems): array
    {
        $active = $this->itemCatalogModel->activeList();
        $activeIds = array_map('intval', array_column($active, 'id'));

        foreach ($invoiceItems as $it) {
            $itemId = (int) ($it['item_id'] ?? 0);
            if ($itemId > 0 && !in_array($itemId, $activeIds, true)) {
                $row = $this->itemCatalogModel->findWithRelations($itemId);
                if ($row) {
                    $active[] = $row;
                    $activeIds[] = $itemId;
                }
            }
        }

        return $active;
    }

    private function saveItems(int $invoiceId, array $items): void
    {
        foreach ($items as $item) {
            $this->itemModel->create(array_merge($item, ['sales_invoice_id' => $invoiceId]));
        }
    }
}
