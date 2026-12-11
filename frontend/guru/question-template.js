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
    const row = (type, prompt, difficulty, weight, fields = {}) => ({
        type, tp:objective.code, objective_id:objective.id, indicator_id:indicatorId,
        prompt:`[${context}] ${prompt}`, difficulty, weight, options:'', key:'', left:'', right:'', ...fields,
    });

    return [
        row('multiple','Tulis pertanyaan pilihan ganda.', 'mudah',1,{options:'["Opsi A","Opsi B","Opsi C","Opsi D"]',key:'0'}),
        row('boolean','Tulis pernyataan yang dinilai benar atau salah.', 'mudah',1,{key:'true'}),
        row('short','Tulis pertanyaan isian singkat.', 'sedang',1,{key:'["Jawaban yang diterima"]'}),
        row('match','Tulis instruksi untuk menjodohkan pasangan.', 'sedang',2,{left:'["Istilah A","Istilah B"]',right:'["Padanan A","Padanan B"]',key:'[0,1]'}),
        row('essay','Tulis pertanyaan uraian sesuai TP.', 'sedang',3),
    ];
}
