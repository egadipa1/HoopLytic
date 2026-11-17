# Implementation Plan — WEB 3x3

## 1. Strategi Pelaksanaan

Bangun MVP secara **vertikal**: selesaikan alur inti end-to-end (mulai dari pembuatan pertandingan reguler, pencatatan live action, pergantian possession, scoreboard, hingga penyimpanan hasil pertandingan dan cetak laporan statistik) sebelum memperluas fitur ke modul sekunder.

Setiap fase wajib mencakup validasi backend, persistence database, integrasi frontend Inertia.js, dan pengujian otomatis (Pest tests).

## 2. Struktur Project Aktual

Aplikasi menggunakan struktur monolitik modern berbasis **Laravel 13 + Inertia.js v3**:

```text
hooplytic/ (web-3x3)
├── app/
│   ├── Actions/               # Use cases / business workflows
│   ├── Http/
│   │   ├── Controllers/       # Inertia page render & endpoint controllers
│   │   ├── Requests/          # Form request validations
│   │   └── Middleware/        # Auth & ownership verification
│   ├── Models/                # BasketballTeam, Player, Tournament, Game, GameTeam, GamePlayer, GamePlay, GameEvent, dll.
│   ├── Policies/              # Ownership authorization policies
│   └── Services/              # PossessionEngine, StatisticsService, GameClockService
├── database/
│   ├── factories/
│   ├── migrations/            # Migrasi PostgreSQL
│   └── seeders/
├── resources/
│   └── js/
│       ├── actions/           # Wayfinder generated backend actions
│       ├── components/        # Reusable UI & court components (Reka UI, BasketballCourt.vue, Scoreboard.vue)
│       ├── layouts/           # AppLayout, AuthLayout
│       ├── pages/             # Vue Inertia Pages (BasketballTeams, Tournaments, Games, LiveGame, History, MatchReport)
│       ├── routes/            # Wayfinder generated route helpers
│       └── types/             # TypeScript interfaces
├── routes/
│   └── web.php                # Web & Inertia routes
├── tests/
│   └── Feature/               # Pest Feature tests
└── docs/                      # Dokumentasi resmi produk & teknis
```

## 3. Fase Pengerjaan (Work Phases)

### Phase 1 — Kalibrasi Stack & Autentikasi
- Verifikasi koneksi PostgreSQL pada `.env`.
- Manfaatkan sistem otentikasi Laravel Fortify bawaan starter kit.
- Pertahankan tabel `teams` workspace bawaan; pastikan tidak bertabrakan dengan entitas tim basket.
- Siapkan base layout dan integrasi komponen Tailwind CSS v4 + Reka UI.

*Kriteria Penerimaan (Acceptance Criteria)*:
- User dapat mendaftar, login, dan melihat halaman Dashboard.
- Seluruh asset Vite ter-bundle tanpa error manifest.

### Phase 2 — Master Data Bola Basket
- Migrasi tabel `basketball_teams` (`user_id`, nama, warna, short name, logo) dengan soft delete.
- Migrasi tabel `players` (`basketball_team_id`, nama, nomor jersey, foto, posisi, is_captain).
- Form Request, Model relationships, dan Policies untuk otentikasi kepemilikan.
- CRUD UI di `resources/js/pages/basketball-teams/`.
- Master `officials` dasar.

*Kriteria Penerimaan*:
- User dapat mengelola tim basket dan rosternya.
- Nomor jersey unik dalam satu tim basket.
- User A tidak dapat melihat atau mengedit tim/pemain milik User B.

### Phase 3 — Tournament & Game Setup
- Migrasi `tournaments` dan `tournament_basketball_teams`.
- Migrasi tabel pertandingan: `games`, `game_teams`, `game_players`, `game_officials`, `game_periods`.
- Service/Action pembuatan game dalam satu transaksi atomik:
  - Dukungan Regular Game: tim tersimpan atau tim/pemain sementara.
  - Dukungan Tournament Game: peserta dari turnamen dan seleksi subset roster.
  - Pembuatan snapshot tim dan pemain secara otomatis.

*Kriteria Penerimaan*:
- Regular Game dapat dibuat tanpa memilih tim master.
- Tournament Game hanya mengizinkan pemilihan tim peserta turnamen.
- Pengeditan nama tim/pemain master tidak mengubah data snapshot pada `game_teams` / `game_players`.

### Phase 4 — Live Game Core, Clock & FIBA 3x3 Rules
- Antarmuka `LiveGame.vue`: Scoreboard tim, period indicator, player selector.
- Game Clock implementation:
  - Kolom `clock_remaining_seconds`, `clock_running`, `clock_updated_at`.
  - Sinkronisasi countdown visual di frontend dan rekalkulasi otomatis saat browser di-reload.
- Action Panel: 4 tombol utama (`MADE`, `MISSED`, `FOUL`, `TURNOVER`).
- Migrasi `game_plays` dan satu tabel `game_events`:
  - Event `PRIMARY` dengan `event_type` NOT NULL.
  - Event related (`ASSIST`, `REBOUND`, `STEAL`, `FOUL_DRAWN`, `FREE_THROW`) dengan `event_type = NULL`.
- Guided form follow-up untuk Assist, Rebound, Steal, dan Free Throw.
- **Deteksi Kondisi Kemenangan FIBA 3x3**:
  - Banner peringatan saat tim mencapai $\ge 21$ poin di waktu reguler dengan konfirmasi operator.
  - Transisi ke Overtime saat reguler berakhir imbang.
  - Banner peringatan saat tim mencapai 2 poin di Overtime dengan konfirmasi operator.

*Kriteria Penerimaan*:
- Skor bertambah akurat sesuai nilai tembakan (1 atau 2 poin, dipilih operator).
- Event tersimpan dalam satu transaksi Play dan tampil kronologis di Action Log.
- Reload browser memulihkan Game Clock tanpa selisih waktu signifikan.
- Banner kemenangan 21 poin dan overtime muncul dan meminta konfirmasi operator.

### Phase 5 — Possession Engine
- Migrasi `game_possession_changes`.
- Implementasi `PossessionEngine` di backend:
  - Auto-transition: Made Field Goal, Defensive Rebound, Turnover, Offensive Foul.
  - Kontrol manual Kiri/Kanan dengan pencatatan audit.
  - Penanganan kasus non-deterministik tanpa tebakan liar.

*Kriteria Penerimaan*:
- Turnover dan Made FG memindahkan indikator tim offense ke lawan.
- Defensive rebound memindahkan possession ke tim rebounder; offensive rebound mempertahankan possession.
- Perubahan manual tercatat di riwayat perubahan possession.

### Phase 6 — Statistics Engine, Shot Chart & Box Score Service
- Implementasi `StatisticsService` di backend:
  - Menghitung seluruh 12 metrik Player Box Score (PTS, FGM/FGA, 1PM/1PA, 2PM/2PA, FTM/FTA, OREB, DREB, REB, AST, STL, TO, PF) langsung dari `game_events` valid.
  - Menghitung statistik perbandingan tim (Team Comparison Stats).
  - Mengelompokkan titik tembakan ke zona half-court 3x3.
- Komponen visual `BasketballCourt.vue` (half-court 3x3):
  - Operator mengklik titik lapangan $\rightarrow$ menyimpan koordinat ternormalisasi ($0-100$).
  - Nilai poin dipilih oleh operator (1 PT / 2 PT), bukan dipaksa otomatis oleh koordinat di MVP.

*Kriteria Penerimaan*:
- Titik shot tampil dengan penanda hijau (Made) dan merah (Missed).
- Seluruh 12 metrik box score pemain dan agregasi tim terhitung akurat langsung dari event valid tanpa tabel cache terpisah.

### Phase 7 — Match Report, Printable Statistics (A4 Print/PDF) & Polish
- Pembuatan halaman `MatchReport.vue` (`/games/{game}/report`):
  - Match Summary (identitas pertandingan, skor, durasi, pemenang, officials).
  - Team Statistics Comparison table.
  - Player Box Score table untuk Tim A dan Tim B.
  - Shot chart visual report.
- **Implementasi Fitur Cetak Browser & Simpan PDF**:
  - Tombol `Print Preview` untuk melihat simulasi cetak di layar.
  - Tombol `Print / Save as PDF` yang memicu dialog cetak browser (`window.print()`).
  - CSS print stylesheet (`@media print`) format A4 portrait dengan `break-inside: avoid;` untuk mencegah tabel terpotong tidak wajar antarhalaman.
- Fitur Edit dan Void Event/Play pada Action Log dengan pencatatan `voided_at` dan `correction_reason`.
- Rekalkulasi otomatis skor, possession, dan statistik saat event di-void.
- Security audit (IDOR tests, boundary checks).

*Kriteria Penerimaan*:
- Pertandingan yang selesai dapat dibuka kembali dari Match History.
- Laporan statistik dapat dicetak dan disimpan sebagai PDF via browser pada format A4 dengan tata letak bersih dan profesional.
- Pembatalan tembakan Made secara otomatis mengurangi skor dan langsung merevisi angka di laporan Match Report.

---

## 4. Prioritas Kerja Singkat (Fokus Alur Kritis)

Jika pengerjaan difokuskan pada MVP tercepat:
1. Verifikasi auth dan migrasi master `basketball_teams` & `players`.
2. Transaksi pembuatan Regular Game (tim sementara & tim tersimpan).
3. Live Game Core: Scoreboard, Game Clock, 4 Action Buttons, dan Guided Follow-Up.
4. Possession Engine & Action Log.
5. Indikator Kemenangan 21 Poin & Overtime dengan konfirmasi operator.
6. Statistics Engine (12 metrik Player Box Score & Team Comparison).
7. Match Report & Printable Statistics (Print & Save as PDF A4).
8. Modul Turnamen & Fitur Void Event.

---

## 5. Checklist Pengujian Otomatis (Pest Testing)

- **Ownership & IDOR**: User A dilarang membaca, mengubah, atau menghapus tim, turnamen, game, atau event milik User B.
- **Regular Game Setup**: Berhasil membuat pertandingan murni dengan nama tim dan pemain sementara.
- **Tournament Game Constraints**: Hanya tim yang terdaftar di `tournament_basketball_teams` yang dapat dipilih.
- **Snapshot Immutability**: Memperbarui nama `basketball_teams` master tidak mengubah `game_teams.team_name_snapshot`.
- **Event Integrity Constraint**: Memverifikasi bahwa baris event `PRIMARY` wajib memiliki `event_type`, dan related event ber-`event_type = NULL`.
- **Scoring 3x3**:
  - Made 1-point menambah skor 1.
  - Made 2-point menambah skor 2.
  - Missed shot tidak menambah skor.
- **FIBA 3x3 Win Condition Alert**:
  - Event Made yang membuat skor mencapai 21 memicu flag status kondisi kemenangan.
  - Waktu habis imbang memicu opsi Overtime.
  - Tim pertama mencetak 2 poin di Overtime memicu flag status kemenangan overtime.
- **Possession Auto-Transition**:
  - Made Field Goal memindahkan possession ke lawan.
  - Defensive Rebound memindahkan possession ke tim rebounder.
  - Offensive Rebound mempertahankan possession.
  - Turnover memindahkan possession ke lawan.
  - Offensive Foul memindahkan possession ke lawan tanpa double-counting foul/turnover.
- **Game Clock Reload**: Simulasi reload saat running menghitung sisa waktu secara presisi via `clock_updated_at`.
- **Event Void Recalculation**: Membatalkan event Made langsung mengembalikan skor tim ke nilai sebelum tembakan masuk.
- **Statistics Engine & Match Report**:
  - Menguji ke-12 metrik Player Box Score (PTS, FGM, FGA, 1PM, 1PA, 2PM, 2PA, FTM, FTA, OREB, DREB, REB, AST, STL, TO, PF) menghasilkan angka yang sesuai dengan serangkaian game events.
  - Memverifikasi event berstatus void (`voided_at IS NOT NULL`) tidak diikutsertakan dalam agregasi statistik Match Report.
