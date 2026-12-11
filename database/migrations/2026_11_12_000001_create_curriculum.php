<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $t) { $t->string('nisn', 10)->nullable()->unique(); });
        Schema::create('learning_objectives', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('material_id')->constrained();
            $t->string('code', 40);
            $t->string('name');
            $t->text('description');
            $t->string('kko', 50);
            $t->string('topic', 180);
            $t->json('criterion');
            $t->boolean('active')->default(true);
            $t->unique(['material_id','code']);
            $t->timestamps();
        });
        Schema::create('objective_indicators', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('objective_id')->constrained('learning_objectives');
            $t->string('description', 500);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('objective_completions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('student_id')->constrained();
            $t->foreignUuid('objective_id')->constrained('learning_objectives');
            $t->unique(['student_id','objective_id']);
            $t->timestamps();
        });
        Schema::create('curriculum_assessments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('material_id')->constrained();
            $t->foreignId('classroom_id')->nullable()->constrained();
            $t->foreignId('author_id')->constrained('users');
            $t->enum('type',['formatif','sumatif']);
            $t->string('title');
            $t->unsignedSmallInteger('meeting')->nullable();
            $t->json('definition');
            $t->timestamp('published_at')->nullable();
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
        });
        Schema::create('assessment_attempts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('assessment_id')->constrained('curriculum_assessments');
            $t->foreignId('student_id')->constrained();
            $t->json('answers');
            $t->json('manual_marks');
            $t->json('result');
            $t->string('source', 12);
            $t->string('school_year', 100);
            $t->unsignedBigInteger('cohort_id');
            $t->string('cohort_name', 100);
            $t->unsignedBigInteger('class_id');
            $t->string('class_name', 100);
            $t->foreignId('teacher_id')->nullable()->constrained('users');
            $t->timestamp('finished_at');
            $t->index(['student_id','finished_at']);
            $t->timestamps();
        });
        Schema::create('assessment_revisions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('attempt_id')->constrained('assessment_attempts');
            $t->foreignId('teacher_id')->constrained('users');
            $t->json('previous_result');
            $t->json('previous_marks');
            $t->timestamps();
        });
        Schema::create('learning_journal', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('student_id')->constrained();
            $t->foreignId('teacher_id')->nullable()->constrained('users');
            $t->foreignUuid('indicator_id')->nullable()->constrained('objective_indicators');
            $t->enum('kind',['komentar','rekomendasi','tindak_lanjut','iktp','refleksi']);
            $t->enum('status',['belum_dinilai','belum_tuntas','tuntas'])->nullable();
            $t->text('body');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['learning_journal','assessment_revisions','assessment_attempts','curriculum_assessments',
            'objective_completions','objective_indicators','learning_objectives'] as $table) Schema::dropIfExists($table);
        Schema::table('students', function (Blueprint $t) { $t->dropUnique(['nisn']); $t->dropColumn('nisn'); });
    }
};
