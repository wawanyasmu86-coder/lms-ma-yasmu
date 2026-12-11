<?php

namespace App\Http\Controllers;

use App\Models\CurriculumAssessment;
use App\Services\{CurriculumAccess, SchoolIdentity};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

final class DiagnosticPackage
{
    public function prepare(Request $request, CurriculumAccess $access, string $id)
    {
        $assessment = $access->assessments($request->user())->findOrFail($id);
        abort_unless($assessment->published_at && !$assessment->archived_at,404);
        return response()->json([
            'package'=>$this->package($assessment),
            'path'=>$assessment->type !== 'diagnostik' || config('school.hosted_web') ? null : URL::temporarySignedRoute('diagnostic.package', now()->addMinutes(20), ['id'=>$id], absolute:false),
        ])->header('Cache-Control','no-store');
    }

    public function download(string $id)
    {
        $assessment = CurriculumAssessment::findOrFail($id);
        $this->available($assessment);
        return response()->json(array_replace($this->package($assessment),['format'=>'akidah-diagnostik-v1']))
            ->header('Content-Disposition','attachment; filename="diagnosa-'.$id.'.json"')
            ->header('Cache-Control','no-store');
    }

    private function available(CurriculumAssessment $assessment): void
    {
        abort_unless($assessment->type === 'diagnostik' && $assessment->published_at && !$assessment->archived_at,404);
    }

    private function package(CurriculumAssessment $assessment): array
    {
        return ['format'=>'akidah-asesmen-v1','school'=>SchoolIdentity::id(),
            'assessment'=>$assessment->only(['id','title','type','material_id','classroom_id','target_student_id','meeting','published_at','definition'])];
    }
}
