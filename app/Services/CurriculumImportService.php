<?php

namespace App\Services;

use App\Models\{Curriculum, CurriculumElement, CurriculumIndicator, CurriculumObjective, CurriculumOutcome,
    CurriculumPhase, CurriculumSubject, CurriculumUnit, Material};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class CurriculumImportService
{
    public static function flatten(array $data): array
    {
        $rows = [];
        foreach ($data['phases'] ?? [] as $phase) {
            $subject = $phase['subject'];
            $element = $subject['element'];
            $outcome = $element['outcome'];
            foreach ($element['units'] ?? [] as $unit) {
                $objective = $unit['objective'];
                $counts = [];
                foreach ($objective['indicators'] ?? [] as $indicator) {
                    $dimension = $indicator['dimension'];
                    $number = ($counts[$dimension] ?? 0) + 1;
                    $counts[$dimension] = $number;
                    $indicatorCode = match ($dimension) {
                        'kognitif' => 'K',
                        'afektif_reflektif' => 'A',
                        'perilaku_praktis' => 'P',
                        default => 'I',
                    } . str_pad((string) $number, 2, '0', STR_PAD_LEFT);
                    $rows[] = self::row($data, $phase, $subject, $element, $outcome, $unit, $objective, $indicator, $indicatorCode);
                }
                if (empty($objective['indicators'])) {
                    $rows[] = self::row($data, $phase, $subject, $element, $outcome, $unit, $objective, [], '');
                }
            }
        }

        return $rows;
    }

    private static function row(array $data, array $phase, array $subject, array $element, array $outcome,
        array $unit, array $objective, array $indicator, string $indicatorCode): array
    {
        return [
            'curriculum_code' => $data['curriculum']['code'],
            'curriculum_name' => $data['curriculum']['name'],
            'curriculum_version' => $data['curriculum']['version'],
            'curriculum_source_reference' => $data['curriculum']['source_reference'] ?? '',
            'phase_code' => $phase['code'],
            'phase_name' => $phase['name'],
            'phase_grade_from' => min($phase['grades'] ?? [$unit['grade']]),
            'phase_grade_to' => max($phase['grades'] ?? [$unit['grade']]),
            'subject_code' => $subject['code'],
            'subject_name' => $subject['name'],
            'element_code' => $element['code'],
            'element_name' => $element['name'],
            'element_verification_status' => $element['verification_status'] ?? 'needs_review',
            'outcome_code' => $outcome['code'],
            'outcome_statement' => $outcome['statement'] ?? '',
            'outcome_source_note' => $outcome['source_note'] ?? '',
            'outcome_verification_status' => $outcome['verification_status'] ?? 'needs_review',
            'unit_code' => $unit['code'],
            'unit_grade' => $unit['grade'],
            'unit_semester' => $unit['semester'] ?? null,
            'unit_chapter' => $unit['source_chapter'] ?? null,
            'unit_title' => $unit['title'],
            'unit_sequence' => $unit['sequence'],
            'unit_allocation_minutes' => $unit['allocation_minutes'] ?? null,
            'unit_material_chapters' => implode('|', $unit['material_chapters'] ?? []),
            'unit_mapping_status' => $unit['mapping_status'] ?? 'proposed',
            'unit_mapping_note' => $unit['mapping_note'] ?? '',
            'unit_verification_status' => $unit['verification_status'] ?? 'needs_review',
            'objective_code' => $objective['code'],
            'objective_name' => $objective['name'],
            'objective_description' => $objective['description'],
            'objective_kko' => $objective['kko'],
            'objective_topic' => $objective['topic'],
            'objective_criterion' => $objective['criterion'] ?? $data['criterion'],
            'objective_sequence' => $objective['sequence'] ?? 1,
            'objective_allocation_minutes' => $objective['allocation_minutes'] ?? ($unit['allocation_minutes'] ?? null),
            'objective_verification_status' => $objective['verification_status'] ?? 'needs_review',
            'iktp_code' => $indicatorCode,
            'iktp_dimension' => $indicator['dimension'] ?? '',
            'iktp_description' => $indicator['description'] ?? '',
        ];
    }

    public function importRows(array $rows, ?int $userId): array
    {
        Validator::make(['rows' => $rows], [
            'rows' => 'required|array|min:1|max:500',
            'rows.*.curriculum_code' => 'required|string|max:80',
            'rows.*.curriculum_name' => 'required|string|max:255',
            'rows.*.curriculum_version' => 'required|string|max:40',
            'rows.*.curriculum_source_reference' => 'required|string|max:5000',
            'rows.*.phase_code' => 'required|string|max:24',
            'rows.*.phase_name' => 'required|string|max:100',
            'rows.*.phase_grade_from' => 'required|integer|min:10|max:12',
            'rows.*.phase_grade_to' => 'required|integer|min:10|max:12',
            'rows.*.subject_code' => 'required|string|max:80',
            'rows.*.subject_name' => 'required|string|max:180',
            'rows.*.element_code' => 'required|string|max:80',
            'rows.*.element_name' => 'required|string|max:180',
            'rows.*.element_verification_status' => ['required', Rule::in(['needs_review','verified','rejected'])],
            'rows.*.outcome_code' => 'required|string|max:80',
            'rows.*.outcome_statement' => 'nullable|string|max:10000',
            'rows.*.outcome_source_note' => 'nullable|string|max:5000',
            'rows.*.outcome_verification_status' => ['required', Rule::in(['needs_review','verified','rejected'])],
            'rows.*.unit_code' => 'required|string|max:80',
            'rows.*.unit_grade' => 'required|integer|min:10|max:12',
            'rows.*.unit_semester' => 'nullable|integer|in:1,2',
            'rows.*.unit_chapter' => 'nullable|integer|min:1|max:999',
            'rows.*.unit_title' => 'required|string|max:255',
            'rows.*.unit_sequence' => 'required|integer|min:1|max:999',
            'rows.*.unit_allocation_minutes' => 'nullable|integer|min:1|max:10000',
            'rows.*.unit_material_chapters' => 'nullable|string|max:500',
            'rows.*.unit_material_mappings' => 'nullable|array',
            'rows.*.unit_material_mappings.*.material_id' => 'nullable|uuid|exists:materials,id',
            'rows.*.unit_material_mappings.*.chapter' => 'required|integer|min:1|max:999',
            'rows.*.unit_material_mappings.*.mapping_status' => ['required',Rule::in(['proposed','verified','rejected'])],
            'rows.*.unit_material_mappings.*.mapping_note' => 'nullable|string|max:5000',
            'rows.*.unit_mapping_status' => ['required', Rule::in(['proposed','verified','rejected'])],
            'rows.*.unit_mapping_note' => 'nullable|string|max:5000',
            'rows.*.unit_verification_status' => ['required', Rule::in(['needs_review','verified','rejected'])],
            'rows.*.objective_code' => 'required|string|max:40',
            'rows.*.objective_name' => 'required|string|max:255',
            'rows.*.objective_description' => 'required|string|max:5000',
            'rows.*.objective_kko' => ['required',Rule::in(array_column(CurriculumBank::catalog(), 'verb'))],
            'rows.*.objective_topic' => 'required|string|max:180',
            'rows.*.objective_criterion' => 'required|array',
            'rows.*.objective_criterion.mode' => 'required|in:score,percent',
            'rows.*.objective_criterion.minimum' => 'required|numeric|min:0|max:10000',
            'rows.*.objective_criterion.excellent' => 'required|numeric|min:0|max:10000',
            'rows.*.objective_sequence' => 'required|integer|min:1|max:999',
            'rows.*.objective_allocation_minutes' => 'nullable|integer|min:1|max:10000',
            'rows.*.objective_verification_status' => ['required', Rule::in(['needs_review','verified','rejected'])],
            'rows.*.iktp_code' => 'required|string|max:40',
            'rows.*.iktp_dimension' => ['required',Rule::in(['kognitif','afektif_reflektif','perilaku_praktis'])],
            'rows.*.iktp_description' => 'required|string|max:500',
            'rows.*.iktp_verification_status' => ['sometimes','required',Rule::in(['needs_review','verified','rejected'])],
        ])->validate();

        $dimensions = collect($rows)->groupBy(fn ($row) => implode('|', [
            $row['curriculum_code'], $row['curriculum_version'], $row['phase_code'], $row['subject_code'],
            $row['element_code'], $row['outcome_code'], $row['unit_code'], $row['objective_code'],
        ]));
        foreach ($rows as $row) {
            abort_if((int) $row['phase_grade_to'] < (int) $row['phase_grade_from'], 422,
                'Rentang kelas fase tidak valid.');
            abort_if((int) $row['unit_grade'] < (int) $row['phase_grade_from']
                || (int) $row['unit_grade'] > (int) $row['phase_grade_to'], 422,
                "Kelas unit {$row['unit_code']} berada di luar rentang fase.");
            $seenMappings = [];
            foreach ($this->mappingSpecs($row) as $spec) {
                Validator::make($spec, [
                    'material_id' => 'nullable|uuid|exists:materials,id',
                    'chapter' => 'required|integer|min:1|max:999',
                    'mapping_status' => ['required', Rule::in(['proposed','verified','rejected'])],
                    'mapping_note' => 'nullable|string|max:5000',
                ])->validate();
                $key = $spec['material_id'] ?? 'chapter:' . $spec['chapter'];
                abort_if(isset($seenMappings[$key]), 422, 'Pemetaan materi berulang pada satu unit.');
                $seenMappings[$key] = true;
            }
            CurriculumCriterion::validate($row['objective_criterion']);
        }
        $consistencyFields = [
            'curriculum_name','curriculum_source_reference','phase_name','phase_grade_from','phase_grade_to',
            'subject_name','element_name','element_verification_status','outcome_statement','outcome_source_note',
            'outcome_verification_status','unit_grade','unit_semester','unit_chapter','unit_title','unit_sequence',
            'unit_allocation_minutes','unit_material_chapters','unit_material_mappings','unit_mapping_status','unit_mapping_note','unit_verification_status',
            'objective_name','objective_description','objective_kko','objective_topic','objective_criterion',
            'objective_sequence','objective_allocation_minutes','objective_verification_status',
        ];
        foreach ($dimensions as $group) {
            $first = $group->first();
            foreach ($group->slice(1) as $row) {
                foreach ($consistencyFields as $field) {
                    abort_if(($row[$field] ?? null) != ($first[$field] ?? null), 422,
                        "Nilai {$field} harus konsisten pada semua baris untuk satu TP.");
                }
            }
            $present = $group->pluck('iktp_dimension')->unique()->all();
            abort_if(count(array_diff(['kognitif','afektif_reflektif','perilaku_praktis'], $present)) > 0, 422,
                'Setiap TP harus memiliki indikator kognitif, afektif/reflektif, dan perilaku/praktis.');
            abort_if($group->pluck('iktp_code')->duplicates()->isNotEmpty(), 422,
                'Kode IKTP harus unik di dalam satu TP.');
        }

        $counts = ['curricula' => 0, 'units' => 0, 'objectives' => 0, 'indicators' => 0,
            'material_mappings' => 0, 'unmatched_material_mappings' => 0];
        DB::transaction(function () use ($rows, $userId, &$counts) {
            foreach ($rows as $row) {
                $curriculum = Curriculum::firstOrNew(['code' => $row['curriculum_code'], 'version' => $row['curriculum_version']]);
                abort_if($curriculum->exists && in_array($curriculum->status, ['approved','under_review','archived'], true), 409,
                    'Versi kurikulum yang sedang ditinjau atau telah disetujui terkunci. Buat versi baru untuk mengimpor perubahan.');
                if (!$curriculum->exists) $counts['curricula']++;
                $curriculumValues = [
                    'name' => $row['curriculum_name'],
                    'status' => $curriculum->status === 'rejected' ? 'draft' : ($curriculum->status ?: 'draft'),
                    'verification_status' => $curriculum->status === 'rejected' ? 'needs_review'
                        : ($curriculum->verification_status ?: 'needs_review'),
                    'source_reference' => $row['curriculum_source_reference'],
                    'created_by' => $curriculum->created_by ?: $userId,
                ];
                $curriculumValues['verification_status'] = $this->verification($curriculum, $curriculumValues, 'needs_review');
                app(CurriculumRevisionWriter::class)->save($curriculum, $curriculumValues, 'curriculum', $userId);

                $phase = CurriculumPhase::firstOrNew(['curriculum_id' => $curriculum->id, 'code' => $row['phase_code']]);
                $phaseValues = ['name' => $row['phase_name'], 'grade_from' => $row['phase_grade_from'],
                    'grade_to' => $row['phase_grade_to']];
                $phaseValues['verification_status'] = $this->verification($phase, $phaseValues, 'needs_review');
                app(CurriculumRevisionWriter::class)->save($phase, $phaseValues, 'phase', $userId);

                $subject = CurriculumSubject::firstOrNew(['phase_id' => $phase->id, 'code' => $row['subject_code']]);
                $subjectValues = ['name' => $row['subject_name']];
                $subjectValues['verification_status'] = $this->verification($subject, $subjectValues, 'needs_review');
                app(CurriculumRevisionWriter::class)->save($subject, $subjectValues, 'subject', $userId);

                $element = CurriculumElement::firstOrNew(['subject_id' => $subject->id, 'code' => $row['element_code']]);
                $elementValues = ['name' => $row['element_name']];
                $elementValues['verification_status'] = $this->verification($element, $elementValues,
                    $row['element_verification_status']);
                app(CurriculumRevisionWriter::class)->save($element, $elementValues, 'element', $userId);

                $outcome = CurriculumOutcome::firstOrNew(['element_id' => $element->id, 'code' => $row['outcome_code']]);
                $outcomeValues = [
                    'statement' => trim((string) $row['outcome_statement']) !== '' ? $row['outcome_statement'] : null,
                    'source_note' => $row['outcome_source_note'] ?: null,
                ];
                $outcomeValues['verification_status'] = $this->verification($outcome, $outcomeValues,
                    $row['outcome_verification_status']);
                if ($outcomeValues['verification_status'] !== 'verified') {
                    $outcomeValues['verified_by'] = null;
                    $outcomeValues['verified_at'] = null;
                }
                app(CurriculumRevisionWriter::class)->save($outcome, $outcomeValues, 'outcome', $userId);

                $unit = CurriculumUnit::firstOrNew(['outcome_id' => $outcome->id, 'code' => $row['unit_code']]);
                if (!$unit->exists) $counts['units']++;
                $unitValues = [
                    'grade' => $row['unit_grade'], 'semester' => $row['unit_semester'] ?: null,
                    'source_chapter' => $row['unit_chapter'] ?: null, 'title' => $row['unit_title'],
                    'sequence' => $row['unit_sequence'], 'allocation_minutes' => $row['unit_allocation_minutes'] ?: null,
                    'status' => $unit->exists ? $unit->status : 'active',
                    'source_reference' => $row['curriculum_source_reference'], 'mapping_note' => $row['unit_mapping_note'] ?: null,
                ];
                $unitValues['verification_status'] = $this->verification($unit, $unitValues,
                    $row['unit_verification_status']);
                app(CurriculumRevisionWriter::class)->save($unit, $unitValues, 'unit', $userId);

                foreach ($this->mappingSpecs($row) as $spec) {
                    $materialQuery = Material::query()->whereHas('module', fn ($query) =>
                        $query->where('grade', $row['unit_grade']));
                    if (!empty($spec['material_id'])) $materialQuery->whereKey($spec['material_id']);
                    else $materialQuery->where('chapter', $spec['chapter'])->orderBy('id');
                    $material = $materialQuery->first();
                    if (!$material) {
                        $counts['unmatched_material_mappings']++;
                        continue;
                    }
                    $mapping = $unit->materials()->whereKey($material->id)->first();
                    $mappingBefore = $mapping ? [
                        'mapping_status' => $mapping->pivot->mapping_status,
                        'mapping_note' => $mapping->pivot->mapping_note,
                    ] : null;
                    $nextMapping = [
                        'mapping_status' => $spec['mapping_status'],
                        'mapping_note' => $spec['mapping_note'] ?? null,
                    ];
                    if (!$mapping) {
                        $unit->materials()->attach($material->id, $nextMapping);
                        $counts['material_mappings']++;
                    } elseif ($mapping->pivot->mapping_status !== 'verified' || $spec['mapping_status'] === 'verified') {
                        if ($mappingBefore !== $nextMapping) {
                            $unit->materials()->updateExistingPivot($material->id, [
                                ...$nextMapping,
                            ]);
                        }
                    }
                    $mappingAfter = $unit->materials()->whereKey($material->id)->first();
                    $mappingAfter = $mappingAfter ? [
                        'mapping_status' => $mappingAfter->pivot->mapping_status,
                        'mapping_note' => $mappingAfter->pivot->mapping_note,
                    ] : null;
                    if ($mappingBefore !== $mappingAfter) {
                        app(CurriculumRevisionWriter::class)->record($unit, 'unit', 'mapping_imported', $userId, [
                            'mapping_before' => $mappingBefore,
                            'mapping_after' => $mappingAfter,
                            'material_id' => $material->id,
                        ]);
                    }
                }

                $objective = CurriculumObjective::firstOrNew([
                    'curriculum_unit_id' => $unit->id, 'code' => $row['objective_code'],
                ]);
                if (!$objective->exists) $counts['objectives']++;
                $objectiveValues = [
                    'name' => $row['objective_name'], 'description' => $row['objective_description'],
                    'kko' => $row['objective_kko'], 'topic' => $row['objective_topic'],
                    'criterion' => $row['objective_criterion'], 'sequence' => $row['objective_sequence'],
                    'allocation_minutes' => $row['objective_allocation_minutes'] ?: null,
                    'source_reference' => $row['curriculum_source_reference'], 'active' => $objective->exists ? $objective->active : true,
                ];
                $objectiveValues['verification_status'] = $this->verification($objective, $objectiveValues,
                    $row['objective_verification_status']);
                app(CurriculumRevisionWriter::class)->save($objective, $objectiveValues, 'objective', $userId);

                if (!empty($row['iktp_dimension']) && !empty($row['iktp_description'])) {
                    $indicatorCode = $row['iktp_code'] ?: strtoupper(substr($row['iktp_dimension'], 0, 1)) . '01';
                    $indicator = CurriculumIndicator::firstOrNew([
                        'curriculum_objective_id' => $objective->id, 'code' => $indicatorCode,
                    ]);
                    if (!$indicator->exists) $counts['indicators']++;
                    $indicatorValues = [
                        'dimension' => $row['iktp_dimension'], 'description' => $row['iktp_description'],
                        'source_reference' => $row['curriculum_source_reference'], 'active' => $indicator->exists ? $indicator->active : true,
                    ];
                    $indicatorValues['verification_status'] = $this->verification($indicator, $indicatorValues,
                        $row['iktp_verification_status'] ?? $row['objective_verification_status']);
                    app(CurriculumRevisionWriter::class)->save($indicator, $indicatorValues, 'indicator', $userId);
                }
            }
        }, 3);

        return $counts;
    }

    private function mappingSpecs(array $row): array
    {
        $provided = $row['unit_material_mappings'] ?? null;
        if (is_string($provided) && trim($provided) !== '') {
            try {
                $provided = json_decode($provided, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                abort(422, 'Data pemetaan materi harus berupa daftar JSON yang valid.');
            }
        }
        abort_if($provided !== null && !is_array($provided), 422,
            'Data pemetaan materi harus berupa daftar.');
        if (is_array($provided) && $provided !== []) {
            abort_unless(array_is_list($provided), 422, 'Data pemetaan materi harus berupa daftar.');
            return $provided;
        }

        $specs = [];
        foreach (explode('|', (string) ($row['unit_material_chapters'] ?? '')) as $chapter) {
            $chapter = trim($chapter);
            if ($chapter === '') continue;
            $specs[] = [
                'chapter' => $chapter,
                'mapping_status' => $row['unit_mapping_status'] ?? 'proposed',
                'mapping_note' => $row['unit_mapping_note'] ?? null,
            ];
        }
        return $specs;
    }

    private function verification($model, array $values, string $incoming): string
    {
        if (!$model->exists || $model->verification_status !== 'verified') return $incoming;
        $candidate = clone $model;
        $candidate->fill($values);
        return $candidate->isDirty() ? 'needs_review' : 'verified';
    }
}
