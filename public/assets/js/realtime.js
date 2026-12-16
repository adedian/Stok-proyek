/**
 * Realtime -- penyegaran otomatis tampilan tanpa user menekan F5.
 *
 * Hosting produksi = shared cPanel (tanpa WebSocket), jadi memakai polling ringan:
 * /realtime/poll membalas ANGKA saja (kursor activity_logs + jumlah perubahan sejak kursor).
 * Begitu ada perubahan dari siapa pun:
 *   - lonceng notifikasi diganti langsung;
 *   - mode 'dashboard' : kartu peringatan, KPI, "Aktivitas Terbaru" diganti di tempat + grafik dimuat ulang
 *                        (lewat event `hxs:realtime`, didengar dashboard/index.php);
 *   - mode 'page'      : isi halaman diambil ulang di belakang layar & dibandingkan "sidik jari"-nya;
 *                        kalau berbeda -> halaman dimuat ulang OTOMATIS saat user sedang diam
 *                        (tak ada modal/dropdown/isian yang belum disimpan), posisi scroll dipulihkan;
 *                        kalau user sedang sibuk -> muncul pil "Data baru tersedia · Perbarui";
 *   - mode 'none'      : form tambah/ubah, cetak, dll -- tidak pernah disentuh (hanya lonceng).
 *
 * Aturan keselamatan:
 *   - semua permintaan membawa header X-Realtime: server TIDAK memperpanjang sesi & TIDAK mencatat log,
 *     jadi tab yang dibiarkan terbuka tetap kena batas idle & tak terjadi loop log->poll->log;
 *   - muat-ulang otomatis hanya jika user berinteraksi <= 5 menit terakhir;
 *   - polling berhenti saat tab tersembunyi dan berhenti total saat sesi berakhir (401).
 */
(function () {
    'use strict';

    var cfg = window.HXS_RT;
    if (!cfg || !cfg.url || !window.fetch) { return; }

    var BASE_MS = 8000;           // jeda polling saat user aktif
    var IDLE_MS = 30000;          // jeda polling saat user tak berinteraksi > PRESENCE_MS
    var MAX_MS = 60000;           // batas backoff saat error
    var PRESENCE_MS = 5 * 60000;  // user dianggap "ada" bila berinteraksi dalam rentang ini
    var QUIET_MS = 3000;          // diam minimal sebelum muat-ulang otomatis
    var BELL_EVERY_MS = 60000;    // lonceng disegarkan berkala walau tak ada perubahan (mis. stok menipis)
    var MIN_RELOAD_GAP = 15000;   // jarak minimal antar muat-ulang otomatis
    var SCROLL_KEY = 'hxs_rt_scroll';

    var cursor = Number(cfg.cursor) || 0;
    var pageSig = String(cfg.sig || '');
    var failures = 0;
    var stopped = false;
    var inflight = false;
    var timer = null;
    var lastBellAt = Date.now();
    var lastBellCount = null;
    var lastInteract = Date.now();
    var lastReloadAt = 0;
    var pending = false;          // ada versi halaman yang lebih baru, belum dimuat
    var recheck = false;          // pengecekan sebelumnya gagal -> ulangi di poll berikutnya
    var pill = null;
    var live = null;

    /* ---------- util ---------- */

    function now() { return Date.now(); }

    function withQuery(url, query) {
        return url + (url.indexOf('?') === -1 ? '?' : '&') + query;
    }

    function rtFetch(url, opts) {
        opts = opts || {};
        opts.credentials = 'same-origin';
        opts.cache = 'no-store';
        opts.headers = Object.assign({ 'X-Realtime': '1' }, opts.headers || {});
        return fetch(url, opts);
    }

    function setState(state, title) {
        if (!live) { return; }
        live.setAttribute('data-state', state);
        live.title = title || '';
        var t = live.querySelector('.rt-live-text');
        if (t) { t.textContent = state === 'ok' ? 'LIVE' : (state === 'expired' ? 'Sesi habis' : 'Offline'); }
    }

    function toast(text) {
        var old = document.getElementById('rtToast');
        if (old) { old.remove(); }
        var el = document.createElement('div');
        el.id = 'rtToast';
        el.className = 'rt-toast';
        el.setAttribute('role', 'status');
        el.innerHTML = '<i class="bi bi-arrow-repeat"></i><span></span>';
        el.lastChild.textContent = text;
        document.body.appendChild(el);
        setTimeout(function () { el.classList.add('is-out'); }, 2200);
        setTimeout(function () { if (el.parentNode) { el.remove(); } }, 2800);
    }

    /* ---------- kehadiran user ---------- */

    ['pointerdown', 'keydown', 'touchstart', 'wheel', 'input'].forEach(function (ev) {
        window.addEventListener(ev, function () { lastInteract = now(); }, { passive: true, capture: true });
    });

    function userPresent() { return now() - lastInteract <= PRESENCE_MS; }

    /* ---------- aman dimuat-ulang? ---------- */

    function hasDirtyField() {
        var els = document.querySelectorAll('.main-content input, .main-content textarea, .main-content select');
        for (var i = 0; i < els.length; i++) {
            var el = els[i];
            var type = (el.type || '').toLowerCase();
            if (type === 'hidden' || type === 'submit' || type === 'button' || type === 'file') {
                if (type === 'file' && el.files && el.files.length) { return true; }
                continue;
            }
            if (type === 'checkbox' || type === 'radio') {
                if (el.checked !== el.defaultChecked) { return true; }
            } else if (el.tagName === 'SELECT') {
                for (var j = 0; j < el.options.length; j++) {
                    if (el.options[j].selected !== el.options[j].defaultSelected) { return true; }
                }
            } else if (el.value !== el.defaultValue) {
                return true;
            }
        }
        return false;
    }

    function safeToReload() {
        if (document.hidden) { return false; }
        if (now() - lastInteract < QUIET_MS) { return false; }
        if (!userPresent()) { return false; }
        if (document.querySelector('.modal.show, .dropdown-menu.show, .offcanvas.show, .choices.is-open, .choices__list--dropdown.is-active')) { return false; }
        if (document.body.classList.contains('swal2-shown')) { return false; }
        var ae = document.activeElement;
        if (ae && (ae.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(ae.tagName)) && ae.type !== 'button' && ae.type !== 'submit') { return false; }
        var sel = window.getSelection && String(window.getSelection());
        if (sel && sel.length > 0) { return false; }
        if (hasDirtyField()) { return false; }
        return true;
    }

    /* ---------- muat-ulang + pulihkan scroll ---------- */

    function reloadNow() {
        lastReloadAt = now();
        try {
            var mc = document.querySelector('.main-content');
            sessionStorage.setItem(SCROLL_KEY, JSON.stringify({
                p: location.pathname + location.search,
                y: window.scrollY || document.documentElement.scrollTop || 0,
                m: mc ? mc.scrollTop : 0,
                t: now()
            }));
        } catch (e) { /* storage penuh/diblokir: abaikan */ }
        location.reload();
    }

    function restoreScroll() {
        var raw = null;
        try { raw = sessionStorage.getItem(SCROLL_KEY); sessionStorage.removeItem(SCROLL_KEY); } catch (e) { return; }
        if (!raw) { return; }
        var s;
        try { s = JSON.parse(raw); } catch (e) { return; }
        if (!s || s.p !== location.pathname + location.search || now() - s.t > 15000) { return; }
        function apply() {
            window.scrollTo(0, s.y || 0);
            var mc = document.querySelector('.main-content');
            if (mc && s.m) { mc.scrollTop = s.m; }
        }
        apply();
        window.addEventListener('load', function () { apply(); setTimeout(apply, 250); });
        window.addEventListener('DOMContentLoaded', function () { toast('Data diperbarui'); });
    }

    function showPill() {
        if (pill) { return; }
        pill = document.createElement('button');
        pill.type = 'button';
        pill.className = 'rt-pill';
        pill.innerHTML = '<i class="bi bi-arrow-clockwise"></i> Data baru tersedia &middot; <strong>Perbarui</strong>';
        pill.addEventListener('click', reloadNow);
        document.body.appendChild(pill);
    }

    // Selagi ada versi baru yang menunggu: muat otomatis begitu user diam & aman.
    setInterval(function () {
        if (!pending || stopped) { return; }
        if (now() - lastReloadAt < MIN_RELOAD_GAP) { return; }
        if (safeToReload()) { reloadNow(); }
    }, 2500);

    /* ---------- lonceng ---------- */

    function swapBell(html, count) {
        var cur = document.getElementById('rtBell');
        if (!cur || !html) { return; }
        if (cur.querySelector('.dropdown-menu.show')) { return; }   // sedang dibuka user
        var tmp = document.createElement('div');
        tmp.innerHTML = html.trim();
        var next = tmp.firstElementChild;
        if (!next) { return; }
        if (cur.innerHTML.replace(/\s+/g, '') !== next.innerHTML.replace(/\s+/g, '')) {
            cur.replaceWith(next);
            if (lastBellCount !== null && count > lastBellCount) {
                var dot = next.querySelector('.notif-dot');
                if (dot) { dot.classList.add('rt-pop'); }
            }
        }
        lastBellCount = count;
    }

    /* ---------- dashboard: ganti di tempat ---------- */

    function patchDashboard() {
        return rtFetch(location.href, { headers: { 'Accept': 'text/html' } }).then(function (r) {
            if (r.redirected && new URL(r.url).pathname !== location.pathname) { throw new Error('redirect'); }
            return r.text();
        }).then(function (html) {
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var changed = false;
            ['alerts', 'kpis', 'paycal', 'feed'].forEach(function (key) {
                var from = doc.querySelector('[data-rt="' + key + '"]');
                var to = document.querySelector('[data-rt="' + key + '"]');
                if (!from || !to) { return; }
                // teks relatif ("5 menit lalu") ikut berubah sendiri; bandingkan apa adanya sudah cukup
                if (from.innerHTML.replace(/\s+/g, ' ') !== to.innerHTML.replace(/\s+/g, ' ')) {
                    to.innerHTML = from.innerHTML;
                    to.classList.remove('rt-flash');
                    void to.offsetWidth;   // restart animasi
                    to.classList.add('rt-flash');
                    changed = true;
                }
            });
            if (changed) { toast('Dashboard diperbarui'); }
        });
    }

    /* ---------- halaman lain: bandingkan sidik jari ---------- */

    function checkPage() {
        return rtFetch(location.href, { headers: { 'Accept': 'text/html' } }).then(function (r) {
            if (r.redirected && new URL(r.url).pathname !== location.pathname) { throw new Error('redirect'); }
            if (!r.ok) { throw new Error('status ' + r.status); }
            return r.text();
        }).then(function (html) {
            var m = html.match(/"sig"\s*:\s*"([a-f0-9]{32})"/);
            if (!m) { return; }
            if (m[1] === pageSig) { pending = false; return; }
            pending = true;
            if (now() - lastReloadAt >= MIN_RELOAD_GAP && safeToReload()) {
                reloadNow();
            } else {
                showPill();
            }
        });
    }

    /* ---------- perubahan terdeteksi ---------- */

    function onChanged(n) {
        try {
            document.dispatchEvent(new CustomEvent('hxs:realtime', { detail: { changed: n } }));
        } catch (e) { /* abaikan */ }

        var job = null;
        if (cfg.mode === 'dashboard') { job = patchDashboard(); }
        else if (cfg.mode === 'page') { job = checkPage(); }
        if (job) {
            job.then(function () { recheck = false; }, function () { recheck = true; });
        }
    }

    /* ---------- loop polling ---------- */

    function nextDelay() {
        var base = userPresent() ? BASE_MS : IDLE_MS;
        if (failures > 0) { base = Math.min(MAX_MS, base * Math.pow(2, failures)); }
        return base + Math.floor(Math.random() * 1500);
    }

    function schedule() {
        clearTimeout(timer);
        if (stopped) { return; }
        timer = setTimeout(poll, nextDelay());
    }

    function poll() {
        if (stopped || inflight) { return; }
        if (document.hidden) { schedule(); return; }   // tab di belakang: tunggu sampai terlihat lagi
        inflight = true;

        var wantBell = (now() - lastBellAt) >= BELL_EVERY_MS;
        var q = 'since=' + cursor + (wantBell ? '&bell=1' : '');

        rtFetch(withQuery(cfg.url, q), { headers: { 'Accept': 'application/json' } }).then(function (r) {
            if (r.status === 401) {
                stopped = true;
                setState('expired', 'Sesi berakhir. Muat ulang halaman untuk login kembali.');
                return null;
            }
            if (!r.ok) { throw new Error('status ' + r.status); }
            return r.json();
        }).then(function (res) {
            if (!res) { return; }
            if (!res.ok) { throw new Error('payload'); }
            failures = 0;
            setState('ok', 'Tersambung: data diperbarui otomatis');
            cursor = res.cursor;
            if (res.bell) { lastBellAt = now(); swapBell(res.bell, res.bellCount); }
            if (res.changed > 0) { onChanged(res.changed); }
            else if (recheck) { onChanged(0); }
        }).catch(function () {
            failures = Math.min(failures + 1, 6);
            if (failures >= 3) { setState('off', 'Koneksi bermasalah. Mencoba lagi otomatis.'); }
        }).then(function () {
            inflight = false;
            schedule();
        });
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && !stopped) {
            clearTimeout(timer);
            timer = setTimeout(poll, 400);   // langsung cek begitu tab dibuka lagi
        }
    });
    window.addEventListener('online', function () { failures = 0; clearTimeout(timer); timer = setTimeout(poll, 300); });

    /* ---------- mulai ---------- */

    function init() {
        var host = document.querySelector('.app-topbar .d-flex.text-light');
        if (host && !document.getElementById('rtLive')) {
            live = document.createElement('span');
            live.id = 'rtLive';
            live.className = 'rt-live';
            live.innerHTML = '<span class="rt-dot"></span><span class="rt-live-text">LIVE</span>';
            host.insertBefore(live, host.firstChild);
            setState('ok', 'Tersambung: data diperbarui otomatis');
        }
        var dot = document.querySelector('#rtBell .notif-dot');
        lastBellCount = dot ? Number(dot.textContent) || 0 : 0;
        schedule();
    }

    restoreScroll();
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); }
    else { init(); }
})();
