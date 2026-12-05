// Just Speak Tutor Hub — JS seperlunya. Halaman tetap terbaca tanpa JS.
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var base = document.body.dataset.base || '';
  document.documentElement.classList.add('js');

  // Menu < 1024 px
  // Sidebar: desktop = ciutkan jadi ikon (diingat lewat cookie, dirender server); < 1024 px = drawer.
  var toggle = $('.menu-toggle'), side = $('#sidebar'), backdrop = $('.nav-backdrop'), root = document.documentElement;
  var mobile = window.matchMedia('(max-width: 1023px)');
  var syncToggle = function () {
    var expanded = mobile.matches ? side.classList.contains('open') : !root.classList.contains('nav-collapsed');
    toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    toggle.setAttribute('aria-label', mobile.matches ? (expanded ? 'Tutup menu' : 'Buka menu') : (expanded ? 'Ciutkan menu' : 'Lebarkan menu'));
  };
  var drawer = function (open) {
    side.classList.toggle('open', open);
    if (backdrop) backdrop.hidden = !open;
    syncToggle();
  };
  if (toggle && side) {
    toggle.addEventListener('click', function () {
      if (mobile.matches) return drawer(!side.classList.contains('open'));
      var c = root.classList.toggle('nav-collapsed');
      document.cookie = 'nav=' + (c ? 'c' : 'e') + '; path=/; max-age=31536000; SameSite=Lax';
      syncToggle();
    });
    if (backdrop) backdrop.addEventListener('click', function () { drawer(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && side.classList.contains('open')) { drawer(false); toggle.focus(); } });
    mobile.addEventListener('change', function () { drawer(false); });
    syncToggle();
  }

  // Konfirmasi aksi
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  }, true);

  // Peringatan perubahan belum disimpan
  $$('form[data-dirty-guard]').forEach(function (f) {
    var dirty = false, submitting = false;
    f.addEventListener('input', function () { dirty = true; });
    f.addEventListener('change', function () { dirty = true; });
    f.addEventListener('dirty', function () { dirty = true; });
    f.addEventListener('submit', function () { submitting = true; });
    window.addEventListener('beforeunload', function (e) {
      if (dirty && !submitting) { e.preventDefault(); e.returnValue = ''; }
    });
  });

  // ---- Grid availability
  var grid = $('#av-grid');
  if (grid) {
    var search = $('#tutor-search'), fp = $('#filter-program'), ft = $('#filter-type'), fd = $('#filter-day');
    if (search) search.addEventListener('input', function () {
      var q = search.value.trim().toLowerCase();
      $$('tbody tr[data-name]', grid).forEach(function (tr) { tr.classList.toggle('hidden', q !== '' && tr.dataset.name.indexOf(q) < 0); });
    });
    var dim = function () {
      $$('.cell-class', grid).forEach(function (c) {
        var off = (fp.value && c.dataset.program !== fp.value) || (ft.value && c.dataset.type !== ft.value);
        c.classList.toggle('dim', !!off);
      });
    };
    if (fp) fp.addEventListener('change', dim);
    if (ft) ft.addEventListener('change', dim);
    var showDay = function () {
      var d = fd.value;
      $$('[data-day]', grid).forEach(function (el) { el.classList.toggle('day-hidden', d !== '' && el.dataset.day !== d); });
      grid.classList.toggle('grid-oneday', d !== '');
    };
    if (fd) {
      fd.addEventListener('change', showDay);
      if (window.matchMedia('(max-width: 767px)').matches) {
        fd.value = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][new Date().getDay()];
        showDay();
      }
    }

    var ORDER = ['', 'available', 'not_available'];
    var LABEL = { '': 'Belum diisi', available: 'Tersedia', not_available: 'Tidak Bersedia' };
    var ICON = { available: 'check', not_available: 'x' };
    var paint = function (b) {
      var s = b.dataset.state;
      b.className = 'cell ' + (s === 'available' ? (b.dataset.extra === '1' ? 'cell-extra' : 'cell-available') : s === 'not_available' ? 'cell-unavailable' : 'cell-empty');
      b.innerHTML = s ? '<svg class="icon icon-sm" aria-hidden="true"><use href="#i-' + ICON[s] + '"/></svg>' : '';
      b.setAttribute('aria-label', b.dataset.label + ': ' + LABEL[s]);
      b.nextElementSibling.value = s;
    };
    var cells = $$('button[data-cycle]', grid);
    cells.forEach(function (b, i) {
      b.addEventListener('click', function () {
        b.dataset.state = ORDER[(ORDER.indexOf(b.dataset.state) + 1) % 3];
        paint(b);
        b.form.dispatchEvent(new Event('dirty'));
      });
      b.addEventListener('keydown', function (e) {
        var j = e.key === 'ArrowRight' ? i + 1 : e.key === 'ArrowLeft' ? i - 1 : e.key === 'Home' ? 0 : e.key === 'End' ? cells.length - 1 : -2;
        if (j === -2) return;
        e.preventDefault();
        if (cells[j]) cells[j].focus();
      });
    });
    if (cells[0]) cells[0].focus();
  }

  // ---- Dialog: tombol [data-dialog=id] membuka <dialog>, data-fill mengisi field form
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-dialog]');
    if (b) {
      var d = document.getElementById(b.dataset.dialog);
      if (!d) return;
      var fill = b.dataset.fill ? JSON.parse(b.dataset.fill) : {};
      // Kebutuhan: centang item yang dikenal, sisanya ke kolom Lainnya.
      if ('needs' in fill) {
        var known = [], rest = [];
        (fill.needs || '').split(', ').filter(Boolean).forEach(function (x) { (d.querySelector('[name="needs[]"][value="' + x.replace(/"/g, '') + '"]') ? known : rest).push(x); });
        $$('[name="needs[]"]', d).forEach(function (c) { c.checked = known.indexOf(c.value) >= 0; });
        var o = d.querySelector('[name="needs_other"]'); if (o) o.value = rest.join(', ');
        delete fill.needs;
      }
      Object.keys(fill).forEach(function (k) {
        var el = d.querySelector('[name="' + k + '"]');
        if (el) el.value = fill[k]; else { var t = d.querySelector('[data-text="' + k + '"]'); if (t) t.textContent = fill[k]; }
      });
      d.showModal();
      d.dispatchEvent(new Event('opened'));
      return;
    }
    var c = e.target.closest('[data-close]');
    if (c) c.closest('dialog').close();
  });

  // ---- Pilihan ruangan pengganti yang lolos validasi
  $$('[data-room-options]').forEach(function (form) {
    var date = form.querySelector('[name="rep_date"]'), tb = form.querySelector('[name="rep_time_block"]'), room = form.querySelector('[name="rep_classroom_id"]');
    var hint = form.querySelector('[data-room-hint]');
    var load = function () {
      room.innerHTML = '<option value="">Pilih tanggal & slot dulu</option>';
      if (!date.value || !tb.value) return;
      var p = new URLSearchParams({ date: date.value, time_block: tb.value, tutor_id: form.querySelector('[name="tutor_id"]').value, replacement: '1' });
      fetch(base + '/ruangan/kosong?' + p, { headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
        room.innerHTML = '';
        (j.rooms || []).forEach(function (r) { var o = document.createElement('option'); o.value = r.id; o.textContent = r.name; room.appendChild(o); });
        if (!room.options.length) room.innerHTML = '<option value="">Tidak ada ruangan yang lolos</option>';
        if (hint) hint.textContent = (j.errors || []).join(' ');
      });
    };
    date.addEventListener('change', load);
    tb.addEventListener('change', load);
    form.closest('dialog') && form.closest('dialog').addEventListener('opened', load);
  });

  // ---- Toggle bagian pengganti di modal postpone
  $$('[data-toggle-target]').forEach(function (cb) {
    var t = document.getElementById(cb.dataset.toggleTarget);
    var sync = function () { t.hidden = !cb.checked; $$('select,input', t).forEach(function (i) { i.disabled = !cb.checked; }); };
    cb.addEventListener('change', sync);
    sync();
  });

  // ---- Autocomplete siswa (chip + hidden input students[])
  $$('[data-ac]').forEach(function (box) {
    var data = JSON.parse(document.getElementById(box.dataset.ac).textContent);
    var input = $('input[type="search"]', box), list = $('.ac-list', box), chips = $('.chips', box), active = -1;
    var chosen = function () { return $$('input[name="students[]"]', chips).map(function (i) { return i.value; }); };
    var add = function (s) {
      if (chosen().indexOf(String(s.id)) >= 0) return;
      var c = document.createElement('span');
      c.className = 'chip';
      c.innerHTML = '<span></span><input type="hidden" name="students[]"><button type="button" aria-label="Hapus siswa">×</button>';
      c.firstChild.textContent = s.name;
      c.querySelector('input').value = s.id;
      c.querySelector('button').setAttribute('aria-label', 'Hapus ' + s.name);
      chips.appendChild(c);
      box.closest('form').dispatchEvent(new Event('dirty'));
    };
    box.addStudent = function (s) { data.push(s); add(s); };
    chips.addEventListener('click', function (e) { if (e.target.tagName === 'BUTTON') { e.target.parentNode.remove(); input.focus(); } });
    var render = function () {
      var q = input.value.trim().toLowerCase(), have = chosen();
      list.innerHTML = '';
      active = -1;
      if (!q) { list.hidden = true; return; }
      data.filter(function (s) { return s.name.toLowerCase().indexOf(q) >= 0 && have.indexOf(String(s.id)) < 0; }).slice(0, 8).forEach(function (s) {
        var li = document.createElement('li');
        li.setAttribute('role', 'option');
        li.textContent = s.name + (s.info ? ' · ' + s.info : '');
        li.addEventListener('mousedown', function (e) { e.preventDefault(); add(s); input.value = ''; render(); });
        li._s = s;
        list.appendChild(li);
      });
      list.hidden = !list.children.length;
      input.setAttribute('aria-expanded', list.hidden ? 'false' : 'true');
    };
    input.addEventListener('input', render);
    input.addEventListener('blur', function () { list.hidden = true; });
    input.addEventListener('keydown', function (e) {
      var items = list.children;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (!items.length) return;
        active = (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        $$('li', list).forEach(function (li, i) { li.setAttribute('aria-selected', i === active ? 'true' : 'false'); });
      } else if (e.key === 'Enter' && active >= 0) {
        e.preventDefault();
        add(items[active]._s); input.value = ''; render();
      } else if (e.key === 'Escape') { list.hidden = true; }
    });
  });

  // ---- Tambah siswa baru tanpa meninggalkan halaman
  $$('form[data-quick-student]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var out = $('[data-quick-error]', f);
      // getAttribute: f.action tertutup oleh <input name="action"> di form ini.
      fetch(f.getAttribute('action'), { method: 'POST', body: new FormData(f), headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
        if (j.error || j.errors) { out.textContent = j.error || j.errors.join(' '); return; }
        $('[data-ac]').addStudent(j.student);
        f.reset(); out.textContent = '';
        f.closest('dialog').close();
      }).catch(function () { out.textContent = 'Gagal menyimpan siswa. Muat ulang halaman lalu coba lagi.'; });
    });
  });

  // ---- Baris jadwal (tambah/hapus) & rekomendasi tutor
  var rowsBox = $('#schedule-rows');
  if (rowsBox) {
    var tpl = $('#row-template');
    var renumber = function () {
      $$('.sched-row', rowsBox).forEach(function (r, i) {
        $$('[data-name]', r).forEach(function (el) { el.name = 'rows[' + i + '][' + el.dataset.name + ']'; });
      });
    };
    $('[data-add-row]').addEventListener('click', function () {
      if ($$('.sched-row', rowsBox).length >= 7) return;
      rowsBox.appendChild(tpl.content.cloneNode(true));
      renumber();
    });
    rowsBox.addEventListener('click', function (e) {
      var b = e.target.closest('[data-remove-row]');
      if (b && $$('.sched-row', rowsBox).length > 1) { b.closest('.sched-row').remove(); renumber(); }
    });
  }
  var rec = $('[data-recommend]');
  if (rec) rec.addEventListener('click', function () {
    var f = rec.form, panel = $('#recommend-panel'), p = new URLSearchParams();
    ['program_id', 'class_type', 'start_date', 'class_id'].forEach(function (k) { var el = f.elements[k]; if (el) p.append(k, el.value); });
    $$('input[name="students[]"]', f).forEach(function (i) { p.append('students[]', i.value); });
    var first = $('.sched-row', f);
    $$('[data-name]', first).forEach(function (el) { p.append('rows[0][' + el.dataset.name + ']', el.value); });
    panel.innerHTML = '<p class="muted">Mencari tutor yang cocok…</p>';
    fetch(base + '/kelas/rekomendasi?' + p).then(function (r) { return r.text(); }).then(function (h) { panel.innerHTML = h; });
  });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-pick-tutor]');
    if (!b) return;
    var sel = $('select[name="tutor_id"]');
    sel.value = b.dataset.pickTutor;
    sel.focus();
  });
})();
document.addEventListener('change', function (e) {
  if (e.target.matches('[data-autosubmit]')) e.target.form.submit();
});
document.addEventListener('input', function (e) {
  var id = e.target.getAttribute('data-filter-table');
  if (!id) return;
  var q = e.target.value.trim().toLowerCase();
  Array.prototype.forEach.call(document.querySelectorAll('#' + id + ' tbody tr[data-name]'), function (tr) {
    tr.hidden = q !== '' && tr.dataset.name.indexOf(q) < 0;
  });
  // Booking ruangan: sembunyikan kartu ruangan yang tidak punya baris cocok.
  var cards = document.querySelectorAll('#' + id + ' [data-room-card]'), shown = 0;
  Array.prototype.forEach.call(cards, function (c) {
    c.hidden = !c.querySelector('tbody tr:not([hidden])');
    if (!c.hidden) shown++;
  });
  var none = document.querySelector('#' + id + ' [data-room-none]');
  if (none) none.hidden = shown > 0;
});
