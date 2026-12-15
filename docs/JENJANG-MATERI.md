# Jenjang materi: elemen, pendekatan, dan prasyarat bab

Setiap bab (materi) kini dapat memiliki:

- **Elemen**, misalnya Akidah, Akhlak terpuji, Akhlak tercela, Adab, atau Kisah keteladanan.
- **Pendekatan pembelajaran**: pendekatan inti, contoh kegiatan, dan bukti belajar. Diedit dari menu **Materi → Ubah materi**.
- **Prasyarat**: bab lain (boleh dari kelas sebelumnya) yang sebaiknya dikuasai lebih dulu, dengan kekuatan *wajib* atau *membantu* dan alasan singkat. Diatur dari **Kursus saya → Konten → Atur prasyarat**. Pengaturan berlaku untuk semua kelas pada tingkat yang sama.

Prasyarat **tidak mengunci** bab. Siswa melihatnya di awal halaman materi sebagai kotak "Ingat kembali sebelum mulai", lengkap dengan ringkasan bab prasyarat, dan tautan bila bab itu bisa dibukanya. Penguncian tetap hanya lewat asesmen awal (diagnostik) seperti sebelumnya.

## Data awal Akidah Akhlak

Migrasi `2026_12_15_000001_create_material_learning_path` mengisi 26 bab Akidah Akhlak kelas 10–12 dari analisis buku teks (Desember 2026): elemen, pendekatan per jenis materi, dan 21 prasyarat (10 wajib, 11 membantu). Bab dicari berdasarkan mapel AKA, tingkat kelas, dan nomor bab. Isian guru yang sudah ada tidak ditimpa, dan bab yang prasyaratnya sudah diatur tidak diubah. Sumber data: `app/Support/AkidahAkhlakPath.php`.

Rantai prasyarat wajib:

1. Kelas 10 Bab 1 (sifat Allah) → Kelas 11 Bab 1–2 (ilmu kalam dan aliran).
2. Kelas 11 Bab 5–6 (tasawuf) → Kelas 12 Bab 5 (empat imam mazhab) dan Bab 10 (ulama Nusantara).
3. Kelas 10 Bab 1 → Asmaulhusna (Kelas 10 Bab 6, Kelas 12 Bab 1).
