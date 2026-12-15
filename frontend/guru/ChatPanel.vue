<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { call, useGuru } from './store.js';

const emit=defineEmits(['unread-updated']);
const store=useGuru();
const messages=ref([]);
const threadElement=ref(null);
const classId=ref('');
const studentId=ref('');
const materialId=ref('');
const scope=ref('class');
const title=ref('');
const body=ref('');
const files=ref([]);
const replyTo=ref(null);
const search=ref('');
const unread=ref(0);
const online=ref(0);
const typing=ref(0);
const busy=ref(false);
const error=ref('');
const actionMessage=ref(null);
const receiptInfo=ref(null);
const infoLoading=ref(false);
const hasOlder=ref(false);
const loadingOlder=ref(false);
const pendingMessage=ref(null);
let timer=null;
let typingTimer=null;
let searchTimer=null;
let pressTimer=null;
let activeQueryKey='';
const classChoices=computed(()=>store.options.classes || []);
const studentChoices=computed(()=>store.options.students?.filter(row=>Number(row.classroom_id)===Number(classId.value)) || []);
const moduleGrade=computed(()=>Number(classChoices.value.find(row=>Number(row.id)===Number(classId.value))?.grade));
const materialChoices=computed(()=>{
    const modules=new Set(store.options.modules?.filter(row=>Number(row.grade)===moduleGrade.value).map(row=>row.id) || []);
    return store.options.materials?.filter(row=>modules.has(row.module_id)) || [];
});
const activeClass=computed(()=>classChoices.value.find(row=>Number(row.id)===Number(classId.value)));

function senderName(row) {
    return row.sender?.name
        || studentChoices.value.find(student=>Number(student.id)===Number(row.student_id))?.user?.name
        || 'Pengguna';
}
function ordered(items) {
    return [...items.filter(row=>row.pinned_at).sort((a,b)=>new Date(b.pinned_at)-new Date(a.pinned_at)),
        ...items.filter(row=>!row.pinned_at).sort((a,b)=>new Date(a.created_at)-new Date(b.created_at))];
}
function dateKey(value) { return new Date(value).toLocaleDateString('id-ID',{year:'numeric',month:'long',day:'numeric'}); }
function isNewDay(row,index) { return index===0 || dateKey(messages.value[index-1]?.created_at)!==dateKey(row.created_at); }
function timeLabel(value) { return new Date(value).toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit'}); }
function oldestMessageId(rows=messages.value) {
    const normal=rows.filter(row=>!row.pinned_at);
    return [...(normal.length?normal:rows)].sort((a,b)=>new Date(a.created_at)-new Date(b.created_at))[0]?.id || '';
}
function statusIcon(row) {
    if(row.receipt?.status==='read') return '✓✓';
    if(row.receipt?.status==='delivered') return '✓✓';
    return '✓';
}
function statusClass(row) { return row.receipt?.status==='read'?'is-read':''; }

async function refresh() {
    if (!store.user) return;
    try {
        const params=new URLSearchParams();
        if(classId.value) params.set('classroom_id',classId.value);
        if(search.value.trim()) params.set('search',search.value.trim());
        const queryKey=classId.value+'|'+search.value.trim();
        const sameQuery=queryKey===activeQueryKey;
        const previous=messages.value;
        const data=await call('chat/messages'+(params.size?'?'+params.toString():''));
        const wasNearBottom=!threadElement.value || threadElement.value.scrollHeight-threadElement.value.scrollTop-threadElement.value.clientHeight<100;
        const fetched=data.messages || [];
        const fetchedIds=new Set(fetched.map(row=>row.id));
        const retained=sameQuery?previous.filter(row=>!fetchedIds.has(row.id)):[];
        messages.value=ordered([...fetched,...retained]);
        if(!sameQuery) hasOlder.value=Boolean(data.has_more);
        activeQueryKey=queryKey;
        await nextTick();
        if(wasNearBottom && threadElement.value) threadElement.value.scrollTop=threadElement.value.scrollHeight;
        unread.value=data.unread || 0;
        emit('unread-updated',unread.value);
        online.value=data.students_online || 0;
        typing.value=data.students_typing || 0;
        if(classId.value) await call('chat/presence','POST',{typing:false,room_key:'student-'+classId.value}).catch(()=>{});
    } catch(e) {
        // Batas permintaan (429) saat pembaruan otomatis cukup dicoba lagi pada putaran berikutnya.
        if(e.status!==429) error.value=e.message;
    }
}
async function loadOlder() {
    if(loadingOlder.value || !hasOlder.value) return;
    const before=oldestMessageId();
    if(!before) return;
    loadingOlder.value=true;
    try {
        const params=new URLSearchParams({before});
        if(classId.value) params.set('classroom_id',classId.value);
        if(search.value.trim()) params.set('search',search.value.trim());
        const priorHeight=threadElement.value?.scrollHeight || 0;
        const data=await call('chat/messages?'+params.toString());
        const older=(data.messages || []).filter(row=>!messages.value.some(current=>current.id===row.id));
        messages.value=ordered([...older,...messages.value]);
        hasOlder.value=Boolean(data.has_more);
        await nextTick();
        if(threadElement.value) threadElement.value.scrollTop=threadElement.value.scrollHeight-priorHeight;
    } catch(e) { error.value=e.message; }
    finally { loadingOlder.value=false; }
}
function queueRefresh() {
    if(searchTimer) window.clearTimeout(searchTimer);
    searchTimer=window.setTimeout(()=>void refresh(),300);
}
function selectFiles(event) {
    const selected=[...event.target.files];
    event.target.value='';
    if(selected.length>3) { error.value='Pilih maksimal 3 file.';return; }
    if(selected.some(file=>file.size<1 || file.size>5*1024*1024)) { error.value='Setiap file harus berukuran 5 MiB atau kurang.';return; }
    files.value=selected;
    error.value='';
}
async function send() {
    if(busy.value) return;
    busy.value=true;error.value='';
    pendingMessage.value={id:'pending-'+Date.now(),sender:{name:store.user?.name},scope:scope.value,
        title:title.value.trim(),body:body.value.trim(),attachments:[],created_at:new Date().toISOString(),pending:true};
    await nextTick();
    if(threadElement.value) threadElement.value.scrollTop=threadElement.value.scrollHeight;
    try {
        if(!classId.value) throw new Error('Pilih kelas diskusi.');
        if(scope.value==='private' && !studentId.value) throw new Error('Pilih siswa untuk pesan privat.');
        if(scope.value==='material' && !materialId.value) throw new Error('Pilih materi diskusi.');
        const data=new FormData();
        data.set('classroom_id',classId.value);data.set('scope',scope.value);data.set('title',title.value.trim());
        data.set('body',body.value.trim());
        if(scope.value==='private') data.set('student_id',studentId.value);
        if(scope.value==='material') data.set('material_id',materialId.value);
        if(replyTo.value) data.set('reply_to',replyTo.value.id);
        const optimized=[];
        for(const file of files.value) optimized.push(await compressImage(file));
        if(optimized.reduce((sum,file)=>sum+file.size,0)>6*1024*1024) throw new Error('Jumlah ukuran lampiran maksimum 6 MiB setelah kompresi gambar.');
        for(const file of optimized) data.append('attachments[]',file);
        await call('chat/messages','POST',data);
        title.value='';body.value='';files.value=[];replyTo.value=null;
        pendingMessage.value=null;
        await refresh();
    } catch(e) { error.value=e.message; }
    finally { busy.value=false;pendingMessage.value=null; }
}
async function compressImage(file) {
    if(!file.type.startsWith('image/') || file.size<700*1024 || !window.createImageBitmap) return file;
    try {
        const bitmap=await createImageBitmap(file);
        const scale=Math.min(1,1600/Math.max(bitmap.width,bitmap.height));
        const canvas=document.createElement('canvas');
        canvas.width=Math.round(bitmap.width*scale);canvas.height=Math.round(bitmap.height*scale);
        canvas.getContext('2d').drawImage(bitmap,0,0,canvas.width,canvas.height);bitmap.close();
        const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/webp',.82));
        return blob && blob.size<file.size ? new File([blob],file.name.replace(/\.[^.]+$/,'')+'.webp',{type:'image/webp'}) : file;
    } catch { return file; }
}
function openMenu(event,row) {
    event?.preventDefault?.();
    actionMessage.value=row;
}
function closeMenu() { actionMessage.value=null; }
function startLongPress(event,row) {
    if(event.pointerType!=='touch') return;
    if(pressTimer) window.clearTimeout(pressTimer);
    pressTimer=window.setTimeout(()=>openMenu(event,row),550);
}
function clearLongPress() { if(pressTimer) window.clearTimeout(pressTimer);pressTimer=null; }
async function copyMessage(row) {
    try { await navigator.clipboard.writeText([row.title,row.body].filter(Boolean).join('\n'));closeMenu(); }
    catch { error.value='Clipboard tidak dapat diakses oleh browser.'; }
}
function reply(row) {
    replyTo.value=row;scope.value=row.scope==='private'?'private':(row.material_id?'material':'class');
    classId.value=String(row.classroom_id);
    studentId.value=row.student_id ? String(row.student_id) : '';
    materialId.value=row.material_id || '';
    closeMenu();
    document.querySelector('.teacher-chat-composer')?.scrollIntoView({behavior:'smooth',block:'end'});
}
function forward(row) {
    title.value='Diteruskan · '+(row.title || 'pesan diskusi');
    body.value='↪ '+(row.body || 'Lampiran atau pesan yang diteruskan');
    scope.value='class';replyTo.value=null;closeMenu();
    document.querySelector('.teacher-chat-composer')?.scrollIntoView({behavior:'smooth',block:'end'});
}
async function showInfo(row) {
    closeMenu();infoLoading.value=true;receiptInfo.value={message:row,readers:[],unread:[],delivered:0,total:0};
    try { Object.assign(receiptInfo.value,await call('chat/messages/'+row.id+'/info')); }
    catch(e) { error.value=e.message;receiptInfo.value=null; }
    finally { infoLoading.value=false; }
}
async function togglePin(row) {
    try { await call('chat/messages/'+row.id+'/pin','POST');closeMenu();await refresh(); }
    catch(e) { error.value=e.message; }
}
async function moderate(row) {
    try { await call('chat/messages/'+row.id+'/moderate','POST');closeMenu();await refresh(); }
    catch(e) { error.value=e.message; }
}
async function markUnread(row) {
    try { await call('chat/messages/'+row.id+'/unread','POST');closeMenu();window.location.assign('/'); }
    catch(e) { error.value=e.message; }
}
async function removeMessage(row) {
    if(!window.confirm('Hapus pesan ini?')) return;
    try { await call('chat/messages/'+row.id,'DELETE');closeMenu();await refresh(); }
    catch(e) { error.value=e.message; }
}
function mention(name) { body.value+=(body.value && !body.value.endsWith(' ')?' ':'')+'@'+name+' '; }
let lastTypingSent=0;
function noteTyping() {
    // Kirim status "mengetik" paling sering sekali per 5 detik agar tidak memicu batas permintaan.
    if(typingTimer || Date.now()-lastTypingSent<5000) return;
    typingTimer=window.setTimeout(()=>{
        typingTimer=null;lastTypingSent=Date.now();
        call('chat/presence','POST',{typing:true,room_key:classId.value?'student-'+classId.value:null}).catch(()=>{});
    },250);
}
function dismissOnOutside(event) { if(!event.target.closest('.teacher-chat-message')) closeMenu(); }
onMounted(async()=>{
    classId.value=String(classChoices.value[0]?.id || '');
    await refresh();
    timer=window.setInterval(()=>{if(!document.hidden)void refresh();},15000);
    document.addEventListener('click',dismissOnOutside);
});
onUnmounted(()=>{
    if(timer)window.clearInterval(timer);if(typingTimer)window.clearTimeout(typingTimer);if(searchTimer)window.clearTimeout(searchTimer);
    clearLongPress();document.removeEventListener('click',dismissOnOutside);
});
</script>

<template>
  <section class="panel space-y-4 teacher-chat-panel">
    <div class="teacher-chat-topbar">
      <div class="teacher-chat-avatar" aria-hidden="true">{{ activeClass?.name?.slice(0,1) || '💬' }}</div>
      <div class="teacher-chat-heading"><h2 class="heading">{{ activeClass?.name || 'Ruang diskusi' }}</h2><p>{{ online }} siswa online<span v-if="typing"> · {{ typing }} sedang mengetik</span></p></div>
      <span v-if="unread" class="tag">{{ unread }} belum dibaca</span>
    </div>
    <p class="teacher-chat-help">Pesan tersinkron otomatis tiap 15 detik. Tekan lama pesan di HP atau klik kanan di laptop untuk melihat aksi.</p>
    <p v-if="error" class="notice" role="alert">{{ error }}</p>
    <div class="grid gap-3 sm:grid-cols-2">
      <label>Kelas<select v-model="classId" @change="studentId='';materialId='';messages=[];refresh()"><option value="">Pilih kelas</option><option v-for="row in classChoices" :key="row.id" :value="String(row.id)">{{ row.name }}</option></select></label>
      <label>Cari pesan<input v-model="search" type="search" placeholder="Judul atau isi" @input="queueRefresh"></label>
    </div>
    <div ref="threadElement" class="teacher-chat-thread" aria-live="polite">
      <p v-if="hasOlder" class="teacher-chat-load-more"><button class="btn-alt" :disabled="loadingOlder" @click="loadOlder">{{ loadingOlder?'Memuat…':'Muat pesan sebelumnya' }}</button></p>
      <p v-if="!messages.length && !pendingMessage">Belum ada pesan di kelas ini.</p>
      <template v-for="(row,index) in messages" :key="row.id">
        <div v-if="isNewDay(row,index)" class="teacher-chat-day"><span>{{ dateKey(row.created_at) }}</span></div>
        <article class="teacher-chat-message" :class="[String(row.sender_id)===String(store.user?.id)?'is-outgoing':'is-incoming',row.pinned_at?'is-pinned':'',actionMessage?.id===row.id?'has-context':'']"
          @contextmenu.prevent="openMenu($event,row)" @pointerdown="startLongPress($event,row)" @pointerup="clearLongPress" @pointerleave="clearLongPress" @pointercancel="clearLongPress">
          <div v-if="row.scope!=='private' || String(row.sender_id)!==String(store.user?.id)" class="teacher-chat-sender">{{ senderName(row) }}</div>
          <div v-if="row.reply" class="teacher-chat-reply-preview"><strong>{{ row.reply.sender?.name || 'Pesan dibalas' }}</strong><span>{{ row.reply.body || row.reply.title || 'Lampiran' }}</span></div>
          <p v-if="row.title" class="teacher-chat-title">{{ row.title }}</p>
          <p v-if="row.body" class="teacher-chat-body">{{ row.body }}</p>
          <div v-for="file in row.attachments" :key="file.id"><a :href="'/guru/chat/attachments/'+file.id" target="_blank" rel="noopener noreferrer">📎 {{ file.name }} · {{ Math.ceil(file.bytes/1024) }} KB</a></div>
          <div class="teacher-chat-foot"><span v-if="row.pinned_at" class="teacher-chat-pin">Disematkan</span><time>{{ timeLabel(row.created_at) }}</time><span v-if="String(row.sender_id)===String(store.user?.id)" class="teacher-chat-receipt" :class="statusClass(row)" :aria-label="row.receipt?.status==='read'?'Sudah dibaca':row.receipt?.status==='delivered'?'Terkirim ke perangkat':'Terkirim'">{{ row.pending?'◷':statusIcon(row) }}</span></div>
          <div v-if="actionMessage?.id===row.id" class="teacher-chat-context" role="menu" @click.stop>
            <button role="menuitem" @click="reply(row)">Balas</button>
            <button role="menuitem" @click="forward(row)">Teruskan</button>
            <button role="menuitem" @click="copyMessage(row)">Salin</button>
            <button role="menuitem" @click="showInfo(row)">Info pesan</button>
            <button v-if="String(row.sender_id)!==String(store.user?.id)" role="menuitem" @click="markUnread(row)">Tandai belum dibaca</button>
            <button v-if="String(row.sender_id)===String(store.user?.id)" role="menuitem" @click="removeMessage(row)">Hapus pesan</button>
            <button role="menuitem" @click="togglePin(row)">{{ row.pinned_at?'Lepas sematan':'Sematkan' }}</button>
            <button role="menuitem" @click="moderate(row)">{{ row.moderated_at?'Pulihkan':'Moderasi / sembunyikan' }}</button>
          </div>
        </article>
      </template>
      <article v-if="pendingMessage" class="teacher-chat-message is-outgoing is-pending"><p v-if="pendingMessage.title" class="teacher-chat-title">{{ pendingMessage.title }}</p><p v-if="pendingMessage.body" class="teacher-chat-body">{{ pendingMessage.body }}</p><div class="teacher-chat-foot"><time>{{ timeLabel(pendingMessage.created_at) }}</time><span class="teacher-chat-receipt" aria-label="Sedang dikirim">◷</span></div></article>
    </div>
    <form class="teacher-chat-composer grid gap-3 rounded-xl bg-paper p-4" @submit.prevent="send">
      <div v-if="replyTo" class="teacher-chat-reply-box"><strong>Balas {{ replyTo.sender?.name || 'pesan' }}</strong><span>{{ replyTo.body || replyTo.title || 'Lampiran' }}</span><button type="button" aria-label="Batal membalas" @click="replyTo=null">×</button></div>
      <label>Ruang<select v-model="scope"><option value="private">Privat ke siswa</option><option value="class">Diskusi kelas</option><option value="material">Diskusi materi</option></select></label>
      <label v-if="scope==='private'">Siswa<select v-model="studentId" required><option value="">Pilih siswa</option><option v-for="row in studentChoices" :key="row.id" :value="String(row.id)">{{ row.user?.name || row.name }}</option></select></label>
      <label v-if="scope==='material'">Materi<select v-model="materialId" required><option value="">Pilih materi</option><option v-for="row in materialChoices" :key="row.id" :value="row.id">{{ row.title }}</option></select></label>
      <label>Judul<input v-model="title" maxlength="150" placeholder="Topik (opsional)"></label>
      <label>Pesan<textarea v-model="body" rows="3" maxlength="5000" placeholder="Tulis pesan…" @input="noteTyping"></textarea></label>
      <div class="flex flex-wrap items-center gap-2"><span class="text-sm">Sebut:</span><button v-for="row in studentChoices.slice(0,8)" :key="row.id" type="button" class="btn-alt" @click="mention(row.user?.name || row.name)">@{{ row.user?.name || row.name }}</button></div>
      <div class="flex gap-2"><button v-for="emoji in ['😊','🙏','👍','💡','📚']" :key="emoji" type="button" class="btn-alt px-3" @click="body+=emoji">{{ emoji }}</button></div>
      <label>Lampiran · JPG, PNG, WebP, PDF, DOC, DOCX · maks. 3 file, 5 MiB per file, total 6 MiB<input type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf,.doc,.docx" @change="selectFiles"></label>
      <p v-if="files.length" class="text-sm">{{ files.length }} file dipilih · {{ files.map(file=>file.name).join(', ') }}</p>
      <button class="btn justify-self-end" :disabled="busy">{{ busy?'Mengirim…':'Kirim' }}</button>
    </form>
    <dialog v-if="receiptInfo" open class="teacher-chat-info" @click.self="receiptInfo=null">
      <div class="teacher-chat-info-card"><button class="btn-alt teacher-chat-info-close" @click="receiptInfo=null">Tutup</button><h3>Info pesan</h3><p>{{ receiptInfo.message?.body || receiptInfo.message?.title || 'Lampiran' }}</p><p v-if="infoLoading">Mengambil status baca…</p><p><strong>Sudah membaca ({{ receiptInfo.readers?.length || 0 }})</strong></p><ul><li v-for="reader in receiptInfo.readers" :key="reader.id">{{ reader.name }} · {{ new Date(reader.read_at).toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit'}) }}</li></ul><p><strong>Belum membaca ({{ receiptInfo.unread?.length || 0 }})</strong></p><ul><li v-for="(name,index) in receiptInfo.unread" :key="index">{{ name }}</li></ul><small>{{ receiptInfo.delivered || 0 }} dari {{ receiptInfo.total || 0 }} perangkat menerima pesan</small></div>
    </dialog>
  </section>
</template>
