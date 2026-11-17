# User Flows — WEB 3x3

## 1. Login dan Dashboard
1. User membuka aplikasi.
2. User login menggunakan akun yang tersedia pada starter kit.
3. Backend memvalidasi sesi dan memuat hanya data milik user terotentikasi.
4. Dashboard menampilkan ringkasan pertandingan, turnamen, tim basket, dan pintasan aksi cepat.

## 2. Membuat Regular Game
1. Operator memilih menu `Create Game` $\rightarrow$ `Regular Game`.
2. Mengisi informasi pertandingan (nomor game, nama kompetisi, tanggal/jam, venue, court).
3. Mengatur konfigurasi periode (default: 1 periode @ 10 menit, target skor 21 poin, target overtime 2 poin).
4. Melakukan setup Team A dan Team B:
   - Memilih `Use Saved Basketball Team` (mengambil dari master `basketball_teams`); atau
   - Memilih `Create Temporary Team` (menginput nama tim dan warna langsung di form).
5. Jika tim tersimpan: memilih pemain dari roster master `players`.
6. Jika tim sementara: menginput daftar nama dan nomor jersey pemain sementara.
7. Menetapkan status captain dan starter.
8. Menetapkan officials (Crew Chief, Umpire) jika diperlukan.
9. Review ringkasan game.
10. Simpan $\rightarrow$ Backend menjalankan transaksi database (membuat `games`, `game_teams`, `game_players`, `game_officials`, `game_periods`, dan initial possession) $\rightarrow$ Mengarahkan ke layar Live Game.

## 3. Membuat Tournament
1. Operator memilih menu `Tournaments` $\rightarrow$ `Create Tournament`.
2. Mengisi nama turnamen, deskripsi, tanggal mulai/selesai, venue, dan status.
3. Simpan Tournament.
4. Mendaftarkan peserta: memilih Basketball Team (`basketball_teams`) milik user ke dalam turnamen.
5. Memastikan masing-masing tim peserta memiliki roster pemain yang memadai.

## 4. Membuat Tournament Game
1. Operator membuka detail Tournament.
2. Memilih `Create Tournament Game`.
3. Memilih dua Basketball Team peserta turnamen sebagai Sisi A dan Sisi B.
4. Memilih subset pemain dari roster master tim untuk didaftarkan ke roster pertandingan ini.
5. Mengisi jadwal, nomor pertandingan, court, dan officials.
6. Simpan $\rightarrow$ Transaksi database menyalin snapshot tim dan pemain $\rightarrow$ Membuka layar Live Game.

## 5. Live Game — Kontrol Game Clock
1. Operator menekan tombol `Start Clock`.
2. Backend mencatat `clock_running = true` dan `clock_updated_at = now()`.
3. Frontend menjalankan hitung mundur visual secara lokal.
4. Operator menekan tombol `Pause Clock`.
5. Backend menghitung sisa waktu terakhir, menyimpan ke `clock_remaining_seconds`, mengubah `clock_running = false`, dan mencatat `clock_updated_at = now()`.
6. **Jika browser di-reload saat clock berjalan**: Frontend mengambil state dari server, lalu langsung menghitung sisa waktu aktual menggunakan formula selisih waktu `clock_updated_at` dengan waktu saat ini.

## 6. Live Game — Mencatat MADE & Deteksi 21 Poin
1. Operator memilih pemain penembak dari daftar roster.
2. Menekan tombol utama `MADE`.
3. Memilih subjenis tembakan (Jump Shot, Layup, Dunk, Hook Shot, dll).
4. **Operator memilih nilai tembakan**: tombol `1 Point`, `2 Points`, atau `Free Throw (1 Pt)`.
5. Operator mengklik titik lokasi tembakan pada Half-Court Shot Chart (koordinat relatif $0-100$ dicatat murni untuk analisis spasial dan visualisasi).
6. Sistem menampilkan prompt guided opsional: `Ada Assist?`.
   - Jika Ya: operator memilih pemain pengumpan (satu tim). Sistem menyimpan event assist dengan `event_role = 'ASSIST'` dan `event_type = NULL` pada Play yang sama.
   - Jika Tidak: lewati.
7. Simpan Play $\rightarrow$ Skor tim bertambah, possession otomatis berpindah ke tim lawan.
8. **Pemeriksaan Kondisi Kemenangan 21 Poin**:
   - Jika skor tim penembak mencapai $\ge 21$ poin pada waktu reguler, sistem menampilkan banner peringatan: *"Tim [Nama Tim] telah mencapai 21 poin. Selesaikan pertandingan?"*.
   - Operator dapat mengklik **[Selesaikan Pertandingan]** untuk mengunci status final, atau **[Lanjutkan]** jika terjadi kesalahan input atau ingin melakukan koreksi.

## 7. Live Game — Mencatat MISSED
1. Operator memilih pemain penembak.
2. Menekan tombol utama `MISSED`.
3. Memilih subjenis tembakan dan memilih nilai percobaan (1 PT / 2 PT).
4. Mengklik titik lokasi tembakan pada Half-Court Shot Chart.
5. Sistem menampilkan guided prompt: `Catat Rebound?`.
   - Jika Ya: operator memilih pemain yang mengambil rebound.
   - Sistem mendeteksi otomatis: jika pemain berasal dari tim penembak $\rightarrow$ *Offensive Rebound* (possession tetap); jika dari tim lawan $\rightarrow$ *Defensive Rebound* (possession beralih).
   - Rebound disimpan dengan `event_role = 'REBOUND'` dan `event_type = NULL`.
   - Jika Tidak: lewati (possession tidak diubah otomatis; operator dapat mengatur manual).
6. Simpan Play.

## 8. Live Game — Mencatat FOUL
1. Operator memilih pemain/tim pelanggar.
2. Menekan tombol utama `FOUL`.
3. Memilih subjenis: Personal, Offensive, Technical, Unsportsmanlike, Other.
4. Memilih pemain yang dilanggar (*foul drawn*, opsional).
5. Memilih konsekuensi (No Free Throw, Free Throw, Possession Change).
6. Jika *Offensive Foul*: sistem otomatis memindahkan possession ke tim lawan (tanpa mencatat duplikasi turnover).
7. Jika foul lainnya: possession tidak otomatis berpindah; mengikuti arahan situasi pertandingan.
8. Simpan Play.

## 9. Live Game — Mencatat TURNOVER
1. Operator memilih pemain yang melakukan turnover.
2. Menekan tombol utama `TURNOVER`.
3. Memilih subjenis: Bad Pass, Traveling, Double Dribble, Out of Bounds, dll.
4. Sistem menampilkan guided prompt: `Ada Steal oleh lawan?`.
   - Jika Ya: memilih pemain lawan yang merebut bola. Disimpan sebagai `event_role = 'STEAL'` dan `event_type = NULL`.
   - Jika Tidak: lewati.
5. Simpan Play $\rightarrow$ Possession otomatis berpindah ke tim lawan.

## 10. Alur Overtime (Babak Tambahan)
1. Ketika Game Clock reguler mencapai `00:00` dan skor kedua tim imbang:
2. Sistem menghentikan clock reguler dan memunculkan dialog/banner: *"Waktu reguler berakhir imbang ([Skor] - [Skor]). Masuk ke Babak Overtime?"*.
3. Operator mengonfirmasi: sistem membuat periode Overtime baru.
4. **Aturan Kemenangan Overtime**: Target kemenangan adalah tim pertama yang mencetak **2 poin** di Overtime.
5. Pertandingan berjalan dengan aturan 3x3 normal.
6. Saat ada tim yang berhasil mengumpulkan 2 poin di Overtime, sistem menampilkan banner peringatan kemenangan Overtime: *"Tim [Nama Tim] mencetak 2 poin di Overtime. Selesaikan pertandingan?"*.
7. Operator meninjau dan menekan tombol konfirmasi untuk menyelesaikan game.

## 11. Koreksi Manual Possession
1. Operator melihat indikator tim penyerang (*offense*).
2. Jika tidak sesuai dengan situasi lapangan, operator menekan tombol tim yang benar (Kiri/Kanan).
3. Backend menyimpan record baru pada `game_possession_changes` dengan sumber `MANUAL` dan alasan yang diinputkan.
4. Scoreboard langsung memperbarui indikator tanpa mempengaruhi event statistik pemain.

## 12. Mengoreksi atau Membatalkan Action (Audit Void)
1. Operator membuka Action Log pada sisi layar live game.
2. Memilih Play atau Event yang salah.
3. Memilih tombol `Edit` atau `Void Event`.
4. Mengisi alasan koreksi (misalnya: salah memilih nomor jersey atau salah menentukan jenis foul).
5. Backend memproses *soft cancellation* (`voided_at = now()`), merekalibrasi skor tim, urutan possession, dan statistik pemain secara atomik.
6. Action Log dan Scoreboard langsung terbarui secara konsisten.

## 13. Menyelesaikan Game (Finish Game)
1. Operator menekan tombol `Finish Game` (dapat dipicu manual kapan saja atau melalui konfirmasi kondisi kemenangan 21 poin / overtime).
2. Sistem memverifikasi validitas state game dan meminta konfirmasi akhir.
3. Mengubah status game menjadi `FINISHED` dan mencatat `finished_at = now()`.
4. Menghentikan Game Clock.
5. Mengarahkan operator ke halaman Match Report & History.

## 14. Melihat Match Report dan Mencetak Statistik (Print & Save as PDF)
1. Operator membuka halaman laporan pertandingan (`/games/{game}/report`) baik langsung setelah menyelesaikan game maupun dari menu `Match History`.
2. Backend menghitung statistik pertandingan secara instan dari seluruh `game_events` valid (`voided_at IS NULL`) dan memuat data snapshot pertandingan.
3. Operator memeriksa tampilan laporan:
   - **Match Summary**: identitas game, nama kompetisi, tanggal, venue, court, officials, skor akhir kedua tim, penanda pemenang (*Winner*), durasi total, dan periode.
   - **Team Statistics Comparison**: tabel perbandingan head-to-head kedua tim.
   - **Player Box Score Table**: tabel lengkap kedua tim mencakup 12 metrik performa pemain (PTS, FGM/FGA, 1PM/1PA, 2PM/2PA, FTM/FTA, OREB, DREB, REB, AST, STL, TO, PF) beserta baris total tim.
   - **Shot Chart Report**: visualisasi titik tembakan pada lapangan half-court 3x3.
4. **Alur Print Preview dan Cetak A4**:
   - Operator menekan tombol `Print Preview` untuk melihat simulasi tata letak lembar cetak A4.
   - Operator menekan tombol `Cetak / Simpan PDF`.
   - Browser memunculkan dialog pencetakan bawaan sistem (`window.print()`).
   - Operator dapat langsung mencetak ke printer fisik atau memilih destinasi `Save as PDF` untuk menyimpan file PDF resmi ke komputer.
   - CSS Print Stylesheet otomatis menyembunyikan navbar, tombol, dan sidebar, serta mencegah tabel terpotong di tengah baris (`break-inside: avoid;`).
5. **Koreksi Data**: Jika sewaktu-waktu ada event historis yang di-void atau dikoreksi, operator cukup merefresh halaman laporan untuk langsung melihat statistik terbaru yang akurat tanpa jeda cache.
