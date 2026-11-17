# Requirements — WEB 3x3

## 1. Functional Requirements

### FR-01 Authentication & Workspace
- User dapat mendaftar, login, dan logout menggunakan autentikasi bawaan starter kit.
- Setiap data privat mempunyai pemilik (`created_by` / `user_id`).
- Backend menolak akses lintas pemilik melalui Policy dan Query Scope, termasuk melalui manipulasi ID/API (proteksi IDOR).
- Fitur workspace/team bawaan starter kit tidak dihapus sebelum seluruh dependensinya dianalisis.

### FR-02 Dashboard
- Menampilkan ringkasan game dan tournament milik user.
- Menyediakan akses cepat membuat Regular Game, Tournament, Basketball Team, dan Player.
- Menampilkan riwayat game terbaru milik user.

### FR-03 Basketball Team Management
- User dapat membuat, melihat, mengedit, dan menghapus/menonaktifkan Basketball Team (`basketball_teams`) miliknya.
- Basketball Team memiliki nama, short name, warna primer, warna sekunder (opsional), dan logo (opsional).
- User dapat mengelola roster pemain pada tim basket tersebut.
- Perubahan master Basketball Team tidak mengubah snapshot pertandingan lampau.

### FR-04 Player Management
- Player master terhubung ke tepat satu Basketball Team (`basketball_teams`).
- Data Player meliputi nama, nomor jersey, foto opsional, posisi opsional, dan status captain.
- Nomor jersey harus unik dalam satu Basketball Team.
- Pemain yang bermain untuk tim basket lain harus dibuat sebagai record Player baru pada tim tersebut.

### FR-05 Tournament Management
- User dapat membuat dan mengelola Tournament miliknya.
- Tournament memiliki nama, deskripsi opsional, tanggal, lokasi, dan status.
- User dapat mendaftarkan Basketball Team sebagai peserta tournament.
- Satu Basketball Team dapat mengikuti lebih dari satu Tournament.
- Tournament Game hanya dapat memilih Basketball Team yang terdaftar pada Tournament tersebut.

### FR-06 Regular Game
- User dapat membuat game tanpa Tournament.
- Setiap sisi dapat memakai Basketball Team tersimpan atau identitas tim sementara.
- Jika memakai Basketball Team tersimpan, user dapat memilih pemain dari roster master.
- Jika memakai tim sementara, user dapat menginput nama tim dan pemain sementara langsung pada form setup game.
- Data sementara disimpan sebagai snapshot pertandingan (`game_teams` & `game_players`), bukan master data.
- Game tetap memiliki riwayat utuh setelah selesai.

### FR-07 Game Setup & Rules Configuration
- Informasi game: game number, competition name, date/time, venue, city, court, country.
- Memilih dua tim berbeda untuk sisi A dan sisi B.
- Mengatur konfigurasi periode: default 1 periode 10 menit (standar FIBA 3x3) atau durasi kustom.
- Mengatur aturan kemenangan: batas target 21 poin di waktu reguler dan batas target 2 poin di babak Overtime.
- Mengatur timeout limit dan opsi coach jika diperlukan.
- Menetapkan officials dan perannya (Crew Chief, Umpire).
- Memilih roster pertandingan dari roster tim.

### FR-08 Live Scoreboard & Win Conditions
- Menampilkan nama/warna kedua tim dan skor terkini.
- Menampilkan periode aktif dan Game Clock.
- Menampilkan indikator tim yang sedang offense/possession.
- Menampilkan foul tim dan timeout.
- Memperbarui skor secara real-time dari event Made yang valid.
- **Deteksi Kondisi Kemenangan FIBA 3x3**:
  - Saat suatu tim mencapai 21 poin atau lebih pada waktu reguler, sistem menampilkan banner/indikator kondisi kemenangan tercapai.
  - Saat waktu reguler habis dengan skor imbang, sistem menampilkan indikator masuk babak Overtime.
  - Pada babak Overtime, saat suatu tim pertama kali mencetak 2 poin, sistem menampilkan indikator kemenangan Overtime.
  - Sistem **meminta konfirmasi operator** (dialog/banner konfirmasi) untuk mengakhiri pertandingan, bukan langsung mengunci pertandingan secara otomatis tanpa persetujuan operator.

### FR-09 Game Clock
- Kontrol clock: Start, pause, resume, dan pergantian periode.
- State otoritatif di backend disimpan via `clock_remaining_seconds`, `clock_running` (boolean), dan `clock_updated_at` (timestamp).
- Saat halaman di-reload, sisa waktu dihitung akurat dari selisih `clock_updated_at` dengan waktu saat ini jika clock sedang berjalan.
- Tidak memerlukan penyimpanan query database setiap detik.
- Timer frontend menghitung countdown visual berbasis state server.
- **Tidak ada Shot Clock** pada MVP (dikelola perangkat luar).

### FR-10 Possession Engine
- Menyediakan tombol kiri dan kanan untuk memilih tim yang sedang offense secara manual.
- Possession berubah otomatis untuk kejadian deterministik:
  - Made field goal $\rightarrow$ pindah ke tim lawan.
  - Defensive rebound $\rightarrow$ pindah ke tim yang mengambil rebound.
  - Offensive rebound $\rightarrow$ tetap pada tim penyerang.
  - Turnover $\rightarrow$ pindah ke tim lawan.
  - Offensive foul $\rightarrow$ pindah ke tim lawan (tanpa duplikasi turnover).
- Kejadian non-deterministik (defensive foul, free throw, missed shot tanpa rebound) tidak mengubah possession otomatis; sistem menunggu input lanjutan atau konfirmasi operator.
- Setiap perubahan possession dicatat dalam riwayat `game_possession_changes` beserta sumbernya (`AUTOMATIC`, `MANUAL`, dll).

### FR-11 Action Recording & Play Structure
- Hanya ada **empat action utama** pada UI: `MADE`, `MISSED`, `FOUL`, `TURNOVER`.
- Action yang saling berkaitan dikelompokkan dalam satu `Play` (`game_plays`).
- Seluruh event disimpan dalam satu tabel `game_events` dengan aturan:
  - Event `PRIMARY` **wajib** memiliki `event_type` (`MADE`, `MISSED`, `FOUL`, `TURNOVER`).
  - Related events (`ASSIST`, `REBOUND`, `STEAL`, `FOUL_DRAWN`, `FREE_THROW`, `OTHER_DETAIL`) memiliki `event_type` bernilai `NULL` dan `event_role` yang mendefinisikan fungsinya.
  - Related events tetap menjadi bagian dari `game_play` yang sama.
- Assist, Rebound, Steal, dan Foul Drawn **bukan tombol utama**, melainkan guided detail yang muncul setelah aksi utama dipilih.
- Menyediakan audit trail pembatalan/koreksi event (`voided_at`, `correction_reason`).

### FR-12 Shot Chart
- Menampilkan half-court 3x3 yang proporsional.
- Operator dapat mengklik titik lokasi tembakan pada lapangan.
- Koordinat disimpan secara relatif ($0–100$ pada sumbu X dan Y).
- **Nilai tembakan (1 atau 2 poin) dipilih secara eksplisit oleh operator**, bukan ditentukan secara otomatis dari koordinat pada MVP.
- Koordinat digunakan murni untuk visualisasi titik (made/missed) dan kalkulasi analitik zona spasial.

### FR-13 Action Log
- Menampilkan Play dalam urutan kronologis pertandingan.
- Satu kartu Play menampilkan waktu clock, periode, skor saat itu, event utama, dan related events yang menjorok/terhubung di bawahnya.
- Operator dapat mengedit atau membatalkan (*void*) event dengan mencantumkan alasan.
- Koreksi event langsung merefleksikan perubahan pada log, skor, possession, dan statistik.

### FR-14 Statistics Calculation Engine
- **Event-Driven Source of Truth**: Statistik dihitung secara dinamis langsung dari `game_events` yang valid (`voided_at IS NULL`).
- Sistem **tidak boleh** menyimpan hasil statistik terdenormalisasi sebagai sumber kebenaran utama.
- **Metrik Player Box Score Lengkap**:
  1. Points (PTS)
  2. Field Goals Made / Attempted (FGM / FGA, FG%)
  3. 1 Point Made / Attempted (1PM / 1PA, 1P%)
  4. 2 Points Made / Attempted (2PM / 2PA, 2P%)
  5. Free Throws Made / Attempted (FTM / FTA, FT%)
  6. Offensive Rebounds (OREB)
  7. Defensive Rebounds (DREB)
  8. Total Rebounds (REB = OREB + DREB)
  9. Assists (AST)
  10. Steals (STL)
  11. Turnovers (TO)
  12. Personal Fouls (PF)
- **Team Statistics Comparison**: Perbandingan head-to-head untuk seluruh metrik di atas antara Tim A dan Tim B.
- **Koreksi Real-Time**: Jika terdapat event yang di-void atau diedit, kalkulasi statistik langsung merefleksikan data terkini tanpa jeda cache.

### FR-15 Match History
- User dapat melihat daftar seluruh pertandingan miliknya beserta status (`FINISHED`, `LIVE`, `DRAFT`).
- Menyediakan akses cepat membuka Match Report & Printable Statistics untuk pertandingan yang telah selesai.
- Riwayat pertandingan tidak berubah saat master data diedit atau dihapus karena berbasis snapshot.

### FR-16 Match Report & Printable Statistics
- Sistem menyediakan halaman laporan pertandingan (`/games/{game}/report`) yang memuat:
  1. **Match Summary**:
     - Identitas kompetisi (nama kompetisi, nomor game, tanggal/jam, venue, court, kota, negara).
     - Identitas tim (nama snapshot, warna identitas, logo).
     - Skor akhir kedua tim dan penanda pemenang (*Winner*).
     - Total durasi pertandingan dan periode (Regulation / Overtime).
     - Daftar officials bertugas (Crew Chief, Umpire).
  2. **Team Statistics Comparison**:
     - Tabel perbandingan performa kedua tim (Points, FG%, 1PT%, 2PT%, FT%, Total Rebound, OREB, DREB, Assist, Steal, Turnover, Team Fouls).
  3. **Player Box Score Table**:
     - Tabel lengkap untuk masing-masing tim memuat 12 metrik pemain (PTS, FGM/FGA, 1PM/1PA, 2PM/2PA, FTM/FTA, OREB, DREB, REB, AST, STL, TO, PF) beserta baris Total Tim.
  4. **Shot Chart Report**:
     - Visualisasi titik tembakan Made/Missed pada half-court sebagai lampiran/pengembangan visual setelah laporan statistik dasar.
- **Print Preview & Browser Print (A4)**:
  - Menyediakan tombol `Print Preview` untuk melihat simulasi cetak di layar.
  - Menyediakan tombol `Print / Save as PDF` yang memanfaatkan dialog cetak bawaan browser (`window.print()`).
  - Layout cetak profesional diformat khusus untuk ukuran kertas **A4** (portrait).
  - Menggunakan CSS Print Stylesheet (`@media print`) yang menyembunyikan navigasi web, sidebar, dan tombol aksi.
  - **Pencegahan Pemotongan Halaman (Page Break Prevention)**: Tabel Box Score dan kartu Match Summary menggunakan aturan `break-inside: avoid;` sehingga data pemain tidak terpotong secara tidak wajar di tengah halaman cetak.

---

## 2. Non-Functional Requirements

### NFR-01 Security & Authorization
- Semua endpoint privat dilindungi otentikasi dan policy kepemilikan user (`GamePolicy`).
- Pengambilan data harus selalu terikat ke `user_id` user yang login.
- Validasi input dilakukan ketat di backend (Form Requests).
- Proteksi mass assignment pada Eloquent models.

### NFR-02 Reliability & Data Integrity
- Action recording menggunakan database transaction untuk menjamin Play dan Events tersimpan secara atomik.
- Mencegah duplikasi event saat request berulang menggunakan request identifier / idempotency key.
- Integritas data snapshot: penghapusan atau perubahan master `basketball_teams` dan `players` tidak mempengaruhi integritas `game_teams` dan `game_players`.
- Integritas laporan: laporan statistik diturunkan langsung dari event tervalidasi; void event secara otomatis membatalkan kontribusi statistiknya.

### NFR-03 Performance & UX Responsiveness
- Alur pencatatan live game dioptimalkan agar minimal klik dan sangat responsif bagi operator.
- Perhitungan Game Clock dilakukan di frontend secara visual berdasarkan referensi waktu server, menghindari request database setiap detik.
- Agregasi statistik pada Match Report dioptimalkan menggunakan query SQL agregat efisien (group by player/team).

### NFR-04 Usability & Print Quality
- Tampilan live game dioptimalkan untuk perangkat laptop/tablet landscape.
- Empat tombol aksi utama berukuran besar dan berkontras tinggi.
- Halaman Match Report memiliki tampilan layar yang modern dan mode cetak (*print stylesheet*) yang bersih, bertinta efisien (latar belakang putih, teks hitam kontras tinggi), dan pas pada kertas A4.

### NFR-05 Technology Architecture & Maintainability
- Stack: **Laravel 13**, **Inertia.js v3**, **Vue 3 Composition API**, **TypeScript**, **Tailwind CSS v4**, **Reka UI / shadcn-vue**, **Laravel Wayfinder**, **PostgreSQL**.
- Arsitektur monolitik modern: frontend berada di `resources/js/` terintegrasi via Inertia.js.
- Cetak PDF pada MVP menggunakan fungsionalitas native browser (`window.print()`) dan CSS print, tanpa memerlukan library backend PDF eksternal yang berat.
- Logika possession, scoring, event validation, dan kalkulasi statistik dipusatkan di Backend Services/Domain Actions.

---

## 3. Acceptance Criteria MVP

- User A tidak dapat membaca, mengedit, atau menghapus data User B melalui UI maupun request API langsung.
- Regular Game dapat dibuat murni dengan data tim/pemain sementara tanpa menyentuh master data.
- Regular Game dapat menggunakan Basketball Team tersimpan.
- Tournament Game hanya dapat memilih Basketball Team peserta turnamen.
- Pengeditan atau penghapusan master Basketball Team/Player tidak mengubah data snapshot pertandingan lama.
- Hanya empat action utama (`MADE`, `MISSED`, `FOUL`, `TURNOVER`) yang tampil sebagai tombol utama.
- Assist, Rebound, Steal, Foul Drawn, dan Free Throw tersimpan sebagai related event dalam Play yang sama dengan `event_type` NULL.
- Operator secara eksplisit memilih nilai tembakan 1 atau 2 poin pada aksi Made/Missed.
- Koordinat shot chart tersimpan dalam rentang 0–100 dan tampil pada visualisasi tanpa mengubah nilai poin tembakan secara otomatis.
- Saat tim mencapai 21 poin di waktu reguler, sistem menampilkan indikator kemenangan dan meminta konfirmasi operator.
- Saat waktu reguler habis imbang, sistem mengaktifkan Overtime; tim pertama mencetak 2 poin di overtime memicu indikator kemenangan dengan konfirmasi operator.
- Game Clock dapat di-pause, di-resume, dan saat browser di-reload waktu sisa pulih dengan tepat menggunakan formula `clock_updated_at`.
- Tidak ada indikator, kolom, kontrol, atau UI Shot Clock pada aplikasi.
- **Match Report & Box Score**:
  - Halaman laporan pertandingan memuat Match Summary lengkap, Team Comparison, dan Player Box Score untuk kedua tim mencakup ke-12 metrik (PTS, FGM/FGA, 1PM/1PA, 2PM/2PA, FTM/FTA, OREB, DREB, REB, AST, STL, TO, PF).
  - Tombol Print memicu dialog cetak browser (`window.print()`) dan dapat disimpan sebagai PDF (*Save as PDF*).
  - Tampilan cetak menyesuaikan ukuran A4 portrait tanpa elemen navigasi aplikasi dan tabel tidak terpotong canggung antarhalaman.
  - Koreksi atau pembatalan event (*void*) secara otomatis merevisi angka statistik pada Match Report.
