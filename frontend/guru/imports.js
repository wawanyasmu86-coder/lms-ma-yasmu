import Papa from 'papaparse';
import { readSheet } from 'read-excel-file/browser';

const jsonCell = (value, label = 'Kolom') => {
    if (typeof value !== 'string') return value;
    if (!value.trim()) return undefined;
    try { return JSON.parse(value); }
    catch { throw new Error(label + ' tidak berisi JSON yang valid.'); }
};
const isRecord = value => value !== null && typeof value === 'object' && !Array.isArray(value);
const uuidPattern = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
export async function importRows(file, collection) {
    if (!file || file.size > 8 * 1024 * 1024) throw new Error('Pilih file maksimal 8 MiB.');
    const extension = file.name.toLowerCase().split('.').pop();
    if (extension === 'json') {
        let value;
        try { value = JSON.parse(await file.text()); }
        catch { throw new Error('Berkas JSON rusak atau formatnya tidak valid.'); }
        const rows = Array.isArray(value) ? value : value[collection] || (collection==='rows' && value.assessment_id ? [value] : null);
        if (!Array.isArray(rows) || !rows.length) throw new Error('Berkas JSON tidak berisi daftar yang sesuai.');
        return rows;
    }
    if (extension === 'csv') {
        const result = Papa.parse(await file.text(),{header:true,skipEmptyLines:'greedy',transformHeader:h=>h.trim()});
        if (result.errors.length) throw new Error('CSV tidak valid. Periksa judul kolom dan jumlah kolom.');
        return result.data;
    }
    if (extension === 'xlsx') {
        const table = await readSheet(file);
        const [headers,...rows] = table;
        if (!headers?.length) throw new Error('XLSX tidak memuat judul kolom.');
        return rows.filter(row=>row.some(v=>v!==null)).map(row=>Object.fromEntries(headers.map((h,i)=>[String(h).trim(),row[i]])));
    }
    throw new Error('Gunakan file JSON, CSV, atau XLSX.');
}
const TYPE_ALIASES = {
    multiple:'multiple', pg:'multiple', pilihan_ganda:'multiple', 'pilihan ganda':'multiple',
    boolean:'boolean', bs:'boolean', benar_salah:'boolean', 'benar/salah':'boolean', 'benar salah':'boolean',
    short:'short', isian:'short', isian_singkat:'short', 'isian singkat':'short',
    match:'match', menjodohkan:'match', jodohkan:'match',
    essay:'essay', uraian:'essay', esai:'essay',
};
const cell = value => value == null ? '' : String(value).trim();
// Daftar dari JSON (["a","b"]) atau teks dipisah garis tegak (a | b).
const listCell = (value, label) => {
    if (Array.isArray(value)) return value;
    const text = cell(value);
    if (!text) return undefined;
    if (text.startsWith('[')) return jsonCell(text, label);
    return text.split('|').map(item => item.trim()).filter(Boolean);
};
function answerKey(type, raw, options, number) {
    const text = cell(raw);
    if (type === 'essay') return undefined;
    if (type === 'multiple') {
        if (/^[A-J]$/i.test(text)) return text.toUpperCase().charCodeAt(0) - 65;
        if (/^\d+$/.test(text)) return Number(text);
        const index = (options || []).findIndex(option => option.toLowerCase() === text.toLowerCase());
        if (index >= 0) return index;
        throw new Error('Kunci soal ' + number + ' harus huruf pilihan (A, B, C, ...).');
    }
    if (type === 'boolean') {
        if (typeof raw === 'boolean') return raw;
        if (/^(benar|b|true|ya|1)$/i.test(text)) return true;
        if (/^(salah|s|false|tidak|0)$/i.test(text)) return false;
        throw new Error('Kunci soal ' + number + ' harus Benar atau Salah.');
    }
    if (type === 'match') return text.startsWith('[') ? jsonCell(text, 'Kunci') : text.split(/[|,]/).map(x => Number(x.trim()));
    return listCell(raw, 'Kunci');
}
export function questionRows(rows, objectives) {
    return rows.map((row,index)=>{
        const number = index + 1;
        const objective_id = row.objective_id || objectives.find(tp=>tp.code===cell(row.tp))?.id;
        if (!objective_id) throw new Error('TP belum cocok pada soal '+number+'. Periksa kode TP di kolom "tp".');
        const type = TYPE_ALIASES[cell(row.type || row.jenis).toLowerCase()];
        if (!type) throw new Error('Jenis soal '+number+' tidak dikenal. Gunakan PG, Benar/Salah, Isian, Menjodohkan, atau Uraian.');
        const lettered = ['a','b','c','d','e','f','g','h','i','j'].map(letter => cell(row['pilihan_'+letter])).filter(Boolean);
        const options = type === 'multiple' ? (lettered.length ? lettered : listCell(row.options, 'Pilihan')) : undefined;
        const difficulty = cell(row.difficulty || row.tingkat).toLowerCase();
        return {type,objective_id,indicator_id:row.indicator_id || null,prompt:cell(row.prompt || row.soal),
            difficulty:['mudah','sedang','sulit'].includes(difficulty) ? difficulty : 'sedang',
            weight:Number(row.weight || row.bobot || 1),
            options,left:listCell(row.left || row.kiri, 'Kiri'),right:listCell(row.right || row.kanan, 'Kanan'),
            key:answerKey(type, row.key ?? row.kunci, options, number)};
    });
}
export function resultRows(rows) {
    if (!Array.isArray(rows) || rows.length === 0) throw new Error('Berkas tidak berisi hasil asesmen.');
    const seen = new Set();

    return rows.map((source, index) => {
        const line = index + 1;
        if (!isRecord(source)) throw new Error('Baris ' + line + ' bukan objek hasil asesmen.');

        let row;
        try {
            row = {
                ...source,
                nis: source.nis == null || String(source.nis).trim() === '' ? null : String(source.nis).trim(),
                nisn: source.nisn == null || String(source.nisn).trim() === '' ? null : String(source.nisn).trim(),
                objective_codes: jsonCell(source.objective_codes, 'objective_codes'),
                answers: jsonCell(source.answers, 'answers'),
                completed_objectives: jsonCell(source.completed_objectives, 'completed_objectives'),
            };
        } catch (error) {
            throw new Error('Baris ' + line + ': ' + error.message);
        }

        for (const field of ['id', 'assessment_id', 'school', 'material_id']) {
            if (!uuidPattern.test(String(row[field] || ''))) {
                throw new Error('Baris ' + line + ': kolom ' + field + ' kosong atau bukan UUID yang valid.');
            }
        }

        const normalizedId = row.id.toLowerCase();
        if (seen.has(normalizedId)) throw new Error('ID hasil duplikat ditemukan pada baris ' + line + '.');
        seen.add(normalizedId);

        if (!row.nis && !row.nisn) throw new Error('Baris ' + line + ' memerlukan NIS atau NISN.');
        if (row.nisn && !/^\d{10}$/.test(row.nisn)) throw new Error('Baris ' + line + ': NISN harus terdiri dari 10 digit. Simpan NISN sebagai teks di Excel.');
        if (typeof row.name !== 'string' || !row.name.trim()) throw new Error('Baris ' + line + ': nama siswa wajib diisi.');
        if (!Array.isArray(row.objective_codes) || row.objective_codes.length === 0
            || row.objective_codes.some(code => typeof code !== 'string' || !code.trim())) {
            throw new Error('Baris ' + line + ': objective_codes harus berupa daftar kode TP yang terisi.');
        }
        if (!isRecord(row.answers) || Object.keys(row.answers).length === 0) {
            throw new Error('Baris ' + line + ': answers harus berupa objek jawaban yang tidak kosong.');
        }
        if (row.completed_objectives != null && (!Array.isArray(row.completed_objectives)
            || row.completed_objectives.some(id => !uuidPattern.test(String(id))))) {
            throw new Error('Baris ' + line + ': completed_objectives harus berupa daftar UUID.');
        }

        row.name = row.name.trim();
        return row;
    });
}
export function downloadCsv(name, rows) {
    const url = URL.createObjectURL(new Blob(['\ufeff',Papa.unparse(rows)],{type:'text/csv;charset=utf-8'}));
    const a = document.createElement('a');
    a.href = url; a.download = name; a.click();
    setTimeout(()=>URL.revokeObjectURL(url),30000);
}
