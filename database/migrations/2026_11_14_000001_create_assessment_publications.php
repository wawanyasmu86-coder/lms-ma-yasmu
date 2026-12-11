<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_publish', function (Blueprint $table) {
            $table->id();
            $table->uuid('batch_id')->index();
            $table->foreignUuid('assessment_id')->constrained('curriculum_assessments')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classrooms')->restrictOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->cascadeOnDelete();
            $table->timestamp('publish_date');
            $table->timestamp('due_date')->nullable();
            $table->string('status', 20)->default('draft');
            $table->boolean('auto_score')->default(false);
            $table->index(['assessment_id', 'status']);
            $table->index(['class_id', 'status']);
            $table->timestamps();
        });

        Schema::create('assessment_publication_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_publish_id')->constrained('assessment_publish')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->timestamp('opened_at');
            $table->timestamps();
            $table->unique(['assessment_publish_id', 'student_id']);
        });

        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->foreignId('assessment_publish_id')->nullable()
                ->constrained('assessment_publish')->nullOnDelete();
        });

        DB::transaction(function () {
            DB::table('curriculum_assessments')->whereNotNull('published_at')->whereNull('archived_at')
                ->orderBy('id')->chunk(100, function ($assessments) {
                    foreach ($assessments as $assessment) {
                        $module = DB::table('materials')->join('modules', 'modules.id', '=', 'materials.module_id')
                            ->where('materials.id', $assessment->material_id)
                            ->where('materials.published', true)->where('modules.published', true)
                            ->select('modules.grade')->first();
                        if (!$module) continue;

                        if ($assessment->target_student_id !== null) {
                            $target = DB::table('students')->where('id', $assessment->target_student_id)->first();
                            $classes = $target ? DB::table('classrooms')->where('id', $target->classroom_id)
                                ->where('grade', $module->grade)->get() : collect();
                        } elseif ($assessment->classroom_id !== null) {
                            $classes = DB::table('classrooms')->where('id', $assessment->classroom_id)
                                ->where('grade', $module->grade)->get();
                        } else {
                            $classes = DB::table('classrooms')->join('school_years', 'school_years.id', '=', 'classrooms.school_year_id')
                                ->where('school_years.active', true)->where('classrooms.grade', $module->grade)
                                ->select('classrooms.*')->get();
                        }
                        if ($classes->isEmpty()) continue;

                        $batchId = (string) Str::uuid();
                        foreach ($classes as $class) {
                            $publishDate = Carbon::parse($assessment->published_at);
                            $now = now();
                            $publicationId = DB::table('assessment_publish')->insertGetId([
                                'batch_id' => $batchId,
                                'assessment_id' => $assessment->id,
                                'teacher_id' => $class->teacher_id ?: $assessment->author_id,
                                'class_id' => $class->id,
                                'student_id' => $assessment->target_student_id,
                                'publish_date' => $publishDate,
                                'due_date' => null,
                                'status' => $publishDate->greaterThan($now) ? 'published' : 'active',
                                'auto_score' => false,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);

                            $attempts = DB::table('assessment_attempts')->where('assessment_id', $assessment->id)
                                ->where('class_id', $class->id)
                                ->when($assessment->target_student_id !== null,
                                    fn ($query) => $query->where('student_id', $assessment->target_student_id))
                                ->get(['id', 'student_id', 'finished_at']);
                            foreach ($attempts as $attempt) {
                                DB::table('assessment_attempts')->where('id', $attempt->id)
                                    ->update(['assessment_publish_id' => $publicationId]);
                                DB::table('assessment_publication_views')->insertOrIgnore([
                                    'assessment_publish_id' => $publicationId,
                                    'student_id' => $attempt->student_id,
                                    'opened_at' => $attempt->finished_at ?: $now,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ]);
                            }
                        }
                    }
                });
        });
    }

    public function down(): void
    {
        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assessment_publish_id');
        });
        Schema::dropIfExists('assessment_publication_views');
        Schema::dropIfExists('assessment_publish');
    }
};
