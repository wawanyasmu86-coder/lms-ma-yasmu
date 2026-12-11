import { test } from 'node:test';
import assert from 'node:assert/strict';
import { currentMastery, score, validAnswer } from '../frontend/src/assessment.js';
import { importRows, questionRows, resultRows } from '../frontend/guru/imports.js';

const criterion={mode:'percent',minimum:75,excellent:90};
const def={
    objectives:[{id:'tp',code:'1.1',name:'TP uji',criterion,indicators:[{id:'i',description:'Menjelaskan'}]}],
    questions:[
        {id:'a',type:'multiple',objective_id:'tp',indicator_id:'i',key:0,weight:2,options:['a','b']},
        {id:'b',type:'boolean',objective_id:'tp',key:false,weight:1},
        {id:'c',type:'short',objective_id:'tp',key:['Akidah Islam'],weight:2},
        {id:'d',type:'match',objective_id:'tp',key:[0,1],left:['a','b'],right:['A','B'],weight:2},
        {id:'e',type:'essay',objective_id:'tp',weight:3},
    ],
};
test('grades five types, partial matching, and defers mastery until essay is marked',()=>{
    const answers={a:0,b:false,c:' AKIDAH  ISLAM ',d:[0,0],e:'Uraian'};
    assert.ok(def.questions.every(q=>validAnswer(q,answers[q.id])));
    assert.equal(validAnswer(def.questions[3],[0,null]),false);
    const pending=score(def,answers);
    assert.equal(pending.percent,60);
    assert.equal(pending.status,'belum_dinilai');
    assert.equal(pending.indicators[0].status,'tuntas');
    const marked=score(def,answers,{e:3});
    assert.equal(marked.percent,90);
    assert.equal(marked.predicate,'Sangat Baik');
    assert.equal(currentMastery([
        {id:'a',type:'sumatif',finished_at:'2026-02-02',result:pending},
        {id:'b',type:'sumatif',finished_at:'2026-02-01',result:marked},
    ])[0].status,'tuntas');
});
test('reads JSON/CSV and preserves NIS zeros',async()=>{
    const file=new File(['type,tp,prompt,weight,key\nboolean,1.1,Contoh,1,false'], 'soal.csv');
    assert.equal(questionRows(await importRows(file,'questions'),def.objectives)[0].key,false);
    const result=new File([JSON.stringify({rows:[{nis:'001',answers:{a:0},objective_codes:['1.1']}]})],'hasil.json');
    assert.equal(resultRows(await importRows(result,'rows'))[0].nis,'001');
});
