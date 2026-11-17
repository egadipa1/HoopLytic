# System Architecture — WEB 3x3

## 1. Architecture Style

Gunakan Modular Monolith dan API-first architecture.

Jangan menggunakan microservices, Kubernetes, atau GraphQL untuk MVP. Prioritaskan struktur sederhana, konsisten, dan mudah dikerjakan dalam waktu terbatas.

## 2. Recommended Stack

- Backend: Laravel 13, PHP 8.3+
- Frontend: Vue 3 + TypeScript + Vite
- Database: PostgreSQL
- UI: Bootstrap 5
- State management: Pinia
- HTTP client: Axios
- Authentication: pilih satu mekanisme yang konsisten dengan deployment (Sanctum untuk first-party SPA atau JWT bila memang dibutuhkan). Jangan memasang dua sistem auth tanpa kebutuhan jelas.
- Redis/Reverb: opsional; tidak wajib untuk MVP single operator/device.

Jika versi paket atau runtime yang tersedia tidak mendukung Laravel 13, verifikasi kompatibilitas sebelum memilih versi lain. Jangan meng-upgrade dependency secara membabi buta.

## 3. High-Level Modules

### Backend domains
- Identity & Ownership
- Team Management
- Player Management
- Tournament Management
- Game Setup
- Live Game State
- Play & Event Recording
- Possession Engine
- Game Clock
- Statistics
- Match History & Reports

### Frontend areas
- Authentication
- Dashboard
- Teams
- Players
- Tournaments
- Game Setup
- Live Game
- Match History
- Match Detail/Report

## 4. Backend Layering

Pola yang disarankan:
- Controllers: HTTP request/response, validasi request dasar.
- Form Requests: validasi input.
- Policies: ownership authorization.
- Services/Actions: use case seperti CreateGame, RecordPlay, CorrectEvent, ChangePossession.
- Domain rules: scoring, possession transitions, statistics.
- Models: relasi dan persistence.
- Resources/DTOs: response API yang konsisten.

Jangan menaruh seluruh business logic pada controller atau komponen Vue.

## 5. Live Game Processing

Saat menerima Play:
1. Autentikasi user.
2. Validasi ownership Game.
3. Validasi status Game dan periode.
4. Validasi pemain/tim berada pada roster game.
5. Validasi jenis action dan subjenis.
6. Buat Play dan event terkait dalam transaksi.
7. Hitung dampak skor.
8. Hitung transisi possession jika deterministik.
9. Simpan possession change.
10. Kembalikan scoreboard, possession, dan Play terbaru.

Gunakan idempotency key atau request identifier agar retry tidak membuat Play duplikat.

## 6. Game Clock

- Backend menyimpan waktu dasar dan timestamp transisi.
- Frontend menghitung tampilan countdown dari state yang diterima.
- Pada pause, backend menghitung sisa waktu dan menyimpan state.
- Pada reload, frontend meminta state terbaru.
- Jangan mengandalkan setInterval browser sebagai sumber waktu resmi.
- Shot Clock tidak diimplementasikan.

## 7. Possession Engine

Buat satu service/domain component untuk aturan possession. Jangan menyalin aturan ke beberapa controller atau komponen frontend.

Input:
- Possession saat ini.
- Action dan subjenis.
- Tim/pemain pelaku.
- Related action (misalnya rebound).
- Konteks free throw/foul.
- Aturan kompetisi.

Output:
- Possession baru atau tidak berubah.
- Sumber perubahan.
- Alasan.
- Apakah perlu konfirmasi operator.

Jika hasil tidak deterministik, jangan menebak. Minta operator memilih atau mengonfirmasi.

## 8. Statistics Engine

- Statistik diturunkan dari event valid.
- Buat service/query terpisah.
- Pastikan event related tidak menyebabkan penghitungan ganda.
- Pisahkan FGM/FGA dari FTM/FTA.
- Shot chart hanya menggunakan event shot dengan koordinat valid.
- Koreksi/void harus memperbarui hasil agregasi.

## 9. Security

- Gunakan Policies/Gates untuk semua model privat.
- Query harus di-scope berdasarkan owner.
- Validasi relasi lintas owner.
- Jangan mempercayai `user_id` dari request body; ambil dari user terautentikasi.
- Uji akses ID milik user lain (IDOR).
- Simpan audit perubahan penting.

## 10. Realtime

MVP dapat menggunakan polling ringan atau refresh state bila hanya satu operator.

Tambahkan Laravel Reverb/WebSocket ketika dibutuhkan:
- scoreboard publik/live di layar lain;
- beberapa operator;
- dashboard penonton;
- sinkronisasi lintas perangkat.

Jangan menambahkan Redis/Reverb hanya karena tersedia jika belum dibutuhkan.
