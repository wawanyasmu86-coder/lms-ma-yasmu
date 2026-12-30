<script setup>
import { computed, onMounted, ref } from 'vue';
import { call } from './store.js';

const emit = defineEmits(['navigate']);
const data = ref({year:'',years:[],days:[],periods:[],breaks:[],classes:[],codes:[],slots:[],subjects:[],teachers:[],can_edit:false});
const busy = ref(false), error = ref(''), notice = ref('');
const view = ref('day');
const day = ref(Math.min(6, Math.max(1, ((new Date().getDay() + 6) % 7) + 1)));
const classLabel = ref('');
const editing = ref(null);
const editCode = ref('');
const legendOpen = ref(false);
const ymd = d => `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`;
const nextMonday = (() => { const d = new Date(); d.setDate(d.getDate() + ((8 - d.getDay()) % 7 || 7)); return d; })();
const semesterEnd = d => d.getMonth() >= 6 ? new Date(d.getFullYear(), 11, 31) : new Date(d.getFullYear(), 5, 30);
const gen = ref({from: ymd(nextMonday), to: ymd(semesterEnd(nextMonday)), code: ''});

const PALETTE = ['#dbe9f6','#f6b26b','#ffd966','#4a86e8','#6fa8dc','#93c47d','#e2efd9','#f9cb9c','#8e7cc3','#7f6000','#ff4d4d','#38761d','#1c4587','#434343','#9fc5e8','#c27ba0','#b6d7a8','#ead1dc'];
const DARK = new Set(['#4a86e8','#8e7cc3','#7f6000','#ff4d4d','#38761d','#1c4587','#434343']);
function colorOf(code) {
    const n = parseInt(String(code).replace(/\D/g,''), 10) || 0;
    const bg = PALETTE[(n - 1 + PALETTE.length) % PALETTE.length];
    return {background:bg, color:DARK.has(bg) ? '#fff' : '#1d2a22'};
}
const lessonPeriods = computed(() => data.value.periods.filter(p => p.period > 0));
const breakAfter = computed(() => Object.fromEntries((data.value.breaks || []).map(b => [b.after, b])));
const slotMap = computed(() => Object.fromEntries(data.value.slots.map(s => [`${s.class_label}|${s.day}|${s.period}`, s])));
const slot = (label, d, period) => slotMap.value[`${label}|${d}|${period}`];
const codeInfo = computed(() => Object.fromEntries(data.value.codes.map(c => [c.code, c])));
const dayName = d => data.value.days.find(x => x.day === d)?.name || '';
const dayInfo = computed(() => data.value.days.find(x => x.day === day.value) || {});
const lastPeriod = d => Math.max(0, ...data.value.slots.filter(s => s.day === d).map(s => s.period));
const visiblePeriods = computed(() => {
    const max = view.value === 'day' ? lastPeriod(day.value) : Math.max(...[1,2,3,4,5,6].map(lastPeriod));
    return lessonPeriods.value.filter(p => p.period <= Math.max(max, 8));
});
const codeLabel = code => { const c = codeInfo.value[code]; return c ? (c.subject || c.label || '') : ''; };
const mySlots = computed(() => {
    const out = [];
    for (const d of data.value.days) {
        const rows = data.value.slots.filter(s => s.mine && s.day === d.day).sort((a,b) => a.class_label.localeCompare(b.class_label) || a.period - b.period);
        const blocks = [];
        for (const s of rows) {
            const last = blocks[blocks.length-1];
            if (last && last.class_label === s.class_label && last.code === s.code && last.periods[last.periods.length-1] === s.period-1 && !breakAfter.value[s.period-1]) { last.periods.push(s.period); last.end = s.end; }
            else blocks.push({...s, periods:[s.period]});
        }
        blocks.sort((a,b) => a.start.localeCompare(b.start));
        if (blocks.length) out.push({day:d.day, name:d.name, blocks});
    }
    return out;
});
const myCount = computed(() => mySlots.value.reduce((n, d) => n + d.blocks.reduce((m, b) => m + b.periods.length, 0), 0));

async function load(year = '') {
    busy.value = true; error.value = '';
    try {
        data.value = await call('timetable' + (year ? '?year=' + encodeURIComponent(year) : ''));
        if (!classLabel.value) classLabel.value = data.value.classes[0]?.label || '';
        if (!data.value.can_edit && data.value.slots.some(s => s.mine) && view.value === 'day' && !year) view.value = 'mine';
    } catch (e) { error.value = e.message; }
    finally { busy.value = false; }
}
async function run(work, message) {
    busy.value = true; error.value = ''; notice.value = '';
    try { await work(); if (message) notice.value = message; }
    catch (e) { error.value = e.message; }
    finally { busy.value = false; }
}
function openCell(label, d, period) {
    if (!data.value.can_edit) return;
    editing.value = {label, day:d, period};
    editCode.value = slot(label, d, period)?.code || '';
}
function saveCell() {
    const target = editing.value;
    run(async () => {
        await call('timetable/slot', 'PUT', {year:data.value.year, class_label:target.label, day:target.day, period:target.period, code:editCode.value.trim()});
        editing.value = null; await load(data.value.year);
    }, 'Jadwal diperbarui.');
}
function saveCode(row) {
    run(async () => {
        await call('timetable/code', 'PUT', {year:data.value.year, code:row.code, subject_id:row.subject_id || null, teacher_id:row.teacher_id || null, label:row.label || null});
        await load(data.value.year);
    }, `Kode ${row.code} disimpan.`);
}
function saveDay() {
    const d = dayInfo.value;
    run(async () => { await call('timetable/day', 'PUT', {year:data.value.year, day:d.day, opening:d.opening || null, piket:d.piket || null}); }, 'Keterangan hari disimpan.');
}
function generate() {
    if (!confirm(`Buat pertemuan di kalender dari ${gen.value.from} sampai ${gen.value.to}? Pertemuan yang sudah ada atau bentrok dilewati.`)) return;
    run(async () => {
        const result = await call('timetable/generate', 'POST', {year:data.value.year, ...gen.value, code:gen.value.code || null});
        notice.value = `${result.created} pertemuan dibuat, ${result.skipped} dilewati karena sudah ada/bentrok.`
            + (result.unmapped?.length && data.value.can_edit ? ` Kode belum punya mapel/guru: ${result.unmapped.join(', ')}.` : '');
    });
}
onMounted(() => load());
</script>

<template>
  <section class="panel space-y-4 timetable-panel">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div><p class="overline text-gold">RUANG GURU</p><h2 class="heading">Jadwal Mingguan</h2>
        <p class="text-sm text-stone-600">Jadwal pelajaran sekolah tahun {{ data.year }} sebagai acuan pertemuan tiap kelas setiap minggu. Kode: nomor guru + huruf mapel (01 = Akidah Akhlak).</p></div>
      <div class="flex flex-wrap gap-2"><button class="btn-alt" @click="emit('navigate','schedule')">Buka Jadwal Pembelajaran (kalender)</button></div>
    </div>
    <p v-if="error" class="toast toast-error" role="alert">{{ error }}</p><p v-if="notice" class="toast toast-success" role="status">{{ notice }}</p>

    <div class="flex flex-wrap items-end gap-2">
      <div class="flex flex-wrap gap-2" role="tablist" aria-label="Tampilan jadwal">
        <button v-if="data.slots.some(s=>s.mine)" class="btn-alt" :class="view==='mine'?'is-on':''" @click="view='mine'">Jadwal saya ({{ myCount }} JP)</button>
        <button class="btn-alt" :class="view==='day'?'is-on':''" @click="view='day'">Per hari</button>
        <button class="btn-alt" :class="view==='class'?'is-on':''" @click="view='class'">Per kelas</button>
      </div>
      <label v-if="data.years.length>1">Tahun<select :value="data.year" @change="load($event.target.value)"><option v-for="y in data.years" :key="y" :value="y">{{ y }}</option></select></label>
      <button class="btn-alt" @click="legendOpen=!legendOpen">{{ legendOpen ? 'Tutup' : 'Lihat' }} keterangan kode</button>
    </div>

    <p v-if="busy && !data.slots.length" class="loading-state">Memuat jadwal…</p>

    <template v-if="view==='day'">
      <div class="flex flex-wrap gap-2"><button v-for="d in data.days" :key="d.day" class="btn-alt" :class="day===d.day?'is-on':''" @click="day=d.day">{{ d.name }}</button></div>
      <div class="overflow-auto"><table class="timetable">
        <thead><tr><th>Waktu</th><th>JP</th><th v-for="c in data.classes" :key="c.label">{{ c.label }}<small v-if="!c.classroom_id" class="block text-red-200">belum ada di LMS</small></th></tr></thead>
        <tbody>
          <tr class="is-opening"><td>07.00–07.30</td><td>PRA</td><td :colspan="data.classes.length">{{ dayInfo.opening || '—' }}</td></tr>
          <template v-for="p in visiblePeriods" :key="p.period">
            <tr><td>{{ p.start }}–{{ p.end }}</td><td>{{ p.period }}</td>
              <td v-for="c in data.classes" :key="c.label" class="timetable-cell" :class="{'is-mine':slot(c.label,day,p.period)?.mine,'is-edit':data.can_edit}" :style="slot(c.label,day,p.period)?colorOf(slot(c.label,day,p.period).code):{}"
                :title="slot(c.label,day,p.period) ? `${slot(c.label,day,p.period).code} · ${codeLabel(slot(c.label,day,p.period).code) || 'mapel belum diisi'}${slot(c.label,day,p.period).teacher?' · '+slot(c.label,day,p.period).teacher:''}` : ''"
                @click="openCell(c.label,day,p.period)">{{ slot(c.label,day,p.period)?.code || '' }}</td></tr>
            <tr v-if="breakAfter[p.period]" class="is-break"><td>{{ breakAfter[p.period].start }}–{{ breakAfter[p.period].end }}</td><td></td><td :colspan="data.classes.length">ISTIRAHAT</td></tr>
          </template>
          <tr class="is-opening"><td>Piket</td><td></td><td :colspan="data.classes.length">{{ dayInfo.piket || '—' }}</td></tr>
        </tbody></table></div>
      <div v-if="data.can_edit" class="flex flex-wrap items-end gap-2"><label>Kegiatan PRA {{ dayInfo.name }}<input v-model="dayInfo.opening" maxlength="120"></label><label>Piket<input v-model="dayInfo.piket" maxlength="120"></label><button class="btn-alt" :disabled="busy" @click="saveDay">Simpan keterangan hari</button></div>
    </template>

    <template v-else-if="view==='class'">
      <label class="max-w-xs">Kelas<select v-model="classLabel"><option v-for="c in data.classes" :key="c.label" :value="c.label">{{ c.label }}</option></select></label>
      <div class="overflow-auto"><table class="timetable">
        <thead><tr><th>Waktu</th><th>JP</th><th v-for="d in data.days" :key="d.day">{{ d.name }}</th></tr></thead>
        <tbody>
          <tr class="is-opening"><td>07.00–07.30</td><td>PRA</td><td v-for="d in data.days" :key="d.day">{{ d.opening || '—' }}</td></tr>
          <template v-for="p in visiblePeriods" :key="p.period">
            <tr><td>{{ p.start }}–{{ p.end }}</td><td>{{ p.period }}</td>
              <td v-for="d in data.days" :key="d.day" class="timetable-cell" :class="{'is-mine':slot(classLabel,d.day,p.period)?.mine,'is-edit':data.can_edit}" :style="slot(classLabel,d.day,p.period)?colorOf(slot(classLabel,d.day,p.period).code):{}" @click="openCell(classLabel,d.day,p.period)">
                <template v-if="slot(classLabel,d.day,p.period)"><b>{{ slot(classLabel,d.day,p.period).code }}</b><small v-if="codeLabel(slot(classLabel,d.day,p.period).code)" class="block">{{ codeLabel(slot(classLabel,d.day,p.period).code) }}</small></template></td></tr>
            <tr v-if="breakAfter[p.period]" class="is-break"><td>{{ breakAfter[p.period].start }}–{{ breakAfter[p.period].end }}</td><td></td><td :colspan="data.days.length">ISTIRAHAT</td></tr>
          </template>
        </tbody></table></div>
    </template>

    <template v-else>
      <p class="text-sm">Pertemuan Anda setiap minggu menurut jadwal sekolah. Gunakan tombol di bawah untuk membuatnya otomatis di kalender Jadwal Pembelajaran, lalu pilih materi/modul ajar tiap pertemuan.</p>
      <div class="grid gap-3 md:grid-cols-3">
        <article v-for="d in mySlots" :key="d.day" class="rounded-xl border border-stone-200 p-3"><h3 class="font-semibold">{{ d.name }}</h3>
          <p v-for="b in d.blocks" :key="b.class_label+b.start" class="mt-2 text-sm"><span class="timetable-chip" :style="colorOf(b.code)">{{ b.code }}</span> <b>{{ b.start }}–{{ b.end }}</b> · {{ b.class_label }} · JP {{ b.periods.join(', ') }} <span v-if="codeLabel(b.code)">· {{ codeLabel(b.code) }}</span></p></article>
      </div>
    </template>

    <section class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 space-y-2">
      <h3 class="font-semibold">Buat pertemuan di kalender dari jadwal mingguan</h3>
      <p class="text-sm">{{ data.can_edit ? 'Semua kode yang sudah punya mapel dan guru' : 'Hanya pertemuan Anda' }} dibuat sebagai jadwal pembelajaran per tanggal (JP berurutan digabung menjadi satu pertemuan). Presensi siswa terbuka otomatis sesuai jam, dan modul ajar bab dapat dipilih di tiap pertemuan. Pertemuan yang sudah ada atau bentrok dilewati.</p>
      <div class="flex flex-wrap items-end gap-2"><label>Mulai<input v-model="gen.from" type="date"></label><label>Sampai<input v-model="gen.to" type="date"></label>
        <label v-if="data.can_edit">Kode<select v-model="gen.code"><option value="">Semua kode</option><option v-for="c in data.codes" :key="c.code" :value="c.code">{{ c.code }}{{ c.subject ? ' · '+c.subject : '' }}</option></select></label>
        <button class="btn" :disabled="busy" @click="generate">Buat pertemuan</button></div>
    </section>

    <section v-if="legendOpen" class="space-y-2">
      <h3 class="font-semibold">Keterangan kode</h3>
      <p class="text-sm text-stone-600">Guru dapat dikosongkan bila mengikuti guru pengampu kursus mapel di tiap kelas.</p>
      <div class="overflow-auto"><table class="attendance-table"><thead><tr><th>Kode</th><th>Mata pelajaran</th><th>Guru</th><th>Keterangan</th><th v-if="data.can_edit"></th></tr></thead>
        <tbody><tr v-for="row in data.codes" :key="row.code"><td><span class="timetable-chip" :style="colorOf(row.code)">{{ row.code }}</span></td>
          <template v-if="data.can_edit">
            <td><select v-model="row.subject_id"><option :value="null">—</option><option v-for="s in data.subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select></td>
            <td><select v-model="row.teacher_id"><option :value="null">Ikuti guru kursus</option><option v-for="t in data.teachers" :key="t.id" :value="t.id">{{ t.name }}</option></select></td>
            <td><input v-model="row.label" maxlength="120" placeholder="Nama mapel/guru"></td><td><button class="btn-alt" :disabled="busy" @click="saveCode(row)">Simpan</button></td>
          </template>
          <template v-else><td>{{ row.subject || '—' }}</td><td>{{ row.teacher || 'Guru kursus' }}</td><td>{{ row.label || '—' }}</td></template>
        </tr></tbody></table></div>
    </section>

    <div v-if="editing" class="schedule-form-backdrop" @click.self="editing=null">
      <form class="panel schedule-form" @submit.prevent="saveCell"><h3 class="heading">{{ editing.label }} · {{ dayName(editing.day) }} · JP {{ editing.period }}</h3>
        <label>Kode guru/mapel<input v-model="editCode" maxlength="12" placeholder="Kosongkan untuk menghapus" list="timetable-codes" autofocus></label>
        <datalist id="timetable-codes"><option v-for="c in data.codes" :key="c.code" :value="c.code">{{ c.subject || c.label || '' }}</option></datalist>
        <div class="flex gap-2"><button class="btn" :disabled="busy">Simpan</button><button type="button" class="btn-alt" @click="editing=null">Batal</button></div>
      </form>
    </div>
  </section>
</template>

<style scoped>
.is-on{border-color:var(--color-pine,#1c5b43)!important;background:var(--color-pine,#1c5b43)!important;color:#fff!important}
.timetable{border-collapse:collapse;min-width:100%;font-size:.85rem}
.timetable th{background:#d92d2d;color:#fff;padding:.35rem .5rem;border:1px solid #fff;white-space:nowrap}
.timetable td{border:1px solid #d7ddd9;padding:.3rem .45rem;text-align:center;white-space:nowrap;min-width:3.4rem}
.timetable td:first-child{text-align:left;font-variant-numeric:tabular-nums}
.timetable-cell{font-weight:700}
.timetable-cell.is-edit{cursor:pointer}
.timetable-cell.is-mine{outline:3px solid #111;outline-offset:-3px}
.timetable .is-break td{background:#fff;font-style:italic;font-weight:700;letter-spacing:.1em}
.timetable .is-opening td{background:#fff36b;font-weight:700}
.timetable .is-opening td:first-child,.timetable .is-opening td:nth-child(2){background:#fff}
.timetable-chip{display:inline-block;border-radius:.35rem;padding:.05rem .45rem;font-weight:700}
</style>
