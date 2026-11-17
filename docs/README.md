# WEB 3x3 — Project Documentation

Dokumentasi ini menjadi sumber acuan utama untuk perencanaan dan implementasi WEB 3x3 menggunakan AI Coding Agent (Google Antigravity atau agent lain).

## Urutan membaca

1. `PROJECT_OVERVIEW.md` — tujuan, ruang lingkup, dan konsep produk.
2. `REQUIREMENTS.md` — kebutuhan fungsional dan nonfungsional.
3. `BUSINESS_RULES.md` — aturan bisnis pertandingan, scoring, action, possession, dan statistik.
4. `USER_FLOWS.md` — alur penggunaan aplikasi.
5. `DATABASE_DESIGN.md` — rancangan tabel, relasi, constraint, dan skema database.
6. `SYSTEM_ARCHITECTURE.md` — arsitektur teknis dan stack aplikasi.
7. `UI_UX_GUIDELINES.md` — panduan antarmuka dan interaksi operator.
8. `IMPLEMENTATION_PLAN.md` — urutan pengerjaan dan pengujian.
9. `AGENTS.md` — instruksi kerja untuk AI Coding Agent.

## Status keputusan final

Keputusan arsitektur dan produk yang sudah ditetapkan:
- **Teknologi**: Monolitik modern dengan **Laravel 13**, **Inertia.js v3**, **Vue 3 Composition API**, **TypeScript**, **Tailwind CSS v4**, **Reka UI / shadcn-vue**, **Laravel Wayfinder**, **PostgreSQL**, dan memanfaatkan sistem autentikasi dari starter kit yang sudah ada. Bukan decoupled SPA terpisah, Bootstrap 5, Axios, atau Pinia.
- **Entitas Tim Basket**: Menggunakan tabel `basketball_teams` agar tidak bertabrakan dengan tabel `teams` (workspace) bawaan starter kit. Fitur workspace bawaan dipertahankan hingga seluruh dependensinya selesai dievaluasi.
- **Mode Pertandingan**: Mendukung Regular Game (bisa tim/pemain tersimpan atau sementara) dan Tournament Game (memakai tim dan roster terdaftar).
- **Kepemilikan Privat**: Setiap user hanya dapat melihat dan mengelola data miliknya sendiri (ditegakkan di backend policy/query).
- **Master Data vs Snapshot**: Satu pemain master terhubung ke satu tim basket master. Perubahan master data tidak mengubah riwayat pertandingan lama karena game menyimpan snapshot (`game_teams`, `game_players`, `game_officials`).
- **Empat Action Utama**: Hanya `MADE`, `MISSED`, `FOUL`, `TURNOVER` yang menjadi tombol utama di UI.
- **Detail / Related Action**: Assist, Rebound, Steal, Foul Drawn, dan Free Throw dicatat sebagai detail kontekstual (bukan tombol utama) dan dikelompokkan dalam satu `Play`.
- **Tabel Event**: Satu tabel `game_events` menggunakan `event_role` dan `event_type`. Baris `PRIMARY` wajib memiliki `event_type`, sedangkan baris related events memiliki `event_type` NULL.
- **Kemenangan & Overtime FIBA 3x3**:
  - Tim yang mencapai 21 poin atau lebih pada waktu reguler memenangkan pertandingan.
  - Jika waktu reguler habis dengan skor imbang, pertandingan masuk Overtime.
  - Tim pertama yang mencetak 2 poin pada Overtime memenangkan pertandingan.
  - Sistem menampilkan indikator kondisi kemenangan dan meminta konfirmasi operator sebelum mengunci status pertandingan.
- **Shot Chart**: Menggunakan tampilan half-court 3x3 dengan koordinat relatif ternormalisasi ($0-100$). Nilai tembakan (1 atau 2 poin) dipilih secara eksplisit oleh operator; koordinat hanya untuk visualisasi dan analisis spasial zona, bukan penentu otomatis nilai poin di MVP.
- **Possession**: Tombol manual kiri/kanan dan transisi otomatis untuk kejadian deterministik (FG made, turnover, defensive rebound, offensive foul). Situasi non-deterministik memerlukan aksi lanjutan atau konfirmasi operator.
- **Game Clock**: Dikelola dengan `clock_remaining_seconds`, `clock_running`, dan `clock_updated_at`. State dipulihkan akurat setelah reload tanpa penyimpanan ke database setiap detik.
- **Shot Clock**: Di luar ruang lingkup (out of scope). Tidak ada timer, kontrol, atau kolom Shot Clock di MVP.
- **Statistik & Match Report**: Dihitung secara dinamis dari event valid (`voided_at IS NULL`) sebagai sumber kebenaran tunggal. Menyediakan Match Report & Printable Statistics (Match Summary, Team Comparison, Player Box Score 12 metrik, Print Preview, dan browser Print/Save as PDF A4).

## Catatan penting

Dokumen ini adalah acuan resmi produk dan teknis. Setiap implementasi harus merujuk pada keputusan yang tercantum di sini. Jangan mengubah keputusan yang telah ditetapkan tanpa persetujuan eksplisit dari user.
