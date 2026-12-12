<?php

namespace App\Services;

use App\Models\{Assignment, Course, LearningModule, Material, Score, Student, Subject, Submission};
use Illuminate\Support\Facades\DB;

/**
 * Alur mandiri (akselerasi): pada kursus dengan progression = "mandiri", pekan/bab pertama terbuka,
 * dan bab berikutnya terbuka otomatis begitu bab sebelumnya tuntas. Bab tuntas bila:
 *  - guru menandai selesai (student_material_completions), atau
 *  - semua tugas terbit di bab itu sudah dinilai dengan nilai >= KKM kursus (bab tanpa tugas: peserta menandai selesai dipelajari).
 */
final class CourseProgression
{
    /** Cache per permintaan (proses PHP-FPM baru untuk tiap permintaan). */
    private static array $memo = [];

    /** Kursus mandiri yang aktif di kelas siswa. */
    public function courses(Student $student)
    {
        if (!Subject::ready() || !\Illuminate\Support\Facades\Schema::hasColumn('courses', 'progression')) return collect();
        return Course::where('classroom_id', $student->classroom_id)->where('active', true)
            ->where('progression', 'mandiri')->get();
    }

    /** Materi terbit milik kursus, berurutan menurut semester lalu bab. */
    public function orderedMaterials(Student $student, Course $course)
    {
        $grade = $student->classroom?->grade;
        return Material::where('materials.published', true)
            ->join('modules as pm', 'pm.id', '=', 'materials.module_id')
            ->where('pm.published', true)->whereNull('pm.deleted_at')->where('pm.grade', $grade)
            ->where('pm.subject_id', $course->subject_id)
            ->orderBy('pm.semester')->orderBy('materials.chapter')->orderBy('materials.title')
            ->get(['materials.id', 'materials.title', 'materials.chapter']);
    }

    /**
     * Status setiap bab kursus mandiri untuk siswa: [material_id => ['open'=>bool,'done'=>bool,'tasks'=>int,'passed'=>int]].
     */
    public function status(Student $student, Course $course): array
    {
        $key = $student->id.':'.$course->id;
        if (isset(self::$memo[$key])) return self::$memo[$key];

        $materials = $this->orderedMaterials($student, $course);
        $ids = $materials->pluck('id');
        $tasks = Assignment::where('published', true)->whereIn('material_id', $ids)
            ->where(fn ($q) => $q->whereNull('classroom_id')->orWhere('classroom_id', $student->classroom_id))
            ->get(['id', 'material_id'])->groupBy('material_id');
        $submissions = Submission::where('student_id', $student->id)
            ->whereIn('assignment_id', $tasks->flatten()->pluck('id'))->orderByDesc('created_at')->get(['id', 'assignment_id'])
            ->groupBy('assignment_id')->map(fn ($rows) => $rows->first()->id);
        $scores = Score::where('student_id', $student->id)->whereIn('submission_id', $submissions->values())
            ->pluck('value', 'submission_id');
        $marked = DB::table('student_material_completions')->where('student_id', $student->id)
            ->whereIn('material_id', $ids)->whereNotNull('completed_at')->pluck('material_id')->flip();

        $status = [];
        $open = true; // bab pertama selalu terbuka
        foreach ($materials as $material) {
            $list = $tasks->get($material->id) ?? collect();
            $passed = $list->filter(function ($task) use ($submissions, $scores, $course) {
                $submission = $submissions->get($task->id);
                return $submission && $scores->has($submission) && (int) $scores->get($submission) >= (int) $course->kkm;
            })->count();
            // Pekan tanpa tugas: tuntas setelah peserta menandai "Selesai dipelajari" (atau guru menandainya).
            $done = $marked->has($material->id) || ($list->isNotEmpty() && $passed === $list->count());
            $status[$material->id] = ['open' => $open, 'done' => $done, 'tasks' => $list->count(), 'passed' => $passed];
            $open = $open && $done; // bab berikutnya terbuka hanya bila bab ini tuntas
        }
        return self::$memo[$key] = $status;
    }

    /** Semua materi yang terbuka lewat alur mandiri untuk siswa ini. */
    /** Semua materi milik kursus mandiri (dibuka berurutan, bukan lewat tugas). */
    public function gatedMaterialIds(Student $student): array
    {
        $ids = [];
        foreach ($this->courses($student) as $course) $ids = array_merge($ids, array_keys($this->status($student, $course)));
        return $ids;
    }

    public static function forget(): void { self::$memo = []; }

    public function unlockedMaterialIds(Student $student): array
    {
        $ids = [];
        foreach ($this->courses($student) as $course) {
            foreach ($this->status($student, $course) as $id => $row) if ($row['open']) $ids[] = $id;
        }
        return $ids;
    }
}
