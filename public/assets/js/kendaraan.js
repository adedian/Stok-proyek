/* Modul Kendaraan: pengecil foto di browser, tanda tangan digital (canvas), penanda kerusakan pada ilustrasi. */
(function () {
    'use strict';

    // ---------- Pengecil foto (input[data-kdr-shrink], boleh multiple) ----------
    function shrinkFile(file) {
        return new Promise(function (resolve) {
            if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size < 900 * 1024) { return resolve(file); }
            var img = new Image(), url = URL.createObjectURL(file);
            img.onload = function () {
                URL.revokeObjectURL(url);
                var s = Math.min(1, 1800 / Math.max(img.naturalWidth, img.naturalHeight));
                var c = document.createElement('canvas');
                c.width = Math.round(img.naturalWidth * s); c.height = Math.round(img.naturalHeight * s);
                var ctx = c.getContext('2d');
                ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
                ctx.drawImage(img, 0, 0, c.width, c.height);
                c.toBlob(function (blob) {
                    if (!blob || blob.size >= file.size) { return resolve(file); }
                    resolve(new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
                }, 'image/jpeg', 0.82);
            };
            img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
            img.src = url;
        });
    }
    document.addEventListener('change', function (e) {
        var input = e.target;
        if (!input.matches || !input.matches('input[type=file][data-kdr-shrink]') || !window.DataTransfer) { return; }
        var files = Array.prototype.slice.call(input.files || []);
        if (!files.length) { return; }
        Promise.all(files.map(shrinkFile)).then(function (out) {
            var dt = new DataTransfer();
            out.forEach(function (f) { dt.items.add(f); });
            input.files = dt.files;
        });
    });

    // ---------- Tanda tangan digital ----------
    // <div class="kdr-sign" data-target="sign_company_data"><canvas></canvas><button class="kdr-sign-clear">...</button></div>
    // <input type="hidden" name="sign_company_data">  -> diisi PNG data URL saat form dikirim bila canvas berisi coretan.
    function initSign(box) {
        var canvas = box.querySelector('canvas');
        var hidden = document.querySelector('input[name="' + box.dataset.target + '"]');
        if (!canvas || !hidden) { return; }
        var ctx = canvas.getContext('2d'), drawing = false, dirty = false, last = null;
        function fit() {
            var w = box.clientWidth || 300, ratio = window.devicePixelRatio || 1;
            canvas.style.width = w + 'px'; canvas.style.height = '120px';
            canvas.width = Math.round(w * ratio); canvas.height = Math.round(120 * ratio);
            ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
            ctx.lineWidth = 2; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#111';
            ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, w, 120);
            dirty = false;
        }
        function pos(ev) { var r = canvas.getBoundingClientRect(); return { x: ev.clientX - r.left, y: ev.clientY - r.top }; }
        canvas.addEventListener('pointerdown', function (ev) {
            drawing = true; last = pos(ev); dirty = true;
            try { canvas.setPointerCapture(ev.pointerId); } catch (x) {}
            ctx.beginPath(); ctx.arc(last.x, last.y, 0.8, 0, 6.3); ctx.fill(); ev.preventDefault();
        });
        canvas.addEventListener('pointermove', function (ev) {
            if (!drawing) { return; }
            var p = pos(ev); ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke(); last = p; ev.preventDefault();
        });
        ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (n) { canvas.addEventListener(n, function () { drawing = false; }); });
        var clr = box.querySelector('.kdr-sign-clear');
        if (clr) { clr.addEventListener('click', function () { fit(); hidden.value = ''; }); }
        fit();
        var form = box.closest('form');
        if (form) {
            form.addEventListener('submit', function () {
                hidden.value = dirty ? canvas.toDataURL('image/png') : '';
            });
        }
    }
    document.querySelectorAll('.kdr-sign').forEach(initSign);

    // ---------- Penanda kerusakan pada ilustrasi ----------
    // <div class="kdr-marks" data-target="handover_marks" data-initial='[{"x":10,"y":20,"n":1}]'><img ...><div class="kdr-marks-layer"></div></div>
    function initMarks(box) {
        var layer = box.querySelector('.kdr-marks-layer');
        var hidden = document.querySelector('input[name="' + box.dataset.target + '"]');
        if (!layer || !hidden) { return; }
        var marks = [];
        try { marks = JSON.parse(box.dataset.initial || '[]') || []; } catch (x) { marks = []; }
        function render() {
            layer.innerHTML = '';
            marks.forEach(function (m, i) {
                var d = document.createElement('span');
                d.className = 'kdr-mark'; d.textContent = String(i + 1); d.title = 'Klik untuk menghapus titik ' + (i + 1);
                d.style.left = m.x + '%'; d.style.top = m.y + '%';
                d.addEventListener('click', function (ev) { ev.stopPropagation(); marks.splice(i, 1); sync(); render(); });
                layer.appendChild(d);
            });
            var cnt = box.parentNode.querySelector('.kdr-marks-count');
            if (cnt) { cnt.textContent = marks.length; }
        }
        function sync() { hidden.value = marks.length ? JSON.stringify(marks.map(function (m, i) { return { x: m.x, y: m.y, n: i + 1 }; })) : ''; }
        layer.addEventListener('click', function (ev) {
            if (marks.length >= 60) { return; }
            var r = layer.getBoundingClientRect();
            marks.push({ x: Math.round((ev.clientX - r.left) / r.width * 10000) / 100, y: Math.round((ev.clientY - r.top) / r.height * 10000) / 100 });
            sync(); render();
        });
        var clr = box.parentNode.querySelector('.kdr-marks-clear');
        if (clr) { clr.addEventListener('click', function () { marks = []; sync(); render(); }); }
        sync(); render();
    }
    document.querySelectorAll('.kdr-marks[data-target]').forEach(initMarks);

    // ---------- Checklist: tombol "Semua Baik" ----------
    document.querySelectorAll('.kdr-all-good').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var scope = document.getElementById(btn.dataset.scope);
            if (!scope) { return; }
            scope.querySelectorAll('input[type=radio][value=baik]').forEach(function (r) {
                var row = r.closest('tr');
                var nameInput = row ? row.querySelector('input.kdr-extra-name') : null;
                if (nameInput && !nameInput.value.trim() && !nameInput.readOnly) { return; } // baris bebas kosong dilewati
                r.checked = true;
            });
        });
    });
})();
