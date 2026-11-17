# Project Overview — WEB 3x3

## 1. Ringkasan

WEB 3x3 adalah aplikasi web untuk mengelola dan mencatat pertandingan basket 3x3. Aplikasi menyediakan pembuatan pertandingan biasa maupun pertandingan dalam turnamen, pencatatan action secara langsung, pengelolaan possession, shot chart, statistik, serta riwayat pertandingan.

Fokus produk bukan menggantikan seluruh perangkat pertandingan. Aplikasi berfungsi sebagai sistem pencatatan pertandingan dan statistik. Perangkat shot clock tetap terpisah.

## 2. Tujuan

- Mempercepat pencatatan pertandingan 3x3.
- Mencatat action pemain secara terstruktur dan berurutan.
- Menghasilkan statistik pemain dan tim secara konsisten.
- Menyimpan titik lokasi tembakan untuk analisis zona.
- Mempertahankan riwayat pertandingan meskipun data master tim/pemain berubah.
- Mendukung pertandingan tanpa proses pendaftaran tim terlebih dahulu.

## 3. Pengguna dan privasi

Setiap akun memiliki ruang data privat. User hanya dapat mengakses Tournament, Game, Team, Player, Official, dan laporan yang dimilikinya.

Semua pemeriksaan kepemilikan wajib dilakukan di backend, bukan hanya dengan menyembunyikan menu atau data di frontend.

## 4. Mode pertandingan

### 4.1 Regular Game

Regular Game dapat dibuat langsung tanpa Tournament.

Untuk masing-masing sisi/tim, user dapat:
- Memilih tim tersimpan dan mengambil roster yang tersedia; atau
- Membuat identitas tim sementara khusus pertandingan dan menginput pemain sementara.

Data sementara disimpan sebagai snapshot pertandingan, bukan sebagai master Team/Player. Pengguna juga boleh memakai tim tersimpan dalam Regular Game.

### 4.2 Tournament Game

Tournament Game dibuat di dalam Tournament.

Alur dasarnya:
1. Buat Tournament.
2. Daftarkan Team sebagai peserta.
3. Team memiliki roster Player.
4. Buat Game dan pilih dua peserta Tournament.
5. Pilih pemain yang masuk roster pertandingan dari roster tim.
6. Jalankan pertandingan dan simpan hasil/statistik.

Roster pertandingan boleh mengambil sebagian pemain dari roster tim. Pemain pertandingan disalin sebagai snapshot.

## 5. Prinsip data

- Master data dan snapshot pertandingan dipisahkan.
- Team dan Player master dapat diedit.
- Player master hanya menjadi anggota satu Team.
- Menggunakan pemain untuk tim lain berarti membuat record Player baru pada tim tersebut.
- Snapshot pertandingan tidak ikut berubah ketika master data diedit.
- Game biasa tidak diwajibkan memiliki relasi ke master Team/Player.
- Riwayat pertandingan selalu disimpan setelah game dibuat.

## 6. Pencatatan pertandingan

Live Game memuat:
- Scoreboard dua tim.
- Game Clock (start, pause, resume).
- Indikator possession/offense.
- Kontrol possession kiri/kanan.
- Pemilihan pemain.
- Empat action utama: Made, Missed, Foul, Turnover.
- Guided follow-up untuk detail seperti Assist, Rebound, Steal, Foul Drawn, dan Free Throw.
- Half-court shot chart.
- Action Log berbasis Play.

## 7. Empat action utama

### MADE
Tembakan berhasil. Menyimpan pemain penembak, jenis tembakan, nilai poin, lokasi (jika shot), dan assist opsional.

### MISSED
Tembakan gagal. Menyimpan pemain penembak, jenis tembakan, nilai poin, lokasi, serta rebound opsional.

### FOUL
Pelanggaran. Menyimpan pemain/tim pelaku, jenis foul, pemain yang terkena (jika diketahui), dan konsekuensi/free throw jika relevan.

### TURNOVER
Kehilangan penguasaan bola. Menyimpan pemain/tim pelaku, subjenis turnover, serta steal opsional.

Assist, Rebound, dan Steal bukan tombol action utama. Ketiganya dicatat sebagai detail atau related event dalam Play yang sama.

## 8. Shot chart

Shot chart menggunakan tampilan half-court. Koordinat disimpan relatif (misalnya 0–100 pada sumbu X dan Y), bukan pixel layar.

Data lokasi tembakan digunakan untuk:
- Attempt, made, missed per zona.
- Field goal percentage per zona.
- Poin per zona.
- Heatmap.
- Perbandingan pemain dan tim.

Pembagian zona harus mengikuti geometri lapangan dan garis 1/2 poin 3x3. Jangan menentukan zona hanya berdasarkan posisi visual tanpa definisi geometri yang konsisten.

## 9. Game Clock dan Shot Clock

Game Clock termasuk ruang lingkup:
- Start, pause, resume.
- Durasi periode yang dapat diatur.
- Periode berjalan dan waktu tersisa.
- Pemulihan state setelah browser tertutup atau koneksi terputus.

Shot Clock tidak termasuk ruang lingkup. Tidak boleh ada kolom, timer, kontrol, atau UI Shot Clock pada MVP.

## 10. Target MVP

1. Authentication dan private ownership.
2. Dashboard.
3. Team dan Player Management.
4. Tournament Management dasar.
5. Create Regular Game.
6. Create Tournament Game.
7. Game configuration dan official assignment dasar.
8. Live scoreboard dan Game Clock.
9. Possession manual dan otomatis.
10. Empat action utama dan guided details.
11. Half-court shot chart.
12. Play-based Action Log.
13. Statistik pemain/tim.
14. Match history dan match report.

## 11. Di luar MVP

- Shot Clock.
- Public live scoreboard.
- Multi-user live operation.
- Multi-court tournament.
- Advanced analytics.
- PDF/Excel export (dapat ditambahkan setelah alur inti stabil).
- Integrasi perangkat pertandingan eksternal.
