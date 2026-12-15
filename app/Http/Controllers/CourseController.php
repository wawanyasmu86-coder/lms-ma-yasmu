<?php

namespace App\Http\Controllers;

use App\Models\{AssessmentAttempt, Assignment, Course, CurriculumAssessment, LearningModule, LearningObjective, LearningSchedule, Material, MaterialLink, MaterialPrerequisite, Media, Student};
use App\Services\{CurriculumAccess, LearningPath};
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Fase B: halaman "Kursus saya" dan isi satu kursus untuk guru.
 * Hanya membaca data; perubahan tetap lewat menu dan endpoint yang sudah ada.
 */
final class CourseController
{
    public function __construct(private readonly CurriculumAccess $access) {}

    public function index(Request $request)
    {
        $courses = $this->access->courses($request->user())
            ->with(['subject:id,code,name', 'classroom:id,name,grade,school_year_id', 'classroom.schoolYear:id,name,active', 'teacher:id,name'])
            ->where('active', true)
            ->whereHas('classroom.schoolYear', fn ($q) => $q->where('active', true))
            ->get();

        $classIds = $courses->pluck('classroom_id')->unique();
        $students = Student::whereIn('classroom_id', $classIds)->whereHas('user', fn ($q) => $q->where('active', true))
            ->selectRaw('classroom_id, count(*) as total')->groupBy('classroom_id')->pluck('total', 'classroom_id');
        $pending = $this->pendingByClass($classIds);
        $today = now()->toDateString();
        $next = LearningSchedule::whereIn('course_id', $courses->modelKeys())->where('status', 'scheduled')
            ->where('scheduled_date', '>=', $today)->orderBy('scheduled_date')->orderBy('start_time')->get()
            ->groupBy('course_id')->map->first();

        return response()->json($courses->sortBy([fn ($a, $b) => [$a->classroom?->grade, $a->classroom?->name, $a->subject?->name]
            <=> [$b->classroom?->grade, $b->classroom?->name, $b->subject?->name]])->values()->map(fn (Course $course) => [
            'id' => $course->id,
            'name' => $course->name,
            'subject' => $course->subject?->name,
            'classroom' => $course->classroom?->name,
            'classroom_id' => $course->classroom_id,
            'grade' => $course->classroom?->grade,
            'teacher' => $course->teacher?->name,
            'students' => (int) ($students[$course->classroom_id] ?? 0),
            'pending_reviews' => (int) ($pending[$course->classroom_id] ?? 0),
            'next_meeting' => ($row = $next->get($course->id)) ? [
                'date' => $row->scheduled_date?->toDateString(), 'start' => substr((string) $row->start_time, 0, 5),
                'topic' => $row->lesson_topic,
            ] : null,
        ]));
    }

    public function show(Request $request, int $id)
    {
        $course = $this->access->courses($request->user())
            ->with(['subject:id,code,name', 'classroom:id,name,grade,school_year_id', 'teacher:id,name'])->findOrFail($id);
        $grade = $course->classroom?->grade;

        $modules = LearningModule::where('subject_id', $course->subject_id)->where('grade', $grade)
            ->orderBy('semester')->orderBy('title')->get(['id', 'title', 'semester', 'published']);
        $materials = Material::whereIn('module_id', $modules->modelKeys())->orderBy('chapter')
            ->get(['id', 'module_id', 'title', 'chapter', 'published', 'element', 'approach', 'approach_activities', 'approach_evidence']);
        $materialIds = $materials->modelKeys();
        $prerequisites = LearningPath::forMaterials($materialIds);

        $objectives = LearningObjective::whereIn('material_id', $materialIds)->where('active', true)
            ->orderBy('code')->get(['id', 'material_id', 'code', 'name'])->groupBy('material_id');
        $assignments = Assignment::where('course_id', $course->id)->orderBy('due_at')
            ->get(['id', 'material_id', 'title', 'due_at', 'published'])->groupBy('material_id');
        $assessments = CurriculumAssessment::whereNull('archived_at')->whereIn('material_id', $materialIds)
            ->where(fn ($q) => $q->where('course_id', $course->id)->orWhereNull('classroom_id'))
            ->orderBy('meeting')->orderBy('title')
            ->get(['id', 'material_id', 'classroom_id', 'type', 'title', 'meeting', 'published_at'])->groupBy('material_id');
        $schedules = LearningSchedule::where('course_id', $course->id)->orderBy('scheduled_date')->orderBy('start_time')
            ->get(['id', 'material_id', 'scheduled_date', 'start_time', 'end_time', 'lesson_topic', 'status']);
        $files = Media::whereIn('material_id', $materialIds)->selectRaw('material_id, count(*) as total')
            ->groupBy('material_id')->pluck('total', 'material_id');
        $links = MaterialLink::whereIn('material_id', $materialIds)->selectRaw('material_id, count(*) as total')
            ->groupBy('material_id')->pluck('total', 'material_id');
        $schedulesByMaterial = $schedules->whereNotNull('material_id')->groupBy('material_id');

        $chapters = fn (string $moduleId) => $materials->where('module_id', $moduleId)->values()->map(fn ($m) => [
            'id' => $m->id, 'title' => $m->title, 'chapter' => $m->chapter, 'published' => (bool) $m->published,
            'attachments' => (int) ($files[$m->id] ?? 0) + (int) ($links[$m->id] ?? 0),
            'element' => $m->element,
            'approach' => $m->approach ? ['core' => $m->approach, 'activities' => $m->approach_activities,
                'evidence' => $m->approach_evidence] : null,
            'prerequisites' => ($prerequisites->get($m->id) ?? collect())->map(fn ($p) => collect($p)->except('summary'))->values(),
            'objectives' => ($objectives->get($m->id) ?? collect())->map->only(['id', 'code', 'name'])->values(),
            'assignments' => ($assignments->get($m->id) ?? collect())->map(fn ($a) => [
                'id' => $a->id, 'title' => $a->title, 'due_at' => $a->due_at, 'published' => (bool) $a->published])->values(),
            'assessments' => ($assessments->get($m->id) ?? collect())->map(fn ($a) => [
                'id' => $a->id, 'title' => $a->title, 'type' => $a->type, 'meeting' => $a->meeting,
                'published' => $a->published_at !== null, 'all_classes' => $a->classroom_id === null])->values(),
            'meetings' => ($schedulesByMaterial->get($m->id) ?? collect())->map(fn ($s) => $this->meeting($s))->values(),
        ]);

        $students = Student::with('user:id,name,active')->where('classroom_id', $course->classroom_id)->get()
            ->filter(fn ($s) => $s->user?->active)->sortBy(fn ($s) => $s->user->name)->values()
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->user->name, 'nis' => $s->nis]);

        return response()->json([
            'course' => [
                'id' => $course->id, 'name' => $course->name, 'subject' => $course->subject?->name,
                'classroom' => $course->classroom?->name, 'classroom_id' => $course->classroom_id, 'grade' => $grade,
                'teacher' => $course->teacher?->name,
                'progression' => $course->progression ?? 'guru', 'kkm' => (int) ($course->kkm ?? 75),
                'pending_reviews' => (int) ($this->pendingByClass(collect([$course->classroom_id]))[$course->classroom_id] ?? 0),
            ],
            'semesters' => $modules->groupBy('semester')->sortKeys()->map(fn (Collection $rows, $semester) => [
                'semester' => (int) $semester,
                'modules' => $rows->map(fn ($module) => [
                    'id' => $module->id, 'title' => $module->title, 'published' => (bool) $module->published,
                    'chapters' => $chapters($module->id),
                ])->values(),
            ])->values(),
            'meetings' => $schedules->map(fn ($s) => $this->meeting($s))->values(),
            'students' => $students,
            'subject_materials' => $this->subjectMaterials($course->subject_id),
        ]);
    }

    /** Semua bab dalam mapel yang sama (semua kelas), untuk memilih prasyarat. */
    private function subjectMaterials(?int $subjectId): Collection
    {
        return Material::join('modules', 'modules.id', '=', 'materials.module_id')
            ->when($subjectId, fn ($q) => $q->where('modules.subject_id', $subjectId))
            ->orderBy('modules.grade')->orderBy('materials.chapter')
            ->get(['materials.id', 'materials.title', 'materials.chapter', 'modules.grade'])
            ->map(fn ($m) => ['id' => $m->id, 'title' => $m->title, 'chapter' => $m->chapter, 'grade' => $m->grade]);
    }

    /** Guru menambah atau mengubah prasyarat sebuah bab di kursusnya (berlaku untuk semua kelas pada tingkat itu). */
    public function savePrerequisite(Request $request, int $id)
    {
        $course = $this->access->courses($request->user())->with('classroom:id,grade')->findOrFail($id);
        $data = $request->validate([
            'material_id' => 'required|uuid', 'prerequisite_id' => 'required|uuid|different:material_id',
            'strength' => 'required|in:'.implode(',', MaterialPrerequisite::STRENGTHS), 'reason' => 'nullable|string|max:1000',
        ]);
        $this->courseMaterials($course)->findOrFail($data['material_id']);
        abort_unless($this->subjectMaterials($course->subject_id)->contains('id', $data['prerequisite_id']), 422,
            'Bab prasyarat harus dari mapel yang sama.');
        $row = MaterialPrerequisite::updateOrCreate(
            ['material_id' => $data['material_id'], 'prerequisite_id' => $data['prerequisite_id']],
            ['strength' => $data['strength'], 'reason' => $data['reason'] ?? null]);
        return response()->json(LearningPath::forMaterials([$data['material_id']])->get($data['material_id'])
            ->map(fn ($p) => collect($p)->except('summary'))->values(), $row->wasRecentlyCreated ? 201 : 200);
    }

    public function deletePrerequisite(Request $request, int $id, string $prerequisiteId)
    {
        $course = $this->access->courses($request->user())->with('classroom:id,grade')->findOrFail($id);
        $row = MaterialPrerequisite::whereIn('material_id', $this->courseMaterials($course)->select('materials.id'))
            ->findOrFail($prerequisiteId);
        $row->delete();
        return response()->noContent();
    }

    private function courseMaterials(Course $course)
    {
        return Material::whereIn('module_id', LearningModule::where('subject_id', $course->subject_id)
            ->where('grade', $course->classroom?->grade)->select('id'));
    }

    private function meeting(LearningSchedule $s): array
    {
        return ['id' => $s->id, 'material_id' => $s->material_id, 'date' => $s->scheduled_date?->toDateString(),
            'start' => substr((string) $s->start_time, 0, 5), 'end' => substr((string) $s->end_time, 0, 5),
            'topic' => $s->lesson_topic, 'status' => $s->status];
    }

    /** Jumlah jawaban asesmen yang menunggu dinilai, per kelas. */
    private function pendingByClass(Collection $classIds): Collection
    {
        if ($classIds->isEmpty()) return collect();
        return AssessmentAttempt::query()->join('students', 'students.id', '=', 'assessment_attempts.student_id')
            ->whereIn('students.classroom_id', $classIds)->where('assessment_attempts.result->status', 'belum_dinilai')
            ->selectRaw('students.classroom_id as classroom_id, count(*) as total')->groupBy('students.classroom_id')
            ->pluck('total', 'classroom_id');
    }
}
