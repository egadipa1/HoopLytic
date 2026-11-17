# WEB 3x3 — Project Documentation

Dokumentasi ini menjadi sumber acuan utama untuk perencanaan dan implementasi WEB 3x3 menggunakan AI Coding Agent (Google Antigravity atau agent lain).

## Urutan membaca

1. `PROJECT_OVERVIEW.md` — tujuan, ruang lingkup, dan konsep produk.
2. `REQUIREMENTS.md` — kebutuhan fungsional dan nonfungsional.
3. `BUSINESS_RULES.md` — aturan bisnis pertandingan, action, possession, dan statistik.
4. `USER_FLOWS.md` — alur penggunaan aplikasi.
5. `DATABASE_DESIGN.md` — rancangan tabel, relasi, dan constraint.
6. `SYSTEM_ARCHITECTURE.md` — arsitektur teknis.
7. `UI_UX_GUIDELINES.md` — panduan antarmuka.
8. `IMPLEMENTATION_PLAN.md` — urutan pengerjaan dan pengujian.
9. `AGENTS.md` — instruksi kerja untuk AI Coding Agent.

## Status keputusan

Keputusan yang sudah ditetapkan:
- Aplikasi mencatat pertandingan basket 3x3.
- Ada Regular Game dan Tournament Game.
- Setiap user hanya dapat melihat dan mengelola data miliknya sendiri.
- Regular Game dapat memakai tim/pemain tersimpan atau data sementara.
- Tournament memakai tim dan roster tersimpan.
- Satu pemain master hanya terhubung ke satu tim.
- Data tim dapat diedit; pertandingan menyimpan snapshot agar riwayat tidak berubah.
- Empat action utama: `MADE`, `MISSED`, `FOUL`, `TURNOVER`.
- Action lanjutan seperti Assist, Rebound, Steal, dan Foul Drawn menjadi detail/related action, bukan tombol utama.
- Action yang saling berkaitan dikelompokkan dalam satu `Play`.
- Shot chart memakai half-court.
- Possession memiliki tombol manual kiri/kanan dan perubahan otomatis berdasarkan action yang dapat ditentukan.
- Game Clock dibutuhkan; Shot Clock tidak dibuat karena ditangani perangkat pertandingan.
- Statistik dihitung dari event yang valid.

## Catatan penting

Dokumen ini adalah rancangan produk dan teknis awal, bukan klaim bahwa seluruh aturan pertandingan resmi sudah difinalisasi. Aturan possession setelah situasi foul/free throw yang bergantung pada peraturan kompetisi harus dikonfigurasi atau dikonfirmasi operator. Jangan mengasumsikan perpindahan possession untuk semua jenis foul.

Jika keputusan baru dibuat, perbarui dokumen terkait secara konsisten. Jangan mengubah keputusan yang sudah ditetapkan tanpa persetujuan user.
