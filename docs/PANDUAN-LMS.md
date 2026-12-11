# Panduan LMS Akidah Akhlak MA 2.3.0

## Pemasangan baru dan pembaruan

Web Guru berjalan di laptop dengan PHP 8.2 atau lebih baru, Laravel 12 dan MySQL. APK Murid menggunakan Android, Capacitor, Vue, Pinia dan SQLite. Keduanya beroperasi di LAN sekolah setelah dependensi terpasang. Web Guru hanya dapat dibuka dari laptop host.

1. **Pemasangan baru:** ikuti bagian 1 pada [README](../README.md). Nyalakan MySQL, siapkan database, isi konfigurasi, dan jalankan `PASANG-LARAGON.bat`. Gunakan Terminal Laragon dan folder yang memuat `artisan`.
2. **Pembaruan:** buat cadangan MySQL dan salin `storage/app/media`. Hentikan server proyek ini. Ekstrak ZIP ke folder sementara, lalu salin isi folder `akidah_akhlak_ma` ke folder instalasi yang sudah memuat `artisan`, misalnya `C:\laragon\www\akidah_akhlak_ma\akidah_akhlak_ma`. Pertahankan `.env`, `APP_KEY` dan folder `storage`. Jalankan perintah berikut satu per satu:

   ```bat
   php artisan optimize:clear
   php artisan migrate --force
   MULAI-SEKOLAH.bat 8001
   ```

3. Buka [http://127.0.0.1:8001](http://127.0.0.1:8001) dari laptop. `0.0.0.0` hanya alamat bind server. Jika port 8001 terpakai, pilih port lain pada batch, `APP_URL`, dan alamat yang dimasukkan di HP. Jika login gagal, cek akun guru aktif di panel admin. Admin dapat mereset kata sandi akun guru dengan `php artisan sekolah:reset-password NAMA_PENGGUNA`.
4. Pasang APK di satu HP uji sebagai pembaruan aplikasi lama. Buat backup JSON di APK sebelum memperbarui. Cadangkan file buku, video dan media impor tersendiri.
5. Hubungkan laptop dan HP ke hotspot atau Wi-Fi yang mengizinkan koneksi antarperangkat. Izinkan TCP port Web dan UDP 45881 pada jaringan lokal sekolah. Cari IPv4 adaptor laptop dengan `ipconfig`. Gunakan alamat itu, misalnya `192.168.137.1:8001`, bila pencarian server di HP belum menemukan laptop. Coba membuka `http://IP-LAPTOP:8001/api/health` dari browser HP. Bila HP tidak bisa menjangkaunya, periksa isolasi antarperangkat, firewall, IPv4, dan port.
6. Masuk dengan NIS dan kata sandi dari admin, lalu sinkronkan sekali. Setelah sinkron, aktifkan mode pesawat dan coba buka materi, lanjutkan draf, selesaikan asesmen, tulis refleksi, dan isi profil non-kognitif. Sambungkan kembali ke Wi-Fi dan cocokkan data dengan jurnal guru.

## Alur guru

| Menu | Cara menggunakan |
|---|---|
| Bank KKO | Cari kata kerja dan pilih ranah serta level. Sumber istilah ialah Daftar KKO Revisi 2 yang diberikan madrasah, dengan penyesuaian ejaan dan beberapa KKO tambahan. |
| TP dan KKTP | Pilih materi kelas X, XI, atau XII. Buat TP dengan kode unik pada materi, deskripsi, topik, kata kerja, dan ambang skor atau persen. Fase dan semester mengikuti modul materi. Tinjau usulan IKTP, lalu tambah, ubah, atau arsipkan sesuai bukti yang ingin dinilai. |
| Diagnosa awal | Buat asesmen jenis Diagnosa awal, isi kelas, petakan setiap soal ke TP dan IKTP prasyarat, atur bobot dan kesulitan, lalu terbitkan. Tes dapat dikerjakan sebelum TP ditandai selesai. |
| Formatif | Pilih pertemuan dan TP. Setelah KBM, siswa menandai materi atau TP terkait selesai dan membuka asesmen. |
| Sumatif | Buat satu asesmen per TP. Siswa menandai TP sebagai dipelajari sebelum mengirim hasil. Asesmen multi-TP dari rilis sebelumnya tetap memakai aturan penerbitan asalnya. |
| Jurnal, analitik dan remedial | Pilih individu, kelas, atau angkatan. Nilai uraian, lihat riwayat dan indikator, beri komentar atas refleksi, atau catat rekomendasi dan tindak lanjut. Daftar remedial muncul dari sumatif belum tuntas. |
| Remedial | Dari jurnal, pilih Tugas remedial atau Materi remedial dan isi arahan atau isi materi yang akan dibaca siswa. Tes dibuat di menu Asesmen, jenis Tes remedial, dengan satu siswa, satu TP, dan indikator sasaran. KKTP mengikuti definisi sumatif yang memicu remedial. Ketuntasan terbaru diperbarui saat hasil remedial memenuhi KKTP. Riwayat sumatif dan remedial tetap tersedia. |
| Bimbingan | Kirim pesan individu atau kelas, motivasi, pengingat atau tugas tambahan. Siswa dapat membalas dan mengirim pertanyaan melalui menu pesan. |
| Impor hasil | Pilih JSON, XLSX, atau CSV. Gunakan hasil dari APK yang memuat UUID, identitas siswa, materi, TP, dan jawaban. Server menilai ulang jawaban berdasarkan versi soal asal. |

**Bank soal.** Template dapat diunduh dari menu Asesmen. Kolom umum ialah `type`, `tp` (kode) atau `objective_id`, `indicator_id`, `prompt`, `difficulty` (mudah, sedang, sulit), dan `weight`. Gunakan `options`, `key`, `left`, dan `right` sesuai tipe soal. Pilihan ganda memakai indeks mulai dari 0. Menjodohkan memakai indeks pasangan. Uraian menunggu nilai guru. Rincian format dan contoh ada pada [Panduan Kurikulum dan Asesmen](KURIKULUM-DAN-ASESMEN.md).

**Bagikan diagnosa tanpa sinkron.** Pada asesmen diagnostik yang terbit, pilih **Bagikan diagnosa**. Unduh JSON untuk dipindahkan lewat USB, Bluetooth, atau aplikasi pesan. Jika Web Guru mendukung dialog berbagi file, tombol **Bagikan file** membukanya. Jika dialog tidak tersedia, tombol tersebut mengunduh file. Untuk QR, isi IPv4 dan port laptop, buat QR, lalu minta murid memindai dari kamera HP saat berada di Wi-Fi lokal. Tautan unduh bertanda tangan berlaku 20 menit sejak paket disiapkan. Di APK, buka **Asesmen → Impor paket diagnosa JSON** dan pilih file yang telah disimpan. Impor paket dari guru yang dipercaya. Paket offline memuat kunci soal objektif agar hasil sementara dapat dihitung di HP. Server memeriksa ulang jawaban ketika menerima hasil.

## Diagnosis, ketuntasan dan diferensiasi

| Kelompok | Hasil diagnostik | Tindak lanjut |
|---|---|---|
| A | ≥ 90% | Proyek, pengayaan, atau tantangan lanjutan. |
| B | ≥ 75% dan < 90% | Pembelajaran reguler. |
| C | ≥ 60% dan < 75% | Latihan tambahan dan pendampingan. |
| D | < 60% | Penguatan prasyarat dan konsep dasar. |

Kelompok memakai diagnosis terbaru dalam cakupan grafik, setelah semua soal dinilai. Guru dapat membaca tabel IKTP prasyarat serta grafik radar dan batang pada detail setiap diagnosis. Nilai diagnostik tidak menentukan ketuntasan sumatif. Grafik formatif dan sumatif menampilkan rerata per TP dan semester. Rekap ketuntasan menggunakan hasil sumatif serta remedial yang terkait. Untuk indikator tanpa soal atau observasi, statusnya **Belum Dinilai**. Pada tiap siswa, profil non-kognitif disimpan sebagai riwayat dan mendukung strategi konten, proses, produk, dan pendampingan. Preferensi format belajar merupakan jawaban siswa saat itu. Profil non-kognitif tidak mengubah nilai maupun ketuntasan.

## Alur siswa dan cadangan

- **Materi** membuka modul dan buku yang sudah tersimpan. Tombol **Impor materi dari HP** menerima PDF, gambar JPG/PNG/WebP, video MP4 dan audio MP3. File tambahan dibuka secara lokal.
- **Asesmen** membuka diagnosa, formatif, sumatif, remedial, dan profil non-kognitif. Jawaban draf tersimpan otomatis. Gunakan **Riwayat** untuk melihat nilai sementara, status penilaian, serta mengunduh PDF atau membagikan PDF/JSON lewat aplikasi Android yang terpasang.
- **Refleksi** muncul pada materi dan disinkronkan ke jurnal. **Beranda** menampilkan progres, ringkasan asesmen, rekomendasi, tugas dan pesan terbaru. **Grafik** pada asesmen menampilkan perkembangan dan ketuntasan.
- **Pengaturan** menampilkan status sinkronisasi dan antrean. Aktivitas disimpan dulu di SQLite. Sinkronisasi mencoba ulang ketika Wi-Fi tersedia dan aplikasi aktif. Untuk baris yang ditolak permanen, data lokal tetap tersedia untuk diperiksa.
- **Cadangan HP** menggunakan ekspor/impor JSON pada akun dan sekolah yang sesuai. Lampiran buku/media perlu dicadangkan terpisah. **Cadangan server** menggunakan menu Cadangan akun admin dan salinan folder media. Pemulihan server mengakhiri sesi lama. Murid perlu masuk kembali sebelum pengiriman ulang antrean.

## Build APK dan operasi

1. Pasang JDK 21, Node.js 20.19+ atau 22.12+, Android SDK, dan Android Studio. Pada root proyek jalankan `npm ci`, `npm run build:guru`, lalu `npm run android:sync`.
2. Dari folder `android` jalankan `gradlew.bat assembleDebug` di Windows atau `./gradlew assembleDebug` di Linux. APK uji keluar di `android/app/build/outputs/apk/debug/app-debug.apk`.
3. Untuk produksi, gunakan satu kunci penandatanganan rilis yang dikelola madrasah. Pembaruan Android pada instalasi lama membutuhkan nama paket dan sertifikat penandatangan yang sama.
4. Lihat [ERD dan struktur database](ERD-DAN-DATABASE.md) serta [Data dan API](DATA-DAN-API.md) untuk pemeliharaan.
