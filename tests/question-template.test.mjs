import test from 'node:test';
import assert from 'node:assert/strict';
import Papa from 'papaparse';
import {questionTemplateRows} from '../frontend/guru/question-template.js';
import {questionRows} from '../frontend/guru/imports.js';

test('each assessment template round-trips through the question importer',()=>{
    const objective={id:'tp-id',code:'01.1'};
    const labels=new Set();
    for (const type of ['diagnostik','formatif','sumatif','remedial']) {
        const csv=Papa.unparse(questionTemplateRows(type,objective,'iktp-id'));
        const rows=questionRows(Papa.parse(csv,{header:true}).data,[objective]);
        assert.equal(rows.length,5);
        assert.ok(rows.every(row=>row.objective_id==='tp-id' && row.indicator_id==='iktp-id'));
        assert.deepEqual(rows.map(row=>row.key),[0,true,['Jawaban yang diterima'],[0,1],undefined]);
        labels.add(rows[0].prompt);
    }
    assert.equal(labels.size,4);
    assert.throws(()=>questionTemplateRows('diagnostik',objective),/IKTP/);
    assert.equal(questionTemplateRows('formatif',objective).length,5);
});
