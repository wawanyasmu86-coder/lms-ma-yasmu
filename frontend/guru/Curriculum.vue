<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { call } from './store.js';
import { currentMastery, defaultCriterion, indicatorStates, statusLabels, types } from '../src/assessment.js';
import { diagnosis, differentiation, latestDiagnostics, profileFields } from '../src/interventions.js';
import DiagnosticCharts from '../src/DiagnosticCharts.vue';
import DevelopmentCharts from '../src/DevelopmentCharts.vue';
import { questionTemplateRows } from './question-template.js';
import { downloadCsv, importRows, questionRows, resultRows } from './imports.js';

const props = defineProps({section:String,initialStudentId:String,initialAttemptId:String,feedbackMode:Boolean});
const emit = defineEmits(['navigate']);
const catalog = ref({modules:[],materials:[],objectives:[],indicators:[],assessments:[],classes:[],verbs:[]});
const journal = ref({students:[],series:[],attempts:[],notes:[],reflections:[],profiles:[],evidence:[],revisions:[]});
const materialId = ref('');
const studentId = ref('');
const group = ref('all');
const error = ref('');
const info = ref('');
const busy = ref(false);
const objective = ref(null);
const indicatorEdit = ref({});
const assessment = ref(null);
const questions = ref([]);
const manual = ref({});
const feedbackByAttempt = ref({});
const note = ref({kind:'komentar',body:'',objective_id:'',indicator_id:'',status:'belum_dinilai'});
const evidenceDraft = ref({source_type:'teacher_observation',dimension:'participation',value:'',notes:'',observed_at:''});
const evidenceDimensions = [
    {key:'readiness',label:'Kesiapan belajar',domain:'non_academic'},
    {key:'interest',label:'Minat/topik yang disampaikan siswa',domain:'non_academic'},
    {key:'study_habits',label:'Kebiasaan belajar',domain:'non_academic'},
    {key:'participation',label:'Partisipasi',domain:'non_academic'},
    {key:'digital_access',label:'Akses perangkat/internet',domain:'non_academic'},
    {key:'barrier',label:'Kendala yang terlihat atau disampaikan',domain:'non_academic'},
    {key:'activity_preference',label:'Pilihan kegiatan',domain:'non_academic'},
    {key:'support_need',label:'Dukungan yang diminta/dicoba',domain:'non_academic'},
    {key:'prerequisite_knowledge',label:'Pengetahuan prasyarat',domain:'academic'},
    {key:'literacy',label:'Literasi terkait materi',domain:'academic'},
    {key:'numeracy',label:'Numerasi terkait materi',domain:'academic'},
    {key:'conceptual_understanding',label:'Pemahaman konsep',domain:'academic'},
    {key:'analysis',label:'Penalaran/analisis',domain:'academic'},
    {key:'identified_difficulty',label:'Kesulitan pada tugas tertentu',domain:'academic'},
];
const resultFile = ref(null);
const resultFileInput = ref(null);
const resultPreviewData = ref([]);
const resultPreview = ref(null);
const importProgress = ref({total:0,completed:0,batch:0,batches:0,failed:false});
const keyword = ref('');
const domain = ref('');
const level = ref('');
const publicationModal = ref(null);
const publicationForm = ref({class_ids:[],student_ids:[],all_students:true,publish_date:'',due_date:'',auto_score:true});
const kkoRows = computed(()=> (catalog.value.kko || []).filter(row=>
    (!domain.value || row.domain===domain.value) && (!level.value || row.level===level.value)
    && row.verb.toLocaleLowerCase('id').includes(keyword.value.trim().toLocaleLowerCase('id'))));
const kkoLevels = computed(()=>[...new Set((catalog.value.kko || []).filter(row=>!domain.value || row.domain===domain.value).map(row=>row.level))]);
const currentDiagnosis = computed(()=>latestDiagnostics(chartRows.value));
const needRemedial = computed(()=>currentMastery(chartRows.value).filter(tp=>tp.status==='belum_tuntas'));
const completedStudents = computed(()=>{
    const totals = new Map();
    for (const tp of currentMastery(chartRows.value)) {
        if (!totals.has(tp.student_id)) totals.set(tp.student_id,[]);
        totals.get(tp.student_id).push(tp.status);
    }
    return [...totals.values()].filter(items=>items.every(status=>status==='tuntas')).length;
});
const latestProfile = computed(()=>journal.value.evidence?.find(row=>row.source_type==='student_self_report')?.value
    || journal.value.profiles?.[0]?.responses);
const bestStudents = computed(()=>{
    const scores = new Map();
    for (const row of currentMastery(chartRows.value)) {
        if (row.percent == null) continue;
        if (!scores.has(row.student_id)) scores.set(row.student_id,[]);
        scores.get(row.student_id).push(row.percent);
    }
    return [...scores].map(([id,values])=>({id,mean:Math.round(values.reduce((a,b)=>a+b,0)/values.length*10)/10}))
        .sort((a,b)=>b.mean-a.mean).slice(0,5);
});
const studentName = id=>journal.value.students.find(s=>String(s.id)===String(id))?.name || 'Siswa';
const templateTpId = ref('');
const templateObjective = computed(()=>objectives.value.find(tp=>tp.id===templateTpId.value) || objectives.value[0]);
const templateIndicator = computed(()=>templateObjective.value ? indicatorsFor(templateObjective.value.id)[0]?.id || '' : '');
const needsTemplateIndicator = computed(()=>['diagnostik','remedial'].includes(assessment.value?.type));
const labelType = type=>({diagnostik:'Diagnosa awal',formatif:'Formatif',sumatif:'Sumatif',remedial:'Tes remedial'}[type]);
const material = computed(()=>catalog.value.materials.find(row=>row.id===materialId.value));
const objectives = computed(()=>catalog.value.objectives.filter(row=>row.material_id===materialId.value));
const assessments = computed(()=>catalog.value.assessments.filter(row=>row.material_id===materialId.value && !row.archived_at));
const classChoices = computed(()=>catalog.value.classes.filter(row=>Number(row.grade)===Number(material.value?.grade)));
const journalStudents = computed(()=>journal.value.students);
const publicationStudents = computed(()=>catalog.value.students.filter(row=>publicationForm.value.class_ids.includes(row.classroom_id)));
const assessmentPublications = computed(()=>catalog.value.publications.filter(row=>row.assessment_id===material.value?.id));
const activeAssessmentPublications = computed(()=>catalog.value.publications.filter(row=>assessments.value.some(a=>a.id===row.assessment_id)));
const monitoringForAssessment = id=>catalog.value.publications.filter(row=>row.assessment_id===id);
const student = computed(()=>journalStudents.value.find(row=>String(row.id)===String(studentId.value)));
const groups = computed(()=>{
    const choices = new Map();
    for (const row of journal.value.series) {
        choices.set('class:'+row.class_id,row.class_name);
        choices.set('cohort:'+row.cohort_id,row.cohort_name);
    }
    return [...choices];
});
const chartRows = computed(()=>journal.value.series.filter(row=>{
    if (studentId.value) return String(row.student_id)===String(studentId.value);
    if (group.value==='all') return true;
    return group.value==='class:'+row.class_id || group.value==='cohort:'+row.cohort_id;
}));
const mastery = computed(()=>{
    const records = new Map(currentMastery(chartRows.value).map(tp=>[tp.id,tp]));
    for (const tp of journal.value.objectives || []) {
        if (!records.has(tp.id)) records.set(tp.id,{...tp,status:'belum_dinilai'});
    }
    return [...records.values()];
});
const journalIndicators = computed(()=>{
    const items = new Map((journal.value.indicators || []).map(i=>[i.id,i]));
    for (const row of journal.value.attempts) for (const i of row.result.indicators) if (!items.has(i.id)) items.set(i.id,i);
    return [...items.values()];
});
const indicatorsState = computed(()=>indicatorStates(chartRows.value,journal.value.notes));
const indicatorsFor = id=>catalog.value.indicators.filter(i=>i.objective_id===id);
const date = value=>value ? new Date(value).toLocaleString('id-ID') : '';
const evidenceSourceLabel = source=>({student_self_report:'Laporan siswa',diagnostic_assessment:'Hasil asesmen diagnostik',assessment_result:'Hasil asesmen',teacher_observation:'Observasi guru',teacher_interpretation:'Interpretasi guru'}[source] || source);
const evidenceDimensionLabel = key=>evidenceDimensions.find(row=>row.key===key)?.label || key;
const profileEntryLabels = {interest:'Minat/topik yang disampaikan siswa',support_request:'Dukungan yang diminta siswa',
    motivation:'Motivasi (jawaban format sebelumnya)',preference:'Pilihan kegiatan (jawaban format sebelumnya)',
    independence:'Kemandirian (jawaban format sebelumnya)',confidence:'Kepercayaan diri (jawaban format sebelumnya)',
    support:'Dukungan lingkungan (jawaban format sebelumnya)'};
const profileEntries = value=>Object.entries(value || {}).filter(([key,item])=>key!=='schema_version' && item!==null && item!=='')
    .map(([key,item])=>({label:profileFields[key]?.[0] || profileEntryLabels[key] || key.replaceAll('_',' '),value:item}));
const endpoint = path=>'curriculum/'+path;
const lessonTitle = id=>catalog.value.materials.find(m=>m.id===id)?.title || 'Materi';
const scoreText = value=>value === null || value === undefined ? '—' : value+'%';
const localDateTime = value=>{
    const date=value ? new Date(value) : new Date();
    return new Date(date.getTime()-date.getTimezoneOffset()*60000).toISOString().slice(0,16);
};

async function run(task, success='') {
    if (busy.value) return;
    busy.value=true; error.value=''; info.value='';
    try { await task(); if (success) info.value=success; }
    catch (e) { error.value=e.message; }
    finally { busy.value=false; }
}
async function loadCatalog() {
    catalog.value=await call('curriculum');
    if (!materialId.value) materialId.value=catalog.value.materials[0]?.id || '';
}
async function loadJournal() {
    journal.value=await call(endpoint('journal')+(studentId.value?'?student_id='+studentId.value:''));
    manual.value=Object.fromEntries(journal.value.attempts.map(a=>[a.id,{...a.manual_marks}]));
}
let monitoringTimer=null;
onMounted(()=>run(async()=>{
    if (props.initialStudentId) studentId.value=String(props.initialStudentId);
    if (props.feedbackMode) note.value={...note.value,kind:'komentar'};
    await loadCatalog();
    if (props.section==='journal' || props.section==='assessments') await loadJournal();
    if (props.section==='assessments') monitoringTimer=window.setInterval(()=>{
        if (busy.value || assessment.value || publicationModal.value) return;
        run(async()=>{await loadCatalog();await loadJournal();});
    },15000);
    if (props.initialAttemptId) {
        await nextTick();
        document.getElementById((props.feedbackMode?'feedback-':'attempt-')+props.initialAttemptId)?.scrollIntoView({behavior:'smooth',block:'center'});
    }
}));
onUnmounted(()=>{if(monitoringTimer)window.clearInterval(monitoringTimer);});
function chooseMaterial() { objective.value=null; assessment.value=null; questions.value=[]; }
function editObjective(row) {
    objective.value=row ? {...structuredClone(JSON.parse(JSON.stringify(row))),generate:false,criterion:{...defaultCriterion(),...row.criterion,labels:{...defaultCriterion().labels,...row.criterion.labels}}} :
        {material_id:materialId.value,code:'',name:'',description:'',topic:'',kko:catalog.value.verbs[0],criterion:defaultCriterion(),generate:true};
}
function saveObjective() {
    run(async()=>{
        const row=objective.value;
        await call(endpoint('objectives'+(row.id?'/'+row.id:'')),row.id?'PUT':'POST',row);
        objective.value=null; await loadCatalog();
    },'TP dan KKTP disimpan.');
}
function archive(path) {
    if (!confirm('Arsipkan data ini? Riwayat asesmen yang sudah terbit tetap tersimpan.')) return;
    run(async()=>{await call(endpoint(path),'DELETE');await loadCatalog();},'Data diarsipkan.');
}
function saveIndicator(tp,i) {
    const id=i?.id;
    const key=id || tp.id;
    run(async()=>{
        await call(endpoint('objectives/'+tp.id+'/indicators'+(id?'/'+id:'')),id?'PUT':'POST',
            {description:indicatorEdit.value[key] ?? i?.description});
        delete indicatorEdit.value[key]; await loadCatalog();
    },'IKTP disimpan.');
}
function editAssessment(row) {
    assessment.value=row ? {id:row.id,material_id:row.material_id,classroom_id:row.classroom_id ?? '',type:row.type,
        title:row.title,meeting:row.meeting,target_student_id:row.target_student_id ?? '',question_count:row.definition.question_count,
        override:!!row.definition.criterion,criterion:row.definition.criterion || defaultCriterion()}
        : {material_id:materialId.value,classroom_id:'',type:'formatif',title:'',meeting:1,target_student_id:'',question_count:0,override:false,criterion:defaultCriterion()};
    questions.value=row ? JSON.parse(JSON.stringify(row.definition.questions)).map(q=>({difficulty:'sedang',...q})) : [];
}
function addQuestion() {
    questions.value.push({type:'multiple',objective_id:objectives.value[0]?.id || '',indicator_id:null,prompt:'',weight:1,
        difficulty:'sedang',options:['',''],key:0,left:['',''],right:['','']});
    assessment.value.question_count=questions.value.length;
}
function changeType(question) {
    question.key=({multiple:0,boolean:true,short:[''],match:[0,1],essay:null})[question.type];
    if (question.type==='multiple') question.options=['',''];
    if (question.type==='match') { question.left=['','']; question.right=['','']; }
}
function saveAssessment(openPublish = false) {
    run(async()=>{
        const row=assessment.value;
        if (!String(row.title || '').trim()) {
            const label={diagnostik:'Asesmen awal',formatif:'Formatif',sumatif:'Sumatif',remedial:'Remedial'}[row.type] || 'Asesmen';
            row.title=`${label} · ${material.value?.title || 'Materi'}`.slice(0,255);
        }
        if (!questions.value.length) throw new Error('Tambahkan soal dulu (ketik manual atau Impor soal) sebelum menyimpan.');
        row.question_count=questions.value.length;
        const body={...row,publish:false,criterion:row.type!=='remedial' && row.override?row.criterion:null,classroom_id:row.classroom_id || null,
            meeting:row.type==='formatif'?row.meeting:null,target_student_id:row.type==='remedial' ? row.target_student_id || null : null,questions:questions.value};
        const saved=await call(endpoint('assessments'+(row.id?'/'+row.id:'')),row.id?'PUT':'POST',body);
        assessment.value=null; questions.value=[]; await loadCatalog();
        if (openPublish) openPublication(saved);
    },openPublish?'Draf tersimpan. Pilih kelas dan jadwal publikasi.':'Draf asesmen disimpan.');
}
function openPublication(row) {
    const remedialStudent=Number(row.target_student_id || 0);
    const validClasses=classChoices.value;
    const classId=Number(row.classroom_id || catalog.value.students.find(s=>s.id===remedialStudent)?.classroom_id || 0);
    publicationModal.value={assessment_id:row.id,title:row.title,mode:'publish',remedial:row.type==='remedial'};
    publicationForm.value={class_ids:classId?[classId]:validClasses.map(item=>item.id),
        student_ids:remedialStudent?[remedialStudent]:[],all_students:!remedialStudent,
        publish_date:localDateTime(),due_date:'',auto_score:true};
}
function openReschedule(row) {
    publicationModal.value={assessment_id:row.assessment_id,title:row.assessment,mode:'reschedule',batch_id:row.batch_id};
    publicationForm.value={class_ids:[],student_ids:[],all_students:true,
        publish_date:localDateTime(row.publish_date),due_date:localDateTime(row.due_date || '') || '',auto_score:!!row.auto_score};
}
function publishDialog() {
    const dialog=publicationModal.value;
    const form=publicationForm.value;
    if (dialog.mode==='publish' && !form.class_ids.length) throw new Error('Pilih sekurangnya satu kelas.');
    if (dialog.mode==='publish' && !form.all_students && !form.student_ids.length) throw new Error('Pilih siswa tujuan atau centang semua siswa.');
    run(async()=>{
        if (dialog.mode==='reschedule') {
            await call(endpoint('publications/'+dialog.batch_id),'PUT',{publish_date:form.publish_date,due_date:form.due_date || null,auto_score:form.auto_score});
        } else {
            const result=await call(endpoint('assessments/'+dialog.assessment_id+'/publish'),'POST',{
                class_ids:form.class_ids,student_ids:form.all_students?[]:form.student_ids,
                publish_date:form.publish_date,due_date:form.due_date || null,auto_score:form.auto_score,
            });
            info.value='Asesmen dipublikasikan ke '+result.count+' tujuan kelas atau siswa.';
        }
        publicationModal.value=null;
        await loadCatalog();
    },dialog.mode==='reschedule'?'Jadwal publikasi diperbarui.':'Asesmen dipublikasikan ke akun siswa.');
}
function closePublication(row) {
    if (!confirm('Tutup asesmen ini untuk seluruh siswa yang dituju?')) return;
    run(async()=>{await call(endpoint('publications/'+row.batch_id+'/close'),'POST');await loadCatalog();},'Asesmen ditutup.');
}
function questionImport(event) {
    const file=event.target.files[0]; event.target.value='';
    if (!file) return;
    run(async()=>{
        const incoming=questionRows(await importRows(file,'questions'),objectives.value)
            .map(q=>({...q,indicator_id:q.indicator_id || indicatorsFor(q.objective_id)[0]?.id || null}));
        if (incoming.length + questions.value.length > 100) throw new Error('Maksimal 100 soal.');
        questions.value.push(...incoming);
        assessment.value.question_count=questions.value.length;
    },'Soal diimpor. Periksa draf sebelum diterbitkan.');
}
function questionTemplate() {
    const objective = templateObjective.value;
    const type = assessment.value.type;
    const code = objective.code.replace(/[^a-z0-9._-]+/gi,'-');
    downloadCsv(`template-soal-${type}-tp-${code}.csv`,questionTemplateRows(type,objective,templateIndicator.value));
}
function selectResultFile(event) {
    const file=event.target.files?.[0] || null;
    resultFile.value=file;
    resultPreviewData.value=[];
    resultPreview.value=null;
    importProgress.value={total:0,completed:0,batch:0,batches:0,failed:false};
    if (!file) return;

    run(async()=>{
        const rows=resultRows(await importRows(file,'rows'));
        resultPreviewData.value=rows;
        resultPreview.value={
            records:rows.length,
            students:new Set(rows.map(row=>row.nisn || row.nis)).size,
            assessments:new Set(rows.map(row=>row.assessment_id)).size,
        };
    },'Validasi berkas selesai. Periksa ringkasan sebelum mengimpor.');
}
function importResult() {
    const rows=resultPreviewData.value;
    if (!rows.length) return;
    const batchSize=100;
    const batches=Math.ceil(rows.length/batchSize);
    importProgress.value={total:rows.length,completed:0,batch:0,batches,failed:false};

    run(async()=>{
        for (let offset=0; offset<rows.length; offset+=batchSize) {
            const batchNumber=Math.floor(offset/batchSize)+1;
            try {
                await call(endpoint('import-results'),'POST',{rows:rows.slice(offset,offset+batchSize)});
            } catch (error) {
                importProgress.value={...importProgress.value,batch:batchNumber,failed:true};
                throw error;
            }
            importProgress.value={...importProgress.value,batch:batchNumber,completed:Math.min(offset+batchSize,rows.length)};
        }

        info.value=rows.length+' hasil diproses. Pengiriman ulang aman karena ID hasil bersifat idempoten.';
        resultFile.value=null;
        resultPreview.value=null;
        resultPreviewData.value=[];
        if (resultFileInput.value) resultFileInput.value.value='';
    });
}
function saveNote() {
    run(async()=>{
        await call(endpoint('journal/'+studentId.value),'POST',{...note.value,indicator_id:note.value.indicator_id || null});
        note.value.body=''; await loadJournal();
    },'Catatan jurnal disimpan.');
}
function saveEvidence() {
    run(async()=>{
        if (!studentId.value) throw new Error('Pilih siswa terlebih dahulu.');
        await call(endpoint('profile-evidence/'+studentId.value),'POST',{...evidenceDraft.value,notes:evidenceDraft.value.notes || null,
            observed_at:evidenceDraft.value.observed_at || null});
        evidenceDraft.value={source_type:'teacher_observation',dimension:'participation',value:'',notes:'',observed_at:''};
        await loadJournal();
    },'Bukti belajar dicatat dengan sumber, waktu, dan nama pencatat.');
}
function saveAttemptFeedback(row) {
    run(async()=>{
        const body=(feedbackByAttempt.value[row.id] || '').trim();
        if (!body) throw new Error('Tulis umpan balik untuk siswa terlebih dahulu.');
        await call(endpoint('journal/'+studentId.value),'POST',{kind:'komentar',body:'Umpan balik asesmen "'+row.assessment.title+'": '+body});
        feedbackByAttempt.value[row.id]='';
        await loadJournal();
    },'Umpan balik tersimpan dan tampil di Portal Siswa.');
}
function saveMarks(row, publish = false) {
    run(async()=>{
        const marks=Object.fromEntries(Object.entries(manual.value[row.id]).map(([k,v])=>[k,v===''?null:v]));
        await call(endpoint('attempts/'+row.id),'PUT',{marks,publish});
        await loadJournal();
    },publish ? 'Nilai ditampilkan di Portal Siswa.' : 'Nilai uraian diperbarui.');
}
</script>

<template>
  <div class="space-y-4">
    <p v-if="error" class="notice" role="alert">{{ error }}</p>
    <p v-if="info" class="panel" role="status">{{ info }}</p>
    <p v-if="busy" class="loading-state" role="status" aria-live="polite">Memproses permintaan…</p>
    <section v-if="section==='kko'" class="panel space-y-3">
      <h2 class="heading">Bank Kata Kerja Operasional</h2>
      <p>Rujukan Daftar KKO Revisi 2. Pilih kata kerja saat membuat TP untuk memperoleh usulan IKTP yang dapat diedit.</p>
      <div class="grid gap-3 sm:grid-cols-3">
        <label>Cari kata kerja<input v-model="keyword" placeholder="Misalnya menjelaskan"></label>
        <label>Ranah<select v-model="domain" @change="level=''"><option value="">Semua ranah</option><option v-for="item in ['Kognitif','Afektif','Psikomotor']" :key="item">{{ item }}</option></select></label>
        <label>Level<select v-model="level"><option value="">Semua level</option><option v-for="item in kkoLevels" :key="item">{{ item }}</option></select></label>
      </div>
      <p v-if="!kkoRows.length">Kata kerja tidak ditemukan.</p>
      <ul class="grid gap-2 md:grid-cols-2"><li v-for="item in kkoRows" :key="item.level+item.verb" class="rounded border p-2">{{ item.verb }} · {{ item.domain }} {{ item.level }}</li></ul>
    </section>
    <template v-if="section==='objectives' || section==='assessments'">
      <section class="panel space-y-3">
        <h2 class="heading">{{ section==='objectives'?'TP, IKTP dan KKTP':'Diagnosa dan asesmen' }}</h2>
        <label v-if="catalog.materials.length" class="block">Materi<select v-model="materialId" required @change="chooseMaterial"><option v-for="m in catalog.materials" :key="m.id" :value="m.id">{{ m.title }} · Fase {{ m.phase }} · Kelas {{ m.grade }} · Semester {{ m.semester }}</option></select></label>
        <p v-if="!material && !busy" role="status">{{ catalog.materials.length ? 'Pilih materi untuk melanjutkan.' : 'Belum ada materi pada tingkat kelas yang Anda ampu. Buat materi baru atau pilih modul terlebih dahulu.' }}</p>
        <div v-if="!catalog.materials.length && !busy" class="flex flex-wrap gap-2">
          <button class="btn" @click="emit('navigate',catalog.modules.length?'materials':'modules',{create:true})">{{ catalog.modules.length?'Buat Materi Baru':'Buat Modul Baru' }}</button>
          <button class="btn-alt" @click="emit('navigate','modules')">Pilih Modul</button>
        </div>
      </section>
    </template>

    <template v-if="section==='objectives' && material">
      <section class="panel space-y-3">
        <button class="btn" @click="editObjective()">Tambah TP</button>
        <form v-if="objective" class="grid gap-3 sm:grid-cols-2" @submit.prevent="saveObjective">
          <label>Kode TP<input v-model="objective.code" required maxlength="40"></label>
          <label>Nama TP<input v-model="objective.name" required maxlength="255"></label>
          <label>Deskripsi<textarea v-model="objective.description" required></textarea></label>
          <label>Topik untuk IKTP<input v-model="objective.topic" required maxlength="180"></label>
          <label>KKO<select v-model="objective.kko"><option v-for="verb in catalog.verbs" :key="verb">{{ verb }}</option></select></label>
          <label>Dasar KKTP<select v-model="objective.criterion.mode"><option value="percent">Persentase</option><option value="score">Skor mentah</option></select></label>
          <label>Ambang ketuntasan<input v-model.number="objective.criterion.minimum" type="number" min="0" :max="objective.criterion.mode==='percent'?100:10000" step="0.01" required></label>
          <label>Ambang predikat sangat baik (%)<input v-model.number="objective.criterion.excellent" type="number" min="0" max="100" step="0.01" required></label>
          <label v-for="[key,label] in [['below','Predikat belum tuntas'],['pass','Predikat tuntas'],['excellent','Predikat sangat baik']]" :key="key">{{ label }}<input v-model="objective.criterion.labels[key]" required maxlength="60"></label>
          <label v-if="objective.id"><input v-model="objective.generate" type="checkbox"> Tambahkan usulan IKTP dari bank KKO</label>
          <div class="flex gap-2 sm:col-span-2"><button class="btn" :disabled="busy">Simpan TP</button><button type="button" class="btn-alt" @click="objective=null">Batal</button></div>
        </form>
      </section>
      <section v-for="tp in objectives" :key="tp.id" class="panel space-y-3">
        <div class="flex flex-wrap items-start justify-between gap-2"><div><h3 class="font-bold">{{ tp.code }} · {{ tp.name }}</h3><p>{{ tp.description }}</p><p class="text-sm">{{ tp.kko }} · KKTP {{ tp.criterion.minimum }}{{ tp.criterion.mode==='percent'?'%':' poin' }}</p></div>
          <div class="flex gap-2"><button class="btn-alt" @click="editObjective(tp)">Edit TP</button><button class="btn-alt" :disabled="busy" @click="archive('objectives/'+tp.id)">Arsipkan TP</button></div></div>
        <h4 class="font-semibold">Indikator ketercapaian</h4>
        <form v-for="i in indicatorsFor(tp.id)" :key="i.id" class="flex flex-wrap gap-2" @submit.prevent="saveIndicator(tp,i)">
          <input class="grow" :value="indicatorEdit[i.id] ?? i.description" aria-label="Deskripsi IKTP" maxlength="500" required @input="indicatorEdit[i.id]=$event.target.value">
          <button class="btn-alt" :disabled="busy">Simpan</button><button class="btn-alt" type="button" :disabled="busy" @click="archive('objectives/'+tp.id+'/indicators/'+i.id)">Hapus</button>
        </form>
        <form class="flex flex-wrap gap-2" @submit.prevent="saveIndicator(tp)">
          <input v-model="indicatorEdit[tp.id]" aria-label="Indikator baru" placeholder="Tambahkan indikator" maxlength="500" required><button class="btn" :disabled="busy">Tambah IKTP</button>
        </form>
      </section>
    </template>

    <template v-if="section==='assessments' && material">
      <section class="panel space-y-3">
        <button class="btn" :disabled="!objectives.length" @click="editAssessment()">Buat asesmen</button>
        <p v-if="!objectives.length">Buat TP dan KKTP pada materi ini sebelum menyusun asesmen.</p>
        <div v-for="a in assessments" :key="a.id" class="flex flex-wrap items-center justify-between gap-2 border-t pt-2">
          <div><strong>{{ a.title }}</strong><p class="text-sm">{{ labelType(a.type) }} · {{ a.definition.question_count }} soal · {{ a.published_at?'Terbit':'Draf' }}</p></div>
          <div class="flex gap-2"><button v-if="!a.published_at" class="btn-alt" @click="editAssessment(a)">Edit draf</button>
            <button v-if="a.published_at" class="btn" :disabled="busy" @click="openPublication(a)">Bagikan ke Siswa</button>
            <button class="btn-alt" :disabled="busy" @click="archive('assessments/'+a.id)">Arsipkan</button></div>
          <div v-for="p in monitoringForAssessment(a.id)" :key="p.batch_id" class="w-full rounded-lg border bg-paper p-3">
            <strong>Distribusi {{ p.status==='active'?'Aktif':p.status==='published'?'Terjadwal':p.status==='closed'?'Ditutup':'Diarsipkan' }}</strong>
            <p>{{ p.material }} · Target {{ p.target }} siswa · Mulai {{ date(p.publish_date) }}<span v-if="p.due_date"> · Berakhir {{ date(p.due_date) }}</span></p>
            <p>Dibuka {{ p.opened }} · Sudah mengerjakan {{ p.submitted }} · Belum mengerjakan {{ p.unstarted }} · Sudah dinilai {{ p.graded }} · Menunggu penilaian {{ p.pending }}</p>
            <div class="flex flex-wrap gap-2 pt-2">
              <button v-if="p.pending" class="btn-alt" @click="(()=>{const row=p.details.find(item=>item.status==='Menunggu penilaian');if(row)emit('navigate','journal',{studentId:String(row.student_id),attemptId:row.attempt_id})})()">Nilai ({{ p.pending }})</button>
              <button v-if="p.submitted===0 && ['published','active'].includes(p.status)" class="btn-alt" :disabled="busy" @click="openReschedule(p)">Ubah Jadwal</button>
              <button v-if="['published','active'].includes(p.status)" class="btn-alt" :disabled="busy" @click="closePublication(p)">Tutup Asesmen</button>
            </div>
            <details class="mt-2"><summary class="cursor-pointer">Lihat Detail</summary>
              <p v-for="row in p.details" :key="row.student_id" class="border-t py-1">{{ row.name }} · {{ row.classroom }} · {{ row.status }}<span v-if="row.score!==null"> · Nilai {{ row.score }}%</span></p>
              <p v-if="!p.details.length" class="pt-2">Belum ada siswa aktif dalam target distribusi ini.</p>
            </details>
          </div>
        </div>
      </section>
      <section v-if="assessment" class="panel space-y-3">
        <div class="grid gap-3 sm:grid-cols-2">
          <label>Judul<input v-model="assessment.title" placeholder="Boleh dikosongkan, terisi otomatis"></label>
          <label>Jenis<select v-model="assessment.type"><option value="formatif">Formatif</option><option value="sumatif">Sumatif</option><option value="diagnostik">Diagnosa awal</option><option value="remedial">Tes remedial</option></select></label>
          <label v-if="assessment.type==='remedial'">Siswa sasaran<select v-model="assessment.target_student_id"><option value="">Pilih siswa</option><option v-for="s in journalStudents.filter(s=>Number(s.grade)===Number(material.grade) && (!assessment.classroom_id || Number(s.classroom_id)===Number(assessment.classroom_id)))" :key="s.id" :value="s.id">{{ s.name }} · {{ s.classroom }}</option></select></label>
          <label v-if="assessment.type==='formatif'">Pertemuan ke<input v-model.number="assessment.meeting" type="number" min="1" max="500"></label>
          <label>Kelas draf (opsional; target dipilih saat publikasi)<select v-model="assessment.classroom_id"><option value="">Pilih saat publikasi</option><option v-for="row in classChoices" :key="row.id" :value="row.id">{{ row.name }}</option></select></label>
          <label>Jumlah soal<input v-model.number="assessment.question_count" type="number" min="1" max="100"></label>
          <p v-if="assessment.type==='remedial'">Tes menggunakan KKTP sumatif untuk TP siswa yang dipilih.</p>
          <label v-else><input v-model="assessment.override" type="checkbox"> Gunakan KKTP khusus asesmen</label>
          <template v-if="assessment.type!=='remedial' && assessment.override">
            <label>Dasar KKTP<select v-model="assessment.criterion.mode"><option value="percent">Persentase</option><option value="score">Skor mentah</option></select></label>
            <label>Ambang<input v-model.number="assessment.criterion.minimum" type="number" min="0" step="0.01"></label>
            <label>Ambang sangat baik (%)<input v-model.number="assessment.criterion.excellent" type="number" min="0" max="100" step="0.01"></label>
          </template>
        </div>
        <div class="flex flex-wrap gap-2"><button class="btn-alt" @click="addQuestion">Tambah soal</button><label>TP untuk template<select :value="templateObjective?.id" @change="templateTpId=$event.target.value"><option v-for="tp in objectives" :key="tp.id" :value="tp.id">{{ tp.code }} · {{ tp.name }}</option></select></label>
          <button class="btn-alt" :disabled="!templateObjective || (needsTemplateIndicator && !templateIndicator)" @click="questionTemplate">Unduh template {{ labelType(assessment.type) }} (CSV)</button>
          <label>Impor soal<input type="file" accept=".csv,.xlsx,.json" @change="questionImport"></label></div>
        <p v-if="needsTemplateIndicator && !templateIndicator" class="text-sm">Tambahkan IKTP pada TP terpilih untuk mengunduh template {{ labelType(assessment.type) }}.</p>
        <p v-else class="text-sm">Isi template (bisa dibuka di Excel): satu baris satu soal, pilihan di kolom pilihan_a–pilihan_e, kunci berupa huruf (A/B/C) atau Benar/Salah, lalu unggah melalui Impor soal. IKTP terisi otomatis dari TP. Untuk sumatif dan remedial, gunakan satu TP per paket.</p>
        <details v-for="(q,index) in questions" :key="index" class="space-y-2 rounded-lg border p-3">
          <summary class="cursor-pointer font-bold">{{ index+1 }}. {{ q.prompt || types[q.type] }}</summary>
          <div class="grid gap-2 sm:grid-cols-2">
            <label>Tipe soal<select v-model="q.type" @change="changeType(q)"><option v-for="(name,key) in types" :key="key" :value="key">{{ name }}</option></select></label>
            <label>Tingkat kesulitan<select v-model="q.difficulty"><option value="mudah">Mudah</option><option value="sedang">Sedang</option><option value="sulit">Sulit</option></select></label>
            <label>Bobot<input v-model.number="q.weight" type="number" min="0.01" max="100" step="0.01"></label>
            <label>TP<select v-model="q.objective_id" @change="q.indicator_id=null"><option v-for="tp in objectives" :key="tp.id" :value="tp.id">{{ tp.code }} · {{ tp.name }}</option></select></label>
            <label>IKTP (opsional)<select v-model="q.indicator_id"><option :value="null">Tanpa indikator</option><option v-for="i in indicatorsFor(q.objective_id)" :key="i.id" :value="i.id">{{ i.description }}</option></select></label>
            <label class="sm:col-span-2">Soal<textarea v-model="q.prompt"></textarea></label>
            <template v-if="q.type==='multiple'">
              <label>Pilihan per baris<textarea :value="q.options?.join('\n')" @input="q.options=$event.target.value.split('\n')"></textarea></label>
              <label>Kunci jawaban<select v-model.number="q.key"><option v-for="(option,optionIndex) in (q.options || [])" :key="optionIndex" :value="optionIndex">{{ String.fromCharCode(65+optionIndex) }}. {{ option || '(pilihan kosong)' }}</option></select></label>
            </template>
            <label v-if="q.type==='boolean'">Kunci<select v-model="q.key"><option :value="true">Benar</option><option :value="false">Salah</option></select></label>
            <label v-if="q.type==='short'">Jawaban yang diterima, satu per baris<textarea :value="q.key?.join('\n')" @input="q.key=$event.target.value.split('\n')"></textarea></label>
            <template v-if="q.type==='match'">
              <label>Daftar kiri, satu per baris<textarea :value="q.left?.join('\n')" @input="q.left=$event.target.value.split('\n')"></textarea></label>
              <label>Daftar kanan, satu per baris<textarea :value="q.right?.join('\n')" @input="q.right=$event.target.value.split('\n')"></textarea></label>
              <label>Indeks kanan per baris kiri (mulai dari 0), pisahkan koma<input :value="q.key?.join(',')" @input="q.key=$event.target.value.split(',').map(x=>x.trim()===''?null:Number(x))"></label>
            </template>
          </div>
          <button class="btn-alt" @click="questions.splice(index,1);assessment.question_count=questions.length">Hapus soal</button>
        </details>
        <div class="flex flex-wrap gap-2"><button class="btn-alt" :disabled="busy" @click="saveAssessment(false)">Simpan draf</button><button class="btn" :disabled="busy" @click="saveAssessment(true)">Simpan dan Publikasikan</button><button class="btn-alt" @click="assessment=null">Batal</button></div>
      </section>
    </template>

    <section v-if="section==='import'" class="panel space-y-3">
      <h2 class="heading">Impor hasil asesmen</h2>
      <p>Gunakan JSON dari APK, atau XLSX/CSV dengan kolom id, school, assessment_id, nis, nisn, name, material_id, objective_codes, answers, completed_objectives. Isi tiga kolom terakhir dengan JSON. Simpan NIS/NISN sebagai teks.</p>
      <label>File hasil<input ref="resultFileInput" type="file" accept=".csv,.xlsx,.json" @change="selectResultFile"></label>
      <p v-if="resultPreview" class="notice" role="status">
        Validasi berhasil: {{ resultPreview.records }} record · {{ resultPreview.students }} siswa · {{ resultPreview.assessments }} asesmen.
        JSON, kolom wajib, format NISN, dan ID ganda sudah diperiksa.
      </p>
      <div v-if="importProgress.total" class="space-y-2" aria-live="polite">
        <div class="flex flex-wrap justify-between gap-2 text-sm">
          <span>{{ importProgress.failed ? 'Pengiriman berhenti pada batch '+importProgress.batch : 'Batch '+importProgress.batch+' dari '+importProgress.batches }}</span>
          <span>{{ importProgress.completed }} / {{ importProgress.total }} record · {{ Math.floor(importProgress.completed/importProgress.total*100) }}%</span>
        </div>
        <progress class="w-full" :value="importProgress.completed" :max="importProgress.total">{{ Math.floor(importProgress.completed/importProgress.total*100) }}%</progress>
        <p v-if="importProgress.failed" class="notice" role="alert">
          {{ importProgress.completed }} record pada batch yang berhasil sudah tersimpan. Perbaiki penyebab error lalu ulangi impor; hasil yang sudah tersimpan aman dikirim ulang.
        </p>
      </div>
      <button class="btn" :disabled="busy || !resultPreviewData.length" @click="importResult">{{ importProgress.failed ? 'Ulangi impor' : 'Impor hasil' }}</button>
    </section>

    <template v-if="section==='journal'">
      <section class="panel space-y-3">
        <h2 class="heading">Jurnal perkembangan belajar</h2>
        <div class="grid gap-3 sm:grid-cols-2">
          <label>Siswa<select v-model="studentId" @change="run(loadJournal)"><option value="">Ringkasan semua siswa</option><option v-for="s in journalStudents" :key="s.id" :value="s.id">{{ s.name }} · {{ s.classroom }}</option></select></label>
          <label v-if="!studentId">Kelompok grafik<select v-model="group"><option value="all">Semua kelas dan angkatan</option><option v-for="[key,name] in groups" :key="key" :value="key">{{ name }}</option></select></label>
        </div>
      </section>
      <section class="panel space-y-3">
        <h3 class="font-bold">Analitik dan daftar remedial</h3>
        <p>Siswa tuntas pada seluruh TP yang sudah dinilai: {{ completedStudents }} · Siswa belum tuntas: {{ new Set(needRemedial.map(tp=>tp.student_id)).size }}</p>
        <p>Saran di bawah hanya untuk asesmen diagnostik terakhir dan perlu ditinjau bersama hasil per TP/IKTP.</p>
        <details v-if="!student && bestStudents.length"><summary>Siswa dengan rerata ketuntasan tertinggi</summary>
          <p v-for="s in bestStudents" :key="s.id">{{ studentName(s.id) }} · {{ s.mean }}%</p>
        </details>
        <div v-for="tp in needRemedial" :key="tp.student_id+'/'+tp.id" class="rounded border p-3">
          <strong>{{ studentName(tp.student_id) }} · {{ tp.code }} · {{ tp.name }}</strong>
          <p>Ulangi konsep terkait indikator berikut, berikan latihan terarah, lalu jadwalkan tes remedial.</p>
          <p v-for="i in tp.indicators" :key="i.id">{{ i.description }} · {{ statusLabels[i.status] }}</p>
          <button class="btn-alt mt-2" :disabled="busy" @click="studentId=tp.student_id;note={kind:'remedial_tugas',body:'',objective_id:tp.id,indicator_id:'',status:'belum_dinilai'};run(loadJournal)">Siapkan tugas atau materi remedial</button>
        </div>
        <details v-if="currentDiagnosis.size"><summary>Ringkasan diagnostik terakhir per siswa</summary>
          <p v-for="[id,item] in currentDiagnosis" :key="id">{{ studentName(id) }} · {{ item.profile ? item.profile.label+' (asesmen '+date(item.row.finished_at)+')' : 'Menunggu penilaian guru' }}</p>
        </details>
      </section>
      <DevelopmentCharts :rows="chartRows"/>
      <template v-if="student">
        <section v-if="latestProfile" class="panel space-y-2">
          <h3 class="font-bold">Pilihan dukungan belajar dari siswa</h3>
          <p v-if="latestProfile.schema_version===2" class="text-sm">Laporan siswa · {{ date(journal.evidence?.find(row=>row.source_type==='student_self_report')?.observed_at) }}</p>
          <p v-else class="text-sm">Laporan siswa dari format sebelumnya · {{ date(journal.evidence?.find(row=>row.source_type==='student_self_report')?.observed_at) }}. Ajak siswa memperbarui pilihan dukungannya.</p>
          <p v-for="entry in profileEntries(latestProfile)" :key="entry.label"><strong>{{ entry.label }}:</strong> {{ entry.value }}</p>
          <ul class="list-disc pl-5"><li v-for="text in differentiation(latestProfile)" :key="text">{{ text }}</li></ul>
        </section>
        <section class="panel space-y-3">
          <h3 class="font-bold">Bukti profil belajar</h3>
          <p class="text-sm">Catat hal yang relevan dengan belajar dan benar-benar diamati. Jika menulis interpretasi, sertakan bukti pendukung. Setiap catatan menunjukkan sumber, tanggal, dan pencatat.</p>
          <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="saveEvidence">
            <label>Jenis bukti<select v-model="evidenceDraft.source_type"><option value="teacher_observation">Observasi guru</option><option value="teacher_interpretation">Interpretasi guru</option></select></label>
            <label>Ranah dan dimensi<select v-model="evidenceDraft.dimension"><optgroup label="Nonakademik"><option v-for="item in evidenceDimensions.filter(row=>row.domain==='non_academic')" :key="item.key" :value="item.key">{{ item.label }}</option></optgroup><optgroup label="Akademik"><option v-for="item in evidenceDimensions.filter(row=>row.domain==='academic')" :key="item.key" :value="item.key">{{ item.label }}</option></optgroup></select></label>
            <label class="sm:col-span-2">Catatan bukti<textarea v-model="evidenceDraft.value" required maxlength="2000" placeholder="Tulis kejadian atau hasil spesifik, misalnya tugas dan waktu pengamatan"></textarea></label>
            <label v-if="evidenceDraft.source_type==='teacher_interpretation'" class="sm:col-span-2">Dasar/bukti pendukung interpretasi<textarea v-model="evidenceDraft.notes" required minlength="10" maxlength="2000"></textarea></label>
            <label>Waktu kejadian (opsional)<input v-model="evidenceDraft.observed_at" type="datetime-local"></label>
            <div class="flex items-end"><button class="btn" :disabled="busy">Simpan bukti profil</button></div>
          </form>
          <p v-if="!journal.evidence?.length">Belum ada bukti profil belajar.</p>
          <article v-for="item in journal.evidence || []" :key="item.id" class="rounded-lg border p-3">
            <strong>{{ evidenceSourceLabel(item.source_type) }} · {{ evidenceDimensionLabel(item.dimension) }}</strong>
            <p class="text-sm">{{ item.domain==='academic'?'Akademik':'Nonakademik' }} · {{ date(item.observed_at) }} · Dicatat oleh {{ item.recorded_by?.name || 'belum tercatat' }}</p>
            <template v-if="item.source_type==='student_self_report'">
              <p class="text-sm">{{ item.value.schema_version===2 ? 'Laporan siswa dalam format pilihan dukungan belajar.' : 'Jawaban laporan lama dari siswa; perlu diperbarui dan tidak digunakan sebagai label.' }}</p>
              <p v-for="entry in profileEntries(item.value)" :key="entry.label"><strong>{{ entry.label }}:</strong> {{ entry.value }}</p>
            </template>
            <template v-else-if="['diagnostic_assessment','assessment_result'].includes(item.source_type)">
              <p>{{ item.value.assessment_title }} · {{ labelType(item.value.assessment_type) }} · {{ statusLabels[item.value.result.status] }} · {{ scoreText(item.value.result.percent) }}</p>
              <p v-for="tp in item.value.result.objectives" :key="tp.id" class="text-sm">{{ tp.code }} · {{ tp.name }} · {{ statusLabels[tp.status] }} · {{ scoreText(tp.percent) }}</p>
              <p v-for="indicator in item.value.result.indicators" :key="indicator.id" class="text-sm">IKTP · {{ indicator.description }} · {{ statusLabels[indicator.status] }} · {{ scoreText(indicator.percent) }}</p>
              <details v-if="item.value.result.items?.length" class="mt-2"><summary>Rincian soal dan poin</summary>
                <p v-for="question in item.value.result.items" :key="question.id" class="text-sm">{{ question.prompt }} · {{ question.earned===null?'Menunggu penilaian':question.earned+' dari '+question.maximum+' poin' }}</p>
              </details>
            </template>
            <template v-else>
              <p class="whitespace-pre-wrap">{{ item.value.text }}</p>
              <p v-if="item.source_type==='teacher_interpretation'" class="text-sm">Dasar pendukung: {{ item.notes }}</p>
            </template>
          </article>
        </section>
        <section class="panel space-y-2">
          <h3 class="font-bold">Status ketuntasan setelah sumatif dan remedial</h3>
          <p v-if="!mastery.length">Belum ada hasil sumatif.</p>
          <p v-for="tp in mastery" :key="tp.id">{{ tp.code }} · {{ tp.name }} · {{ statusLabels[tp.status] }}</p>
          <h3 class="pt-3 font-bold">Status IKTP</h3>
          <p v-for="i in journalIndicators" :key="i.id">{{ i.description }} · {{ statusLabels[indicatorsState.get(i.id) || 'belum_dinilai'] }}</p>
        </section>
        <section class="panel space-y-2">
          <h3 class="font-bold">Riwayat asesmen</h3>
          <p v-if="!journal.attempts.length">Belum ada riwayat.</p>
          <details v-for="row in journal.attempts" :id="'attempt-'+row.id" :key="row.id" :open="row.id===props.initialAttemptId" class="rounded-lg border p-3">
            <summary class="cursor-pointer">{{ row.assessment.title }} · {{ row.assessment.type }} · {{ statusLabels[row.result.status] }} · {{ scoreText(row.result.percent) }} · {{ date(row.finished_at) }}</summary>
            <p v-for="tp in row.result.objectives" :key="tp.id" class="mt-2">{{ tp.code }} · {{ scoreText(tp.percent) }} · {{ tp.predicate }}</p>
            <template v-if="row.assessment.type==='diagnostik'">
              <p v-if="diagnosis(row.result)" class="my-2"><strong>Saran sementara dari asesmen ini: {{ diagnosis(row.result).label }}.</strong> {{ diagnosis(row.result).recommendation }}</p>
              <p v-else>Ringkasan saran belum tersedia. Pastikan penilaian TP dan IKTP pada asesmen ini sudah lengkap.</p>
              <DiagnosticCharts :result="row.result"/>
              <table class="w-full text-left text-sm"><thead><tr><th>Indikator prasyarat</th><th>Penguasaan</th></tr></thead><tbody>
                <tr v-for="(i,index) in row.result.indicators" :key="i.id"><td>IKTP {{ index+1 }} · {{ i.description }}</td><td>{{ scoreText(i.percent) }} · {{ statusLabels[i.status] }}</td></tr>
              </tbody></table>
            </template>
            <p v-for="revision in journal.revisions.filter(item=>item.attempt_id===row.id)" :key="revision.id" class="text-sm">Revisi {{ date(revision.created_at) }} · nilai sebelumnya {{ scoreText(revision.previous_result.percent) }} · {{ statusLabels[revision.previous_result.status] }}</p>
            <form v-if="row.assessment.definition.questions.some(q=>q.type==='essay')" class="mt-3 space-y-2" @submit.prevent="saveMarks(row)">
              <div v-for="q in row.assessment.definition.questions.filter(item=>item.type==='essay')" :key="q.id" class="rounded bg-paper p-2">
                <strong>{{ q.prompt }}</strong><p class="whitespace-pre-wrap">{{ row.answers[q.id] }}</p>
                <label>Skor uraian (maksimal {{ q.weight }})<input v-model.number="manual[row.id][q.id]" type="number" min="0" :max="q.weight" step="0.01"></label>
              </div>
              <button class="btn" :disabled="busy">Simpan penilaian uraian</button>
            </form>
            <p class="mt-3 text-sm">{{ row.web_published_at ? 'Nilai sudah terbit di Portal Siswa.' : 'Nilai belum ditampilkan di Portal Siswa.' }}</p>
            <button v-if="!row.web_published_at && row.result.status!=='belum_dinilai'" class="btn-alt mt-2" :disabled="busy" @click="saveMarks(row,true)">Terbitkan nilai</button>
            <form :id="'feedback-'+row.id" class="mt-3 space-y-2 rounded bg-paper p-3" @submit.prevent="saveAttemptFeedback(row)">
              <label>Umpan balik untuk siswa<textarea v-model="feedbackByAttempt[row.id]" required maxlength="9000" placeholder="Tuliskan catatan belajar atau langkah berikutnya."></textarea></label>
              <button class="btn-alt" :disabled="busy">Beri umpan balik</button>
            </form>
          </details>
        </section>
        <section class="panel space-y-3">
          <h3 class="font-bold">Refleksi dan catatan guru</h3>
          <details v-if="journal.reflections.length"><summary>Refleksi terakhir per materi</summary>
            <p v-for="r in journal.reflections" :key="r.id" class="whitespace-pre-wrap">{{ lessonTitle(r.material_id) }} · {{ r.body }}</p></details>
          <div v-for="r in journal.notes" :key="r.id" class="rounded-lg border p-3"><strong>{{ r.kind.replace('_',' ') }} · {{ date(r.created_at) }}</strong><p v-if="r.status">{{ statusLabels[r.status] }}</p><p class="whitespace-pre-wrap">{{ r.body }}</p></div>
          <form class="space-y-2" @submit.prevent="saveNote">
            <label>Jenis catatan<select v-model="note.kind"><option value="komentar">Komentar</option><option value="rekomendasi">Rekomendasi</option><option value="tindak_lanjut">Tindak lanjut</option><option value="iktp">Observasi IKTP</option><option value="remedial_tugas">Tugas remedial</option><option value="remedial_materi">Materi remedial</option></select></label>
            <label v-if="['remedial_tugas','remedial_materi'].includes(note.kind)">TP sasaran<select v-model="note.objective_id" required><option value="">Pilih TP</option><option v-for="tp in mastery" :key="tp.id" :value="tp.id">{{ tp.code }} · {{ tp.name }}</option></select></label>
            <template v-if="note.kind==='iktp'">
              <label>Indikator<select v-model="note.indicator_id" required><option value="">Pilih indikator</option><option v-for="i in journalIndicators" :key="i.id" :value="i.id">{{ i.description }}</option></select></label>
              <label>Status<select v-model="note.status"><option v-for="(label,key) in statusLabels" :key="key" :value="key">{{ label }}</option></select></label>
            </template>
            <label>Isi catatan<textarea v-model="note.body" required maxlength="10000"></textarea></label>
            <button class="btn" :disabled="busy">Simpan catatan</button>
          </form>
        </section>
      </template>
    </template>
    <section v-if="publicationModal" class="panel space-y-4" role="dialog" aria-modal="true" aria-labelledby="publish-title">
      <h2 id="publish-title" class="heading">{{ publicationModal.mode==='reschedule'?'Ubah Jadwal Asesmen':'Bagikan Asesmen' }}</h2>
      <p><strong>{{ publicationModal.title }}</strong> · {{ material?.title || 'Materi' }}</p>
      <template v-if="publicationModal.mode==='publish'">
        <fieldset class="space-y-2"><legend class="font-semibold">Kelas tujuan</legend>
          <label v-for="row in classChoices" :key="row.id" class="flex items-center gap-2"><input v-model="publicationForm.class_ids" type="checkbox" :value="row.id" :disabled="publicationModal.remedial" @change="publicationForm.student_ids=[]"> {{ row.name }}</label>
          <p v-if="!classChoices.length">Tidak ada kelas aktif yang dapat dipilih untuk materi ini.</p>
        </fieldset>
        <label v-if="!publicationModal.remedial" class="flex items-center gap-2"><input v-model="publicationForm.all_students" type="checkbox"> Semua siswa pada kelas terpilih</label>
        <fieldset v-if="!publicationForm.all_students" class="max-h-52 space-y-2 overflow-y-auto rounded border p-3"><legend class="font-semibold">Siswa tujuan</legend>
          <label v-for="row in publicationStudents" :key="row.id" class="flex items-center gap-2"><input v-model="publicationForm.student_ids" type="checkbox" :value="row.id"> {{ row.name }} · {{ row.classroom }}</label>
          <p v-if="!publicationStudents.length">Pilih kelas untuk memuat daftar siswa.</p>
        </fieldset>
      </template>
      <div class="grid gap-3 sm:grid-cols-2">
        <label>Tanggal mulai<input v-model="publicationForm.publish_date" type="datetime-local" required></label>
        <label>Tanggal berakhir (opsional)<input v-model="publicationForm.due_date" type="datetime-local"></label>
      </div>
      <label class="flex items-center gap-2"><input v-model="publicationForm.auto_score" type="checkbox"> Tampilkan nilai otomatis setelah penilaian lengkap</label>
      <div class="flex flex-wrap gap-2"><button class="btn" :disabled="busy || (publicationModal.mode==='publish' && !classChoices.length)" @click="publishDialog">{{ publicationModal.mode==='reschedule'?'Simpan Jadwal':'Publikasikan' }}</button><button class="btn-alt" :disabled="busy" @click="publicationModal=null">Batal</button></div>
    </section>
  </div>
</template>
