export const profileFields = {
    readiness: ['Hal yang membantu saya mulai belajar',[
        'Saya bisa mulai sendiri','Saya ingin melihat contoh dulu','Saya ingin dibantu membagi langkah',
    ]],
    study_habit: ['Kebiasaan belajar saya',[
        'Saya belajar dengan jadwal','Saya biasanya belajar saat ada tugas','Saya masih membangun kebiasaan belajar',
    ]],
    activity_preference: ['Kegiatan yang ingin saya coba',[
        'Membaca dan merangkum','Latihan bertahap','Diskusi','Simulasi atau praktik','Contoh dikerjakan bersama',
    ]],
    motivation_support: ['Dukungan yang membantu saya tetap berusaha',[
        'Target kecil','Contoh dekat dengan kehidupan sehari-hari','Diskusi bersama teman','Tantangan bertahap','Umpan balik setelah mencoba',
    ]],
    digital_access: ['Akses perangkat dan internet untuk belajar',[
        'Perangkat dan internet tersedia','Berbagi perangkat','Menggunakan perangkat sekolah','Akses internet atau perangkat terbatas',
    ]],
    barrier: ['Kendala yang kadang saya hadapi',[
        'Tidak ada kendala khusus','Akses internet terbatas','Berbagi perangkat','Waktu belajar terbatas',
        'Bacaan atau istilah sulit','Membutuhkan tempat belajar yang tenang','Kendala lainnya',
    ]],
};

export function diagnosis(result) {
    if (!result || result.status === 'belum_dinilai' || !Array.isArray(result.objectives) || !result.objectives.length
        || result.objectives.some(objective=>objective.status==='belum_dinilai')) return null;
    const notMastered = result.objectives.filter(objective=>objective.status==='belum_tuntas');
    if (!notMastered.length) {
        return {label:'TP pada asesmen ini mencapai KKTP',recommendation:'Tinjau indikator yang sudah dikuasai bersama siswa dan diskusikan pilihan tantangan lanjutan.',temporary:true};
    }
    return {label:'Tinjau TP yang belum mencapai KKTP',
        recommendation:'Gunakan daftar TP dan IKTP di bawah untuk memilih latihan terarah; hasil ini belum menjelaskan penyebab kesulitan.',
        notMastered:notMastered.map(objective=>objective.id),temporary:true};
}

export function differentiation(responses) {
    if (!responses || Number(responses.schema_version) !== 2) {
        return ['Profil dari format sebelumnya adalah laporan siswa; ajak siswa mengisi kembali pilihan dukungan belajar yang terbaru.'];
    }
    const suggestions = [];
    if (responses.activity_preference) {
        suggestions.push('Kegiatan pilihan siswa dapat digunakan sebagai salah satu pilihan; tujuan dan kriteria belajarnya tetap sama.');
    }
    if (responses.motivation_support) {
        suggestions.push('Dukungan yang dipilih siswa dapat dicoba lalu ditinjau bersama untuk melihat apakah membantu.');
    }
    if (responses.readiness === 'Saya ingin melihat contoh dulu') {
        suggestions.push('Satu contoh pengerjaan dapat disediakan sebelum latihan mandiri.');
    } else if (responses.readiness === 'Saya ingin dibantu membagi langkah') {
        suggestions.push('Urutan langkah singkat dan pemeriksaan kemajuan dapat disepakati bersama siswa.');
    }
    if (responses.study_habit === 'Saya masih membangun kebiasaan belajar') {
        suggestions.push('Target belajar kecil dan waktunya dapat disepakati bersama siswa.');
    }
    if (responses.digital_access === 'Akses internet atau perangkat terbatas') {
        suggestions.push('Bahan yang bisa dipakai tanpa internet atau perangkat pribadi dapat disiapkan.');
    }
    if (responses.barrier && responses.barrier !== 'Tidak ada kendala khusus') {
        suggestions.push('Siswa dapat diajak memilih dukungan terkait kendala yang dilaporkan.');
    }
    if (responses.interest?.trim()) suggestions.push('Topik yang disampaikan siswa dapat menjadi contoh pembuka bila sesuai dengan tujuan belajar.');
    if (responses.support_request?.trim()) suggestions.push('Permintaan dukungan dapat dibahas bersama siswa sebelum menyiapkan tindak lanjut.');
    return suggestions.length ? suggestions : ['Pilihan kegiatan dapat dibahas bersama siswa sebagai masukan, bukan label tetap.'];
}

export function latestDiagnostics(rows) {
    const byStudent = new Map();
    for (const row of [...rows].sort((a,b)=>Date.parse(b.finished_at)-Date.parse(a.finished_at) || String(b.id).localeCompare(String(a.id)))) {
        if (row.type !== 'diagnostik' || byStudent.has(row.student_id)) continue;
        byStudent.set(row.student_id,{row,profile:diagnosis(row.result)});
    }
    return byStudent;
}
