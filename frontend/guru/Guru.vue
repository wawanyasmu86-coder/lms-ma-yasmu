<script setup>
import logoMa from '../src/assets/logo-ma.png';
import { computed, defineAsyncComponent, h, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { call, useGuru } from './store.js';
import { importRows } from './imports.js';
import { schemas, types, difficulties, labels } from './schema.js';

const Curriculum = defineAsyncComponent({
    loader: () => import('./Curriculum.vue'),
    loadingComponent: {setup: () => () => h('p', {class:'loading-state', role:'status'}, 'Memuat modul kurikulum…')},
    delay: 0,
});
const PerangkatAjar = defineAsyncComponent({
    loader: () => import('./PerangkatAjar.vue'),
    loadingComponent: {setup: () => () => h('p', {class:'loading-state', role:'status'}, 'Memuat Perangkat Ajar…')},
    delay: 0,
});
const ChatPanel = defineAsyncComponent({
    loader: () => import('./ChatPanel.vue'),
    loadingComponent: {setup: () => () => h('p', {class:'loading-state', role:'status'}, 'Memuat ruang diskusi…')},
    delay: 0,
});
const SchedulePanel = defineAsyncComponent({
    loader: () => import('./SchedulePanel.vue'),
    loadingComponent: {setup: () => () => h('p', {class:'loading-state', role:'status'}, 'Memuat jadwal dan presensi…')},
    delay: 0,
});
const TimetablePanel = defineAsyncComponent({
    loader: () => import('./TimetablePanel.vue'),
    loadingComponent: {setup: () => () => h('p', {class:'loading-state', role:'status'}, 'Memuat jadwal mingguan…')},
    delay: 0,
});
const ProgressReportsPanel = defineAsyncComponent({
    loader: () => import('./ProgressReportsPanel.vue'),
    loadingComponent: {setup: () => () => h('p', {class:'loading-state', role:'status'}, 'Memuat laporan ketuntasan…')},
    delay: 0,
});
const CoursePanel = defineAsyncComponent({
    loader: () => import('./CoursePanel.vue'),
    loadingComponent: {setup: () => () => h('p', {class:'loading-state', role:'status'}, 'Memuat kursus…')},
    delay: 0,
});
const courseTarget = ref('');
const modulTarget = ref('');
const store = useGuru();
const hostedWeb = document.querySelector('meta[name="school-hosted-web"]')?.content === '1';
const screen = ref('dashboard');
const listPage = ref(1);
const pageInfo = ref(null);
const studentSearch = ref('');
const editorForm = ref(null);
const mobileMenuOpen = ref(false);
const sessionExpired = ref(false);
const accountOpen = ref(false);
const accountError = ref('');
const passwordChange = ref({current_password:'',password:'',password_confirmation:''});
const profilePhotoExists = ref(true);
const profilePhotoVersion = ref(Date.now());
const profilePhotoFile = ref(null);
const profilePhotoInput = ref(null);
const profilePhotoPreview = ref('');
const profilePhotoSrc = computed(() => profilePhotoPreview.value || `/guru/account/photo?v=${profilePhotoVersion.value}`);
const curriculumSections = {'perangkat-ajar':'Perangkat Ajar',kko:'Bank KKO',assessments:'Asesmen',import:'Impor hasil',journal:'Jurnal, analitik dan remedial'};
const error = ref('');
const info = ref('');
const busy = ref(false);
const credentials = ref({username:'',password:''});
const registerMode = ref(false);
const setup = ref(false);
const visiblePassword = ref(false);
const registration = ref({name:'',username:'',password:'',password_confirmation:''});
const rows = ref([]);
const media = ref([]);
const mediaLinks = ref([]);
const edit = ref(null);
const form = ref({});
let studentSearchTimer=null;
const mediaMaterial = ref('');
const mediaFile = ref(null);
const linkMaterial = ref('');
const linkRows = ref([{title:'',url:''}]);
const studentFile = ref(null);
const studentFileInput = ref(null);
const mediaFileInput = ref(null);
const studentClass = ref('');
const gradeForms = ref({});
const pendingReviews = ref({count:0,items:[]});
const reviewQueueError = ref('');
const reviewClass = ref('');
const reviewMaterial = ref('');
const chatUnread = ref(0);
const attendanceUnread = ref(0);
const reflectionReplyForms = ref({});
const monitoring = ref(null);
const curriculumTarget = ref({studentId:'',attemptId:'',feedbackMode:false});
const isAdmin = computed(() => store.user?.role === 'admin');
const adminSections = ['years','teachers','classes','subjects','courses','students'];
const dashboard = computed(() => store.dashboard);
const dashboardSummary = computed(() => ['students','classes','materials']
    .filter(key => Object.prototype.hasOwnProperty.call(dashboard.value?.counts || {},key))
    .map(key => ({key,count:dashboard.value.counts[key],label:labels[key]})));
const dashboardDetailsOpen = ref(false);
const homeSheet = ref(null);
const homeSheetStartY = ref(0);
const classroomSummaries = computed(()=>(store.options.classes || []).map(classroom=>{
    const data=dashboard.value?.classes?.find(row=>Number(row.id)===Number(classroom.id));
    const students=dashboard.value?.students?.filter(row=>Number(row.classroom_id)===Number(classroom.id)) || [];
    return {...classroom,percent:data?.percent || 0,students};
}));
const reflectionAnalytics = computed(()=>{
    const rows=dashboard.value?.reflections?.filter(row=>row.responses) || [];
    const groups=new Map();
    for(const row of rows) groups.set(row.title,(groups.get(row.title)||0)+1);
    return {total:rows.length,replied:rows.filter(row=>row.teacher_feedback).length,
        pending:rows.filter(row=>!row.teacher_feedback).length,
        materials:[...groups].map(([title,count])=>({title,count})).sort((a,b)=>b.count-a.count).slice(0,8)};
});
const homeSheetTitle = computed(()=>{
    if (!homeSheet.value) return '';
    if (homeSheet.value.type==='stat') return labels[homeSheet.value.key] || 'Ringkasan';
    if (homeSheet.value.type==='material') return homeSheet.value.material?.title || 'Materi pembelajaran';
    return ({portal:'Portal Siswa',schedule:'Jadwal Mengajar',attendance:'Presensi Hari Ini'})[homeSheet.value.key] || 'Aksi cepat';
});
const homeSheetActions = computed(()=>{
    if (!homeSheet.value) return [];
    if (homeSheet.value.type==='material') return [
        {label:'Edit materi',detail:'Ubah isi dan informasi materi',material:homeSheet.value.material},
        {label:'Kelola asesmen',detail:'Buka asesmen dan latihan',screen:'assessments'},
        {label:'Buka di Portal Siswa',detail:'Lihat materi seperti yang dilihat siswa',href:`/siswa/materi/${homeSheet.value.material?.id}`},
    ];
    if (homeSheet.value.type==='stat') return ({
        students:[{label:'Lihat seluruh siswa',detail:'Buka daftar siswa',screen:'students'},{label:'Filter per kelas',detail:'Lihat siswa pada kelas yang diampu',screen:'classrooms'},{label:'Rekap kehadiran',detail:'Buka monitoring presensi',screen:'attendance'}],
        classes:[{label:'Lihat kelas',detail:'Buka ringkasan kelas',screen:'classrooms'},{label:'Jadwal mengajar',detail:'Lihat jadwal pembelajaran',screen:'schedule'},{label:'Rekap kehadiran',detail:'Buka monitoring presensi',screen:'attendance'}],
        materials:[{label:'Kelola materi',detail:'Buka daftar dan unggahan materi',screen:'materials'},{label:'Pilih modul',detail:'Buka modul pembelajaran',screen:'modules'},{label:'Kelola asesmen',detail:'Buka asesmen dan latihan',screen:'assessments'}],
    })[homeSheet.value.key] || [];
    return ({
        portal:[{label:'Buka Portal Siswa',detail:'Masuk ke halaman Portal Siswa',href:'/siswa'},{label:'Monitoring aktivitas',detail:'Tampilkan ringkasan dan aktivitas dashboard',expandDetails:true},{label:'Laporan perkembangan',detail:'Buka laporan ketuntasan belajar',screen:'reports'}],
        schedule:[{label:'Jadwal mingguan sekolah',detail:'Acuan pertemuan tiap kelas per minggu',screen:'timetable'},{label:'Lihat jadwal mengajar',detail:'Buka kalender pembelajaran',screen:'schedule'},{label:'Monitoring presensi',detail:'Lihat kehadiran siswa',screen:'attendance'}],
        attendance:[{label:'Monitoring presensi',detail:'Lihat kehadiran dan rekap kelas',screen:'attendance'},{label:'Lihat jadwal hari ini',detail:'Buka jadwal pembelajaran',screen:'schedule'}],
    })[homeSheet.value.key] || [];
});
const homeSheetCount = computed(()=>homeSheet.value?.type==='stat' ? number(dashboard.value?.counts?.[homeSheet.value.key]) : '');
const openMaterialModule = ref('');
const reviewClasses = computed(() => [...new Map(pendingReviews.value.items.map(row=>[String(row.classroom_id),row.classroom])).entries()]);
const reviewMaterials = computed(() => [...new Map(pendingReviews.value.items.filter(row=>row.material_id).map(row=>[row.material_id,row.material])).entries()]);
const filteredReviews = computed(() => pendingReviews.value.items.filter(row =>
    (!reviewClass.value || String(row.classroom_id)===String(reviewClass.value))
    && (!reviewMaterial.value || String(row.material_id)===String(reviewMaterial.value))));
watch(studentSearch,()=>{
    if (screen.value !== 'students') return;
    if (studentSearchTimer) window.clearTimeout(studentSearchTimer);
    studentSearchTimer=window.setTimeout(()=>{
        studentSearchTimer=null;
        if (screen.value !== 'students') return;
        listPage.value=1;
        pageInfo.value=null;
        attempt(()=>load());
    },300);
});
const fields = computed(() => (schemas[screen.value]?.[1] || []).filter(f => f.key !== 'teacher_id' || isAdmin.value));
const sections = computed(() => Object.keys(schemas).filter(s => s !== 'modules' && (isAdmin.value || !adminSections.includes(s))));
const className = id => store.options.classes?.find(c => c.id === Number(id))?.name || '—';
const teacherClassLabel = computed(() => (store.options.classes || []).map(row=>row.name).filter(Boolean).join(' · '));
const studentName = id => dashboard.value?.students?.find(row=>Number(row.id)===Number(id))?.name
    || store.options.students?.find(row=>Number(row.id)===Number(id))?.user?.name || 'Siswa';
const friendly = row => row.title || row.name || row.user?.name || row.prompt;
const number = value => value === null || value === undefined ? '—' : new Intl.NumberFormat('id-ID',{maximumFractionDigits:1}).format(value);
const quickNav = [
    {key:'dashboard',label:'Beranda'},
    {key:'schedule',label:'Jadwal'},
    {key:'attendance',label:'Presensi'},
    {key:'my-courses',label:'Kursus'},
    {key:'chat',label:'Pesan'},
    {key:'profile',label:'Profil'},
];

async function attempt(work) {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    info.value = '';
    try { await work(); }
    catch (e) { error.value = e.message; }
    finally { busy.value = false; }
}
function toggleRegistration() {
    if (registerMode.value) {
        registerMode.value=false;
        visiblePassword.value=false;
        registration.value.password='';
        registration.value.password_confirmation='';
        error.value='';
        return;
    }
    attempt(async()=>{
        setup.value=(await call('login-context')).setup;
        credentials.value.password='';
        visiblePassword.value=false;
        registerMode.value=true;
    });
}
function submitAccess() {
    attempt(async()=>{
        if (!registerMode.value) {
            await store.login(credentials.value);
            credentials.value.password='';
            visiblePassword.value=false;
            sessionExpired.value=false;
            profilePhotoExists.value=true;
            profilePhotoVersion.value=Date.now();
            await load();
            return;
        }
        const context=await call('login-context');
        if (context.setup!==setup.value) {
            setup.value=context.setup;
            throw new Error('Status pendaftaran berubah. Periksa jenis akun lalu kirim kembali.');
        }
        const result=await call('register','POST',{...registration.value,setup:setup.value});
        credentials.value={username:registration.value.username,password:''};
        registration.value={name:'',username:'',password:'',password_confirmation:''};
        registerMode.value=false;
        visiblePassword.value=false;
        info.value=result.message;
    });
}
function onSessionExpired() {
    sessionExpired.value=true;
    closeAccount();
    credentials.value.password='';
    registerMode.value=false;
}
function openAccount() {
    accountError.value='';
    passwordChange.value={current_password:'',password:'',password_confirmation:''};
    profilePhotoExists.value=true;
    profilePhotoVersion.value=Date.now();
    accountOpen.value=true;
}
function openHomeSheet(type,key,material=null) { homeSheet.value={type,key,material}; }
function openQuickAction(key) { openHomeSheet('quick',key); }
function startSheetDrag(event) { homeSheetStartY.value=event.clientY; event.currentTarget.setPointerCapture?.(event.pointerId); }
function endSheetDrag(event) {
    if (event.clientY-homeSheetStartY.value>80) homeSheet.value=null;
    homeSheetStartY.value=0;
}
function runHomeSheetAction(action) {
    const material=action.material;
    homeSheet.value=null;
    if (action.href) { window.location.href=action.href; return; }
    if (action.expandDetails) { dashboardDetailsOpen.value=true; return; }
    if (material) {
        attempt(async()=>{screen.value='materials';listPage.value=1;await load();open(material);});
        return;
    }
    if (action.screen) show(action.screen);
}
function closeAccount() {
    accountOpen.value=false;
    accountError.value='';
    passwordChange.value={current_password:'',password:'',password_confirmation:''};
    if (profilePhotoPreview.value) URL.revokeObjectURL(profilePhotoPreview.value);
    profilePhotoPreview.value='';
    profilePhotoFile.value=null;
    if (profilePhotoInput.value) profilePhotoInput.value.value='';
}
function selectProfilePhoto(event) {
    const file=event.target.files?.[0] || null;
    if (profilePhotoPreview.value) URL.revokeObjectURL(profilePhotoPreview.value);
    profilePhotoPreview.value='';
    profilePhotoFile.value=null;
    if (!file) return;
    if (!['image/jpeg','image/png','image/webp'].includes(file.type)) {
        accountError.value='Pilih foto JPG, PNG, atau WebP.';
        event.target.value='';
        return;
    }
    if (file.size>2*1024*1024) {
        accountError.value='Ukuran foto maksimal 2 MB.';
        event.target.value='';
        return;
    }
    accountError.value='';
    profilePhotoFile.value=file;
    profilePhotoPreview.value=URL.createObjectURL(file);
    profilePhotoExists.value=true;
}
async function uploadOwnPhoto() {
    if (busy.value || !profilePhotoFile.value) return;
    busy.value=true;
    accountError.value='';
    try {
        const form=new FormData();
        form.append('photo',profilePhotoFile.value);
        const result=await call('account/photo','POST',form);
        if (profilePhotoPreview.value) URL.revokeObjectURL(profilePhotoPreview.value);
        profilePhotoPreview.value='';
        profilePhotoFile.value=null;
        if (profilePhotoInput.value) profilePhotoInput.value.value='';
        profilePhotoVersion.value=Date.now();
        profilePhotoExists.value=true;
        info.value=result.message;
    } catch (e) {
        accountError.value=e.message;
    } finally {
        busy.value=false;
    }
}
async function changeOwnPassword() {
    if (busy.value) return;
    busy.value=true;
    accountError.value='';
    try {
        const result=await call('account/password','PUT',passwordChange.value);
        closeAccount();
        info.value=result.message;
    } catch (e) {
        accountError.value=e.message;
    } finally {
        busy.value=false;
    }
}
onMounted(() => {
    window.addEventListener('guru:session-expired', onSessionExpired);
    window.addEventListener('focus',onReviewFocus);
    document.addEventListener('visibilitychange',onReviewVisibility);
    reviewTimer=window.setInterval(()=>{if(document.visibilityState==='visible') refreshReviewQueue();},15000);
    attempt(async () => {
        try { await store.start(); }
        catch (e) { if (e.status !== 401) throw e; return; }
        profilePhotoExists.value=Boolean(store.user);
        await load();
        await refreshChatUnread();
        chatTimer=window.setInterval(()=>{if(document.visibilityState==='visible')refreshChatUnread();},15000);
    });
});
let reviewTimer=null;
let chatTimer=null;
function onReviewFocus(){ if(store.user) refreshReviewQueue(); }
function onReviewVisibility(){ if(document.visibilityState==='visible' && store.user) refreshReviewQueue(); }
function setAttendanceUnread(count) { attendanceUnread.value=Number(count)||0; }
onUnmounted(() => {
    window.removeEventListener('guru:session-expired', onSessionExpired);
    window.removeEventListener('focus',onReviewFocus);
    document.removeEventListener('visibilitychange',onReviewVisibility);
    if(reviewTimer) window.clearInterval(reviewTimer);
    if(chatTimer) window.clearInterval(chatTimer);
    if(studentSearchTimer) window.clearTimeout(studentSearchTimer);
});
async function refreshReviewQueue() {
    if (!store.user) return;
    try {
        pendingReviews.value=await call('review-queue');
        reviewQueueError.value='';
    } catch (e) {
        reviewQueueError.value=e.message;
    }
}
async function refreshChatUnread() {
    if (!store.user) return;
    try { chatUnread.value=(await call('chat/unread')).unread || 0; }
    catch { /* Lencana diperbarui kembali pada polling berikutnya. */ }
}
async function load() {
    if (screen.value === 'dashboard') {
        await Promise.all([store.loadDashboard(),refreshReviewQueue()]);
        gradeForms.value = Object.fromEntries(store.dashboard.submissions.map(s => [s.id,{value:s.grade?.value ?? '',feedback:s.grade?.feedback ?? ''}]));
        reflectionReplyForms.value = Object.fromEntries(store.dashboard.reflections.filter(row=>row.responses)
            .map(row=>[row.id,row.teacher_feedback || '']));
    } else if (screen.value === 'classrooms') {
        await store.loadDashboard();
    } else if (screen.value === 'monitoring') {
        monitoring.value=await call('monitoring');
    } else if (schemas[screen.value]) {
        const params=new URLSearchParams({page:String(listPage.value)});
        if (screen.value==='students' && studentSearch.value.trim()) params.set('search',studentSearch.value.trim());
        const result = await call('data/' + screen.value + '?' + params.toString());
        if (Array.isArray(result)) {
            rows.value=result;
            pageInfo.value=null;
        } else {
            rows.value=result.data || [];
            pageInfo.value={current_page:result.current_page,last_page:result.last_page,total:result.total};
            if (result.last_page && listPage.value > result.last_page) {
                listPage.value=result.last_page;
                await load();
                return;
            }
        }
        if (screen.value === 'materials') {
            [media.value,mediaLinks.value]=await Promise.all([call('data/media'),call('data/material-links')]);
        }
    }
}
function show(name, options = {}) {
    mobileMenuOpen.value=false;
    if (name !== 'students') {
        if (studentSearchTimer) window.clearTimeout(studentSearchTimer);
        studentSearchTimer=null;
        studentSearch.value='';
    }
    listPage.value=1;
    pageInfo.value=null;
    if (name === 'profile') { openAccount(); return; }
    attempt(async () => {
        screen.value = name;
        curriculumTarget.value=options.studentId ? {studentId:String(options.studentId),attemptId:String(options.attemptId || ''),feedbackMode:Boolean(options.feedbackMode)}
            : {studentId:'',attemptId:'',feedbackMode:false};
        courseTarget.value = name === 'my-courses' ? String(options.courseId || '') : '';
        modulTarget.value = name === 'perangkat-ajar' ? String(options.materialId || '') : '';
        rows.value = [];
        edit.value = null;
        await load();
        if (options.create) open(options.prefill || {});
    });
}
function changePage(page) {
    if (busy.value || !pageInfo.value || page < 1 || page > pageInfo.value.last_page) return;
    attempt(async()=>{
        listPage.value=page;
        await load();
        window.scrollTo({top:0,behavior:'smooth'});
    });
}
async function open(row = {}) {
    edit.value = row.id || 'new';
    form.value = Object.fromEntries(fields.value.map(f => {
        let value = row[f.key] ?? row.user?.[f.key] ?? (f.type === 'boolean' ? f.key === 'active' : '');
        if (f.key === 'password') value = '';
        if (f.key === 'choices' && Array.isArray(value)) value = value.join('\n');
        if (f.key === 'correct_index') value = value === '' ? 1 : value + 1;
        if (f.type === 'datetime-local' && value) value = value.replace(' ','T').slice(0,16);
        if (f.type === 'kind' && !value) value = 'bimbingan';
        if (f.type === 'difficulty' && !value) value = 'medium';
        if (f.type === 'progression' && !value) value = 'guru';
        if (f.key === 'kkm' && value === '') value = 75;
        return [f.key,value];
    }));
    await nextTick();
    editorForm.value?.scrollIntoView({behavior:'smooth',block:'center'});
}
function choices(f) {
    const values = store.options[f.source] || [];
    if (f.source === 'students') return values.filter(s => s.classroom_id === Number(form.value.classroom_id));
    return values;
}
function save() {
    attempt(async () => {
        const values = {...form.value};
        for (const f of fields.value) if (values[f.key] === '') values[f.key] = null;
        if (screen.value === 'questions') {
            values.choices = (values.choices || '').split('\n').map(v => v.trim()).filter(Boolean);
            values.correct_index = Number(values.correct_index) - 1;
        }
        const path = 'data/' + screen.value;
        await call(edit.value === 'new' ? path : path + '/' + edit.value, edit.value === 'new' ? 'POST' : 'PUT',values);
        edit.value = null;
        await store.start();
        await load();
        info.value = 'Data tersimpan.';
    });
}
function remove(entity,id) {
    if (!confirm('Hapus data ini?')) return;
    attempt(async () => {
        await call('data/' + entity + '/' + id,'DELETE');
        await store.start();
        await load();
        info.value = 'Data dihapus.';
    });
}
function upload() {
    attempt(async () => {
        if (!mediaFile.value || !mediaMaterial.value) throw new Error('Pilih materi dan berkas.');
        const data = new FormData();
        data.set('file',mediaFile.value);
        await call('media/' + mediaMaterial.value,'POST',data);
        mediaFile.value = null;
        if(mediaFileInput.value) mediaFileInput.value.value='';
        media.value = await call('data/media');
        info.value = 'Berkas tersimpan. Siswa dapat membukanya di Portal Siswa setelah modul dan materi diterbitkan.';
    });
}
function addMaterialLink() {
    attempt(async () => {
        const rows = linkRows.value.map(row => ({title:row.title.trim(),url:row.url.trim()})).filter(row => row.title || row.url);
        if (!linkMaterial.value || !rows.length || rows.some(row => !row.title || !row.url)) {
            throw new Error('Pilih materi, lalu isi nama dan alamat web untuk setiap tautan.');
        }
        for (const row of rows) await call('material-links','POST',{material_id:linkMaterial.value,title:row.title,url:row.url});
        linkRows.value=[{title:'',url:''}];
        mediaLinks.value=await call('data/material-links');
        info.value=rows.length+' tautan tersimpan dan tampil pada Portal Siswa.';
    });
}
function removeMaterialLink(id) {
    if (!confirm('Hapus tautan materi ini?')) return;
    attempt(async () => {
        await call('material-links/' + id,'DELETE');
        mediaLinks.value=await call('data/material-links');
        info.value='Tautan dihapus.';
    });
}
function grade(id) {
    attempt(async () => {
        await call('grade/' + id,'POST',gradeForms.value[id]);
        await load();
        info.value = 'Nilai tersimpan.';
    });
}
function replyReflection(row) {
    attempt(async()=>{
        await call('reflections/'+row.id+'/reply','POST',{feedback:reflectionReplyForms.value[row.id] || ''});
        await store.loadDashboard();
        info.value='Tanggapan refleksi tersimpan dan tampil pada akun siswa.';
    });
}
function setChatUnread(value) { chatUnread.value=Number(value)||0; }
function monitoringLabel(key) {
    return ({materials:'Total materi',submitted_assessments:'Asesmen terkirim',pending_assessments:'Menunggu penilaian',
        active_teacher_notifications:'Antrean notifikasi guru',chat_messages:'Pesan diskusi',chat_attachments:'Lampiran diskusi',
        chat_attachment_bytes:'Penyimpanan lampiran',reflection_entries:'Refleksi tersimpan',practice_attempts:'Sesi latihan'})[key] || key;
}
function monitoringValue(key,value) {
    return key==='chat_attachment_bytes' ? new Intl.NumberFormat('id-ID',{maximumFractionDigits:1}).format(value/1048576)+' MiB' : number(value);
}
const studentHeaders=['nama','nis','nisn','kata_sandi'];
function studentTemplate() {
    attempt(async()=>{
        const {default:writeExcelFile}=await import('write-excel-file/browser');
        const header=studentHeaders.map(value=>({value,fontWeight:'bold',backgroundColor:'#D8EAE3'}));
        const blanks=Array.from({length:50},()=>studentHeaders.map(()=>({value:'',type:String,format:'@'})));
        await writeExcelFile([header,...blanks],{columns:[{width:32},{width:18},{width:18},{width:24}],sheet:'Siswa'})
            .toFile('Template_Data_Siswa_Akidah_Akhlak.xlsx');
    });
}
function importStudents() {
    attempt(async()=>{
        const data=await importRows(studentFile.value,'rows');
        const rows=data.map(row=>{
            const value=key=>row[key] == null ? '' : String(row[key]);
            return {name:value('nama').trim(),nis:value('nis').trim(),nisn:value('nisn').trim(),password:value('kata_sandi')};
        }).filter(row=>Object.values(row).some(value=>value.trim()));
        if (!rows.length) throw new Error('Template belum berisi data siswa. Gunakan kolom nama, nis, nisn, dan kata_sandi.');
        const result=await call('students/import','POST',{classroom_id:studentClass.value,rows});
        studentFile.value=null;
        if (studentFileInput.value) studentFileInput.value.value='';
        await store.start();
        await load();
        info.value=result.count+' akun siswa berhasil dibuat.';
    });
}
function reply(row) {
    open({classroom_id:row.classroom_id,student_id:row.student_id,title:'Balasan · ' + row.title.slice(0,130)});
    form.value.reply_to = row.id;
}
function openReview(row,feedbackMode=false) {
    show('journal',{studentId:row.student_id,attemptId:row.id,feedbackMode});
}
</script>

<template>
  <header class="app-header">
    <div class="header-shell">
      <div class="header-top">
        <div class="brand-block">
          <img :src="logoMa" alt="Logo MA Al-Musa’adah" width="52" height="52" class="brand-logo">
          <div class="min-w-0"><p class="overline text-gold">MA Al-Musa’adah</p><h1 class="brand-title">Akidah Akhlak MA</h1></div>
        </div>
        <button v-if="store.user" type="button" class="menu-toggle" :aria-expanded="mobileMenuOpen" aria-controls="teacher-navigation" @click="mobileMenuOpen=!mobileMenuOpen">
          <svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M3 6h18v2H3zm0 5h18v2H3zm0 5h18v2H3z"/></svg>
          <span>{{ mobileMenuOpen?'Tutup':'Menu' }}</span>
        </button>
      </div>
    </div>
  </header>
  <main class="app-shell">
    <p v-if="error" class="toast toast-error" role="alert">{{ error }}</p>
    <p v-if="info" class="toast toast-success" role="status" aria-live="polite">{{ info }}</p>
    <p v-if="busy" class="loading-state mb-4" role="status" aria-live="polite">Memproses…</p>
    <p v-if="sessionExpired && !store.user" class="notice mb-4" role="status">Sesi login berakhir. Masuk kembali untuk melanjutkan.</p>
    <section v-if="!store.user" class="panel mx-auto mt-8 max-w-md">
      <h2 class="heading mb-4">{{ registerMode ? (setup?'Buat admin pertama':'Daftar akun guru') : 'Masuk ruang guru' }}</h2>
      <p v-if="registerMode && !setup" class="mb-4 text-sm">Admin madrasah akan mengaktifkan akun setelah pendaftaran diperiksa.</p>
      <form class="grid gap-4" @submit.prevent="submitAccess">
        <template v-if="registerMode">
          <label>Nama lengkap<input v-model="registration.name" required maxlength="180" autocomplete="name"></label>
          <label>Nama pengguna<input v-model="registration.username" required minlength="3" maxlength="100" autocomplete="username"></label>
        </template>
        <label v-else>Nama pengguna<input v-model="credentials.username" required autocomplete="username"></label>
        <div>
          <label for="teacher-password">Kata sandi</label>
          <div class="relative">
            <input v-if="registerMode" id="teacher-password" v-model="registration.password" class="pr-12!" :type="visiblePassword?'text':'password'" required minlength="12" maxlength="72" autocomplete="new-password">
            <input v-else id="teacher-password" v-model="credentials.password" class="pr-12!" :type="visiblePassword?'text':'password'" required autocomplete="current-password">
            <button type="button" class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-pine" :aria-label="visiblePassword?'Sembunyikan kata sandi':'Tampilkan kata sandi'" :aria-pressed="visiblePassword" @click="visiblePassword=!visiblePassword">
              <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                <path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.7"/><path v-if="visiblePassword" d="m4 4 16 16"/>
              </svg>
            </button>
          </div>
        </div>
        <label v-if="registerMode">Ulangi kata sandi<input v-model="registration.password_confirmation" :type="visiblePassword?'text':'password'" required minlength="12" maxlength="72" autocomplete="new-password"></label>
        <button class="btn" :disabled="busy">{{ registerMode?'Daftar':'Masuk' }}</button>
      </form>
      <button v-if="!hostedWeb" type="button" class="btn-alt mt-3 w-full" :disabled="busy" @click="toggleRegistration">{{ registerMode?'Kembali ke halaman masuk':'Daftar akun' }}</button>
    </section>
    <template v-else>
      <section v-if="screen==='dashboard' && dashboard" class="teacher-home-profile" aria-label="Profil guru">
        <div class="teacher-profile-main">
          <img v-if="profilePhotoExists" :src="profilePhotoSrc" @error="profilePhotoExists=false" :alt="'Foto profil '+store.user.name" width="112" height="112" class="teacher-profile-photo">
          <span v-else class="teacher-profile-photo teacher-profile-photo-placeholder" aria-label="Belum ada foto profil">{{ store.user.name.trim().charAt(0).toUpperCase() }}</span>
          <div class="teacher-profile-copy">
            <span class="teacher-profile-kicker">{{ isAdmin ? 'Ruang Administrator' : 'Ruang Guru' }}</span>
            <h2>{{ store.user.name }}</h2>
            <p>{{ isAdmin ? 'Administrator' : 'Guru Akidah Akhlak' }}</p>
            <p v-if="store.user.nip || store.user.nik" class="teacher-profile-detail">{{ store.user.nip ? 'NIP '+store.user.nip : 'NIK '+store.user.nik }}</p>
            <p v-if="!isAdmin && teacherClassLabel" class="teacher-profile-detail">{{ teacherClassLabel }}</p>
          </div>
        </div>
        <div class="teacher-profile-actions">
          <button type="button" class="teacher-profile-action is-account" :disabled="busy" @click="openAccount">
            <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20" fill="currentColor"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm0 2c-4.42 0-8 2.24-8 5v1h16v-1c0-2.76-3.58-5-8-5Z"/></svg><span>Akun Saya</span>
          </button>
          <button type="button" class="teacher-profile-action is-logout" :disabled="busy" @click="attempt(async()=>{await store.logout();profilePhotoExists=false;screen='dashboard'})">
            <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20" fill="currentColor"><path d="M10 17v-3H3v-4h7V7l5 5-5 5Zm9-13h-7v2h7v12h-7v2h7a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Z"/></svg><span>Keluar</span>
          </button>
        </div>
        <div class="teacher-quick-actions" aria-label="Aksi cepat">
          <button type="button" class="teacher-quick-card is-portal" :disabled="busy" @click="openQuickAction('portal')"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M12 3 2 12h3v9h6v-6h2v6h6v-9h3L12 3Z"/></svg></span><span><strong>Portal Siswa</strong><small>Buka ruang belajar</small></span></button>
          <button type="button" class="teacher-quick-card" :disabled="busy" @click="openQuickAction('schedule')"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M19 4h-1V2h-2v2H8V2H6v2H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Zm0 15H5V9h14v10ZM7 11h4v4H7z"/></svg></span><span><strong>Jadwal Mengajar</strong><small>Lihat jadwal kelas</small></span></button>
          <button type="button" class="teacher-quick-card" :disabled="busy" @click="openQuickAction('attendance')"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M19 3h-1V1h-2v2H8V1H6v2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2Zm0 16H5V8h14v11Zm-8.7-2.6-3-3 1.4-1.4 1.6 1.6 4-4 1.4 1.4-5.4 5.4Z"/></svg></span><span><strong>Presensi Hari Ini</strong><small>Pantau kehadiran</small></span></button>
        </div>
      </section>
      <CoursePanel v-if="screen==='dashboard' && dashboard" class="panel" compact @navigate="show" @open-course="id=>show('my-courses',{courseId:id})"/>
      <button v-if="mobileMenuOpen" type="button" class="teacher-menu-scrim" aria-label="Tutup menu" @click="mobileMenuOpen=false"></button>
      <nav id="teacher-navigation" class="menu-grid" :class="{'is-open':mobileMenuOpen}" aria-label="Menu guru">
        <button class="menu-card" :class="{'is-active':screen==='my-courses'}" :aria-current="screen==='my-courses'?'page':undefined" :disabled="busy" @click="show('my-courses')">Kursus saya</button>
        <button class="menu-card" :class="{'is-active':screen==='timetable'}" :aria-current="screen==='timetable'?'page':undefined" :disabled="busy" @click="show('timetable')">Jadwal Mingguan</button>
        <button class="menu-card" :class="{'is-active':screen==='schedule'}" :aria-current="screen==='schedule'?'page':undefined" :disabled="busy" @click="show('schedule')">Jadwal Pembelajaran</button>
        <button class="menu-card" :class="{'is-active':screen==='attendance'}" :aria-current="screen==='attendance'?'page':undefined" :disabled="busy" @click="show('attendance')">Monitoring Presensi <span v-if="attendanceUnread" class="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-sm font-bold text-amber-900" role="status">{{ attendanceUnread }}</span></button>
        <button class="menu-card" :class="{'is-active':screen==='reports'}" :aria-current="screen==='reports'?'page':undefined" :disabled="busy" @click="show('reports')">Laporan Ketuntasan Belajar</button>
        <button v-for="(label,key) in curriculumSections" :key="key" class="menu-card" :class="{'is-active':screen===key}" :aria-current="screen===key?'page':undefined" :disabled="busy" @click="show(key)"><span>{{ label }}</span><span v-if="key==='assessments' && pendingReviews.count" class="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-sm font-bold text-amber-900" :aria-label="pendingReviews.count+' asesmen menunggu penilaian'">{{ pendingReviews.count }}</span></button>
        <button v-if="isAdmin" class="menu-card" :class="{'is-active':screen==='monitoring'}" :aria-current="screen==='monitoring'?'page':undefined" :disabled="busy" @click="show('monitoring')">Monitor sistem</button>
        <button class="menu-card" :class="{'is-active':screen==='dashboard'}" :aria-current="screen==='dashboard'?'page':undefined" :disabled="busy" @click="show('dashboard')">Dasbor</button>
        <button v-for="section in sections" :key="section" class="menu-card" :class="{'is-active':screen===section}" :aria-current="screen===section?'page':undefined" :disabled="busy" @click="show(section)">
          <span>{{ schemas[section][0] }}</span><span v-if="section==='messages' && chatUnread" class="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-sm font-bold text-amber-900" role="status" aria-live="polite" :aria-label="chatUnread+' pesan belum dibaca'">{{ chatUnread }}</span>
        </button>
      </nav>
      <nav class="teacher-bottom-nav" aria-label="Navigasi utama guru">
        <button v-for="item in quickNav" :key="item.key" type="button" :class="{'is-active':screen===item.key || (item.key==='profile' && accountOpen)}" :aria-current="screen===item.key?'page':undefined" @click="show(item.key)">
          <span class="teacher-bottom-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor">
            <path v-if="item.key==='dashboard'" d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/>
            <path v-else-if="item.key==='schedule'" d="M19 4h-1V2h-2v2H8V2H6v2H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Zm0 15H5V9h14v10ZM7 11h4v4H7z"/>
            <path v-else-if="item.key==='attendance'" d="M19 3h-1V1h-2v2H8V1H6v2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2Zm0 16H5V8h14v11Zm-8.7-2.6-3-3 1.4-1.4 1.6 1.6 4-4 1.4 1.4-5.4 5.4Z"/>
            <path v-else-if="item.key==='my-courses'" d="M16 11a3 3 0 1 0-2.9-3.8 5 5 0 0 1 0 7.6A3 3 0 0 0 16 11ZM8 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm0 2c-3.3 0-6 1.7-6 3.8V20h12v-3.2C14 14.7 11.3 13 8 13Zm8 0c-.4 0-.9 0-1.3.1 1 .8 1.6 1.8 1.6 3V20h6v-3.2c0-2.1-2.8-3.8-6.3-3.8Z"/>
            <path v-else-if="item.key==='chat'" d="M4 3h16a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2h-9l-6 4v-4H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm2 5v2h12V8H6Zm0 4v2h8v-2H6Z"/>
            <path v-else d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm0 2c-4.42 0-8 2.24-8 5v1h16v-1c0-2.76-3.58-5-8-5Z"/>
          </svg></span><span>{{ item.label }}</span>
          <span v-if="item.key==='chat' && chatUnread" class="teacher-bottom-badge" role="status" aria-live="polite" :aria-label="chatUnread+' pesan belum dibaca'">{{ chatUnread }}</span>
          <span v-if="item.key==='attendance' && attendanceUnread" class="teacher-bottom-badge" role="status" aria-live="polite" :aria-label="attendanceUnread+' presensi baru'">{{ attendanceUnread }}</span>
        </button>
      </nav>
      <CoursePanel v-if="screen==='my-courses'" key="my-courses" :initial-course-id="courseTarget" @navigate="show"/>
      <TimetablePanel v-else-if="screen==='timetable'" key="timetable" @navigate="show"/>
      <SchedulePanel v-else-if="screen==='schedule'" key="schedule" mode="schedule" @navigate="show"/>
      <SchedulePanel v-else-if="screen==='attendance'" key="attendance" mode="attendance" @notifications="setAttendanceUnread"/>
      <ProgressReportsPanel v-else-if="screen==='reports'" key="reports"/>
      <PerangkatAjar v-else-if="screen==='perangkat-ajar'" :key="screen+modulTarget" :material-id="modulTarget" @navigate="show"/>
      <Curriculum v-else-if="curriculumSections[screen]" :key="screen+curriculumTarget.studentId+curriculumTarget.attemptId+curriculumTarget.feedbackMode" :section="screen" :initial-student-id="curriculumTarget.studentId || undefined" :initial-attempt-id="curriculumTarget.attemptId || undefined" :feedback-mode="curriculumTarget.feedbackMode" @navigate="show"/>
      <ChatPanel v-else-if="screen==='chat'" @unread-updated="setChatUnread"/>
      <section v-else-if="screen==='classrooms' && dashboard" class="space-y-4">
        <h2 class="heading">Kelas yang diampu</h2>
        <article v-for="classroom in classroomSummaries" :key="classroom.id" class="panel space-y-3">
          <div class="flex flex-wrap items-center justify-between gap-2"><div><h3 class="text-lg font-semibold">{{ classroom.name }}</h3><p>{{ classroom.students.length }} siswa · Progres rata-rata {{ classroom.percent }}%</p></div><button class="btn-alt" @click="show('dashboard')">Buka ringkasan</button></div>
          <progress class="block w-full accent-pine" :value="classroom.percent" max="100" :aria-label="'Progres '+classroom.name"></progress>
          <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3"><div v-for="student in classroom.students" :key="student.id" class="rounded-lg bg-paper p-3"><strong>{{ student.name }}</strong><p class="text-sm">{{ student.complete }}/{{ student.total }} materi · {{ student.percent }}% · Rata-rata nilai {{ number(student.average) }}</p></div></div>
          <p v-if="!classroom.students.length">Belum ada data siswa pada kelas ini.</p>
        </article>
        <p v-if="!classroomSummaries.length" class="panel">Belum ada kelas yang ditetapkan.</p>
      </section>
      <section v-else-if="screen==='monitoring' && isAdmin && monitoring" class="panel space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="heading">Monitor sistem</h2><button class="btn-alt" :disabled="busy" @click="attempt(()=>load())">Muat ulang</button></div>
        <p class="text-sm">Data diperbarui {{ new Date(monitoring.generated_at).toLocaleString('id-ID') }}. Notifikasi dihitung dari antrean asesmen yang masih menunggu penilaian.</p>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <div v-for="(value,key) in monitoring.counts" :key="key" class="rounded-xl bg-paper p-4"><p>{{ monitoringLabel(key) }}</p><strong class="metric">{{ monitoringValue(key,value) }}</strong></div>
        </div>
      </section>
      <div v-else-if="screen==='dashboard' && dashboard" class="space-y-4">
        <div class="teacher-dashboard-stats">
          <button v-for="(item,index) in dashboardSummary" :key="item.key" type="button" class="teacher-stat-card" :style="{'--stat-index':index}" @click="openHomeSheet('stat',item.key)">
            <span class="teacher-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor">
              <path v-if="item.key==='students'" d="M16 11a3 3 0 1 0-2.9-3.8 5 5 0 0 1 0 7.6A3 3 0 0 0 16 11ZM8 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm0 2c-3.3 0-6 1.7-6 3.8V20h12v-3.2C14 14.7 11.3 13 8 13Zm8 0c-.4 0-.9 0-1.3.1 1 .8 1.6 1.8 1.6 3V20h6v-3.2c0-2.1-2.8-3.8-6.3-3.8Z"/>
              <path v-else-if="item.key==='classes'" d="m12 3 10 5v2H2V8l10-5ZM4 12h3v7h2v-7h6v7h2v-7h3v9H4v-9Zm-2 11h20v-2H2v2Z"/>
              <path v-else d="M4 3h13a2 2 0 0 1 2 2v15H6a3 3 0 0 1-3-3V5a2 2 0 0 1 1-2Zm2 3v2h10V6H6Zm0 4v2h10v-2H6Zm0 4v2h7v-2H6Zm14-7h2v14H7v-2h13V7Z"/>
            </svg></span>
            <span class="teacher-stat-copy"><strong>{{ number(item.count) }}</strong><span>{{ item.label }}</span></span><span class="teacher-stat-open" aria-hidden="true">›</span>
          </button>
        </div>
        <details class="teacher-dashboard-details" :open="dashboardDetailsOpen" @toggle="dashboardDetailsOpen=$event.target.open">
          <summary>Detail aktivitas dan perkembangan</summary>
          <div class="teacher-dashboard-details-body space-y-4">
        <section class="panel space-y-3">
          <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="heading">Asesmen menunggu penilaian ({{ pendingReviews.count }})</h2><button class="btn-alt" :disabled="busy" @click="refreshReviewQueue">Muat ulang</button></div>
          <p v-if="reviewQueueError" class="notice" role="alert">Antrean belum dapat dimuat: {{ reviewQueueError }}</p>
          <div class="grid gap-3 sm:grid-cols-2">
            <label>Filter kelas<select v-model="reviewClass"><option value="">Semua kelas</option><option v-for="[id,name] in reviewClasses" :key="id" :value="id">{{ name }}</option></select></label>
            <label>Filter materi<select v-model="reviewMaterial"><option value="">Semua materi</option><option v-for="[id,name] in reviewMaterials" :key="id" :value="id">{{ name }}</option></select></label>
          </div>
          <p v-if="!filteredReviews.length">{{ pendingReviews.count ? 'Tidak ada asesmen yang cocok dengan filter.' : 'Belum ada asesmen yang menunggu penilaian.' }}</p>
          <div v-for="row in filteredReviews" :key="row.id" class="flex flex-wrap items-start justify-between gap-3 border-t pt-3">
            <div><strong>{{ row.student_name }}</strong><p class="text-sm">{{ row.classroom }} · {{ row.material }} · {{ new Date(row.finished_at).toLocaleString('id-ID') }}</p><p class="text-sm">{{ row.assessment }}</p></div>
            <div class="flex flex-wrap gap-2"><button class="btn-alt" @click="openReview(row,false)">Lihat</button><button class="btn" @click="openReview(row,false)">Nilai</button><button class="btn-alt" @click="openReview(row,true)">Beri umpan balik</button></div>
          </div>
        </section>
        <div class="grid gap-4 lg:grid-cols-2">
          <section class="panel"><h2 class="heading mb-3">Progres per kelas</h2>
            <p v-if="!dashboard.classes.length">Belum ada kelas.</p>
            <div v-for="row in dashboard.classes" :key="row.name" class="mb-2 flex justify-between gap-3"><span>{{ row.name }}</span><strong>{{ row.percent }}%</strong></div>
          </section>
          <section class="panel"><h2 class="heading mb-3">Aktivitas diterima · 14 hari</h2>
            <div v-for="bar in dashboard.activity" :key="bar.label" class="grid grid-cols-[7rem_1fr_3rem] items-center gap-2 text-sm">
              <span>{{ bar.label }}</span><meter class="w-full" :max="Math.max(1,...dashboard.activity.map(x=>x.value))" :value="bar.value" :aria-label="bar.label"></meter><span>{{ bar.value }}</span>
            </div>
          </section>
        </div>
        <section class="panel"><h2 class="heading mb-3">Penyelesaian materi</h2>
          <div class="grid gap-2 md:grid-cols-2">
            <div v-for="(bar,index) in dashboard.completion" :key="index" class="grid grid-cols-[1fr_6rem_2rem] items-center gap-2 text-sm">
              <span>{{ bar.label }}</span><meter class="w-full" :max="Math.max(1,dashboard.counts.students)" :value="bar.value" :aria-label="bar.label"></meter><span>{{ bar.value }}</span>
            </div>
          </div>
        </section>
        <section class="panel overflow-auto"><h2 class="heading mb-3">Progres per siswa</h2>
          <table class="min-w-[42rem] w-full text-left text-sm"><thead><tr><th>Siswa</th><th>Kelas</th><th>Bab selesai</th><th>Nilai rata-rata</th></tr></thead>
            <tbody><tr v-for="row in dashboard.students" :key="row.id" class="border-t"><td class="py-2">{{ row.name }}</td><td>{{ row.classroom }}</td><td>{{ row.complete }}/{{ row.total }} · {{ row.percent }}%</td><td>{{ number(row.average) }}</td></tr></tbody>
          </table>
        </section>
        <section class="panel"><h2 class="heading mb-3">Refleksi siswa</h2>
          <div class="mb-4 grid gap-3 sm:grid-cols-3" aria-label="Ringkasan refleksi terbaru">
            <div class="rounded-xl bg-paper p-3"><p>Refleksi terstruktur</p><strong class="metric">{{ reflectionAnalytics.total }}</strong></div>
            <div class="rounded-xl bg-paper p-3"><p>Sudah ditanggapi</p><strong class="metric">{{ reflectionAnalytics.replied }}</strong></div>
            <div class="rounded-xl bg-paper p-3"><p>Menunggu tanggapan</p><strong class="metric">{{ reflectionAnalytics.pending }}</strong></div>
          </div>
          <div v-if="reflectionAnalytics.materials.length" class="mb-4 space-y-2"><h3 class="font-semibold">Refleksi terbaru per materi · maksimal 60 data</h3>
            <div v-for="item in reflectionAnalytics.materials" :key="item.title" class="grid grid-cols-[minmax(0,1fr)_6rem_2rem] items-center gap-2 text-sm"><span>{{ item.title }}</span><meter class="w-full" :max="Math.max(1,...reflectionAnalytics.materials.map(row=>row.count))" :value="item.count"></meter><span>{{ item.count }}</span></div>
          </div>
          <p v-if="!dashboard.reflections.length">Belum ada refleksi yang tersinkron.</p>
          <details v-for="row in dashboard.reflections" :key="row.id" class="border-b py-2"><summary class="cursor-pointer font-semibold">{{ studentName(row.student_id) }} · {{ row.title }} · {{ row.teacher_feedback ? 'Sudah ditanggapi' : 'Belum ditanggapi' }}</summary>
            <p v-if="row.responses" v-for="(label,key) in ({important:'Hal penting',understood:'Bagian yang dipahami',difficult:'Bagian yang sulit',questions:'Pertanyaan siswa',feelings:'Perasaan',plan:'Rencana belajar'})" :key="key" class="mt-2 whitespace-pre-wrap"><strong>{{ label }}:</strong> {{ row.responses[key] || '—' }}</p>
            <p v-else class="mt-2 whitespace-pre-wrap">{{ row.body }}</p>
            <p v-if="row.teacher_feedback" class="mt-2 rounded-lg bg-leaf p-3 whitespace-pre-wrap"><strong>Tanggapan guru:</strong> {{ row.teacher_feedback }}</p>
            <form v-if="row.responses" class="mt-3 grid gap-2" @submit.prevent="replyReflection(row)">
              <label>Tanggapan atau saran<textarea v-model="reflectionReplyForms[row.id]" rows="3" maxlength="5000" required placeholder="Berikan umpan balik yang membangun"></textarea></label>
              <button class="btn-alt justify-self-start" :disabled="busy">{{ row.teacher_feedback ? 'Perbarui tanggapan' : 'Kirim tanggapan' }}</button>
            </form>
          </details>
        </section>
        <section class="panel"><h2 class="heading mb-3">Latihan siswa terbaru</h2>
          <p v-if="!dashboard.practice_attempts.length">Belum ada riwayat latihan.</p>
          <div v-for="row in dashboard.practice_attempts" :key="row.id" class="flex flex-wrap justify-between gap-2 border-b py-2"><span>{{ studentName(row.student_id) }} · {{ row.material?.title || 'Materi' }} · {{ row.mode }}</span><strong>{{ row.score ?? '—' }}%</strong></div>
        </section>
        <section class="panel"><h2 class="heading mb-3">Penilaian tugas</h2>
          <p v-if="!dashboard.submissions.length">Belum ada tugas yang diterima.</p>
          <details v-for="row in dashboard.submissions" :key="row.id" class="border-b py-2">
            <summary class="cursor-pointer font-semibold">{{ studentName(row.student_id) }} · {{ row.title }} · {{ row.grade ? 'Nilai '+row.grade.value : 'Belum dinilai' }}</summary>
            <p v-if="row.body" class="my-3 whitespace-pre-wrap">{{ row.body }}</p>
            <p v-if="row.file_name || row.link_url" class="my-2 flex flex-wrap gap-3">
              <a v-if="row.file_name" class="btn-alt" :href="`/guru/submissions/${row.id}/file`" target="_blank" rel="noopener">📄 Buka PDF: {{ row.file_name }}</a>
              <a v-if="row.link_url && /^https?:\/\//i.test(row.link_url)" class="btn-alt" :href="row.link_url" target="_blank" rel="noopener nofollow">🔗 Buka tautan tugas</a>
            </p>
            <form v-if="gradeForms[row.id]" class="grid gap-2" @submit.prevent="grade(row.id)">
              <label>Nilai 0–100<input v-model.number="gradeForms[row.id].value" type="number" min="0" max="100" required></label>
              <label>Catatan penilaian<textarea v-model="gradeForms[row.id].feedback"></textarea></label>
              <button class="btn justify-self-start" :disabled="busy">Simpan nilai</button>
            </form>
          </details>
        </section>
          </div>
        </details>
      </div>
      <section v-else-if="schemas[screen]" class="panel space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="heading">{{ schemas[screen][0] }}</h2><button class="btn" :disabled="busy" @click="open()">{{ screen==='messages'?'Tulis pesan':'Tambah' }}</button></div>
        <details v-if="screen==='students' && isAdmin" class="rounded-xl border border-stone-200 bg-paper p-4">
          <summary class="cursor-pointer font-semibold">Template dan impor data siswa</summary>
          <p class="mt-2 text-sm">Isi nama, NIS, dan kata sandi minimal 12 karakter. NISN opsional. Pilih satu kelas untuk setiap impor, maksimal 50 siswa.</p>
          <button type="button" class="btn-alt my-2" :disabled="busy" @click="studentTemplate">Unduh template Excel</button>
          <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="importStudents">
            <label>Kelas tujuan<select v-model="studentClass" required><option value="">Pilih kelas</option><option v-for="row in store.options.classes" :key="row.id" :value="row.id">{{ row.name }}</option></select></label>
            <label>File XLSX atau CSV<input ref="studentFileInput" type="file" accept=".xlsx,.csv" @change="studentFile=$event.target.files[0] || null"></label>
            <button class="btn justify-self-start" :disabled="busy || !studentFile || !studentClass">Impor siswa</button>
          </form>
        </details>
        <div v-if="screen==='students'" class="flex flex-wrap items-end gap-2 rounded-xl border border-stone-200 bg-white p-3">
          <label for="student-search" class="min-w-0 flex-1">Cari siswa
            <input id="student-search" v-model="studentSearch" type="search" placeholder="Nama, username, NIS, atau kelas" autocomplete="off" :disabled="busy">
          </label>
          <button v-if="studentSearch" type="button" class="btn-alt" :disabled="busy" @click="studentSearch=''">Hapus pencarian</button>
          <p class="w-full text-sm text-stone-600" aria-live="polite">{{ pageInfo ? pageInfo.total+' siswa ditemukan' : rows.length+' siswa ditampilkan' }}</p>
        </div>
        <form v-if="edit" ref="editorForm" class="grid gap-3 rounded-xl bg-paper p-4 sm:grid-cols-2" @submit.prevent="save">
          <label v-for="f in fields" :key="f.key" :class="f.type==='area'?'sm:col-span-2':''">{{ f.label }}
            <textarea v-if="f.type==='area'" v-model="form[f.key]" rows="4"></textarea>
            <input v-else-if="f.type==='boolean'" v-model="form[f.key]" class="ml-3" type="checkbox">
            <select v-else-if="f.type==='select'" v-model="form[f.key]" @change="f.key==='classroom_id' && screen==='messages' && (form.student_id='')">
              <option value="">—</option><option v-for="option in choices(f)" :key="option.id" :value="option.id">{{ friendly(option) }}</option>
            </select>
            <select v-else-if="f.type==='grade'" v-model.number="form[f.key]"><option value="">—</option><option v-for="grade in [[10,'Kelas 10'],[11,'Kelas 11'],[12,'Kelas 12'],[13,'Kelas khusus']]" :key="grade[0]" :value="grade[0]">{{ grade[1] }}</option></select>
            <select v-else-if="f.type==='kind'" v-model="form[f.key]"><option v-for="type in types" :key="type">{{ type }}</option></select>
            <select v-else-if="f.type==='progression'" v-model="form[f.key]"><option value="guru">Dibuka guru (lewat tugas)</option><option value="mandiri">Mandiri / akselerasi (pekan berikutnya terbuka bila tuntas)</option></select>
            <select v-else-if="f.type==='difficulty'" v-model="form[f.key]"><option v-for="item in difficulties" :key="item.value" :value="item.value">{{ item.label }}</option></select>
            <input v-else v-model="form[f.key]" :type="f.type" :required="screen==='students' && f.key==='password' && edit==='new'" :autocomplete="f.type==='password'?'new-password':undefined">
          </label>
          <div class="flex gap-2 sm:col-span-2"><button class="btn" :disabled="busy">{{ screen==='messages'?'Kirim':'Simpan' }}</button><button type="button" class="btn-alt" @click="edit=null">Batal</button></div>
        </form>
        <section v-if="screen==='materials'" class="teacher-material-accordion" aria-label="Daftar materi per modul">
          <h3>Materi berdasarkan modul</h3>
          <p v-if="!store.options.materials?.length" class="text-sm">Belum ada materi. Tambahkan materi pada modul untuk mulai mengelolanya.</p>
          <details v-for="module in store.options.modules || []" :key="module.id" name="teacher-material-modules" class="teacher-material-module">
            <summary>{{ module.title }} <span>{{ store.options.materials?.filter(row=>String(row.module_id)===String(module.id)).length || 0 }} materi</span></summary>
            <div v-for="row in (store.options.materials || []).filter(item=>String(item.module_id)===String(module.id))" :key="row.id" class="teacher-material-row">
              <button type="button" class="teacher-material-open" @click="openHomeSheet('material',row.id,row)"><strong>{{ row.title }}</strong><small>Bab {{ row.chapter || '—' }} · Pilih untuk tindakan</small></button>
            </div>
          </details>
          <details v-if="(store.options.materials || []).some(row=>!row.module_id)" name="teacher-material-modules" class="teacher-material-module">
            <summary>Materi lainnya <span>{{ store.options.materials.filter(row=>!row.module_id).length }} materi</span></summary>
            <div v-for="row in store.options.materials.filter(item=>!item.module_id)" :key="row.id" class="teacher-material-row"><button type="button" class="teacher-material-open" @click="openHomeSheet('material',row.id,row)"><strong>{{ row.title }}</strong><small>Bab {{ row.chapter || '—' }} · Pilih untuk tindakan</small></button></div>
          </details>
        </section>
        <p v-if="screen!=='materials' && !rows.length">{{ screen==='students' && studentSearch.trim()?'Tidak ditemukan siswa yang cocok dengan pencarian.':'Belum ada data.' }}</p>
        <div v-for="row in rows" v-if="screen!=='materials'" :key="row.id" class="flex flex-wrap items-start justify-between gap-2 border-t pt-3">
          <div class="min-w-0"><strong>{{ friendly(row) }}</strong>
            <template v-if="screen==='messages'">
              <p class="text-sm">{{ row.kind }} · {{ className(row.classroom_id) }} · {{ studentName(row.student_id) }}</p>
              <p class="whitespace-pre-wrap">{{ row.body }}</p>
            </template>
            <p v-else-if="screen==='students'" class="text-sm">{{ row.nis }} · {{ className(row.classroom_id) }} · {{ row.user.active?'Aktif':'Nonaktif' }}</p>
            <p v-else-if="row.published!==undefined" class="text-sm">{{ row.published?'Terbit':'Draf' }}</p>
          </div>
          <div class="flex gap-2">
            <button v-if="screen==='messages'" class="btn-alt" @click="reply(row)">Balas</button>
            <template v-else><button type="button" class="btn-alt" @click="open(row)">Edit</button><button type="button" class="btn-alt" :disabled="busy" @click="remove(screen,row.id)">Hapus</button></template>
          </div>
        </div>
        <div v-if="pageInfo && pageInfo.last_page>1" class="pagination-bar" aria-label="Navigasi halaman data">
          <span>Halaman {{ pageInfo.current_page }} dari {{ pageInfo.last_page }} · {{ pageInfo.total }} data</span>
          <div class="flex gap-2">
            <button class="btn-alt" :disabled="busy || pageInfo.current_page<=1" @click="changePage(pageInfo.current_page-1)">Sebelumnya</button>
            <button class="btn-alt" :disabled="busy || pageInfo.current_page>=pageInfo.last_page" @click="changePage(pageInfo.current_page+1)">Berikutnya</button>
          </div>
        </div>
        <details v-if="screen==='materials'" class="teacher-material-tool-panel"><summary>Unggah berkas materi (PDF, Word, PowerPoint, Excel, gambar, MP4)</summary>
        <form class="grid gap-2 rounded-xl bg-paper p-4" @submit.prevent="upload">
          <div v-if="!store.options.materials?.length" class="space-y-2" role="status">
            <p>Belum ada materi yang dapat dipilih. Buat materi pada modul yang tersedia atau pilih modul lain.</p>
            <div class="flex flex-wrap gap-2"><button v-if="store.options.modules?.length" type="button" class="btn" @click="show('materials',{create:true})">Buat Materi</button><button type="button" class="btn-alt" @click="show('modules')">Pilih Modul</button><button v-if="!store.options.modules?.length" type="button" class="btn" @click="show('modules',{create:true})">Buat Modul Baru</button></div>
          </div>
          <label>Materi<select v-model="mediaMaterial" required><option value="">Pilih materi</option><option v-for="row in store.options.materials" :key="row.id" :value="row.id">{{ row.title }}</option></select></label>
          <label>Berkas<input ref="mediaFileInput" type="file" accept="image/png,image/jpeg,image/webp,application/pdf,video/mp4,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.odt,.odp,.ods" @change="mediaFile=$event.target.files[0]"></label>
          <button class="btn justify-self-start" :disabled="busy || !store.options.materials?.length">Unggah</button>
          <div v-for="file in media" :key="file.id" class="flex justify-between gap-2 border-t pt-2"><span>{{ store.options.materials?.find(r=>r.id===file.material_id)?.title }} · {{ file.name }}</span><button type="button" class="btn-alt" @click="remove('media',file.id)">Hapus</button></div>
        </form>
        </details>
        <details v-if="screen==='materials'" class="teacher-material-tool-panel"><summary>Sertakan tautan materi</summary>
        <form class="grid gap-2 rounded-xl bg-paper p-4" @submit.prevent="addMaterialLink">
          <p class="text-sm">Tambahkan video, bacaan, atau sumber belajar dari alamat web http/https.</p>
          <div v-if="!store.options.materials?.length" class="space-y-2" role="status"><p>Buat materi terlebih dahulu agar tautan dapat dipasang.</p><button type="button" class="btn-alt" @click="show('materials',{create:true})">Buat Materi</button></div>
          <label>Materi<select v-model="linkMaterial" required><option value="">Pilih materi</option><option v-for="row in store.options.materials" :key="row.id" :value="row.id">{{ row.title }}</option></select></label>
          <div v-for="(row,index) in linkRows" :key="index" class="grid gap-2 sm:grid-cols-[1fr_1.4fr_auto] sm:items-end">
            <label>Nama tautan {{ linkRows.length>1 ? index+1 : '' }}<input v-model="row.title" maxlength="180" placeholder="Contoh: Video penjelasan bab 1"></label>
            <label>Alamat tautan<input v-model="row.url" type="url" maxlength="2048" placeholder="https://..."></label>
            <button v-if="linkRows.length>1" type="button" class="btn-alt" @click="linkRows.splice(index,1)" aria-label="Hapus baris tautan">✕</button>
          </div>
          <div class="flex flex-wrap gap-2">
            <button type="button" class="btn-alt" @click="linkRows.push({title:'',url:''})">＋ Tambah tautan lain</button>
            <button class="btn" :disabled="busy || !store.options.materials?.length">Simpan {{ linkRows.length>1 ? linkRows.length+' tautan' : 'tautan' }}</button>
          </div>
          <div v-for="link in mediaLinks" :key="link.id" class="flex flex-wrap items-center justify-between gap-2 border-t pt-2">
            <span>{{ store.options.materials?.find(row=>row.id===link.material_id)?.title }} · {{ link.title }}</span>
            <div class="flex gap-2"><a class="btn-alt" :href="link.url" target="_blank" rel="noopener noreferrer">Buka</a><button type="button" class="btn-alt" :disabled="busy" @click="removeMaterialLink(link.id)">Hapus</button></div>
          </div>
        </form>
        </details>
      </section>
    </template>
    <div v-if="homeSheet" class="teacher-sheet-backdrop" role="presentation" @click.self="homeSheet=null" @keydown.esc.window="homeSheet=null">
      <section class="teacher-bottom-sheet" role="dialog" aria-modal="true" aria-labelledby="teacher-sheet-title" @keydown.esc="homeSheet=null">
        <button type="button" class="teacher-sheet-handle" aria-label="Geser ke bawah untuk menutup" @pointerdown="startSheetDrag" @pointerup="endSheetDrag" @pointercancel="homeSheet=null"><span></span></button>
        <div class="teacher-sheet-heading"><span>{{ homeSheet.type==='stat'?'Ringkasan statistik':homeSheet.type==='material'?'Tindakan materi':'Aksi cepat' }}</span><button type="button" class="teacher-sheet-close" aria-label="Tutup" @click="homeSheet=null">×</button><h2 id="teacher-sheet-title">{{ homeSheetTitle }}</h2><p v-if="homeSheet.type==='stat'">Total <strong>{{ homeSheetCount }}</strong></p><p v-else-if="homeSheet.type==='material'">Pilih tindakan untuk materi ini.</p><p v-else>Pilih halaman yang ingin dibuka.</p></div>
        <div class="teacher-sheet-actions">
          <button v-for="action in homeSheetActions" :key="action.label" type="button" class="teacher-sheet-action" @click="runHomeSheetAction(action)"><span><strong>{{ action.label }}</strong><small>{{ action.detail }}</small></span><span aria-hidden="true">›</span></button>
        </div>
      </section>
    </div>
    <section v-if="accountOpen && store.user" class="session-overlay" role="dialog" aria-modal="true" aria-labelledby="account-title" @click.self="closeAccount">
      <div class="panel w-full max-w-md space-y-4">
        <div class="flex items-center justify-between gap-3"><h2 id="account-title" class="heading">Akun saya</h2><button type="button" class="btn-alt" @click="closeAccount">Tutup</button></div>
        <p class="text-sm">{{ store.user.name }} · {{ isAdmin ? 'Administrator' : 'Guru' }}</p>
        <p v-if="accountError" class="toast toast-error" role="alert">{{ accountError }}</p>
        <section class="space-y-3 rounded-xl border border-stone-200 p-4" aria-labelledby="teacher-photo-title">
          <h3 id="teacher-photo-title" class="font-bold">Foto profil</h3>
          <div class="flex items-center gap-4">
            <img v-if="profilePhotoExists" :src="profilePhotoSrc" @error="profilePhotoExists=false" alt="Foto profil" width="80" height="80" class="h-20 w-20 shrink-0 rounded-full border border-stone-200 object-cover">
            <span v-else class="flex h-20 w-20 shrink-0 items-center justify-center rounded-full bg-stone-100 text-2xl font-bold text-pine" aria-label="Belum ada foto profil">{{ store.user.name.trim().charAt(0).toUpperCase() }}</span>
            <p class="text-sm text-stone-600">Foto akan otomatis dipotong, dikompres, dan diubah ke WebP maksimal 512 × 512 piksel.</p>
          </div>
          <form class="grid gap-3" @submit.prevent="uploadOwnPhoto">
            <label>Unggah foto · JPG, PNG, atau WebP · maksimal 2 MB<input ref="profilePhotoInput" type="file" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" required @change="selectProfilePhoto"></label>
            <button class="btn-alt justify-self-start" :disabled="busy || !profilePhotoFile">{{ busy?'Mengunggah…':'Unggah foto' }}</button>
          </form>
        </section>
        <form class="grid gap-4" @submit.prevent="changeOwnPassword">
          <label>Kata sandi saat ini<input v-model="passwordChange.current_password" type="password" autocomplete="current-password" required></label>
          <label>Kata sandi baru<input v-model="passwordChange.password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
          <label>Ulangi kata sandi baru<input v-model="passwordChange.password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
          <div class="flex flex-wrap gap-2"><button class="btn" :disabled="busy">{{ busy?'Menyimpan…':'Simpan kata sandi' }}</button><button type="button" class="btn-alt" :disabled="busy" @click="closeAccount">Batal</button></div>
        </form>
      </div>
    </section>
    <section v-if="sessionExpired && store.user" class="session-overlay" role="dialog" aria-modal="true" aria-labelledby="reauth-title">
      <div class="panel w-full max-w-md space-y-4">
        <h2 id="reauth-title" class="heading">Sesi login berakhir</h2>
        <p>Masuk kembali untuk melanjutkan. File impor dan data yang sedang Anda kerjakan tetap tersedia di halaman ini.</p>
        <form class="grid gap-4" @submit.prevent="submitAccess">
          <label>Nama pengguna<input v-model="credentials.username" autocomplete="username" required></label>
          <label>Kata sandi<input v-model="credentials.password" type="password" autocomplete="current-password" required></label>
          <button class="btn" :disabled="busy">{{ busy?'Memeriksa…':'Masuk kembali' }}</button>
        </form>
      </div>
    </section>
  </main>
</template>
