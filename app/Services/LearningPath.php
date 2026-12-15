<?php

namespace App\Services;

use App\Models\{Material, MaterialPrerequisite, Student};
use Illuminate\Support\Collection;

/** Prasyarat bab untuk kotak "Ingat kembali" (siswa) dan panel kursus guru. */
final class LearningPath
{
    /** @return Collection<int, array> prasyarat per material_id */
    public static function forMaterials(array $materialIds): Collection
    {
        if (!$materialIds) return collect();
        return MaterialPrerequisite::whereIn('material_id', $materialIds)
            ->whereHas('prerequisite')
            ->with(['prerequisite:id,module_id,title,chapter,summary', 'prerequisite.module:id,grade,semester'])
            ->get()
            ->sortBy(fn ($p) => sprintf('%d %02d %03d', $p->strength === 'wajib' ? 0 : 1,
                $p->prerequisite->module?->grade ?? 0, $p->prerequisite->chapter))
            ->groupBy('material_id')
            ->map(fn ($rows) => $rows->map(fn ($p) => [
                'id' => $p->id,
                'material_id' => $p->prerequisite_id,
                'title' => $p->prerequisite->title,
                'grade' => $p->prerequisite->module?->grade,
                'chapter' => $p->prerequisite->chapter,
                'strength' => $p->strength,
                'reason' => $p->reason,
                'summary' => $p->prerequisite->summary,
            ])->values());
    }

    /** Prasyarat sebuah bab untuk siswa; "open" berarti bab itu bisa dibuka siswa di portal. */
    public static function forStudent(Material $material, ?Student $student): Collection
    {
        $rows = self::forMaterials([$material->id])->get($material->id, collect());
        if (!$student || $rows->isEmpty()) return $rows;
        $open = app(StudentCatalog::class)->materials($student)
            ->whereIn('materials.id', $rows->pluck('material_id'))->pluck('materials.id')->flip();
        return $rows->map(fn ($r) => $r + ['open' => isset($open[$r['material_id']])]);
    }
}
