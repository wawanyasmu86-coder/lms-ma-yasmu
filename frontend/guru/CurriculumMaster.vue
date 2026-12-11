<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { call } from './store.js';
import { importRows } from './imports.js';
import { curriculumHeaders as headings, flattenPilotCurriculum, normalizeCurriculumRows } from './curriculum-import.js';
const state = ref({curricula:[],material_mappings:[],materials:[],revisions:[],kko_verbs:[],can_manage:false});
const outcomeDrafts = reactive({});
const unitDrafts = reactive({});
const objectiveDrafts = reactive({});
const indicatorDrafts = reactive({});
const mappingDrafts = reactive({});
const fileInput = ref(null);
const busy = ref(false);
const error = ref('');
const info = ref('');
const curricula = computed(()=>state.value.curricula || []);
const labels = {needs_review:'Menunggu verifikasi',verified:'Terverifikasi',rejected:'Perlu revisi',draft:'Draf',under_review:'Dalam peninjauan',approved:'Disetujui',archived:'Diarsipkan',active:'Aktif',proposed:'Usulan pemetaan'};

async function run(work) {
    if (busy.value) return;
    busy.value=true; error.value=''; info.value='';
    try { await work(); }
    catch (e) { error.value=e.message; }
    finally { busy.value=false; }
}

async function load() {
    state.value=await call('curriculum/master');
    for (const curriculum of curricula.value) for (const phase of curriculum.phases || [])
        for (const subject of phase.subjects || []) for (const element of subject.elements || [])
            for (const outcome of element.outcomes || []) {
                outcomeDrafts[outcome.id] ??= {statement:outcome.statement || '',source_note:outcome.source_note || ''};
                for (const unit of outcome.units || []) unitDrafts[unit.id] ??= {
                    title:unit.title,grade:unit.grade,semester:unit.semester,sequence:unit.sequence,
                    allocation_minutes:unit.allocation_minutes,source_chapter:unit.source_chapter,mapping_note:unit.mapping_note || '',
                    status:unit.status,
                };
                for (const unit of outcome.units || []) for (const objective of unit.objectives || []) {
                    objectiveDrafts[objective.id] ??= {
                        name:objective.name,description:objective.description,topic:objective.topic,kko:objective.kko,
                        sequence:objective.sequence,allocation_minutes:objective.allocation_minutes,
                        active:objective.active,minimum:objective.criterion.minimum,excellent:objective.criterion.excellent,
                    };
                    for (const indicator of objective.indicators || []) indicatorDrafts[indicator.id] ??= {
                        dimension:indicator.dimension,description:indicator.description,active:indicator.active,
                    };
                }
            }
}

function catalogRows() {
    const rows=[];
    for (const curriculum of curricula.value) for (const phase of curriculum.phases || [])
        for (const subject of phase.subjects || []) for (const element of subject.elements || [])
            for (const outcome of element.outcomes || []) for (const unit of outcome.units || [])
                for (const objective of unit.objectives || []) {
                    const maps=state.value.material_mappings.filter(item=>Number(item.curriculum_unit_id)===Number(unit.id));
                    const indicators=objective.indicators?.length ? objective.indicators : [null];
                    for (const indicator of indicators) {
                        rows.push({
                            curriculum_code:curriculum.code,curriculum_name:curriculum.name,curriculum_version:curriculum.version,
                            curriculum_source_reference:curriculum.source_reference || '',phase_code:phase.code,phase_name:phase.name,
                            phase_grade_from:phase.grade_from,phase_grade_to:phase.grade_to,subject_code:subject.code,subject_name:subject.name,
                            element_code:element.code,element_name:element.name,element_verification_status:element.verification_status,
                            outcome_code:outcome.code,outcome_statement:outcome.statement || '',outcome_source_note:outcome.source_note || '',
                            outcome_verification_status:outcome.verification_status,unit_code:unit.code,unit_grade:unit.grade,
                            unit_semester:unit.semester ?? '',unit_chapter:unit.source_chapter ?? '',unit_title:unit.title,
                            unit_sequence:unit.sequence,unit_allocation_minutes:unit.allocation_minutes ?? '',
                            unit_material_chapters:maps.map(item=>item.chapter).join('|'),
                            unit_material_mappings:JSON.stringify(maps.map(item=>({
                                material_id:item.material_id,chapter:item.chapter,mapping_status:item.mapping_status,
                                mapping_note:item.mapping_note || '',
                            }))),
                            unit_mapping_status:maps[0]?.mapping_status || 'proposed',
                            unit_mapping_note:unit.mapping_note || '',unit_verification_status:unit.verification_status,
                            objective_code:objective.code,objective_name:objective.name,objective_description:objective.description,
                            objective_kko:objective.kko,objective_topic:objective.topic,objective_criterion:JSON.stringify(objective.criterion),
                            objective_sequence:objective.sequence,objective_allocation_minutes:objective.allocation_minutes ?? '',
                            objective_verification_status:objective.verification_status,iktp_code:indicator?.code || '',
                            iktp_dimension:indicator?.dimension || '',iktp_description:indicator?.description || '',
                            iktp_verification_status:indicator?.verification_status || 'needs_review',
                        });
                    }
                }
    return rows;
}

function cell(value) {
    if (value == null) return {value:'',type:String,format:'@'};
    return {value:String(value),type:String,format:'@'};
}

async function downloadWorkbook(rows,name) {
    const {default:writeExcelFile}=await import('write-excel-file/browser');
    const header=headings.map(value=>({value,fontWeight:'bold',backgroundColor:'#D8EAE3'}));
    const body=rows.map(row=>headings.map(key=>cell(row[key])));
    await writeExcelFile([header,...body],{columns:headings.map(()=>({width:24})),sheet:'Kurikulum'}).toFile(name);
}

async function exportWorkbook() {
    const rows=catalogRows();
    if (!rows.length) throw new Error('Belum ada data kurikulum untuk diekspor.');
    await downloadWorkbook(rows,'Ekspor_Master_Kurikulum.xlsx');
    info.value='Ekspor Excel selesai.';
}

async function downloadTemplate() {
    const pilot=await call('curriculum/master/pilot-data');
    await downloadWorkbook(flattenPilotCurriculum(pilot),'Template_Master_Kurikulum_Akidah_Akhlak.xlsx');
    info.value='Template Excel berisi data sumber dan status verifikasi awal telah diunduh.';
}

async function importData(rows) {
    const result=await call('curriculum/master/import','POST',{rows:normalizeCurriculumRows(rows)});
    await load();
    info.value='Impor selesai. '+result.counts.units+' unit, '+result.counts.objectives+' TP, '+result.counts.indicators+' IKTP baru.'
        +(result.counts.unmatched_material_mappings?` ${result.counts.unmatched_material_mappings} pemetaan bab belum menemukan materi lokal.`:'');
}

async function importPilot() {
    const data=await call('curriculum/master/pilot-data');
    await importData(flattenPilotCurriculum(data));
}

async function importFile() {
    const file=fileInput.value?.files?.[0];
    if (!file) throw new Error('Pilih file XLSX, CSV, atau JSON.');
    let rows;
    if (file.name.toLowerCase().endsWith('.json')) {
        const value=JSON.parse(await file.text());
        rows=value.phases ? flattenPilotCurriculum(value) : (Array.isArray(value) ? value : value.rows);
    } else rows=await importRows(file,'rows');
    if (!Array.isArray(rows) || !rows.length) throw new Error('File tidak berisi baris kurikulum.');
    await importData(rows);
    if (fileInput.value) fileInput.value.value='';
}

function mappingsFor(unit) { return state.value.material_mappings.filter(item=>Number(item.curriculum_unit_id)===Number(unit.id)); }
function materialChoices(unit) { return state.value.materials.filter(item=>Number(item.grade)===Number(unit.grade)); }
async function saveOutcome(outcome) {
    await call('curriculum/master/outcomes/'+outcome.id,'PUT',outcomeDrafts[outcome.id]);
    await load(); info.value='Rumusan CP tersimpan sebagai data draf.';
}
async function saveUnit(unit) {
    await call('curriculum/master/units/'+unit.id,'PUT',unitDrafts[unit.id]);
    await load(); info.value='Urutan ATP, alokasi waktu, dan judul unit tersimpan.';
}
function criterionFromDraft(objective) {
    const criterion=JSON.parse(JSON.stringify(objective.criterion));
    criterion.minimum=Number(objectiveDrafts[objective.id].minimum);
    criterion.excellent=Number(objectiveDrafts[objective.id].excellent);
    const partial=criterion.bands.find(band=>band.key==='paham_sebagian');
    const mastered=criterion.bands.find(band=>band.key==='paham_utuh');
    const enrichment=criterion.bands.find(band=>band.key==='pengayaan');
    if (partial && mastered && enrichment) {
        partial.max_exclusive=criterion.minimum;
        mastered.min_inclusive=criterion.minimum;
        mastered.max_exclusive=criterion.excellent;
        enrichment.min_inclusive=criterion.excellent;
    }
    return criterion;
}
async function saveObjective(objective) {
    const draft=objectiveDrafts[objective.id];
    await call('curriculum/master/objectives/'+objective.id,'PUT',{
        name:draft.name,description:draft.description,topic:draft.topic,kko:draft.kko,
        sequence:draft.sequence,allocation_minutes:draft.allocation_minutes,active:draft.active,
        criterion:criterionFromDraft(objective),
    });
    await load(); info.value='TP dan kriteria KKTP tersimpan.';
}
async function saveIndicator(indicator) {
    await call('curriculum/master/indicators/'+indicator.id,'PUT',indicatorDrafts[indicator.id]);
    await load(); info.value='IKTP tersimpan.';
}
async function verify(type,row) {
    const verification_status=row.verification_status==='verified'?'needs_review':'verified';
    await call('curriculum/master/verify','POST',{type,id:row.id,verification_status});
    await load(); info.value=verification_status==='verified'?'Data ditandai terverifikasi.':'Status verifikasi dikembalikan ke perlu tinjau.';
}
async function saveMapping(unit,material,status) {
    await call('curriculum/master/mappings','POST',{
        curriculum_unit_id:unit.id,material_id:material.id,mapping_status:status,
        mapping_note:unitDrafts[unit.id]?.mapping_note || '',
    });
    await load(); info.value='Pemetaan unit dan materi diperbarui.';
}
async function submit(curriculum) {
    await call('curriculum/master/curricula/'+curriculum.id+'/submit','POST',{});
    await load(); info.value='Kurikulum diajukan untuk peninjauan.';
}
async function review(curriculum,decision) {
    const comments=decision==='approved'?'Disetujui setelah verifikasi.':'Perlu revisi sebelum disetujui.';
    await call('curriculum/master/curricula/'+curriculum.id+'/review','POST',{decision,comments});
    await load(); info.value=decision==='approved'?'Versi kurikulum disetujui.':'Kurikulum ditolak dan kembali untuk revisi.';
}
async function setCurriculumStatus(curriculum,status) {
    await call('curriculum/master/curricula/'+curriculum.id,'PUT',{status});
    await load(); info.value=status==='archived'?'Versi kurikulum diarsipkan.':'Versi kurikulum dikembalikan ke draf.';
}
function criterionSummary(criterion) {
    const boundary=band=>{
        const lower=band.min_inclusive!=null?`≥${band.min_inclusive}`:band.min_exclusive!=null?`>${band.min_exclusive}`:null;
        const upper=band.max_inclusive!=null?`≤${band.max_inclusive}`:band.max_exclusive!=null?`<${band.max_exclusive}`:null;
        return [lower,upper].filter(Boolean).join(' dan ');
    };
    return (criterion?.bands || []).map(band=>`${band.label}: ${boundary(band)}`).join(' · ');
}
function criterionUnit(criterion) { return criterion?.mode==='percent'?'%':'poin'; }

onMounted(()=>run(load));
</script>

<template>
  <main class="space-y-4" aria-labelledby="curriculum-master-title">
    <header class="panel space-y-3">
      <div>
        <h2 id="curriculum-master-title" class="heading">Master Kurikulum dan ATP</h2>
        <p class="mt-1 text-sm">Kelola hierarki kurikulum, CP, unit, TP, IKTP, sumber, dan status verifikasi.</p>
      </div>
      <p class="notice">Rumusan CP dan elemen pada lampiran belum tersedia secara resmi. Data awal ditandai menunggu verifikasi. Pemetaan bab XI adalah usulan karena urutan materi lokal berbeda.</p>
      <div v-if="state.can_manage" class="flex flex-wrap items-center gap-2">
        <button class="btn" :disabled="busy" @click="run(importPilot)">Impor data pilot dari lampiran</button>
        <button class="btn-alt" :disabled="busy" @click="run(downloadTemplate)">Unduh template Excel</button>
        <button class="btn-alt" :disabled="busy" @click="run(exportWorkbook)">Ekspor Excel</button>
        <label class="btn-alt cursor-pointer">Pilih file Excel/CSV/JSON<input ref="fileInput" class="sr-only" type="file" accept=".xlsx,.csv,.json" @change="run(importFile)"></label>
      </div>
      <p v-else class="text-sm">Akun ini dapat melihat kurikulum. Perubahan dan persetujuan hanya tersedia untuk administrator.</p>
      <p v-if="error" class="notice" role="alert">{{ error }}</p>
      <p v-if="info" class="notice" role="status">{{ info }}</p>
    </header>

    <section v-for="curriculum in curricula" :key="curriculum.id" class="panel space-y-4">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h3 class="text-lg font-bold">{{ curriculum.name }}</h3>
          <p class="text-sm">Kode {{ curriculum.code }} · Versi {{ curriculum.version }} · {{ labels[curriculum.status] || curriculum.status }}</p>
          <p class="mt-1 text-xs">Sumber: {{ curriculum.source_reference }}</p>
        </div>
        <div v-if="state.can_manage" class="flex flex-wrap gap-2">
          <button v-if="curriculum.status==='archived'" class="btn-alt" :disabled="busy" @click="run(()=>setCurriculumStatus(curriculum,'draft'))">Aktifkan kembali</button>
          <button v-else-if="['draft','rejected'].includes(curriculum.status)" class="btn-alt" :disabled="busy" @click="run(()=>setCurriculumStatus(curriculum,'archived'))">Arsipkan versi</button>
          <button v-if="['draft','rejected'].includes(curriculum.status)" class="btn-alt" :disabled="busy" @click="run(()=>submit(curriculum))">Ajukan peninjauan</button>
          <template v-if="curriculum.status==='under_review'">
            <button class="btn" :disabled="busy" @click="run(()=>review(curriculum,'approved'))">Setujui</button>
            <button class="btn-alt" :disabled="busy" @click="run(()=>review(curriculum,'rejected'))">Minta revisi</button>
          </template>
        </div>
      </div>

      <fieldset :disabled="['approved','under_review','archived'].includes(curriculum.status)" class="min-w-0 space-y-3 border-0 p-0">
      <details v-for="phase in curriculum.phases" :key="phase.id" open class="rounded-xl border border-stone-200 p-3">
        <summary class="cursor-pointer font-bold">{{ phase.name }} · Kelas {{ phase.grade_from }}–{{ phase.grade_to }} · {{ labels[phase.verification_status] || phase.verification_status }}</summary>
        <div class="mt-3 space-y-3">
          <button v-if="state.can_manage && phase.verification_status!=='verified'" class="btn-alt" :disabled="busy" @click="run(()=>verify('phase',phase))">Verifikasi fase</button>
          <div v-for="subject in phase.subjects" :key="subject.id" class="rounded-lg bg-paper p-3">
            <h4 class="font-bold">{{ subject.name }} <span class="text-xs font-normal">· {{ labels[subject.verification_status] || subject.verification_status }}</span></h4>
            <button v-if="state.can_manage && subject.verification_status!=='verified'" class="btn-alt mt-2" :disabled="busy" @click="run(()=>verify('subject',subject))">Verifikasi mata pelajaran</button>
            <div v-for="element in subject.elements" :key="element.id" class="mt-3 space-y-3">
              <div class="flex flex-wrap items-center gap-2">
                <strong>{{ element.name }}</strong><span class="text-xs">{{ labels[element.verification_status] || element.verification_status }}</span>
                <button v-if="state.can_manage && element.verification_status!=='verified'" class="btn-alt" :disabled="busy" @click="run(()=>verify('element',element))">Verifikasi elemen</button>
              </div>

              <article v-for="outcome in element.outcomes" :key="outcome.id" class="space-y-3 rounded-xl border border-stone-200 bg-white p-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <div><h5 class="font-bold">CP {{ outcome.code }}</h5><span class="text-xs">{{ labels[outcome.verification_status] || outcome.verification_status }}</span></div>
                  <button v-if="state.can_manage" class="btn-alt" :disabled="busy" @click="run(()=>verify('outcome',outcome))">{{ outcome.verification_status==='verified'?'Tinjau ulang CP':'Verifikasi CP' }}</button>
                </div>
                <p v-if="!outcome.statement" class="notice">Rumusan CP resmi belum tercantum pada sumber. Isi setelah memeriksa dokumen kurikulum resmi.</p>
                <template v-if="state.can_manage">
                  <label>Rumusan CP<textarea v-model="outcomeDrafts[outcome.id].statement" rows="4" maxlength="10000" placeholder="Tempel rumusan dari sumber resmi yang telah diperiksa."></textarea></label>
                  <label>Catatan sumber dan verifikasi<textarea v-model="outcomeDrafts[outcome.id].source_note" rows="2" maxlength="5000"></textarea></label>
                  <button class="btn" :disabled="busy" @click="run(()=>saveOutcome(outcome))">Simpan CP</button>
                </template>
                <p v-else-if="outcome.source_note" class="text-sm">{{ outcome.source_note }}</p>

                <div v-for="unit in [...outcome.units].sort((a,b)=>a.grade-b.grade || a.sequence-b.sequence)" :key="unit.id" class="space-y-3 rounded-lg bg-paper p-3">
                  <div class="flex flex-wrap items-center justify-between gap-2">
                    <div><h6 class="font-bold">ATP {{ unit.sequence }} · Kelas {{ unit.grade }}{{ unit.semester ? ' · Semester '+unit.semester : ' · Semester belum ditentukan' }}</h6>
                      <p class="text-sm">{{ unit.title }} · {{ labels[unit.verification_status] || unit.verification_status }}</p>
                    </div>
                    <button v-if="state.can_manage && unit.verification_status!=='verified'" class="btn-alt" :disabled="busy" @click="run(()=>verify('unit',unit))">Verifikasi unit</button>
                  </div>
                  <div v-if="state.can_manage" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                    <label>Judul unit<input v-model="unitDrafts[unit.id].title" maxlength="255"></label>
                    <label>Kelas<input v-model.number="unitDrafts[unit.id].grade" type="number" min="10" max="12"></label>
                    <label>Semester<select v-model="unitDrafts[unit.id].semester"><option :value="null">Belum ditentukan</option><option :value="1">1</option><option :value="2">2</option></select></label>
                    <label>Urutan ATP<input v-model.number="unitDrafts[unit.id].sequence" type="number" min="1" max="999"></label>
                    <label>Alokasi waktu (menit)<input v-model.number="unitDrafts[unit.id].allocation_minutes" type="number" min="1" max="10000"></label>
                    <label>Bab sumber<input v-model.number="unitDrafts[unit.id].source_chapter" type="number" min="1" max="999"></label>
                    <label>Status unit<select v-model="unitDrafts[unit.id].status"><option value="active">Aktif</option><option value="archived">Diarsipkan</option></select></label>
                    <label class="sm:col-span-2">Catatan pemetaan<textarea v-model="unitDrafts[unit.id].mapping_note" rows="2"></textarea></label>
                    <button class="btn self-end" :disabled="busy" @click="run(()=>saveUnit(unit))">Simpan unit</button>
                    <strong class="text-sm">Pemetaan ke materi yang sudah ada</strong>
                    <p v-if="!mappingsFor(unit).length" class="text-sm">Belum ada materi yang dipetakan.</p>
                    <div v-for="mapping in mappingsFor(unit)" :key="mapping.material_id" class="flex flex-wrap items-center gap-2 text-sm">
                      <span>Kelas {{ mapping.grade }} · Bab {{ mapping.chapter }} · {{ mapping.title }} · {{ labels[mapping.mapping_status] || mapping.mapping_status }}</span>
                      <button v-if="state.can_manage && mapping.mapping_status!=='verified'" class="btn-alt" :disabled="busy" @click="run(()=>saveMapping(unit,{id:mapping.material_id},'verified'))">Verifikasi pemetaan</button>
                    </div>
                    <div v-if="state.can_manage" class="flex flex-wrap gap-2">
                      <select v-model="mappingDrafts[unit.id]" aria-label="Pilih materi untuk dipetakan"><option value="">Pilih materi kelas {{ unit.grade }}</option><option v-for="material in materialChoices(unit)" :key="material.id" :value="material.id">Bab {{ material.chapter }} · {{ material.title }}</option></select>
                      <button class="btn-alt" :disabled="busy || !mappingDrafts[unit.id]" @click="run(()=>saveMapping(unit,{id:mappingDrafts[unit.id]},'proposed'))">Tambahkan usulan</button>
                    </div>
                  </div>

                  <div v-for="objective in unit.objectives" :key="objective.id" class="rounded-lg border border-stone-200 bg-white p-3">
                    <div class="flex flex-wrap items-center justify-between gap-2"><strong>TP {{ objective.code }} · {{ objective.name }}</strong>
                      <button v-if="state.can_manage && objective.verification_status!=='verified'" class="btn-alt" :disabled="busy" @click="run(()=>verify('objective',objective))">Verifikasi TP</button></div>
                    <p class="my-2 text-sm">{{ objective.description }}</p>
                    <p class="text-xs">{{ criterionSummary(objective.criterion) }} ({{ criterionUnit(objective.criterion) }}) · {{ labels[objective.verification_status] || objective.verification_status }}</p>
                    <div v-if="state.can_manage" class="mt-3 grid gap-2 sm:grid-cols-2">
                      <label>Nama TP<input v-model="objectiveDrafts[objective.id].name" maxlength="255"></label>
                      <label>Topik<input v-model="objectiveDrafts[objective.id].topic" maxlength="180"></label>
                      <label class="sm:col-span-2">Rumusan TP<textarea v-model="objectiveDrafts[objective.id].description" rows="2" maxlength="5000"></textarea></label>
                      <label>Kata kerja KKO<select v-model="objectiveDrafts[objective.id].kko"><option v-for="verb in state.kko_verbs" :key="verb" :value="verb">{{ verb }}</option></select></label>
                      <label>Urutan TP<input v-model.number="objectiveDrafts[objective.id].sequence" type="number" min="1" max="999"></label>
                      <label>Alokasi waktu (menit)<input v-model.number="objectiveDrafts[objective.id].allocation_minutes" type="number" min="1" max="10000"></label>
                      <label>Status TP<select v-model="objectiveDrafts[objective.id].active"><option :value="true">Aktif</option><option :value="false">Diarsipkan</option></select></label>
                      <label>Ambang ketuntasan ({{ criterionUnit(objective.criterion) }})<input v-model.number="objectiveDrafts[objective.id].minimum" type="number" min="0" :max="objective.criterion.mode==='percent'?100:10000" step="0.01"></label>
                      <label>Ambang pengayaan ({{ criterionUnit(objective.criterion) }})<input v-model.number="objectiveDrafts[objective.id].excellent" type="number" min="0" :max="objective.criterion.mode==='percent'?100:10000" step="0.01"></label>
                      <button class="btn sm:col-span-2" :disabled="busy" @click="run(()=>saveObjective(objective))">Simpan TP dan KKTP</button>
                    </div>
                    <div v-for="indicator in objective.indicators" :key="indicator.id" class="mt-2 flex flex-wrap items-start justify-between gap-2 border-t pt-2 text-sm">
                      <span v-if="!state.can_manage"><strong>{{ {kognitif:'Kognitif',afektif_reflektif:'Afektif/reflektif',perilaku_praktis:'Perilaku/praktis'}[indicator.dimension] || indicator.dimension }}:</strong> {{ indicator.description }}</span>
                      <div v-else class="grid w-full gap-2 sm:grid-cols-[1fr_2fr_auto]">
                        <label>Dimensi IKTP<select v-model="indicatorDrafts[indicator.id].dimension"><option value="kognitif">Kognitif</option><option value="afektif_reflektif">Afektif/reflektif</option><option value="perilaku_praktis">Perilaku/praktis</option></select></label>
                        <label>Indikator<textarea v-model="indicatorDrafts[indicator.id].description" rows="2" maxlength="500"></textarea></label>
                        <label>Status IKTP<select v-model="indicatorDrafts[indicator.id].active"><option :value="true">Aktif</option><option :value="false">Diarsipkan</option></select></label>
                        <button class="btn-alt sm:col-span-3" :disabled="busy" @click="run(()=>saveIndicator(indicator))">Simpan IKTP</button>
                      </div>
                      <button v-if="state.can_manage && indicator.verification_status!=='verified'" class="btn-alt" :disabled="busy" @click="run(()=>verify('indicator',indicator))">Verifikasi IKTP</button>
                    </div>
                  </div>
                </div>
              </article>
            </div>
          </div>
        </div>
      </details>
      </fieldset>
    </section>

    <section v-if="state.can_manage && state.revisions.length" class="panel space-y-2">
      <h3 class="font-bold">Riwayat perubahan terbaru</h3>
      <details v-for="revision in state.revisions.slice(0,20)" :key="revision.id" class="border-t py-2 text-sm">
        <summary class="cursor-pointer">{{ revision.entity_type }} · {{ revision.action }} · revisi {{ revision.revision }} · {{ revision.changed_by?.name || 'Impor sistem' }} · {{ new Date(revision.created_at).toLocaleString('id-ID') }}</summary>
        <pre class="mt-2 max-h-64 overflow-auto whitespace-pre-wrap text-xs">{{ JSON.stringify(revision.snapshot,null,2) }}</pre>
      </details>
    </section>
  </main>
</template>
