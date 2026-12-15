<?php

namespace App\Http\Controllers;

use App\Models\{CurriculumObjective, CurriculumOutcome, CurriculumUnit, LearningModule, LearningObjective, ModulAjar, ObjectiveIndicator};
use App\Services\{CurriculumAccess, ModulAjarDrafts};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ModulAjarController
{
    public function __construct(private readonly CurriculumAccess $access) {}

    public function index(Request $request)
    {
        $this->requireSchema();
        $user = $request->user();
        $materials = $this->access->materials($user)->get();
        $materialIds = $materials->modelKeys();
        $units = CurriculumUnit::query()->when($user->role !== 'admin',
            fn ($query) => $query->whereHas('materials', fn ($materialsQuery) => $materialsQuery->whereIn('materials.id', $materialIds)))
            ->with(['outcome.element.subject.phase', 'objectives.indicators'])
            ->orderBy('grade')->orderBy('semester')->orderBy('sequence')->get();
        $unitIds = $units->modelKeys();
        $curriculumObjectives = CurriculumObjective::query()->whereIn('curriculum_unit_id', $unitIds)
            ->with('indicators')->orderBy('sequence')->get();
        $operationalObjectives = LearningObjective::query()->whereIn('material_id', $materialIds)
            ->where('active', true)->with('curriculumObjective')->orderBy('code')->get();
        $operationalIndicators = ObjectiveIndicator::query()->whereIn('objective_id', $operationalObjectives->modelKeys())
            ->where('active', true)->orderBy('description')->get();

        return response()->json([
            'documents' => $this->documents($request),
            'modules' => LearningModule::query()->when($user->role !== 'admin', fn ($query) => $query->where('teacher_id', $user->id))
                ->orderBy('grade')->orderBy('semester')->orderBy('title')
                ->get(['id', 'title', 'grade', 'semester']),
            'materials' => $materials->map(fn ($material) => [
                'id' => $material->id, 'module_id' => $material->module_id, 'title' => $material->title, 'chapter' => $material->chapter,
                'grade' => $material->module?->grade, 'semester' => $material->module?->semester,
            ])->values(),
            'units' => $units->map(fn ($unit) => [
                'id' => $unit->id, 'code' => $unit->code, 'title' => $unit->title,
                'sequence' => $unit->sequence, 'grade' => $unit->grade, 'semester' => $unit->semester,
                'allocation_minutes' => $unit->allocation_minutes,
                'verification_status' => $unit->verification_status,
                'outcome' => $unit->outcome?->statement,
                'subject' => $unit->outcome?->element?->subject?->name,
                'phase' => $unit->outcome?->element?->subject?->phase?->code,
                'element' => $unit->outcome?->element?->name,
                'outcome_id' => $unit->outcome_id,
            ])->values(),
            'outcomes' => CurriculumOutcome::query()->whereIn('id', $units->pluck('outcome_id')->unique())
                ->with('element')->orderBy('code')->get()->map(fn ($outcome) => [
                    'id' => $outcome->id, 'code' => $outcome->code, 'statement' => $outcome->statement,
                    'element' => $outcome->element?->name, 'verification_status' => $outcome->verification_status,
                ])->values(),
            'curriculumObjectives' => $curriculumObjectives->map(fn ($objective) => [
                'id' => $objective->id, 'unit_id' => $objective->curriculum_unit_id,
                'code' => $objective->code, 'name' => $objective->name, 'description' => $objective->description,
                'criterion' => $objective->criterion, 'verification_status' => $objective->verification_status,
                'indicators' => $objective->indicators->map(fn ($indicator) => [
                    'id' => $indicator->id, 'description' => $indicator->description,
                ])->values(),
            ])->values(),
            'objectives' => $operationalObjectives->map(fn ($objective) => [
                'id' => $objective->id, 'material_id' => $objective->material_id,
                'code' => $objective->code, 'name' => $objective->name,
                'description' => $objective->description, 'criterion' => $objective->criterion,
                'curriculum_objective_id' => $objective->curriculum_objective_id,
            ])->values(),
            'indicators' => $operationalIndicators->map(fn ($indicator) => [
                'id' => $indicator->id, 'objective_id' => $indicator->objective_id,
                'description' => $indicator->description, 'curriculum_indicator_id' => $indicator->curriculum_indicator_id,
            ])->values(),
        ]);
    }

    private function documents(Request $request)
    {
        return ModulAjar::query()->when($request->user()->role !== 'admin',
            fn ($query) => $query->where('teacher_id', $request->user()->id))
            ->with(['diagnoses', 'atp', 'objectives.criteria', 'material:id,title,chapter'])->latest('updated_at')->get();
    }

    public function save(Request $request, ?string $id = null)
    {
        $this->requireSchema();
        $data = $request->validate([
            'legacy_module_id' => 'nullable|uuid', 'material_id' => 'nullable|uuid',
            'status' => 'nullable|in:draft,final',
            'curriculum_outcome_id' => 'nullable|integer',
            'title' => 'nullable|string|max:255', 'subject_name' => 'nullable|string|max:180',
            'phase' => 'nullable|in:E,F', 'class_name' => 'nullable|string|max:80',
            'grade' => 'nullable|integer|min:10|max:13', 'semester' => 'nullable|integer|min:1|max:2',
            'school_year' => 'nullable|string|max:30', 'element_name' => 'nullable|string|max:180',
            'learning_outcome' => 'nullable|string|max:10000', 'author_name' => 'nullable|string|max:180',
            'allocation_minutes' => 'nullable|integer|min:1|max:10000',
            'initial_competencies' => 'nullable|string|max:10000',
            'learning_activities' => 'sometimes|array:pendahuluan,inti,penutup',
            'learning_activities.pendahuluan' => 'nullable|string|max:12000',
            'learning_activities.inti' => 'nullable|string|max:20000',
            'learning_activities.penutup' => 'nullable|string|max:12000',
            'assessments' => 'sometimes|array:diagnostik,formatif,sumatif',
            'assessments.diagnostik' => 'nullable|string|max:12000',
            'assessments.formatif' => 'nullable|string|max:12000',
            'assessments.sumatif' => 'nullable|string|max:12000',
            'enrichment' => 'nullable|string|max:10000', 'remedial' => 'nullable|string|max:10000',
            'teacher_reflection' => 'nullable|string|max:10000', 'student_reflection' => 'nullable|string|max:10000',
            'diagnoses' => 'sometimes|array|max:40',
            'diagnoses.*' => 'array:diagnosis_type,question,form_type,indicator,choices,answer_key,sequence',
            'diagnoses.*.diagnosis_type' => 'required|in:kognitif,non_kognitif',
            'diagnoses.*.question' => 'required|string|max:3000',
            'diagnoses.*.form_type' => 'required|in:pilihan_ganda,esai,observasi,angket',
            'diagnoses.*.indicator' => 'required|string|max:2000',
            'diagnoses.*.choices' => 'nullable|array|max:12', 'diagnoses.*.choices.*' => 'string|max:500',
            'diagnoses.*.answer_key' => 'nullable|string|max:500',
            'diagnoses.*.sequence' => 'nullable|integer|min:1|max:1000',
            'atp' => 'sometimes|array|max:100',
            'atp.*' => 'array:curriculum_unit_id,sequence,description', 'atp.*.curriculum_unit_id' => 'nullable|integer',
            'atp.*.sequence' => 'required|integer|min:1|max:1000', 'atp.*.description' => 'required|string|max:5000',
            'objectives' => 'sometimes|array|max:100',
            'objectives.*' => 'array:learning_objective_id,curriculum_objective_id,code,objective,criterion_snapshot,sequence,criteria',
            'objectives.*.learning_objective_id' => 'nullable|uuid',
            'objectives.*.curriculum_objective_id' => 'nullable|uuid',
            'objectives.*.code' => 'nullable|string|max:40',
            'objectives.*.objective' => 'required|string|max:5000',
            'objectives.*.criterion_snapshot' => 'nullable|array',
            'objectives.*.sequence' => 'required|integer|min:1|max:1000',
            'objectives.*.criteria' => 'sometimes|array|max:50',
            'objectives.*.criteria.*' => 'array:objective_indicator_id,curriculum_indicator_id,criterion,indicator,predicate,score_range,sequence',
            'objectives.*.criteria.*.objective_indicator_id' => 'nullable|uuid',
            'objectives.*.criteria.*.curriculum_indicator_id' => 'nullable|uuid',
            'objectives.*.criteria.*.criterion' => 'nullable|string|max:3000',
            'objectives.*.criteria.*.indicator' => 'nullable|string|max:3000',
            'objectives.*.criteria.*.predicate' => 'nullable|string|max:180',
            'objectives.*.criteria.*.score_range' => 'nullable|string|max:100',
            'objectives.*.criteria.*.sequence' => 'required|integer|min:1|max:1000',
        ]);

        if (array_key_exists('status', $data) && !$data['status']) unset($data['status']);
        $user = $request->user();
        if (!empty($data['material_id'])) {
            abort_unless($this->access->materials($user)->whereKey($data['material_id'])->exists(), 422, 'Bab yang dipilih tidak tersedia pada cakupan kelas Anda.');
        }
        if (!empty($data['legacy_module_id'])) {
            $module = LearningModule::query()->when($user->role !== 'admin', fn ($query) => $query->where('teacher_id', $user->id))
                ->findOrFail($data['legacy_module_id']);
            abort_if(isset($data['grade']) && (int) $data['grade'] !== (int) $module->grade, 422, 'Kelas tidak sesuai dengan modul yang dipilih.');
            abort_if(isset($data['semester']) && (int) $data['semester'] !== (int) $module->semester, 422, 'Semester tidak sesuai dengan modul yang dipilih.');
        }
        $this->validateReferences($user, $data);

        $document = $id ? $this->ownedDocument($request, $id) : new ModulAjar();
        if (!empty($data['legacy_module_id'])) {
            abort_if(ModulAjar::withTrashed()->where('legacy_module_id', $data['legacy_module_id'])
                ->where('id', '!=', $document->id ?: '00000000-0000-0000-0000-000000000000')->exists(), 409,
                'Modul lama sudah memiliki Modul Ajar. Buka dokumen tersebut untuk mengubahnya.');
        }

        $document = DB::transaction(function () use ($request, $document, $data) {
            $payload = collect($data)->except(['diagnoses', 'atp', 'objectives'])->all();
            $payload['teacher_id'] = $request->user()->role === 'admin'
                ? ($document->teacher_id ?: $request->user()->id)
                : $request->user()->id;
            $document->fill($payload)->save();

            $document->diagnoses()->delete();
            foreach ($data['diagnoses'] ?? [] as $index => $row) {
                $document->diagnoses()->create([
                    'diagnosis_type' => $row['diagnosis_type'], 'question' => $row['question'],
                    'form_type' => $row['form_type'], 'indicator' => $row['indicator'],
                    'choices' => $row['choices'] ?? [],
                    'answer_key' => $row['form_type'] === 'pilihan_ganda' && in_array($row['answer_key'] ?? null, $row['choices'] ?? [], true) ? $row['answer_key'] : null,
                    'sequence' => $index + 1,
                ]);
            }
            $document->atp()->delete();
            foreach ($data['atp'] ?? [] as $index => $row) $document->atp()->create([
                'curriculum_unit_id' => $row['curriculum_unit_id'] ?? null,
                'sequence' => $index + 1, 'description' => $row['description'],
            ]);
            $document->objectives()->delete();
            foreach ($data['objectives'] ?? [] as $objective) {
                $criteria = $objective['criteria'] ?? [];
                unset($objective['criteria']);
                $tp = $document->objectives()->create([
                    'learning_objective_id' => $objective['learning_objective_id'] ?? null,
                    'curriculum_objective_id' => $objective['curriculum_objective_id'] ?? null,
                    'code' => $objective['code'] ?? null, 'objective' => $objective['objective'],
                    'criterion_snapshot' => $objective['criterion_snapshot'] ?? null, 'sequence' => $objective['sequence'],
                ]);
                foreach ($criteria as $index => $criterion) $tp->criteria()->create([
                    'objective_indicator_id' => $criterion['objective_indicator_id'] ?? null,
                    'curriculum_indicator_id' => $criterion['curriculum_indicator_id'] ?? null,
                    'criterion' => $criterion['criterion'] ?? null, 'indicator' => $criterion['indicator'] ?? null,
                    'predicate' => $criterion['predicate'] ?? null, 'score_range' => $criterion['score_range'] ?? null,
                    'sequence' => $index + 1,
                ]);
            }

            return $document->load(['diagnoses', 'atp', 'objectives.criteria']);
        });

        return response()->json($document);
    }

    private function validateReferences($user, array $data): void
    {
        $materials = $this->access->materials($user);
        $materialIds = $materials->select('materials.id');
        $unitIds = CurriculumUnit::query()->when($user->role !== 'admin', fn ($query) =>
            $query->whereHas('materials', fn ($materialsQuery) => $materialsQuery->whereIn('materials.id', $materialIds)))->select('id');
        $curriculumObjectiveIds = CurriculumObjective::query()->when($user->role !== 'admin', fn ($query) =>
            $query->whereIn('curriculum_unit_id', $unitIds))->select('id');
        $objectiveIds = LearningObjective::query()->when($user->role !== 'admin', fn ($query) =>
            $query->whereIn('material_id', $materialIds))->select('id');
        $indicatorIds = ObjectiveIndicator::query()->when($user->role !== 'admin', fn ($query) =>
            $query->whereIn('objective_id', $objectiveIds))->select('id');

        if (!empty($data['curriculum_outcome_id'])) {
            abort_unless(CurriculumOutcome::whereIn('id', CurriculumUnit::query()->whereIn('id', $unitIds)->select('outcome_id'))
                ->whereKey($data['curriculum_outcome_id'])->exists(), 422, 'CP yang dipilih tidak tersedia pada cakupan kelas Anda.');
        }
        foreach ($data['atp'] ?? [] as $row) if (!empty($row['curriculum_unit_id'])) {
            abort_unless((clone $unitIds)->where('id', $row['curriculum_unit_id'])->exists(), 422, 'ATP yang dipilih tidak tersedia pada cakupan kelas Anda.');
        }
        foreach ($data['objectives'] ?? [] as $objective) {
            if (!empty($objective['learning_objective_id'])) {
                abort_unless((clone $objectiveIds)->where('id', $objective['learning_objective_id'])->exists(), 422, 'TP operasional tidak tersedia pada cakupan kelas Anda.');
            }
            if (!empty($objective['curriculum_objective_id'])) {
                abort_unless((clone $curriculumObjectiveIds)->where('id', $objective['curriculum_objective_id'])->exists(), 422, 'TP kurikulum tidak tersedia pada cakupan kelas Anda.');
            }
            foreach ($objective['criteria'] ?? [] as $criterion) {
                if (!empty($criterion['objective_indicator_id'])) {
                    abort_unless((clone $indicatorIds)->where('id', $criterion['objective_indicator_id'])->exists(), 422, 'Indikator TP tidak tersedia pada cakupan kelas Anda.');
                }
                if (!empty($criterion['curriculum_indicator_id'])) {
                    abort_unless(DB::table('curriculum_indicators')->whereIn('curriculum_objective_id', $curriculumObjectiveIds)
                        ->where('id', $criterion['curriculum_indicator_id'])->exists(), 422, 'Indikator kurikulum tidak tersedia pada cakupan kelas Anda.');
                }
            }
        }
    }

    private function ownedDocument(Request $request, string $id): ModulAjar
    {
        return ModulAjar::query()->when($request->user()->role !== 'admin',
            fn ($query) => $query->where('teacher_id', $request->user()->id))->findOrFail($id);
    }

    /** Buat draf Modul Ajar untuk bab yang belum punya (draf lama dan isian guru tidak ditimpa). */
    public function generate(Request $request, ModulAjarDrafts $drafts)
    {
        $this->requireSchema();
        abort_unless(ModulAjarDrafts::ready(), 503, 'Jalankan migration terbaru untuk mengaktifkan draf otomatis.');
        $user = $request->user();
        $created = $user->role === 'admin' ? $drafts->generateAll() : $drafts->generateFor($user);
        return response()->json(['created' => $created, 'documents' => $this->documents($request)]);
    }

    public function delete(Request $request, string $id)
    {
        $this->requireSchema();
        $this->ownedDocument($request, $id)->delete();
        return response()->noContent();
    }

    private function requireSchema(): void
    {
        abort_unless(Schema::hasTable('modul_ajar'), 503,
            'Modul Ajar belum diaktifkan. Cadangkan database, lalu jalankan migration Modul Ajar.');
    }
}
