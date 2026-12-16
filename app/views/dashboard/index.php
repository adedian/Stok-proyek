<?php $pageTitle = 'Dashboard'; ?>

<div class="page-header d-flex justify-content-between align-items-center mb-4">
    <div class="dashboard-greeting">
        <h4 class="mb-1">Selamat datang, <?= e(currentUserName()) ?> 👋</h4>
        <p class="text-muted mb-0">Ringkasan aktivitas stok proyek hari ini.</p>
    </div>
    <span class="dashboard-date">
        <i class="bi bi-calendar3"></i> <?= e(formatTanggalLengkap()) ?>
    </span>
</div>

<?php
    // Kartu peringatan = PERSIS isi lonceng topbar. Dibangun sekali di
    // DashboardStat::activeAlerts() (difilter can(view) + toggle notifikasi +
    // count>0) lalu dipakai bersama, supaya dashboard & lonceng tak pernah beda.
    $alertCards = $alerts ?? [];
?>
<div data-rt="alerts">
<?php if (!empty($alertCards)): ?>
<div class="mb-4">
    <div class="card-section-title mb-2">Peringatan &amp; Informasi Penting</div>
    <div class="row g-3">
        <?php foreach ($alertCards as $ac): ?>
            <div class="col-md-6 col-xl-4">
                <div class="alert-card variant-<?= e($ac['variant']) ?>">
                    <div class="d-flex gap-3">
                        <span class="alert-card-icon"><i class="bi <?= e($ac['icon']) ?>"></i></span>
                        <div>
                            <div class="alert-card-title"><?= e($ac['title']) ?></div>
                            <div class="alert-card-desc"><?= e($ac['desc']) ?></div>
                        </div>
                    </div>
                    <a href="<?= e($ac['url']) ?>" class="btn btn-sm btn-outline-<?= e($ac['variant']) ?> flex-shrink-0">
                        <?= e($ac['cta']) ?>
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
</div>

<?php
    $trendDiterima = $stats['diterima_hari_ini'] <=> $stats['diterima_kemarin'];
    $trendKeluar = $stats['keluar_hari_ini'] <=> $stats['keluar_kemarin'];
    $today = date('Y-m-d');

    // Setiap KPI dirender HANYA kalau user boleh membuka halaman tujuannya
    // (can(module,'view')). Ini menutup celah lama: kartu seperti "Stok
    // Tersedia" (-> inventory, cuma SA/Accounting) atau "Total PO" tampil ke
    // semua role lalu 403 saat diklik. Backend tiap modul tetap punya gate
    // sendiri -- ini murni supaya kartunya tidak menyesatkan.
    $kpis = [];
    if (can('purchase_order', 'view')) {
        $kpis[] = ['icon' => 'bi-cart-check', 'color' => 'brand', 'label' => 'Total PO', 'value' => (int) $stats['total_po'],
            'url' => route('purchase_order')];
        // "Barang Menunggu Datang" -> daftar PO yang sudah disetujui tapi barang
        // belum lengkap datang (status approved / partial_received), BUKAN daftar
        // PO polos. Filter 'menunggu_datang' ditangani PurchaseOrder::listWithRelations().
        $kpis[] = ['icon' => 'bi-hourglass-split', 'color' => 'warning', 'label' => 'Barang Menunggu Datang', 'value' => (int) $stats['menunggu_datang'],
            'url' => route('purchase_order', 'index', ['status' => 'menunggu_datang'])];
    }
    if (can('goods_receipt', 'view')) {
        $kpis[] = ['icon' => 'bi-box-seam', 'color' => 'success', 'label' => 'Barang Diterima Hari Ini', 'value' => (int) $stats['diterima_hari_ini'], 'trend' => $trendDiterima,
            'url' => route('goods_receipt', 'index', ['date_from' => $today, 'date_to' => $today])];
    }
    if (can('stock_out', 'view')) {
        $kpis[] = ['icon' => 'bi-box-arrow-up', 'color' => 'danger', 'label' => 'Barang Keluar Hari Ini', 'value' => (int) $stats['keluar_hari_ini'], 'trend' => $trendKeluar,
            'url' => route('stock_out', 'index', ['date_from' => $today, 'date_to' => $today])];
    }
    if (can('inventory', 'view')) {
        $kpis[] = ['icon' => 'bi-clipboard-data', 'color' => 'info', 'label' => 'Stok Tersedia', 'breakdown' => $stats['stok_tersedia_per_satuan'],
            'url' => route('inventory')];
    }
    if ($notifFlags['invoice_pending'] && can('sales_invoice', 'view')) {
        $kpis[] = ['icon' => 'bi-receipt', 'color' => 'purple', 'label' => 'Invoice Belum Tertagih', 'value' => (int) $stats['invoice_pending'],
            'url' => route('sales_invoice', 'index', ['billing_status' => 'belum_tertagih'])];
    }
    if (can('request_budget', 'view')) {
        require_once ROOT_PATH . '/app/models/RequestBudget.php';
        $rbm = new RequestBudget();
        $rbScope = $rbm->scopeForCurrentUser();
        $kpis[] = ['icon' => 'bi-wallet2', 'color' => 'info', 'label' => 'Request Budget', 'value' => $rbm->countVisible($rbScope),
            'url' => route('request_budget')];
        if (can('request_budget', 'approve')) {
            $kpis[] = ['icon' => 'bi-hourglass-split', 'color' => 'warning', 'label' => 'Budget Menunggu Approval', 'value' => $rbm->countByStatus(RequestBudget::PENDING_APPROVAL, $rbScope),
                'url' => route('request_budget', 'index', ['status' => RequestBudget::PENDING_APPROVAL])];
        }
    }
    if (can('offline_purchase', 'view')) {
        $kpis[] = ['icon' => 'bi-shop', 'color' => 'brand', 'label' => 'Pembelian Offline', 'value' => (int) $stats['pembelian_offline'],
            'url' => route('offline_purchase')];
    }
    if ($paymentProgress !== null && can('payment', 'view')) {
        $kpis[] = [
            'icon' => 'bi-credit-card', 'color' => 'purple', 'label' => 'Sisa Tagihan PO',
            'value' => formatRupiah($paymentProgress['remaining']),
            'percent' => $paymentProgress['percentage_text'],
            'url' => route('payment', 'summary'),
        ];
    }
?>
<div class="row g-3 mb-4" data-rt="kpis">
    <?php foreach ($kpis as $kpi): ?>
        <div class="col-sm-6 col-lg-4 col-xl-3">
            <a href="<?= e($kpi['url']) ?>" class="kpi-card text-decoration-none text-reset">
                <div class="kpi-icon <?= e($kpi['color']) ?>">
                    <i class="bi <?= e($kpi['icon']) ?>"></i>
                </div>
                <div class="kpi-label"><?= e($kpi['label']) ?></div>
                <?php if (isset($kpi['breakdown'])): ?>
                    <?php if (empty($kpi['breakdown'])): ?>
                        <div class="kpi-value">0</div>
                    <?php else: ?>
                        <div class="kpi-breakdown">
                            <?php foreach (array_slice($kpi['breakdown'], 0, 4) as $b): ?>
                                <div class="kpi-breakdown-row">
                                    <span class="kpi-breakdown-unit"><?= e($b['unit']) ?></span>
                                    <span class="kpi-breakdown-qty"><?= number_format((float) $b['total'], 0, ',', '.') ?></span>
                                </div>
                            <?php endforeach; ?>
                            <?php if (count($kpi['breakdown']) > 4): ?>
                                <div class="kpi-breakdown-more">+<?= count($kpi['breakdown']) - 4 ?> satuan lainnya</div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="kpi-value"><?= e($kpi['value']) ?></div>
                <?php endif; ?>
                <?php if (isset($kpi['trend'])): ?>
                    <?php if ($kpi['trend'] > 0): ?>
                        <span class="kpi-trend up"><i class="bi bi-arrow-up-short"></i> Naik dari kemarin</span>
                    <?php elseif ($kpi['trend'] < 0): ?>
                        <span class="kpi-trend down"><i class="bi bi-arrow-down-short"></i> Turun dari kemarin</span>
                    <?php else: ?>
                        <span class="kpi-trend flat"><i class="bi bi-dash"></i> Sama seperti kemarin</span>
                    <?php endif; ?>
                <?php elseif (isset($kpi['percent'])): ?>
                    <span class="kpi-trend flat"><i class="bi bi-percent"></i> <?= e($kpi['percent']) ?>% dari total PO sudah dibayar</span>
                <?php endif; ?>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<?php require ROOT_PATH . '/app/views/dashboard/_payment_calendar.php'; ?>

<div class="row g-3 mb-4">
    <div class="col-xl-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3 chart-header">
                    <div class="card-section-title">Grafik Aktivitas Stok</div>
                    <div class="btn-group btn-group-sm chart-period-filter" role="group">
                        <button type="button" class="btn btn-sm btn-outline-secondary active" data-period="7d">7 Hari</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-period="30d">30 Hari</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-period="month">Bulan Ini</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-period="year">Tahun Ini</button>
                    </div>
                </div>
                <canvas id="stockActivityChart"></canvas>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body" data-rt="feed">
                <div class="card-section-title mb-3">Aktivitas Terbaru</div>
                <?php if (empty($recentActivities)): ?>
                    <div class="empty-state py-4">
                        <i class="bi bi-clock-history empty-icon"></i>
                        <div class="empty-title">Belum ada aktivitas</div>
                        <div class="empty-desc mb-0">Aktivitas terbaru akan muncul di sini.</div>
                    </div>
                <?php else: ?>
                    <?php foreach ($recentActivities as $act): ?>
                        <div class="activity-feed-item">
                            <span class="activity-feed-icon">
                                <i class="bi <?= e($act['icon']) ?>"></i>
                            </span>
                            <div class="min-w-0">
                                <div class="activity-feed-text"><?= e($act['description'] ?: ($act['module'] . ' ' . $act['action'])) ?></div>
                                <div class="activity-feed-meta">
                                    <?= e($act['full_name'] ?? 'Sistem') ?> &middot; <?= e(waktuLalu($act['created_at'])) ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if (can('information', 'view') && !empty($latestInformation)): ?>
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="card-section-title mb-0">Pusat Informasi</div>
                    <a href="<?= BASE_URL ?>/information" class="small text-decoration-none">Lihat Semua <i class="bi bi-arrow-right"></i></a>
                </div>
                <div class="row g-2">
                    <?php foreach ($latestInformation as $info): ?>
                        <div class="col-md-6 col-xl-4">
                            <a href="<?= BASE_URL ?>/information/detail/<?= (int) $info['id'] ?>" class="d-block text-decoration-none text-dark p-2 rounded border h-100">
                                <div class="fw-semibold text-truncate"><?= e($info['title']) ?></div>
                                <div class="small text-muted"><?= e(Information::categoryLabel($info['category'])) ?> &middot; <?= e(formatTanggal($info['publish_date'])) ?></div>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var canvas = document.getElementById('stockActivityChart');
    if (!canvas || !window.Chart) { return; }

    var chart = new Chart(canvas, {
        type: 'line',
        data: { labels: [], datasets: [
            { label: 'PO', data: [], borderColor: '#2A5298', backgroundColor: 'rgba(42,82,152,.08)', tension: .3, fill: true },
            { label: 'Barang Diterima', data: [], borderColor: '#16A34A', backgroundColor: 'rgba(22,163,74,.08)', tension: .3, fill: true },
            { label: 'Barang Keluar', data: [], borderColor: '#DC2626', backgroundColor: 'rgba(220,38,38,.08)', tension: .3, fill: true }
        ] },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, usePointStyle: true } } }
        }
    });
    canvas.style.height = '300px';

    function loadPeriod(period, silent) {
        // silent = penyegaran otomatis (realtime): header X-Realtime agar tak memperpanjang sesi
        fetch('<?= BASE_URL ?>/index.php?module=dashboard&action=chartData&period=' + encodeURIComponent(period),
              silent ? { credentials: 'same-origin', headers: { 'X-Realtime': '1' } } : undefined)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                chart.data.labels = data.labels;
                chart.data.datasets[0].data = data.po;
                chart.data.datasets[1].data = data.diterima;
                chart.data.datasets[2].data = data.keluar;
                chart.update();
            })
            .catch(function () { if (window.notifyError) { notifyError('Gagal memuat data grafik.'); } });
    }

    var filterButtons = document.querySelectorAll('.chart-period-filter [data-period]');
    filterButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            filterButtons.forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            loadPeriod(btn.getAttribute('data-period'));
        });
    });

    loadPeriod('7d');

    // Realtime: grafik ikut diperbarui saat ada perubahan data dari user lain.
    document.addEventListener('hxs:realtime', function () {
        var active = document.querySelector('.chart-period-filter .active');
        loadPeriod(active ? active.getAttribute('data-period') : '7d', true);
    });
});
</script>
