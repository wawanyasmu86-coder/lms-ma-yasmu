<?php

namespace App\Http\Controllers;

use App\Models\{Curriculum, CurriculumApproval, CurriculumElement, CurriculumIndicator, CurriculumObjective,
    CurriculumOutcome, CurriculumPhase, CurriculumRevision, CurriculumSubject, CurriculumUnit, Material, User};
use App\Services\{CurriculumCriterion, CurriculumImportService, CurriculumRevisionWriter};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class CurriculumMasterController
{
    public function __construct(
        private readonly CurriculumImportService $imports,
        private readonly CurriculumRevisionWriter $revisions,
    ) {}

    public function catalog(Request $request)
    {
        $curricula = Curriculum::with('phases.subjects.elements.outcomes.units.objectives.indicators',
            'approvals.actor:id,name', 'approvals.reviewer:id,name')->orderBy('name')->get();
        $mappings = DB::table('curriculum_unit_materials as map')
            ->join('curriculum_units as unit', 'unit.id', '=', 'map.curriculum_unit_id')
            ->join('materials', 'materials.id', '=', 'map.material_id')
            ->join('modules', 'modules.id', '=', 'materials.module_id')
            ->select('map.curriculum_unit_id', 'materials.id as material_id', 'materials.title',
                'materials.chapter', 'modules.grade', 'modules.semester', 'map.mapping_status', 'map.mapping_note')
            ->orderBy('modules.grade')->orderBy('materials.chapter')->get();
        $materials = Material::with('module:id,grade,semester')->orderBy('title')->get(['id','module_id','title','chapter'])
            ->map(fn (Material $material) => [
                'id' => $material->id, 'title' => $material->title, 'chapter' => $material->chapter,
                'grade' => $material->module->grade, 'semester' => $material->module->semester,
            ]);

        return response()->json([
            'curricula' => $curricula,
            'material_mappings' => $mappings,
            'materials' => $materials,
            'kko_verbs' => array_column(\App\Services\CurriculumBank::catalog(), 'verb'),
            'revisions' => CurriculumRevision::with('changedBy:id,name')->latest('id')->limit(100)->get(),
            'can_manage' => $request->user()?->role === 'admin',
        ]);
    }

    public function pilotData()
    {
        $path = database_path('data/curriculum-pilot.json');
        abort_unless(is_file($path), 404, 'Data pilot kurikulum tidak ditemukan.');
        return response()->json(json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR));
    }

    public function import(Request $request)
    {
        $this->admin($request->user());
        $data = $request->validate(['rows' => 'required|array|min:1|max:500']);
        return response()->json(['counts' => $this->imports->importRows($data['rows'], $request->user()->id)], 201);
    }

    public function curriculum(Request $request, int $id)
    {
        $this->admin($request->user());
        $row = Curriculum::findOrFail($id);
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'source_reference' => 'sometimes|nullable|string|max:5000',
            'status' => ['sometimes','required',Rule::in(['draft','archived'])],
        ]);
        if ($row->status === 'archived') {
            abort_unless(($data['status'] ?? null) === 'draft' && count($data) === 1, 409,
                'Versi terarsip hanya dapat diaktifkan kembali sebagai draf.');
        } else {
            $this->editable($row);
        }
        return response()->json($this->revisions->save($row, $data, 'curriculum', $request->user()->id));
    }

    public function verify(Request $request)
    {
        $this->admin($request->user());
        $data = $request->validate([
            'type' => ['required', Rule::in(['phase','subject','element','outcome','unit','objective','indicator'])],
            'id' => 'required|string|max:64',
            'verification_status' => ['required', Rule::in(['needs_review','verified','rejected'])],
        ]);
        $model = match ($data['type']) {
            'phase' => CurriculumPhase::findOrFail($data['id']),
            'subject' => CurriculumSubject::findOrFail($data['id']),
            'element' => CurriculumElement::findOrFail($data['id']),
            'outcome' => CurriculumOutcome::findOrFail($data['id']),
            'unit' => CurriculumUnit::findOrFail($data['id']),
            'objective' => CurriculumObjective::findOrFail($data['id']),
            'indicator' => CurriculumIndicator::findOrFail($data['id']),
        };
        $this->editable($this->curriculumFor($model));
        if ($model instanceof CurriculumOutcome && $data['verification_status'] === 'verified') {
            abort_if(trim((string) $model->statement) === '', 422,
                'Rumusan CP harus diisi dan diverifikasi dari sumber resmi sebelum ditandai terverifikasi.');
        }
        $values = ['verification_status' => $data['verification_status']];
        if ($model instanceof CurriculumOutcome) {
            $values['verified_by'] = $data['verification_status'] === 'verified' ? $request->user()->id : null;
            $values['verified_at'] = $data['verification_status'] === 'verified' ? now() : null;
        }
        return response()->json($this->revisions->save($model, $values, $data['type'], $request->user()->id));
    }

    public function outcome(Request $request, int $id)
    {
        $this->admin($request->user());
        $row = CurriculumOutcome::findOrFail($id);
        $this->editable($this->curriculumFor($row));
        $data = $request->validate([
            'statement' => 'sometimes|nullable|string|max:10000',
            'source_note' => 'sometimes|nullable|string|max:5000',
            'verification_status' => ['sometimes','required',Rule::in(['needs_review','verified','rejected'])],
        ]);
        $statement = $data['statement'] ?? $row->statement;
        $status = $data['verification_status'] ?? $row->verification_status;
        abort_if($status === 'verified' && trim((string) $statement) === '', 422,
            'Rumusan CP harus diisi sebelum ditandai terverifikasi.');
        $contentChanged = (array_key_exists('statement', $data) && $data['statement'] !== $row->statement)
            || (array_key_exists('source_note', $data) && $data['source_note'] !== $row->source_note);
        if ($contentChanged) {
            $data['verification_status'] = 'needs_review';
            $data['verified_by'] = null;
            $data['verified_at'] = null;
        } elseif ($status === 'verified') {
            $data += ['verified_by' => $request->user()->id, 'verified_at' => now()];
        }
        return response()->json($this->revisions->save($row, $data, 'outcome', $request->user()->id));
    }

    public function unit(Request $request, int $id)
    {
        $this->admin($request->user());
        $row = CurriculumUnit::findOrFail($id);
        $this->editable($this->curriculumFor($row));
        $data = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'grade' => 'sometimes|required|integer|min:10|max:12',
            'semester' => 'sometimes|nullable|integer|in:1,2',
            'sequence' => 'sometimes|required|integer|min:1|max:999',
            'allocation_minutes' => 'sometimes|nullable|integer|min:1|max:10000',
            'source_chapter' => 'sometimes|nullable|integer|min:1|max:999',
            'mapping_note' => 'sometimes|nullable|string|max:5000',
            'status' => ['sometimes','required',Rule::in(['active','archived'])],
        ]);
        $phase = $row->load('outcome.element.subject.phase')->outcome->element->subject->phase;
        $targetGrade = (int) ($data['grade'] ?? $row->grade);
        abort_unless($targetGrade >= (int) $phase->grade_from && $targetGrade <= (int) $phase->grade_to, 422,
            'Kelas unit harus berada dalam rentang fase kurikulum.');
        $mappedGrades = DB::table('curriculum_unit_materials as map')
            ->join('materials', 'materials.id', '=', 'map.material_id')
            ->join('modules', 'modules.id', '=', 'materials.module_id')
            ->where('map.curriculum_unit_id', $row->id)->distinct()->pluck('modules.grade');
        abort_if($mappedGrades->contains(fn ($grade) => (int) $grade !== $targetGrade), 422,
            'Kelas tidak dapat diubah selama ada pemetaan materi dari kelas lain.');
        $saved = $this->revisions->save($row, $data, 'unit', $request->user()->id);
        return response()->json($saved->load('objectives.indicators'));
    }

    public function mapping(Request $request)
    {
        $this->admin($request->user());
        $data = $request->validate([
            'curriculum_unit_id' => 'required|integer|exists:curriculum_units,id',
            'material_id' => 'required|uuid|exists:materials,id',
            'mapping_status' => ['required',Rule::in(['proposed','verified','rejected'])],
            'mapping_note' => 'nullable|string|max:5000',
        ]);
        $unit = CurriculumUnit::findOrFail($data['curriculum_unit_id']);
        $this->editable($this->curriculumFor($unit));
        $material = Material::with('module')->findOrFail($data['material_id']);
        abort_unless((int) $material->module->grade === (int) $unit->grade, 422,
            'Kelas materi tidak cocok dengan kelas unit kurikulum.');
        $before = DB::table('curriculum_unit_materials')->where('curriculum_unit_id',$unit->id)
            ->where('material_id',$material->id)->first();
        $unit->materials()->syncWithoutDetaching([$material->id => [
            'mapping_status' => $data['mapping_status'], 'mapping_note' => $data['mapping_note'] ?? null,
        ]]);
        $this->revisions->record($unit, 'unit', 'mapping_updated', $request->user()->id,
            ['unit' => $unit->getAttributes(), 'mapping_before' => $before ? (array) $before : null,
                'mapping_after' => $data]);
        return response()->json(['ok'=>true]);
    }

    public function objective(Request $request, string $id)
    {
        $this->admin($request->user());
        $row = CurriculumObjective::findOrFail($id);
        $this->editable($this->curriculumFor($row));
        $verbs = array_column(\App\Services\CurriculumBank::catalog(), 'verb');
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|required|string|max:5000',
            'topic' => 'sometimes|required|string|max:180',
            'kko' => ['sometimes','required',Rule::in($verbs)],
            'criterion' => 'sometimes|required|array',
            'sequence' => 'sometimes|required|integer|min:1|max:999',
            'allocation_minutes' => 'sometimes|nullable|integer|min:1|max:10000',
            'active' => 'sometimes|required|boolean',
        ]);
        if (isset($data['criterion'])) CurriculumCriterion::validate($data['criterion']);
        return response()->json($this->revisions->save($row, $data, 'objective', $request->user()->id));
    }

    public function indicator(Request $request, string $id)
    {
        $this->admin($request->user());
        $row = CurriculumIndicator::findOrFail($id);
        $this->editable($this->curriculumFor($row));
        $data = $request->validate([
            'dimension' => ['sometimes','required',Rule::in(['kognitif','afektif_reflektif','perilaku_praktis'])],
            'description' => 'sometimes|required|string|max:500',
            'active' => 'sometimes|required|boolean',
        ]);
        return response()->json($this->revisions->save($row, $data, 'indicator', $request->user()->id));
    }

    public function submit(Request $request, int $id)
    {
        $this->admin($request->user());
        $curriculum = Curriculum::findOrFail($id);
        abort_if($curriculum->status === 'approved', 409, 'Kurikulum versi ini sudah disetujui.');
        abort_unless(in_array($curriculum->status, ['draft','rejected'], true), 409,
            'Hanya draf atau revisi yang ditolak yang dapat diajukan.');
        DB::transaction(function () use ($curriculum, $request) {
            $this->revisions->save($curriculum, ['status' => 'under_review'], 'curriculum', $request->user()->id);
            CurriculumApproval::create([
                'curriculum_id' => $curriculum->id, 'version' => $curriculum->version, 'decision' => 'submitted',
                'actor_id' => $request->user()->id, 'comments' => null,
            ]);
        });
        return response()->json($curriculum->fresh());
    }

    public function review(Request $request, int $id)
    {
        $this->admin($request->user());
        $data = $request->validate([
            'decision' => ['required',Rule::in(['approved','rejected'])],
            'comments' => 'nullable|string|max:5000',
        ]);
        $curriculum = Curriculum::with('phases.subjects.elements.outcomes.units.materials',
            'phases.subjects.elements.outcomes.units.objectives.indicators')
            ->findOrFail($id);
        abort_unless($curriculum->status === 'under_review', 409, 'Kurikulum belum berada pada tahap peninjauan.');
        if ($data['decision'] === 'approved') {
            abort_if($this->hasUnverifiedItems($curriculum), 422,
                'Persetujuan ditolak: lengkapi CP resmi dan verifikasi seluruh struktur, TP, IKTP, serta pemetaan materi yang diusulkan.');
        }
        DB::transaction(function () use ($curriculum, $data, $request) {
            $approved = $data['decision'] === 'approved';
            $this->revisions->save($curriculum, [
                'status' => $approved ? 'approved' : 'rejected',
                'verification_status' => $approved ? 'verified' : 'rejected',
                'approved_by' => $approved ? $request->user()->id : null,
                'approved_at' => $approved ? now() : null,
            ], 'curriculum', $request->user()->id);
            CurriculumApproval::create([
                'curriculum_id' => $curriculum->id, 'version' => $curriculum->version,
                'decision' => $data['decision'], 'actor_id' => $request->user()->id,
                'reviewer_id' => $request->user()->id, 'comments' => $data['comments'] ?? null,
                'decided_at' => now(),
            ]);
        });
        return response()->json($curriculum->fresh());
    }

    public function revisions(Request $request)
    {
        $this->admin($request->user());
        $filters = $request->validate([
            'entity_type' => 'nullable|string|max:40', 'entity_id' => 'nullable|string|max:64',
        ]);
        $query = CurriculumRevision::with('changedBy:id,name')->latest('id');
        if (!empty($filters['entity_type'])) $query->where('entity_type', $filters['entity_type']);
        if (!empty($filters['entity_id'])) $query->where('entity_id', $filters['entity_id']);
        return response()->json($query->limit(200)->get());
    }

    private function hasUnverifiedItems(Curriculum $curriculum): bool
    {
        if ($curriculum->phases->isEmpty()) return true;
        foreach ($curriculum->phases as $phase) {
            if ($phase->verification_status !== 'verified') return true;
            if ($phase->subjects->isEmpty()) return true;
            foreach ($phase->subjects as $subject) {
                if ($subject->verification_status !== 'verified') return true;
                if ($subject->elements->isEmpty()) return true;
                foreach ($subject->elements as $element) {
                    if ($element->verification_status !== 'verified') return true;
                    if ($element->outcomes->isEmpty()) return true;
                    foreach ($element->outcomes as $outcome) {
                        if ($outcome->verification_status !== 'verified' || trim((string) $outcome->statement) === '') return true;
                        if ($outcome->units->isEmpty()) return true;
                        foreach ($outcome->units as $unit) {
                            if ($unit->verification_status !== 'verified' || $unit->status !== 'active') return true;
                            foreach ($unit->materials as $material) {
                                if ($material->pivot->mapping_status !== 'verified') return true;
                            }
                            if ($unit->objectives->isEmpty()) return true;
                            foreach ($unit->objectives as $objective) {
                                if (!$objective->active || $objective->verification_status !== 'verified') return true;
                                if ($objective->indicators->isEmpty()) return true;
                                $dimensions = [];
                                foreach ($objective->indicators as $indicator) {
                                    if (!$indicator->active || $indicator->verification_status !== 'verified') return true;
                                    $dimensions[$indicator->dimension] = true;
                                }
                                if (count(array_diff(['kognitif','afektif_reflektif','perilaku_praktis'], array_keys($dimensions))) > 0) return true;
                            }
                        }
                    }
                }
            }
        }

        return false;
    }

    private function curriculumFor(Model $model): Curriculum
    {
        return match (true) {
            $model instanceof Curriculum => $model,
            $model instanceof CurriculumPhase => $model->load('curriculum')->curriculum,
            $model instanceof CurriculumSubject => $model->load('phase.curriculum')->phase->curriculum,
            $model instanceof CurriculumElement => $model->load('subject.phase.curriculum')->subject->phase->curriculum,
            $model instanceof CurriculumOutcome => $model->load('element.subject.phase.curriculum')->element->subject->phase->curriculum,
            $model instanceof CurriculumUnit => $model->load('outcome.element.subject.phase.curriculum')->outcome->element->subject->phase->curriculum,
            $model instanceof CurriculumObjective => $model->load('unit.outcome.element.subject.phase.curriculum')->unit->outcome->element->subject->phase->curriculum,
            $model instanceof CurriculumIndicator => $model->load('objective.unit.outcome.element.subject.phase.curriculum')->objective->unit->outcome->element->subject->phase->curriculum,
            default => abort(404),
        };
    }

    private function editable(Curriculum $curriculum): void
    {
        abort_if(in_array($curriculum->status, ['approved','under_review','archived'], true), 409,
            'Kurikulum yang sedang ditinjau, disetujui, atau diarsipkan terkunci. Buat versi baru untuk perubahan.');
    }

    private function admin(?User $user): void
    {
        abort_unless($user && $user->role === 'admin', 403, 'Hanya administrator kurikulum yang dapat melakukan perubahan.');
    }
}
