import { test } from 'node:test';
import assert from 'node:assert/strict';
import { DatabaseSync } from 'node:sqlite';
import { readFileSync } from 'node:fs';
import { registerPlugin } from '@capacitor/core';
import { tables } from '../frontend/murid/protocol.js';

const sql = new DatabaseSync(':memory:');
registerPlugin('LocalSchool',{
    web:{
        async execute({statements}) {
            sql.exec('BEGIN');
            try {
                for (const item of statements) sql.prepare(item.sql).run(...item.args);
                sql.exec('COMMIT');
            } catch (error) {
                sql.exec('ROLLBACK');
                throw error;
            }
        },
        async query({sql:statement,args}) {
            return {rows:sql.prepare(statement).all(...args)};
        },
    },
});
globalThis.__PREVIEW__ = JSON.parse(readFileSync(new URL('../database/data/materi.json',import.meta.url),'utf8'));
const db = await import('../frontend/murid/database.js');

test('SQLite retains queued work on restart, commits snapshot and restores data',async()=>{
    await db.initialize();
    const school = 'e5f8785c-64f9-4779-8a19-434e6e82d05c';
    const student = {id:42,grade:10,name:'Siswa'};
    await db.saveSettings({school,student,token:'token-uji',generation:'one'});
    const starter = db.builtIn(10);
    assert.equal(starter.materials.length,8);
    const material_id = starter.materials[0].id;
    const id = await db.enqueue('progress',{material_id,percent:100});
    let [row] = await db.readQueue();
    assert.equal(row.status,'PENDING');
    await db.mark(row,'SYNCING',0,null,1);
    await db.initialize();
    [row] = await db.readQueue();
    assert.equal(row.id,id);
    assert.equal(row.status,'WAITING');
    await db.mark(row,'SUCCESS');
    const data = Object.fromEntries(tables.filter(t=>t!=='notifications').map(t=>[t,[]]));
    const messageId = '1';
    Object.assign(data,starter,{students:[student],learning_progress:[{id:'1',material_id,percent:100}],
        teacher_messages:[{id:messageId,title:'Bimbingan',sender_role:'teacher'}]});
    assert.equal(await db.storeSnapshot(data,[id],'2026-11-12T10:00:00Z'),1);
    assert.equal(await db.storeSnapshot(data,[id],'2026-11-12T10:01:00Z'),0);
    assert.equal((await db.readQueue())[0].reconciled,1);
    const bundle = await db.backup();
    assert.equal(JSON.stringify(bundle).includes('token-uji'),false);
    assert.equal(bundle.tables.notifications[0].read,false);
    await db.acknowledge(bundle.tables.notifications[0]);
    await db.restore(bundle);
    assert.equal((await db.readTable('notifications'))[0].read,true);
    await assert.rejects(db.restore({...bundle,student:{...student,id:81}}));
    await db.pairSettings({generation:'two'},true);
    assert.equal((await db.readQueue())[0].status,'WAITING');
    assert.equal((await db.readQueue())[0].reconciled,0);
    const legacy = {schema:'yasmu-akidah-v1',records:{'10-1':{done:true,note:'Data versi lama',answer:1}}};
    await db.importLegacy(legacy);
    await db.importLegacy(legacy);
    assert.equal((await db.readQueue()).length,4);
});

test('migrates legacy queue, retains old entries, and commits assessment drafts atomically',async()=>{
    sql.exec('DROP INDEX IF EXISTS queue_status; DROP TABLE sync_queue');
    sql.exec(`CREATE TABLE sync_queue (
        seq INTEGER PRIMARY KEY AUTOINCREMENT,id TEXT NOT NULL UNIQUE,
        kind TEXT NOT NULL CHECK(kind IN ('answer','submission','reflection','progress','message')),
        payload TEXT NOT NULL,status TEXT NOT NULL,attempts INTEGER NOT NULL DEFAULT 0,
        next_at INTEGER NOT NULL DEFAULT 0,error TEXT,reconciled INTEGER NOT NULL DEFAULT 0,created_at INTEGER NOT NULL
    )`);
    const legacyId=await db.enqueue('progress',{material_id:'old',percent:25});
    await db.initialize();
    assert.equal((await db.readQueue())[0].id,legacyId);
    await db.saveDraft('assessment',{one:false,two:[0,1]});
    assert.deepEqual((await db.readTable('assessment_drafts'))[0].answers,{one:false,two:[0,1]});
    const id=await db.finishDraft('assessment',{one:false,two:[0,1]},'2026-11-12T10:00:00Z');
    const queue=await db.readQueue();
    assert.equal(queue[1].id,id);
    assert.equal(queue[1].kind,'assessment');
    assert.deepEqual(queue[1].payload.answers,{one:false,two:[0,1]});
    assert.deepEqual(await db.readTable('assessment_drafts'),[]);
});
