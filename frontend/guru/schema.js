const field = (key,label,type='text',source) => ({key,label,type,source});
export const schemas = {
    years: ['Tahun ajaran',[field('name','Nama tahun ajaran'),field('starts_on','Mulai','date'),field('ends_on','Berakhir','date'),field('active','Aktif','boolean')]],
    teachers: ['Guru',[field('name','Nama'),field('username','Nama pengguna'),field('password','Kata sandi baru','password'),field('active','Aktif','boolean')]],
    classes: ['Kelas',[field('name','Nama kelas'),field('grade','Tingkat','grade'),field('school_year_id','Tahun ajaran','select','years'),field('teacher_id','Guru pengampu Akidah Akhlak','select','teachers')]],
    subjects: ['Mata pelajaran',[field('code','Kode singkat (misalnya AKA)'),field('name','Nama mapel'),field('group_name','Kelompok (opsional)'),field('sort_order','Urutan','number'),field('active','Aktif','boolean')]],
    courses: ['Kursus (mapel per kelas)',[field('subject_id','Mata pelajaran','select','subjects'),field('classroom_id','Kelas','select','classes'),field('teacher_id','Guru pengampu','select','teachers'),field('active','Aktif','boolean')]],
    students: ['Siswa',[field('name','Nama'),field('username','Nama pengguna'),field('nis','NIS'),field('nisn','NISN (opsional)'),field('password','Kata sandi siswa (isi untuk membuat atau mengganti)','password'),field('classroom_id','Kelas','select','classes'),field('active','Aktif','boolean')]],
    modules: ['Modul',[field('title','Judul'),field('description','Deskripsi','area'),field('grade','Kelas','grade'),field('semester','Semester','number'),field('teacher_id','Guru penyusun','select','teachers'),field('published','Terbitkan','boolean')]],
    materials: ['Materi',[field('module_id','Modul','select','modules'),field('title','Judul'),field('chapter','Bab','number'),field('objective','Tujuan pembelajaran','area'),field('body','Materi teks','area'),field('summary','Ringkasan','area'),field('reflection_prompt','Pemandu refleksi','area'),field('source_page','Halaman sumber','number'),field('published','Terbitkan','boolean')]],
    questions: ['Latihan',[field('material_id','Materi','select','materials'),field('prompt','Soal','area'),field('choices','Pilihan jawaban (satu per baris)','area'),field('correct_index','Nomor pilihan benar (dimulai dari 1)','number'),field('difficulty','Tingkat kesulitan','difficulty'),field('explanation','Pembahasan','area')]],
    assignments: ['Tugas',[field('material_id','Materi','select','materials'),field('classroom_id','Kelas','select','classes'),field('title','Judul'),field('instructions','Instruksi','area'),field('practice_question_count','Jumlah soal latihan terarah','number'),field('due_at','Tenggat','datetime-local'),field('published','Terbitkan','boolean')]],
    messages: ['Bimbingan dan pesan',[field('kind','Jenis','kind'),field('classroom_id','Kelas','select','classes'),field('student_id','Siswa (kosong untuk seluruh kelas)','select','students'),field('title','Judul'),field('body','Pesan','area')]],
};
export const types = ['bimbingan','motivasi','tugas','pengingat','pengumuman'];
export const difficulties = [{value:'easy',label:'Mudah'},{value:'medium',label:'Sedang'},{value:'hard',label:'Sulit'}];
export const labels = {students:'Siswa',classes:'Kelas',materials:'Materi',assignments:'Tugas',average:'Nilai rata-rata',reflections:'Refleksi',practice_attempts:'Sesi latihan'};
