# Akidah Akhlak MA Al-Musaa’adah

Laravel 12 dan MySQL untuk guru serta APK Android berbasis Capacitor, Vue, Pinia, Tailwind CSS, dan SQLite native untuk murid. Operasional sekolah menggunakan jaringan lokal. Paket distribusi menyertakan dependensi PHP dan hasil build Web Guru. Internet diperlukan jika membangun ulang dependensi atau APK untuk pertama kali.

Paket awal memuat 26 bab ringkas Fase E kelas X dan Fase F kelas XI–XII, enam modul, serta satu soal latihan per bab. Modul, materi, dan media tambahan dikelola dari Web Guru. Aplikasi Android dapat membaca materi inti segera setelah dipasang. Aktivitas atas nama siswa mulai disimpan setelah HP dipasangkan atau cadangan akun siswa dipulihkan.

## Pembaruan 2.4.0

Aktivasi siswa, distribusi paket asesmen, dan pengiriman hasil dapat dilakukan melalui file JSON. Lihat [Panduan tanpa Wi-Fi sekolah](docs/ALUR-TANPA-WIFI.md).

## Pembaruan 2.3.0

Bank KKO, diagnosa awal dan non-kognitif, analisis IKTP, pengelompokan A–D, remedial, serta paket diagnosa JSON/QR. Baca [Panduan LMS](docs/PANDUAN-LMS.md) untuk langkah pembaruan Laravel dan APK, dan [ERD serta struktur database](docs/ERD-DAN-DATABASE.md) untuk pemeliharaan.

## Riwayat 2.2.1

- Pertahankan `.env`, `APP_KEY`, dan `storage/app` saat menyalin versi ini ke proyek Laragon. Setelah menyalin, jalankan `php artisan optimize:clear`, mulai ulang server, dan muat ulang halaman masuk. Rilis 2.2.1 menggunakan struktur database 2.2.0. Untuk 2.3.0 jalankan migrasi tambahan dari panduan LMS.
- Web Guru menyediakan tombol **Daftar akun** dan ikon mata. Pendaftaran pertama dapat membuat admin jika database belum memiliki admin. Pendaftar berikutnya membuat akun guru yang perlu diaktifkan admin di **Guru → Edit → Aktif**. Jika admin yang sudah ada lupa kata sandinya, gunakan `php artisan sekolah:reset-password admin` dari Terminal Laragon. Ganti `admin` bila nama penggunanya berbeda.
- Admin dapat menambahkan kata sandi siswa di **Siswa → Tambah/Edit**. Dari **Siswa → Template dan impor data siswa**, unduh template XLSX, isi `nama`, `nis`, `nisn` (opsional), dan `kata_sandi`, lalu pilih kelas tujuan. Impor XLSX atau CSV menerima maksimal 50 baris sekaligus. Pertahankan format teks untuk NIS/NISN. Simpan berkas berisi kata sandi secara terbatas.
- Pada APK 2.2.1, siswa menggunakan **NIS dan kata sandi**. Hubungkan HP ke Wi-Fi sekolah untuk masuk pertama kali. Setelah masuk, materi dan data yang sudah tersimpan dapat digunakan offline. Jika versi lama sudah pernah memasangkan akun, sesi lokal tetap dapat digunakan. Menu **Pengaturan → Masuk ulang** tersedia bila perlu masuk kembali.

## Pembaruan 2.2.0

TP, IKTP, KKTP, asesmen formatif dan sumatif, pengerjaan offline, impor hasil, jurnal, dan grafik perkembangan. Penggunaan, format impor, dan migrasi untuk pengguna lama dijelaskan dalam [Panduan Kurikulum dan Asesmen](docs/KURIKULUM-DAN-ASESMEN.md).

## 1. Instalasi laptop guru

Kebutuhan laptop ialah PHP 8.2 atau lebih baru dengan PDO MySQL, Fileinfo dan ekstensi Laravel, Composer, serta MySQL 8 pada Laragon atau server MySQL yang dikonfigurasi untuk XAMPP. Paket memuat dependensi Composer dan hasil build Web Guru. Node.js diperlukan ketika mengubah atau membangun ulang antarmuka.

1. Sebelum mengganti aplikasi versi lama, ekspor **Cadangkan data** dari browser murid yang masih memakainya. Simpan pula salinan folder proyek lama beserta PDF. ZIP memuat satu folder bernama `akidah_akhlak_ma`. Jika mengekstraknya ke `C:\laragon\www\akidah_akhlak_ma`, file `artisan` akan berada di `C:\laragon\www\akidah_akhlak_ma\akidah_akhlak_ma`. Pastikan folder tujuan kosong atau siapkan folder lama sebagai salinan terpisah sebelum ekstraksi.
2. Nyalakan MySQL. Di HeidiSQL, phpMyAdmin, atau konsol MySQL, buat database baru:

   ```sql
   CREATE DATABASE akidah_akhlak_ma CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

3. Dari **Terminal Laragon**, jalankan perintah berikut satu per satu. Gunakan folder yang memuat `artisan`.

   ```bat
   cd /d "C:\laragon\www\akidah_akhlak_ma\akidah_akhlak_ma"
   copy .env.example .env
   notepad .env
   ```

   Sesuaikan `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` dengan MySQL laptop. Gunakan `APP_URL=http://127.0.0.1:8001`. Pada PowerShell, gunakan `Set-Location` sebagai pengganti `cd /d`. Pertahankan `APP_DEBUG=false` saat server dapat dijangkau murid.

4. Simpan `.env`, lalu jalankan:

   ```bat
   .\PASANG-LARAGON.bat
   php artisan sekolah:admin admin
   .\MULAI-SEKOLAH.bat
   ```

   Pemasang menggunakan dependensi PHP yang sudah disertakan, membuat kunci aplikasi, lalu menjalankan migrasi dan seed. Jika folder vendor belum tersedia, pemasang menjalankan Composer. Buat kata sandi admin minimal 12 karakter saat diminta. Jika port 8001 sudah dipakai, pilih port lain dengan `.\MULAI-SEKOLAH.bat 8002` dan perbarui `APP_URL`. Dua terminal akan berjalan untuk HTTP dan penemuan UDP. Buka [http://127.0.0.1:8001](http://127.0.0.1:8001) di laptop guru. Web guru dibatasi ke alamat loopback laptop. REST API murid tetap dapat dijangkau melalui LAN.

5. Dari Dasbor Admin buat tahun ajaran aktif, akun guru, kelas dengan guru pengampu, lalu siswa. Buka **Modul**, edit modul bawaan yang perlu dikelola guru, dan pilih guru penyusun. Materi bawaan tetap tersedia untuk tingkat kelas yang sesuai. Setiap kelas memiliki satu guru pengampu dan modul dapat memiliki satu guru penyusun. Untuk penggunaan melalui Apache/Nginx, arahkan document root ke `public` dan letakkan aplikasi pada root virtual host. Jalankan perintah penemuan dengan port virtual host yang dipakai oleh Android.

### Composer atau PHP bermasalah

Jika PowerShell gagal menemukan PHP, gunakan terminal yang dibuka dari Laragon. Bila unduhan Composer menampilkan `Permission denied`, periksa apakah akun Windows bisa menulis di folder proyek dan pastikan tidak ada proses Composer lain yang sedang memasang dependensi di folder yang sama. Installer sudah mengatur unduhan Composer satu per satu. File `composer.lock` menentukan versi dependensi.

### Menambahkan buku dan video

Salin tiga PDF asli dengan nama `Akidah Akhlak Kelas 10.pdf`, `Akidah Akhlak Kelas 11.pdf` dan `Akidah Akhlak Kelas 12.pdf` ke `storage/app/buku/`, lalu jalankan:

```bat
php artisan sekolah:buku
```

Buku tersedia pada Bab 1 masing-masing kelas. Perintah juga menerima lokasi folder, termasuk folder buku dari proyek lama. PDF asli tidak disalin ke paket sumber. Untuk menambah gambar, PDF, atau video, buka **Materi** di Web Guru dan gunakan unggahan. Batas per berkas 150 MiB. Sesuaikan `upload_max_filesize` dan `post_max_size` pada `php.ini` untuk unggahan besar dan mulai ulang PHP. Untuk video Android gunakan MP4 H.264/AAC. Media yang sudah lolos pemeriksaan SHA-256 disimpan pada ruang privat APK dan dapat dibuka saat offline. Guru perlu mengunggah video yang akan dipakai.

## 2. Wi-Fi lokal dan pemasangan akun murid

1. Aktifkan **Mobile hotspot** Windows atau hubungkan laptop dan HP ke Wi-Fi sekolah yang mengizinkan komunikasi antarperangkat. Di laptop jalankan MySQL dan `MULAI-SEKOLAH.bat`.
2. Untuk firewall Windows, izinkan TCP pada port HTTP yang dipilih dan UDP 45881 pada antarmuka jaringan sekolah. Batasi aturan ke jaringan sekolah atau subnet lokal. Di terminal terpisah, jalankan `ipconfig`, lalu catat IPv4 adaptor hotspot atau Wi-Fi. HP dapat memeriksa koneksi dengan membuka `http://IP-LAPTOP:8001/api/health`. Respons JSON menandakan API terjangkau.
3. Pasang APK uji pada HP Android. Pada Web Guru, buka **Pasangkan HP**, pilih siswa, lalu buat kode sekali pakai. Kode berlaku 20 menit. Pada APK, buka **Pengaturan → Cari server**. Jika broadcast UDP diblokir oleh router, masukkan IPv4 laptop dan port secara manual, lalu masukkan kode.
4. Biarkan APK terbuka sampai sinkronisasi dan unduhan media selesai. Coba aktifkan mode pesawat, tutup dan buka APK, lalu baca materi, buka media yang sudah tersimpan, dan kirim latihan/refleksi.
5. Sambungkan kembali ke Wi-Fi sekolah. Saat aplikasi aktif, aplikasi mencoba sinkronisasi ketika jaringan berubah, ketika aplikasi kembali aktif, dan setiap 30 detik. Tombol **Sinkronkan sekarang** tersedia. Android tetap bisa memakai hotspot yang tidak memiliki akses internet karena permintaan diikat ke jaringan Wi-Fi. Saat Android menawarkan opsi untuk tetap terhubung ke Wi-Fi tanpa internet, pilih tetap terhubung. Sinkronisasi saat APK ditutup tidak dijadwalkan.
6. Di Web Guru, cek dasbor, nilai tugas, dan pesan. Guru dapat mengirim bimbingan, motivasi, tugas tambahan, pengingat, atau pengumuman untuk siswa tertentu maupun kelas. Murid menerima pemberitahuan di dalam APK dan dapat mengantrekan balasan atau pertanyaan.

Penggunaan HTTP biasa berarti data dan token tidak dienkripsi selama melintasi Wi-Fi. Gunakan hotspot dengan sandi dan akses terbatas. Penemuan UDP mengumumkan identitas serta alamat server, dan APK mencocokkannya dengan identitas yang tersimpan. Identitas ini bukan autentikasi kriptografis. Jika sekolah memerlukan perlindungan transport, gunakan HTTPS lokal dengan sertifikat yang dipercaya Android, masukkan alamat secara manual dan gunakan sertifikat dengan SAN untuk IPv4 tersebut. APK tidak menurunkan alamat HTTPS tersimpan ke HTTP. Hindari membuka port ke internet.

### Impor materi di HP tanpa Wi-Fi sekolah

Di APK 2.1.0, buka **Materi → Impor materi dari HP**. Pilih file yang telah disimpan di Unduhan atau folder lokal lain, misalnya buku yang diterima melalui WhatsApp sebagai dokumen atau file yang disalin lewat Quick Share maupun USB. Format yang didukung ialah PDF, JPG, PNG, WebP, video MP4 (H.264/AAC), dan audio MP3, maksimal 150 MiB per file. Untuk PDF, gunakan file tanpa kata sandi.

File disalin ke penyimpanan privat APK dan tampil pada **Materi tersimpan di HP** untuk tingkat kelas yang sedang dipilih. Siswa yang belum memasangkan akun bisa memilih kelas terlebih dahulu. Materi impor dapat dibuka ulang dalam mode pesawat, termasuk setelah APK ditutup, dan tidak dikirim saat sinkronisasi. Simpan PDF dan media asli secara terpisah karena cadangan JSON hanya memuat data belajar. Jika mengganti APK uji lama yang memakai kunci berbeda, simpan JSON sebelum menghapus versi lama dan impor ulang materi lokal setelah pemasangan.

## 3. Build APK Android

Kebutuhan build ialah Node.js 22 LTS atau lebih baru, JDK 21, Android Studio/SDK dengan Platform Android 35 dan Build Tools 34/35, serta akses registri npm dan repositori Gradle pada build pertama. Target perangkat minimal Android 6 (API 23) dengan Android System WebView yang mendukung JavaScript modern. Periksa `android/variables.gradle` untuk SDK proyek. Pada komputer pengembangan:

```bat
npm ci
npm run android:sync
cd android
gradlew.bat assembleDebug
```

Hasil debug berada di `android\app\build\outputs\apk\debug\app-debug.apk`. Gunakan APK debug untuk uji coba. Untuk distribusi tetap, buat satu keystore milik madrasah melalui **Build → Generate Signed App Bundle / APK** di Android Studio, simpan aman, dan gunakan kunci yang sama untuk setiap rilis. Naikkan `versionCode` di `android/app/build.gradle` setiap rilis. Jika mengganti APK debug dengan APK yang ditandatangani kunci berbeda, buat cadangan JSON sebelum menghapus APK lama.

Perintah pengembangan:

```bat
npm run build:guru
npm test
php artisan route:list --except-vendor
```

## 4. Cadangan dan pemulihan

- **Server.** Buka **Cadangan** pada akun admin. Unduh JSON dan salin folder `storage/app/media` pada jadwal yang sama. Simpan keduanya di penyimpanan terbatas karena berisi data sekolah dan hash kata sandi. Pemulihan menggantikan data MySQL dalam satu transaksi. Hentikan aktivitas siswa selama pemulihan. Salin folder media dari cadangan terkait dan pasangkan ulang HP. Setelah menerima kode baru, APK mengulang pengiriman event yang sebelumnya diterima menggunakan UUID yang sama. Server mengabaikan duplikat yang sudah ada di cadangan. Aplikasi menerima cadangan server hingga 32 MiB melalui panel. Untuk database yang lebih besar gunakan pencadangan dan pemulihan administratif MySQL.
- **Android.** Gunakan **Pengaturan → Cadangan perangkat → Simpan JSON**. File mencakup isi tabel SQLite dan antrian. Token tidak disertakan. Salin file ke HP tujuan, pulihkan, lalu minta kode pasangan baru bila perlu. Media diunduh kembali. Berkas cadangan PWA versi lama (`yasmu-akidah-v1`) bisa diimpor setelah pemasangan akun. Untuk kelas siswa tersebut, latihan, refleksi dan tanda selesai masuk antrian pengiriman. Impor ulang file yang sama tidak menggandakan aktivitas. Lakukan ekspor versi lama sebelum menggantinya dan buka Web Guru di alamat loopback. Bila browser masih menampilkan halaman lama, muat ulang hingga service worker lama lepas atau unregister worker lama dari DevTools tanpa menghapus Local Storage sebelum ekspor.

## 5. Struktur proyek

| Lokasi | Isi |
|---|---|
| `app/Models` | Model Laravel dan relasi data sekolah |
| `app/Http/Controllers` | Autentikasi, dashboard, pengelolaan, cadangan, dan REST API |
| `app/Services` | Sinkronisasi, katalog murid, media, dan identitas server |
| `database/migrations` | Skema MySQL, foreign key dan indeks |
| `database/data/materi.json` | 26 bab dasar dengan latihan |
| `frontend/guru` | Web Admin dan Guru, Vue/Pinia |
| `frontend/murid` | Dashboard, materi, tugas, bimbingan, SQLite dan queue |
| `frontend/android-template` | Bridge SQLite native, penemuan LAN, unduhan, PDF dan penyimpanan JSON |
| `android` | Proyek Gradle Android dari Capacitor |
| `docs/DATA-DAN-API.md` | Skema, kontrak REST, dan aturan sinkronisasi |

## 6. Uji penerimaan di madrasah

Gunakan dua akun murid pada kelas berbeda dan satu akun guru. Pasang APK pada satu atau dua HP fisik, cek bahwa data kelas lain tidak tampil, jalankan offline, hidupkan Wi-Fi lagi, nilai tugas di laptop, dan verifikasi balasan serta nilai muncul di HP. Ulangi setelah menutup APK di tengah sinkronisasi. Periksa media dengan mode pesawat. Uji cadangan dan pemulihan pada database percobaan sebelum data produksi. Catat model HP, versi Android, alamat laptop, dan hasil tiap langkah.
