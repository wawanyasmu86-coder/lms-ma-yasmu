# ERD dan struktur database

Skema fisik MySQL dan indeks ditetapkan oleh tiga file pada [database/migrations](../database/migrations). Diagram dikelompokkan agar setiap relasi terbaca.

## Identitas dan ruang lingkup

```mermaid
erDiagram
    SCHOOL_YEARS ||--o{ CLASSROOMS : menaungi
    USERS o|--o{ CLASSROOMS : mengajar
    USERS ||--o| STUDENTS : memiliki
    CLASSROOMS ||--o{ STUDENTS : berisi
    USERS o|--o{ MODULES : menyusun
    STUDENTS ||--o| PAIRINGS : memasangkan
    STUDENTS ||--o| STUDENT_DEVICES : mengakses
    STUDENTS ||--o{ SYNC_RECEIPTS : mengirim
    STUDENTS ||--o{ NONCOGNITIVE_PROFILES : mengisi
```

## Materi dan pembelajaran

```mermaid
erDiagram
    MODULES ||--o{ MATERIALS : memuat
    MATERIALS ||--o{ MEDIA : melampirkan
    MATERIALS ||--o{ QUESTIONS : menyediakan
    MATERIALS ||--o{ ASSIGNMENTS : memberi
    CLASSROOMS o|--o{ ASSIGNMENTS : menargetkan
    MATERIALS ||--o{ REFLECTIONS : ditanggapi
    MATERIALS ||--o{ LEARNING_PROGRESS : dipelajari
    STUDENTS ||--o{ REFLECTIONS : menulis
    STUDENTS ||--o{ LEARNING_PROGRESS : mencatat
    STUDENTS ||--o{ ANSWERS : menjawab
    QUESTIONS ||--o{ ANSWERS : dijawab
    STUDENTS ||--o{ SUBMISSIONS : mengerjakan
    ASSIGNMENTS ||--o{ SUBMISSIONS : dikumpulkan
    STUDENTS ||--o{ SCORES : memperoleh
    USERS o|--o{ SCORES : menilai
    ANSWERS o|--o| SCORES : dinilai
    SUBMISSIONS o|--o| SCORES : dinilai
```

## Kurikulum, penilaian dan tindak lanjut

```mermaid
erDiagram
    MATERIALS ||--o{ LEARNING_OBJECTIVES : memiliki
    LEARNING_OBJECTIVES ||--o{ OBJECTIVE_INDICATORS : dirinci
    LEARNING_OBJECTIVES ||--o{ OBJECTIVE_COMPLETIONS : dipelajari
    STUDENTS ||--o{ OBJECTIVE_COMPLETIONS : menyelesaikan
    MATERIALS ||--o{ CURRICULUM_ASSESSMENTS : menguji
    CLASSROOMS o|--o{ CURRICULUM_ASSESSMENTS : menerima
    USERS ||--o{ CURRICULUM_ASSESSMENTS : menerbitkan
    STUDENTS o|--o{ CURRICULUM_ASSESSMENTS : ditargetkan
    CURRICULUM_ASSESSMENTS ||--o{ ASSESSMENT_ATTEMPTS : dikerjakan
    STUDENTS ||--o{ ASSESSMENT_ATTEMPTS : mengirim
    USERS o|--o{ ASSESSMENT_ATTEMPTS : menilai
    ASSESSMENT_ATTEMPTS ||--o{ ASSESSMENT_REVISIONS : dikoreksi
    USERS ||--o{ ASSESSMENT_REVISIONS : mengoreksi
    STUDENTS ||--o{ LEARNING_JOURNAL : memiliki
    USERS o|--o{ LEARNING_JOURNAL : mencatat
    OBJECTIVE_INDICATORS o|--o{ LEARNING_JOURNAL : diamati
    LEARNING_OBJECTIVES o|--o{ LEARNING_JOURNAL : ditindaklanjuti
```

## Bimbingan dan identitas server

```mermaid
erDiagram
    USERS ||--o{ MESSAGES : mengirim
    CLASSROOMS ||--o{ MESSAGES : menerima
    STUDENTS o|--o{ MESSAGES : dituju
    MESSAGES o|--o{ MESSAGES : dibalas
```

`school_settings` berdiri sendiri sebagai kamus `key,value`, termasuk identitas sekolah dan generasi backup. KKTP tersimpan pada `learning_objectives.criterion`. KKO berasal dari `config/kko.php`, dan kata kerja terpilih disimpan per TP. Asesmen menyimpan definisi tetap yang mencakup soal, bobot, TP, IKTP, ambang dan, khusus remedial, UUID hasil sumatif asal. Diagnostik, formatif, sumatif, dan tes remedial menggunakan tabel dan model asesmen yang sama. Tugas dan materi remedial tertaut ke TP melalui jurnal. Asesmen terbit dan nilai asal dipertahankan untuk jejak audit. Nama kelas, angkatan, dan tahun ajaran disalin pada percobaan sebagai riwayat.

## SQLite APK

| Penyimpanan | Tabel atau view |
|---|---|
| Identitas dan kelas | `students`, `classes`, `settings` |
| Materi | `modules`, `materials`, `media`, `assignments`, `questions` |
| Aktivitas | `answers`, `submissions`, `scores`, `reflections`, `learning_progress`, `objective_completions` |
| Kurikulum | `learning_objectives`, `objective_indicators`, `curriculum_assessments`, `assessment_attempts`, `assessment_drafts`, `imported_diagnostics`, `noncognitive_profiles` |
| Jurnal dan bimbingan | `learning_journal`, `teacher_messages`, `notifications` |
| Antrean | `sync_queue(seq,id,kind,payload,status,attempts,next_at,error,reconciled,created_at)` |
| View baca | `iktp`, `kktp`, `diagnostic_tests`, `diagnostic_results`, `formative_assessments`, `summative_assessments`, `remedials`, `journals` |

Tabel dokumen memakai kunci `id TEXT` dan `data TEXT` JSON. Snapshot resmi dan hasil sinkron dipadukan dengan antrean lokal untuk tampilan offline. Draf dan paket yang diimpor tetap lokal. Status antrean ialah PENDING, WAITING, SYNCING, SUCCESS, FAILED. UUID unik menjaga pengiriman ulang idempoten. Proses yang berhenti saat SYNCING dikembalikan ke WAITING ketika APK dibuka. Lampiran dan buku menggunakan penyimpanan berkas privat Android.
