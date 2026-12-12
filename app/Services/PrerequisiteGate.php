<?php

namespace App\Services;

use App\Models\{AssessmentAttempt, AssessmentPublish, CurriculumAssessment, Student};

/**
 * Asesmen awal (diagnostik) sebagai prasyarat materi.
 *
 * Bila guru menerbitkan asesmen diagnostik untuk sebuah materi, siswa harus mengerjakannya lebih dulu
 * sebelum membuka isi materi, tugas, dan asesmen lain di materi itu. Asesmen diagnostik tidak dinilai
 * lulus/tidak: cukup dikumpulkan. Kursus beralur mandiri (mis. Pedagogik) tidak memakai aturan ini.
 */
final class PrerequisiteGate
{
    private static array $memo = [];

    public function __construct(private readonly StudentCatalog $catalog) {}

    public static function forget(): void
    {
        self::$memo = [];
    }

    /** Materi yang masih menunggu asesmen awal: [material_id => ['id'=>assessment_id,'title'=>...]]. */
    public function pending(Student $student): array
    {
        return self::$memo[$student->id] ??= $this->compute($student);
    }

    public function blocks(Student $student, ?string $materialId): ?array
    {
        return $materialId ? ($this->pending($student)[$materialId] ?? null) : null;
    }

    private function compute(Student $student): array
    {
        $gated = app(CourseProgression::class)->gatedMaterialIds($student);
        $done = AssessmentAttempt::where('student_id', $student->id)->select('assessment_id');
        $rows = CurriculumAssessment::where('type', 'diagnostik')->whereNull('archived_at')
            ->whereIn('material_id', $this->catalog->materials($student)->select('materials.id'))
            ->whereNotIn('id', $done)
            ->when($gated, fn ($q) => $q->whereNotIn('material_id', $gated))
            ->where(fn ($query) => $query
                ->whereHas('publications', fn ($q) => $q->whereIn('id', AssessmentPublish::availableForStudent($student)->select('id')))
                ->orWhere(fn ($legacy) => $legacy->whereDoesntHave('publications')->whereNotNull('published_at')
                    ->where(fn ($q) => $q->whereNull('classroom_id')->orWhere('classroom_id', $student->classroom_id))
                    ->where(fn ($q) => $q->whereNull('target_student_id')->orWhere('target_student_id', $student->id))))
            ->orderBy('created_at')->get(['id', 'title', 'material_id']);

        $pending = [];
        foreach ($rows as $row) $pending[$row->material_id] ??= ['id' => $row->id, 'title' => $row->title];
        return $pending;
    }
}
