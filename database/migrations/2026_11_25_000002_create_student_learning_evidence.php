<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_learning_evidence', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source_type', 32)->index();
            $table->string('domain', 24)->index();
            $table->string('dimension', 64)->index();
            $table->json('value');
            $table->text('notes')->nullable();
            $table->timestamp('observed_at')->index();
            $table->foreignUuid('source_assessment_attempt_id')->nullable()->unique()
                ->constrained('assessment_attempts')->nullOnDelete();
            $table->foreignUuid('source_profile_id')->nullable()->unique()
                ->constrained('noncognitive_profiles')->nullOnDelete();
            $table->timestamps();
            $table->index(['student_id', 'domain', 'observed_at']);
            $table->index(['classroom_id', 'observed_at']);
        });

        DB::table('noncognitive_profiles')->orderBy('id')->chunkById(500, function ($profiles): void {
            $students = DB::table('students')->whereIn('id', $profiles->pluck('student_id'))
                ->get(['id', 'user_id', 'classroom_id'])->keyBy('id');
            foreach ($profiles as $profile) {
                $student = $students->get($profile->student_id);
                DB::table('student_learning_evidence')->insert([
                    'id' => (string) Str::uuid(),
                    'student_id' => $profile->student_id,
                    'classroom_id' => $student?->classroom_id,
                    'recorded_by' => $student?->user_id,
                    'source_type' => 'student_self_report',
                    'domain' => 'non_academic',
                    'dimension' => 'learning_context_profile',
                    'value' => json_encode(json_decode($profile->responses, true, 512, JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR),
                    'notes' => null,
                    'observed_at' => $profile->created_at,
                    'source_profile_id' => $profile->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        DB::table('assessment_attempts as attempt')
            ->join('curriculum_assessments as assessment', 'assessment.id', '=', 'attempt.assessment_id')
            ->join('students', 'students.id', '=', 'attempt.student_id')
            ->select('attempt.id as attempt_id', 'attempt.student_id', 'students.user_id', 'attempt.class_id',
                'attempt.teacher_id', 'attempt.finished_at', 'attempt.result', 'attempt.source', 'assessment.id as assessment_id',
                'assessment.type as assessment_type', 'assessment.title', 'assessment.definition')
            ->orderBy('attempt.id')
            ->chunkById(500, function ($attempts): void {
                foreach ($attempts as $attempt) {
                    $result = json_decode($attempt->result, true, 512, JSON_THROW_ON_ERROR);
                    $definition = json_decode($attempt->definition, true, 512, JSON_THROW_ON_ERROR);
                    $result['items'] = array_map(static function ($question) use ($result) {
                        return [
                            'id'=>$question['id'],'type'=>$question['type'],'prompt'=>$question['prompt'],
                            'objective_id'=>$question['objective_id'],'indicator_id'=>$question['indicator_id'] ?? null,
                            'earned'=>$result['questions'][$question['id']] ?? null,'maximum'=>(float) $question['weight'],
                        ];
                    }, $definition['questions'] ?? []);
                    DB::table('student_learning_evidence')->insert([
                        'id' => (string) Str::uuid(),
                        'student_id' => $attempt->student_id,
                        'classroom_id' => $attempt->class_id,
                        'recorded_by' => $attempt->teacher_id ?: ($attempt->source === 'sinkron' ? $attempt->user_id : null),
                        'source_type' => $attempt->assessment_type === 'diagnostik' ? 'diagnostic_assessment' : 'assessment_result',
                        'domain' => 'academic',
                        'dimension' => 'competency_assessment',
                        'value' => json_encode([
                            'assessment_id' => $attempt->assessment_id,
                            'assessment_title' => $attempt->title,
                            'assessment_type' => $attempt->assessment_type,
                            'result_source' => $attempt->source,
                            'result' => $result,
                        ], JSON_THROW_ON_ERROR),
                        'notes' => null,
                        'observed_at' => $attempt->finished_at,
                        'source_assessment_attempt_id' => $attempt->attempt_id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }, 'attempt.id', 'attempt_id');
    }

    public function down(): void
    {
        Schema::dropIfExists('student_learning_evidence');
    }
};
