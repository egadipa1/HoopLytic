# Business Rules — WEB 3x3

## 1. Ownership
1. Setiap user hanya dapat mengakses data yang dimilikinya.
2. `created_by`/`user_id` harus divalidasi backend pada semua operasi.
3. Data child harus dapat ditelusuri ke pemilik parent yang sah.
4. Jangan mengandalkan filter frontend untuk keamanan.

## 2. Regular Game dan Tournament Game
### Regular Game
- Tournament bersifat null.
- Setiap sisi tim dapat bersumber dari master Team atau data sementara.
- Pemain dapat dipilih dari roster master atau dimasukkan sebagai snapshot sementara.
- Data sementara tidak otomatis membuat record Team/Player master.

### Tournament Game
- Game harus terhubung ke Tournament.
- Kedua tim harus terdaftar sebagai peserta Tournament.
- Roster game diambil dari roster master tim.
- Roster game boleh merupakan subset dari roster master.
- Pemain game disimpan sebagai snapshot.

## 3. Team dan Player
- Team dimiliki satu user.
- Player master terhubung ke satu Team saja.
- Pemain yang bermain untuk tim lain dibuat sebagai Player baru di tim tersebut.
- Team dan Player master dapat diedit.
- Penghapusan master data tidak boleh merusak referensi atau snapshot game lama. Gunakan soft delete/archive atau aturan referensi yang aman.
- Nomor jersey unik dalam satu roster master dan dalam satu roster game.

## 4. Snapshot
Saat game disiapkan, simpan snapshot:
- Nama dan short name tim.
- Warna tim.
- Nama pemain.
- Nomor jersey.
- Captain/starter jika relevan.
- Data official yang tampil pada laporan.

Snapshot menjadi sumber tampilan riwayat. Perubahan master tidak boleh mengubah pertandingan lama.

## 5. Scoring 3x3
- Made shot di dalam garis 2-point menghasilkan 1 poin.
- Made shot di luar garis 2-point menghasilkan 2 poin.
- Free throw yang berhasil menghasilkan 1 poin.
- Missed shot menghasilkan 0 poin.
- Nilai poin harus disimpan pada event dan divalidasi terhadap jenis shot/lokasi jika aturan kompetisi mengharuskan.
- Jangan menghitung poin dari nama subjenis saja; gunakan nilai poin yang tervalidasi.

Catatan: konfigurasi kompetisi dapat memerlukan variasi. MVP mengikuti scoring 3x3 standar kecuali diubah secara eksplisit.

## 6. Empat Action Utama

### 6.1 MADE
Subpilihan jenis tembakan:
- Jump Shot
- Layup
- Dunk
- Hook Shot
- Other Shot
- Free Throw Made

Data:
- Tim dan pemain penembak.
- Jenis tembakan.
- Nilai poin (1/2; free throw 1).
- Lokasi X/Y untuk field goal.
- Assist opsional.

Efek:
- Skor tim bertambah sesuai nilai poin.
- Setelah made field goal, possession beralih ke lawan sesuai alur 3x3.
- Made free throw tidak boleh otomatis diperlakukan sama dengan made field goal; kelanjutan possession mengikuti situasi free throw/aturan pertandingan.

### 6.2 MISSED
Subpilihan:
- Jump Shot
- Layup
- Dunk
- Hook Shot
- Other Shot
- Free Throw Missed

Data:
- Tim dan pemain penembak.
- Jenis shot.
- Nilai percobaan (1/2; free throw 1).
- Lokasi X/Y untuk field goal.
- Rebound opsional.

Guided follow-up:
- Tawarkan Rebound.
- Pilih pemain rebound.
- Sistem menentukan Offensive Rebound jika rebounder berasal dari tim yang melakukan miss.
- Sistem menentukan Defensive Rebound jika rebounder berasal dari tim lawan.

Efek possession:
- Offensive Rebound: tetap pada tim rebound.
- Defensive Rebound: berpindah ke tim rebound.
- Jika rebound tidak dicatat, possession belum dapat dipastikan otomatis; operator dapat memilih possession secara manual atau menambahkan rebound kemudian.

### 6.3 FOUL
Subpilihan:
- Personal Foul
- Offensive Foul
- Technical Foul
- Unsportsmanlike Foul
- Other Foul

Data:
- Tim dan pemain yang melakukan foul (pemain boleh tidak diketahui jika aturan pencatatan mengizinkan).
- Pemain yang terkena/foul drawn, jika diketahui.
- Jenis foul.
- Konsekuensi: no free throw, free throw, possession change, atau perlu konfirmasi.
- Free throw terkait dicatat sebagai detail/event lanjutan jika terjadi.

Efek possession:
- Offensive Foul: turnover dan possession berpindah ke lawan.
- Defensive/Personal Foul: tidak otomatis berpindah hanya karena foul terjadi.
- Technical/Unsportsmanlike/Other: konsekuensi mengikuti aturan kompetisi dan situasi; gunakan konfigurasi atau konfirmasi operator.
- Jangan mengasumsikan setiap foul mengubah possession.

### 6.4 TURNOVER
Subpilihan:
- Bad Pass
- Traveling
- Double Dribble
- Out of Bounds
- Offensive Foul (jika dicatat dari alur turnover, tetap cegah duplikasi foul)
- Shot Clock Violation (hanya label kejadian manual dari perangkat luar, bukan timer aplikasi)
- Other Turnover

Data:
- Tim dan pemain yang melakukan turnover.
- Steal opsional dan pemain lawan yang melakukan steal.

Efek:
- Possession berpindah ke tim lawan.
- Jika turnover disebabkan Offensive Foul, jangan menghitung foul/turnover dua kali. Gunakan satu kejadian utama dengan statistik yang sesuai atau hubungan event yang eksplisit.

## 7. Related Actions dan Play
- `Play` adalah satu rangkaian kejadian yang tampil sebagai satu kelompok log.
- Satu Play dapat berisi beberapa event utama dan related event.
- Contoh: MISSED → REBOUND.
- Contoh: MADE → ASSIST.
- Contoh: TURNOVER → STEAL.
- Related action bukan tombol utama.
- Assist/Rebound/Steal/Foul Drawn/Free Throw disimpan terstruktur agar statistik bisa dihitung.
- Setiap event memiliki urutan dalam Play.
- Satu Play dapat memiliki lebih dari satu event utama, misalnya rebound diikuti putback made.

## 8. Possession
- Possession adalah tim yang sedang offense.
- UI menyediakan tombol kiri dan kanan untuk memilih tim offense.
- Sistem memperbarui possession otomatis ketika hasil action deterministik.
- Operator dapat mengubah possession secara manual.
- Setiap perubahan menyimpan sumber/alasan: automatic event, manual correction, game start, atau period transition.
- Turnover: possession pindah ke lawan.
- Defensive rebound: possession pindah ke tim rebound.
- Offensive rebound: possession tetap pada tim rebound.
- Made field goal: possession pindah ke lawan sesuai aturan 3x3.
- Offensive foul: possession pindah ke lawan.
- Foul lain tidak otomatis mengubah possession kecuali konsekuensinya jelas.
- Missed tanpa rebound: jangan menebak; tunggu rebound atau koreksi manual.
- Free throw: ikuti konteks foul dan aturan kompetisi; gunakan konfirmasi jika hasil possession belum deterministik.

## 9. Game Clock
- Hanya Game Clock yang tersedia.
- Clock menyimpan durasi periode, waktu tersisa, status running/paused, dan periode aktif.
- Shot Clock tidak dibuat.
- Timer frontend hanya untuk tampilan; state otoritatif disimpan backend.
- Gunakan timestamp/state transition agar waktu dapat dipulihkan setelah reload.

## 10. Shot Chart
- Half-court 3x3.
- Koordinat relatif 0–100.
- X/Y harus dinormalisasi terhadap orientasi lapangan yang konsisten.
- Lokasi wajib untuk shot jika ingin masuk statistik zona; jika tidak diketahui, izinkan null dan jangan masukkan ke statistik zona.
- Lokasi action non-shot opsional.
- Definisi zona harus konsisten dengan garis 1/2 poin.

## 11. Statistics
- Hitung dari event yang tidak di-void.
- Points = jumlah nilai poin dari Made yang valid.
- FGM/FGA hanya mencakup field goal, bukan free throw.
- FTM/FTA dihitung terpisah.
- Rebound total = offensive + defensive rebound.
- Assist, steal, block, turnover, foul dihitung dari related event atau event terkait yang valid.
- Koreksi/void event harus memperbarui hasil statistik.
- Jangan menyimpan statistik turunan sebagai sumber kebenaran utama pada MVP.

## 12. Correction and Audit
- Operator dapat mengedit atau membatalkan event yang salah.
- Pembatalan menggunakan `voided_at` atau status setara, bukan hard delete biasa.
- Simpan alasan koreksi, user, dan waktu perubahan.
- Koreksi event utama harus memvalidasi ulang related event dan possession.
- Setelah koreksi, skor, log, possession, dan statistik harus konsisten.
