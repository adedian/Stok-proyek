/* Form Aktivitas Kendaraan: kategori dipilih -> isian di bawahnya berubah tanpa reload.
 * Tiap kategori = <fieldset data-cat>. Yang tidak aktif: disabled + hidden, jadi field-nya TIDAK ikut terkirim.
 * Ganti kategori saat sudah ada isian -> konfirmasi dulu; bila lanjut, isian kategori lama dikosongkan. */
(function () {
    'use strict';
    var form = document.getElementById('kdrActForm');
    if (!form) { return; }
    var CFG = window.KDR_ACT || { vehicles: {}, edit: false };
    var catSel = document.getElementById('kdrCat');
    var secs = {};
    form.querySelectorAll('fieldset[data-cat]').forEach(function (f) { secs[f.dataset.cat] = f; });
    var current = catSel ? catSel.value : (Object.keys(secs).filter(function (k) { return !secs[k].disabled; })[0] || '');

    function num(s) { s = String(s || '').replace(/,/g, ''); var n = parseFloat(s); return isNaN(n) ? 0 : n; }
    function fire(el, type) { el.dispatchEvent(new Event(type, { bubbles: true })); }

    // ---------- Apakah section sudah diisi (beda dari nilai awal/default)? ----------
    function isDirty(sec) {
        if (!sec) { return false; }
        var dirty = false;
        sec.querySelectorAll('input, select, textarea').forEach(function (el) {
            if (dirty) { return; }
            if (el.type === 'file') { if (el.files && el.files.length) { dirty = true; } return; }
            if (el.type === 'checkbox' || el.type === 'radio') { if (el.checked) { dirty = true; } return; }
            if (el.type === 'hidden') { return; }
            var def = el.dataset.default !== undefined ? el.dataset.default : '';
            if (String(el.value) !== def) { dirty = true; }
        });
        return dirty;
    }

    // ---------- Kosongkan section (kembali ke default) ----------
    function clearSection(sec) {
        var rows = sec.querySelectorAll('#kdrParts tbody tr.kdr-part');
        for (var i = rows.length - 1; i > 0; i--) { rows[i].remove(); }
        sec.querySelectorAll('input, select, textarea').forEach(function (el) {
            if (el.type === 'file') { el.value = ''; return; }
            if (el.type === 'checkbox' || el.type === 'radio') { el.checked = false; return; }
            if (el.type === 'hidden') { return; }
            el.value = el.dataset.default !== undefined ? el.dataset.default : '';
            fire(el, 'input'); fire(el, 'change');
        });
        recalc();
    }

    function setActive(cat) {
        Object.keys(secs).forEach(function (k) {
            var on = k === cat;
            secs[k].disabled = !on;
            secs[k].hidden = !on;
        });
        form.querySelectorAll('.kdr-act-common').forEach(function (el) { el.hidden = cat === ''; });
        var empty = document.getElementById('kdrActEmpty'); if (empty) { empty.hidden = cat !== ''; }
        var btns = document.getElementById('kdrActButtons'); if (btns) { btns.hidden = cat === ''; }
        current = cat;
        if (cat === 'perpanjangan') { fillRenewal(false); }
    }

    if (catSel) {
        catSel.addEventListener('change', function () {
            var next = catSel.value;
            if (next === current) { return; }
            if (current && isDirty(secs[current])) {
                var from = catSel.querySelector('option[value="' + current + '"]');
                if (!window.confirm('Isian kategori "' + (from ? from.textContent : current) + '" akan dihapus bila kategori diganti. Lanjutkan?')) {
                    catSel.value = current;
                    return;
                }
            }
            if (current && secs[current]) { clearSection(secs[current]); }
            setActive(next);
        });
    }
    setActive(current);

    // ---------- No. polisi otomatis ----------
    var vehSel = document.getElementById('kdrActVehicle'), plate = document.getElementById('kdrActPlate');
    function vehicleChanged() {
        var v = CFG.vehicles[vehSel.value] || {};
        plate.value = v.plate || '';
        if (current === 'perpanjangan') { fillRenewal(true); }
    }
    if (vehSel) { vehSel.addEventListener('change', vehicleChanged); vehicleChanged(); }

    // ---------- SERVIS: komponen + total + status ----------
    var body = document.querySelector('#kdrParts tbody');
    function recalc() {
        if (!body) { return; }
        var t = 0, i = 0;
        body.querySelectorAll('tr.kdr-part').forEach(function (tr) { i++; tr.querySelector('.kdr-no').textContent = i; t += num(tr.querySelector('.kdr-cost').value); });
        var tot = document.getElementById('kdrTotal');
        if (tot) { tot.textContent = 'Rp ' + t.toLocaleString('id-ID', { maximumFractionDigits: 2 }); }
    }
    function resetRow(tr) { tr.querySelectorAll('input').forEach(function (inp) { inp.value = inp.dataset.default !== undefined ? inp.dataset.default : ''; }); }
    var add = document.getElementById('kdrAddPart');
    if (add && body) {
        add.addEventListener('click', function () {
            var tr = body.querySelector('tr.kdr-part').cloneNode(true);
            resetRow(tr); body.appendChild(tr); recalc(); tr.querySelector('input').focus();
        });
        body.addEventListener('click', function (e) {
            var b = e.target.closest('.kdr-del-part'); if (!b) { return; }
            if (body.querySelectorAll('tr.kdr-part').length > 1) { b.closest('tr').remove(); } else { resetRow(b.closest('tr')); }
            recalc();
        });
        body.addEventListener('input', recalc);
        recalc();
    }
    var st = document.getElementById('kdrSvcStatus'), fin = document.getElementById('kdrFinWrap');
    function toggFin() { if (st && fin) { fin.style.display = st.value === 'selesai' ? '' : 'none'; } }
    if (st) { st.addEventListener('change', toggFin); toggFin(); }

    // ---------- PERPANJANGAN: masa berlaku lama otomatis ----------
    var rnType = document.getElementById('kdrRnType'), rnPrev = document.getElementById('kdrRnPrev'), rnNew = document.getElementById('kdrRnNew'), rnLab = document.getElementById('kdrRnLabelWrap');
    var prevEdited = !!(rnPrev && rnPrev.value);
    function fillRenewal(force) {
        if (!rnType) { return; }
        if (rnLab) { rnLab.style.display = rnType.value === 'lainnya' ? '' : 'none'; }
        if (CFG.edit) { return; }
        var v = (vehSel && CFG.vehicles[vehSel.value]) || {};
        if (force) { prevEdited = false; }
        if (!prevEdited) { rnPrev.value = rnType.value === 'pajak_tahunan' ? (v.tax || '') : (rnType.value === 'lainnya' ? '' : (v.stnk || '')); }
        rnNew.min = rnPrev.value || '';
    }
    if (rnType) {
        rnType.addEventListener('change', function () { prevEdited = false; fillRenewal(false); });
        if (rnPrev) { rnPrev.addEventListener('change', function () { prevEdited = true; if (rnNew) { rnNew.min = rnPrev.value || ''; } }); }
        fillRenewal(false);
    }

    // ---------- Validasi ringan sebelum kirim (server tetap memvalidasi ulang) ----------
    form.addEventListener('submit', function (e) {
        var msg = '', f = form;
        function val(n) { var el = f.elements[n]; return el ? String(el.value || '').trim() : ''; }
        if (catSel && !catSel.value) { msg = 'Pilih kategori aktivitas terlebih dahulu.'; }
        else if (vehSel && !vehSel.value) { msg = 'Pilih kendaraan terlebih dahulu.'; }
        else if (current === 'servis') {
            if (!val('sv_date')) { msg = 'Tanggal servis wajib diisi.'; }
            else if (!val('sv_type')) { msg = 'Jenis servis wajib diisi.'; }
            else if (body) {
                body.querySelectorAll('tr.kdr-part').forEach(function (tr, i) {
                    var nm = tr.querySelector('[name="part_name[]"]').value.trim(), c = num(tr.querySelector('.kdr-cost').value);
                    if (!msg && !nm && c > 0) { msg = 'Baris komponen ' + (i + 1) + ': nama komponen wajib diisi.'; }
                });
            }
        } else if (current === 'perpanjangan' && !CFG.edit) {
            if (!val('rn_paid_date')) { msg = 'Tanggal pengurusan wajib diisi.'; }
            else if (!val('rn_new_expiry')) { msg = 'Masa berlaku terbaru wajib diisi.'; }
            else if (val('rn_prev_expiry') && val('rn_new_expiry') <= val('rn_prev_expiry')) { msg = 'Masa berlaku terbaru harus lebih baru dari masa berlaku lama.'; }
            else if (val('rn_doc_type') === 'lainnya' && !val('rn_doc_label')) { msg = 'Isi nama dokumen.'; }
        } else if (current === 'serah_terima') {
            var need = { ho_date: 'Tanggal serah terima', ho_doc_type: 'Jenis dokumen', ho_doc_name: 'Nama dokumen', ho_from: 'Pihak yang menyerahkan', ho_to: 'Pihak yang menerima', ho_purpose: 'Tujuan penyerahan' };
            Object.keys(need).forEach(function (k) { if (!msg && !val(k)) { msg = need[k] + ' wajib diisi.'; } });
        }
        if (msg) { e.preventDefault(); window.alert(msg); }
    });
})();
