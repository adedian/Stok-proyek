<?php
/**
 * Dashboard -- widget "Kalender Pembayaran Project" (BACA-SAJA, tampil untuk semua user yang membuka Dashboard).
 * Hanya PERSENTASE pembayaran (heatmap per bulan + progres total); nominal kontrak/pembayaran tidak ditampilkan di sini.
 * Variabel: $payCalendar = ['years' => int[], 'rows' => [...], 'lunas' => int] (PaymentCalendar::dashboardData()).
 */
$pcw = $payCalendar ?? ['years' => [], 'rows' => [], 'lunas' => 0];
$pcwRows = $pcw['rows'];
$pcwCanOpen = can('payment_calendar', 'view');
$pcwCanAdd = can('payment_calendar', 'create');
if (!$pcwRows && !$pcwCanAdd) {
    return; // belum ada data & user tak bisa mengisi -> jangan tampilkan kartu kosong
}
$pcwNow = (int) date('Y');
$pcwMonth = (int) date('n');
$pcwYears = $pcw['years'];
$pcwActive = in_array($pcwNow, $pcwYears, true) ? $pcwNow : end($pcwYears);
$pcwLevel = function (float $v): int {
    return $v <= 10 ? 1 : ($v <= 25 ? 2 : ($v <= 50 ? 3 : ($v <= 75 ? 4 : 5)));
};
$pcwStatusClass = ['paid' => 'is-paid', 'overpaid' => 'is-over', 'partial' => 'is-partial', 'pending' => 'is-none'];
?>
<style>
    .pcw { border: 0; border-radius: var(--radius, 12px); overflow: hidden; background: var(--surface, #fff); box-shadow: 0 1px 3px rgba(20,36,59,.08); }
    .pcw-top { height: 5px; background: linear-gradient(90deg, #1E3C72, #3B69B0 55%, #16A34A); }
    .pcw-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding: 16px 20px 6px; }
    .pcw-title { display: flex; align-items: center; gap: 12px; min-width: 0; }
    .pcw-ico { width: 42px; height: 42px; flex: none; border-radius: 12px; display: grid; place-items: center; color: #fff; font-size: 1.2rem; background: linear-gradient(135deg, #1E3C72, #3B69B0); box-shadow: 0 4px 10px rgba(30,60,114,.28); }
    .pcw-title h5 { margin: 0; font-size: 1.05rem; font-weight: 700; color: var(--ink, #1c2530); }
    .pcw-title small { color: var(--ink-faint, #8b96a6); }
    .pcw-chips { display: flex; gap: 8px; flex-wrap: wrap; }
    .pcw-chip { display: inline-flex; align-items: center; gap: 6px; padding: 4px 11px; border-radius: 999px; font-size: .78rem; font-weight: 600; background: var(--brand-50, #f3f6fb); color: var(--brand-700, #1e3c72); }
    .pcw-chip.ok { background: var(--success-light, #e8f7ee); color: #15803d; }
    .pcw-years { display: flex; gap: 6px; padding: 8px 20px 0; overflow-x: auto; scrollbar-width: none; }
    .pcw-years::-webkit-scrollbar { display: none; }
    .pcw-years .nav-link { border-radius: 999px; padding: 4px 14px; font-size: .82rem; font-weight: 600; color: var(--ink-soft, #5c6779); background: var(--bg-app, #f1f4f9); white-space: nowrap; border: 0; }
    .pcw-years .nav-link.active { color: #fff; background: linear-gradient(135deg, #1E3C72, #2A5298); box-shadow: 0 3px 8px rgba(30,60,114,.3); }
    .pcw-body { padding: 10px 12px 6px; }
    .pcw-scroll { overflow: auto; max-height: 430px; border-radius: 10px; -webkit-overflow-scrolling: touch; }
    .pcw-table { width: 100%; border-collapse: separate; border-spacing: 3px; margin: 0; }
    .pcw-table th { position: sticky; top: 0; z-index: 3; background: #fff; font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: var(--ink-faint, #8b96a6); text-align: center; padding: 6px 2px; }
    .pcw-table th.is-now { color: #fff; background: #2A5298; border-radius: 8px; }
    .pcw-table th.pcw-name-h { text-align: left; left: 0; z-index: 4; padding-left: 8px; }
    .pcw-table td { text-align: center; padding: 0; }
    .pcw-name { position: sticky; left: 0; z-index: 2; background: #fff; text-align: left !important; padding: 4px 8px 4px 8px !important; min-width: 150px; max-width: 210px; box-shadow: 6px 0 6px -6px rgba(20,36,59,.18); }
    .pcw-name a, .pcw-name span.nm { display: block; font-weight: 600; font-size: .86rem; color: var(--ink, #1c2530); text-decoration: none; line-height: 1.2; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .pcw-name a:hover { color: var(--brand-600, #2a5298); }
    .pcw-name .cd { display: block; font-size: .68rem; color: var(--ink-faint, #8b96a6); }
    .pcw-cell { min-width: 40px; height: 36px; line-height: 36px; border-radius: 8px; font-size: .78rem; font-weight: 700; background: #F4F6FA; color: #C2C9D4; transition: transform .12s; }
    .pcw-cell.is-now-col { background: #EAF0FA; }
    .pcw-cell[data-lv] { cursor: default; }
    .pcw-cell[data-lv]:hover { transform: scale(1.12); position: relative; z-index: 1; box-shadow: 0 4px 10px rgba(20,36,59,.2); }
    .pcw-cell[data-lv="1"] { background: #DCE9FA; color: #1E3C72; }
    .pcw-cell[data-lv="2"] { background: #B9D3F5; color: #17325f; }
    .pcw-cell[data-lv="3"] { background: #86B0EC; color: #0f2750; }
    .pcw-cell[data-lv="4"] { background: #4F86DA; color: #fff; }
    .pcw-cell[data-lv="5"] { background: linear-gradient(135deg, #1E3C72, #2A5298); color: #fff; }
    .pcw-total { min-width: 92px; padding: 4px 8px !important; text-align: left !important; position: sticky; right: 0; z-index: 2; background: #fff; box-shadow: -6px 0 6px -6px rgba(20,36,59,.18); }
    .pcw-table th.pcw-total { z-index: 4; text-align: left; padding-left: 8px; }
    .pcw-total .tv { font-size: .8rem; font-weight: 800; color: var(--ink, #1c2530); display: flex; justify-content: space-between; align-items: center; gap: 4px; }
    .pcw-bar { height: 6px; border-radius: 999px; background: #E6EBF3; overflow: hidden; margin-top: 3px; }
    .pcw-bar > i { display: block; height: 100%; border-radius: 999px; background: linear-gradient(90deg, #3B69B0, #2A5298); }
    .is-paid .pcw-bar > i { background: linear-gradient(90deg, #22c55e, #16A34A); }
    .is-paid .tv { color: #15803d; }
    .is-over .pcw-bar > i { background: linear-gradient(90deg, #f87171, #DC2626); }
    .is-over .tv { color: #DC2626; }
    .is-none .tv { color: var(--ink-faint, #8b96a6); font-weight: 600; }
    .pcw-foot { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; padding: 8px 20px 14px; }
    .pcw-legend { display: flex; align-items: center; gap: 4px; font-size: .72rem; color: var(--ink-faint, #8b96a6); }
    .pcw-legend i { width: 18px; height: 10px; border-radius: 3px; display: inline-block; }
    .pcw-empty { text-align: center; padding: 28px 12px; color: var(--ink-faint, #8b96a6); }
    @media (max-width: 575.98px) {
        .pcw-head { padding: 14px 14px 4px; } .pcw-years { padding: 8px 14px 0; } .pcw-foot { padding: 8px 14px 12px; }
        .pcw-name { min-width: 92px; max-width: 100px; } .pcw-total { min-width: 70px; padding: 4px 5px !important; } .pcw-table { border-spacing: 2px; } .pcw-name a, .pcw-name span.nm { font-size: .78rem; }
        .pcw-cell { min-width: 40px; height: 32px; line-height: 32px; font-size: .72rem; }
        .pcw-title h5 { font-size: .98rem; }
    }
</style>

<div class="mb-4" data-rt="paycal">
    <div class="pcw">
        <div class="pcw-top"></div>
        <div class="pcw-head">
            <div class="pcw-title">
                <span class="pcw-ico"><i class="bi bi-calendar-check"></i></span>
                <div>
                    <h5>Kalender Pembayaran Project</h5>
                    <small>Persentase pembayaran per bulan terhadap nominal kontrak</small>
                </div>
            </div>
            <div class="pcw-chips">
                <span class="pcw-chip"><i class="bi bi-diagram-3"></i> <?= count($pcwRows) ?> project</span>
                <?php if ($pcw['lunas'] > 0): ?><span class="pcw-chip ok"><i class="bi bi-check-circle-fill"></i> <?= (int) $pcw['lunas'] ?> lunas</span><?php endif; ?>
            </div>
        </div>

        <?php if (!$pcwRows): ?>
            <div class="pcw-empty">
                <i class="bi bi-calendar2-plus fs-2 d-block mb-1"></i>
                Belum ada project di kalender.
                <?php if ($pcwCanAdd): ?><a href="<?= e(route('payment_calendar')) ?>">Tambah project</a><?php endif; ?>
            </div>
        <?php else: ?>
            <ul class="nav pcw-years" role="tablist">
                <?php foreach (array_reverse($pcwYears) as $y): ?>
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link <?= $y === $pcwActive ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#pcwYear<?= (int) $y ?>" role="tab"><?= (int) $y ?></button>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="pcw-body tab-content">
                <?php foreach ($pcwYears as $y): ?>
                    <div class="tab-pane fade <?= $y === $pcwActive ? 'show active' : '' ?>" id="pcwYear<?= (int) $y ?>" role="tabpanel">
                        <div class="pcw-scroll">
                            <table class="pcw-table" data-no-cards>
                                <thead>
                                    <tr>
                                        <th class="pcw-name-h">Project</th>
                                        <?php foreach (PaymentCalendar::MONTH_SHORT as $m => $label): ?>
                                            <th class="<?= $y === $pcwNow && $m === $pcwMonth ? 'is-now' : '' ?>"><?= e($label) ?></th>
                                        <?php endforeach; ?>
                                        <th class="pcw-total">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pcwRows as $r): ?>
                                        <tr>
                                            <td class="pcw-name">
                                                <?php if ($pcwCanOpen): ?>
                                                    <a href="<?= e(route('payment_calendar', 'show', ['id' => $r['id']])) ?>" title="<?= e($r['name']) ?>"><?= e($r['name']) ?></a>
                                                <?php else: ?>
                                                    <span class="nm" title="<?= e($r['name']) ?>"><?= e($r['name']) ?></span>
                                                <?php endif; ?>
                                                <span class="cd"><?= e($r['code']) ?></span>
                                            </td>
                                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                                <?php $c = $r['months'][$y][$m] ?? null; $isNowCol = $y === $pcwNow && $m === $pcwMonth; ?>
                                                <?php if ($c): ?>
                                                    <td><div class="pcw-cell" data-lv="<?= $pcwLevel((float) $c['val']) ?>" title="<?= e($r['name'] . ' - ' . PaymentCalendar::MONTH_LONG[$m] . ' ' . $y . ': ' . $c['text'] . '%') ?>"><?= e($c['text']) ?>%</div></td>
                                                <?php else: ?>
                                                    <td><div class="pcw-cell <?= $isNowCol ? 'is-now-col' : '' ?>">&middot;</div></td>
                                                <?php endif; ?>
                                            <?php endfor; ?>
                                            <td class="pcw-total <?= e($pcwStatusClass[$r['status']] ?? 'is-none') ?>">
                                                <?php if ($r['total_text'] !== ''): ?>
                                                    <div class="tv"><span><?= e($r['total_text']) ?>%</span><?php if ($r['status'] === 'paid'): ?><i class="bi bi-check-circle-fill"></i><?php elseif ($r['status'] === 'overpaid'): ?><i class="bi bi-exclamation-triangle-fill" title="Melebihi nominal kontrak"></i><?php endif; ?></div>
                                                    <div class="pcw-bar"><i style="width: <?= e(number_format(min(100, (float) $r['total_bar']), 2, '.', '')) ?>%"></i></div>
                                                <?php else: ?>
                                                    <div class="tv">-</div>
                                                    <div class="pcw-bar"></div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="pcw-foot">
                <div class="pcw-legend">
                    <span>Lebih sedikit</span>
                    <i style="background:#DCE9FA"></i><i style="background:#B9D3F5"></i><i style="background:#86B0EC"></i><i style="background:#4F86DA"></i><i style="background:#1E3C72"></i>
                    <span>Lebih banyak</span>
                </div>
                <?php if ($pcwCanOpen): ?>
                    <a href="<?= e(route('payment_calendar')) ?>" class="small text-decoration-none">Buka kalender lengkap <i class="bi bi-arrow-right"></i></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
