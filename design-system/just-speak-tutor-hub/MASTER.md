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
Minimalism, sudut membulat, bayangan halus, kepadatan tinggi ala dashboard, warna brand Just Speak. Mockup = acuan tata letak, bukan piksel.

## Token (semua ada di `htdocs/assets/app.css` `:root`, tanpa hex mentah di template)

| Token | Terang | Gelap | Pakai |
| --- | --- | --- | --- |
| `--brand-500` | `#00A982` | `#00A982` | logo, menu aktif, ikon, cincin fokus, garis grafik, angka KPI ≥ 24 px |
| `--brand-700` | `#008566` | `#00A982` | latar tombol utama, link (4,62:1 di putih) |
| `--on-brand` | `#FFFFFF` | `#0F172A` | teks di atas tombol utama |
| `--bg` | `#F8FAFC` | `#0F172A` | latar halaman |
| `--surface` | `#FFFFFF` | `#1B2336` | kartu, latar utama |
| `--accent` | `#95D001` | `#95D001` | KHUSUS "Sesi Tambahan", ikon `#1E293B` di atasnya |
| `--st-available-bg` / `-fg` | `#DBEAFE` / `#1E40AF` | `#1E3352` / `#BFDBFE` | Tersedia (latar lembut + ikon gelap) |
| `--st-unavailable-bg` / `-fg` | `#FEE2E2` / `#B91C1C` | `#3F1D24` / `#FECACA` | Tidak Bersedia |
| `--st-class` | `#475569` | `#475569` | Terisi kelas (teks putih) |
| `--st-empty-border` | `#CBD5E1` | `#475569` | Belum diisi |

Status selalu disertai ikon/teks, tidak hanya warna.

## Tipografi
Inter 400/500/600/700 (Google Fonts), fallback `system-ui, sans-serif`. `tabular-nums` di tabel, grid, angka dashboard.

## Bentuk
Radius 6 px sel grid & badge · 8 px tombol & input · 12 px kartu · 16 px modal. `shadow-sm` kartu, `shadow-md` dropdown/popover/modal; tanpa bayangan di sel tabel/grid dan tombol.

## Gerak
Hanya transisi hover/focus 150–200 ms; `prefers-reduced-motion` mematikan transisi.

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
