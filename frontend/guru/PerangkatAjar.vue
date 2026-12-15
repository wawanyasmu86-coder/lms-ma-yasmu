<script setup>
import { computed, defineAsyncComponent, onMounted, ref } from 'vue';
import { call } from './store.js';
import logoMa from '../src/assets/logo-ma.png';

const props = defineProps({materialId:{type:String,default:''}});
defineEmits(['navigate']);
const CurriculumMaster = defineAsyncComponent(() => import('./CurriculumMaster.vue'));
const Curriculum = defineAsyncComponent(() => import('./Curriculum.vue'));
const tabs = [
    {key:'identity',label:'Identitas'}, {key:'diagnosis',label:'Diagnosa Awal'}, {key:'atp',label:'ATP'},
    {key:'tp',label:'TP'}, {key:'kktp',label:'KKTP'}, {key:'activities',label:'Kegiatan Pembelajaran'},
    {key:'assessment',label:'Asesmen'}, {key:'reflection',label:'Refleksi'}, {key:'preview',label:'Preview'},
];
const schoolName = 'Madrasah Aliyah Al-Musaa’adah';
const busy = ref(false);
const error = ref('');
const info = ref('');
const catalog = ref({documents:[],modules:[],materials:[],units:[],outcomes:[],curriculumObjectives:[],objectives:[],indicators:[]});
const panel = ref('documents');
const libraryPanel = ref('master');
const builderOpen = ref(false);
const activeTab = ref('identity');
const activeId = ref(null);
const form = ref(blankDocument());
const currentTabIndex = computed(() => tabs.findIndex(tab => tab.key === activeTab.value));
const availableObjectives = computed(() => catalog.value.objectives || []);
const availableUnits = computed(() => catalog.value.units || []);
const availableOutcomes = computed(() => catalog.value.outcomes || []);
const selectedOutcome = computed(() => availableOutcomes.value.find(item => String(item.id) === String(form.value.curriculum_outcome_id)));
const documentTitle = row => row.title || `${row.subject_name || 'Modul Ajar'} · Kelas ${row.grade || '—'}`;
const activitySections = [{label:'Pendahuluan',key:'pendahuluan'},{label:'Inti',key:'inti'},{label:'Penutup',key:'penutup'}];
const assessmentSections = [{label:'Diagnostik',key:'diagnostik'},{label:'Formatif',key:'formatif'},{label:'Sumatif',key:'sumatif'}];
const docFilter = ref({grade:'', search:''});
const chapterOf = row => Number(row.material?.chapter || 0);
const visibleDocuments = computed(() => {
    const term = docFilter.value.search.trim().toLowerCase();
    return [...(catalog.value.documents || [])]
        .filter(row => !docFilter.value.grade || String(row.grade) === String(docFilter.value.grade))
        .filter(row => !term || documentTitle(row).toLowerCase().includes(term) || String(row.class_name || '').toLowerCase().includes(term))
        .sort((a,b) => (Number(a.grade)||99)-(Number(b.grade)||99) || (Number(a.semester)||9)-(Number(b.semester)||9) || chapterOf(a)-chapterOf(b) || documentTitle(a).localeCompare(documentTitle(b)));
});
const documentGrades = computed(() => [...new Set((catalog.value.documents || []).map(row => row.grade).filter(Boolean))].sort((a,b)=>a-b));
const materialsMissingDraft = computed(() => (catalog.value.materials || []).filter(item => !(catalog.value.documents || []).some(row => row.material_id === item.id)).length);
const statusLabel = status => status === 'final' ? 'Siap dipakai' : 'Draf';
const formatDate = value => value ? new Intl.DateTimeFormat('id-ID',{dateStyle:'medium'}).format(new Date(value)) : '—';

function blankDocument() {
    return {
        legacy_module_id:'', material_id:'', status:'draft', curriculum_outcome_id:'', title:'', subject_name:'', phase:'', class_name:'', grade:'', semester:'',
        school_year:'', element_name:'', learning_outcome:'', author_name:'', allocation_minutes:'', initial_competencies:'',
        learning_activities:{pendahuluan:'',inti:'',penutup:''}, assessments:{diagnostik:'',formatif:'',sumatif:''},
        enrichment:'', remedial:'', teacher_reflection:'', student_reflection:'', diagnoses:[], atp:[], objectives:[],
    };
}

async function run(work) {
    if (busy.value) return;
    busy.value = true; error.value = ''; info.value = '';
    try { await work(); }
    catch (e) { error.value = e.message || 'Permintaan gagal.'; }
    finally { busy.value = false; }
}

async function load() {
    catalog.value = await call('perangkat-ajar');
}

async function generateDrafts(silent = false) {
    const result = await call('perangkat-ajar/draf-otomatis', 'POST', {});
    catalog.value.documents = result.documents || [];
    if (!silent) info.value = result.created ? `${result.created} draf Modul Ajar baru dibuat dari TP, IKTP, dan KKTP. Draf lama tidak diubah.` : 'Semua bab sudah memiliki Modul Ajar.';
}

async function openForMaterial(materialId) {
    let row = catalog.value.documents.find(item => item.material_id === materialId);
    if (!row) { await generateDrafts(true); row = catalog.value.documents.find(item => item.material_id === materialId); }
    if (row) { editDocument(row); info.value = 'Draf Modul Ajar bab ini dibuka. Sesuaikan isinya lalu Simpan.'; }
    else error.value = 'Bab ini belum bisa dibuatkan Modul Ajar. Pastikan bab termasuk modul kelas Anda.';
}

function createDocument() {
    activeId.value = null;
    form.value = blankDocument();
    activeTab.value = 'identity';
    panel.value = 'documents';
    builderOpen.value = true;
}

function editDocument(row) {
    const values = JSON.parse(JSON.stringify(row));
    form.value = {
        ...blankDocument(), ...values,
        learning_activities:{...blankDocument().learning_activities,...(values.learning_activities || {})},
        assessments:{...blankDocument().assessments,...(values.assessments || {})},
        diagnoses:(values.diagnoses || []).map(row => ({...row,answer_key:row.answer_key || '',choices:Array.isArray(row.choices)?row.choices.join('\n'):''})), atp:values.atp || [],
        objectives:(values.objectives || []).map(tp => ({...tp,criteria:tp.criteria || []})),
    };
    activeId.value = row.id;
    activeTab.value = 'identity';
    panel.value = 'documents';
    builderOpen.value = true;
}

function closeBuilder() {
    builderOpen.value = false;
    panel.value = 'documents';
}

function selectModule() {
    const module = catalog.value.modules.find(item => item.id === form.value.legacy_module_id);
    if (!module) return;
    form.value.grade = module.grade;
    form.value.semester = module.semester;
    form.value.phase = Number(module.grade) === 10 ? 'E' : (Number(module.grade) === 13 ? '' : 'F');
    if (!form.value.title) form.value.title = module.title;
}

function selectOutcome() {
    const outcome = availableOutcomes.value.find(item => String(item.id) === String(form.value.curriculum_outcome_id));
    if (!outcome) return;
    form.value.learning_outcome = outcome.statement || '';
    form.value.element_name = outcome.element || '';
}

function pick(row, keys) {
    return Object.fromEntries(keys.filter(key => row[key] !== undefined).map(key => [key,row[key]]));
}

function choiceList(value) {
    return (Array.isArray(value) ? value : String(value || '').split('\n')).map(item=>String(item).trim()).filter(Boolean);
}

function addDiagnosis() {
    form.value.diagnoses.push({diagnosis_type:'kognitif',question:'',form_type:'esai',indicator:'',choices:'',answer_key:'',sequence:form.value.diagnoses.length+1});
}
function addAtp() {
    form.value.atp.push({curriculum_unit_id:'',sequence:form.value.atp.length+1,description:''});
}
function selectAtp(row) {
    const unit = availableUnits.value.find(item => String(item.id) === String(row.curriculum_unit_id));
    if (unit) row.description = unit.title || '';
}
function addObjective() {
    form.value.objectives.push({learning_objective_id:'',curriculum_objective_id:'',code:'',objective:'',criterion_snapshot:null,sequence:form.value.objectives.length+1,criteria:[]});
}
function makeCriteria(criterion, indicators = [], source = 'operational') {
    const bands = criterion?.bands || [];
    return bands.map((band, index) => ({
        objective_indicator_id:source === 'operational' ? (indicators[index]?.id || indicators[0]?.id || '') : '',
        curriculum_indicator_id:source === 'curriculum' ? (indicators[index]?.id || indicators[0]?.id || '') : '',
        criterion:'', indicator:indicators.map(item => item.description).join('; '),
        predicate:band.label || band.key || '', score_range:rangeLabel(band, criterion?.mode), sequence:index+1,
    }));
}
function rangeLabel(band, mode) {
    const parts = [];
    const suffix = mode === 'percent' ? '%' : '';
    for (const [key, prefix] of [['min_inclusive','≥ '],['min_exclusive','> '],['max_inclusive','≤ '],['max_exclusive','< ']])
        if (band?.[key] !== undefined) parts.push(prefix + band[key] + suffix);
    return parts.join(' dan ');
}
function selectObjective(row) {
    const objective = availableObjectives.value.find(item => item.id === row.learning_objective_id);
    if (!objective) return;
    row.code = objective.code || '';
    row.objective = objective.description || objective.name || '';
    row.curriculum_objective_id = objective.curriculum_objective_id || '';
    row.criterion_snapshot = objective.criterion || null;
    if (!row.criteria.length) row.criteria = makeCriteria(objective.criterion,
        catalog.value.indicators.filter(item => item.objective_id === objective.id));
}
function selectCurriculumObjective(row) {
    const objective = (catalog.value.curriculumObjectives || []).find(item => item.id === row.curriculum_objective_id);
    if (!objective) return;
    row.code = objective.code || '';
    row.objective = objective.description || objective.name || '';
    row.criterion_snapshot = objective.criterion || null;
    if (!row.criteria.length) row.criteria = makeCriteria(objective.criterion, objective.indicators || [], 'curriculum');
}
function indicatorsFor(row) {
    if (row.learning_objective_id) return catalog.value.indicators.filter(item => item.objective_id === row.learning_objective_id);
    const objective = (catalog.value.curriculumObjectives || []).find(item => item.id === row.curriculum_objective_id);
    return objective?.indicators || [];
}
function addKktp(row) {
    row.criteria.push({objective_indicator_id:'',curriculum_indicator_id:'',criterion:'',indicator:'',predicate:'',score_range:'',sequence:row.criteria.length+1});
}

async function save() {
    await run(async () => {
        const payload = JSON.parse(JSON.stringify(form.value));
        for (const key of ['legacy_module_id','material_id','curriculum_outcome_id','grade','semester','allocation_minutes'])
            if (payload[key] === '') payload[key] = null;
        payload.diagnoses = payload.diagnoses.map((row,index) => ({...pick(row,['diagnosis_type','question','form_type','indicator']),sequence:index+1,
            choices:choiceList(row.choices), answer_key:row.form_type==='pilihan_ganda' && choiceList(row.choices).includes(String(row.answer_key || '').trim()) ? String(row.answer_key).trim() : null}));
        payload.atp = payload.atp.filter(row => row.description?.trim()).map((row,index) => ({...pick(row,['description']),
            curriculum_unit_id:row.curriculum_unit_id || null,sequence:index+1}));
        payload.objectives = payload.objectives.filter(row => row.objective?.trim()).map((row,index) => ({...pick(row,['code','objective','criterion_snapshot']),
            learning_objective_id:row.learning_objective_id || null,
            curriculum_objective_id:row.curriculum_objective_id || null,
            sequence:index+1,
            criteria:(row.criteria || []).map((criterion,criterionIndex) => ({...pick(criterion,['criterion','indicator','predicate','score_range']),
                objective_indicator_id:criterion.objective_indicator_id || null,
                curriculum_indicator_id:criterion.curriculum_indicator_id || null,
                sequence:criterionIndex+1,
            })),
        }));
        const saved = await call(activeId.value ? `perangkat-ajar/${activeId.value}` : 'perangkat-ajar', activeId.value ? 'PUT' : 'POST', payload);
        activeId.value = saved.id;
        await load();
        editDocument(saved);
        info.value = 'Modul Ajar tersimpan.';
    });
}

function removeDocument(row) {
    if (!confirm(`Hapus Modul Ajar “${documentTitle(row)}”?`)) return;
    run(async () => {
        await call(`perangkat-ajar/${row.id}`, 'DELETE');
        await load();
        info.value = 'Modul Ajar dihapus.';
    });
}

async function loadLogo() {
    try {
        const image = new Image();
        image.src = logoMa;
        await image.decode();
        const canvas = document.createElement('canvas');
        canvas.width = image.naturalWidth; canvas.height = image.naturalHeight;
        canvas.getContext('2d').drawImage(image,0,0);
        return canvas.toDataURL('image/png');
    } catch { return null; }
}

function filePart(value) {
    return String(value || '').trim().replace(/[^\p{L}\p{N}]+/gu,'_').replace(/^_+|_+$/g,'') || 'Data';
}

async function exportPdf() {
    await run(async () => {
        const {jsPDF} = await import('jspdf');
        const pdf = new jsPDF({orientation:'portrait',unit:'mm',format:'a4'});
        const logo = await loadLogo();
        const margin = 16, pageWidth = 210, pageHeight = 297;
        let y = 43;
        function header() {
            if (logo) pdf.addImage(logo,'PNG',margin,9,17,17);
            pdf.setFont('helvetica','bold'); pdf.setFontSize(12);
            pdf.text(schoolName,margin+22,15);
            pdf.setFont('helvetica','normal'); pdf.setFontSize(8);
            pdf.text('Perangkat Ajar Kurikulum Merdeka',margin+22,21);
            pdf.setDrawColor(38,90,70); pdf.line(margin,30,pageWidth-margin,30);
        }
        function nextPage() { pdf.addPage(); header(); y = 43; }
        function line(text, bold = false, size = 10) {
            pdf.setFont('helvetica',bold?'bold':'normal'); pdf.setFontSize(size);
            const rows = pdf.splitTextToSize(String(text || '—'),pageWidth-margin*2);
            for (const row of rows) {
                if (y > pageHeight-20) nextPage();
                pdf.text(row,margin,y); y += size <= 8 ? 4 : 5;
            }
        }
        function section(title) { y += 2; line(title,true,11); pdf.setDrawColor(210,220,214); pdf.line(margin,y-2,pageWidth-margin,y-2); y += 2; }
        header();
        line(form.value.title || 'Modul Ajar',true,15);
        line('Tanggal cetak: ' + new Intl.DateTimeFormat('id-ID',{dateStyle:'long'}).format(new Date()),false,8);
        section('Identitas Modul');
        for (const [label,value] of [
            ['Madrasah',schoolName],['Mata Pelajaran',form.value.subject_name],['Fase',form.value.phase],
            ['Kelas',form.value.class_name || form.value.grade],['Semester',form.value.semester],['Elemen',form.value.element_name],
            ['Capaian Pembelajaran',form.value.learning_outcome],['Penyusun',form.value.author_name],
            ['Tahun Pelajaran',form.value.school_year],['Alokasi Waktu',form.value.allocation_minutes ? `${form.value.allocation_minutes} menit` : ''],
        ]) { line(label,true,9); line(value || 'Belum diisi',false,9); }
        section('Kompetensi Awal'); line(form.value.initial_competencies || 'Belum diisi');
        section('Diagnosa Awal');
        (form.value.diagnoses || []).forEach((row,index) => {
            line(`${index+1}. ${row.diagnosis_type === 'non_kognitif' ? 'Non-Kognitif' : 'Kognitif'} · ${row.form_type || ''}`,true,9);
            line('Pertanyaan: ' + (row.question || '—'),false,9); line('Indikator: ' + (row.indicator || '—'),false,9);
            const choices = Array.isArray(row.choices) ? row.choices : String(row.choices || '').split('\n').filter(Boolean);
            if (choices.length) line('Pilihan: ' + choices.join(' · '),false,8);
            if (row.form_type === 'pilihan_ganda' && row.answer_key) line('Kunci jawaban: ' + row.answer_key,false,8);
        });
        section('Alur Tujuan Pembelajaran (ATP)');
        (form.value.atp || []).forEach((row,index) => line(`${row.sequence || index+1}. ${row.description || '—'}`,false,9));
        section('Tujuan Pembelajaran (TP) dan KKTP');
        (form.value.objectives || []).forEach((tp,index) => {
            line(`${tp.code ? tp.code + ' · ' : ''}${tp.objective || 'Tujuan Pembelajaran ' + (index+1)}`,true,9);
            (tp.criteria || []).forEach((item,idx) => line(`  ${idx+1}. ${item.criterion || 'Kriteria'} · ${item.indicator || '—'} · ${item.predicate || '—'} · ${item.score_range || '—'}`,false,8));
        });
        section('Kegiatan Pembelajaran');
        for (const [label,key] of [['Pendahuluan','pendahuluan'],['Inti','inti'],['Penutup','penutup']]) {
            line(label,true,9); line(form.value.learning_activities?.[key] || 'Belum diisi',false,9);
        }
        section('Asesmen');
        for (const [label,key] of [['Diagnostik','diagnostik'],['Formatif','formatif'],['Sumatif','sumatif']]) {
            line(label,true,9); line(form.value.assessments?.[key] || 'Belum diisi',false,9);
        }
        section('Pengayaan dan Remedial'); line('Pengayaan',true,9); line(form.value.enrichment || 'Belum diisi',false,9);
        line('Remedial',true,9); line(form.value.remedial || 'Belum diisi',false,9);
        section('Refleksi'); line('Guru',true,9); line(form.value.teacher_reflection || 'Belum diisi',false,9);
        line('Peserta Didik',true,9); line(form.value.student_reflection || 'Belum diisi',false,9);
        const pages = pdf.internal.getNumberOfPages();
        for (let page = 1; page <= pages; page++) {
            pdf.setPage(page); pdf.setFont('helvetica','normal'); pdf.setFontSize(8); pdf.setTextColor(90);
            pdf.text(`Halaman ${page} dari ${pages}`,pageWidth-margin,pageHeight-9,{align:'right'});
        }
        pdf.save(`ModulAjar_${filePart(form.value.subject_name)}_${filePart(form.value.class_name || form.value.grade)}_${filePart(form.value.semester)}.pdf`);
    });
}

onMounted(() => run(async () => { await load(); if (props.materialId) await openForMaterial(props.materialId); }));
</script>

<template>
  <section class="space-y-4">
    <div class="flex flex-wrap gap-2" role="tablist" aria-label="Bagian Perangkat Ajar">
      <button class="btn-alt" :class="panel==='documents'?'border-pine! bg-pine! text-white!':''" @click="panel='documents'">Modul Ajar</button>
      <button class="btn-alt" :class="panel==='library'?'border-pine! bg-pine! text-white!':''" @click="panel='library'">Referensi Kurikulum</button>
      <button class="btn-alt" @click="$emit('navigate','modules')">Kelola Modul Pembelajaran</button>
    </div>
    <div v-if="error" class="panel border-red-300! text-red-800" role="alert">{{ error }}</div>
    <div v-if="info" class="panel border-emerald-300! text-emerald-800" role="status">{{ info }}</div>

    <template v-if="panel==='documents'">
      <template v-if="builderOpen">
        <section class="panel space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div><h2 class="heading">{{ form.title || 'Modul Ajar Baru' }}</h2><p class="text-sm text-slate-600">Isi bagian bertahap. Kolom narasi menggunakan teks biasa sesuai editor yang tersedia.</p></div>
            <div class="flex gap-2"><button class="btn-alt" :disabled="busy" @click="exportPdf">Export PDF</button><button class="btn" :disabled="busy" @click="save">Simpan</button><button class="btn-alt" :disabled="busy" @click="closeBuilder">Kembali</button></div>
          </div>
          <div class="flex gap-2 overflow-x-auto pb-2" role="tablist" aria-label="Bagian Modul Ajar">
            <button v-for="tab in tabs" :key="tab.key" class="btn-alt shrink-0" :class="activeTab===tab.key?'border-pine! bg-pine! text-white!':''" @click="activeTab=tab.key">{{ tab.label }}</button>
          </div>

          <div v-if="activeTab==='identity'" class="grid gap-4 md:grid-cols-2">
            <label class="md:col-span-2">Pakai modul/materi lama (opsional)<select v-model="form.legacy_module_id" @change="selectModule"><option value="">Buat dokumen mandiri</option><option v-for="item in catalog.modules" :key="item.id" :value="item.id">{{ item.title }} · Kelas {{ item.grade }} · Semester {{ item.semester }}</option></select></label>
            <label>Bab / materi<select v-model="form.material_id"><option value="">Tidak terkait bab tertentu</option><option v-for="item in catalog.materials" :key="item.id" :value="item.id">Kelas {{ item.grade }} · Bab {{ item.chapter }} · {{ item.title }}</option></select></label>
            <label>Status<select v-model="form.status"><option value="draft">Draf (masih disesuaikan)</option><option value="final">Siap dipakai</option></select></label>
            <label>Judul Modul<input v-model="form.title" maxlength="255" placeholder="Contoh: Adab kepada Orang Tua"></label>
            <label>Nama Madrasah<input :value="schoolName" readonly></label>
            <label>Mata Pelajaran<input v-model="form.subject_name" maxlength="180"></label>
            <label>Fase<select v-model="form.phase"><option value="">Pilih fase</option><option value="E">E</option><option value="F">F</option></select></label>
            <label>Kelas<input v-model="form.class_name" maxlength="80" placeholder="Contoh: XII A"></label>
            <label>Tingkat kelas<select v-model="form.grade"><option value="">Pilih tingkat</option><option :value="10">X</option><option :value="11">XI</option><option :value="12">XII</option><option :value="13">Kelas khusus</option></select></label>
            <label>Semester<select v-model="form.semester"><option value="">Pilih semester</option><option :value="1">1</option><option :value="2">2</option></select></label>
            <label>Tahun Pelajaran<input v-model="form.school_year" maxlength="30" placeholder="Contoh: 2026/2027"></label>
            <label>Elemen<input v-model="form.element_name" maxlength="180"></label>
            <label class="md:col-span-2">Capaian Pembelajaran<select v-model="form.curriculum_outcome_id" @change="selectOutcome"><option value="">Isi manual atau pilih CP referensi</option><option v-for="item in catalog.outcomes" :key="item.id" :value="item.id">{{ item.code }} · {{ item.element || 'Elemen' }} · {{ item.verification_status }}</option></select><textarea v-model="form.learning_outcome" rows="4" placeholder="Pernyataan CP"></textarea><span v-if="selectedOutcome && selectedOutcome.verification_status!=='verified'" class="text-xs text-amber-800">CP referensi ini berstatus {{ selectedOutcome.verification_status }}; pastikan sudah diverifikasi madrasah sebelum digunakan.</span></label>
            <label>Penyusun<input v-model="form.author_name" maxlength="180"></label>
            <label>Alokasi Waktu (menit)<input v-model="form.allocation_minutes" type="number" min="1" max="10000"></label>
            <label class="md:col-span-2">Kompetensi Awal<textarea v-model="form.initial_competencies" rows="4"></textarea></label>
          </div>

          <div v-else-if="activeTab==='diagnosis'" class="space-y-3">
            <div class="flex items-center justify-between gap-3"><h3 class="heading">Diagnosa awal pembelajaran</h3><button class="btn-alt" @click="addDiagnosis">Tambah diagnosa</button></div>
            <p v-if="!form.diagnoses.length" class="text-sm text-slate-600">Belum ada pertanyaan diagnosa.</p>
            <article v-for="(row,index) in form.diagnoses" :key="index" class="grid gap-3 rounded-xl border border-slate-200 p-4 md:grid-cols-2">
              <label>Jenis<select v-model="row.diagnosis_type"><option value="kognitif">Diagnosa Kognitif</option><option value="non_kognitif">Diagnosa Non-Kognitif</option></select></label>
              <label>Bentuk<select v-model="row.form_type"><option value="pilihan_ganda">Pilihan Ganda</option><option value="esai">Esai</option><option value="observasi">Observasi</option><option value="angket">Angket</option></select></label>
              <label class="md:col-span-2">Pertanyaan Diagnosa<textarea v-model="row.question" rows="3"></textarea></label>
              <label class="md:col-span-2">Indikator Penilaian<textarea v-model="row.indicator" rows="2"></textarea></label>
              <label v-if="row.form_type==='pilihan_ganda'" class="md:col-span-2">Pilihan jawaban (satu baris untuk tiap pilihan)<textarea v-model="row.choices" rows="3"></textarea></label>
              <label v-if="row.form_type==='pilihan_ganda'" class="md:col-span-2">Kunci jawaban<select v-model="row.answer_key"><option value="">Pilih jawaban yang benar</option><option v-for="(choice,choiceIndex) in choiceList(row.choices)" :key="choiceIndex" :value="choice">{{ String.fromCharCode(65+choiceIndex) }}. {{ choice }}</option></select><small v-if="!choiceList(row.choices).length" class="text-slate-500">Isi pilihan jawaban dulu, lalu pilih kuncinya di sini.</small></label>
              <button class="btn-alt justify-self-start" @click="form.diagnoses.splice(index,1)">Hapus diagnosa</button>
            </article>
          </div>

          <div v-else-if="activeTab==='atp'" class="space-y-3">
            <div class="flex items-center justify-between gap-3"><h3 class="heading">Alur Tujuan Pembelajaran</h3><button class="btn-alt" @click="addAtp">Tambah ATP</button></div>
            <article v-for="(row,index) in form.atp" :key="index" class="grid gap-3 rounded-xl border border-slate-200 p-4 md:grid-cols-[7rem_1fr_auto]">
              <label>Urutan<input v-model.number="row.sequence" type="number" min="1"></label>
              <label>Ambil dari ATP referensi<select v-model="row.curriculum_unit_id" @change="selectAtp(row)"><option value="">Isi deskripsi manual</option><option v-for="unit in availableUnits" :key="unit.id" :value="unit.id">{{ unit.grade }} · {{ unit.code }} · {{ unit.title }} · {{ unit.verification_status }}</option></select><textarea v-model="row.description" rows="3" placeholder="Deskripsi ATP"></textarea></label>
              <button class="btn-alt self-end" @click="form.atp.splice(index,1)">Hapus</button>
            </article>
            <p v-if="!form.atp.length" class="text-sm text-slate-600">Tambahkan satu atau beberapa alur tujuan pembelajaran.</p>
          </div>

          <div v-else-if="activeTab==='tp'" class="space-y-3">
            <div class="flex items-center justify-between gap-3"><h3 class="heading">Tujuan Pembelajaran</h3><button class="btn-alt" @click="addObjective">Tambah TP</button></div>
            <article v-for="(row,index) in form.objectives" :key="index" class="space-y-3 rounded-xl border border-slate-200 p-4">
              <div class="grid gap-3 md:grid-cols-3"><label>Urutan<input v-model.number="row.sequence" type="number" min="1"></label><label>Kode TP<input v-model="row.code" maxlength="40"></label><label>Gunakan TP yang sudah ada<select v-model="row.learning_objective_id" @change="selectObjective(row)"><option value="">Isi sendiri</option><option v-for="item in availableObjectives" :key="item.id" :value="item.id">{{ item.code }} · {{ item.name }}</option></select></label></div>
              <label v-if="!row.learning_objective_id">Atau pilih TP dari kurikulum induk<select v-model="row.curriculum_objective_id" @change="selectCurriculumObjective(row)"><option value="">Isi sendiri</option><option v-for="item in catalog.curriculumObjectives" :key="item.id" :value="item.id">{{ item.code }} · {{ item.name }} · {{ item.verification_status }}</option></select></label>
              <label>Tujuan Pembelajaran<textarea v-model="row.objective" rows="3"></textarea></label>
              <p v-if="row.criterion_snapshot" class="text-xs text-slate-600">Kriteria KKTP tersimpan sebagai snapshot dan dapat disesuaikan pada tab KKTP.</p>
              <button class="btn-alt" @click="form.objectives.splice(index,1)">Hapus TP</button>
            </article>
            <p v-if="!form.objectives.length" class="text-sm text-slate-600">Tambahkan TP secara manual atau ambil dari referensi kurikulum.</p>
          </div>

          <div v-else-if="activeTab==='kktp'" class="space-y-4">
            <h3 class="heading">Kriteria Ketercapaian Tujuan Pembelajaran</h3>
            <p v-if="!form.objectives.length" class="text-sm text-slate-600">Tambahkan TP terlebih dahulu pada tab TP.</p>
            <article v-for="(tp,tpIndex) in form.objectives" :key="tpIndex" class="space-y-3 rounded-xl border border-slate-200 p-4">
              <div class="flex flex-wrap items-center justify-between gap-3"><h4 class="font-semibold">{{ tp.code || `TP ${tpIndex+1}` }} · {{ tp.objective || 'Tujuan belum diisi' }}</h4><button class="btn-alt" @click="addKktp(tp)">Tambah kriteria</button></div>
              <div v-for="(criterion,index) in tp.criteria" :key="index" class="grid gap-3 rounded-lg bg-slate-50 p-3 md:grid-cols-2">
                <label>Kriteria &amp; asesmen IKTP<textarea v-model="criterion.criterion" rows="2"></textarea></label>
                <label>Indikator
                  <select v-if="tp.learning_objective_id" v-model="criterion.objective_indicator_id" @change="criterion.curriculum_indicator_id=''"><option value="">Tulis indikator di bawah</option><option v-for="item in indicatorsFor(tp)" :key="item.id" :value="item.id">{{ item.description }}</option></select>
                  <select v-else-if="tp.curriculum_objective_id" v-model="criterion.curriculum_indicator_id" @change="criterion.objective_indicator_id=''"><option value="">Tulis indikator di bawah</option><option v-for="item in indicatorsFor(tp)" :key="item.id" :value="item.id">{{ item.description }}</option></select>
                  <textarea v-model="criterion.indicator" rows="2" placeholder="Indikator pencapaian"></textarea>
                </label>
                <label>Predikat<input v-model="criterion.predicate" maxlength="180" placeholder="Contoh: Paham Utuh"></label>
                <label>Rentang Nilai<input v-model="criterion.score_range" maxlength="100" placeholder="Contoh: 75% sampai kurang dari 90%"></label>
                <button class="btn-alt justify-self-start" @click="tp.criteria.splice(index,1)">Hapus kriteria</button>
              </div>
              <p v-if="!tp.criteria.length" class="text-sm text-slate-600">Belum ada KKTP untuk TP ini.</p>
            </article>
          </div>

          <div v-else-if="activeTab==='activities'" class="grid gap-4">
            <label>Pendahuluan<textarea v-model="form.learning_activities.pendahuluan" rows="5"></textarea></label>
            <label>Kegiatan Inti<textarea v-model="form.learning_activities.inti" rows="8"></textarea></label>
            <label>Penutup<textarea v-model="form.learning_activities.penutup" rows="5"></textarea></label>
          </div>

          <div v-else-if="activeTab==='assessment'" class="grid gap-4">
            <label>Asesmen Diagnostik<textarea v-model="form.assessments.diagnostik" rows="4"></textarea></label>
            <label>Asesmen Formatif<textarea v-model="form.assessments.formatif" rows="4"></textarea></label>
            <label>Asesmen Sumatif<textarea v-model="form.assessments.sumatif" rows="4"></textarea></label>
            <label>Pengayaan<textarea v-model="form.enrichment" rows="4"></textarea></label>
            <label>Remedial<textarea v-model="form.remedial" rows="4"></textarea></label>
          </div>

          <div v-else-if="activeTab==='reflection'" class="grid gap-4">
            <label>Refleksi Guru<textarea v-model="form.teacher_reflection" rows="6"></textarea></label>
            <label>Refleksi Peserta Didik<textarea v-model="form.student_reflection" rows="6"></textarea></label>
          </div>

          <div v-else class="space-y-3 rounded-xl border border-slate-200 p-5">
            <div class="border-b border-slate-200 pb-3 text-center"><h2 class="text-lg font-bold">{{ schoolName }}</h2><p>Modul Ajar · Kurikulum Merdeka</p><h3 class="mt-2 text-xl font-bold">{{ form.title || 'Modul Ajar' }}</h3></div>
            <h3 class="heading">Identitas</h3><p>{{ form.subject_name || 'Mata pelajaran belum diisi' }} · Fase {{ form.phase || '—' }} · {{ form.class_name || (form.grade ? `Kelas ${form.grade}` : 'Kelas —') }} · Semester {{ form.semester || '—' }}</p><p>Tahun Pelajaran {{ form.school_year || '—' }} · Penyusun {{ form.author_name || '—' }} · Alokasi {{ form.allocation_minutes || '—' }} menit</p>
            <p><strong>Elemen:</strong> {{ form.element_name || '—' }}</p><p class="whitespace-pre-wrap"><strong>CP:</strong> {{ form.learning_outcome || '—' }}</p>
            <h3 class="heading">Kompetensi Awal</h3><p class="whitespace-pre-wrap">{{ form.initial_competencies || '—' }}</p>
            <h3 class="heading">Diagnosa Awal</h3><p v-for="(row,index) in form.diagnoses" :key="index" class="whitespace-pre-wrap">{{ index+1 }}. {{ row.diagnosis_type==='non_kognitif'?'Non-Kognitif':'Kognitif' }} · {{ row.question }} · {{ row.indicator }}<span v-if="row.choices?.length"> · Pilihan: {{ Array.isArray(row.choices)?row.choices.join(' / '):row.choices }}</span><span v-if="row.form_type==='pilihan_ganda' && row.answer_key"> · Kunci: {{ row.answer_key }}</span></p>
            <h3 class="heading">ATP</h3><p v-for="(row,index) in form.atp" :key="index">{{ index+1 }}. {{ row.description }}</p>
            <h3 class="heading">TP dan KKTP</h3><div v-for="(tp,index) in form.objectives" :key="index"><p class="whitespace-pre-wrap font-semibold">{{ tp.code }} · {{ tp.objective }}</p><p v-for="(item,k) in tp.criteria" :key="k" class="ml-4 text-sm">{{ item.criterion }} · {{ item.indicator }} · {{ item.predicate }} · {{ item.score_range }}</p></div>
            <h3 class="heading">Kegiatan Pembelajaran</h3><p v-for="item in activitySections" :key="item.key" class="whitespace-pre-wrap"><strong>{{ item.label }}:</strong> {{ form.learning_activities[item.key] || '—' }}</p>
            <h3 class="heading">Asesmen</h3><p v-for="item in assessmentSections" :key="item.key" class="whitespace-pre-wrap"><strong>{{ item.label }}:</strong> {{ form.assessments[item.key] || '—' }}</p>
            <h3 class="heading">Pengayaan, Remedial, dan Refleksi</h3><p class="whitespace-pre-wrap"><strong>Pengayaan:</strong> {{ form.enrichment || '—' }}</p><p class="whitespace-pre-wrap"><strong>Remedial:</strong> {{ form.remedial || '—' }}</p><p class="whitespace-pre-wrap"><strong>Refleksi guru:</strong> {{ form.teacher_reflection || '—' }}</p><p class="whitespace-pre-wrap"><strong>Refleksi peserta didik:</strong> {{ form.student_reflection || '—' }}</p>
          </div>

          <div class="flex justify-between gap-2 border-t border-slate-200 pt-3"><button class="btn-alt" :disabled="currentTabIndex<=0" @click="activeTab=tabs[currentTabIndex-1].key">Sebelumnya</button><button class="btn-alt" :disabled="currentTabIndex>=tabs.length-1" @click="activeTab=tabs[currentTabIndex+1].key">Berikutnya</button></div>
        </section>
      </template>

      <section v-else class="panel space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="heading">Modul Ajar</h2><p class="text-sm text-slate-600">Setiap bab sudah dibuatkan draf otomatis berisi TP, IKTP bertingkat, KKTP, dan asesmen tiap IKTP. Sesuaikan draf saat menetapkan jadwal KBM.</p></div><div class="flex flex-wrap gap-2"><button v-if="materialsMissingDraft" class="btn-alt" :disabled="busy" @click="run(()=>generateDrafts())">Buat draf untuk {{ materialsMissingDraft }} bab</button><button class="btn" :disabled="busy" @click="createDocument">Buat Modul Ajar</button></div></div>
        <div v-if="catalog.documents.length" class="flex flex-wrap gap-3"><label class="min-w-40">Kelas<select v-model="docFilter.grade"><option value="">Semua kelas</option><option v-for="g in documentGrades" :key="g" :value="g">{{ Number(g)===13 ? 'Kelas khusus' : 'Kelas '+g }}</option></select></label><label class="min-w-60 flex-1">Cari<input v-model="docFilter.search" placeholder="Judul bab atau kelas"></label></div>
        <p v-if="!catalog.documents.length" class="rounded-xl bg-slate-50 p-4 text-sm">Belum ada Modul Ajar. Gunakan tombol “Buat Modul Ajar” untuk memulai.</p>
        <div class="grid gap-3 md:grid-cols-2">
          <article v-for="row in visibleDocuments" :key="row.id" class="rounded-xl border border-slate-200 p-4">
            <h3 class="font-semibold">{{ documentTitle(row) }}</h3><p class="mt-1 text-sm text-slate-600">{{ row.subject_name || 'Mapel belum diisi' }} · Fase {{ row.phase || '—' }} · Kelas {{ row.class_name || row.grade || '—' }} · Semester {{ row.semester || '—' }}</p>
            <p class="mt-1 text-xs text-slate-500">Diperbarui {{ formatDate(row.updated_at) }} · <span :class="row.status==='final'?'text-emerald-700':'text-amber-700'">{{ statusLabel(row.status) }}</span> · {{ row.objectives?.length || 0 }} TP</p>
            <div class="mt-3 flex gap-2"><button class="btn-alt" @click="editDocument(row)">Buka / Edit</button><button class="btn-alt" @click="editDocument(row); exportPdf()">Cetak PDF</button><button class="btn-alt" @click="removeDocument(row)">Hapus</button></div>
          </article>
        </div>
      </section>
    </template>

    <section v-else class="space-y-4">
      <div class="flex flex-wrap gap-2"><button class="btn-alt" :class="libraryPanel==='master'?'border-pine! bg-pine! text-white!':''" @click="libraryPanel='master'">Master Kurikulum dan ATP</button><button class="btn-alt" :class="libraryPanel==='objectives'?'border-pine! bg-pine! text-white!':''" @click="libraryPanel='objectives'">Referensi TP dan KKTP</button></div>
      <CurriculumMaster v-if="libraryPanel==='master'" :key="libraryPanel" />
      <Curriculum v-else :key="libraryPanel" section="objectives" />
    </section>
  </section>
</template>
