# Requirements — WEB 3x3

## 1. Functional Requirements

### FR-01 Authentication
- User dapat mendaftar, login, dan logout.
- Setiap data privat mempunyai pemilik.
- Backend menolak akses lintas pemilik, termasuk melalui manipulasi ID/API.

### FR-02 Dashboard
- Menampilkan ringkasan game dan tournament milik user.
- Menyediakan akses cepat membuat Regular Game, Tournament, Team, dan Player.
- Menampilkan riwayat game terbaru milik user.

### FR-03 Team Management
- User dapat membuat, melihat, mengedit, dan menghapus/menonaktifkan Team miliknya.
- Team memiliki nama, short name, warna, logo opsional.
- User dapat mengelola roster pemain.
- Perubahan master Team tidak mengubah snapshot pertandingan.

### FR-04 Player Management
- Player master terhubung ke tepat satu Team.
- Data Player meliputi nama, nomor jersey, foto opsional, posisi opsional, dan captain.
- Nomor jersey harus unik dalam satu Team (kecuali keputusan produk kelak mengizinkan duplikasi).
- Pemain yang bermain untuk tim lain harus dibuat sebagai record Player baru pada tim tersebut.

### FR-05 Tournament Management
- User dapat membuat dan mengelola Tournament miliknya.
- Tournament memiliki nama, deskripsi opsional, tanggal, lokasi, dan status.
- User dapat mendaftarkan Team sebagai peserta.
- Satu Team dapat mengikuti lebih dari satu Tournament.
- Tournament Game hanya dapat memilih Team yang terdaftar pada Tournament tersebut.

### FR-06 Regular Game
- User dapat membuat game tanpa Tournament.
- Setiap sisi dapat memakai Team tersimpan atau identitas Team sementara.
- Jika memakai Team tersimpan, user dapat memilih pemain dari roster.
- Jika memakai Team sementara, user dapat menginput pemain sementara.
- Data sementara disimpan sebagai snapshot pertandingan, bukan master data.
- Game tetap memiliki riwayat setelah selesai.

### FR-07 Game Setup
- Informasi game: game number, competition name, date/time, venue, city, court, country.
- Memilih dua tim.
- Mengatur jumlah periode dan durasi periode.
- Mengatur timeout limit dan opsi coach jika diperlukan.
- Menetapkan officials dan role.
- Memilih roster pertandingan dari roster tim (Tournament dapat memilih sebagian roster).
- Validasi bahwa game mempunyai dua sisi tim yang berbeda.

### FR-08 Live Scoreboard
- Menampilkan nama/warna kedua tim dan skor.
- Menampilkan periode dan Game Clock.
- Menampilkan tim yang sedang offense/possession.
- Menampilkan foul dan timeout sesuai data yang dicatat.
- Memperbarui skor dari event Made yang valid.

### FR-09 Game Clock
- Start, pause, resume, dan pergantian periode.
- Menyimpan waktu tersisa dan status clock.
- Timer tidak boleh bergantung pada interval browser sebagai satu-satunya sumber kebenaran.
- Saat halaman dimuat ulang, state clock harus dapat dipulihkan.
- Tidak ada Shot Clock.

### FR-10 Possession
- Menyediakan tombol kiri dan kanan untuk memilih tim yang sedang offense.
- Possession berubah otomatis untuk kondisi yang deterministik.
- Possession dapat dikoreksi manual.
- Sistem mencatat alasan/sumber perubahan possession.
- Foul yang tidak memiliki konsekuensi possession yang pasti tidak boleh memicu perpindahan otomatis yang salah.

### FR-11 Action Recording
- Hanya ada empat action utama pada UI: MADE, MISSED, FOUL, TURNOVER.
- Setiap action utama mempunyai subpilihan sesuai `BUSINESS_RULES.md`.
- Action yang berkaitan dikelompokkan dalam satu Play.
- Detail lanjutan seperti Assist, Rebound, Steal, Foul Drawn, dan Free Throw dicatat sebagai related event/detail, bukan tombol utama.
- Sistem menyediakan validasi pemain, tim, periode, waktu, dan jenis action.
- Action dapat dikoreksi/dibatalkan dengan jejak audit.

### FR-12 Shot Chart
- Menampilkan half-court 3x3.
- User dapat memilih titik lokasi tembakan.
- Koordinat disimpan secara relatif.
- Shot chart dapat menampilkan made/missed dan filter pemain/tim.
- Zona tembakan mengikuti definisi geometri lapangan yang konsisten.

### FR-13 Action Log
- Menampilkan Play dalam urutan kronologis pertandingan.
- Satu Play dapat berisi beberapa event.
- Menampilkan waktu, periode, skor saat play, pemain, detail action, dan lokasi jika tersedia.
- Koreksi event harus tercermin pada log dan statistik.

### FR-14 Statistics
- Statistik dihitung dari event valid yang tidak di-void.
- Statistik pemain dan tim tersedia setelah dan selama pertandingan.
- Statistik zona berasal dari koordinat shot.
- Rumus statistik didokumentasikan dan diuji.

### FR-15 Match History
- User dapat melihat daftar game miliknya.
- User dapat membuka detail hasil, roster snapshot, officials, action log, shot chart, dan statistik.
- Data historis tidak berubah akibat edit master data.

## 2. Non-Functional Requirements

### NFR-01 Security
- Semua endpoint privat memeriksa autentikasi dan kepemilikan.
- Validasi input dilakukan backend.
- Hindari mass assignment yang tidak aman.
- Jangan mengekspos data user lain pada response, log, atau export.

### NFR-02 Reliability
- Action tidak boleh hilang saat request gagal atau koneksi terputus.
- Hindari duplikasi event ketika request diulang; gunakan idempotency key atau mekanisme setara.
- Simpan state game secara konsisten.
- Koreksi event harus dapat diaudit.

### NFR-03 Performance
- Input action harus terasa cepat dan meminimalkan jumlah klik.
- Statistik awal dapat dihitung dari event; optimasi/cache hanya jika diperlukan.
- Query history dan statistik harus menggunakan indeks yang sesuai.

### NFR-04 Usability
- Live Game dioptimalkan untuk operator dengan layar laptop/tablet.
- Empat action utama terlihat jelas.
- Guided follow-up hanya menampilkan pilihan relevan.
- Konfirmasi tidak boleh berlebihan untuk input rutin.

### NFR-05 Maintainability
- Backend menggunakan modular monolith.
- Pisahkan domain game, tournament, team/player, event, dan statistics.
- Gunakan enum/constant terpusat untuk jenis action dan subjenis.
- Aturan possession dan scoring tidak tersebar di komponen UI.

## 3. Acceptance Criteria MVP
- User A tidak dapat membaca atau mengubah data User B melalui UI maupun API.
- Regular Game dapat dibuat tanpa master Team/Player.
- Regular Game dapat memakai Team/Player tersimpan.
- Tournament Game hanya memakai tim peserta Tournament.
- Edit Team/Player tidak mengubah snapshot game lama.
- Hanya empat action utama tampil sebagai tombol utama.
- Made menambah skor sesuai nilai tembakan.
- Missed tidak menambah skor.
- Assist/Rebound/Steal tercatat sebagai detail terkait pada Play.
- Rebound menentukan possession sesuai tim yang mengambil rebound.
- Turnover memindahkan possession ke lawan.
- Foul mengikuti aturan jenis foul; tidak semua foul otomatis memindahkan possession.
- Shot chart menyimpan koordinat relatif.
- Game Clock pulih setelah reload.
- Tidak ada Shot Clock.
- Statistik sesuai event valid dan berubah setelah koreksi event.
