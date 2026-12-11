import { score } from '../src/assessment.js';

export const kinds = ['answer','submission','reflection','progress','message','objective_complete','assessment','noncognitive'];
export const statuses = ['PENDING','WAITING','SYNCING','SUCCESS','FAILED'];
export const curriculumTables = ['learning_objectives','objective_indicators','objective_completions','curriculum_assessments',
    'assessment_attempts','learning_journal','noncognitive_profiles','classes'];
export const localTables = ['assessment_drafts','imported_diagnostics'];
export const tables = ['students','modules','materials','media','assignments','questions','answers','submissions',
    'scores','reflections','reflection_entries','practice_attempts','learning_progress','teacher_messages','notifications',...curriculumTables,...localTables];

export function normalizeOrigin(value) {
    const text = value.trim();
    const url = new URL(/^https?:\/\//i.test(text) ? text : 'http://' + text);
    const parts = url.hostname.split('.').map(Number);
    const [a,b] = parts;
    const privateIp = parts.length === 4 && (a === 10 || (a === 172 && b >= 16 && b <= 31) || (a === 192 && b === 168));
    if (!privateIp || url.username || url.password || url.pathname !== '/' || url.search || url.hash) {
        throw new Error('Gunakan alamat IPv4 lokal, misalnya 192.168.137.1:8001.');
    }
    return url.origin;
}

export function classifyFailure(error, attempts, now = Date.now()) {
    if (error.status === 401 || error.status === 403) return {status:'WAITING',next_at:0,stop:true,reconnect:true};
    const retryable = !error.status || error.status === 408 || error.status === 429 || error.status >= 500;
    if (!retryable) return {status:'FAILED',next_at:0,stop:false,reconnect:false};
    return {status:'WAITING',next_at:now + Math.min(300000,2000 * (2 ** Math.min(attempts,8))),stop:true,reconnect:false};
}

export function project(snapshot, queue, student) {
    const view = Object.fromEntries(Object.entries(snapshot).map(([key, rows]) => [key,[...rows]]));
    const existing = new Set(view.curriculum_assessments?.map(row=>row.id) || []);
    if (view.imported_diagnostics?.length) view.curriculum_assessments.push(...view.imported_diagnostics.filter(row=>!existing.has(row.id)
        && Number(row.definition.grade)===Number(student?.grade)
        && (row.classroom_id==null || Number(row.classroom_id)===Number(student?.classroom_id))
        && (row.target_student_id==null || Number(row.target_student_id)===Number(student?.id))));
    if (view.learning_objectives && view.curriculum_assessments) {
        const known = new Set(view.learning_objectives.map(tp=>tp.id));
        for (const assessment of view.curriculum_assessments.filter(a=>!a.archived_at && !existing.has(a.id))) {
            for (const tp of assessment.definition.objectives) {
                if (known.has(tp.id)) continue;
                known.add(tp.id);
                view.learning_objectives.push({...tp,material_id:assessment.material_id,description:assessment.definition.material_title});
                view.objective_indicators?.push(...tp.indicators.map(i=>({...i,objective_id:tp.id})));
            }
        }
    }
    function upsert(table, key, value, patch) {
        const index = view[table].findIndex(row => String(row[key]) === String(value));
        if (index < 0) view[table].unshift(patch);
        else view[table][index] = {...view[table][index], ...patch};
    }
    for (const event of queue.filter(row => !row.reconciled)) {
        const data = event.payload;
        const local = {id:event.id,created_at:new Date(event.created_at).toISOString(),local:true,sync_status:event.status};
        switch (event.kind) {
            case 'answer':
                upsert('answers','id',event.id,{...data,...local});
                break;
            case 'submission':
                upsert('submissions','id',event.id,{...data,...local});
                break;
            case 'progress': {
                const before = view.learning_progress.find(row => row.material_id === data.material_id)?.percent || 0;
                upsert('learning_progress','material_id',data.material_id,{...data,...local,percent:Math.max(before,data.percent)});
                break;
            }
            case 'noncognitive':
                upsert('noncognitive_profiles','id',event.id,{id:event.id,student_id:student.id,responses:data,
                    created_at:new Date(event.created_at).toISOString(),...local});
                break;
            case 'reflection':
                upsert('reflections','material_id',data.material_id,{...data,...local});
                upsert('reflection_entries','id',event.id,{id:event.id,student_id:student?.id,
                    material_id:data.material_id,responses:data.responses || {important:data.body || ''},...local});
                break;
            case 'objective_complete':
                upsert('objective_completions','objective_id',data.objective_id,{...data,...local});
                break;
            case 'assessment': {
                if (view.assessment_attempts.some(row=>row.id===event.id)) break;
                const assessment = view.curriculum_assessments.find(row=>row.id===data.assessment_id);
                if (assessment) upsert('assessment_attempts','id',event.id,{...data,...local,
                    student_id:student?.id,finished_at:data.finished_at || local.created_at,
                    result:score(assessment.definition,data.answers)});
                break;
            }
            case 'message':
                upsert('teacher_messages','id',event.id,{...data,...local,sender_role:'student',sender_name:student?.name || 'Saya'});
                break;
        }
    }
    return view;
}
