# Fase A: Mapel dan Kursus

Fase ini menambah fondasi multi-mapel tanpa mengubah alur harian guru dan siswa.

## Yang berubah

- Tabel baru `subjects` (mata pelajaran) dan `courses` (kursus = satu mapel di satu kelas, satu guru pengampu).
- Kolom baru nullable: `modules.subject_id`, `assignments.course_id`, `curriculum_assessments.course_id`,
  `learning_schedules.subject_id` dan `learning_schedules.course_id`.
- Migrasi membuat mapel **Akidah Akhlak** (kode `AKA`), satu kursus Akidah Akhlak untuk setiap kelas dengan guru
  pengampu kelas saat ini, lalu mengisi kolom baru dari data yang ada. Tidak ada baris yang dihapus.
- Data baru (modul, tugas, asesmen, jadwal, kelas) otomatis mendapat mapel dan kursus yang sesuai.
- Hak akses guru: kelas yang dapat dikelola = kelas yang `teacher_id`-nya guru tersebut **atau** kelas dari kursus
  yang diampunya. Dengan satu mapel, hasilnya sama dengan sebelumnya.
- Menu admin baru: **Mata pelajaran** dan **Kursus (mapel per kelas)**. Isian "Guru pengampu" di menu Kelas
  tetap berlaku untuk kursus Akidah Akhlak kelas tersebut selama masa transisi.

## Memasang di staging

Situs aktif memakai **SQLite** (`database/database.sqlite`, tanpa pengaturan `DB_*` di `.env`), jadi staging juga.

- Kode: `~/domains/lms-ma.yasmu.org/staging/app` (di luar folder web).
- Folder web subdomain `staging-lms-ma.yasmu.org`: `~/domains/yasmu.org/public_html/staging-lms-ma`, berisi isi `public/`
  dengan `index.php` yang menunjuk ke folder kode di atas dan memanggil `usePublicPath(__DIR__)`.
- Database: salinan aman dari produksi dengan `VACUUM INTO`, lalu `php artisan migrate --force && php artisan optimize`.
- File unggahan disalin dari `storage/app` produksi.

## Pemeriksaan setelah migrasi

- Menu admin **Kursus** menampilkan satu kursus Akidah Akhlak per kelas dengan guru yang benar.
- Guru melihat kelas, siswa, materi, tugas, jadwal, dan diskusi yang sama seperti sebelum migrasi.
- Query cek (SQLite): `select count(*) from modules where subject_id is null` = 0; `select count(*) from assignments where
  classroom_id is not null and course_id is null` = 0 (sama untuk `curriculum_assessments` dan `learning_schedules`).

## Membatalkan

`php artisan migrate:rollback --step=1` menghapus kolom dan tabel baru. Data lama tidak tersentuh.
