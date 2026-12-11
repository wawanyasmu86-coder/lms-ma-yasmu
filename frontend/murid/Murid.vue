<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Capacitor } from '@capacitor/core';
import AssessmentPage from './AssessmentPage.vue';
import { currentMastery, statusLabels } from '../src/assessment.js';
import { diagnosis } from '../src/interventions.js';
import { useStudent } from './store.js';
import { native } from './database.js';

const store = useStudent();
const screen = ref('home');
const assessmentMaterial = ref('');
const info = ref('');
const error = ref('');
const busy = ref(false);
const origin = ref('');
const nis = ref('');
const password = ref('');
const visiblePassword = ref(false);
const loginMode = ref(false);
const signedIn = computed(()=>Boolean(store.meta.token && store.student));
const materialId = ref('');
const reflection = ref({important:'',understood:'',difficult:'',questions:'',feelings:'',plan:''});
const choice = ref({});
const taskBody = ref({});
const message = ref({title:'',body:'',reply_to:null});
const imported = ref([]);
const importedItem = ref(null);
const importGrade = computed(()=>Number(store.student?.grade || store.previewGrade));
const importedUrl = computed(()=>importedItem.value ? Capacitor.convertFileSrc(importedItem.value.path) : '');
const active = computed(()=>store.view.materials.find(row=>row.id===materialId.value));
const questions = computed(()=>store.view.questions.filter(row=>row.material_id===materialId.value));
const media = computed(()=>store.view.media.filter(row=>row.material_id===materialId.value));
const unread = id => store.snapshot.notifications.some(row=>row.id===id && !row.read);
const status = computed(()=>store.meta.transfer_only ? 'Mode offline · Kirim hasil lewat file' : ({
    offline:'🔴 Offline',waiting:'🟡 Menunggu sinkronisasi',syncing:'🔵 Sinkronisasi berjalan',
    success:'✅ Sinkronisasi berhasil',failed:'❌ Sinkronisasi gagal',
})[store.state]);
const nav = [['home','Beranda'],['materials','Materi'],['assignments','Tugas'],['assessments','Asesmen'],['messages','Pesan'],['settings','Pengaturan']];
const progress = id => store.view.learning_progress.find(row=>row.material_id===id)?.percent || 0;
const submitted = id => store.view.submissions.filter(row=>row.assignment_id===id);
const outstanding = computed(()=>store.view.assignments.filter(row=>!submitted(row.id).length));
const recent = computed(()=>[...store.view.learning_progress].sort((a,b)=>String(b.updated_at || b.created_at).localeCompare(String(a.updated_at || a.created_at))).slice(0,6));
const curriculumResults = computed(()=>{
    const assessments = new Map(store.view.curriculum_assessments.map(row=>[row.id,row]));
    return store.view.assessment_attempts.filter(row=>row.sync_status!=='FAILED' && assessments.has(row.assessment_id))
        .map(row=>({...row,type:assessments.get(row.assessment_id).type,title:assessments.get(row.assessment_id).title,
            remediates_attempt_id:assessments.get(row.assessment_id).definition.remediates_attempt_id}))
        .sort((a,b)=>Date.parse(b.finished_at)-Date.parse(a.finished_at));
});
const lastDiagnostic = computed(()=>diagnosis(curriculumResults.value.find(row=>row.type==='diagnostik')?.result));
const tpMastery = computed(()=>currentMastery(curriculumResults.value));
const latestFeedback = computed(()=>store.view.learning_journal.find(row=>['rekomendasi','tindak_lanjut','remedial_tugas','remedial_materi'].includes(row.kind)));
const messages = computed(()=>[...store.view.teacher_messages].sort((a,b)=>String(b.created_at).localeCompare(String(a.created_at))));
const date = value => value ? new Intl.DateTimeFormat('id-ID',{dateStyle:'medium',timeStyle:'short'}).format(new Date(value)) : '—';

onMounted(async()=> {
    try { await store.init(); origin.value = store.meta.origin || ''; }
    catch (e) { error.value = e.message; }
});
function show(next) {
    assessmentMaterial.value = '';
    screen.value = next;
    info.value = '';
    error.value = '';
    window.scrollTo({top:0});
}
async function attempt(task) {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    info.value = '';
    try { await task(); }
    catch (e) { error.value = e.message; }
    finally { busy.value = false; }
}
function open(row) {
    materialId.value = row.id;
    const previous=store.view.reflection_entries.find(r=>r.material_id===row.id);
    const legacy=store.view.reflections.find(r=>r.material_id===row.id)?.body || '';
    reflection.value={important:previous?.responses?.important || legacy,understood:previous?.responses?.understood || '',
        difficult:previous?.responses?.difficult || '',questions:previous?.responses?.questions || '',
        feelings:previous?.responses?.feelings || '',plan:previous?.responses?.plan || ''};
    choice.value = {};
    show('lesson');
    if (store.student && !progress(row.id)) {
        attempt(()=>store.queueEvent('progress',{material_id:row.id,percent:25}));
    }
}
function record(kind,payload,success) {
    return attempt(async()=> {
        await store.queueEvent(kind,payload);
        info.value = success;
    });
}
function saveReflection() {
    const labels={important:'Hal penting yang dipelajari',understood:'Bagian yang dipahami',difficult:'Bagian yang masih sulit',
        questions:'Pertanyaan yang masih ingin diajukan',feelings:'Perasaan saat belajar',plan:'Rencana meningkatkan pemahaman'};
    const body=Object.entries(labels).map(([key,label])=>label+':\n'+reflection.value[key]).join('\n\n');
    return record('reflection',{material_id:active.value.id,body,responses:{...reflection.value}},'Refleksi tersimpan di perangkat. Akan tersinkron saat akses server tersedia.');
}
function find() {
    attempt(async()=> {
        const found = await store.find();
        if (found.length === 1) origin.value = found[0].url;
        if (!found.length) info.value = 'Server belum ditemukan. Masukkan alamat IPv4 laptop guru.';
    });
}
function activateOffline(event) {
    const file=event.target.files[0];event.target.value='';
    if (!file) return;
    attempt(async()=>{
        if (file.size>16_384) throw new Error('Berkas aktivasi terlalu besar.');
        await store.activateOffline(JSON.parse(await file.text()));
        loginMode.value=false;
        show('home');
        info.value='Akun aktif. Buka menu Asesmen untuk mengimpor paket dari guru.';
    });
}
function loginStudent() {
    attempt(async()=>{
        await store.login(origin.value,nis.value,password.value);
        password.value='';
        visiblePassword.value=false;
        loginMode.value=false;
        show('home');
        info.value='Berhasil masuk. Materi yang tersimpan dapat dibuka tanpa Wi-Fi.';
    });
}
async function loadImported(grade) {
    const {items} = await native.listImportedMaterials({grade});
    if (grade === importGrade.value) imported.value = items;
}
watch([screen, importGrade, ()=>store.ready], ([page,grade,ready])=>{
    if (page !== 'materials' || !ready) return;
    imported.value = [];
    loadImported(grade).catch(e=>{ error.value = e.message; });
});
function importMaterial() {
    attempt(async()=>{
        const grade = importGrade.value;
        const {status} = await native.importMaterial({grade});
        if (status === 'cancelled') return;
        await loadImported(grade);
        info.value = status === 'duplicate' ? 'File ini sudah ada di daftar materi.' : 'Materi tersimpan dan siap dibuka offline.';
    });
}
function openImported(row) {
    if (row.kind === 'pdf') {
        attempt(()=>native.openImportedPdf({grade:importGrade.value,id:row.id}));
    } else {
        importedItem.value = row;
        show('imported');
    }
}
function openPdf(row) {
    attempt(()=>native.openPdf({hash:row.sha256}));
}
function read(row) {
    attempt(()=>store.acknowledge(row));
}
function writeTo(row) {
    message.value = {reply_to:row.id,title:'Balasan · '+row.title.slice(0,135),body:''};
    document.getElementById('compose')?.scrollIntoView({behavior:'smooth'});
}
function sendMessage() {
    attempt(async()=>{
        await store.queueEvent('message',{...message.value});
        message.value = {title:'',body:'',reply_to:null};
        info.value = 'Pesan tersimpan dan akan dikirim saat sinkronisasi.';
    });
}
function backup() {
    attempt(async()=> {
        const bundle = await store.backup();
        const filename = 'akidah-murid-' + new Date().toISOString().slice(0,10) + '.json';
        const result = await native.saveBackup({filename,data:JSON.stringify(bundle)});
        if (result.saved) info.value = 'Cadangan SQLite tersimpan.';
    });
}
function restore(event) {
    const file = event.target.files[0];
    event.target.value = '';
    if (!file) return;
    attempt(async()=>{
        if (file.size > 32 * 1024 * 1024) throw new Error('Cadangan melebihi 32 MB.');
        const data = JSON.parse(await file.text());
        if (!confirm('Pulihkan cadangan milik murid ini?')) return;
        await store.restore(data);
        info.value = 'Cadangan dipulihkan. Masuk dengan NIS dan kata sandi bila akses perangkat belum aktif.';
    });
}
</script>

<template>
  <div class="mx-auto min-h-dvh max-w-3xl pb-[env(safe-area-inset-bottom)]">
    <header class="rounded-b-3xl bg-pine px-5 pb-5 pt-[max(1.25rem,env(safe-area-inset-top))] text-white">
      <p class="overline text-gold">MA Al-Musaa’adah</p>
      <h1 class="mb-2 text-4xl">Akidah Akhlak</h1>
      <div class="flex flex-wrap items-center gap-2 text-xs">
        <span class="rounded-full bg-white/15 px-3 py-1" role="status">{{ status }}</span>
        <span v-if="store.reachable" class="rounded-full bg-white/15 px-3 py-1">🟢 Online · Server sekolah</span>
        <span v-if="signedIn">{{ store.student.name }} · {{ store.student.classroom }}</span>
      </div>
    </header>
    <nav v-if="signedIn && !loginMode" class="flex flex-wrap gap-1 px-3 py-3" aria-label="Menu murid">
      <button v-for="[key,label] in nav" :key="key" :class="screen===key ? 'btn' : 'btn-alt'" @click="show(key)">
        {{ label }}<span v-if="key==='messages' && store.unread" class="ml-1 rounded-full bg-gold px-2 text-ink">{{ store.unread }}</span>
      </button>
    </nav>
    <main class="space-y-3 px-3 py-3 pb-6">
      <p v-if="error || store.error" class="notice" role="alert">{{ error || store.error }}</p>
      <p v-if="info" class="panel" role="status">{{ info }}</p>
      <button v-if="signedIn && !loginMode && store.newMessages && screen!=='messages'" class="notice w-full text-left" @click="show('messages');store.newMessages=0">🔔 {{ store.newMessages }} pesan baru dari guru · Buka pesan</button>
      <p v-if="!store.ready && !error" class="panel" role="status">Membuka penyimpanan belajar…</p>

      <section v-else-if="!signedIn || loginMode" class="panel space-y-3">
        <h2 class="heading">Masuk sebagai siswa</h2>
        <p>Pilih berkas aktivasi pribadi yang diberikan guru untuk mulai tanpa Wi-Fi sekolah.</p>
        <label>Impor aktivasi offline<input type="file" accept=".json,application/json" :disabled="busy" @change="activateOffline"></label>
        <details><summary>Masuk melalui jaringan sekolah (opsional)</summary>
        <button type="button" class="btn-alt" :disabled="busy" @click="find">Cari server</button>
        <div v-if="store.discovery.length>1" class="flex flex-wrap gap-2">
          <button v-for="row in store.discovery" :key="row.url" class="btn-alt" @click="origin=row.url">{{ row.url }}</button>
        </div>
        <form class="grid gap-3" @submit.prevent="loginStudent">
          <label>Alamat IPv4 dan port<input v-model="origin" placeholder="192.168.137.1:8001" inputmode="url" required></label>
          <label>NIS<input v-model="nis" maxlength="40" autocomplete="username" required></label>
          <label>Kata sandi<input v-model="password" :type="visiblePassword?'text':'password'" maxlength="72" autocomplete="current-password" required></label>
          <label><input v-model="visiblePassword" type="checkbox"> Tampilkan kata sandi</label>
          <button class="btn" :disabled="busy || store.running">Masuk</button>
          <button v-if="signedIn" type="button" class="btn-alt" @click="loginMode=false">Kembali</button>
        </form>
        </details>
        <details v-if="!signedIn"><summary>Pulihkan cadangan perangkat</summary>
          <label>Pilih JSON<input type="file" accept="application/json,.json" :disabled="busy" @change="restore"></label>
        </details>
      </section>

      <template v-else-if="screen==='home'">
        <section class="panel space-y-2">
          <h2 class="heading">Progres belajarmu</h2>
          <strong class="metric">{{ store.percent }}%</strong>
          <progress class="block w-full accent-pine" :value="store.percent" max="100" aria-label="Persentase materi selesai"></progress>
          <p v-if="!store.meta.transfer_only">{{ store.pending }} aktivitas menunggu · {{ store.failed }} perlu diperiksa</p>
          <button class="btn" @click="show('materials')">Lanjut belajar</button>
        </section>
        <div class="grid gap-3 sm:grid-cols-2">
          <section class="panel"><h2 class="heading mb-2">Asesmen dan ketuntasan</h2>
            <p v-if="lastDiagnostic">Diagnosa: Kelompok {{ lastDiagnostic.category }} · {{ lastDiagnostic.label }}. {{ lastDiagnostic.recommendation }}</p>
            <p v-for="row in curriculumResults.slice(0,4)" :key="row.id">{{ row.title }} · {{ row.result.percent ?? '—' }}% · {{ statusLabels[row.result.status] }}</p>
            <p>{{ tpMastery.filter(tp=>tp.status==='tuntas').length }} dari {{ tpMastery.length }} TP yang diasesmen telah tuntas.</p>
            <button class="btn-alt mt-2" @click="assessmentMaterial='';show('assessments')">Buka asesmen dan grafik</button>
          </section>
          <section class="panel"><h2 class="heading mb-2">Refleksi dan rekomendasi</h2>
            <p v-if="latestFeedback" class="whitespace-pre-wrap">{{ latestFeedback.body }}</p>
            <p v-else>Belum ada rekomendasi dari guru.</p>
            <p v-if="store.view.reflections.length" class="mt-2">Refleksi tersimpan pada {{ store.view.reflections.length }} materi.</p>
          </section>
          <section class="panel"><h2 class="heading mb-2">Nilai terbaru</h2>
            <p v-if="!store.view.scores.length">Belum ada nilai.</p>
            <ul><li v-for="row in store.view.scores.slice(0,5)" :key="row.id" class="border-b py-2"><strong>{{ row.value }}</strong> · {{ row.title }}<p v-if="row.feedback" class="text-sm">{{ row.feedback }}</p></li></ul>
          </section>
          <section class="panel"><h2 class="heading mb-2">Pesan guru terbaru</h2>
            <p v-if="!messages.some(x=>x.sender_role!=='student')">Belum ada pesan dari guru.</p>
            <button v-for="row in messages.filter(x=>x.sender_role!=='student').slice(0,4)" :key="row.id" class="block py-1 text-left underline" @click="show('messages')">{{ row.title }}</button>
          </section>
          <section class="panel"><h2 class="heading mb-2">Tugas belum selesai</h2>
            <p v-if="!outstanding.length">Tidak ada tugas terbuka.</p>
            <button v-for="row in outstanding.slice(0,5)" :key="row.id" class="block py-1 text-left underline" @click="show('assignments')">{{ row.title }}</button>
          </section>
          <section class="panel"><h2 class="heading mb-2">Riwayat belajar</h2>
            <p v-if="!recent.length">Belum ada aktivitas.</p>
            <p v-for="row in recent" :key="row.material_id">{{ store.view.materials.find(m=>m.id===row.material_id)?.title || 'Materi arsip' }} · {{ row.percent }}%</p>
          </section>
        </div>
      </template>

      <template v-else-if="screen==='materials'">
        <section class="panel space-y-3">
          <h2 class="heading">Modul dan materi</h2>
          <label v-if="!store.student">Pilih kelas<select v-model.number="store.previewGrade"><option v-for="value in [10,11,12]" :key="value">{{ value }}</option></select></label>
          <div class="space-y-2 rounded-xl border border-gray-200 bg-paper p-4">
            <h3 class="font-bold">Materi tersimpan di HP</h3>
            <button class="btn" :disabled="busy" @click="importMaterial">Impor materi dari HP</button>
            <p v-if="!imported.length" class="text-sm">Pilih PDF, JPG, PNG, WebP, MP4, atau MP3 yang sudah tersimpan di perangkat.</p>
            <ul v-else class="space-y-2">
              <li v-for="row in imported" :key="row.id">
                <button class="btn-alt w-full justify-start text-left [overflow-wrap:anywhere]" @click="openImported(row)">{{ row.name }}</button>
              </li>
            </ul>
          </div>
          <div v-for="module in store.view.modules" :key="module.id" class="space-y-2">
            <h3 class="font-bold">{{ module.title }}</h3>
            <p v-if="module.description">{{ module.description }}</p>
            <button v-for="row in store.view.materials.filter(r=>r.module_id===module.id)" :key="row.id" class="btn-alt w-full justify-between gap-3 text-left" @click="open(row)">
              <span>Bab {{ row.chapter }} · {{ row.title }}</span><span class="tag">{{ progress(row.id) }}%</span>
            </button>
          </div>
          <p v-if="!store.view.materials.length">Belum ada materi terbit untuk kelas ini.</p>
        </section>
      </template>

      <section v-else-if="screen==='imported' && importedItem" class="panel space-y-3">
        <button class="btn-alt" @click="show('materials')">← Daftar materi</button>
        <h2 class="heading [overflow-wrap:anywhere]">{{ importedItem.name }}</h2>
        <img v-if="importedItem.kind==='image'" :src="importedUrl" :alt="importedItem.name" class="max-h-[75dvh] w-full object-contain" @error="error='Gambar gagal dibuka.'">
        <video v-else-if="importedItem.kind==='video'" :src="importedUrl" class="w-full" controls playsinline preload="metadata" @error="error='Video gagal diputar. Gunakan MP4 H.264 dengan audio AAC.'"></video>
        <audio v-else-if="importedItem.kind==='audio'" :src="importedUrl" class="w-full" controls preload="metadata" @error="error='Audio gagal diputar.'"></audio>
      </section>

      <template v-else-if="screen==='lesson' && active">
        <button class="btn-alt" @click="show('materials')">← Daftar materi</button>
        <article class="panel space-y-3">
          <p class="overline">Bab {{ active.chapter }}</p>
          <h2 class="heading">{{ active.title }}</h2>
          <h3 class="font-bold">Tujuan pembelajaran</h3><p>{{ active.objective }}</p>
          <h3 class="font-bold">Materi</h3><p class="whitespace-pre-wrap">{{ active.body }}</p>
          <template v-if="active.summary!==active.body"><h3 class="font-bold">Ringkasan</h3><p class="whitespace-pre-wrap">{{ active.summary }}</p></template>
          <p v-if="active.source_page" class="text-sm">Halaman rujukan buku {{ active.source_page }}</p>
          <template v-for="file in media" :key="file.id">
            <div v-if="store.mediaUrl(file)">
              <img v-if="file.kind==='image'" class="max-h-96 rounded-lg object-contain" :src="store.mediaUrl(file)" :alt="file.name">
              <video v-else-if="file.kind==='video'" class="w-full rounded-lg" :src="store.mediaUrl(file)" controls playsinline preload="metadata"></video>
              <button v-else class="btn-alt" @click="openPdf(file)">Buka PDF · {{ file.name }}</button>
            </div>
            <p v-else class="notice">{{ file.name }} belum tersimpan. Sinkronkan saat di Wi-Fi sekolah.</p>
          </template>
          <button v-if="store.student" class="btn-alt" @click="show('assessments');assessmentMaterial=active.id">TP dan asesmen materi ini</button>
          <button v-if="store.student" class="btn" :disabled="busy || progress(active.id)===100" @click="record('progress',{material_id:active.id,percent:100},'Materi ditandai selesai.')">{{ progress(active.id)===100 ? 'Materi selesai' : 'Tandai selesai' }}</button>
        </article>
        <section v-if="questions.length" class="panel space-y-3">
          <h2 class="heading">Latihan</h2>
          <form v-for="row in questions" :key="row.id" class="space-y-2 border-b pb-3" @submit.prevent="record('answer',{question_id:row.id,choice:Number(choice[row.id])},'Jawaban tersimpan. Nilai tersedia setelah sinkronisasi.')">
            <fieldset><legend class="mb-2 font-semibold">{{ row.prompt }}</legend>
              <label v-for="(option,index) in row.choices" :key="index" class="mb-1 flex items-center gap-2"><input v-model="choice[row.id]" type="radio" :name="row.id" :value="index" required> {{ option }}</label>
            </fieldset>
            <button class="btn-alt" :disabled="busy || !store.student">Simpan jawaban</button>
            <p v-for="answer in store.view.answers.filter(a=>a.question_id===row.id).slice(0,1)" :key="answer.id" class="text-sm">
              {{ answer.local ? 'Jawaban menunggu penilaian server.' : ((answer.correct?'Benar. ':'Belum tepat. ') + (answer.feedback || '')) }}
            </p>
          </form>
        </section>
        <form v-if="store.student" class="panel space-y-3" @submit.prevent="saveReflection">
          <h2 class="heading">Refleksi pembelajaran</h2>
          <label>Apa hal paling penting yang saya pelajari hari ini?<textarea v-model="reflection.important" rows="3" maxlength="3000" required></textarea></label>
          <label>Bagian mana yang paling saya pahami?<textarea v-model="reflection.understood" rows="3" maxlength="3000" required></textarea></label>
          <label>Bagian mana yang masih sulit dipahami?<textarea v-model="reflection.difficult" rows="3" maxlength="3000" required></textarea></label>
          <label>Pertanyaan apa yang masih ingin saya tanyakan?<textarea v-model="reflection.questions" rows="3" maxlength="3000" required></textarea></label>
          <label>Bagaimana perasaan saya saat mempelajari materi ini?<textarea v-model="reflection.feelings" rows="2" maxlength="1000" required></textarea></label>
          <label>Apa rencana saya untuk meningkatkan pemahaman?<textarea v-model="reflection.plan" rows="3" maxlength="3000" required></textarea></label>
          <button class="btn" :disabled="busy">Simpan refleksi</button>
        </form>
        <section v-if="store.view.reflection_entries.some(row=>row.material_id===active.id)" class="panel space-y-2">
          <h2 class="heading">Tanggapan guru</h2>
          <p v-for="row in store.view.reflection_entries.filter(entry=>entry.material_id===active.id).slice(0,3)" :key="row.id" class="rounded-lg bg-leaf p-3">{{ row.teacher_feedback || 'Refleksi tersimpan. Tanggapan guru belum diberikan.' }}</p>
        </section>
      </template>

      <AssessmentPage v-else-if="screen==='assessments'" :material-id="assessmentMaterial"/>

      <section v-else-if="screen==='assignments'" class="panel space-y-3">
        <h2 class="heading">Tugas</h2>
        <p v-if="!store.view.assignments.length">Belum ada tugas.</p>
        <details v-for="row in store.view.assignments" :key="row.id" class="border-b py-2">
          <summary class="cursor-pointer font-bold">{{ row.title }} · {{ submitted(row.id).length ? 'Dikerjakan' : 'Belum selesai' }}</summary>
          <p class="mt-2 whitespace-pre-wrap">{{ row.instructions }}</p>
          <p v-if="row.due_at" class="text-sm">Tenggat {{ date(row.due_at.replace(' ','T')) }}</p>
          <p v-for="result in submitted(row.id).slice(0,1)" :key="result.id" class="my-2 rounded-lg bg-leaf p-2 text-sm">{{ result.local ? 'Tersimpan di HP' : 'Diterima server' }} · {{ result.body }}</p>
          <form class="my-2 space-y-2" @submit.prevent="record('submission',{assignment_id:row.id,body:taskBody[row.id]},'Tugas tersimpan di HP.')">
            <label>Jawaban tugas<textarea v-model="taskBody[row.id]" rows="4" maxlength="20000" required></textarea></label>
            <button class="btn-alt" :disabled="busy || !store.student">{{ submitted(row.id).length ? 'Kirim revisi' : 'Simpan tugas' }}</button>
          </form>
        </details>
      </section>

      <section v-else-if="screen==='messages'" class="panel space-y-3">
        <h2 class="heading">Pesan dan bimbingan</h2>
        <p v-if="!messages.length">Belum ada pesan.</p>
        <details v-for="row in messages" :key="row.id" class="border-b py-2" @toggle="$event.target.open && read(row)">
          <summary class="cursor-pointer font-bold">{{ row.title }} <span v-if="unread(row.id)" class="tag">Baru</span></summary>
          <p class="text-sm">{{ row.sender_name }} · {{ row.kind || 'Pesan' }} · {{ date(row.created_at) }}</p>
          <p class="my-2 whitespace-pre-wrap">{{ row.body }}</p>
          <p v-if="row.local" class="text-sm">Tersimpan di HP · {{ row.sync_status }}</p>
          <button v-if="row.sender_role!=='student'" class="btn-alt" @click="writeTo(row)">Balas</button>
        </details>
        <form v-if="store.student" id="compose" class="space-y-2 rounded-lg bg-paper p-3" @submit.prevent="sendMessage">
          <h3 class="font-bold">{{ message.reply_to?'Balas pesan':'Tanya guru' }}</h3>
          <label>Judul<input v-model="message.title" maxlength="150" required></label>
          <label>Isi pesan<textarea v-model="message.body" rows="4" maxlength="10000" required></textarea></label>
          <button class="btn" :disabled="busy">Simpan untuk dikirim</button>
          <button v-if="message.reply_to" type="button" class="btn-alt ml-2" @click="message={title:'',body:'',reply_to:null}">Batal balas</button>
        </form>
      </section>

      <section v-else-if="screen==='settings'" class="space-y-3">
        <div class="panel space-y-3">
          <h2 class="heading">Server sekolah</h2>
          <p>Hubungkan ke Wi-Fi sekolah. Alamat terakhir {{ store.meta.origin || 'belum diatur' }}.</p>
          <button class="btn-alt" :disabled="busy || store.running" @click="find">Cari server</button>
          <div v-if="store.discovery.length>1" class="flex flex-wrap gap-2">
            <button v-for="row in store.discovery" :key="row.url" class="btn-alt" @click="origin=row.url">{{ row.url }}</button>
          </div>
          <form class="space-y-3" @submit.prevent="attempt(()=>store.updateAddress(origin))">
            <label>Alamat IPv4 dan port<input v-model="origin" placeholder="192.168.137.1:8001" inputmode="url" required></label>
            <button class="btn-alt" :disabled="busy || store.running">Ubah alamat</button>
            <button type="button" class="btn-alt ml-2" :disabled="busy || store.running" @click="nis=store.student.nis;loginMode=true">Masuk ulang</button>
          </form>
        </div>
        <div v-if="store.student" class="panel space-y-3">
          <h2 class="heading">Sinkronisasi</h2>
          <p>Terakhir berhasil {{ date(store.meta.last_sync) }}</p>
          <p>{{ store.pending }} menunggu · {{ store.failed }} gagal</p>
          <button class="btn" :disabled="busy || store.running || !store.connected || !store.meta.token" @click="attempt(()=>store.sync())">Sinkronkan sekarang</button>
          <button v-if="store.failed || store.pending" class="btn-alt ml-2" :disabled="busy || store.running" @click="attempt(()=>store.retry())">Coba ulang antrian</button>
          <details v-if="store.queue.some(row=>row.error)" class="text-sm"><summary>Rincian masalah antrian</summary>
            <p v-for="row in store.queue.filter(r=>r.error)" :key="row.id" class="py-1">{{ row.kind }} · {{ row.status }} · {{ row.error }}</p>
          </details>
        </div>
        <div class="panel space-y-3">
          <h2 class="heading">Cadangan perangkat</h2>
          <button class="btn-alt" :disabled="busy || store.running || !store.student" @click="backup">Simpan JSON</button>
          <label>Pulihkan JSON<input type="file" accept="application/json,.json" :disabled="busy || store.running" @change="restore"></label>
          <p class="text-sm">Cadangan memuat data SQLite dan antrian. Media dapat diunduh ulang setelah tersambung.</p>
        </div>
      </section>
      <section v-else-if="screen==='lesson'" class="panel"><p>Materi tidak lagi tersedia.</p><button class="btn-alt mt-2" @click="show('materials')">Daftar materi</button></section>
    </main>
  </div>
</template>
