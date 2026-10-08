// SISMENKEU – perilaku form kecil (tanpa library tambahan)
(function () {
  // "1.100.000" / "12,5" / "1.250,75" -> angka (sama dengan parse_num di PHP)
  function num(s) {
    s = String(s || '').replace(/rp|\s/gi, '');
    if (!s) return NaN;
    const neg = s[0] === '-'; s = s.replace(/^-/, '');
    if (s.indexOf(',') >= 0) s = s.replace(/\./g, '').replace(',', '.');
    else if ((s.match(/\./g) || []).length > 1 || /\.\d{3}$/.test(s)) s = s.replace(/\./g, '');
    const n = parseFloat(s);
    return neg ? -n : n;
  }
  const fmt = n => (isNaN(n) ? '' : (Math.round(n * 100) / 100).toLocaleString('id-ID', { maximumFractionDigits: 2 }));
  const rp = n => 'Rp ' + Math.round(n || 0).toLocaleString('id-ID');
  window.SK = { num, fmt, rp };

  // Rapikan angka saat keluar dari kotak isian
  document.addEventListener('focusout', ev => {
    const el = ev.target;
    if (el.matches && el.matches('input.num-in') && el.value.trim() !== '') {
      const n = num(el.value); if (!isNaN(n)) el.value = fmt(n);
    }
  });

  // Baris pengeluaran: biaya = qty × harga × persen bila qty & harga diisi
  function calcRow(tr) {
    const q = num(tr.querySelector('.f-qty')?.value), h = num(tr.querySelector('.f-harga')?.value);
    const pEl = tr.querySelector('.f-persen'); const p = pEl && pEl.value.trim() !== '' ? num(pEl.value) : 100;
    const b = tr.querySelector('.f-biaya');
    if (b && !isNaN(q) && !isNaN(h)) { b.value = fmt(q * h * (isNaN(p) ? 100 : p) / 100); b.dataset.auto = '1'; }
    else if (b && b.dataset.auto === '1') { b.value = ''; b.dataset.auto = ''; }
  }
  function calcTotal(scope) {
    const t = document.querySelector(scope.dataset.total || '#grand-total'); if (!t) return;
    let s = 0; scope.querySelectorAll('.f-biaya').forEach(b => { const n = num(b.value); if (!isNaN(n)) s += n; });
    t.textContent = rp(s);
  }
  document.querySelectorAll('[data-calc]').forEach(scope => {
    scope.addEventListener('input', ev => {
      const tr = ev.target.closest('tr, .calc-row'); if (!tr) return;
      if (ev.target.matches('.f-qty, .f-harga, .f-persen')) calcRow(tr);
      if (ev.target.matches('.f-biaya')) ev.target.dataset.auto = '';
      calcTotal(scope);
    });
    calcTotal(scope);
  });

  // Tambah / hapus baris pada tabel isian
  document.querySelectorAll('[data-add-row]').forEach(btn => {
    const table = document.getElementById(btn.dataset.addRow); if (!table) return;
    const tpl = table.querySelector('tbody tr').cloneNode(true);
    btn.addEventListener('click', () => {
      const tr = tpl.cloneNode(true);
      tr.querySelectorAll('input').forEach(i => { if (!i.dataset.keep) i.value = ''; i.dataset.auto = ''; });
      // salin pilihan akun & tanggal dari baris terakhir agar cepat
      const last = table.querySelector('tbody tr:last-child');
      if (last) ['select.f-akun', 'input.f-tanggal', 'input.f-sub', 'input.f-pic'].forEach(sel => { const a = last.querySelector(sel), b = tr.querySelector(sel); if (a && b) b.value = a.value; });
      table.querySelector('tbody').appendChild(tr);
      filterAkun();
      (tr.querySelector('.f-uraian') || tr.querySelector('input,select')).focus();
    });
  });
  document.addEventListener('click', ev => {
    const d = ev.target.closest('.del-row'); if (!d) return;
    const tr = d.closest('tr'), tb = tr.parentElement;
    if (tb.children.length > 1) tr.remove(); else tr.querySelectorAll('input').forEach(i => i.value = '');
    const scope = tb.closest('[data-calc]'); if (scope) calcTotal(scope);
    tb.dispatchEvent(new Event('input', { bubbles: true }));
  });

  // Saring pilihan akun sesuai pos yang dipilih
  function filterAkun() {
    const pos = document.querySelector('[data-pos-filter]'); if (!pos) return;
    document.querySelectorAll('select.f-akun').forEach(s => {
      let firstOk = null;
      s.querySelectorAll('option[data-pos]').forEach(o => { const ok = !pos.value || o.dataset.pos === pos.value; o.hidden = !ok; o.disabled = !ok; if (ok && !firstOk) firstOk = o; });
      s.querySelectorAll('optgroup').forEach(g => { g.hidden = ![...g.children].some(o => !o.hidden); });
      const cur = s.selectedOptions[0];
      if (!cur || cur.disabled || !cur.value) { if (firstOk && s.dataset.autopick !== '0') s.value = firstOk.value; }
    });
  }
  const pf = document.querySelector('[data-pos-filter]');
  if (pf) { pf.addEventListener('change', filterAkun); filterAkun(); }

  // Konfirmasi sebelum kirim
  document.addEventListener('submit', ev => {
    const f = ev.target, m = (ev.submitter && ev.submitter.dataset.confirm) || f.dataset.confirm;
    if (m && !confirm(m)) ev.preventDefault();
  });

  // Pembagian tagihan bersama: nominal per baris & jumlah persen
  document.querySelectorAll('[data-alokasi]').forEach(box => {
    const totalEl = document.querySelector(box.dataset.alokasi);
    const qEl = document.querySelector('#tg-qty'), hEl = document.querySelector('#tg-harga');
    function hitung() {
      const q = num(qEl?.value), h = num(hEl?.value);
      if (totalEl && !isNaN(q) && !isNaN(h) && document.activeElement !== totalEl) totalEl.value = fmt(q * h);
      const tot = num(totalEl?.value) || 0; let sp = 0;
      box.querySelectorAll('tbody tr').forEach(tr => {
        const p = num(tr.querySelector('.f-persen')?.value) || 0; sp += p;
        const o = tr.querySelector('.f-nominal'); if (o) o.textContent = rp(tot * p / 100);
      });
      const s = box.querySelector('.sum-persen');
      if (s) { s.textContent = fmt(sp) + '%'; s.className = 'sum-persen fw-semibold ' + (Math.abs(sp - 100) < 0.01 ? 'text-success' : 'text-danger'); }
    }
    document.addEventListener('input', ev => { if (ev.target.closest('[data-alokasi]') || [totalEl, qEl, hEl].includes(ev.target)) hitung(); });
    document.addEventListener('click', ev => { if (ev.target.closest('.del-row')) setTimeout(hitung); });
    const tplSel = document.querySelector('#tg-template');
    if (tplSel) tplSel.addEventListener('change', () => {
      const t = (window.TEMPLATES || {})[tplSel.value]; if (!t) return;
      const tb = box.querySelector('tbody'), tpl = tb.querySelector('tr').cloneNode(true);
      tb.innerHTML = '';
      t.forEach(it => { const tr = tpl.cloneNode(true); tr.querySelector('select').value = it.akun_id; tr.querySelector('.f-persen').value = fmt(it.persen); tb.appendChild(tr); });
      hitung();
    });
    hitung();
  });
})();
