<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { call } from './store.js';

const LABELS = {present:'Hadir',permission:'Izin',sick:'Sakit',absent:'Alpa',waiting:'Sedang dibuka',upcoming:'Belum berlangsung'};
const CODES = {present:'H',permission:'I',sick:'S',absent:'A',waiting:'…',upcoming:'–'};
const today = new Date();
const ymd = date => `${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`;
const filters = ref({classroom_id:'', subject_id:'',
    from:ymd(new Date(today.getFullYear(),today.getMonth(),1)), to:ymd(new Date(today.getFullYear(),today.getMonth()+1,0))});
const data = ref({classes:[],subjects:[],meetings:[],rows:[],per_meeting:{}});
const error = ref(''), loading = ref(false), updatedAt = ref(null);
let timer = null;

const className = computed(() => data.value.classes.find(c => Number(c.id) === Number(data.value.classroom_id))?.name || '');
const subjectName = computed(() => data.value.subjects.find(s => Number(s.id) === Number(filters.value.subject_id))?.name || 'Semua mapel');
const shortDate = value => new Intl.DateTimeFormat('id-ID',{day:'2-digit',month:'short'}).format(new Date(`${value}T12:00:00`));
const longDate = value => new Intl.DateTimeFormat('id-ID',{weekday:'long',day:'numeric',month:'long',year:'numeric'}).format(new Date(`${value}T12:00:00`));
const includesToday = computed(() => filters.value.from <= ymd(new Date()) && filters.value.to >= ymd(new Date()));
const summary = computed(() => {
    const out = {present:0,permission:0,sick:0,absent:0};
    for (const row of data.value.rows) for (const key of Object.keys(out)) out[key] += row.totals[key];
    const total = out.present + out.permission + out.sick + out.absent;
    return {...out, percent: total ? Math.round(out.present / total * 100) : null};
});

async function load(silent = false) {
    if (!silent) loading.value = true;
    try {
        const params = new URLSearchParams({from:filters.value.from, to:filters.value.to});
        if (filters.value.classroom_id) params.set('classroom_id', filters.value.classroom_id);
        if (filters.value.subject_id) params.set('subject_id', filters.value.subject_id);
        data.value = await call('attendance/recap?' + params);
        if (!filters.value.classroom_id && data.value.classroom_id) filters.value.classroom_id = data.value.classroom_id;
        updatedAt.value = new Date(data.value.server_now || Date.now());
        error.value = '';
    } catch (e) { error.value = e.message; }
    finally { loading.value = false; }
}
function changeClass() { filters.value.subject_id = ''; load(); }

function tick() {
    // Rekap ikut berubah realtime bila rentangnya memuat hari ini.
    timer = window.setTimeout(async () => { if (!document.hidden && includesToday.value) await load(true); tick(); }, 15000);
}

function exportRows() {
    const head = ['No','NIS','Nama', ...data.value.meetings.map(m => `P${m.number} ${m.date}`), 'H','I','S','A','% Hadir'];
    const body = data.value.rows.map((row,index) => [String(index+1), row.nis || '', row.name,
        ...data.value.meetings.map(m => CODES[row.statuses[m.id]] || ''), String(row.totals.present), String(row.totals.permission),
        String(row.totals.sick), String(row.totals.absent), row.percent === null ? '—' : `${row.percent}%`]);
    return [head, ...body];
}
async function exportExcel() {
    try {
        const {default:writeXlsxFile} = await import('write-excel-file/browser');
        const info = [['Rekap presensi per pertemuan'],[`Kelas ${className.value} · ${subjectName.value} · ${filters.value.from} s.d. ${filters.value.to}`],[]];
        const meetings = [['Pertemuan','Hari, tanggal','Jam','Mapel','Materi','Hadir','Izin','Sakit','Alpa'],
            ...data.value.meetings.map(m => { const c = data.value.per_meeting[m.id] || {}; return [`P${m.number}`, longDate(m.date), `${m.start_time}-${m.end_time}`, m.subject || '', m.material || '',
                String(c.present||0), String(c.permission||0), String(c.sick||0), String(c.absent||0)]; })];
        const toCells = rows => rows.map(r => r.map(v => ({value:String(v ?? '')})));
        await writeXlsxFile([{data:toCells([...info, ...exportRows()]), sheet:'Rekap'}, {data:toCells(meetings), sheet:'Pertemuan'}])
            .toFile(`rekap-presensi-${className.value || 'kelas'}-${filters.value.from}.xlsx`);
    } catch (e) { error.value = 'Ekspor Excel gagal: ' + e.message; }
}
async function exportPdf() {
    try {
        const {jsPDF} = await import('jspdf');
        const pdf = new jsPDF({orientation:'landscape',unit:'mm',format:'a4'});
        pdf.setFontSize(14); pdf.text('REKAP PRESENSI PER PERTEMUAN', 12, 14);
        pdf.setFontSize(9); pdf.text(`MA Al-Musaa’adah · Kelas ${className.value} · ${subjectName.value} · ${filters.value.from} s.d. ${filters.value.to}`, 12, 20);
        pdf.text('H = Hadir, I = Izin, S = Sakit, A = Alpa, – = belum berlangsung', 12, 25);
        const rows = exportRows(), meetings = data.value.meetings.length;
        const nameW = 52, numW = 8, cell = Math.min(9, Math.max(5, (285 - 12 - numW - nameW - 5*10) / Math.max(1, meetings)));
        let y = 33;
        const drawRow = (row, bold) => {
            pdf.setFont('helvetica', bold ? 'bold' : 'normal'); pdf.setFontSize(bold ? 6.5 : 7.5);
            let x = 12;
            pdf.text(String(row[0]), x + 1, y); x += numW;
            pdf.text(pdf.splitTextToSize(String(row[2]), nameW - 2)[0], x + 1, y); x += nameW;
            row.slice(3, 3 + meetings).forEach(value => { pdf.text(bold ? String(value).split(' ')[0] : String(value), x + cell/2, y, {align:'center'}); x += cell; });
            row.slice(3 + meetings).forEach(value => { pdf.text(String(value), x + 5, y, {align:'center'}); x += 10; });
            pdf.setDrawColor(220); pdf.line(12, y + 1.5, x, y + 1.5); y += 5.5;
            if (y > 195) { pdf.addPage(); y = 15; }
        };
        drawRow(rows[0], true); rows.slice(1).forEach(row => drawRow(row, false));
        y += 4; pdf.setFontSize(7.5);
        data.value.meetings.forEach(m => { if (y > 200) { pdf.addPage(); y = 15; } pdf.text(`P${m.number}: ${longDate(m.date)} · ${m.start_time}-${m.end_time}${m.material ? ' · ' + m.material : ''}`, 12, y); y += 4.5; });
        pdf.save(`rekap-presensi-${className.value || 'kelas'}-${filters.value.from}.pdf`);
    } catch (e) { error.value = 'PDF gagal dibuat: ' + e.message; }
}

onMounted(async () => { await load(); tick(); });
onUnmounted(() => timer && clearTimeout(timer));
</script>

<template>
  <section class="space-y-3" aria-label="Rekap presensi per pertemuan">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div><h3 class="heading">Rekap presensi per jadwal dan tanggal pertemuan</h3><p class="text-sm text-stone-600">Setiap kolom adalah satu pertemuan sesuai jadwal. Siswa yang tidak presensi sampai masa presensi ditutup otomatis tercatat Alpa.</p></div>
      <p v-if="updatedAt" class="text-sm">{{ includesToday ? 'Realtime · diperbarui' : 'Diperbarui' }} {{ updatedAt.toLocaleTimeString('id-ID',{timeZone:'Asia/Jakarta'}) }} WIB</p>
    </div>
    <div class="attendance-filters">
      <label>Kelas<select v-model="filters.classroom_id" @change="changeClass"><option v-for="c in data.classes" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
      <label>Mapel<select v-model="filters.subject_id" @change="load()"><option value="">Semua mapel</option><option v-for="s in data.subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
      <label>Mulai<input v-model="filters.from" type="date" @change="load()"></label>
      <label>Sampai<input v-model="filters.to" type="date" @change="load()"></label>
      <button class="btn-alt" :disabled="!data.rows.length" @click="exportExcel">Unduh Excel</button>
      <button class="btn-alt" :disabled="!data.rows.length" @click="exportPdf">Cetak / PDF</button>
    </div>
    <p v-if="error" class="toast toast-error" role="alert">{{ error }}</p>
    <p v-if="loading" class="loading-state">Memuat rekap…</p>
    <p v-else-if="!data.classes.length" class="empty-state">Belum ada kelas X–XII pada akun Anda.</p>
    <p v-else-if="!data.meetings.length" class="empty-state">Belum ada jadwal pertemuan pada rentang tanggal ini.</p>
    <template v-else>
      <div class="recap-summary"><div><span>Pertemuan</span><strong>{{ data.meetings.length }}</strong></div><div><span>Hadir</span><strong>{{ summary.present }}</strong></div><div><span>Izin</span><strong>{{ summary.permission }}</strong></div><div><span>Sakit</span><strong>{{ summary.sick }}</strong></div><div><span>Alpa</span><strong>{{ summary.absent }}</strong></div><div><span>% Hadir</span><strong>{{ summary.percent ?? '—' }}<template v-if="summary.percent!==null">%</template></strong></div></div>
      <div class="overflow-auto">
        <table class="attendance-table attendance-recap">
          <thead><tr><th>No</th><th class="text-left">Nama</th>
            <th v-for="m in data.meetings" :key="m.id" :title="`${longDate(m.date)} · ${m.start_time}-${m.end_time}${m.material?' · '+m.material:''}`" :class="{'is-live':m.attendance_window==='open'}">P{{ m.number }}<br><small>{{ shortDate(m.date) }}</small><br><small>{{ m.start_time }}</small></th>
            <th>H</th><th>I</th><th>S</th><th>A</th><th>%</th></tr></thead>
          <tbody>
            <tr v-for="(row,index) in data.rows" :key="row.student_id"><td>{{ index+1 }}</td><td class="text-left">{{ row.name }}<br><small>{{ row.nis }}</small></td>
              <td v-for="m in data.meetings" :key="m.id" class="recap-cell" :class="'is-'+row.statuses[m.id]" :title="`${LABELS[row.statuses[m.id]]}${row.times[m.id]?' · '+row.times[m.id]:''}`">{{ CODES[row.statuses[m.id]] }}</td>
              <td>{{ row.totals.present }}</td><td>{{ row.totals.permission }}</td><td>{{ row.totals.sick }}</td><td>{{ row.totals.absent }}</td><td><strong>{{ row.percent ?? '—' }}<template v-if="row.percent!==null">%</template></strong></td></tr>
          </tbody>
          <tfoot><tr><th></th><th class="text-left">Hadir per pertemuan</th><th v-for="m in data.meetings" :key="m.id">{{ data.per_meeting[m.id]?.present || 0 }}/{{ data.per_meeting[m.id]?.total || 0 }}</th><th colspan="5"></th></tr></tfoot>
        </table>
      </div>
      <p class="text-xs text-stone-600">H Hadir · I Izin · S Sakit · A Alpa · … presensi sedang dibuka · – belum berlangsung. Arahkan kursor ke sel untuk melihat jam presensi.</p>
    </template>
  </section>
</template>

<style scoped>
.attendance-recap th,.attendance-recap td{text-align:center;white-space:nowrap}
.attendance-recap .text-left{text-align:left}
.recap-cell{font-weight:700}
.recap-cell.is-present{background:#dcf3e6;color:#11603a}.recap-cell.is-permission{background:#fbf0cf;color:#7a5a06}
.recap-cell.is-sick{background:#deebf8;color:#24507e}.recap-cell.is-absent{background:#fbe1df;color:#8f241b}
.recap-cell.is-waiting{background:#eef2ef}.recap-cell.is-upcoming{color:#9a9a94}
th.is-live{background:#dcf3e6}
.recap-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(7rem,1fr));gap:.5rem}
.recap-summary div{border-radius:.75rem;background:#f4f6f4;padding:.5rem .75rem}
.recap-summary span{display:block;font-size:.8rem;color:#55625a}.recap-summary strong{font-size:1.25rem}
</style>
