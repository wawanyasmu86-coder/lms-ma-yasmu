# Akidah Akhlak MA 2.4.0 — Alur tanpa Wi-Fi sekolah

1. Guru membuka **Pasangkan HP** di Web Guru dan memilih **Unduh aktivasi offline** untuk siswa yang aktif. Kirim file aktivasi kepada siswa yang bersangkutan. File berisi identitas siswa dan bukti aktivasi untuk impor hasil. Simpan pribadi karena file dapat digunakan untuk membuka profil siswa di perangkat lain.
2. Pada layar awal APK, siswa memilih **Impor aktivasi offline**. HP tidak perlu menjangkau alamat IP sekolah. Fitur jaringan tetap tersedia melalui jalur masuk jaringan yang terpisah.
3. Guru menerbitkan diagnostik, formatif, sumatif, atau tes remedial. Pilih **Bagikan paket asesmen → Unduh JSON**. Paket dapat dipindahkan melalui Bluetooth atau USB, atau dikirim melalui aplikasi pesan saat ada internet. File remedial ditujukan untuk siswa yang dipilih guru.
4. Siswa membuka **Asesmen → Impor paket asesmen JSON**. Untuk formatif dan sumatif, tandai TP terkait selesai dipelajari agar asesmen terbuka. APK bisa menggunakan materi bawaan dan PDF/berkas lokal yang diimpor dari HP.
5. Setelah selesai, siswa membuka **Riwayat → Bagikan JSON ke guru** atau **Unduh JSON**. Guru membuka **Impor hasil**. Web Guru memeriksa identitas, cakupan, dan jawaban terhadap soal asli, lalu menghitung hasil dan memperbarui jurnal. Kirim hanya file hasil yang diperlukan. PDF ditujukan untuk dibaca, sementara JSON dipakai untuk impor.
6. Hasil objektif di HP bersifat sementara. Koreksi uraian dan nilai akhir tampil di Web Guru. Mode transfer file tidak membawa kembali nilai akhir, pesan, atau refleksi antardevais. Fitur jaringan versi sebelumnya masih tersedia bagi perangkat yang memilih masuk melalui jaringan.

Sumber distribusi file adalah guru atau admin madrasah. Paket asesmen offline berisi kunci soal untuk perhitungan sementara di HP. Salinan file aktivasi bukan kata sandi server dan tidak bisa dipakai masuk melalui API. Jaga konfigurasi `APP_KEY` lama saat memperbarui, karena bukti aktivasi yang dikeluarkan sebelumnya diperiksa dengan kunci tersebut.

Untuk pembaruan, cadangkan proyek dan database, salin rilis di folder Laravel yang sudah digunakan, pertahankan `.env` serta penyimpanan, lalu jalankan `php artisan optimize:clear` dan `php artisan migrate --force`. Jalankan Web Guru seperti biasa di laptop. Siswa dapat memasang APK sebagai pembaruan dari versi yang menggunakan tanda tangan yang sama.
