# Database Design — WEB 3x3

> Rancangan skema basis data untuk PostgreSQL. Menggunakan konvensi penamaan standar Laravel (snake_case, plural). Aturan relasi, constraint, dan integritas data wajib dipertahankan.

## 1. Prinsip Utama

- **Pemisahan Entitas Workspace & Basket**: Tabel `teams` bawaan starter kit berfungsi sebagai workspace multi-user akun dan dibiarkan utuh. Seluruh entitas tim bola basket menggunakan nama tabel `basketball_teams`.
- **Private Data Ownership**: Setiap entitas master dan game terhubung ke pemiliknya (`user_id` atau `created_by`).
- **Master Data vs Snapshot**: Master data (`basketball_teams`, `players`) terpisah dari snapshot pertandingan (`game_teams`, `game_players`, `game_officials`).
- **Fleksibilitas Regular Game**: Regular Game dapat memiliki snapshot tim dan pemain tanpa memerlukan master ID (`basketball_team_id` dan `player_id` bersifat nullable di tabel snapshot).
- **Struktur Play dan Event**: Satu `game_plays` dapat menampung banyak `game_events`.
- **Aturan Event**: Satu tabel `game_events` menggunakan `event_role` dan `event_type`. Baris `PRIMARY` wajib memiliki `event_type`, sedangkan related events memiliki `event_type = NULL`.
- **Game Clock**: State waktu disimpan melalui `clock_remaining_seconds`, `clock_running`, dan `clock_updated_at`.
- **Tidak Ada Shot Clock**: Tidak ada kolom shot clock pada tabel mana pun.
- **Statistik Dinamis**: Statistik diturunkan langsung dari event valid (`voided_at IS NULL`). Tidak ada tabel cache atau denormalisasi statistik sebagai sumber data utama.

---

## 2. Definisi Tabel

### users
*(Tabel bawaan Laravel starter kit)*
- `id` (bigint, primary key)
- `name` (varchar)
- `email` (varchar, unique)
- `password` (varchar)
- `current_team_id` (bigint, nullable) — *kolom workspace starter kit*
- `timestamps`

### basketball_teams
*(Entitas Master Tim Bola Basket — dinamai `basketball_teams` agar tidak bertabrakan dengan tabel workspace `teams`)*
- `id` (bigint, primary key)
- `user_id` (bigint, FK `users.id`, on delete cascade)
- `name` (varchar)
- `short_name` (varchar, max 5)
- `primary_color` (varchar, misal hex code `#1E40AF`)
- `secondary_color` (varchar, nullable)
- `logo` (varchar, nullable)
- `timestamps`
- `deleted_at` (timestamp, nullable — soft delete)

*Indeks*: `user_id`

### players
*(Entitas Master Pemain Bola Basket)*
- `id` (bigint, primary key)
- `basketball_team_id` (bigint, FK `basketball_teams.id`, on delete cascade)
- `name` (varchar)
- `jersey_number` (varchar, max 4)
- `photo` (varchar, nullable)
- `position` (varchar, nullable)
- `is_captain` (boolean, default false)
- `timestamps`
- `deleted_at` (timestamp, nullable — soft delete)

*Constraint*: `unique(basketball_team_id, jersey_number)` saat `deleted_at IS NULL`.
*Aturan*: Satu pemain master hanya terhubung ke satu `basketball_team`.

### tournaments
- `id` (bigint, primary key)
- `created_by` (bigint, FK `users.id`, on delete cascade)
- `name` (varchar)
- `description` (text, nullable)
- `start_date` (date, nullable)
- `end_date` (date, nullable)
- `venue` (varchar, nullable)
- `city` (varchar, nullable)
- `country` (varchar, nullable)
- `status` (varchar, default `'DRAFT'` — misal `DRAFT`, `ONGOING`, `COMPLETED`, `ARCHIVED`)
- `timestamps`
- `deleted_at` (timestamp, nullable)

*Indeks*: `created_by`, `status`

### tournament_basketball_teams
*(Pendaftaran Tim Basket Peserta Turnamen)*
- `id` (bigint, primary key)
- `tournament_id` (bigint, FK `tournaments.id`, on delete cascade)
- `basketball_team_id` (bigint, FK `basketball_teams.id`, on delete cascade)
- `registered_at` (timestamp, default `now()`)
- `status` (varchar, default `'ACTIVE'`)
- `timestamps`

*Constraint*: `unique(tournament_id, basketball_team_id)`
*Validasi*: Tournament dan Basketball Team harus dimiliki oleh user yang sama.

### officials
- `id` (bigint, primary key)
- `user_id` (bigint, FK `users.id`, on delete cascade)
- `first_name` (varchar)
- `last_name` (varchar, nullable)
- `country` (varchar, nullable)
- `referee_level` (varchar, nullable)
- `photo` (varchar, nullable)
- `timestamps`

### games
- `id` (bigint, primary key)
- `created_by` (bigint, nullable, FK `users.id`, on delete set null)
- `tournament_id` (bigint, nullable, FK `tournaments.id`, on delete set null)
- `game_number` (varchar, nullable)
- `competition_name` (varchar, nullable)
- `scheduled_at` (timestamp with time zone, nullable)
- `venue` (varchar, nullable)
- `city` (varchar, nullable)
- `court` (varchar, nullable)
- `country` (varchar, nullable)
- `game_mode` (varchar — `'REGULAR'`, `'TOURNAMENT'`)
- `periods_count` (integer, default 1)
- `period_duration_seconds` (integer, default 600 — 10 menit)
- `target_score` (integer, default 21 — batas menang FIBA 3x3 reguler)
- `overtime_target_points` (integer, default 2 — target skor babak overtime)
- `is_overtime` (boolean, default false)
- `timeout_limit` (integer, default 1)
- `coach_enabled` (boolean, default false)
- `status` (varchar, default `'DRAFT'` — `'DRAFT'`, `'READY'`, `'LIVE'`, `'PAUSED'`, `'FINISHED'`, `'CANCELLED'`)
- `current_period_number` (integer, default 1)
- `clock_remaining_seconds` (integer, default 600)
- `clock_running` (boolean, default false)
- `clock_updated_at` (timestamp with time zone, nullable)
- `possession_game_team_id` (bigint, nullable — FK `game_teams.id`)
- `started_at` (timestamp with time zone, nullable)
- `finished_at` (timestamp with time zone, nullable)
- `timestamps`

*Catatan*: Tidak ada kolom `shot_clock_seconds`.
*Validasi*: Jika `game_mode = 'TOURNAMENT'`, `tournament_id` wajib diisi.

### game_teams
*(Snapshot Tim pada Pertandingan)*
- `id` (bigint, primary key)
- `game_id` (bigint, FK `games.id`, on delete cascade)
- `basketball_team_id` (bigint, nullable, FK `basketball_teams.id`, on delete set null)
- `side` (varchar, `'A'` atau `'B'`)
- `team_name_snapshot` (varchar)
- `short_name_snapshot` (varchar, max 5, nullable)
- `team_color_snapshot` (varchar — warna primer)
- `secondary_color_snapshot` (varchar, nullable — warna sekunder)
- `logo_snapshot` (varchar, nullable)
- `coach_name_snapshot` (varchar, nullable)
- `final_score` (integer, default 0)
- `timestamps`

*Constraint*: `unique(game_id, side)`, `unique(game_id, basketball_team_id)` saat `basketball_team_id IS NOT NULL`. Setiap game memiliki tepat 2 baris `game_teams`.

### game_players
*(Snapshot Pemain pada Pertandingan)*
- `id` (bigint, primary key)
- `game_team_id` (bigint, FK `game_teams.id`, on delete cascade)
- `player_id` (bigint, nullable, FK `players.id`, on delete set null)
- `player_name_snapshot` (varchar)
- `jersey_number_snapshot` (varchar, max 4)
- `photo_snapshot` (varchar, nullable)
- `position_snapshot` (varchar, nullable)
- `is_captain` (boolean, default false)
- `is_starter` (boolean, default false)
- `is_active` (boolean, default true)
- `timestamps`

*Constraint*: `unique(game_team_id, jersey_number_snapshot)`, `unique(game_team_id, player_id)` saat `player_id IS NOT NULL`

### game_officials
*(Snapshot Petugas Pertandingan)*
- `id` (bigint, primary key)
- `game_id` (bigint, FK `games.id`, on delete cascade)
- `official_id` (bigint, nullable, FK `officials.id`, on delete set null)
- `name_snapshot` (varchar)
- `country_snapshot` (varchar, nullable)
- `role` (varchar — `'Crew Chief'`, `'Umpire'`, dll)
- `shirt_number` (varchar, nullable)
- `timestamps`

*Constraint*: `unique(game_id, official_id)` saat `official_id IS NOT NULL`

### game_periods
- `id` (bigint, primary key)
- `game_id` (bigint, FK `games.id`, on delete cascade)
- `period_number` (integer — 1 untuk reguler, 2 untuk overtime, dst)
- `period_type` (varchar, default `'REGULATION'` — `'REGULATION'`, `'OVERTIME'`)
- `duration_seconds` (integer, default 600)
- `started_at` (timestamp with time zone, nullable)
- `ended_at` (timestamp with time zone, nullable)
- `status` (varchar, default `'PENDING'` — `'PENDING'`, `'LIVE'`, `'ENDED'`)
- `timestamps`

*Constraint*: `unique(game_id, period_number)`

### game_plays
- `id` (bigint, primary key)
- `game_id` (bigint, FK `games.id`, on delete cascade)
- `game_period_id` (bigint, FK `game_periods.id`, on delete cascade)
- `sequence_number` (integer)
- `clock_seconds` (integer)
- `score_team_a_before` (integer, default 0)
- `score_team_b_before` (integer, default 0)
- `score_team_a_after` (integer, default 0)
- `score_team_b_after` (integer, default 0)
- `possession_before_game_team_id` (bigint, nullable, FK `game_teams.id`)
- `possession_after_game_team_id` (bigint, nullable, FK `game_teams.id`)
- `idempotency_key` (varchar(64), nullable)
- `created_by` (bigint, nullable, FK `users.id`, on delete set null)
- `created_at` (timestamp with time zone, default `now()`)
- `voided_at` (timestamp with time zone, nullable)
- `correction_reason` (text, nullable)

*Constraint*: `unique(game_id, sequence_number)`, `unique(idempotency_key)`

### game_events
- `id` (bigint, primary key)
- `play_id` (bigint, FK `game_plays.id`, on delete cascade)
- `game_team_id` (bigint, nullable, FK `game_teams.id`, on delete set null)
- `game_player_id` (bigint, nullable, FK `game_players.id`, on delete set null)
- `event_role` (varchar, not null — `'PRIMARY'`, `'ASSIST'`, `'REBOUND'`, `'STEAL'`, `'FOUL_DRAWN'`, `'FREE_THROW'`, `'OTHER_DETAIL'`)
- `event_type` (varchar, nullable — `'MADE'`, `'MISSED'`, `'FOUL'`, `'TURNOVER'`, `NULL`)
- `event_subtype` (varchar, nullable — misal `'Jump Shot'`, `'Layup'`, `'Bad Pass'`, `'Personal Foul'`)
- `related_game_player_id` (bigint, nullable, FK `game_players.id`)
- `shot_value` (smallint, nullable — 1 atau 2; free throw 1)
- `points_awarded` (smallint, default 0)
- `result` (varchar, nullable — `'MADE'`, `'MISSED'`)
- `court_x` (numeric(5,2), nullable)
- `court_y` (numeric(5,2), nullable)
- `sequence_number` (integer, default 1)
- `metadata` (jsonb, nullable)
- `created_at` (timestamp with time zone, default `now()`)
- `voided_at` (timestamp with time zone, nullable)
- `correction_reason` (text, nullable)

*Constraint Integritas Event*:
```sql
CHECK (
    (event_role = 'PRIMARY' AND event_type IS NOT NULL) OR
    (event_role != 'PRIMARY' AND event_type IS NULL)
)
```
*Constraint Koordinat*:
```sql
CHECK (court_x IS NULL OR (court_x >= 0 AND court_x <= 100))
CHECK (court_y IS NULL OR (court_y >= 0 AND court_y <= 100))
```

### game_possession_changes
- `id` (bigint, primary key)
- `game_id` (bigint, FK `games.id`, on delete cascade)
- `play_id` (bigint, nullable, FK `game_plays.id`, on delete cascade)
- `game_period_id` (bigint, nullable, FK `game_periods.id`, on delete set null)
- `clock_seconds` (integer, nullable)
- `from_game_team_id` (bigint, nullable, FK `game_teams.id`, on delete set null)
- `to_game_team_id` (bigint, nullable, FK `game_teams.id`, on delete set null)
- `change_source` (varchar — `'AUTOMATIC'`, `'MANUAL'`, `'INITIAL'`, `'PERIOD_RULE'`)
- `reason` (varchar, nullable)
- `created_by` (bigint, nullable, FK `users.id`, on delete set null)
- `created_at` (timestamp with time zone, default `now()`)

---

## 3. Relasi Utama

```
User 1:N Basketball_Teams
User 1:N Tournaments
User 1:N Games
User 1:N Officials

Basketball_Team 1:N Players
Tournament N:M Basketball_Teams (via tournament_basketball_teams)
Tournament 1:N Games

Game 1:2 Game_Teams
Game 1:N Game_Officials
Game 1:N Game_Periods
Game 1:N Game_Plays
Game 1:N Game_Possession_Changes

Game_Team 1:N Game_Players
Game_Play 1:N Game_Events (1 Primary Event + N Related Events)
```

---

## 4. Transaksi Pembuatan Game (Atomic Setup)

Seluruh pembuatan game wajib berada dalam satu `DB::transaction`:
1. Validasi kepemilikan user dan mode game (`REGULAR` vs `TOURNAMENT`).
2. Validasi kedua tim peserta dan roster yang dipilih.
3. Buat record `games` beserta konfigurasi periode dan target poin (21 reguler, 2 overtime).
4. Buat tepat dua record `game_teams` (Sisi A dan Sisi B) berisi snapshot identitas tim.
5. Buat record `game_players` untuk roster snapshot kedua tim.
6. Buat record `game_periods` untuk periode reguler (Periode 1, durasi 600 detik).
7. Buat record `game_officials` snapshot jika diisi.
8. Set initial possession dan catat di `game_possession_changes`.
9. Commit transaksi. Jika salah satu langkah gagal, batalkan seluruhnya (*rollback*).

---

## 5. Sumber Kebenaran Statistik & Agregasi Match Report (Event-Driven)

Sesuai prinsip arsitektur, **tidak ada tabel cache atau denormalisasi statistik** yang disimpan di database sebagai sumber kebenaran. Semua statistik pada Match Report dan Player Box Score dihitung secara dinamis dari baris `game_events` yang valid (`voided_at IS NULL`):

1. **Points (PTS)**: `SUM(points_awarded)`
2. **Field Goals (FGM / FGA)**:
   - FGM: `COUNT(*)` where `event_role = 'PRIMARY'` and `event_type = 'MADE'` and `shot_value IN (1, 2)` and `event_subtype != 'Free Throw Made'`
   - FGA: `COUNT(*)` where `event_role = 'PRIMARY'` and `event_type IN ('MADE', 'MISSED')` and `shot_value IN (1, 2)` and `event_subtype NOT IN ('Free Throw Made', 'Free Throw Missed')`
3. **1-Point (1PM / 1PA)**:
   - 1PM: `COUNT(*)` where `event_role = 'PRIMARY'` and `event_type = 'MADE'` and `shot_value = 1` and `event_subtype != 'Free Throw Made'`
   - 1PA: `COUNT(*)` where `event_role = 'PRIMARY'` and `event_type IN ('MADE', 'MISSED')` and `shot_value = 1` and `event_subtype NOT IN ('Free Throw Made', 'Free Throw Missed')`
4. **2-Point (2PM / 2PA)**:
   - 2PM: `COUNT(*)` where `event_role = 'PRIMARY'` and `event_type = 'MADE'` and `shot_value = 2`
   - 2PA: `COUNT(*)` where `event_role = 'PRIMARY'` and `event_type IN ('MADE', 'MISSED')` and `shot_value = 2`
5. **Free Throw (FTM / FTA)**:
   - FTM: `COUNT(*)` where `event_role = 'FREE_THROW'` and (`result = 'MADE'` OR `event_subtype = 'Free Throw Made'`)
   - FTA: `COUNT(*)` where `event_role = 'FREE_THROW'`
6. **Rebounds (OREB, DREB, REB)**:
   - OREB: `COUNT(*)` where `event_role = 'REBOUND'` dan tim pemain rebounder sama dengan tim penembak (atau `event_subtype = 'Offensive Rebound'`)
   - DREB: `COUNT(*)` where `event_role = 'REBOUND'` dan tim pemain rebounder adalah tim lawan (atau `event_subtype = 'Defensive Rebound'`)
   - REB: `OREB + DREB`
7. **Assists (AST)**: `COUNT(*)` where `event_role = 'ASSIST'`
8. **Steals (STL)**: `COUNT(*)` where `event_role = 'STEAL'`
9. **Turnovers (TO)**: `COUNT(*)` where `event_role = 'PRIMARY'` and `event_type = 'TURNOVER'` (*Offensive Foul* dihitung sebagai PF, bukan TO)
10. **Personal Fouls (PF)**: `COUNT(*)` where `event_role = 'PRIMARY'` and `event_type = 'FOUL'`
11. **Team Fouls**: `COUNT(*)` where `event_role = 'PRIMARY'` and `event_type = 'FOUL'` and `event_subtype IN ('Personal Foul', 'Offensive Foul')` (*Technical Foul* dan *Unsportsmanlike Foul* tidak masuk Team Fouls)

Jika terjadi koreksi atau pembatalan event (`voided_at IS NOT NULL`), event tersebut secara instan tereliminasi dari kalkulasi agregat tanpa memerlukan batch recalculation atau pembersihan cache database.
