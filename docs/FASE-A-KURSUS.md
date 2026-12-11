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

1. Salin kode ke folder aplikasi staging, jalankan `composer install --no-dev --optimize-autoloader`.
2. Buat `.env` staging dari `.env.example`: `APP_URL=https://staging-lms-ma.yasmu.org`, `APP_ENV=production`,
   `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `SCHOOL_HOSTED_WEB=true`, dan kredensial database staging.
3. Impor salinan database produksi ke database staging (phpMyAdmin: Ekspor dari database aktif, Impor ke staging).
4. `php artisan migrate --force`, lalu `npm ci && npm run build:guru` (atau unggah `public/build-guru` hasil build).
5. `php artisan optimize`.

## Pemeriksaan setelah migrasi

- Menu admin **Kursus** menampilkan satu kursus Akidah Akhlak per kelas dengan guru yang benar.
- Guru melihat kelas, siswa, materi, tugas, jadwal, dan diskusi yang sama seperti sebelum migrasi.
- Query cek: `select count(*) from modules where subject_id is null` = 0; `select count(*) from assignments where
  classroom_id is not null and course_id is null` = 0 (sama untuk `curriculum_assessments` dan `learning_schedules`).

## Membatalkan

`php artisan migrate:rollback --step=1` menghapus kolom dan tabel baru. Data lama tidak tersentuh.
