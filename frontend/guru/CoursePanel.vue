<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { call } from './store.js';

const props = defineProps({
    compact: {type: Boolean, default: false},
    initialCourseId: {type: [String, Number], default: ''},
});
const emit = defineEmits(['navigate', 'open-course']);

const courses = ref([]);
const detail = ref(null);
const tab = ref('content');
const busy = ref(false);
const error = ref('');
const tabs = [
    ['content', 'Konten'],
    ['meetings', 'Jadwal & Presensi'],
    ['students', 'Peserta'],
    ['grades', 'Nilai & Ketuntasan'],
];
const typeLabel = {formatif: 'Formatif', sumatif: 'Sumatif', diagnostik: 'Diagnostik', remedial: 'Remedial'};
const today = new Date().toISOString().slice(0, 10);
const upcoming = computed(() => (detail.value?.meetings || []).filter(row => row.date >= today && row.status === 'scheduled'));
const past = computed(() => (detail.value?.meetings || []).filter(row => row.date < today).reverse());

function dateLabel(value) {
    if (!value) return '';
    return new Date(value + 'T00:00:00').toLocaleDateString('id-ID', {weekday: 'short', day: 'numeric', month: 'short'});
}
function dueLabel(value) {
    if (!value) return 'tanpa tenggat';
    return 'tenggat ' + new Date(value.replace(' ', 'T')).toLocaleDateString('id-ID', {day: 'numeric', month: 'short'});
}
async function run(work) {
    busy.value = true;
    error.value = '';
    try { await work(); } catch (e) { error.value = e.message; } finally { busy.value = false; }
}
function loadCourses() {
    return run(async () => { courses.value = await call('courses'); });
}
function openCourse(id) {
    if (props.compact) { emit('open-course', id); return; }
    return run(async () => {
        detail.value = await call('courses/' + id);
        tab.value = 'content';
        window.scrollTo({top: 0, behavior: 'smooth'});
    });
}
function go(screen, options = {}) { emit('navigate', screen, options); }

// Prasyarat bab ("Ingat kembali" di portal siswa). Hanya pengingat, tidak mengunci bab.
const strengthLabel = {wajib: 'Wajib', lunak: 'Membantu'};
const editing = ref('');
const draft = ref({prerequisite_id: '', strength: 'wajib', reason: ''});
function materialLabel(m) { return `Kelas ${m.grade} · Bab ${m.chapter} · ${m.title}`; }
function prereqOptions(chapter) {
    const taken = new Set(chapter.prerequisites.map(p => p.material_id));
    return (detail.value?.subject_materials || []).filter(m => m.id !== chapter.id && !taken.has(m.id));
}
function toggleEditor(chapter) {
    editing.value = editing.value === chapter.id ? '' : chapter.id;
    draft.value = {prerequisite_id: '', strength: 'wajib', reason: ''};
}
function savePrerequisite(chapter) {
    if (!draft.value.prerequisite_id) return;
    return run(async () => {
        chapter.prerequisites = await call(`courses/${detail.value.course.id}/prerequisites`, 'POST', {material_id: chapter.id, ...draft.value});
        draft.value = {prerequisite_id: '', strength: 'wajib', reason: ''};
    });
}
function removePrerequisite(chapter, item) {
    if (!window.confirm(`Hapus prasyarat "${item.title}"?`)) return;
    return run(async () => {
        await call(`courses/${detail.value.course.id}/prerequisites/${item.id}`, 'DELETE');
        chapter.prerequisites = chapter.prerequisites.filter(p => p.id !== item.id);
    });
}
function addAssignment(chapter) {
    go('assignments', {create: true, prefill: {material_id: chapter.id, classroom_id: detail.value.course.classroom_id, published: true}});
}

onMounted(async () => {
    await loadCourses();
    if (props.initialCourseId) await openCourse(props.initialCourseId);
    else if (!props.compact && courses.value.length === 1) await openCourse(courses.value[0].id);
});
watch(() => props.initialCourseId, id => { if (id && !props.compact) openCourse(id); });
</script>

<template>
  <section class="course-panel space-y-4" :aria-busy="busy">
    <p v-if="error" class="rounded-xl bg-red-50 p-3 text-sm text-red-800" role="alert">{{ error }}</p>

    <!-- Daftar kursus -->
    <section v-if="!detail" :class="compact ? '' : 'panel'" class="space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="heading">Kursus saya</h2>
        <button v-if="compact && courses.length" type="button" class="btn-alt" @click="go('my-courses')">Lihat semua</button>
      </div>
      <p v-if="busy && !courses.length" class="loading-state" role="status">Memuat kursus…</p>
      <p v-else-if="!courses.length" class="text-sm text-stone-600">Belum ada kursus aktif. Admin dapat menetapkan guru pengampu di menu Kursus.</p>
      <div class="course-grid">
        <button v-for="row in courses" :key="row.id" type="button" class="course-card" @click="openCourse(row.id)">
          <span class="course-card-subject">{{ row.subject }}</span>
          <strong>Kelas {{ row.classroom }}</strong>
          <small>{{ row.students }} siswa<span v-if="row.teacher"> · {{ row.teacher }}</span></small>
          <small v-if="row.next_meeting">Pertemuan berikutnya: {{ dateLabel(row.next_meeting.date) }} {{ row.next_meeting.start }}</small>
          <span v-if="row.pending_reviews" class="course-badge">{{ row.pending_reviews }} perlu dinilai</span>
        </button>
      </div>
    </section>

    <!-- Halaman kursus -->
    <template v-else>
      <section class="panel space-y-3">
        <button type="button" class="btn-alt" @click="detail=null">← Semua kursus</button>
        <div>
          <p class="text-sm font-semibold uppercase tracking-wide text-stone-500">{{ detail.course.subject }}</p>
          <h2 class="heading">Kelas {{ detail.course.classroom }}</h2>
          <p class="text-sm text-stone-600">{{ detail.students.length }} siswa<span v-if="detail.course.teacher"> · Guru pengampu {{ detail.course.teacher }}</span></p>
          <p v-if="detail.course.progression==='mandiri'" class="mt-1 text-sm rounded-lg bg-emerald-50 px-3 py-2 text-emerald-900">🚀 Alur mandiri (akselerasi): pekan berikutnya terbuka otomatis bagi peserta yang semua tugasnya di pekan sebelumnya dinilai ≥ {{ detail.course.kkm }}. Pada pekan tanpa tugas, peserta cukup menandai "Selesai dipelajari"; tambahkan tugas (misalnya UTS/UAS) bila pekan itu harus dinilai.</p>
        </div>
        <button v-if="detail.course.pending_reviews" type="button" class="course-alert" @click="go('assessments')">
          {{ detail.course.pending_reviews }} jawaban menunggu dinilai · Buka penilaian
        </button>
        <nav class="course-tabs" aria-label="Bagian kursus">
          <button v-for="[key,label] in tabs" :key="key" type="button" :class="{'is-active':tab===key}" :aria-current="tab===key?'page':undefined" @click="tab=key">{{ label }}</button>
        </nav>
      </section>

      <!-- Konten -->
      <section v-if="tab==='content'" class="space-y-3">
        <p v-if="!detail.semesters.length" class="panel text-sm">Belum ada modul untuk mapel dan tingkat kelas ini. Buat modul di menu Materi.</p>
        <section v-for="semester in detail.semesters" :key="semester.semester" class="panel space-y-3">
          <h3 class="text-lg font-semibold">Semester {{ semester.semester }}</h3>
          <details v-for="module in semester.modules" :key="module.id" class="course-module" open>
            <summary>{{ module.title }} <span v-if="!module.published" class="course-draft">Draf</span></summary>
            <p v-if="!module.chapters.length" class="text-sm text-stone-600">Belum ada bab.</p>
            <article v-for="chapter in module.chapters" :key="chapter.id" class="course-chapter">
              <header>
                <strong>Bab {{ chapter.chapter }} · {{ chapter.title }}</strong>
                <span v-if="chapter.element" class="course-element">{{ chapter.element }}</span>
                <span v-if="!chapter.published" class="course-draft">Draf</span>
              </header>
              <ul class="course-items">
                <li><span class="course-kind">Prasyarat</span>
                  <template v-if="chapter.prerequisites.length">
                    <span v-for="(p,i) in chapter.prerequisites" :key="p.id" :title="p.reason || ''"><span v-if="i">, </span>K{{ p.grade }} Bab {{ p.chapter }} <span :class="'course-strength is-'+p.strength">{{ strengthLabel[p.strength] }}</span></span>
                  </template>
                  <span v-else class="text-stone-500">tidak ada (bab dapat dipelajari mandiri)</span>
                </li>
                <li v-if="chapter.approach"><span class="course-kind">Pendekatan</span>
                  <details class="course-approach"><summary>{{ chapter.approach.core }}</summary>
                    <p v-if="chapter.approach.activities">{{ chapter.approach.activities }}</p>
                    <p v-if="chapter.approach.evidence"><strong>Bukti belajar:</strong> {{ chapter.approach.evidence }}</p>
                  </details>
                </li>
                <li v-if="chapter.objectives.length"><span class="course-kind">TP</span>{{ chapter.objectives.map(tp=>tp.code).join(', ') }}</li>
                <li><span class="course-kind">Materi</span><a :href="'/guru/pratinjau/materi/'+chapter.id" target="_blank" rel="noopener">Lihat seperti siswa</a><span v-if="chapter.attachments"> · {{ chapter.attachments }} lampiran</span></li>
                <li v-for="m in chapter.meetings" :key="m.id"><span class="course-kind">Pertemuan</span>{{ dateLabel(m.date) }} {{ m.start }}–{{ m.end }}<span v-if="m.status==='cancelled'"> (batal)</span></li>
                <li v-for="a in chapter.assignments" :key="a.id"><span class="course-kind">Tugas</span>{{ a.title }} · {{ dueLabel(a.due_at) }}<span v-if="!a.published" class="course-draft">Draf</span></li>
                <li v-for="a in chapter.assessments" :key="a.id"><span class="course-kind">{{ typeLabel[a.type] || 'Asesmen' }}</span>{{ a.title }}<span v-if="a.all_classes"> · semua kelas</span><span v-if="!a.published" class="course-draft">Belum terbit</span></li>
              </ul>
              <div class="course-actions">
                <button type="button" class="btn-alt" @click="go('schedule')">+ Pertemuan</button>
                <button type="button" class="btn-alt" @click="addAssignment(chapter)">+ Tugas</button>
                <button type="button" class="btn-alt" @click="go('assessments')">+ Asesmen</button>
                <button type="button" class="btn-alt" @click="go('materials')">Ubah materi</button>
                <button type="button" class="btn-alt" :aria-expanded="editing===chapter.id" @click="toggleEditor(chapter)">Atur prasyarat</button>
              </div>
              <div v-if="editing===chapter.id" class="course-prereq-editor">
                <p class="text-sm text-stone-600">Prasyarat muncul di awal halaman materi siswa sebagai "Ingat kembali" beserta ringkasannya. Bab tidak dikunci. Pengaturan ini berlaku untuk semua kelas pada tingkat yang sama.</p>
                <ul v-if="chapter.prerequisites.length" class="course-items">
                  <li v-for="p in chapter.prerequisites" :key="p.id">
                    <span :class="'course-strength is-'+p.strength">{{ strengthLabel[p.strength] }}</span>
                    Kelas {{ p.grade }} · Bab {{ p.chapter }} · {{ p.title }}<span v-if="p.reason" class="text-stone-500"> · {{ p.reason }}</span>
                    <button type="button" class="course-link" :disabled="busy" @click="removePrerequisite(chapter,p)">Hapus</button>
                  </li>
                </ul>
                <form class="course-prereq-form" @submit.prevent="savePrerequisite(chapter)">
                  <label>Bab prasyarat<select v-model="draft.prerequisite_id" required><option value="">Pilih bab</option><option v-for="m in prereqOptions(chapter)" :key="m.id" :value="m.id">{{ materialLabel(m) }}</option></select></label>
                  <label>Kekuatan<select v-model="draft.strength"><option value="wajib">Wajib dikuasai</option><option value="lunak">Membantu</option></select></label>
                  <label class="is-wide">Alasan (tampil ke siswa)<input v-model="draft.reason" maxlength="1000" placeholder="Mis. Ilmu kalam membahas sifat-sifat Allah"></label>
                  <button type="submit" class="btn" :disabled="busy || !draft.prerequisite_id">Tambah prasyarat</button>
                </form>
              </div>
            </article>
          </details>
        </section>
      </section>

      <!-- Jadwal -->
      <section v-else-if="tab==='meetings'" class="panel space-y-3">
        <div class="flex flex-wrap gap-2"><button type="button" class="btn" @click="go('schedule')">Atur jadwal</button><button type="button" class="btn-alt" @click="go('attendance')">Monitoring presensi</button></div>
        <h3 class="font-semibold">Akan datang</h3>
        <p v-if="!upcoming.length" class="text-sm text-stone-600">Belum ada pertemuan terjadwal.</p>
        <ul class="course-items"><li v-for="m in upcoming" :key="m.id"><span class="course-kind">{{ dateLabel(m.date) }}</span>{{ m.start }}–{{ m.end }}<span v-if="m.topic"> · {{ m.topic }}</span></li></ul>
        <h3 class="font-semibold">Sudah lewat</h3>
        <p v-if="!past.length" class="text-sm text-stone-600">Belum ada.</p>
        <ul class="course-items"><li v-for="m in past.slice(0,20)" :key="m.id"><span class="course-kind">{{ dateLabel(m.date) }}</span>{{ m.start }}–{{ m.end }}<span v-if="m.topic"> · {{ m.topic }}</span><span v-if="m.status==='cancelled'"> (batal)</span></li></ul>
      </section>

      <!-- Peserta -->
      <section v-else-if="tab==='students'" class="panel space-y-3">
        <p class="text-sm text-stone-600">Pilih nama siswa untuk membuka jurnal perkembangan belajarnya.</p>
        <p v-if="!detail.students.length" class="text-sm">Belum ada siswa aktif di kelas ini.</p>
        <ol class="course-students">
          <li v-for="s in detail.students" :key="s.id"><button type="button" @click="go('journal',{studentId:s.id})"><strong>{{ s.name }}</strong><small>NIS {{ s.nis }}</small></button></li>
        </ol>
      </section>

      <!-- Nilai -->
      <section v-else-if="tab==='grades'" class="panel space-y-3">
        <p class="text-sm text-stone-600">Ketuntasan dihitung per TP dari asesmen sumatif dan remedial.</p>
        <div class="flex flex-wrap gap-2">
          <button type="button" class="btn" @click="go('reports')">Laporan ketuntasan kelas</button>
          <button type="button" class="btn-alt" @click="go('journal')">Jurnal, analitik dan remedial</button>
          <button type="button" class="btn-alt" @click="go('assessments')">Penilaian asesmen</button>
        </div>
      </section>
    </template>
  </section>
</template>

<style scoped>
.course-grid { display:grid; gap:.75rem; grid-template-columns:repeat(auto-fill,minmax(14rem,1fr)); }
.course-card { display:grid; gap:.25rem; text-align:left; border:1px solid #d7e3da; border-radius:1rem; background:#fff; padding:1rem; color:#1f3b30; transition:transform .18s,box-shadow .18s,border-color .18s; }
.course-card:hover { transform:translateY(-2px); border-color:#0F5A43; box-shadow:0 7px 16px rgb(15 50 37 / 12%); }
.course-card strong { font-size:1.15rem; }
.course-card small { color:#5f6f66; }
.course-card-subject { font-size:.75rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:#0F5A43; }
.course-badge,.course-alert { justify-self:start; border-radius:999px; background:#fef3c7; color:#78350f; font-size:.8rem; font-weight:700; padding:.2rem .6rem; }
.course-alert { padding:.5rem .9rem; border:0; }
.course-tabs { display:flex; flex-wrap:wrap; gap:.4rem; }
.course-tabs button { border:1px solid #cfdcd3; border-radius:999px; padding:.45rem .9rem; font-weight:600; color:#0F5A43; background:#fff; }
.course-tabs button.is-active { background:#0F5A43; color:#fff; border-color:#0F5A43; }
.course-module>summary { cursor:pointer; font-weight:700; padding:.4rem 0; }
.course-chapter { border-top:1px solid #e5ece7; padding:.75rem 0; display:grid; gap:.5rem; }
.course-chapter header { display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; }
.course-items { display:grid; gap:.3rem; font-size:.9rem; }
.course-items a { color:#0F5A43; text-decoration:underline; }
.course-kind { display:inline-block; min-width:5.5rem; margin-right:.5rem; font-size:.72rem; font-weight:700; text-transform:uppercase; color:#5f6f66; }
.course-draft { margin-left:.4rem; border-radius:999px; background:#eef2ef; padding:.05rem .45rem; font-size:.7rem; font-weight:700; color:#5f6f66; }
.course-actions { display:flex; flex-wrap:wrap; gap:.4rem; }
.course-actions .btn-alt { min-height:2.25rem; padding:.25rem .7rem; font-size:.8rem; }
.course-element { border-radius:999px; background:#e7f2ec; padding:.05rem .55rem; font-size:.72rem; font-weight:700; color:#0F5A43; }
.course-strength { border-radius:999px; padding:0 .4rem; font-size:.7rem; font-weight:700; }
.course-strength.is-wajib { background:#0F5A43; color:#fff; }
.course-strength.is-lunak { border:1px solid #0F5A43; color:#0F5A43; }
.course-approach { display:inline-block; vertical-align:top; max-width:46rem; }
.course-approach summary { cursor:pointer; color:#0F5A43; font-weight:600; }
.course-approach p { margin:.3rem 0; color:#3d4c44; }
.course-prereq-editor { display:grid; gap:.6rem; border:1px solid #d7e3da; border-radius:.75rem; background:#f7faf8; padding:.75rem; }
.course-prereq-form { display:grid; gap:.5rem; grid-template-columns:repeat(auto-fit,minmax(min(100%,14rem),1fr)); align-items:end; }
.course-prereq-form label { display:grid; gap:.2rem; font-size:.8rem; font-weight:600; }
.course-prereq-form .is-wide { grid-column:1/-1; }
.course-link { margin-left:.4rem; border:0; background:none; color:#b42318; font-size:.8rem; text-decoration:underline; }
.course-students { display:grid; gap:.4rem; grid-template-columns:repeat(auto-fill,minmax(14rem,1fr)); counter-reset:student; }
.course-students button { display:grid; width:100%; text-align:left; border:1px solid #e3eae4; border-radius:.75rem; padding:.5rem .75rem; background:#fff; }
.course-students small { color:#708077; }
</style>
