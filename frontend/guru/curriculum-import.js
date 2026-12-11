export const curriculumHeaders = [
    'curriculum_code','curriculum_name','curriculum_version','curriculum_source_reference',
    'phase_code','phase_name','phase_grade_from','phase_grade_to',
    'subject_code','subject_name','element_code','element_name','element_verification_status',
    'outcome_code','outcome_statement','outcome_source_note','outcome_verification_status',
    'unit_code','unit_grade','unit_semester','unit_chapter','unit_title','unit_sequence','unit_allocation_minutes',
    'unit_material_chapters','unit_material_mappings','unit_mapping_status','unit_mapping_note','unit_verification_status',
    'objective_code','objective_name','objective_description','objective_kko','objective_topic','objective_criterion',
    'objective_sequence','objective_allocation_minutes','objective_verification_status',
    'iktp_code','iktp_dimension','iktp_description','iktp_verification_status',
];

export function flattenPilotCurriculum(data) {
    const rows=[];
    for (const phase of data.phases || []) {
        const subject=phase.subject, element=subject.element, outcome=element.outcome;
        for (const unit of element.units || []) {
            const objective=unit.objective;
            const perDimension={};
            const indicators=objective.indicators?.length ? objective.indicators : [{dimension:'',description:''}];
            for (const indicator of indicators) {
                perDimension[indicator.dimension]=(perDimension[indicator.dimension] || 0)+1;
                const prefix={kognitif:'K',afektif_reflektif:'A',perilaku_praktis:'P'}[indicator.dimension] || 'I';
                rows.push({
                    curriculum_code:data.curriculum.code,curriculum_name:data.curriculum.name,
                    curriculum_version:data.curriculum.version,curriculum_source_reference:data.curriculum.source_reference || '',
                    phase_code:phase.code,phase_name:phase.name,phase_grade_from:Math.min(...(phase.grades || [unit.grade])),
                    phase_grade_to:Math.max(...(phase.grades || [unit.grade])),subject_code:subject.code,subject_name:subject.name,
                    element_code:element.code,element_name:element.name,element_verification_status:element.verification_status || 'needs_review',
                    outcome_code:outcome.code,outcome_statement:outcome.statement || '',outcome_source_note:outcome.source_note || '',
                    outcome_verification_status:outcome.verification_status || 'needs_review',
                    unit_code:unit.code,unit_grade:unit.grade,unit_semester:unit.semester ?? '',unit_chapter:unit.source_chapter ?? '',
                    unit_title:unit.title,unit_sequence:unit.sequence,unit_allocation_minutes:unit.allocation_minutes ?? '',
                    unit_material_chapters:(unit.material_chapters || []).join('|'),
                    unit_material_mappings:JSON.stringify((unit.material_chapters || []).map(chapter=>({
                        chapter,mapping_status:unit.mapping_status || 'proposed',mapping_note:unit.mapping_note || '',
                    }))),
                    unit_mapping_status:unit.mapping_status || 'proposed',
                    unit_mapping_note:unit.mapping_note || '',unit_verification_status:unit.verification_status || 'needs_review',
                    objective_code:objective.code,objective_name:objective.name,objective_description:objective.description,
                    objective_kko:objective.kko,objective_topic:objective.topic,
                    objective_criterion:JSON.stringify(objective.criterion || data.criterion),objective_sequence:objective.sequence || unit.sequence,
                    objective_allocation_minutes:objective.allocation_minutes ?? unit.allocation_minutes ?? '',
                    objective_verification_status:objective.verification_status || 'needs_review',
                    iktp_code:indicator.dimension ? prefix+String(perDimension[indicator.dimension]).padStart(2,'0') : '',
                    iktp_dimension:indicator.dimension || '',iktp_description:indicator.description || '',
                    iktp_verification_status:indicator.verification_status || 'needs_review',
                });
            }
        }
    }
    return rows;
}

function blank(value) { return value == null || String(value).trim()==='' ? null : value; }
function numberOrNull(value) { const result=blank(value); return result==null ? null : Number(result); }

function objectOrJson(value, column='objective_criterion') {
    if (typeof value==='object' && value!==null) return value;
    try { return JSON.parse(String(value)); }
    catch { throw new Error(`Kolom ${column} harus berupa JSON yang valid.`); }
}

export function normalizeCurriculumRows(rows) {
    if (!Array.isArray(rows)) throw new Error('Daftar baris kurikulum tidak valid.');
    return rows.filter(row=>Object.values(row).some(value=>value!=null && String(value).trim()!=='' ))
        .map(row=>({
            ...row,
            phase_grade_from:Number(row.phase_grade_from),phase_grade_to:Number(row.phase_grade_to),
            unit_grade:Number(row.unit_grade),unit_semester:numberOrNull(row.unit_semester),unit_chapter:numberOrNull(row.unit_chapter),
            unit_sequence:Number(row.unit_sequence),unit_allocation_minutes:numberOrNull(row.unit_allocation_minutes),
            unit_material_chapters:Array.isArray(row.unit_material_chapters)?row.unit_material_chapters.join('|'):String(row.unit_material_chapters || ''),
            unit_material_mappings:objectOrJson(row.unit_material_mappings || '[]','unit_material_mappings'),
            objective_criterion:objectOrJson(row.objective_criterion),objective_sequence:Number(row.objective_sequence || row.unit_sequence),
            objective_allocation_minutes:numberOrNull(row.objective_allocation_minutes),
        }));
}
