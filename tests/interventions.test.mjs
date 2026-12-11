import { test } from 'node:test';
import assert from 'node:assert/strict';
import { currentMastery, indicatorStates } from '../frontend/src/assessment.js';
import { diagnosis, latestDiagnostics } from '../frontend/src/interventions.js';

test('diagnostic readiness uses exact thresholds and waits for manual scoring', () => {
    const group = percent => diagnosis({percent,status:'tuntas'})?.category;
    assert.deepEqual([0,59.99,60,74.99,75,89.99,90,100].map(group),['D','D','C','C','B','B','A','A']);
    assert.equal(diagnosis({percent:94,status:'belum_dinilai'}),null);
    const previous = {id:'1',type:'diagnostik',student_id:1,finished_at:'2026-11-10T10:00:00Z',result:{percent:80,status:'tuntas'}};
    const next = {...previous,id:'2',finished_at:'2026-11-11T10:00:00Z',result:{percent:50,status:'tuntas'}};
    assert.equal(latestDiagnostics([next,previous]).get(1).profile.category,'D');
});

test('a passing targeted remedial updates only its own sumatif and leaves diagnostic evidence separate', () => {
    const attempt = (id,type,date,status,source) => ({
        id,type,student_id:2,finished_at:date,remediates_attempt_id:source,
        result:{objectives:[{id:'tp',status}],indicators:[{id:'i',objective_id:'tp',status}]},
    });
    const failing = attempt('a','sumatif','2026-11-10T10:00:00Z','belum_tuntas');
    const remedial = attempt('b','remedial','2026-11-11T10:00:00Z','tuntas','a');
    const newer = attempt('c','sumatif','2026-11-12T10:00:00Z','belum_tuntas');
    const diagnostic = attempt('d','diagnostik','2026-11-12T10:00:00Z','tuntas');
    assert.equal(currentMastery([failing,remedial])[0].status,'tuntas');
    assert.equal(failing.result.objectives[0].status,'belum_tuntas');
    assert.equal(currentMastery([failing,remedial,newer])[0].status,'belum_tuntas');
    assert.equal(indicatorStates([failing,diagnostic],[]).get('i'),'belum_tuntas');
});

test('file-mode exposes imported TP only for a package matching the student', async () => {
    const { project } = await import('../frontend/murid/protocol.js');
    const snapshot = {
        curriculum_assessments:[],learning_objectives:[],objective_indicators:[],
        imported_diagnostics:[
            {id:'formative',material_id:'book',classroom_id:7,definition:{grade:11,objectives:[{id:'tp',indicators:[{id:'i'}]}]}},
            {id:'private',target_student_id:99,classroom_id:7,definition:{grade:11,objectives:[]}},
        ],
    };
    const view = project(snapshot,[],{id:2,grade:11,classroom_id:7});
    assert.deepEqual(view.curriculum_assessments.map(row=>row.id),['formative']);
    assert.equal(view.learning_objectives[0].material_id,'book');
    assert.equal(view.objective_indicators[0].objective_id,'tp');
    assert.equal(snapshot.learning_objectives.length,0);
});
