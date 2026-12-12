const contexts = {
    diagnostik: 'Prasyarat sebelum pembelajaran',
    formatif: 'Pemahaman selama pembelajaran',
    sumatif: 'Capaian akhir tujuan pembelajaran',
    remedial: 'Penguatan pada indikator yang belum dikuasai',
};

export function questionTemplateRows(type, objective, indicatorId = '') {
    const context = contexts[type];
    if (!context || !objective) throw new Error('Pilih jenis asesmen dan TP.');
    if (['diagnostik','remedial'].includes(type) && !indicatorId) {
        throw new Error('Tambahkan IKTP pada TP ini sebelum mengunduh template.');
    }
    const row = (jenis, soal, tingkat, bobot, fields = {}) => ({
        tp:objective.code, jenis, soal:`[${context}] ${soal}`,
        pilihan_a:'', pilihan_b:'', pilihan_c:'', pilihan_d:'', pilihan_e:'', kunci:'', tingkat, bobot,
        kiri:'', kanan:'', ...fields,
    });

    return [
        row('PG','Tulis pertanyaan pilihan ganda. Isi pilihan di kolom pilihan_a sampai pilihan_e, kunci berupa huruf.', 'mudah',1,
            {pilihan_a:'Pilihan A',pilihan_b:'Pilihan B',pilihan_c:'Pilihan C',pilihan_d:'Pilihan D',kunci:'A'}),
        row('Benar/Salah','Tulis pernyataan yang dinilai benar atau salah.', 'mudah',1,{kunci:'Benar'}),
        row('Isian','Tulis pertanyaan isian singkat. Jawaban yang diterima dipisah tanda |.', 'sedang',1,{kunci:'jawaban 1 | jawaban 2'}),
        row('Menjodohkan','Tulis instruksi menjodohkan. Kunci: nomor pasangan kanan untuk tiap baris kiri, mulai 0.', 'sedang',2,
            {kiri:'Istilah A | Istilah B',kanan:'Padanan A | Padanan B',kunci:'0 | 1'}),
        row('Uraian','Tulis pertanyaan uraian sesuai TP.', 'sedang',3),
    ];
}
