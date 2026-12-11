export const types = {
    multiple:'Pilihan Ganda', boolean:'Benar Salah', short:'Isian Singkat', match:'Menjodohkan', essay:'Uraian',
};
export const statusLabels = {belum_dinilai:'Belum Dinilai',belum_tuntas:'Belum Tuntas',tuntas:'Tuntas'};
export const defaultCriterion = () => ({mode:'percent',minimum:75,excellent:90,labels:{
    below:'Belum Tuntas',pass:'Tuntas',excellent:'Sangat Baik',
}});
const normalize = value => value.trim().replace(/\s+/gu,' ').toLowerCase();
const round = (value, digits) => Math.round((value + Number.EPSILON)*10**digits)/10**digits;
function predicate(status, percent, criterion) {
    if (status === 'belum_dinilai') return statusLabels[status];
    if (status === 'belum_tuntas') return criterion.labels?.below || statusLabels[status];
    return percent >= criterion.excellent ? criterion.labels?.excellent || 'Sangat Baik' : criterion.labels?.pass || statusLabels[status];
}
export function score(definition, answers, manual = {}) {
    const questions = {};
    const rows = definition.questions.map(q=>{
        const answer = answers[q.id];
        let earned = 0;
        if (q.type === 'essay') earned = manual[q.id] ?? null;
        else if (q.type === 'short') earned = typeof answer === 'string' && q.key.map(normalize).includes(normalize(answer)) ? q.weight : 0;
        else if (q.type === 'match') earned = Array.isArray(answer) ? round(q.weight * q.key.filter((x,i)=>answer[i] === x).length / q.key.length,4) : 0;
        else if (q.key === answer) earned = q.weight;
        questions[q.id] = earned;
        return {objective_id:q.objective_id,indicator_id:q.indicator_id,earned,max:Number(q.weight)};
    });
    function summary(items, criterion) {
        const earned = round(items.reduce((s,row)=>s+(row.earned ?? 0),0),4);
        const maximum = items.reduce((s,row)=>s+row.max,0);
        const percent = maximum ? round(earned/maximum*100,2) : null;
        const pending = !maximum || items.some(row=>row.earned === null);
        const measure = criterion.mode === 'score' ? earned : percent;
        const status = pending ? 'belum_dinilai' : (measure >= criterion.minimum ? 'tuntas' : 'belum_tuntas');
        return {earned,maximum,percent,status,predicate:predicate(status,percent,criterion)};
    }
    const indicators = [];
    const objectives = definition.objectives.map(tp=>{
        const items = rows.filter(q=>q.objective_id===tp.id);
        const criterion = definition.criterion ?? tp.criterion;
        const total = items.reduce((sum,row)=>sum+row.max,0);
        const indicatorCriterion = criterion.mode==='score' && total
            ? {...criterion,mode:'percent',minimum:100*criterion.minimum/total} : criterion;
        for (const i of tp.indicators) indicators.push({id:i.id,objective_id:tp.id,description:i.description,
            ...summary(items.filter(q=>q.indicator_id===i.id),indicatorCriterion)});
        return {id:tp.id,code:tp.code,name:tp.name,...summary(items,criterion)};
    });
    const overall = definition.criterion ?? {...defaultCriterion(),minimum:0};
    const result = summary(rows,overall);
    result.status = objectives.some(tp=>tp.status==='belum_dinilai') ? 'belum_dinilai'
        : objectives.some(tp=>tp.status==='belum_tuntas') ? 'belum_tuntas' : 'tuntas';
    result.predicate = predicate(result.status,result.percent,overall);
    return {...result,questions,objectives,indicators};
}
export function validAnswer(question, answer) {
    switch (question.type) {
        case 'multiple': return Number.isInteger(answer) && question.options[answer] !== undefined;
        case 'boolean': return typeof answer === 'boolean';
        case 'short':
        case 'essay': return typeof answer === 'string' && answer.trim().length > 0 && answer.length <= 5000;
        case 'match': return Array.isArray(answer) && answer.length === question.left.length
            && question.left.every((_,i)=>Number.isInteger(answer[i]) && question.right[answer[i]] !== undefined);
        default: return false;
    }
}

export function currentMastery(rows) {
    const latest = new Map();
    const ordered = [...rows].sort((a,b)=>Date.parse(b.finished_at)-Date.parse(a.finished_at)
        || String(b.id).localeCompare(String(a.id)));
    for (const attempt of ordered.filter(r=>r.type==='sumatif')) {
        for (const tp of attempt.result.objectives) {
            const key = (attempt.student_id ?? '') + '/' + tp.id;
            if (!latest.has(key) || (latest.get(key).status === 'belum_dinilai' && tp.status !== 'belum_dinilai')) {
                latest.set(key,{...tp,student_id:attempt.student_id,finished_at:attempt.finished_at,attempt_id:attempt.id,
                    indicators:attempt.result.indicators.filter(i=>i.objective_id===tp.id)});
            }
        }
    }
    for (const attempt of ordered.filter(r=>r.type==='remedial')) {
        for (const tp of attempt.result.objectives) {
            const key = (attempt.student_id ?? '') + '/' + tp.id;
            const previous = latest.get(key);
            const source = attempt.remediates_attempt_id ?? attempt.assessment?.definition?.remediates_attempt_id;
            const follows = source ? source === previous?.attempt_id
                : Date.parse(attempt.finished_at) >= Date.parse(previous?.finished_at);
            if (previous?.status === 'belum_tuntas' && tp.status === 'tuntas' && follows) {
                const indicators = new Map(previous.indicators.map(i=>[i.id,i]));
                for (const i of attempt.result.indicators.filter(i=>i.objective_id===tp.id && i.status!=='belum_dinilai')) indicators.set(i.id,i);
                latest.set(key,{...previous,...tp,indicators:[...indicators.values()],remedial:true});
            }
        }
    }
    return [...latest.values()];
}
export function indicatorStates(rows, notes) {
    const latest = new Map();
    for (const row of [...rows].filter(row=>row.type!=='diagnostik').sort((a,b)=>Date.parse(a.finished_at)-Date.parse(b.finished_at))) {
        for (const indicator of row.result.indicators) if (indicator.status !== 'belum_dinilai') latest.set(indicator.id,indicator.status);
    }
    for (const note of [...notes].sort((a,b)=>String(a.created_at).localeCompare(String(b.created_at)))) {
        if (note.kind==='iktp') latest.set(note.indicator_id,note.status);
    }
    return latest;
}
