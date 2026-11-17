# Implementation Plan — WEB 3x3

## 1. Strategy

Bangun MVP secara vertikal: satu alur dari membuat game sampai menyimpan hasil harus berfungsi sebelum menambah fitur lanjutan.

Jangan membuat semua halaman sebagai mockup tanpa backend. Setiap modul harus memiliki validasi, persistence, dan acceptance test.

## 2. Suggested project structure

Contoh struktur repository (dapat disesuaikan):

```text
web-3x3/
├── backend/
│   ├── app/
│   │   ├── Models/
│   │   ├── Http/
│   │   ├── Policies/
│   │   ├── Services/
│   │   └── Domain/
│   ├── database/
│   │   ├── migrations/
│   │   └── seeders/
│   └── tests/
├── frontend/
│   ├── src/
│   │   ├── api/
│   │   ├── components/
│   │   ├── layouts/
│   │   ├── pages/
│   │   ├── stores/
│   │   └── types/
│   └── tests/
├── docs/
└── AGENTS.md
```

## 3. Work phases

### Phase 1 — Foundation
- Setup repository dan environment.
- Setup Laravel API dan Vue 3 + TypeScript + Vite.
- Setup PostgreSQL.
- Setup authentication.
- Implement ownership policy.
- Buat lint/test command.

Acceptance:
- User dapat login.
- API privat memblokir user lain.
- Frontend dapat memanggil API.

### Phase 2 — Master Data
- Team CRUD.
- Player CRUD.
- Player belongs to exactly one Team.
- Officials CRUD dasar.

Acceptance:
- User dapat mengelola tim dan roster.
- User tidak dapat mengakses master data milik user lain.

### Phase 3 — Tournament and Game Setup
- Tournament CRUD.
- Tournament-Team registration.
- Regular Game setup.
- Tournament Game setup.
- Snapshot Team/Player/Official.
- Game Period creation.

Acceptance:
- Regular Game dapat dibuat tanpa master data.
- Tournament Game hanya memakai peserta Tournament.
- Snapshot tidak berubah saat master data diedit.

### Phase 4 — Live Game Core
- Scoreboard.
- Game Clock.
- Player selection.
- Four main actions.
- Play/Event persistence.
- Action Log.
- Idempotency.

Acceptance:
- Made/Missed/Foul/Turnover dapat dicatat.
- Skor benar.
- Play dan related action tersimpan.
- Reload tidak menghilangkan state.

### Phase 5 — Possession
- Possession state.
- Automatic transition rules.
- Manual left/right control.
- Possession change history.
- Confirmation for ambiguous foul/free-throw situations.

Acceptance:
- Turnover memindahkan possession.
- Defensive rebound memindahkan possession ke rebounder.
- Offensive rebound mempertahankan possession.
- Made field goal memindahkan possession ke lawan.
- Foul hanya mengubah possession jika aturan jenis foul menyatakannya.
- Manual correction tercatat.

### Phase 6 — Shot Chart and Statistics
- Half-court component.
- Relative coordinate capture.
- Statistics queries.
- Zone calculation.
- Player/team summary.

Acceptance:
- Lokasi shot tersimpan konsisten.
- Statistik Made/Missed dan poin sesuai event.
- Related action tidak terhitung ganda.

### Phase 7 — History, QA, and Polish
- Match history.
- Match detail/report.
- Event correction/void.
- Ownership/security tests.
- UI polish.
- Backup/recovery checks.

Acceptance:
- Game selesai dapat dibuka kembali.
- Snapshot tetap benar.
- Koreksi memperbarui skor dan statistik.
- Tidak ada akses lintas user.

## 4. One-week priority

Jika waktu hanya satu minggu, urutan prioritas:
1. Setup dan auth.
2. Team/player dan temporary roster.
3. Create Regular Game.
4. Live scoreboard, clock, dan empat action.
5. Play log dan possession.
6. Basic statistics dan match history.
7. Tournament dasar jika core game sudah stabil.
8. Shot chart dapat dimulai sederhana; pastikan koordinat tersimpan sejak awal.

Jangan mengorbankan keakuratan event, ownership, dan snapshot hanya demi banyaknya halaman.

## 5. Testing checklist

- Ownership: user A tidak dapat membaca/update/delete data user B.
- Regular Game tanpa master team/player.
- Regular Game dengan saved team/player.
- Tournament Game dengan subset roster.
- Edit master data setelah game dibuat.
- Made 1-point dan 2-point.
- Free throw Made/Missed.
- Missed + offensive rebound.
- Missed + defensive rebound.
- Turnover + steal.
- Offensive foul tidak menggandakan turnover.
- Defensive foul tidak otomatis mengubah possession.
- Manual possession correction.
- Shot coordinate boundary 0 dan 100.
- Event void/correction.
- Browser reload saat clock berjalan.
- Request retry tidak membuat event duplikat.
