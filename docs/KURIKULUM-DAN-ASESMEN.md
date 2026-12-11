# Kurikulum dan asesmen Akidah Akhlak MA

## Pembaruan server

Cadangkan database dari panel admin dan salin folder media sebelum migrasi. Pertahankan `.env`, `APP_KEY`, database, dan folder `storage/app` saat memindahkan kode ke laptop sekolah. Gunakan paket sumber 2.2.0 dan jalankan dari folder yang berisi `artisan`:

```bat
php artisan migrate --seed --force
php artisan optimize:clear
```

Paket menyertakan dependensi PHP dan hasil build Web Guru. Seed menambah satu rancangan TP untuk tiap 26 materi awal apabila kode TP tersebut belum ada. Materi baru dapat memiliki beberapa TP. Guru perlu meninjau KKO, usulan IKTP, dan KKTP bersama tim kurikulum. Fase, tingkat, dan semester diambil dari modul induk. Fase E untuk kelas X dan Fase F untuk XI–XII. Guru mengelola TP pada materi modul yang ditugaskan kepadanya. Admin dapat menetapkan guru penyusun dari menu Modul.

## Penyusunan TP, IKTP dan KKTP

1. Buka **TP dan KKTP**, pilih materi, lalu tambahkan kode, nama, deskripsi, topik dan KKO.
2. Setiap TP memerlukan satu KKTP. Pilih persentase atau skor mentah yang mengikuti bobot soal. Tentukan ambang dan tiga label predikat. Angka awal 75% adalah konfigurasi aplikasi dan dapat disesuaikan dengan bukti belajar serta kriteria madrasah.
3. Sistem membuat usulan IKTP dari bank KKO. Edit atau hapus indikator sesuai materi. Untuk memperluas bank, ubah `app/Services/CurriculumBank.php`.
4. Saat menyiapkan soal, pilih TP dan, bila relevan, IKTP yang menjadi bukti. IKTP tanpa bukti tetap **Belum Dinilai** sampai guru menambah observasi di Jurnal.

## Asesmen formatif dan sumatif

Guru dapat membuat formatif dengan nomor pertemuan dan menerbitkannya saat pertemuan selesai. Pada HP, formatif yang terbit terbuka setelah materi atau TP terkait ditandai selesai dipelajari. Gunakan hasil formatif untuk umpan balik dan tindak lanjut. Mulai rilis 2.3.0, setiap asesmen sumatif baru mencakup satu TP. Murid membuka sumatif setelah TP pada versi tersebut ditandai selesai dipelajari. Untuk sumatif multi-TP dari rilis sebelumnya, seluruh TP pada versi itu tetap disyaratkan. Menandai TP selesai dipelajari membuka akses asesmen. Status ketuntasan ditentukan dari bukti penilaian.

Pada setiap asesmen, isi jumlah soal, bobot tiap soal, kelas, dan KKTP khusus bila diperlukan. KKTP khusus diterapkan pada tiap TP yang dinilai. Tanpa pengaturan khusus, sistem memakai KKTP setiap TP. Skor persentase dihitung dari poin yang diperoleh terhadap total bobot. Menjodohkan memberi nilai parsial per pasangan. Isian singkat mencocokkan daftar jawaban yang diterima dengan mengabaikan kapitalisasi dan perbedaan spasi. Uraian dinilai guru dari Jurnal. Hasil yang masih memiliki uraian tanpa nilai ditandai **Belum Dinilai**. Laporan menunjukkan nilai sementara dari soal yang telah dinilai.

TP **Tuntas** jika melampaui atau mencapai KKTP yang berlaku, **Belum Tuntas** jika hasil final masih di bawah KKTP, dan **Belum Dinilai** jika bukti belum lengkap. Sumatif keseluruhan **Tuntas** ketika semua TP pada asesmen tuntas. Jurnal mempertahankan hasil sumatif terakhir yang sudah dinilai untuk tiap TP dan tetap menampilkan percobaan baru yang menunggu penilaian pada riwayat. Guru dapat menyimpan observasi IKTP dengan status tersendiri. Observasi IKTP tidak mengubah skor sumatif. Asesmen terbit mengunci soal, bobot dan KKTP agar riwayat hasil tetap dapat ditafsirkan. Arsipkan dan buat versi baru bila perlu memperbarui asesmen.

### Impor soal

Pilih **Asesmen → Buat asesmen → Impor soal**. Unduh contoh CSV dari form. Gunakan XLSX, CSV atau JSON. Untuk XLSX dan CSV, baris pertama adalah nama kolom. Isian `options`, `key`, `left` dan `right` dapat ditulis sebagai JSON. Opsi dan pasangan menggunakan indeks mulai dari 0.

| Tipe | Kolom yang diperlukan selain prompt, tp dan weight |
|---|---|
| multiple | options berupa daftar teks, key berupa indeks |
| boolean | key berupa true atau false |
| short | key berupa daftar jawaban yang diterima |
| match | left dan right berupa daftar teks, key berupa daftar indeks kanan sesuai urutan kiri |
| essay | Kunci kosong, penilaian dilakukan guru |

Kolom `tp` berisi kode TP untuk materi yang dipilih. Untuk JSON, `objective_id` juga diterima. `indicator_id` opsional. File JSON dapat berupa daftar soal atau objek `{"questions":[...]}`. Periksa draf sebelum menerbitkan.

## APK murid

Sinkronkan setelah guru menerbitkan asesmen. Dari materi, pilih **TP dan asesmen materi ini**. Dari menu **Asesmen**, murid dapat melihat seluruh asesmen dan grafik. Jawaban draf disimpan ke SQLite setiap kali berubah. Setelah menutup APK, buka kembali asesmen dan tekan **Lanjutkan pengerjaan**. Saat selesai, hasil lokal langsung tersedia dan masuk antrian sinkronisasi. Server menilai ulang dari jawaban dan definisi asesmen yang dibekukan, lalu APK mengambil kembali hasil dan penilaian uraian.

Di riwayat, unduh **PDF** untuk laporan yang dibaca manusia. Gunakan **Bagikan PDF** atau **Bagikan JSON ke guru** untuk membuka menu berbagi Android, termasuk WhatsApp, Telegram, atau email jika aplikasi tersedia. Pengiriman melalui layanan tersebut mengikuti koneksi layanan masing-masing. Berkas juga bisa disimpan dan dibagikan melalui Quick Share atau USB. PDF hanya untuk dibaca. JSON memuat jawaban dan identitas yang diperlukan agar guru dapat mengimpor hasil tanpa menunggu sinkronisasi HP.

Koreksi objektif offline menyertakan kunci di perangkat. Gunakan pengawasan atau mekanisme lain untuk sumatif yang mensyaratkan kerahasiaan kunci. Hasil dari HP dan dokumen PDF belum membuktikan identitas pengerja. Panel memvalidasi data dan menghitung ulang dari jawaban, lalu guru tetap memeriksa konteks pelaksanaannya.

## Impor hasil dan jurnal

1. Pilih **Impor hasil** pada panel guru, lalu unggah JSON dari murid. Untuk XLSX/CSV, gunakan kolom `id, school, assessment_id, nis, nisn, name, material_id, objective_codes, answers, completed_objectives, finished_at`. Simpan NIS dan NISN sebagai teks. Kolom `objective_codes`, `answers`, dan `completed_objectives` berisi JSON. Struktur nilainya dapat diambil dari ekspor JSON murid. `finished_at` opsional.
2. Server memeriksa identitas sekolah, NIS dan/atau NISN, nama, akses kelas, materi, versi asesmen, dan kode TP. Jika satu baris tidak valid, seluruh impor dibatalkan. Pengiriman ulang ID yang sama dengan jawaban yang sama tidak menambah entri. Skor dari file diabaikan dan dihitung ulang.
3. Pilih **Jurnal dan grafik**, pilih siswa untuk riwayat formatif, sumatif, refleksi, observasi IKTP, komentar, rekomendasi dan tindak lanjut. Isi nilai uraian di rincian asesmen. Perubahan nilai menyimpan rekam revisi. Refleksi baru tersimpan sebagai riwayat, dan refleksi versi lama tetap terlihat sebagai nilai terakhir per materi.
4. Grafik Chart.js menampilkan rata-rata formatif/sumatif per TP, perkembangan per semester, dan sebaran ketuntasan berdasarkan hasil sumatif. Guru dapat memfilter individu, kelas dan angkatan dalam lingkup aksesnya. Pengelompokan angkatan memakai perkiraan tahun masuk kelas X dari tingkat dan tahun ajaran saat hasil dicatat.

## Rujukan

- [KMA Nomor 1503 Tahun 2025](https://sulteng.kemenag.go.id/files/show/20251020162801surat-penyampaian-kma-kurikulum-2025%2Blampiran_compressed-tzR.pdf)
- [Panduan Pembelajaran dan Asesmen edisi 2025](https://repositori.kemendikdasmen.go.id/33290/)
