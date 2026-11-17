# Project Overview — WEB 3x3

## 1. Ringkasan

WEB 3x3 adalah aplikasi web untuk mengelola dan mencatat pertandingan basket 3x3. Aplikasi menyediakan pembuatan pertandingan biasa maupun pertandingan dalam turnamen, pencatatan action secara langsung, pengelolaan possession, shot chart, statistik, serta riwayat pertandingan.

Fokus produk bukan menggantikan seluruh perangkat pertandingan meja. Aplikasi berfungsi sebagai sistem pencatatan pertandingan dan statistik. Perangkat shot clock tetap terpisah dan ditangani oleh perangkat fisik pertandingan.

## 2. Tujuan

- Mempercepat pencatatan pertandingan 3x3 secara real-time.
- Mencatat action pemain secara terstruktur dan berurutan berbasis `Play`.
- Menghasilkan statistik pemain dan tim secara konsisten langsung dari event valid.
- Menyimpan titik lokasi tembakan relatif untuk analisis zona spasial.
- Mempertahankan riwayat pertandingan meskipun data master tim basket atau pemain diubah/dihapus.
- Mendukung pertandingan tanpa proses pendaftaran tim terlebih dahulu (tim sementara).
- Mengakomodasi aturan kemenangan dan overtime FIBA 3x3 dengan kontrol operator yang aman.

## 3. Pengguna dan privasi

Setiap akun memiliki ruang data privat. User hanya dapat mengakses Tournament, Game, Basketball Team, Player, Official, dan laporan yang dimilikinya.

Semua pemeriksaan kepemilikan wajib dilakukan di backend (via Policy dan query scope), bukan hanya dengan menyembunyikan menu atau data di antarmuka frontend.

## 4. Mode pertandingan

### 4.1 Regular Game

Regular Game dapat dibuat langsung tanpa Tournament.

Untuk masing-masing sisi/tim, user dapat:
- Memilih tim basket tersimpan (`basketball_teams`) dan mengambil roster yang tersedia; atau
- Membuat identitas tim sementara khusus pertandingan dan menginput pemain sementara.

Data sementara disimpan sebagai snapshot pertandingan (`game_teams` dan `game_players`), bukan sebagai master data. Pengguna juga boleh memakai tim tersimpan dalam Regular Game.

### 4.2 Tournament Game

Tournament Game dibuat di dalam Tournament.

Alur dasarnya:
1. Buat Tournament.
2. Daftarkan tim basket master (`basketball_teams`) sebagai peserta tournament.
3. Tim memiliki roster pemain master (`players`).
4. Buat Game dan pilih dua peserta Tournament.
5. Pilih pemain yang masuk roster pertandingan dari roster tim.
6. Jalankan pertandingan dan simpan hasil/statistik.

Roster pertandingan boleh mengambil sebagian pemain dari roster tim. Seluruh data tim dan pemain pertandingan disalin sebagai snapshot ke `game_teams` dan `game_players`.

## 5. Prinsip data

- Master data dan snapshot pertandingan dipisahkan secara tegas.
- Entitas tim basket dinamai `basketball_teams` agar tidak bertabrakan dengan tabel `teams` bawaan starter kit workspace.
- `basketball_teams` dan `players` master dapat diedit tanpa merusak data lama.
- Player master hanya menjadi anggota satu `basketball_team`.
- Menggunakan pemain untuk tim lain berarti membuat record Player baru pada tim tersebut.
- Snapshot pertandingan (`game_teams`, `game_players`, `game_officials`) tidak ikut berubah ketika master data diedit atau dihapus.
- Regular Game tidak diwajibkan memiliki relasi ke master data.
- Riwayat pertandingan selalu disimpan setelah game dibuat.

## 6. Pencatatan pertandingan

Live Game memuat:
- Scoreboard dua tim dengan warna identitas tim.
- Game Clock (start, pause, resume) berbasis `clock_remaining_seconds`, `clock_running`, dan `clock_updated_at`.
- Indikator possession/offense dengan kontrol manual kiri/kanan.
- Pemilihan pemain dari roster game.
- Empat action utama: MADE, MISSED, FOUL, TURNOVER.
- Guided follow-up untuk detail seperti Assist, Rebound, Steal, Foul Drawn, dan Free Throw.
- Half-court shot chart (koordinat relatif $0-100$).
- Action Log berbasis Play.
- Deteksi kondisi kemenangan FIBA 3x3 (21 poin di waktu reguler atau 2 poin di overtime) dengan banner konfirmasi operator.

## 7. Empat action utama

### MADE
Tembakan berhasil. Menyimpan pemain penembak, jenis tembakan, nilai poin (1 atau 2 poin untuk field goal, 1 poin untuk free throw — dipilih oleh operator), koordinat relatif lokasi tembakan, dan assist opsional.

### MISSED
Tembakan gagal. Menyimpan pemain penembak, jenis tembakan, nilai percobaan (1 atau 2 poin, dipilih oleh operator), koordinat lokasi tembakan, serta rebound opsional.

### FOUL
Pelanggaran. Menyimpan pemain/tim pelaku, jenis foul, pemain yang terkena (foul drawn, jika diketahui), dan konsekuensi/free throw jika relevan.

### TURNOVER
Kehilangan penguasaan bola. Menyimpan pemain/tim pelaku, subjenis turnover, serta steal opsional oleh pemain lawan.

Assist, Rebound, Steal, Foul Drawn, dan Free Throw **bukan tombol action utama**. Semuanya dicatat sebagai detail atau related event yang terhubung dalam `Play` yang sama.

## 8. Shot chart

Shot chart menggunakan tampilan half-court 3x3. Koordinat disimpan relatif ($0–100$ pada sumbu X dan Y), bukan berdasarkan pixel layar.

Aturan MVP:
- Nilai tembakan (1 atau 2 poin) **dipilih secara eksplisit oleh operator**, bukan ditentukan secara otomatis oleh koordinat.
- Koordinat titik tembakan digunakan murni untuk visualisasi antarmuka dan agregasi analisis zona spasial (attempt, made, missed per zona, heatmap, shot chart report).
- Pembagian zona analitik mengikuti geometri lapangan dan busur garis 2-poin 3x3.

## 9. Game Clock dan Shot Clock

Game Clock termasuk ruang lingkup:
- Start, pause, resume, dan perpindahan periode.
- Durasi periode yang dapat diatur.
- Status otoritatif disimpan di server menggunakan `clock_remaining_seconds`, `clock_running`, dan timestamp `clock_updated_at`.
- Pemulihan state waktu yang akurat setelah reload browser tanpa memerlukan penulisan query ke database setiap detik.

Shot Clock **tidak termasuk** ruang lingkup MVP:
- Tidak boleh ada kolom, timer, kontrol, atau UI Shot Clock pada MVP.
- Shot clock ditangani sepenuhnya oleh operator perangkat fisik lapangan.

## 10. Aturan Skor dan Kemenangan FIBA 3x3

- **Skor Reguler**: Tembakan di dalam busur = 1 poin, di luar busur (2-point arc) = 2 poin, Free Throw = 1 poin.
- **Kondisi Kemenangan 21 Poin**: Jika salah satu tim mencapai 21 poin atau lebih sebelum waktu reguler 10 menit berakhir, tim tersebut memenangkan pertandingan. Sistem memunculkan notifikasi/dialog konfirmasi ke operator sebelum mengunci pertandingan.
- **Overtime (Babak Tambahan)**: Jika waktu reguler berakhir dengan skor imbang, pertandingan berlanjut ke Overtime.
- **Kemenangan Overtime**: Tim pertama yang mencetak **2 poin** pada babak Overtime dinyatakan sebagai pemenang. Sistem menampilkan peringatan kondisi kemenangan dan meminta konfirmasi operator untuk menyelesaikan pertandingan.

## 11. Target MVP

1. Authentication privat menggunakan starter kit yang tersedia.
2. Dashboard ringkasan user.
3. Basketball Team (`basketball_teams`) dan Player Management.
4. Tournament Management dasar.
5. Create Regular Game (dengan opsi tim tersimpan atau tim sementara).
6. Create Tournament Game.
7. Game configuration dan official assignment dasar.
8. Live scoreboard, indikator kondisi kemenangan (21 poin & overtime), dan Game Clock.
9. Possession manual dan otomatis deterministik.
10. Empat action utama dan guided details terstruktur.
11. Half-court shot chart (koordinat relatif $0-100$).
12. Play-based Action Log dengan audit koreksi/void.
13. Statistik pemain/tim agregasi dinamis (Player Box Score lengkap & Team Comparison).
14. Match history, Match Report, dan Printable Statistics (Match Summary, Player Box Score, Team Comparison, Print Preview, dan Browser Print / Save as PDF A4).

## 12. Di luar MVP

- Shot Clock.
- Public live scoreboard / penonton.
- Multi-user live collaboration pada satu game.
- Multi-court tournament scheduling otomatis.
- Advanced predictive analytics.
- Server-side PDF/Excel binary generator pihak ketiga (MVP memanfaatkan native browser printing & save as PDF dengan format CSS print A4 yang profesional).
- Integrasi perangkat keras pertandingan eksternal.
