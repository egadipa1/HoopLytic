# UI/UX Guidelines — WEB 3x3

## 1. Prinsip Desain
- **Kecepatan & Ergonomi Operator**: Input pertandingan berlangsung cepat di lapangan; rancang alur seminimal mungkin klik dengan tombol sentuh/klik yang besar.
- **Empat Tombol Utama Paling Menonjol**: Tombol `MADE`, `MISSED`, `FOUL`, dan `TURNOVER` harus langsung terlihat tanpa scroll.
- **Guided Form Kontekstual**: Opsi detail lanjutan (Assist, Rebound, Steal, Foul Drawn, Free Throw) hanya muncul ketika aksi utama terkait dipilih.
- **Tidak Ada Shot Clock**: Jangan menampilkan timer, tombol, atau indikator Shot Clock pada layar mana pun.
- **Warna Tim Konsisten**: Scoreboard, tombol possession, dan selektor pemain menggunakan warna primer tim sebagai identitas visual.
- **Desain Khusus Landscape**: Layout Live Game dioptimalkan untuk perangkat laptop atau tablet dalam orientasi landscape.
- **Design System**: Menggunakan **Tailwind CSS v4** dengan primitif komponen **Reka UI / shadcn-vue** dan ikon dari `@lucide/vue`.

## 2. Navigasi Utama
- **Dashboard**: Ringkasan aktivitas dan akses cepat pembuatan game.
- **Games**: Daftar pertandingan aktif dan arsip pertandingan.
- **Tournaments**: Daftar turnamen dan manajemen tim peserta.
- **Basketball Teams**: Pengelolaan master tim bola basket dan roster pemain.
- **Match History**: Riwayat pertandingan lampau dan akses ke Match Report.

## 3. Form Pembuatan Game (Setup Wizard)
Bagi form pembuatan game ke dalam langkah-langkah yang terstruktur:
1. **Informasi Pertandingan**: Nomor game, nama kompetisi, tanggal/jam, venue, dan court.
2. **Setup Tim Sisi A dan Sisi B**:
   - Opsi radio: `Use Saved Basketball Team` atau `Create Temporary Team`.
   - Jika tim tersimpan: dropdown pencarian tim basket master.
   - Jika tim sementara: input nama tim, short name, dan pilihan warna tim.
3. **Seleksi Roster & Pemain**:
   - Menampilkan daftar pemain tim terpilih atau form input cepat untuk pemain sementara (Nama & Nomor Jersey).
   - Menetapkan status starter dan captain.
4. **Officials & Aturan**:
   - Menetapkan Crew Chief dan Umpire.
   - Durasi periode (default 10 menit), target skor 21 poin, dan target overtime 2 poin.
5. **Review & Mulai Game**: Ringkasan konfigurasi sebelum diarahkan ke layar Live Game.

## 4. Layout Layar Live Game

Antarmuka Live Game dibagi menjadi 4 zona utama dalam satu tampilan tanpa memerlukan scroll vertikal pada resolusi standar ($1366\times 768$ atau lebih besar):

```
┌─────────────────────────────────────────────────────────────────────────────┐
│ HEADER: Nama Kompetisi • Game #01 • Status: LIVE • [Finish Game]            │
├──────────────────────────────────────┬──────────────────────────────────────┤
│ SCOREBOARD & GAME CLOCK              │ POSSESSION CONTROLS                  │
│ [Team A: 14]   [ 04:32 ]   [Team B: 12]│ [ < OFFENSE: Team A ]  [ Team B > ]  │
│ Fouls: 4 | TO: 1           Fouls: 5 | TO: 0│                                      │
├──────────────────────────────────────┴──────────────────────────────────────┤
│ [ALERT BANNER: Win Condition / Overtime Prompt (Muncul saat trigger terpenuhi)]│
├───────────────────┬──────────────────────────┬──────────────────────────────┤
│ PLAYER SELECTOR   │ ACTION & GUIDED PANEL    │ HALF-COURT SHOT CHART        │
│ • Team A Roster   │ [ MADE ]    [ MISSED ]   │ [Visual Half-Court 3x3]      │
│   #7 Player X     │ [ FOUL ]    [ TURNOVER ] │                              │
│   #10 Player Y    ├──────────────────────────┤ Klik lokasi shot (X, Y)      │
│ • Team B Roster   │ Guided Details Form      │ Titik Hijau: Made            │
│   #3 Player Z     │ [1 PT] [2 PT] [Free Throw]│ Titik Merah: Missed          │
│   #8 Player W     │ + Assist / Rebound / Steal│                              │
├───────────────────┴──────────────────────────┴──────────────────────────────┤
│ ACTION LOG (BOTTOM DRAWER / RIGHT SIDE PANEL):                              │
│ 04:12 - #7 Player X MADE 2PT (Assist: #10 Player Y) • Skor: 14 - 12 [Void]  │
└─────────────────────────────────────────────────────────────────────────────┘
```

## 5. Tombol Aksi Utama & Guided Follow-Up

Empat tombol aksi utama menggunakan warna kontras tinggi:
- **`MADE`** (Hijau / Emerald): Tembakan masuk.
  - Membuka tombol pilihan nilai tembakan: `1 Point`, `2 Points`, `Free Throw (1 Pt)`.
  - Input assist opsional (dropdown rekan satu tim).
- **`MISSED`** (Merah / Rose): Tembakan gagal.
  - Pilihan nilai tembakan percobaan: `1 Point` atau `2 Points`.
  - Pilihan rebounder langsung dari daftar pemain kedua tim (otomatis deteksi Offensive / Defensive Rebound).
- **`FOUL`** (Kuning / Amber): Pelanggaran.
  - Pilihan subjenis: Personal, Offensive, Technical, Unsportsmanlike.
  - Pilihan pemain yang dilanggar (*foul drawn*).
  - Pilihan konsekuensi free throw.
- **`TURNOVER`** (Oranye / Zinc): Kehilangan bola.
  - Pilihan subjenis: Bad pass, traveling, out of bounds, dll.
  - Pilihan pemain lawan yang merebut bola (*steal*).

> **PENTING**: Assist, Rebound, Steal, Foul Drawn, dan Free Throw **tidak boleh** memiliki tombol independen di panel utama.

## 6. Penanganan Kondisi Kemenangan FIBA 3x3 (Win Alerts)

- **Kondisi 21 Poin (Waktu Reguler)**:
  - Saat suatu tim mencapai $\ge 21$ poin pada waktu reguler, sistem memunculkan banner peringatan warna emas/hijau di bagian atas scoreboard:
    > 🏆 **Kondisi Kemenangan Tercapai!** Tim [Nama Tim] telah mencetak [21] poin.
    > `[ Selesaikan Pertandingan ]`  `[ Lanjutkan Pertandingan ]`
- **Kondisi Imbang Waktu Reguler**:
  - Saat clock menunjukkan `00:00` dan skor imbang:
    > ⏱️ **Waktu Reguler Berakhir Imbang ([Skor] - [Skor])**.
    > `[ Mulai Babak Overtime ]`
- **Kondisi Kemenangan Overtime (Target 2 Poin)**:
  - Saat salah satu tim mencetak 2 poin di babak Overtime:
    > 🏆 **Kemenangan Overtime!** Tim [Nama Tim] telah mencetak 2 poin di Overtime.
    > `[ Selesaikan Pertandingan ]`  `[ Lanjutkan Pertandingan ]`
- **Human-in-the-Loop**: Sistem **tidak pernah** mengunci layar atau mengubah status game menjadi `FINISHED` secara otomatis tanpa konfirmasi klik dari operator.

## 7. Half-Court Shot Chart UI
- Menampilkan setengah lapangan basket 3x3 dengan garis busur 2-poin dan area kunci (*key area*).
- Operator mengklik titik lapangan untuk menandai posisi tembakan.
- Titik koordinat relatif ($0–100$) ditampilkan dengan lingkaran penanda:
  - Hijau: Made field goal.
  - Merah: Missed field goal.
- Sediakan tombol `Batal Titik / Tanpa Lokasi` jika operator tidak sempat mencatat titik secara tepat.
- **Pemilihan nilai 1 atau 2 poin dilakukan manual melalui tombol radio/segment**, bukan dipaksa oleh sistem berdasarkan koordinat klik.

## 8. Action Log & Audit Void
- Menampilkan urutan `Play` dari yang terbaru ke terlama.
- Aksi utama ditampilkan dengan font tebal; aksi lanjutan (Assist, Rebound, Steal) ditampilkan menjorok ke dalam dengan garis penghubung visual.
- Setiap entri Play memiliki tombol `Edit` dan `Void`.
- Saat tombol `Void` ditekan, modal konfirmasi meminta operator mengisi alasan pembatalan sebelum event dinonaktifkan.

## 9. Match Report & Printable Statistics UI Guidelines

Halaman Match Report (`/games/{game}/report`) didesain memiliki tampilan ganda yang mulus: antarmuka layar modern dan layout cetak standar A4 yang profesional.

### 9.1 Struktur Halaman Laporan di Layar
1. **Toolbar Aksi Atas**:
   - Tombol `Kembali ke Match History`.
   - Tombol `Print Preview` (menampilkan simulasi lembar cetak A4).
   - Tombol `Cetak / Simpan PDF` (memanggil `window.print()`).
2. **Kartu Match Summary**:
   - Header kompetisi resmi: nama kompetisi, game number, venue, court, tanggal/waktu.
   - Papan skor akhir kedua tim dengan identitas warna, lencana pemenang (*Winner*), durasi total, dan rincian periode (Regulation / Overtime).
   - Rincian petugas pertandingan (Crew Chief dan Umpire).
3. **Tabel Team Statistics Comparison**:
   - Perbandingan head-to-head kedua tim: Points, Field Goals (M/A & %), 1-Point (M/A & %), 2-Points (M/A & %), Free Throws (M/A & %), Total Rebound, Offensive Rebound, Defensive Rebound, Assist, Steal, Turnover, dan Team Fouls.
4. **Tabel Player Box Score**:
   - Dua tabel terpisah untuk Tim A dan Tim B.
   - Kolom: `#`, `Pemain (Status C/Starter)`, `PTS`, `FGM/FGA`, `FG%`, `1PM/1PA`, `1P%`, `2PM/2PA`, `2P%`, `FTM/FTA`, `FT%`, `OREB`, `DREB`, `REB`, `AST`, `STL`, `TO`, `PF`.
   - Baris total tim di baris terbawah dengan latar belakang pembeda yang tegas.
5. **Shot Chart Report**:
   - Visualisasi titik Made/Missed pada half-court 3x3 yang rapi sebagai lampiran visual performa tembakan.

### 9.2 CSS Print Stylesheet & Spesifikasi Kertas A4 (`@media print`)
Untuk memastikan cetakan dan ekspor PDF browser tidak terpotong canggung dan terlihat seperti dokumen resmi:
- **Konfigurasi Ukuran Halaman**:
  ```css
  @page {
      size: A4 portrait;
      margin: 12mm 15mm;
  }
  ```
- **Elemen yang Disembunyikan Saat Cetak (`.print:hidden`)**:
  - Seluruh navigasi web, sidebar aplikasi, tombol browser, tombol `Print`, dan kontrol interaktif otomatis disembunyikan via utility class `print:hidden` dari Tailwind CSS.
- **Tipografi & Tinta Hemat**:
  - Warna latar belakang layar diubah menjadi putih murni (`bg-white`).
  - Teks diubah menjadi hitam pekat (`text-black`) dengan kontras tajam.
  - Garis tabel menggunakan border abu-abu gelap tipis (`border-gray-400`).
- **Pencegahan Pemotongan Tidak Wajar (Page-Break Rules)**:
  - Kartu Match Summary: `break-inside: avoid;`
  - Tabel Perbandingan Tim: `break-inside: avoid;`
  - Tabel Player Box Score masing-masing tim: `break-inside: avoid;` (mencegah baris nama pemain terpotong di tengah tabel).
  - Elemen Shot Chart: `break-inside: avoid;` (diletakkan secara utuh di halaman lampiran jika halaman 1 sudah terisi penuh oleh summary dan box score).
