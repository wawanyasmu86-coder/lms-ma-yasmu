<?php

namespace App\Services;

use App\Models\{AssessmentAttempt, CurriculumAssessment, NoncognitiveProfile, Student, StudentLearningEvidence};

final class LearningProfileRecorder
{
    public function selfReport(Student $student, NoncognitiveProfile $profile): StudentLearningEvidence
    {
        return StudentLearningEvidence::updateOrCreate(
            ['source_profile_id' => $profile->id],
            [
                'student_id' => $student->id,
                'classroom_id' => $student->classroom_id,
                'recorded_by' => $student->user_id,
                'source_type' => 'student_self_report',
                'domain' => 'non_academic',
                'dimension' => 'learning_context_profile',
                'value' => $profile->responses,
                'observed_at' => $profile->created_at ?? now(),
                'notes' => null,
            ],
        );
    }

    public function assessment(AssessmentAttempt $attempt, ?int $recordedBy = null): ?StudentLearningEvidence
    {
        $assessment = CurriculumAssessment::find($attempt->assessment_id);
        if (!$assessment) return null;
        $student = Student::findOrFail($attempt->student_id);
        $result = $attempt->result;
        $result['items'] = collect($assessment->definition['questions'] ?? [])->map(function ($question) use ($result) {
            $earned = $result['questions'][$question['id']] ?? null;
            return [
                'id'=>$question['id'],'type'=>$question['type'],'prompt'=>$question['prompt'],
                'objective_id'=>$question['objective_id'],'indicator_id'=>$question['indicator_id'] ?? null,
                'earned'=>$earned,'maximum'=>(float) $question['weight'],
            ];
        })->values()->all();

        return StudentLearningEvidence::updateOrCreate(
            ['source_assessment_attempt_id' => $attempt->id],
            [
                'student_id' => $student->id,
                'classroom_id' => $attempt->class_id,
                'recorded_by' => $recordedBy ?? ($attempt->teacher_id ?: $student->user_id),
                'source_type' => $assessment->type === 'diagnostik' ? 'diagnostic_assessment' : 'assessment_result',
                'domain' => 'academic',
                'dimension' => 'competency_assessment',
                'value' => [
                    'assessment_id' => $assessment->id,
                    'assessment_title' => $assessment->title,
                    'assessment_type' => $assessment->type,
                    'result_source' => $attempt->source,
                    'result' => $result,
                ],
                'observed_at' => $attempt->finished_at,
                'notes' => null,
            ],
        );
    }
}
