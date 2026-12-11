# Data dan protokol sinkronisasi

## MySQL

Migrasi `database/migrations/2026_01_01_000000_create_learning_schema.php` mendefinisikan tipe, relasi, indeks, dan aturan keunikan.

| Tabel | Fungsi dan identitas |
|---|---|
| school_years, classrooms, users, students | Tahun ajaran, satu pengampu per kelas, akun dan profil siswa; ID numerik dan NIS unik |
| modules, materials, media | Modul per tingkat dan semester, materi per bab, media dengan SHA-256; UUID |
| assignments, questions | Tugas umum per tingkat atau khusus kelas, latihan dengan pilihan dan kunci; UUID |
| answers, submissions | Percobaan latihan dan pengumpulan tugas; UUID event murid |
| scores | Nilai latihan/tugas; satu nilai per jawaban atau kiriman tugas |
| reflections, learning_progress | Refleksi terbaru dan progres tertinggi untuk setiap pasangan murid/materi |
| messages | Pesan kelas atau individu, pengirim, dan UUID pesan yang dibalas |
| pairings, student_devices | Hash kode sekali pakai dan hash token perangkat; satu perangkat aktif per akun |
| sync_receipts | UUID event, pemilik, jenis, hash payload, waktu diterima |
| school_settings | ID instalasi dan penanda generasi setelah pemulihan database |

Materi, modul, soal, tugas, dan media diarsipkan dengan soft delete. Saat guru merevisi soal, soal baru mendapat UUID baru. Jawaban offline untuk versi yang masih tersimpan di HP dinilai menggunakan soal historisnya. Guru mengelola modul miliknya dan kelas yang diampu. Admin mengelola semua. Nilai latihan dihitung setelah sinkronisasi, sedangkan nilai tugas diberikan guru.

## SQLite Android

Database privat `akidah_ma.db` dibuat oleh bridge Capacitor native dan disusun di `frontend/murid/database.js`. Tabel `students`, `modules`, `materials`, `media`, `assignments`, `questions`, `answers`, `submissions`, `scores`, `reflections`, `learning_progress`, `teacher_messages`, dan `notifications` menyimpan proyeksi setiap entitas sebagai pasangan ID dan JSON. `settings` menyimpan identitas perangkat dan waktu sinkronisasi. `sync_queue` menyimpan urutan, UUID, tipe event, payload, status, percobaan, waktu retry, error, waktu dibuat, dan penanda rekonsiliasi.

Saat belajar offline, event yang tersimpan dalam SQLite langsung digabungkan ke tampilan materi, refleksi, pesan, progres, dan tugas. Catatan server dan event lokal disimpan terpisah. Snapshot yang masuk menggantikan proyeksi server dalam satu transaksi, termasuk notifikasi baru dan penanda rekonsiliasi event. Berkas media disimpan di folder privat terpisah dengan nama hash isi.

## REST JSON

Seluruh endpoint kecuali health dan pair membutuhkan header `Authorization: Bearer TOKEN`. Kirim `Accept: application/json`. Media memakai transfer biner agar gambar, buku dan video tidak perlu dikodekan ke JSON.

| Metode dan endpoint | Respons |
|---|---|
| GET `/api/health` | Versi protokol, UUID sekolah, generasi, nama sekolah |
| POST `/api/pair` | Tukar kode dengan token dan profil siswa; `student_id` opsional untuk membatasi pemulihan ke akun lama |
| POST `/api/sync/upload` | Terima satu event dan balas `id`, `accepted`, `duplicate` |
| GET `/api/sync/download` | Snapshot murid; mencakup revisi, penghapusan melalui penggantian katalog, nilai, dan pesan |
| GET `/api/materials` | Materi terbit sesuai tingkat |
| GET `/api/assignments` | Tugas terbit untuk tingkat atau kelas siswa |
| GET `/api/messages` | Pesan kelas dan individu siswa |
| GET `/api/progress` | Progres pemilik token |
| GET `/api/media/{id}` | Berkas media yang dapat diakses murid |

Payload upload berbentuk `{ "id": "<uuid>", "kind": "progress", "payload": { "material_id": "<uuid>", "percent": 100 } }`.

| Jenis | Payload |
|---|---|
| answer | question_id, choice mulai dari 0 |
| submission | assignment_id, body |
| reflection | material_id, body |
| progress | material_id, percent 0–100 |
| message | title, body, reply_to opsional |

## Aturan antrian

- Pencatatan dimulai dari `PENDING`. Setiap pengiriman mengubah status ke `SYNCING`, satu UUID per permintaan.
- Server mencatat event dan kuitansi pada transaksi yang sama. Jika respons putus setelah commit, event dengan UUID dan payload yang sama bisa dikirim ulang tanpa menambah hasil kedua. UUID yang sama dengan payload berbeda ditolak.
- `SUCCESS` tetap menampilkan proyeksi lokal sampai snapshot berikutnya direkonsiliasi. Jika aplikasi berhenti saat `SYNCING`, pembukaan berikutnya memindahkan event ke `WAITING` untuk dikirim ulang.
- Gangguan sementara memakai `WAITING` dan backoff hingga lima menit. Kesalahan validasi menjadi `FAILED` dengan rincian di pengaturan. Event tetap ada untuk cadangan dan pemeriksaan guru. Token yang kedaluwarsa atau dicabut membutuhkan kode pasangan baru.
- Nilai, revisi, pesan, dan pengumuman memakai snapshot penuh sesuai akun. Pendekatan ini menghindari penggunaan jam HP sebagai cursor dan sesuai untuk penggunaan lokal per sekolah. Grafik aktivitas guru memakai tanggal event diterima server.
- Penemuan LAN menggunakan broadcast UDP `AKIDAH-DISCOVER-1` ke port 45881. Server mengirim balasan unicast `AKIDAH-1 UUID PORT`. Alamat IPv4 dapat dimasukkan manual bila Wi-Fi menyaring broadcast.

## Tambahan LMS 2.3.0

Semua rute di bawah berawalan `/api/` dan menggunakan token siswa yang sama seperti sinkronisasi.

| Metode | Rute | Respons |
|---|---|---|
| GET | `/api/diagnostic` | Definisi diagnosa terbit sesuai kelas dan arsip dari hasil siswa sendiri |
| GET | `/api/formative` | Definisi formatif terbit sesuai kelas dan arsip yang relevan |
| GET | `/api/summative` | Definisi sumatif terbit sesuai kelas dan arsip yang relevan |
| GET | `/api/remedial` | Definisi tes remedial yang ditujukan kepada siswa |
| GET | `/api/journal` | Entri jurnal siswa, termasuk catatan materi/tugas remedial |
| GET | `/api/sync/download` | Snapshot termasuk kelas, profil non-kognitif, asesmen, hasil dan jurnal |
| POST | `/api/sync/upload` | Event idempoten, termasuk asesmen dan profil non-kognitif |

Jenis event `noncognitive` memakai payload enam string: `interest`, `motivation`, `preference`, `independence`, `confidence` dan `support`. Daftar nilai yang sah ada di `App\Models\NoncognitiveProfile::OPTIONS`. Jenis asesmen baru tetap memakai event `assessment`, dengan `assessment_id`, kamus `answers` berdasar UUID soal, dan `finished_at` opsional. Server menilai dari definisi asli, mengabaikan skor yang dikirim dari luar, dan menjaga pengiriman ulang UUID yang sama.

`GET /guru/curriculum/diagnostic-package/{id}` memerlukan sesi guru berwenang di laptop. Respons berisi paket JSON dan tautan lokal dengan tanda tangan dan masa berlaku 20 menit. Format file ialah `akidah-diagnostik-v1` dengan identitas sekolah dan definisi asesmen. `GET /paket-diagnosa/{id}` mengunduh file dengan tanda tangan valid. File berisi soal dan kunci lokal, tanpa data identitas siswa.
