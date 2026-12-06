# Design System — Just Speak Tutor Hub

Sumber: generator UI/UX Pro Max (`search.py "internal scheduling dashboard education admin" --design-system --density 8 --variance 3 --motion 3`, dijalankan 2 Nov 2026) + override PRD bagian 10 (override menang).

## Hasil generator dan keputusannya

| Generator | Dipakai? |
| --- | --- |
| Gaya Minimalism & Swiss Style (grid, hierarki tipografi tegas, kontras tinggi, dekorasi minimal) | Ya, arah utama |
| Density 8: spasi `--space-xs..3xl` = 2/4/8/12/16/24/32 px | Ya (token di `app.css`) |
| Hover 200–250 ms, bayangan tipis, `cursor: pointer` di semua elemen klik | Ya |
| Tema gelap default `#0F172A`, aksen `#22C55E` | Tidak: PRD (terang default, brand `#00A982`) |
| Font Fira Sans / Fira Code | Tidak: PRD (Inter) |
| GSAP scroll reveal | Tidak: PRD (tanpa GSAP) |
| Pola "Real-Time / Operations Landing" | Tidak relevan (app internal, bukan landing page) |

## Gaya
Sejak 6 Des 2026: gaya Apple (macOS System Settings / iOS grouped), skill `apple-look` + `apple-motion` + `impeccable`. Latar abu "grouped" (`--bg #F2F2F7`, gelap `#000`), kartu putih tanpa border (hairline lewat bayangan 0.5 px), sidebar & topbar = material tembus pandang (`--material` + `backdrop-filter`), menu aktif terisi `--brand-700`, tombol "bordered" (`--fill` abu transparan) + primer terisi, tab & pilihan hadir/izin/absen = segmented control (thumb `--thumb`), badge kapsul. Tidak ada label uppercase-tracked dan tidak ada garis warna di satu sisi.

Garis (`--border`, `--border-strong`) sengaja tipis; kedalaman datang dari bayangan (`--shadow-xs` input, `--shadow-sm` kartu). Tabel `.table` dengan > 25 baris otomatis dipaginasi di browser (25/halaman, ikut pencarian `data-filter-table`); nomor halaman tampil sebagai segmented control `.pg`. Tabel berkelompok atau yang sudah dipaginasi server diberi `data-no-paginate`.

Tema: semua warna ditulis sekali sebagai `light-dark(terang, gelap)`; `:root` ikut sistem, `<html data-theme="light|dark">` (dari cookie `theme`, dirender server lewat `theme_attr()`) memaksa salah satu. Tombol ikon bulan/matahari di topbar menggantinya, dengan keterangan saat hover/fokus (`.tip`). Logo pakai `brand_logo()` (dua gambar, CSS menyembunyikan yang tidak cocok).

Liquid Glass (`--glass`, `--glass-thick`, `--glass-edge`, `--glass-blur`) hanya di lapisan fungsional yang mengambang: sidebar (panel kaca mengambang di desktop, drawer di mobile), tombol lonceng/akun/menu di topbar (kapsul kaca, membesar 1.08 saat ditekan), menu akun, autocomplete, dialog. Topbar tidak punya bar padat: konten memudar + blur di bawahnya (scroll edge effect). Kartu, tabel, form tetap padat. Dropdown = pop-up button macOS: tombol terisi `--fill` tanpa border, chevron atas-bawah di kotak 20 px warna brand. Di browser yang mendukung `appearance: base-select` (Chrome/Edge baru) daftar pilihannya menu kaca dengan centang di pilihan aktif dan sorotan brand; browser lain memakai daftar bawaan. Kolom tanggal/jam memakai bentuk yang sama (date picker ringkas): tombol terisi, ikon kalender/jam di kotak brand, segmen yang diedit disorot brand. Kalender bawaan browser diganti popover kaca `.dp` (app.js) untuk mouse/trackpad: bulan + panah, hari Senin–Minggu, hari ini hijau, terpilih isian brand, menghormati `min`/`max`, keyboard Alt+↓ lalu panah/PageUp/PageDown/Enter. Di layar sentuh tetap picker bawaan HP. Dropdown dengan > 10 pilihan (tutor, siswa, program, dst.) bisa dicari: klik atau ketik huruf membuka panel kaca `.sp` dengan kolom "Cari…" di atas daftar (app.js); `<select>` aslinya tetap menyimpan nilai, jadi `data-autosubmit` dan form jalan seperti biasa. Label filter yang sebaris dengan tombol memakai `.field-inline` (label di kiri) supaya tidak turun sendiri. Kolom jam masih memakai picker bawaan. Mockup = acuan tata letak, bukan piksel.

## Token (semua ada di `htdocs/assets/app.css` `:root`, tanpa hex mentah di template)

| Token | Terang | Gelap | Pakai |
| --- | --- | --- | --- |
| `--brand-500` | `#00A982` | `#3CDDB2` (mint, hue sama; ≈10:1 di hitam) | logo, menu aktif, ikon, cincin fokus, garis grafik, angka KPI ≥ 24 px |
| `--brand-700` | `#008566` | `#3CDDB2` (teks di atasnya `#03140F`) | latar tombol utama, link (4,62:1 di putih) |
| `--on-brand` | `#FFFFFF` | `#0F172A` | teks di atas tombol utama |
| `--bg` | `#F2F2F7` | `#000000` | latar halaman |
| `--surface` | `#FFFFFF` | `#1C1C1E` | kartu, latar utama |
| `--fill` / `--fill-2` | abu 12 % / 20 % | abu 24 % / 36 % | latar tombol, track segmented, hover |
| `--material` | putih 72 % | `#1C1C1E` 72 % | sidebar, topbar, menu (dengan blur) |
| `--text-muted` | `#5E5E63` (5,8:1 di `--bg`) | `#A1A1A6` (6,6:1) | teks sekunder |
| `--accent` | `#95D001` | `#95D001` | KHUSUS "Sesi Tambahan", ikon `#1E293B` di atasnya |
| `--st-available-bg` / `-fg` | `#DBEAFE` / `#1E40AF` | `#1E3352` / `#BFDBFE` | Tersedia (latar lembut + ikon gelap) |
| `--st-unavailable-bg` / `-fg` | `#FEE2E2` / `#B91C1C` | `#3F1D24` / `#FECACA` | Tidak Bersedia |
| `--st-class` | `#475569` | `#475569` | Terisi kelas (teks putih) |
| `--st-empty-border` | `#CBD5E1` | `#475569` | Belum diisi |

Status selalu disertai ikon/teks, tidak hanya warna.

## Tipografi
SF Pro di perangkat Apple (`-apple-system`), Inter (Google Fonts) di Windows/Android. Tracking ikut ukuran: judul -0.022em, body -0.006em. `tabular-nums` di tabel, grid, angka dashboard.

## Bentuk
Radius 7 px sel grid · 10 px tombol & input · 16 px kartu · 22 px modal · kapsul untuk badge/chip. `shadow-sm` kartu, `shadow-md` menu/popover/modal/drawer.

## Gerak
Satu kurva: `--spring` (spring critically damped, response 0.35 s, 400 ms, tanpa overshoot). Tombol mengecil 0.96 saat ditekan; dialog muncul seperti sheet (skala + blur, keluar lebih cepat di jalur sama); menu akun & autocomplete muncul dari pemicunya; drawer mobile = panel kaca mengambang; perpindahan halaman = View Transitions (sidebar & topbar diam, konten cross-fade). `prefers-reduced-motion` mematikan semua gerak, `prefers-reduced-transparency` membuat material padat, `prefers-contrast: more` menebalkan garis.

## Ikon
SVG inline Lucide, hanya yang dipakai, di `htdocs/app/views/icons.php`.

## Aksesibilitas
Kontras teks ≥ 4.5:1 di dua tema · fokus terlihat (`--brand-500` outline 2 px) · grid availability: panah pindah sel, Spasi memutar status · tombol ikon ber-`aria-label` · label form selalu terlihat · error dekat field + `aria-live` · target sentuh ≥ 44 px (sel grid desktop ≥ 32 px; mode satu hari 44 px).

## Layout
Sidebar kiri (≥ 1024 px), menu atas yang bisa dibuka (< 1024 px). Header: judul, lonceng notifikasi, menu akun. Scroll horizontal hanya di dalam kontainer tabel/grid. Diuji di 375/768/1024/1440.

## Checklist pra-rilis
- [ ] Kontras teks ≥ 4.5:1 terang & gelap
- [ ] Semua aksi bisa dengan keyboard, fokus terlihat
- [ ] Tidak ada scroll horizontal halaman di 375 px
- [ ] Label form terlihat, error diumumkan
- [ ] Tidak ada request ke domain selain app & Google Fonts
- [ ] `prefers-reduced-motion` dihormati
