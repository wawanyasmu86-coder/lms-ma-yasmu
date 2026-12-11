<script setup>
import { computed, ref } from 'vue';
import { useStudent } from './store.js';
import { native, saveDraft } from './database.js';
import { currentMastery, indicatorStates, statusLabels, types, validAnswer } from '../src/assessment.js';
import { diagnosis, differentiation, profileFields } from '../src/interventions.js';
import DevelopmentCharts from '../src/DevelopmentCharts.vue';

const props=defineProps({materialId:{type:String,default:''}});
const store=useStudent();
const active=ref(null);
const answers=ref({});
const loading=ref(false);
const error=ref('');
const info=ref('');
const section=ref('available');
const opened=ref('');
const profile=ref({});
const recentProfile=computed(()=>store.view.noncognitive_profiles.find(row=>row.sync_status!=='FAILED')?.responses);
const labelType=type=>({diagnostik:'Diagnosa awal',formatif:'Formatif',sumatif:'Sumatif',remedial:'Tes remedial'}[type]);
function saveProfile() {
    return run(async()=>{
        if (!Object.entries(profileFields).every(([key,[,choices]])=>choices.includes(profile.value[key]))) {
            throw new Error('Lengkapi seluruh pertanyaan profil belajar.');
        }
        await store.queueEvent('noncognitive',profile.value);
        profile.value={};
        info.value='Diagnosa non-kognitif tersimpan.';
    });
}
let saves=Promise.resolve();
const objectives=computed(()=>store.view.learning_objectives.filter(tp=>!props.materialId || tp.material_id===props.materialId));
const available=computed(()=>store.view.curriculum_assessments.filter(a=>!a.archived_at && (!props.materialId || a.material_id===props.materialId))
    .sort((a,b)=>String(a.type).localeCompare(String(b.type)) || (a.meeting ?? 0)-(b.meeting ?? 0)));
const completed=computed(()=>new Set(store.view.objective_completions.filter(tp=>tp.sync_status!=='FAILED').map(tp=>tp.objective_id)));
const materialTitle=id=>store.view.materials.find(m=>m.id===id)?.title || 'Materi';
const definitions=computed(()=>new Map(store.view.curriculum_assessments.map(a=>[a.id,a])));
const results=computed(()=>store.view.assessment_attempts.map(row=>{
    const a=definitions.value.get(row.assessment_id);
    return a ? {...row,assessment:a,type:a.type,semester:a.definition.semester} : null;
}).filter(Boolean).sort((a,b)=>String(b.finished_at).localeCompare(String(a.finished_at))));
const mastery=computed(()=>{
    const rows=new Map(currentMastery(results.value.filter(row=>row.sync_status!=='FAILED')).map(tp=>[tp.id,tp]));
    for (const tp of store.view.learning_objectives) {
        if (!rows.has(tp.id)) rows.set(tp.id,{...tp,status:'belum_dinilai'});
    }
    return [...rows.values()];
});
const indicators=computed(()=>indicatorStates(results.value.filter(row=>row.sync_status!=='FAILED'),store.view.learning_journal));
const completeCount=computed(()=>active.value?.definition.questions.filter(q=>validAnswer(q,answers.value[q.id])).length ?? 0);
const percent=value=>value === null || value===undefined ? '—' : value+'%';
const formattedDate=value=>value ? new Date(value).toLocaleString('id-ID') : '';
const locked=a=>{
    if (a.type==='diagnostik' || a.type==='remedial') return false;
    if (a.type==='sumatif') return a.definition.objectives.some(tp=>!completed.value.has(tp.id));
    const lessonDone=store.view.learning_progress.some(row=>row.material_id===a.material_id && row.percent===100 && row.sync_status!=='FAILED');
    return !lessonDone && a.definition.objectives.some(tp=>!completed.value.has(tp.id));
};

async function run(task) {
    if (loading.value) return;
    loading.value=true;error.value='';info.value='';
    try { await task(); } catch (e) { error.value=e.message; } finally { loading.value=false; }
}
function open(a) {
    active.value=a;
    const draft=store.snapshot.assessment_drafts.find(row=>row.id===a.id);
    answers.value=JSON.parse(JSON.stringify(draft?.answers || {}));
    info.value='';error.value='';
    window.scrollTo({top:0});
}
function saveAnswer(id,value) {
    if (!active.value || loading.value) return;
    const assessmentId=active.value.id;
    answers.value={...answers.value,[id]:value};
    const data=JSON.parse(JSON.stringify(answers.value));
    saves=saves.catch(()=>{}).then(async()=>{
        await saveDraft(assessmentId,data);
        const index=store.snapshot.assessment_drafts.findIndex(row=>row.id===assessmentId);
        const row={id:assessmentId,answers:data};
        if (index===-1) store.snapshot.assessment_drafts.push(row);
        else store.snapshot.assessment_drafts[index]=row;
        info.value='Jawaban tersimpan otomatis.';
    }).catch(e=>{error.value=e.message;});
}
function match(q,index,event) {
    const row=Array.isArray(answers.value[q.id])?[...answers.value[q.id]]:Array(q.left.length).fill(null);
    row[index]=event.target.value==='' ? null : Number(event.target.value);
    saveAnswer(q.id,row);
}
function finish() {
    const row=active.value;
    if (!row || completeCount.value!==row.definition.question_count || !confirm('Selesaikan asesmen dan simpan hasil?')) return;
    run(async()=>{
        await saves;
        opened.value=await store.finishAssessment(row.id,JSON.parse(JSON.stringify(answers.value)));
        active.value=null;section.value='history';
        info.value='Hasil asesmen tersimpan pada perangkat ini.';
    });
}
function complete(tp) {
    run(async()=>{
        await store.queueEvent('objective_complete',{objective_id:tp.id});
        info.value='TP ditandai selesai dipelajari.';
    });
}
async function pdfReport(row) {
    const {jsPDF}=await import('jspdf');
    const document=new jsPDF();
    let y=20;
    const line=(text,size=11)=>{
        document.setFontSize(size);
        for (const part of document.splitTextToSize(String(text),170)) {
            if (y>275) { document.addPage();y=20; }
            document.text(part,20,y);y+=size===16?9:6;
        }
    };
    line('Laporan Hasil Asesmen',16);
    line('Akidah Akhlak MA Al-Musaa’adah');
    line(store.student.name+' | NIS '+store.student.nis+' | '+store.student.classroom);
    line(row.assessment.title+' | '+row.type);
    line(row.assessment.definition.material_title+' | Semester '+row.semester);
    line('Waktu '+formattedDate(row.finished_at));
    line('Nilai '+percent(row.result.percent)+' | '+row.result.predicate);
    line(row.result.status==='belum_dinilai' ? 'Nilai sementara. Uraian menunggu penilaian guru.'
        : row.local ? 'Hasil tersimpan pada perangkat siswa.' : 'Hasil terverifikasi server.');
    y+=5;
    for (const tp of row.result.objectives) line(tp.code+' '+tp.name+' | '+percent(tp.percent)+' | '+tp.predicate);
    line('ID hasil '+row.id,9);
    return document.output('datauristring').split(',')[1];
}
function exportReport(row,share) {
    run(async()=>{
        const file={filename:'hasil-asesmen-'+row.id+'.pdf',data:await pdfReport(row),base64:true,mime:'application/pdf'};
        if (share) await native.shareReport(file);
        else {
            const result=await native.saveReport(file);
            if (result.saved) info.value='Berkas hasil tersimpan.';
        }
    });
}
</script>

<template>
  <div class="space-y-3">
    <p v-if="error" class="notice" role="alert">{{ error }}</p><p v-if="info" class="panel" role="status">{{ info }}</p>
    <section v-if="!store.student" class="panel"><h2 class="heading">Asesmen</h2><p>Masuk dengan akun siswa lalu sinkronkan asesmen dari guru. Asesmen yang sudah tersimpan dapat dikerjakan offline.</p></section>
    <template v-else-if="active">
      <section class="panel space-y-3">
        <button class="btn-alt" :disabled="loading" @click="active=null;info=''">← Daftar asesmen</button>
        <h2 class="heading">{{ active.title }}</h2>
        <p>{{ completeCount }}/{{ active.definition.question_count }} soal terjawab · {{ labelType(active.type) }}</p>
      </section>
      <section v-for="(q,index) in active.definition.questions" :key="q.id" class="panel space-y-2">
        <p class="text-sm">{{ types[q.type] }} · {{ q.weight }} poin</p>
        <fieldset class="space-y-2"><legend class="font-bold">{{ index+1 }}. {{ q.prompt }}</legend>
          <label v-for="(option,i) in q.type==='boolean'?['Benar','Salah']:q.options || []" v-if="q.type==='multiple' || q.type==='boolean'" :key="i" class="flex min-h-10 items-center gap-2">
            <input type="radio" :name="q.id" :checked="answers[q.id]===(q.type==='boolean'?i===0:i)" @change="saveAnswer(q.id,q.type==='boolean'?i===0:i)"> {{ option }}
          </label>
          <input v-if="q.type==='short'" :value="answers[q.id] || ''" maxlength="5000" aria-label="Jawaban isian" @input="saveAnswer(q.id,$event.target.value)">
          <textarea v-if="q.type==='essay'" :value="answers[q.id] || ''" rows="4" maxlength="5000" aria-label="Jawaban uraian" @input="saveAnswer(q.id,$event.target.value)"></textarea>
          <label v-for="(term,i) in q.left || []" v-if="q.type==='match'" :key="i">{{ term }}
            <select :value="answers[q.id]?.[i] ?? ''" @change="match(q,i,$event)"><option value="">Pilih pasangan</option><option v-for="(pair,j) in q.right" :key="j" :value="j">{{ pair }}</option></select>
          </label>
        </fieldset>
      </section>
      <button class="btn w-full" :disabled="loading || completeCount!==active.definition.question_count" @click="finish">Selesaikan asesmen</button>
    </template>
    <template v-else>
      <section class="panel space-y-2">
        <h2 class="heading">{{ materialId ? materialTitle(materialId) : 'Asesmen dan perkembangan' }}</h2>
        <div class="flex flex-wrap gap-2">
          <button :class="section==='available'?'btn':'btn-alt'" @click="section='available'">Daftar asesmen</button>
          <button :class="section==='history'?'btn':'btn-alt'" @click="section='history'">Riwayat</button>
          <button :class="section==='charts'?'btn':'btn-alt'" @click="section='charts'">Grafik perkembangan</button>
        </div>
      </section>
      <template v-if="section==='available'">
        <section class="panel space-y-2">
          <h3 class="font-bold">Tujuan pembelajaran</h3>
          <p v-if="!objectives.length">Belum ada TP yang tersedia. Sinkronkan dengan server sekolah.</p>
          <details v-for="tp in objectives" :key="tp.id" class="rounded-lg border p-2">
            <summary class="cursor-pointer">{{ tp.code }} · {{ tp.name }} <span v-if="completed.has(tp.id)" class="tag">Sudah dipelajari</span></summary>
            <p class="my-2 text-sm">{{ materialTitle(tp.material_id) }} · {{ tp.kko }}</p><p>{{ tp.description }}</p>
            <p class="text-sm">KKTP {{ tp.criterion.minimum }}{{ tp.criterion.mode==='percent'?'%':' poin' }}</p>
            <p v-for="i in store.view.objective_indicators.filter(i=>i.objective_id===tp.id)" :key="i.id" class="mt-1 text-sm">{{ i.description }} · {{ statusLabels[indicators.get(i.id) || 'belum_dinilai'] }}</p>
            <button class="btn-alt mt-2" :disabled="loading || completed.has(tp.id)" @click="complete(tp)">Tandai selesai dipelajari</button>
          </details>
        </section>
        <section class="panel space-y-2">
          <h3 class="font-bold">Asesmen tersedia</h3>
          <p v-if="!available.length">Belum ada asesmen yang tersedia. Asesmen online yang diterbitkan untuk akunmu akan tampil otomatis setelah sinkronisasi.</p>
          <div v-for="a in available" :key="a.id" class="flex flex-wrap items-center justify-between gap-2 border-t pt-2">
            <div><strong>{{ a.title }}</strong><p class="text-sm">{{ labelType(a.type) }} · {{ a.meeting?'Pertemuan '+a.meeting+' · ':'' }}{{ a.definition.question_count }} soal</p>
              <p v-if="locked(a)" class="text-sm">{{ a.type==='sumatif'?'Tandai TP yang disyaratkan sebagai sudah dipelajari.':'Tandai materi selesai atau tuntaskan TP pertemuan untuk membuka formatif.' }}</p></div>
            <button class="btn-alt" :disabled="locked(a) || loading" @click="open(a)">{{ store.snapshot.assessment_drafts.some(row=>row.id===a.id)?'Lanjutkan pengerjaan':'Mulai asesmen' }}</button>
          </div>
        </section>
        <section v-if="!props.materialId" class="panel space-y-3">
          <h3 class="font-bold">Diagnosa non-kognitif</h3>
          <p>Pilihan ini membantu guru menyesuaikan pembelajaran. Jawaban tidak masuk nilai atau ketuntasan.</p>
          <p v-for="text in recentProfile ? differentiation(recentProfile) : []" :key="text" class="text-sm">{{ text }}</p>
          <form class="space-y-2" @submit.prevent="saveProfile">
            <label v-for="([label,choices],key) in profileFields" :key="key">{{ label }}
              <select v-model="profile[key]" required><option disabled value="">Pilih jawaban</option><option v-for="item in choices" :key="item">{{ item }}</option></select>
            </label>
            <button class="btn" :disabled="loading">Simpan profil belajar</button>
          </form>
        </section>
      </template>
      <section v-if="section==='history'" class="panel space-y-3">
        <h3 class="font-bold">Riwayat asesmen</h3>
        <p v-if="!results.length">Belum ada hasil.</p>
        <details v-for="row in results" :key="row.id" :open="opened===row.id" class="rounded-lg border p-3">
          <summary class="cursor-pointer font-bold">{{ row.assessment.title }} · {{ percent(row.result.percent) }}</summary>
          <p class="text-sm">{{ labelType(row.type) }} · {{ formattedDate(row.finished_at) }} · {{ statusLabels[row.result.status] }}</p>
          <p v-if="row.type==='diagnostik' && diagnosis(row.result)" class="mt-2"><strong>Kelompok {{ diagnosis(row.result).category }} · {{ diagnosis(row.result).label }}</strong> {{ diagnosis(row.result).recommendation }}</p>
          <p v-if="row.result.status==='belum_dinilai'" class="text-sm">Nilai sementara. Uraian menunggu penilaian guru.</p>
          <p v-if="row.local" class="text-sm">Hasil lama tersimpan pada perangkat ini dan tetap dapat dibuka dari riwayat.</p>
          <p v-for="tp in row.result.objectives" :key="tp.id" class="mt-1">{{ tp.code }} · {{ percent(tp.percent) }} · {{ tp.predicate }}</p>
          <div class="mt-3 flex flex-wrap gap-2">
            <button class="btn-alt" :disabled="loading" @click="exportReport(row,false)">Unduh PDF</button>
            <button class="btn-alt" :disabled="loading" @click="exportReport(row,true)">Bagikan PDF</button>
          </div>
        </details>
      </section>
      <template v-if="section==='charts'">
        <DevelopmentCharts :rows="results.filter(row=>row.sync_status!=='FAILED')"/>
        <section class="panel space-y-2"><h3 class="font-bold">Ketuntasan TP</h3>
          <p v-if="!mastery.length">Belum ada hasil sumatif.</p>
          <div v-for="tp in mastery" :key="tp.id">
            <p>{{ tp.code }} · {{ tp.name }} · {{ statusLabels[tp.status] }}</p>
            <p v-for="i in tp.indicators || []" :key="i.id" class="ml-3 text-sm">{{ i.description }} · {{ statusLabels[i.status] }}</p>
          </div>
        </section>
        <section v-if="store.view.learning_journal.some(row=>row.kind!=='refleksi')" class="panel space-y-2">
          <h3 class="font-bold">Catatan guru</h3><p v-for="row in store.view.learning_journal.filter(row=>row.kind!=='refleksi')" :key="row.id" class="whitespace-pre-wrap">{{ row.kind.replace('_',' ') }} · {{ row.body }}</p>
        </section>
      </template>
    </template>
  </div>
</template>
