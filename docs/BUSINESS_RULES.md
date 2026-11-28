# Business Rules — WEB 3x3

## 1. Ownership & Data Isolation
1. Setiap user hanya dapat mengakses data yang dimilikinya.
2. `created_by` / `user_id` wajib divalidasi backend pada semua operasi (lewat Laravel Policy).
3. Data child (roster, game, play, event) harus selalu terverifikasi terhubung ke user yang sah.
4. Jangan pernah mengandalkan filter antarmuka frontend untuk keamanan data.
5. Penghapusan akun `User` tetap mempertahankan riwayat pertandingan (`games`, `game_plays`, `game_possession_changes`) melalui kolom pencatat `created_by` yang nullable (`nullOnDelete()`), sementara relasi ke master data yang ikut terhapus diputus secara aman (`nullOnDelete()`) tanpa menghapus snapshot pertandingan.

## 2. Regular Game dan Tournament Game

### Regular Game
- `tournament_id` bernilai null.
- Setiap sisi tim dapat bersumber dari master Basketball Team (`basketball_teams`) atau data tim sementara.
- Pemain dapat dipilih dari roster master atau diinput langsung sebagai pemain sementara saat game dibuat.
- Data sementara disimpan sebagai snapshot (`game_teams`, `game_players`) dan tidak otomatis membuat record master `basketball_teams` / `players`.

### Tournament Game
- Game wajib terhubung ke entitas `tournaments`.
- Kedua tim harus terdaftar sebagai peserta turnamen (`tournament_basketball_teams`).
- Roster game diambil dari roster master tim basket terkait (boleh sebagian/subset).
- Seluruh pemain disalin ke snapshot `game_players`.

## 3. Basketball Team dan Player Master
- Entitas tim basket di database menggunakan tabel `basketball_teams` agar tidak bertabrakan dengan tabel `teams` bawaan starter kit workspace.
- `basketball_teams` dimiliki oleh satu user (`user_id`).
- Player master (`players`) terhubung ke tepat satu `basketball_team`.
- Pemain yang bermain untuk tim lain wajib dibuat sebagai record `Player` baru pada tim tersebut.
- `basketball_teams` dan `players` dapat diedit kapan saja.
- Penghapusan master data tidak boleh merusak snapshot pertandingan lampau (gunakan soft delete atau pemutusan relasi foreign key yang aman).
- Nomor jersey wajib unik dalam satu `basketball_team` master dan dalam satu roster game.

## 4. Snapshot Pertandingan
Saat game dibuat/disiapkan, seluruh entitas pertandingan disalin sebagai snapshot:
- `game_teams`: nama tim, short name, warna primer/sekunder, logo, nama pelatih.
- `game_players`: nama pemain, nomor jersey, foto, posisi, captain, starter.
- `game_officials`: nama official, negara, peran (Crew Chief, Umpire).

Snapshot menjadi sumber kebenaran tunggal untuk tampilan riwayat dan laporan pertandingan. Perubahan master data di kemudian hari tidak boleh mengubah snapshot masa lalu.

## 5. Scoring dan Aturan Kemenangan FIBA 3x3

### 5.1 Nilai Skor Tembakan
- Made shot di dalam busur 2-poin (inside the arc) menghasilkan **1 poin**.
- Made shot di luar busur 2-poin (behind the 2-point arc) menghasilkan **2 poin**.
- Free throw yang berhasil menghasilkan **1 poin**.
- Missed shot menghasilkan **0 poin**.
- **Nilai tembakan (1 atau 2 poin) dipilih secara eksplisit oleh operator** pada UI saat mencatat Made/Missed. Koordinat tembakan tidak secara otomatis menentukan nilai poin pada MVP.

### 5.2 Kondisi Kemenangan 21 Poin (Regulation Win Condition)
- Dalam waktu reguler (1 periode 10 menit), tim pertama yang mencapai **21 poin atau lebih** memenangkan pertandingan (aturan *sudden death* sebelum waktu normal habis).
- **Perilaku Sistem**: Ketika suatu aksi Made menyebabkan skor tim mencapai $\ge 21$, sistem menampilkan banner/indikator kondisi kemenangan dan memunculkan prompt konfirmasi: *"Tim X telah mencapai 21 poin. Selesaikan pertandingan?"*.
- Sistem **tidak langsung mengunci pertandingan secara sepihak**, melainkan menunggu konfirmasi persetujuan dari operator untuk mencegah kesalahan input.

### 5.3 Overtime (Babak Tambahan) & Kemenangan 2 Poin
- Jika waktu reguler 10 menit habis dengan skor imbang, pertandingan berlanjut ke babak **Overtime**.
- **Target Kemenangan Overtime**: Tim pertama yang mencetak **2 poin** di Overtime memenangkan pertandingan.
  - *Contoh*: Skor reguler 15-15. Tim A mencetak 2 poin lebih dulu (skor 17-15 atau 17-16), maka Tim A menang.
- **Perilaku Sistem**: Saat Overtime aktif dan ada tim yang telah mengumpulkan 2 poin di babak tersebut, sistem menampilkan indikator kemenangan Overtime dan meminta konfirmasi operator untuk menyelesaikan pertandingan.

## 6. Empat Action Utama

### 6.1 MADE
- Tombol utama: `MADE`.
- Subpilihan jenis tembakan: Jump Shot, Layup, Dunk, Hook Shot, Other Shot, Free Throw Made.
- Data yang disimpan:
  - Tim dan pemain penembak.
  - Jenis tembakan (`event_subtype`).
  - Nilai poin (1 atau 2 untuk field goal; 1 untuk free throw — dipilih operator).
  - Koordinat relatif lapangan ($X, Y$).
  - Assist opsional (pemain satu tim).
- Efek skor & possession:
  - Skor tim bertambah sesuai nilai poin.
  - Setelah made field goal, possession beralih ke tim lawan sesuai aturan 3x3.
  - Made free throw tidak otomatis memindahkan possession; kelanjutan penguasaan bola mengikuti konteks situasi foul.

### 6.2 MISSED
- Tombol utama: `MISSED`.
- Subpilihan: Jump Shot, Layup, Dunk, Hook Shot, Other Shot, Free Throw Missed.
- Data yang disimpan:
  - Tim dan pemain penembak.
  - Jenis tembakan (`event_subtype`).
  - Nilai percobaan tembakan (1 atau 2 poin, dipilih operator).
  - Koordinat relatif lapangan ($X, Y$).
  - Rebound opsional (pemain dari tim mana pun).
- Guided follow-up & efek possession:
  - Tawarkan Rebound segera setelah Missed dipilih.
  - Sistem mendeteksi otomatis:
    - *Offensive Rebound*: jika pemain rebound berasal dari tim penembak $\rightarrow$ possession **tetap** pada tim tersebut.
    - *Defensive Rebound*: jika pemain rebound berasal dari tim lawan $\rightarrow$ possession **berpindah** ke tim rebounder.
  - Jika rebound tidak dicatat: possession tidak berubah otomatis; operator dapat mengatur possession secara manual atau menambahkan rebound belakangan.

### 6.3 FOUL
- Tombol utama: `FOUL`.
- Subpilihan: Personal Foul, Offensive Foul, Technical Foul, Unsportsmanlike Foul, Other Foul.
- Data yang disimpan:
  - Tim dan pemain pelaku (pemain opsional jika foul tim).
  - Pemain yang terkena pelanggaran (*foul drawn*, opsional).
  - Konsekuensi (no free throw, free throw, possession change).
- Efek possession:
  - *Offensive Foul*: beralih ke lawan (diperlakukan sebagai turnover, tidak dihitung ganda).
  - *Defensive/Personal Foul*: **tidak otomatis berpindah**.
  - *Technical/Unsportsmanlike*: mengikuti situasi spesifik; sistem meminta konfirmasi operator jika ada konsekuensi perpindahan bola.

### 6.4 TURNOVER
- Tombol utama: `TURNOVER`.
- Subpilihan: Bad Pass, Traveling, Double Dribble, Out of Bounds, Offensive Foul, Shot Clock Violation (label kejadian manual dari perangkat luar), Other Turnover.
- Data yang disimpan:
  - Tim dan pemain pelaku.
  - Steal opsional (pemain dari tim lawan).
- Efek possession:
  - Possession **berpindah** ke tim lawan.
  - Jika turnover dipicu oleh Offensive Foul, pastikan dicatat sebagai satu kesatuan agar foul dan turnover tidak terhitung dua kali di statistik.

## 7. Related Actions dan Struktur Play

1. `Play` (`game_plays`) adalah satu kelompok rangkaian kejadian yang terjadi dalam satu konteks waktu clock yang sama.
2. Seluruh event disimpan dalam satu tabel `game_events`:
   - Baris **PRIMARY** wajib memiliki `event_type` (`MADE`, `MISSED`, `FOUL`, `TURNOVER`) dan `event_role = 'PRIMARY'`.
   - Baris **RELATED ACTIONS** memiliki `event_type = NULL` dan diklasifikasikan berdasarkan `event_role`:
     - `ASSIST`: Pemain pemberi umpan pada tembakan Made.
     - `REBOUND`: Pemain yang mengambil rebound pada tembakan Missed (subjenis: Offensive / Defensive).
     - `STEAL`: Pemain bertahan yang merebut bola pada kejadian Turnover.
     - `FOUL_DRAWN`: Pemain yang dilanggar pada kejadian Foul.
     - `FREE_THROW`: Tembakan bebas lanjutan dari situasi foul.
3. **Aturan Tombol**: Assist, Rebound, Steal, Foul Drawn, dan Free Throw **dilarang menjadi tombol utama** pada antarmuka. Semuanya diinput melalui guided panel turunan dari 4 aksi utama.
4. Satu `Play` dapat memuat event beruntun (misalnya Missed Shot $\rightarrow$ Offensive Rebound $\rightarrow$ Putback Made).

## 8. Possession Engine

- Possession mendefinisikan tim yang sedang melakukan penyerangan (*offense*).
- Antarmuka menyediakan tombol manual kiri dan kanan untuk memilih tim penyerang secara fleksibel kapan pun dibutuhkan.
- Transisi otomatis berjalan pada kejadian deterministik:
  - Made field goal $\rightarrow$ pindah ke lawan.
  - Defensive rebound $\rightarrow$ pindah ke tim rebound.
  - Offensive rebound $\rightarrow$ tetap di tim rebound.
  - Turnover $\rightarrow$ pindah ke lawan.
  - Offensive foul $\rightarrow$ pindah ke lawan.
- Kondisi ambigu/non-deterministik tidak boleh ditebak oleh sistem.
- Setiap perubahan possession dicatat dalam tabel `game_possession_changes` mencakup waktu, tim asal, tim tujuan, dan sumber (`AUTOMATIC`, `MANUAL`, `INITIAL`, `PERIOD_RULE`).

## 9. Game Clock

1. Game Clock adalah satu-satunya timer yang didukung pada MVP. Shot Clock berada di luar ruang lingkup.
2. State waktu disimpan di server pada tabel `games`:
   - `clock_remaining_seconds` (integer, sisa waktu dalam detik).
   - `clock_running` (boolean, status berjalan atau jeda).
   - `clock_updated_at` (timestamp, waktu terakhir state clock diperbarui).
3. **Formula Rekalkulasi Saat Reload**:
   - Jika `clock_running = true`:
     $$\text{current\_remaining} = \max\left(0, \text{clock\_remaining\_seconds} - \left(\text{now}() - \text{clock\_updated\_at}\right)\right)$$
   - Jika `clock_running = false`:
     $$\text{current\_remaining} = \text{clock\_remaining\_seconds}$$
4. Frontend melakukan rendering animasi hitung mundur secara visual berdasarkan nilai referensi ini tanpa perlu mengirim query update ke database setiap detik.
5. Saat operator menekan tombol Pause, sisa waktu terakhir dihitung dan disimpan kembali ke `clock_remaining_seconds` dengan `clock_running = false` dan `clock_updated_at = now()`.

## 10. Shot Chart

- Menggunakan representasi visual half-court 3x3.
- Koordinat $X$ dan $Y$ disimpan dalam format relatif ternormalisasi ($0–100$), independen dari resolusi layar operator.
- **Nilai tembakan (1 atau 2 poin) ditentukan secara manual oleh operator**, bukan hasil kalkulasi otomatis dari koordinat.
- Koordinat digunakan untuk analisis zona spasial (area restricted, midrange, perimeter luar busur 2-poin) dan visualisasi titik tembakan pada match report.

## 11. Kalkulasi Statistik & Match Report

- **Sumber Kebenaran Tunggal**: Statistik tidak disimpan dalam tabel terdenormalisasi terpisah sebagai sumber kebenaran, melainkan dihitung langsung dari event yang valid (`voided_at IS NULL`).
- **12 Metrik Player Box Score**:
  1. Points (PTS): $\sum (\text{points\_awarded})$
  2. Field Goals Made / Attempted (FGM / FGA, FG%)
  3. 1 Point Made / Attempted (1PM / 1PA, 1P%)
  4. 2 Points Made / Attempted (2PM / 2PA, 2P%)
  5. Free Throws Made / Attempted (FTM / FTA, FT%)
  6. Offensive Rebounds (OREB)
  7. Defensive Rebounds (DREB)
  8. Total Rebounds (REB = OREB + DREB)
  9. Assists (AST)
  10. Steals (STL)
  11. Turnovers (TO): `event_type = 'TURNOVER'` (*Offensive Foul* dihitung sebagai PF dan tidak dihitung sebagai TO)
  12. Personal Fouls (PF)
- **Team Statistics**: Perbandingan agregasi total metrik di atas antara kedua tim, dengan **Team Fouls** hanya menghitung `Personal Foul` dan `Offensive Foul` (tidak termasuk `Technical Foul` dan `Unsportsmanlike Foul`).
- **Match Report & Cetak**: Laporan statistik pertandingan resmi dapat dicetak dan disimpan sebagai PDF via browser pada kertas A4 dengan layout profesional. Event yang di-void secara otomatis langsung terefleksi pada laporan terkini.

## 12. Koreksi dan Audit Trail

- Kesalahan pencatatan dapat dikoreksi melalui fitur Edit atau Void Play/Event.
- Pembatalan event menggunakan sistem *soft cancellation* (`voided_at` terisi dan wajib menyertakan `correction_reason`).
- Saat event di-void, sistem secara otomatis merekalibrasi skor tim, riwayat possession, dan statistik agregasi.
