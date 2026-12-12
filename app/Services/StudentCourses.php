<?php

namespace App\Services;

use App\Models\{AssessmentAttempt, AssessmentPublish, Course, LearningModule, LearningObjective, LearningSchedule, ObjectiveCompletion, Score, Student, Subject, Submission};
use Illuminate\Support\Collection;

/** Kursus (mapel di kelas) dari sudut pandang siswa: daftar "Mapel saya" dan isi satu kursus. */
final class StudentCourses
{
    public function __construct(private readonly StudentCatalog $catalog) {}

    /** Kursus aktif di kelas siswa. */
    public function forStudent(Student $student): Collection
    {
        if (!Subject::ready()) return collect();
        return Course::with(['subject', 'teacher:id,name', 'classroom:id,name'])
            ->where('classroom_id', $student->classroom_id)->where('active', true)
            ->whereHas('subject', fn ($q) => $q->where('active', true))->get()
            ->sortBy(fn ($course) => sprintf('%05d %s', $course->subject->sort_order ?? 0, $course->subject->name))->values();
    }

    public function find(Student $student, int $id): Course
    {
        return $this->forStudent($student)->firstWhere('id', $id) ?? abort(404, 'Kursus tidak ditemukan.');
    }

    /** Materi yang boleh dibuka siswa, khusus mapel kursus ini. */
    public function materials(Student $student, Course $course)
    {
        $default = Subject::defaultId();
        $modules = LearningModule::where(fn ($q) => $q->where('subject_id', $course->subject_id)
            ->when($default === (int) $course->subject_id, fn ($q) => $q->orWhereNull('subject_id')))->select('id');
        return $this->catalog->materials($student)->whereIn('materials.module_id', $modules);
    }

    /** Ringkasan untuk kartu di beranda. */
    public function cards(Student $student): Collection
    {
        return $this->forStudent($student)->map(function (Course $course) use ($student) {
            $detail = $this->detail($student, $course);
            return [
                'id' => $course->id,
                'subject' => $course->subject->name,
                'teacher' => $course->teacher?->name ?? 'Guru belum ditentukan',
                'materials' => $detail['totals']['materials'],
                'pending_tasks' => $detail['totals']['pending_tasks'],
                'new_assessments' => $detail['totals']['new_assessments'],
                'progress' => $detail['totals']['progress'],
                'self_paced' => $detail['self_paced'],
            ];
        });
    }

    /** Isi kursus: Semester → Modul → Bab dengan TP, tugas, dan asesmen. */
    public function detail(Student $student, Course $course): array
    {
        $selfPaced = ($course->progression ?? 'guru') === 'mandiri';
        $flow = $selfPaced ? app(CourseProgression::class)->status($student, $course) : [];
        // Kursus mandiri: tampilkan semua bab (yang belum terbuka diberi gembok) agar siswa melihat susunan pekan.
        $materials = ($selfPaced
            ? \App\Models\Material::whereIn('id', array_keys($flow))
            : $this->materials($student, $course))->with('module:id,title,semester')
            ->orderBy('chapter')->get(['materials.id', 'materials.title', 'materials.chapter', 'materials.module_id']);
        $materialIds = $materials->modelKeys();

        $objectives = LearningObjective::whereIn('material_id', $materialIds)->where('active', true)
            ->orderBy('code')->get(['id', 'material_id', 'code', 'name'])->groupBy('material_id');
        $done = ObjectiveCompletion::where('student_id', $student->id)
            ->whereIn('objective_id', $objectives->flatten()->pluck('id'))->pluck('objective_id')->flip();

        $assignments = $this->catalog->assignments($student)->whereIn('material_id', $materialIds)
            ->orderBy('created_at')->get(['id', 'material_id', 'title', 'due_at']);
        $submissions = Submission::where('student_id', $student->id)->whereIn('assignment_id', $assignments->modelKeys())
            ->orderByDesc('created_at')->get()->groupBy('assignment_id')->map(fn ($rows) => $rows->first());
        $scored = Score::where('student_id', $student->id)->whereIn('submission_id', $submissions->pluck('id'))
            ->pluck('value', 'submission_id');

        $publications = AssessmentPublish::availableForStudent($student)->with('assessment:id,title,type,material_id')
            ->whereHas('assessment', fn ($q) => $q->whereNull('archived_at')->whereIn('material_id', $materialIds))->get();
        $attempted = AssessmentAttempt::where('student_id', $student->id)
            ->whereIn('assessment_publish_id', $publications->modelKeys())->pluck('assessment_publish_id')->flip();

        $taskStatus = function ($assignment) use ($submissions, $scored, $course) {
            $submission = $submissions->get($assignment->id);
            if (!$submission) return 'Belum dikirim';
            if (!$scored->has($submission->id)) return 'Menunggu penilaian';
            $value = (int) $scored->get($submission->id);
            return ($course->progression ?? 'guru') === 'mandiri'
                ? ($value >= (int) $course->kkm ? "Nilai $value · tuntas" : "Nilai $value · di bawah KKM {$course->kkm}, perbaiki jawabanmu")
                : 'Sudah dinilai';
        };

        // Kursus reguler (siswa MA): asesmen awal (diagnostik) materi wajib dikerjakan sebelum isi materi terbuka.
        $prerequisites = $selfPaced ? [] : app(PrerequisiteGate::class)->pending($student);

        $chapters = $materials->map(fn ($material) => [
            'id' => $material->id,
            'title' => $material->title,
            'chapter' => $material->chapter,
            'module_id' => $material->module_id,
            'locked' => $selfPaced && !($flow[$material->id]['open'] ?? false),
            'done' => $selfPaced && ($flow[$material->id]['done'] ?? false),
            'prerequisite' => $prerequisites[$material->id] ?? null,
            'objectives' => ($objectives->get($material->id) ?? collect())->map(fn ($tp) => [
                'code' => $tp->code, 'name' => $tp->name, 'done' => $done->has($tp->id)])->values(),
            'tasks' => $assignments->where('material_id', $material->id)->map(fn ($a) => [
                'title' => $a->title, 'due_at' => $a->due_at, 'status' => $taskStatus($a)])->values(),
            'assessments' => $publications->filter(fn ($p) => $p->assessment->material_id === $material->id
                    && $p->assessment_id !== ($prerequisites[$material->id]['id'] ?? null))
                ->map(fn ($p) => ['id' => $p->assessment_id, 'title' => $p->assessment->title, 'type' => $p->assessment->type,
                    'due_date' => $p->due_date, 'done' => $attempted->has($p->id)])->values(),
        ]);

        $modules = $materials->pluck('module')->filter()->unique('id')
            ->sortBy(fn ($m) => sprintf('%02d %s', $m->semester, $m->title))
            ->map(fn ($module) => [
                'title' => $module->title,
                'semester' => $module->semester,
                'chapters' => $chapters->where('module_id', $module->id)->values(),
            ])->values();

        $tpTotal = $chapters->sum(fn ($c) => $c['objectives']->count());
        $tpDone = $chapters->sum(fn ($c) => $c['objectives']->where('done', true)->count());

        $today = now(ScheduleClock::TIMEZONE)->toDateString();
        $schedules = LearningSchedule::where('classroom_id', $student->classroom_id)->where('status', 'scheduled')
            ->whereDate('scheduled_date', '>=', $today)
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('learning_schedules', 'course_id'),
                fn ($q) => $q->where(fn ($q) => $q->where('course_id', $course->id)->orWhereNull('course_id')))
            ->orderBy('scheduled_date')->orderBy('start_time')->limit(3)
            ->get(['id', 'scheduled_date', 'start_time', 'end_time', 'lesson_topic', 'room']);

        return [
            'modules' => $modules,
            'schedules' => $schedules,
            'self_paced' => $selfPaced,
            'current' => $modules->flatMap(fn ($m) => $m['chapters'])->first(fn ($c) => !$c['locked'] && !$c['done'])['id']
                ?? $modules->flatMap(fn ($m) => $m['chapters'])->first()['id'] ?? null,
            'kkm' => (int) ($course->kkm ?? 75),
            'totals' => [
                'materials' => $chapters->where('locked', false)->count(),
                'chapters_done' => $chapters->where('done', true)->count(),
                'chapters' => $chapters->count(),
                'objectives' => $tpTotal,
                'objectives_done' => $tpDone,
                'progress' => $selfPaced
                    ? ($chapters->count() ? (int) round($chapters->where('done', true)->count() * 100 / $chapters->count()) : 0)
                    : ($tpTotal ? (int) round($tpDone * 100 / $tpTotal) : 0),
                'pending_tasks' => $chapters->sum(fn ($c) => $c['tasks']->where('status', 'Belum dikirim')->count()),
                'new_assessments' => $chapters->sum(fn ($c) => $c['assessments']->where('done', false)->count()),
            ],
        ];
    }
}
