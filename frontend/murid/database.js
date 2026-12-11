import { registerPlugin } from '@capacitor/core';
import { kinds, statuses, tables, curriculumTables, localTables } from './protocol.js';
const lessons = __PREVIEW__;

export const native = registerPlugin('LocalSchool');
const make = (sql,...args) => ({sql,args});
const queueSchema = make(`CREATE TABLE IF NOT EXISTS sync_queue (
        seq INTEGER PRIMARY KEY AUTOINCREMENT,
        id TEXT NOT NULL UNIQUE,
        kind TEXT NOT NULL CHECK(kind IN ('answer','submission','reflection','progress','message','objective_complete','assessment','noncognitive')),
        payload TEXT NOT NULL,
        status TEXT NOT NULL CHECK(status IN ('PENDING','WAITING','SYNCING','SUCCESS','FAILED')),
        attempts INTEGER NOT NULL DEFAULT 0,
        next_at INTEGER NOT NULL DEFAULT 0,
        error TEXT,
        reconciled INTEGER NOT NULL DEFAULT 0,
        created_at INTEGER NOT NULL
    )`);
const schema = [
    ...tables.map(table => make('CREATE TABLE IF NOT EXISTS ' + table + ' (id TEXT PRIMARY KEY, data TEXT NOT NULL)')),
    make('CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL)'),
    queueSchema,
    make("CREATE VIEW IF NOT EXISTS iktp AS SELECT * FROM objective_indicators"),
    make("CREATE VIEW IF NOT EXISTS kktp AS SELECT id, json_extract(data, '$.criterion') AS data FROM learning_objectives"),
    make("CREATE VIEW IF NOT EXISTS diagnostic_tests AS SELECT * FROM curriculum_assessments WHERE json_extract(data, '$.type')='diagnostik'"),
    make("CREATE VIEW IF NOT EXISTS diagnostic_results AS SELECT a.* FROM assessment_attempts a JOIN diagnostic_tests d ON json_extract(a.data, '$.assessment_id')=d.id"),
    make("CREATE VIEW IF NOT EXISTS formative_assessments AS SELECT * FROM curriculum_assessments WHERE json_extract(data, '$.type')='formatif'"),
    make("CREATE VIEW IF NOT EXISTS summative_assessments AS SELECT * FROM curriculum_assessments WHERE json_extract(data, '$.type')='sumatif'"),
    make("CREATE VIEW IF NOT EXISTS remedials AS SELECT * FROM curriculum_assessments WHERE json_extract(data, '$.type')='remedial'"),
    make("CREATE VIEW IF NOT EXISTS journals AS SELECT * FROM learning_journal"),
    make('CREATE INDEX IF NOT EXISTS queue_status ON sync_queue(status,seq)'),
    make("UPDATE sync_queue SET status='WAITING', next_at=0 WHERE status='SYNCING'"),
];
const execute = statements => native.execute({statements});
const select = async (sql,...args) => (await native.query({sql,args})).rows;
const setting = (key,value) => make('INSERT OR REPLACE INTO settings (key,value) VALUES (?,?)',key,JSON.stringify(value));
const entry = (table,row) => make('INSERT OR REPLACE INTO ' + table + ' (id,data) VALUES (?,?)',String(row.id),JSON.stringify(row));
const deleteAll = table => make('DELETE FROM ' + table);

export async function initialize() {
    const [before] = await select("SELECT sql FROM sqlite_master WHERE type='table' AND name='sync_queue'");
    if (before && !before.sql.includes('noncognitive')) {
        const columns = 'seq,id,kind,payload,status,attempts,next_at,error,reconciled,created_at';
        await execute([make('ALTER TABLE sync_queue RENAME TO sync_queue_previous'),queueSchema,
            make('INSERT INTO sync_queue ('+columns+') SELECT '+columns+' FROM sync_queue_previous'),
            make('DROP TABLE sync_queue_previous')]);
    }
    await execute(schema);
}
export async function settings() {
    return Object.fromEntries((await select('SELECT key,value FROM settings')).map(row => [row.key,JSON.parse(row.value)]));
}
export function saveSettings(values) {
    return execute(Object.entries(values).map(([key,value])=>setting(key,value)));
}
export async function readTable(table) {
    if (!tables.includes(table)) throw new Error('Tabel tidak valid.');
    return (await select('SELECT data FROM ' + table + ' ORDER BY rowid')).map(row=>JSON.parse(row.data));
}
export function saveDiagnostic(assessment) {
    return execute([entry('imported_diagnostics',assessment)]);
}
export async function readQueue() {
    return (await select('SELECT * FROM sync_queue ORDER BY seq')).map(row=>({...row,payload:JSON.parse(row.payload)}));
}
export async function enqueue(kind,payload) {
    if (!kinds.includes(kind)) throw new Error('Aktivitas tidak valid.');
    const id = crypto.randomUUID();
    await execute([make("INSERT INTO sync_queue (id,kind,payload,status,created_at) VALUES (?,?,?,'PENDING',?)",
        id,kind,JSON.stringify(payload),Date.now())]);
    return id;
}
export function saveDraft(id, answers) {
    return execute([entry('assessment_drafts',{id,answers})]);
}

export async function finishDraft(assessment_id,answers,finished_at) {
    const id=crypto.randomUUID();
    await execute([
        make("INSERT INTO sync_queue (id,kind,payload,status,created_at) VALUES (?,'assessment',?,'PENDING',?)",
            id,JSON.stringify({assessment_id,answers,finished_at}),Date.now()),
        make('DELETE FROM assessment_drafts WHERE id=?',assessment_id),
    ]);
    return id;
}

export async function mark(row, status, nextAt=0, error=null, attempts=row.attempts) {
    await execute([make('UPDATE sync_queue SET status=?,next_at=?,error=?,attempts=? WHERE id=?',status,nextAt,error,attempts,row.id)]);
}
export async function retryFailed() {
    await execute([make("UPDATE sync_queue SET status='WAITING',next_at=0,error=NULL WHERE status='FAILED' OR status='WAITING'")]);
}
export async function storeSnapshot(snapshot, acceptedIds, date) {
    if (!snapshot || !tables.filter(t=>t !== 'notifications' && !curriculumTables.includes(t) && !localTables.includes(t)).every(t=>Array.isArray(snapshot[t]))) {
        throw new Error('Snapshot server tidak valid.');
    }
    const previous = await readTable('notifications');
    const known = new Map(previous.map(row=>[row.id,row]));
    const incoming = snapshot.teacher_messages.filter(row => row.sender_role !== 'student');
    const notices = incoming.filter(message=>!known.has(message.id)).map(message => ({
        id:message.id,title:message.title,created_at:message.created_at,read:false,
    }));
    if (Array.isArray(snapshot.curriculum_assessments)) {
        const current = new Set(snapshot.curriculum_assessments.map(row=>row.id));
        const accepted = new Set(acceptedIds);
        const retained = new Set((await readQueue()).filter(row=>row.kind==='assessment' && !row.reconciled && !accepted.has(row.id))
            .map(row=>row.payload.assessment_id));
        const archived = (await readTable('curriculum_assessments')).filter(row=>retained.has(row.id) && !current.has(row.id))
            .map(row=>({...row,archived_at:row.archived_at || date}));
        snapshot = {...snapshot,curriculum_assessments:[...snapshot.curriculum_assessments,...archived]};
    }
    const content = tables.filter(t=>t !== 'notifications' && !localTables.includes(t) && Array.isArray(snapshot[t])).flatMap(table => [
        deleteAll(table), ...snapshot[table].map(row=>entry(table,row)),
    ]);
    await execute([
        ...content, ...notices.map(row=>entry('notifications',row)),
        ...acceptedIds.map(id=>make("UPDATE sync_queue SET reconciled=1 WHERE id=? AND status='SUCCESS'",id)),
        setting('last_sync',date), setting('snapshot',true),
    ]);
    return notices.length;
}
export function acknowledge(row) {
    return execute([entry('notifications',{...row,read:true})]);
}

const prefix = (kind,kelas,num) => kind+'0000000-0000-4000-8000-'+String(kelas).padStart(10,'0')+String(num).padStart(2,'0');

export function builtIn(grade = 10) {
    const rows = lessons.filter(row=>row.kelas === Number(grade));
    const modules = [...new Set(rows.map(row=>row.semester))].map(semester=>({
        id:prefix('1',grade,semester),grade,semester,title:'Kelas '+grade+' · Semester '+semester,
    }));
    const materials = rows.map(row=>({
        id:prefix('2',grade,row.bab),module_id:prefix('1',grade,row.semester),chapter:row.bab,title:row.judul,
        objective:row.tujuan,body:row.ringkasan,summary:row.ringkasan,reflection_prompt:row.refleksi,source_page:row.halaman,
    }));
    const questions = rows.map(row=>({
        id:prefix('3',grade,row.bab),material_id:prefix('2',grade,row.bab),prompt:row.soal.pertanyaan,choices:row.soal.pilihan,
    }));
    return {modules,materials,questions};
}

export async function pairSettings(values, replayAccepted) {
    const statements = Object.entries(values).map(([key,value])=>setting(key,value));
    if (replayAccepted) statements.push(make("UPDATE sync_queue SET status='WAITING',reconciled=0,next_at=0 WHERE status='SUCCESS'"));
    await execute(statements);
}

export async function importLegacy(bundle) {
    const meta = await settings();
    if (!meta.student || bundle?.schema !== 'yasmu-akidah-v1' || !bundle.records || typeof bundle.records !== 'object') {
        throw new Error('Pasangkan akun murid sebelum mengimpor cadangan versi lama.');
    }
    const batch = [];
    for (const row of lessons.filter(row=>row.kelas === Number(meta.student.grade))) {
        const record = bundle.records[row.id];
        if (!record || typeof record !== 'object') continue;
        const material_id = prefix('2',row.kelas,row.bab);
        const events = [];
        if (record.done === true) events.push(['progress',{material_id,percent:100}]);
        if (typeof record.note === 'string' && record.note.trim()) events.push(['reflection',{material_id,body:record.note.trim().slice(0,5000)}]);
        if (Number.isInteger(record.answer) && record.answer >= 0 && record.answer < row.soal.pilihan.length) {
            events.push(['answer',{question_id:prefix('3',row.kelas,row.bab),choice:record.answer}]);
        }
        for (const [kind,payload] of events) {
            const input = new TextEncoder().encode(JSON.stringify([meta.school,meta.student.id,kind,payload]));
            const digest = [...new Uint8Array(await crypto.subtle.digest('SHA-256',input))]
                .map(byte=>byte.toString(16).padStart(2,'0')).join('');
            const id = digest.slice(0,8)+'-'+digest.slice(8,12)+'-4'+digest.slice(13,16)+'-8'+digest.slice(17,20)+'-'+digest.slice(20,32);
            batch.push(make("INSERT OR IGNORE INTO sync_queue (id,kind,payload,status,created_at) VALUES (?,?,?,'PENDING',?)",
                id,kind,JSON.stringify(payload),Date.now()));
        }
    }
    if (!batch.length) throw new Error('Cadangan lama tidak memuat aktivitas untuk kelas akun ini.');
    await execute(batch);
}

export async function backup() {
    const meta = await settings();
    const data = Object.fromEntries(await Promise.all(tables.map(async t=>[t,await readTable(t)])));
    return {
        format:'akidah-sqlite-v1', created_at:new Date().toISOString(), generation:meta.generation || null,
        school:meta.school || null, student:meta.student || null, snapshot:!!meta.snapshot,
        activation_proof:meta.activation_proof || null, transfer_only:!!meta.transfer_only,
        tables:data, queue:await readQueue(),
    };
}
export async function restore(bundle) {
    if (bundle?.format !== 'akidah-sqlite-v1' || !bundle.student?.id || !bundle.school || !Array.isArray(bundle.queue)
        || !tables.every(t=>((curriculumTables.includes(t) || localTables.includes(t)) && bundle.tables?.[t]===undefined)
            || (Array.isArray(bundle.tables?.[t]) && bundle.tables[t].every(row=>row && ['string','number'].includes(typeof row.id))))) {
        throw new Error('Cadangan SQLite tidak valid.');
    }
    const uuid = /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;
    if (!uuid.test(bundle.school) || !Number.isSafeInteger(Number(bundle.student.id))
        || !bundle.queue.every(row=>row && uuid.test(row.id) && kinds.includes(row.kind) && statuses.includes(row.status)
            && Number.isSafeInteger(row.created_at) && row.created_at >= 0 && row.created_at < 9e15
            && row.payload && typeof row.payload === 'object' && !Array.isArray(row.payload))) {
        throw new Error('Identitas atau antrian dalam cadangan tidak valid.');
    }
    const meta = await settings();
    if (meta.student && (String(meta.student.id) !== String(bundle.student.id) || meta.school !== bundle.school)) {
        throw new Error('Cadangan milik siswa atau server yang berbeda.');
    }
    const localQueue = await readQueue();
    const saved = new Map(bundle.queue.map(row=>[row.id,row]));
    for (const row of localQueue) saved.set(row.id,row);
    const rows = [...saved.values()].sort((a,b)=>a.created_at-b.created_at);
    // Preserve the current snapshot when restoring over a device with newer server data.
    const content = meta.snapshot
        ? localTables.flatMap(table=>(bundle.tables[table] || []).map(row=>make('INSERT OR IGNORE INTO '+table+' (id,data) VALUES (?,?)',String(row.id),JSON.stringify(row))))
        : tables.flatMap(table=>[deleteAll(table),...(bundle.tables[table] || []).map(row=>entry(table,row))]);
    await execute([
        ...content, deleteAll('sync_queue'),
        ...rows.map(row=>make(`INSERT INTO sync_queue
            (id,kind,payload,status,attempts,next_at,error,reconciled,created_at)
            VALUES (?,?,?,?,?,?,?,?,?)`,row.id,row.kind,JSON.stringify(row.payload),
            row.status === 'SYNCING' ? 'WAITING' : row.status,Number(row.attempts) || 0,0,
            typeof row.error === 'string' ? row.error : null,
            meta.snapshot && !localQueue.some(local=>local.id === row.id) ? 0 : row.reconciled ? 1 : 0,row.created_at)),
        setting('school',bundle.school),setting('student',meta.student || bundle.student),
        setting('transfer_only',meta.student ? !!meta.transfer_only : bundle.transfer_only === true),
        setting('activation_proof',meta.activation_proof || (/^[a-f0-9]{64}$/.test(bundle.activation_proof) ? bundle.activation_proof : null)),
        setting('generation',meta.generation || bundle.generation || null),
        setting('snapshot',!!(meta.snapshot || bundle.snapshot)),
    ]);
}
