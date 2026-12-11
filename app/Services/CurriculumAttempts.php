<?php

namespace App\Services;

use App\Models\{AssessmentAttempt, AssessmentPublish, CurriculumAssessment, LearningModule, LearningObjective, Material, ObjectiveCompletion, Student};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class CurriculumAttempts
{
    public function complete(Student $student, string $id): void
    {
        $tp = LearningObjective::find($id);
        if (!$tp || !$this->gradeMatches($student,$tp->material_id)) $this->invalid('TP tidak tersedia untuk kelas siswa.');
        ObjectiveCompletion::firstOrCreate(['student_id'=>$student->id,'objective_id'=>$id]);
    }

    public function gradeMatches(Student $student, string $materialId): bool
    {
        return Material::withTrashed()->whereKey($materialId)->whereIn('module_id',LearningModule::withTrashed()
            ->where('grade',$student->classroom->grade)->select('id'))->exists();
    }

    public function record(Student $student, string $id, array $data, string $source, ?int $recordedBy = null): AssessmentAttempt
    {
        $publication = null;
        if (!empty($data['assessment_publish_id'])) {
            $publication = AssessmentPublish::availableForStudent($student)->whereKey($data['assessment_publish_id'])
                ->where('assessment_id',$data['assessment_id'])->first();
            if (!$publication) $this->invalid('Asesmen sudah ditutup, belum dimulai, atau tidak ditujukan untuk akun ini.');
        } else {
            $publication = AssessmentPublish::availableForStudent($student)->where('assessment_id',$data['assessment_id'])->first();
            if (AssessmentPublish::where('assessment_id',$data['assessment_id'])->exists() && !$publication) {
                $this->invalid('Asesmen tidak tersedia untuk kelas siswa.');
            }
        }
        $assessment = CurriculumAssessment::whereNotNull('published_at')->find($data['assessment_id']);
        if (!$assessment || !$this->gradeMatches($student,$assessment->material_id)
            || ($assessment->target_student_id !== null && (int) $assessment->target_student_id !== (int) $student->id)
            || (!$publication && $assessment->classroom_id !== null && (int) $assessment->classroom_id !== (int) $student->classroom_id)) {
            $this->invalid('Asesmen tidak tersedia untuk kelas siswa.');
        }
        if ($source === 'sinkron' && !app(StudentCatalog::class)->materialIsAccessible($student,$assessment->material_id)) {
            $this->invalid('Materi asesmen belum ditetapkan atau belum mendapat hak akselerasi.');
        }
        $answers = $this->answers($assessment->definition,$data['answers']);
        $existing = AssessmentAttempt::find($id);
        if ($existing) {
            if ((int) $existing->student_id !== (int) $student->id || $existing->assessment_id !== $assessment->id
                || $existing->answers != $answers) abort(409,'ID pengiriman sudah dipakai untuk hasil berbeda.');
            return $existing;
        }
        if ($assessment->type === 'sumatif') {
            $objectiveIds = array_column($assessment->definition['objectives'],'id');
            if ($source === 'impor') {
                $reported = $data['completed_objectives'] ?? [];
                if (array_diff($objectiveIds,$reported)) $this->invalid('Daftar penyelesaian TP pada hasil sumatif belum lengkap.');
                foreach ($objectiveIds as $objectiveId) $this->complete($student,$objectiveId);
            }
            $count = ObjectiveCompletion::where('student_id',$student->id)->whereIn('objective_id',$objectiveIds)->count();
            if ($count !== count($objectiveIds)) $this->invalid('Selesaikan seluruh TP yang disyaratkan sebelum sumatif.');
        }
        $year = $student->classroom->schoolYear;
        $cohort = (int) substr($year->starts_on,0,4) - ((int) $student->classroom->grade - 10);
        $finished = !empty($data['finished_at']) ? Carbon::parse($data['finished_at'])->timezone(config('app.timezone')) : now();
        if ($finished->greaterThan(now())) $finished = now();
        $result = AssessmentScoring::score($assessment->definition,$answers,[]);
        $attempt = AssessmentAttempt::create([
            'id'=>$id,'student_id'=>$student->id,'assessment_id'=>$assessment->id,
            'assessment_publish_id'=>$publication?->id,
            'answers'=>$answers,'manual_marks'=>[],'result'=>$result,
            'source'=>$source,'school_year'=>$year->name,'cohort_id'=>$cohort,'cohort_name'=>'Angkatan '.$cohort,
            'class_id'=>$student->classroom_id,'class_name'=>$student->classroom->name,'finished_at'=>$finished,
            'web_published_at'=>$publication?->auto_score && ($result['status'] ?? null) !== 'belum_dinilai' ? now() : null,
        ]);
        app(LearningProfileRecorder::class)->assessment($attempt,$recordedBy);
        $status = $attempt->result['status'] ?? null;
        Log::info('assessment.attempt.recorded',['student_id'=>$student->id,'teacher_id'=>$student->classroom->teacher_id,
            'classroom_id'=>$student->classroom_id,'assessment_id'=>$assessment->id,'attempt_id'=>$attempt->id,
            'source'=>$source,'status'=>$status,'status_code'=>201]);
        if ($status === 'belum_dinilai') {
            Log::info('assessment.review_queue.available',['teacher_id'=>$student->classroom->teacher_id,
                'student_id'=>$student->id,'classroom_id'=>$student->classroom_id,'assessment_id'=>$assessment->id,
                'attempt_id'=>$attempt->id,'status'=>$status,'source'=>$source,'status_code'=>201]);
        }
        return $attempt;
    }

    public function answers(array $definition, array $answers, bool $partial = false): array
    {
        $clean = [];
        foreach ($definition['questions'] as $q) {
            if ($partial && !array_key_exists($q['id'],$answers)) continue;
            $value = $answers[$q['id']] ?? null;
            $valid = match ($q['type']) {
                'multiple'=>is_int($value) && isset($q['options'][$value]),
                'boolean'=>is_bool($value),
                'short','essay'=>is_string($value) && ($partial || trim($value) !== '') && mb_strlen($value) <= 5000,
                'match'=>is_array($value) && array_is_list($value) && count($value) === count($q['left'])
                    && collect($value)->every(fn ($index)=>($partial && $index === null) || (is_int($index) && isset($q['right'][$index]))),
            };
            if (!$valid) $this->invalid('Jawaban belum lengkap atau jenis jawaban tidak sesuai.');
            $clean[$q['id']] = $value;
        }
        if (count($clean) !== count($answers)) $this->invalid('Soal pada berkas hasil tidak cocok dengan versi asesmen.');
        return $clean;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['assessment'=>$message]);
    }
}
