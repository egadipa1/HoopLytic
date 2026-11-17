# User Flows — WEB 3x3

## 1. Login dan Dashboard
1. User membuka aplikasi.
2. User login.
3. Backend mengembalikan hanya data milik user.
4. Dashboard menampilkan ringkasan, game terbaru, dan pintasan fitur.

## 2. Membuat Regular Game
1. Pilih `Create Game` → `Regular Game`.
2. Isi informasi pertandingan.
3. Atur jumlah dan durasi periode.
4. Setup Team A dan Team B.
5. Untuk masing-masing tim, pilih:
   - `Use Saved Team`; atau
   - `Create Temporary Team`.
6. Jika saved team, pilih pemain dari roster.
7. Jika temporary team, input nama tim dan pemain sementara.
8. Pilih starter/captain sesuai kebutuhan.
9. Tetapkan official jika tersedia.
10. Review konfigurasi.
11. Simpan dan buka Live Game.

## 3. Membuat Tournament
1. Pilih `Create Tournament`.
2. Isi nama, deskripsi, tanggal, lokasi, dan status.
3. Simpan Tournament.
4. Tambahkan Team yang sudah ada atau buat Team baru.
5. Kelola roster pemain pada masing-masing Team.
6. Buka Tournament detail.

## 4. Membuat Tournament Game
1. Buka Tournament.
2. Pilih `Create Game`.
3. Pilih dua Team peserta.
4. Pilih subset Player dari roster masing-masing Team.
5. Isi jadwal, venue, court, official, dan konfigurasi periode.
6. Review snapshot tim/pemain.
7. Simpan dan buka Live Game.

## 5. Live Game — Mencatat MADE
1. Pilih pemain penembak.
2. Pilih action `MADE`.
3. Pilih jenis shot.
4. Pilih nilai 1 atau 2 poin (atau Free Throw).
5. Pilih titik lokasi untuk field goal pada half-court.
6. Sistem memperbarui skor.
7. Sistem menawarkan `Assist?`.
8. Jika ada, pilih pemain assist; jika tidak, lewati.
9. Simpan Play.
10. Possession berpindah otomatis untuk made field goal; free throw mengikuti konteks aturan.

## 6. Live Game — Mencatat MISSED
1. Pilih pemain penembak.
2. Pilih action `MISSED`.
3. Pilih jenis shot dan nilai percobaan.
4. Pilih titik lokasi.
5. Sistem menawarkan `Rebound?`.
6. Jika ada, pilih pemain rebound.
7. Sistem menentukan offensive/defensive rebound berdasarkan tim pemain.
8. Simpan Play.
9. Possession diperbarui jika rebound tercatat; jika tidak, operator dapat menentukan manual.

## 7. Live Game — Mencatat FOUL
1. Pilih pemain/tim pelaku.
2. Pilih action `FOUL`.
3. Pilih subjenis foul.
4. Pilih pemain yang terkena jika diketahui.
5. Tentukan konsekuensi/free throw jika berlaku.
6. Sistem menerapkan possession otomatis hanya untuk kondisi deterministik.
7. Jika kondisi tidak pasti, sistem meminta konfirmasi operator.
8. Simpan Play.

## 8. Live Game — Mencatat TURNOVER
1. Pilih pemain pelaku.
2. Pilih action `TURNOVER`.
3. Pilih subjenis turnover.
4. Sistem menawarkan `Steal?`.
5. Jika ada, pilih pemain lawan yang melakukan steal.
6. Sistem memindahkan possession ke lawan.
7. Simpan Play.

## 9. Manual Possession Correction
1. Operator melihat indikator tim offense.
2. Jika salah, tekan tombol sisi tim yang benar.
3. Sistem menyimpan perubahan sebagai manual correction.
4. Action Log/riwayat state mencatat waktu dan alasan perubahan.
5. Statistik action tidak berubah hanya karena possession dikoreksi.

## 10. Mengoreksi Action
1. Operator membuka Play terkait.
2. Pilih event yang salah.
3. Pilih edit atau void.
4. Masukkan alasan koreksi.
5. Backend memvalidasi ulang urutan event, skor, possession, dan related action.
6. Sistem memperbarui statistik dan tampilan log.

## 11. Menyelesaikan Game
1. Operator memilih Finish Game.
2. Sistem memastikan game state valid.
3. Simpan waktu selesai dan status final.
4. Hitung/ambil statistik dari event valid.
5. Tampilkan Match Report.
6. Game masuk ke Match History milik user.
