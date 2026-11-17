# UI/UX Guidelines — WEB 3x3

## 1. Prinsip desain
- Prioritaskan kecepatan dan ketepatan input saat pertandingan berlangsung.
- Empat action utama harus paling mudah ditemukan.
- Hindari modal bertingkat yang terlalu panjang.
- Gunakan warna tim secara konsisten.
- Pastikan kontras teks dan tombol memadai.
- Optimalkan Live Game untuk laptop/tablet landscape.
- Jangan menampilkan Shot Clock.

## 2. Navigasi utama
- Dashboard
- Games
- Tournaments
- Teams
- Players
- Officials (jika modul master digunakan)
- Match History

## 3. Create Game
Pisahkan setup menjadi langkah yang mudah:
1. Game information.
2. Team A dan Team B.
3. Roster/player selection.
4. Officials.
5. Period configuration.
6. Review.

Untuk masing-masing tim tampilkan pilihan `Saved Team` atau `Temporary Team`.

## 4. Live Game Layout

Area yang direkomendasikan:
- Header: nama kompetisi, game number, status.
- Scoreboard: kedua tim, skor, warna, foul/timeout.
- Game Clock: periode, waktu, start/pause.
- Possession: indikator offense dan tombol kiri/kanan.
- Player selector: roster kedua tim.
- Action panel: MADE, MISSED, FOUL, TURNOVER.
- Court: half-court 3x3 untuk memilih lokasi shot.
- Action Log: daftar Play terbaru.

## 5. Four Main Action Buttons

Tampilkan empat tombol utama:
- MADE
- MISSED
- FOUL
- TURNOVER

Jangan menampilkan Assist, Rebound, dan Steal sebagai tombol utama.

### Guided panel
Setelah action dipilih, tampilkan form kontekstual:
- MADE: shot type, point value, location, optional assist.
- MISSED: shot type, point value, location, optional rebound.
- FOUL: foul type, offender, optional foul drawn, consequence/free throw.
- TURNOVER: turnover type, offender, optional steal.

## 6. Player Selection
- Pemain dikelompokkan berdasarkan Team.
- Nomor jersey lebih menonjol daripada nama.
- Bedakan pemain aktif dan pemain cadangan.
- Validasi bahwa pemain terkait berasal dari roster game.
- Untuk foul yang tidak diketahui pelakunya, dukung pilihan team-level jika aturan kompetisi mengizinkan.

## 7. Possession UI
- Dua tombol kiri/kanan mewakili Team A dan Team B.
- Indikator yang aktif harus jelas sebagai OFFENSE/POSSESSION.
- Perubahan otomatis langsung memperbarui indikator.
- Perubahan manual sebaiknya mencatat sumber dan alasan.
- Jangan membuat operator menebak tim offense setelah situasi yang belum pasti; tampilkan prompt konfirmasi.

## 8. Shot Chart
- Gunakan half-court yang proporsional dan mudah diklik.
- Tampilkan titik shot Made/Missed dengan pembeda visual yang jelas.
- Titik dapat dipilih/diubah sebelum menyimpan Play.
- Simpan koordinat relatif 0–100.
- Jangan mengubah koordinat berdasarkan ukuran pixel layar.
- Beri opsi `Location unknown` jika titik tidak diketahui.

## 9. Action Log
- Satu Play tampil sebagai satu kartu/grup.
- Tampilkan period, clock, dan score context.
- Action utama terlihat, related action ditampilkan menjorok/terhubung.
- Contoh:
  - MISSED — #8 Blue, Jump Shot, 2PT
    - Defensive Rebound — #5 Red
- Sediakan edit/void dengan alasan.
- Jangan menghapus event secara permanen tanpa audit.

## 10. Responsive
- Desktop/tablet landscape menjadi target utama Live Game.
- Pada layar sempit, scoreboard dan empat action tetap mudah diakses.
- Jangan mengorbankan ukuran tombol demi memuat semua informasi.
- Gunakan scroll pada panel log/roster jika diperlukan.

## 11. Accessibility
- Jangan hanya mengandalkan warna untuk membedakan tim/action.
- Gunakan label teks dan ikon.
- Pastikan focus state terlihat.
- Tombol utama memiliki area klik yang cukup besar.
