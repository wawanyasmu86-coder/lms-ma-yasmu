# Portal Siswa Akidah Akhlak MA

## Uji lokal di Laragon

1. Cadangkan instalasi yang sedang dipakai: folder proyek, .env, database MySQL, dan storage/app/media. Ekspor melalui Cadangan atau mysqldump. Cadangan kode yang dikirim terpisah tidak berisi data MySQL laptop.
2. Ekstrak paket web ke folder terpisah. Siapkan database uji dan pulihkan salinan database lama. Gunakan APP_KEY dan identitas sekolah lama untuk memeriksa file aktivasi lama. Atur DB_DATABASE agar menunjuk ke salinan uji, bukan database yang sedang dipakai.
3. Di folder uji, jalankan `php artisan optimize:clear` dan `php artisan migrate --force`. Paket sudah memuat hasil build Web Guru.
4. Untuk uji dari laptop yang sama, gunakan `php artisan serve --host=127.0.0.1 --port=8002`. Buka http://127.0.0.1:8002 untuk guru dan http://127.0.0.1:8002/siswa untuk murid. Gunakan jendela privat untuk akun siswa saat sesi guru aktif.

## Uji alur satu kelas

1. Di Web Guru, pastikan akun siswa dan tahun ajaran aktif serta siswa memiliki NIS dan kata sandi. Terbitkan satu asesmen esai untuk kelas tujuan dengan materi yang sudah dipublikasikan.
2. Masuk dari Portal Siswa. Periksa bahwa soal muncul untuk kelas tujuan. Untuk formatif dan sumatif, tandai TP yang terkait sebagai selesai dipelajari.
3. Tulis jawaban, tunggu status draf tersimpan, lalu muat ulang. Periksa jawaban kembali. Putuskan internet ketika halaman terbuka, ubah jawaban, sambungkan kembali, dan tunggu status tersimpan di server.
4. Kumpulkan jawaban dan periksa status di Riwayat dan nilai. Muat ulang dan pastikan hasil hanya muncul sekali.
5. Di Web Guru, buka Jurnal, analitik dan remedial, pilih siswa, nilai esai, lalu klik Terbitkan nilai. Periksa nilai muncul pada akun siswa. Ulangi uji dengan akun siswa kelas lain untuk memastikan asesmen tidak tersedia baginya.

Portal menyimpan draf di server dan menahan perubahan sementara pada tab saat koneksi terputus. Siswa perlu internet untuk membuka halaman dan mengumpulkan jawaban. Gunakan browser terpisah atau jendela privat bila guru dan siswa menggunakan laptop yang sama.

## Hosting

- Gunakan domain HTTPS, PHP 8.2 atau lebih baru, MySQL, dan document root Laravel di public/. Pastikan storage dan bootstrap/cache dapat ditulis oleh proses web.
- Atur APP_URL ke domain HTTPS, APP_ENV=production, APP_DEBUG=false, SESSION_SECURE_COOKIE=true, dan SCHOOL_HOSTED_WEB=true di .env produksi. Simpan .env di luar document root. Mode hosted menonaktifkan pendaftaran guru publik, API sinkronisasi APK, dan unduhan QR lama. Akun guru dikelola oleh admin. Untuk pemasangan baru, jalankan `php artisan sekolah:admin`.
- Pindahkan database dan lampiran secara privat. Cadangkan dan uji pemulihan sebelum migrasi. Jika server melanjutkan instalasi sebelumnya, simpan APP_KEY lama dan data identitas sekolah.
- Jalankan `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, dan `php artisan optimize` dari akar proyek.
- Ulangi uji satu kelas melalui domain HTTPS sebelum memakai data siswa sebenarnya.
