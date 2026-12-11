import { test } from 'node:test';
import assert from 'node:assert/strict';
import { classifyFailure, normalizeOrigin, project, tables } from '../frontend/murid/protocol.js';

test('validasi server menerima IPv4 lokal dan menolak jaringan publik',()=>{
    assert.equal(normalizeOrigin('192.168.137.1:8001'),'http://192.168.137.1:8001');
    assert.equal(normalizeOrigin('https://10.2.1.1/'),'https://10.2.1.1');
    for (const input of ['127.0.0.1:8001','http://8.8.8.8','http://user@10.0.0.1','10.0.0.1/api','ftp://10.0.0.1']) {
        assert.throws(()=>normalizeOrigin(input));
    }
});

test('retry membedakan data invalid, otorisasi dan kegagalan jaringan',()=>{
    assert.deepEqual(classifyFailure({status:422},1,0),{status:'FAILED',next_at:0,stop:false,reconnect:false});
    assert.equal(classifyFailure({status:401},1,0).reconnect,true);
    assert.equal(classifyFailure({status:429},1,0).next_at,4000);
    assert.equal(classifyFailure({status:503},20,0).next_at,300000);
    assert.equal(classifyFailure(new Error('offline'),2,0).status,'WAITING');
});

test('aktivitas lokal terlihat sebelum server menerima dan direkonsiliasi sekali',()=>{
    const source = Object.fromEntries(tables.map(table=>[table,[]]));
    source.learning_progress.push({material_id:'m',percent:30});
    source.answers.push({id:'a',question_id:'q',correct:true});
    const event = (id,kind,payload,extra={})=>({id,kind,payload,created_at:100,status:'PENDING',...extra});
    const result = project(source,[
        event('p','progress',{material_id:'m',percent:100}),
        event('r','reflection',{material_id:'m',body:'Tulisan lokal'},{status:'WAITING'}),
        event('a','answer',{question_id:'q',choice:0},{status:'SUCCESS',reconciled:1}),
        event('m','message',{title:'Pertanyaan',body:'Teks'}),
        event('s','submission',{assignment_id:'x',body:'Jawaban'},{status:'SUCCESS',reconciled:0}),
    ],{name:'Murid'});
    assert.equal(result.learning_progress[0].percent,100);
    assert.equal(source.learning_progress[0].percent,30);
    assert.equal(result.reflections[0].body,'Tulisan lokal');
    assert.equal(result.answers.length,1);
    assert.equal(result.answers[0].correct,true);
    assert.equal(result.teacher_messages[0].sender_name,'Murid');
    assert.equal(result.submissions[0].local,true);
});
