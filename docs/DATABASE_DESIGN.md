# Database Design — WEB 3x3

> Rancangan konseptual untuk PostgreSQL. Nama/tipe kolom dapat disesuaikan saat migration, tetapi aturan relasi dan integritas harus dipertahankan.

## 1. Prinsip

- Semua data privat memiliki owner.
- Master Team/Player terpisah dari snapshot pertandingan.
- Regular Game dapat memiliki snapshot tanpa master ID.
- Tournament Game menggunakan Team peserta dan roster master.
- Satu Player master hanya milik satu Team.
- Satu Play dapat berisi banyak Game Event.
- Empat action utama: `MADE`, `MISSED`, `FOUL`, `TURNOVER`.
- Statistik diturunkan dari event valid.
- Tidak ada field Shot Clock.

## 2. Tabel

### users
- `id`
- `name`
- `email` (unique)
- `password`
- `photo` nullable
- timestamps

### tournaments
- `id`
- `created_by` FK users
- `name`
- `description` nullable
- `start_date` nullable
- `end_date` nullable
- `venue` nullable
- `city` nullable
- `country` nullable
- `status`
- timestamps
- soft delete/archive jika diperlukan

### teams
- `id`
- `user_id` FK users
- `name`
- `short_name`
- `primary_color`
- `secondary_color` nullable
- `logo` nullable
- timestamps
- `deleted_at` nullable

### players
- `id`
- `team_id` FK teams
- `name`
- `jersey_number`
- `photo` nullable
- `position` nullable
- `is_captain` default false (atau captain disimpan pada roster)
- timestamps
- `deleted_at` nullable

Aturan: Player master hanya memiliki satu `team_id`. Pastikan owner Team sama dengan owner yang sedang mengakses Player.

### tournament_teams
- `id`
- `tournament_id` FK tournaments
- `team_id` FK teams
- `registered_at`
- `status`
- unique (`tournament_id`, `team_id`)

Validasi: Tournament dan Team harus dimiliki user yang sama.

### officials
- `id`
- `user_id` FK users
- `first_name`
- `last_name` nullable
- `country` nullable
- `referee_level` nullable
- `photo` nullable
- timestamps

### games
- `id`
- `created_by` FK users
- `tournament_id` nullable FK tournaments
- `game_number` nullable
- `competition_name` nullable
- `scheduled_at` nullable
- `venue` nullable
- `city` nullable
- `court` nullable
- `country` nullable
- `game_mode` (`REGULAR`, `TOURNAMENT`)
- `periods_count`
- `period_duration_seconds`
- `timeout_limit` nullable
- `coach_enabled` boolean
- `status` (`DRAFT`, `READY`, `LIVE`, `PAUSED`, `FINISHED`, `CANCELLED`)
- `current_period_number`
- `clock_remaining_seconds`
- `clock_running` boolean
- `clock_started_at` nullable timestamp
- `possession_game_team_id` nullable FK game_teams
- `started_at` nullable
- `finished_at` nullable
- timestamps

Tidak boleh ada `shot_clock_seconds`.

Validasi: jika `game_mode=TOURNAMENT`, `tournament_id` wajib. Jika `REGULAR`, `tournament_id` null.

### game_teams
- `id`
- `game_id` FK games
- `team_id` nullable FK teams (null untuk temporary team)
- `side` (`A`, `B`)
- `team_name_snapshot`
- `short_name_snapshot` nullable
- `team_color_snapshot`
- `logo_snapshot` nullable
- `coach_name_snapshot` nullable
- `final_score` nullable
- timestamps
- unique (`game_id`, `side`)

Setiap game harus memiliki tepat dua game_teams. Validasi lintas baris dilakukan pada service/domain layer atau mekanisme database yang sesuai.

### game_players
- `id`
- `game_team_id` FK game_teams
- `player_id` nullable FK players (null untuk temporary player)
- `player_name_snapshot`
- `jersey_number_snapshot`
- `photo_snapshot` nullable
- `position_snapshot` nullable
- `is_captain`
- `is_starter`
- `is_active` atau status roster sesuai kebutuhan
- timestamps
- unique (`game_team_id`, `jersey_number_snapshot`)

Snapshot tetap dipakai walaupun `player_id` terisi.

### game_officials
- `id`
- `game_id` FK games
- `official_id` nullable FK officials
- `name_snapshot`
- `country_snapshot` nullable
- `role` (Crew Chief, Umpire, dan role lain)
- `shirt_number` nullable
- timestamps

### game_periods
- `id`
- `game_id` FK games
- `period_number`
- `duration_seconds`
- `started_at` nullable
- `ended_at` nullable
- `status`
- unique (`game_id`, `period_number`)

### game_plays
- `id`
- `game_id` FK games
- `game_period_id` FK game_periods
- `sequence_number`
- `clock_seconds`
- `score_team_a_before` nullable
- `score_team_b_before` nullable
- `score_team_a_after` nullable
- `score_team_b_after` nullable
- `possession_before_game_team_id` nullable FK game_teams
- `possession_after_game_team_id` nullable FK game_teams
- `created_by` FK users
- `created_at`
- `voided_at` nullable
- `correction_reason` nullable

Unique (`game_id`, `sequence_number`) untuk urutan Play.

### game_events
- `id`
- `play_id` FK game_plays
- `game_team_id` nullable FK game_teams
- `game_player_id` nullable FK game_players
- `event_type` (`MADE`, `MISSED`, `FOUL`, `TURNOVER`)
- `event_role` (`PRIMARY`, `ASSIST`, `REBOUND`, `STEAL`, `FOUL_DRAWN`, `FREE_THROW`, `OTHER_DETAIL`)
- `event_subtype` string/enum sesuai action
- `related_game_player_id` nullable FK game_players
- `shot_value` nullable (1 atau 2; free throw 1)
- `points_awarded` default 0
- `result` nullable (`MADE`, `MISSED`, atau nilai domain yang sesuai)
- `court_x` nullable numeric
- `court_y` nullable numeric
- `sequence_number`
- `metadata` JSONB nullable untuk detail tambahan yang tidak menjadi kolom inti
- `created_at`
- `voided_at` nullable
- `correction_reason` nullable

Catatan model:
- `event_type` hanya empat action utama untuk event utama.
- Related action seperti Assist/Rebound/Steal dapat direpresentasikan sebagai child event dengan `event_role` yang sesuai. Untuk child event, `event_type` dapat nullable pada implementasi final atau menggunakan model tabel detail terpisah. Pilih satu pola dan konsisten; jangan memaksa Assist menjadi salah satu dari empat action utama.
- Hindari menyimpan data inti hanya di JSONB jika data tersebut dipakai untuk statistik/filter.
- Pastikan event terkait berasal dari game dan roster yang sama.

### game_possession_changes (direkomendasikan)
- `id`
- `game_id` FK games
- `play_id` nullable FK game_plays
- `from_game_team_id` nullable FK game_teams
- `to_game_team_id` nullable FK game_teams
- `change_source` (`AUTOMATIC`, `MANUAL`, `INITIAL`, `PERIOD_RULE`)
- `reason` nullable
- `created_by` nullable FK users
- `created_at`

Menyimpan riwayat perubahan possession, bukan hanya state terakhir di games.

## 3. Relasi utama

- User 1:N Tournament
- User 1:N Game
- User 1:N Team
- Team 1:N Player
- Tournament N:M Team melalui tournament_teams
- Tournament 1:N Game
- Game 1:2 Game_Teams
- Game_Team 1:N Game_Players
- Game 1:N Game_Officials
- Game 1:N Game_Periods
- Game 1:N Game_Plays
- Game_Play 1:N Game_Events
- Game 1:N Possession_Changes

## 4. Statistik

Jangan membuat tabel statistik sebagai sumber kebenaran utama pada MVP.

Hitung dari event yang tidak di-void:
- Points.
- FGM/FGA.
- 1PT/2PT made/attempted sesuai definisi kompetisi.
- FTM/FTA.
- Offensive/Defensive/Total Rebounds.
- Assists.
- Steals.
- Blocks (jika dicatat).
- Turnovers.
- Fouls.

Gunakan query/aggregate service. Tambahkan cache/materialized view hanya setelah kebutuhan performa terbukti.

## 5. Indeks dan constraint awal

- Index semua `created_by`, `user_id`, dan FK yang sering difilter.
- Unique email.
- Unique (`tournament_id`, `team_id`).
- Unique (`game_id`, `side`).
- Unique (`game_team_id`, `jersey_number_snapshot`).
- Unique (`game_id`, `sequence_number`) pada Play.
- Index (`game_id`, `game_period_id`, `sequence_number`) sesuai pola query.
- Check `court_x` dan `court_y` berada pada rentang 0–100 jika tidak null.
- Check poin dan shot value berada pada nilai yang diperbolehkan.
- Gunakan FK dan transaksi saat membuat game beserta snapshot.

## 6. Transaksi pembuatan Game

Pembuatan game harus dilakukan dalam satu transaksi:
1. Validasi owner dan mode game.
2. Validasi Tournament dan peserta jika Tournament Game.
3. Buat Game.
4. Buat tepat dua Game_Teams.
5. Buat Game_Players snapshot untuk kedua tim.
6. Buat Game_Periods.
7. Buat Game_Officials snapshot.
8. Set initial possession sesuai aturan awal yang dipilih operator.
9. Commit.

Jika salah satu langkah gagal, rollback seluruh transaksi.
