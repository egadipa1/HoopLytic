# System Architecture — WEB 3x3

## 1. Architecture Style

WEB 3x3 menggunakan arsitektur **Modern Monolith** yang didukung oleh **Laravel 13** dan **Inertia.js v3**. 

- Seluruh kode frontend dan backend berada dalam satu kesatuan repository (frontend berada di direktori `resources/js/`).
- Komunikasi antara server dan browser dijalankan melalui Inertia.js v3 protocol dan Laravel Wayfinder, memberikan pengalaman Single Page Application (SPA) tanpa memerlukan decoupled frontend terpisah, konfigurasi CORS rumit, atau endpoint REST API publik yang redundan.
- **Batasan**: Jangan merancang decoupled SPA terpisah, Bootstrap 5, Axios, Pinia, microservices, maupun GraphQL untuk MVP.

## 2. Technology Stack

- **Backend Framework**: Laravel 13 (PHP 8.3+)
- **SPA Bridge**: Inertia.js v3 (`inertiajs/inertia-laravel` & `@inertiajs/vue3`)
- **Frontend Framework**: Vue 3 (Composition API dengan `<script setup lang="ts">`)
- **Type System & Build Tool**: TypeScript + Vite
- **Styling**: Tailwind CSS v4 (`@tailwindcss/vite`)
- **UI Components & Icons**: Reka UI / shadcn-vue primitives, `@lucide/vue`
- **Type-safe Routing / Actions**: Laravel Wayfinder (`@/actions`, `@/routes`)
- **Database Engine**: PostgreSQL
- **Authentication**: Laravel Fortify (memanfaatkan starter kit yang sudah terkonfigurasi pada project)
- **Code Formatter & Testing**: Laravel Pint, Pest PHP v4, PHPStan

## 3. High-Level Modules

### Backend Domains (`app/`)
- **Identity & Authorization**: Otentikasi Fortify, Laravel Policies untuk isolasi data privat.
- **Basketball Team Domain**: CRUD master tim bola basket (`basketball_teams`), warna identitas, dan logo.
- **Player Domain**: Roster pemain master (`players`), nomor jersey unik per tim.
- **Tournament Domain**: Pengelolaan turnamen dan registrasi tim peserta (`tournament_basketball_teams`).
- **Game Setup Domain**: Konfigurasi pertandingan reguler dan turnamen, pembuatan snapshot atomik (`game_teams`, `game_players`, `game_officials`).
- **Live Game & Clock Service**: Sinkronisasi Game Clock server-klien (`clock_remaining_seconds`, `clock_running`, `clock_updated_at`), deteksi kondisi 21 poin & overtime.
- **Play & Event Recording**: Pencatatan atomik `game_plays` dan `game_events` (Primary Event + Related Events).
- **Possession Engine**: Evaluasi deterministik perpindahan bola dan pencatatan riwayat perubahan possession.
- **Statistics Engine**: Kalkulasi agregasi dinamis langsung dari event valid.
- **Match History & Reports**: Penyajian data historis dan box score.

### Frontend Pages (`resources/js/pages/`)
- `auth/`: Login, Register, Forgot Password (bawaan starter kit).
- `Dashboard.vue`: Ringkasan aktivitas dan akses cepat.
- `basketball-teams/`: Index, Create, Edit, dan Kelola Roster Pemain.
- `tournaments/`: Index, Create, Detail, dan Pendaftaran Tim Peserta.
- `games/`:
  - `CreateRegularGame.vue`: Setup pertandingan reguler (tim tersimpan / sementara).
  - `CreateTournamentGame.vue`: Setup pertandingan dari tim peserta turnamen.
  - `LiveGame.vue`: Antarmuka operator live (Scoreboard, Clock, Possession, 4 Aksi Utama, Shot Chart, Action Log, Dialog Konfirmasi Kemenangan 21 Poin/Overtime).
  - `MatchReport.vue`: Match Report & Printable Statistics (Match Summary, Team Comparison, Player Box Score 12 metrik, Shot Chart, Print Preview, dan browser A4 Print/Save as PDF).
- `history/`: Daftar riwayat pertandingan masa lalu.

## 4. Backend Layering & Structure

Pola arsitektur backend diatur dalam layer yang bersih:
- **Controllers** (`app/Http/Controllers/`): Menerima HTTP request, memanggil service/action, dan mengembalikan `Inertia::render()` atau response redirect.
- **Form Requests** (`app/Http/Requests/`): Menangani validasi input secara ketat.
- **Policies** (`app/Policies/`): Memeriksa kepemilikan data (`user_id` atau `created_by`) sebelum mengizinkan aksi.
- **Actions / Services** (`app/Actions/` atau `app/Services/`):
  - `CreateGameAction`: Menjalankan transaksi setup game beserta snapshot.
  - `RecordPlayAction`: Menyimpan Play, Primary Event, Related Events, dan memicu kalkulasi skor/possession.
  - `PossessionEngine`: Menentukan aturan perpindahan possession.
  - `StatisticsCalculator`: Menghitung agregasi angka pemain dan tim.
- **Models** (`app/Models/`): Definisi relasi Eloquent, casts, dan scope kepemilikan.

## 5. Live Game Processing Architecture

Alur eksekusi saat operator mencatat suatu `Play`:
1. Request dikirim dari Vue via Inertia router / Wayfinder action.
2. Form Request memvalidasi pemain, tim, shot value, jenis aksi, dan koordinat.
3. Policy memverifikasi kepemilikan `games.created_by = auth()->id()`.
4. Eksekusi `DB::transaction`:
   - Buat baris `game_plays` dengan urutan `sequence_number` berikutnya.
   - Buat baris `game_events` untuk `PRIMARY` (`event_role = 'PRIMARY'`, `event_type = 'MADE'|'MISSED'|'FOUL'|'TURNOVER'`).
   - Buat baris `game_events` untuk related actions (jika ada, `event_role = 'ASSIST'|'REBOUND'|'STEAL'`, `event_type = NULL`).
   - Jika aksi `MADE`: tambahkan skor pada `game_teams`.
   - Jalankan `PossessionEngine`: jika hasil aksi deterministik, perbarui `games.possession_game_team_id` dan rekam ke `game_possession_changes`.
   - Periksa aturan skor: jika skor tim mencapai $\ge 21$ pada waktu reguler, set flag indikator kondisi kemenangan.
5. Kembalikan response Inertia terbaru ke klien.

## 6. Game Clock Architecture

- **Penyimpanan State Server**:
  - Kolom `clock_remaining_seconds` (sisa waktu saat terakhir diubah).
  - Kolom `clock_running` (true jika waktu sedang berjalan).
  - Kolom `clock_updated_at` (timestamp waktu server saat start atau pause ditekan).
- **Penghitungan di Sisi Klien (Frontend)**:
  - Frontend menjalankan `requestAnimationFrame` atau timer lokal murni untuk rendering visual countdown.
  - Sisa waktu aktual dihitung dari rumus:
    $$\text{sisa\_waktu} = \text{clock\_remaining\_seconds} - (\text{now}() - \text{clock\_updated\_at})$$
  - Saat browser di-reload atau koneksi terputus, komponen Vue memuat nilai terbaru dari server dan langsung melanjutkan perhitungan countdown secara mulus tanpa kehilangan presisi waktu.
  - **Efisiensi**: Sistem tidak memerlukan request HTTP atau penyimpanan ke database setiap detik. Database hanya di-update saat tombol Start, Pause, atau Period Switch ditekan.

## 7. Possession Engine Architecture

Logika possession dipusatkan dalam satu service backend (`PossessionEngine`):
- **Input**: Tim offense saat ini, tipe event, subjenis event, tim pelaku, tim lawan, dan event detail (seperti tim rebounder).
- **Aturan Deterministik**:
  - Made Field Goal $\rightarrow$ Possession beralih ke lawan.
  - Turnover $\rightarrow$ Possession beralih ke lawan.
  - Offensive Foul $\rightarrow$ Possession beralih ke lawan (tanpa mencatat duplikasi turnover).
  - Defensive Rebound $\rightarrow$ Possession beralih ke tim rebounder.
  - Offensive Rebound $\rightarrow$ Possession tetap pada tim rebounder.
- **Aturan Non-Deterministik**:
  - Defensive Foul, situasi Free Throw teknis, atau Missed Shot tanpa rebound tidak memicu perubahan otomatis; sistem menunggu aksi berikutnya atau koreksi manual operator melalui tombol Kiri/Kanan.

## 8. Statistics Architecture

- Statistik tidak diduplikasi ke dalam tabel cache statis pada MVP.
- Seluruh metrik diturunkan secara langsung melalui query agregasi SQL / Eloquent dari baris `game_events` yang valid (`voided_at IS NULL`).
- **Konsistensi**: Jika suatu event dibatalkan (*voided*) atau dikoreksi oleh operator, pemanggilan query berikutnya secara otomatis menghasilkan angka statistik yang benar dan akurat tanpa risiko inkonsistensi cache.

## 9. Keamanan & Proteksi IDOR

- Tidak mempercayai `user_id` atau `created_by` dari payload request. Seluruh mutasi data mengaitkan pemilik langsung dari `auth()->id()`.
- Semua route dilindungi middleware `auth` dan Policy kepemilikan.
- Verifikasi ketat memastikan `game_teams`, `game_players`, dan `game_events` yang dimanipulasi benar-benar merupakan anggota dari `game_id` yang bersangkutan.
