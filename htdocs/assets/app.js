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

  // Tema terang/gelap: disimpan di cookie supaya server merender data-theme sejak awal (tanpa kedip).
  var themeBtn = $('[data-theme-toggle]');
  if (themeBtn) themeBtn.addEventListener('click', function () {
    var dark = root.dataset.theme ? root.dataset.theme === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
    var next = dark ? 'light' : 'dark';
    document.cookie = 'theme=' + next + '; path=/; max-age=31536000; SameSite=Lax';
    var apply = function () { root.dataset.theme = next; };
    if (document.startViewTransition && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) document.startViewTransition(apply);
    else apply();
  });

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
    if (fd) fd.addEventListener('change', showDay); // default Semua hari di semua ukuran layar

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
  if (e.target.matches('[data-autosubmit]')) e.target.form.requestSubmit(); // requestSubmit: event submit tetap jalan (simpan posisi scroll)
});

// ---- Filter/tab/urutan yang memuat ulang halaman yang sama (GET ke path sama): kembali ke posisi scroll semula, tidak loncat ke atas
(function () {
  var KEY = 'keepScroll';
  try {
    var s = JSON.parse(sessionStorage.getItem(KEY) || 'null');
    sessionStorage.removeItem(KEY);
    if (s && s.path === location.pathname && !location.hash) window.scrollTo(0, s.y);
  } catch (err) { /* sessionStorage diblokir: biarkan perilaku biasa */ }
  var keep = function (url) {
    if (url.origin !== location.origin || url.pathname !== location.pathname || url.hash) return;
    try { sessionStorage.setItem(KEY, JSON.stringify({ path: url.pathname, y: window.scrollY })); } catch (err) {}
  };
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || a.target || a.hasAttribute('download')) return;
    if (a.closest('.pager, .sidebar')) return; // ganti halaman tabel: mulai dari atas memang benar
    keep(new URL(a.href));
  });
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || (f.method || 'get').toLowerCase() !== 'get') return;
    keep(new URL(f.action || location.href));
  });
})();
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

// ---- Kalender popover ala macOS untuk <input type="date"> (mouse/trackpad). Kalender bawaan browser tidak bisa
// di-styling, jadi diganti; input aslinya tetap (bisa diketik, nilai form sama). Di layar sentuh pakai picker bawaan HP.
(function () {
  if (!window.matchMedia('(pointer: fine)').matches || !HTMLElement.prototype.showPopover) return;
  var MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  var DOW = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  var iso = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
  var parse = function (s) { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || ''); return m ? new Date(+m[1], m[2] - 1, +m[3]) : null; };
  var chev = function (d) { return '<svg class="icon icon-sm" aria-hidden="true"><use href="#i-chevron-' + d + '"/></svg>'; };
  var dp = document.createElement('div'), input = null, view = null, closedAt = 0;
  dp.className = 'dp';
  dp.popover = 'auto';
  dp.setAttribute('role', 'dialog');
  dp.setAttribute('aria-label', 'Pilih tanggal');
  document.body.appendChild(dp);
  var allowed = function (v) { return !(input.min && v < input.min) && !(input.max && v > input.max); };

  // Grid 6 minggu mulai Senin; mengembalikan tombol hari yang harus menerima fokus.
  var render = function (focusIso) {
    var y = view.getFullYear(), m = view.getMonth(), today = iso(new Date());
    var start = new Date(y, m, 1);
    start.setDate(1 - (start.getDay() + 6) % 7);
    var html = '<div class="dp-head"><span class="dp-title" aria-live="polite">' + MONTHS[m] + ' ' + y + '</span>'
      + '<button type="button" class="dp-nav" data-nav="-1" aria-label="Bulan sebelumnya">' + chev('left') + '</button>'
      + '<button type="button" class="dp-nav" data-nav="1" aria-label="Bulan berikutnya">' + chev('right') + '</button></div><div class="dp-grid">';
    DOW.forEach(function (d) { html += '<span class="dp-dow" aria-hidden="true">' + d + '</span>'; });
    for (var i = 0; i < 42; i++) {
      var d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i), v = iso(d);
      html += '<button type="button" tabindex="-1" class="dp-day' + (d.getMonth() !== m ? ' dp-out' : '') + (v === today ? ' dp-today' : '') + '" data-date="' + v + '"'
        + (v === input.value ? ' aria-pressed="true"' : '') + (allowed(v) ? '' : ' disabled')
        + ' aria-label="' + d.getDate() + ' ' + MONTHS[d.getMonth()] + ' ' + d.getFullYear() + '">' + d.getDate() + '</button>';
    }
    html += '</div><div class="dp-foot"><button type="button" class="btn btn-sm" data-date="' + today + '"' + (allowed(today) ? '' : ' disabled') + '>Hari ini</button></div>';
    dp.innerHTML = html;
    var f = dp.querySelector('.dp-day[data-date="' + focusIso + '"]:not([disabled])') || dp.querySelector('.dp-day[aria-pressed]') || dp.querySelector('.dp-today:not(.dp-out)') || dp.querySelector('.dp-day:not(.dp-out):not([disabled])');
    if (f) f.tabIndex = 0;
    return f;
  };
  var place = function () {
    var r = input.getBoundingClientRect(), w = dp.offsetWidth, h = dp.offsetHeight;
    var below = r.bottom + 6 + h <= innerHeight - 8 || r.top - h - 6 < 8;
    dp.style.left = Math.min(Math.max(8, r.left), innerWidth - w - 8) + 'px';
    dp.style.top = (below ? r.bottom + 6 : r.top - h - 6) + 'px';
    dp.style.transformOrigin = (below ? 'top' : 'bottom') + ' left';
  };
  var open = function (inp, focusGrid) {
    input = inp;
    var cur = parse(inp.value) || new Date();
    view = new Date(cur.getFullYear(), cur.getMonth(), 1);
    // Di dalam <dialog> modal, sisa halaman inert: kalender harus berada di dialog itu.
    var host = inp.closest('dialog') || document.body;
    if (dp.parentNode !== host) host.appendChild(dp);
    var f = render();
    dp.showPopover();
    place();
    if (focusGrid && f) f.focus({ preventScroll: true });
  };
  var pick = function (v) {
    input.value = v;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
    dp.hidePopover();
    input.focus({ preventScroll: true });
  };

  document.addEventListener('click', function (e) {
    var inp = e.target.closest && e.target.closest('input[type="date"]');
    if (!inp || inp.disabled || inp.readOnly) return;
    e.preventDefault(); // jangan buka kalender bawaan
    if (Date.now() - closedAt < 250 && input === inp) return; // klik kedua pada input = tutup
    open(inp, false);
  });
  document.addEventListener('keydown', function (e) {
    var inp = e.target.closest && e.target.closest('input[type="date"]');
    if (inp && e.altKey && e.key === 'ArrowDown') { e.preventDefault(); open(inp, true); }
  });
  document.addEventListener('input', function (e) {
    if (e.target !== input || !dp.matches(':popover-open')) return;
    var d = parse(input.value);
    if (d) { view = new Date(d.getFullYear(), d.getMonth(), 1); render(); }
  });
  dp.addEventListener('toggle', function (e) { if (e.newState === 'closed') closedAt = Date.now(); });
  dp.addEventListener('click', function (e) {
    var nav = e.target.closest('[data-nav]'), day = e.target.closest('[data-date]');
    if (nav) {
      var n = nav.dataset.nav, had = dp.contains(document.activeElement);
      view = new Date(view.getFullYear(), view.getMonth() + +n, 1);
      render();
      if (had) dp.querySelector('[data-nav="' + n + '"]').focus();
    } else if (day && !day.disabled) pick(day.dataset.date);
  });
  dp.addEventListener('keydown', function (e) {
    var b = e.target.closest('.dp-day');
    if (!b) return;
    var d = parse(b.dataset.date), step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
    if (step) d.setDate(d.getDate() + step);
    else if (e.key === 'PageUp' || e.key === 'PageDown') d.setMonth(d.getMonth() + (e.key === 'PageUp' ? -1 : 1));
    else return;
    e.preventDefault();
    view = new Date(d.getFullYear(), d.getMonth(), 1);
    var f = render(iso(d));
    if (f) f.focus();
  });
  // Posisi fixed: tutup saat halaman di-scroll atau ukuran berubah supaya tidak melayang terlepas dari input.
  window.addEventListener('scroll', function (e) { if (dp.matches(':popover-open') && !dp.contains(e.target)) dp.hidePopover(); }, true);
  window.addEventListener('resize', function () { if (dp.matches(':popover-open')) dp.hidePopover(); });
})();

// ---- Dropdown panjang (> 10 pilihan) bisa dicari: klik/Enter/Spasi/ketik huruf membuka panel kaca dengan kolom cari.
// <select> aslinya tetap dipakai form (nilai, change, data-autosubmit). Layar sentuh tetap memakai picker bawaan.
(function () {
  if (!window.matchMedia('(pointer: fine)').matches || !HTMLElement.prototype.showPopover) return;
  var MIN = 10;
  var pop = document.createElement('div'), sel = null, items = [], active = -1, closedAt = 0;
  pop.className = 'sp';
  pop.popover = 'auto';
  pop.innerHTML = '<input type="search" class="sp-q" placeholder="Cari…" autocomplete="off" role="combobox" aria-expanded="true" aria-controls="sp-list" aria-autocomplete="list">'
    + '<ul class="sp-list" id="sp-list" role="listbox"></ul><p class="sp-none" hidden>Tidak ada yang cocok</p>';
  document.body.appendChild(pop);
  var q = pop.querySelector('.sp-q'), list = pop.querySelector('.sp-list'), none = pop.querySelector('.sp-none');
  var searchable = function (s) { return s && !s.multiple && s.size <= 1 && !s.disabled && s.options.length > MIN; };

  var highlight = function (i) {
    if (!items.length) { active = -1; q.removeAttribute('aria-activedescendant'); return; }
    active = Math.max(0, Math.min(i, items.length - 1));
    items.forEach(function (li, j) { li.classList.toggle('is-active', j === active); });
    q.setAttribute('aria-activedescendant', items[active].id);
    items[active].scrollIntoView({ block: 'nearest' });
  };
  var render = function () {
    var t = q.value.trim().toLowerCase(), cur = 0;
    list.textContent = '';
    items = [];
    Array.prototype.forEach.call(sel.options, function (o, i) {
      if (o.disabled || o.hidden || (t && o.text.toLowerCase().indexOf(t) < 0)) return;
      var li = document.createElement('li');
      li.id = 'sp-' + i;
      li.dataset.i = i;
      li.setAttribute('role', 'option');
      li.setAttribute('aria-selected', o.selected ? 'true' : 'false');
      li.textContent = o.text;
      if (o.selected) cur = items.length;
      list.appendChild(li);
      items.push(li);
    });
    none.hidden = items.length > 0;
    highlight(t ? 0 : cur);
  };
  var place = function () {
    var r = sel.getBoundingClientRect(), w = Math.max(r.width, 260), h = pop.offsetHeight;
    var below = r.bottom + 6 + h <= innerHeight - 8 || r.top - h - 6 < 8;
    pop.style.width = w + 'px';
    pop.style.left = Math.min(Math.max(8, r.left), innerWidth - w - 8) + 'px';
    pop.style.top = (below ? r.bottom + 6 : r.top - h - 6) + 'px';
    pop.style.transformOrigin = (below ? 'top' : 'bottom') + ' left';
  };
  var open = function (s, seed) {
    sel = s;
    var host = s.closest('dialog') || document.body; // di dalam dialog modal, sisa halaman inert
    if (pop.parentNode !== host) host.appendChild(pop);
    q.value = seed || '';
    q.setAttribute('aria-label', 'Cari ' + ((s.labels && s.labels[0] && s.labels[0].textContent.trim()) || 'pilihan'));
    render();
    pop.showPopover();
    place();
    q.focus({ preventScroll: true });
  };
  var choose = function (li) {
    var i = +li.dataset.i;
    pop.hidePopover();
    sel.focus({ preventScroll: true });
    if (sel.selectedIndex === i) return;
    sel.selectedIndex = i;
    sel.dispatchEvent(new Event('input', { bubbles: true }));
    sel.dispatchEvent(new Event('change', { bubbles: true }));
  };

  document.addEventListener('mousedown', function (e) {
    var s = e.target.closest && e.target.closest('select');
    if (!searchable(s) || e.button !== 0) return;
    e.preventDefault(); // jangan buka daftar bawaan
    s.focus({ preventScroll: true });
  }, true);
  document.addEventListener('click', function (e) { // buka saat click: kalau saat mousedown, pointerup menutupnya lagi (light dismiss)
    var s = e.target.closest && e.target.closest('select');
    if (!searchable(s) || e.button !== 0) return;
    if (Date.now() - closedAt < 300 && sel === s) return; // klik kedua = tutup
    open(s, '');
  }, true);
  document.addEventListener('keydown', function (e) {
    var s = e.target;
    if (s.tagName !== 'SELECT' || !searchable(s) || e.ctrlKey || e.metaKey) return;
    var printable = e.key.length === 1 && e.key !== ' ';
    if (printable || e.key === 'Enter' || e.key === ' ' || e.key === 'F4' || (e.altKey && e.key === 'ArrowDown')) {
      e.preventDefault();
      open(s, printable ? e.key : '');
    }
  }, true);
  q.addEventListener('input', render);
  q.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); highlight(active + (e.key === 'ArrowDown' ? 1 : -1)); }
    else if (e.key === 'Enter') { e.preventDefault(); if (items[active]) choose(items[active]); }
    else if (e.key === 'Tab') pop.hidePopover();
  });
  list.addEventListener('mousedown', function (e) { e.preventDefault(); }); // fokus tetap di kolom cari
  list.addEventListener('click', function (e) { var li = e.target.closest('li'); if (li) choose(li); });
  list.addEventListener('mousemove', function (e) { var li = e.target.closest('li'); if (li && items.indexOf(li) !== active) { active = items.indexOf(li); items.forEach(function (x, j) { x.classList.toggle('is-active', j === active); }); } });
  pop.addEventListener('toggle', function (e) {
    if (e.newState !== 'closed') return;
    closedAt = Date.now();
    if (pop.contains(document.activeElement) && sel) sel.focus({ preventScroll: true }); // Esc: kembali ke dropdown
  });
  window.addEventListener('scroll', function (e) { if (pop.matches(':popover-open') && !pop.contains(e.target)) pop.hidePopover(); }, true);
  window.addEventListener('resize', function () { if (pop.matches(':popover-open')) pop.hidePopover(); });
})();

// ---- Pagination tabel panjang (di browser): 25 baris per halaman, ikut hasil pencarian data-filter-table.
// Tabel berkelompok atau yang sudah dipaginasi server pakai data-no-paginate.
(function () {
  var SIZE = 25;
  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
  var chev = function (d) { return '<svg class="icon icon-sm" aria-hidden="true"><use href="#i-chevron-' + d + '"/></svg>'; };
  Array.prototype.forEach.call(document.querySelectorAll('table.table:not([data-no-paginate])'), function (table) {
    var body = table.tBodies[0];
    if (!body || body.rows.length <= SIZE) return;
    var wrap = table.closest('.table-wrap') || table, page = 0;
    var nav = document.createElement('nav');
    nav.className = 'pager';
    nav.setAttribute('aria-label', 'Halaman tabel');
    nav.innerHTML = '<span class="pager-info" aria-live="polite"></span><div class="pg"></div>';
    wrap.after(nav);
    var info = nav.firstChild, pg = nav.lastChild;

    var button = function (html, p, label, current, disabled) {
      return '<button type="button" data-page="' + p + '" aria-label="' + label + '"' + (current ? ' aria-current="page"' : '') + (disabled ? ' disabled' : '') + '>' + html + '</button>';
    };
    var render = function () {
      var rows = Array.prototype.filter.call(body.rows, function (r) { return !r.hidden; });
      var pages = Math.max(1, Math.ceil(rows.length / SIZE));
      page = Math.min(page, pages - 1);
      Array.prototype.forEach.call(body.rows, function (r) { r.classList.remove('pg-off'); });
      rows.forEach(function (r, i) { if (Math.floor(i / SIZE) !== page) r.classList.add('pg-off'); });
      nav.hidden = pages < 2;
      info.textContent = (page * SIZE + 1) + '–' + Math.min(rows.length, (page + 1) * SIZE) + ' dari ' + rows.length;
      // Nomor: semua kalau ≤ 7 halaman; selain itu awal, akhir, dan tetangga halaman aktif, sisanya "…"
      var html = button(chev('left'), page - 1, 'Halaman sebelumnya', false, page === 0), last = -1;
      for (var i = 0; i < pages; i++) {
        if (!(pages <= 7 || i === 0 || i === pages - 1 || Math.abs(i - page) <= 1 || (page < 3 && i < 4) || (page > pages - 4 && i > pages - 5))) continue;
        if (i - last > 1) html += '<span class="pg-gap" aria-hidden="true">…</span>';
        html += button(i + 1, i, 'Halaman ' + (i + 1), i === page, false);
        last = i;
      }
      pg.innerHTML = html + button(chev('right'), page + 1, 'Halaman berikutnya', false, page === pages - 1);
    };
    pg.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-page]');
      if (!b || b.disabled || b.hasAttribute('aria-current')) return;
      page = +b.dataset.page;
      render();
      var target = table.closest('.card') || wrap;
      if (target.getBoundingClientRect().top < 0) target.scrollIntoView({ behavior: reduce.matches ? 'auto' : 'smooth', block: 'start' });
      // Tombol dibuat ulang: kembalikan fokus ke kontrol yang sama (atau halaman aktif kalau kontrol itu kini nonaktif).
      var same = pg.querySelector('[aria-label="' + b.getAttribute('aria-label') + '"]:not([disabled])');
      (same || pg.querySelector('[aria-current]')).focus({ preventScroll: true });
    });
    table.pgReset = function () { page = 0; render(); };
    // Mulai di halaman yang memuat form baris yang dibuka server (gagal validasi) atau baris yang ditautkan (#id).
    var focusRow = body.querySelector('details[open], [aria-invalid="true"], .field-error, :target');
    if (focusRow) page = Math.floor(Array.prototype.indexOf.call(body.rows, focusRow.closest('tr')) / SIZE);
    render();
  });
  // Dipasang setelah handler pencarian di atas, jadi baris yang cocok sudah ditandai.
  document.addEventListener('input', function (e) {
    var id = e.target.getAttribute('data-filter-table'), box = id && document.getElementById(id);
    if (!box) return;
    (box.matches('table') ? [box] : Array.prototype.slice.call(box.querySelectorAll('table'))).forEach(function (t) { if (t.pgReset) t.pgReset(); });
  });
})();
