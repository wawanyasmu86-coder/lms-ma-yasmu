<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { call } from './store.js';

const LABELS = {present:'Hadir',permission:'Izin',sick:'Sakit',absent:'Alpa',waiting:'Belum presensi',upcoming:'Belum dibuka'};
const WINDOW = {open:'Presensi dibuka',not_open:'Presensi belum dibuka',closed:'Presensi ditutup',cancelled:'Dibatalkan'};
const MEETING = {upcoming:'Akan datang',in_progress:'Berlangsung',completed:'Selesai',cancelled:'Dibatalkan'};
const data = ref({meetings:[],server_now:null});
const error = ref('');
const loading = ref(true);
const updatedAt = ref(null);
const selected = ref('');
let timer = null;

const meeting = computed(() => data.value.meetings.find(row => row.id === selected.value) || null);
const timeFmt = new Intl.DateTimeFormat('id-ID',{hour:'2-digit',minute:'2-digit',second:'2-digit',timeZone:'Asia/Jakarta'});

function pickDefault() {
    const list = data.value.meetings;
    if (list.some(row => row.id === selected.value)) return;
    selected.value = (list.find(row => row.attendance_window === 'open') || list.find(row => row.meeting_status === 'in_progress')
        || list.find(row => row.meeting_status === 'upcoming') || list[list.length - 1])?.id || '';
}

async function load() {
    try {
        data.value = await call('attendance/live');
        updatedAt.value = data.value.server_now ? new Date(data.value.server_now) : new Date();
        error.value = '';
        pickDefault();
    } catch (e) { error.value = e.message; }
    finally { loading.value = false; }
}

function interval() {
    // 5 detik saat masa presensi dibuka, 30 detik bila tidak ada presensi yang sedang berjalan.
    return data.value.meetings.some(row => row.attendance_window === 'open') ? 5000 : 30000;
}
function schedule() {
    timer = window.setTimeout(async () => { if (!document.hidden) await load(); schedule(); }, interval());
}
function onVisible() { if (!document.hidden) load(); }

onMounted(async () => { await load(); schedule(); document.addEventListener('visibilitychange', onVisible); });
onUnmounted(() => { if (timer) clearTimeout(timer); document.removeEventListener('visibilitychange', onVisible); });
</script>

<template>
  <section class="space-y-3" aria-label="Presensi realtime hari ini">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div><h3 class="heading">Presensi hari ini · realtime</h3><p class="text-sm text-stone-600">Kelas X–XII. Daftar diperbarui otomatis tiap 5 detik selama presensi dibuka (15 menit sebelum s.d. 15 menit setelah jam mulai).</p></div>
      <p class="text-sm" role="status"><span class="live-dot" aria-hidden="true"></span> Diperbarui {{ updatedAt ? timeFmt.format(updatedAt) : '—' }} WIB</p>
    </div>
    <p v-if="error" class="toast toast-error" role="alert">{{ error }}</p>
    <p v-if="loading" class="loading-state">Memuat presensi…</p>
    <p v-else-if="!data.meetings.length" class="empty-state">Tidak ada jadwal kelas X–XII hari ini. Buat jadwal di menu Jadwal Pembelajaran agar presensi siswa terbuka otomatis.</p>
    <template v-else>
      <div class="flex flex-wrap gap-2" role="tablist" aria-label="Pertemuan hari ini">
        <button v-for="row in data.meetings" :key="row.id" class="btn-alt" :class="selected===row.id?'border-pine! bg-pine! text-white!':''" @click="selected=row.id">
          {{ row.start_time }} · {{ row.classroom }} · {{ row.counts.present + row.counts.permission + row.counts.sick }}/{{ row.counts.total }}
          <span v-if="row.attendance_window==='open'" class="live-dot ml-1" aria-label="presensi dibuka"></span>
        </button>
      </div>
      <article v-if="meeting" class="rounded-xl border border-stone-200 p-4 space-y-3">
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div><strong>{{ meeting.subject }} · {{ meeting.classroom }}</strong><p class="text-sm">{{ meeting.start_time }}–{{ meeting.end_time }}<span v-if="meeting.material"> · {{ meeting.material }}</span></p>
            <p class="text-sm">{{ MEETING[meeting.meeting_status] }} · {{ WINDOW[meeting.attendance_window] }} ({{ meeting.opens_at }}–{{ meeting.closes_at }})</p></div>
          <div class="attendance-live-counts">
            <span class="is-present">Hadir <b>{{ meeting.counts.present }}</b></span><span class="is-permission">Izin <b>{{ meeting.counts.permission }}</b></span>
            <span class="is-sick">Sakit <b>{{ meeting.counts.sick }}</b></span>
            <span v-if="meeting.attendance_window==='open'" class="is-waiting">Belum <b>{{ meeting.counts.waiting }}</b></span>
            <span v-else class="is-absent">Alpa <b>{{ meeting.counts.absent }}</b></span>
          </div>
        </div>
        <div class="overflow-auto"><table class="attendance-table"><thead><tr><th>No</th><th>Siswa</th><th>Status</th><th>Jam</th><th>Keterangan</th></tr></thead>
          <tbody><tr v-for="(row,index) in meeting.students" :key="row.student_id" :class="'attendance-row-'+row.status">
            <td>{{ index+1 }}</td><td>{{ row.name }}<br><small>{{ row.nis }}</small></td><td><span class="attendance-chip" :class="'is-'+row.status">{{ LABELS[row.status] }}</span></td>
            <td>{{ row.checked_in_at || '—' }}</td><td>{{ row.reason || '—' }}<a v-if="row.proof_url" :href="row.proof_url" target="_blank" rel="noopener" class="ml-2">Bukti</a></td>
          </tr></tbody></table>
          <p v-if="!meeting.students.length" class="empty-state">Belum ada siswa di kelas ini.</p>
        </div>
      </article>
    </template>
  </section>
</template>

<style scoped>
.live-dot{display:inline-block;width:.6rem;height:.6rem;border-radius:999px;background:#188451;box-shadow:0 0 0 0 rgba(24,132,81,.6);animation:live 1.6s infinite}
@keyframes live{70%{box-shadow:0 0 0 .5rem rgba(24,132,81,0)}100%{box-shadow:0 0 0 0 rgba(24,132,81,0)}}
@media (prefers-reduced-motion:reduce){.live-dot{animation:none}}
.attendance-live-counts{display:flex;flex-wrap:wrap;gap:.4rem}
.attendance-live-counts span,.attendance-chip{border-radius:999px;padding:.2rem .65rem;font-size:.85rem;background:#eef2ef}
.is-present{background:#dcf3e6!important;color:#11603a}.is-permission{background:#fbf0cf!important;color:#7a5a06}
.is-sick{background:#deebf8!important;color:#24507e}.is-absent{background:#fbe1df!important;color:#8f241b}
.is-waiting{background:#eef2ef!important;color:#44514a}.is-upcoming{background:#f4f4f2!important;color:#6b6b66}
</style>
