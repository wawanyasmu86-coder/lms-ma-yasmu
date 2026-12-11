<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase A: mapel (subjects) dan kursus (courses = mapel x kelas).
 *
 * Semua kolom baru nullable dan diisi dari data yang ada, sehingga fitur lama
 * tetap berjalan. Data lama dipetakan ke mapel Akidah Akhlak. Tidak ada baris
 * yang dihapus atau diubah selain pengisian kolom baru.
 */
return new class extends Migration
{
    private const DEFAULT_CODE = 'AKA';

    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('group_name', 120)->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('classroom_id')->constrained('classrooms')->restrictOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['subject_id', 'classroom_id']);
            $table->index(['teacher_id', 'active']);
        });

        Schema::table('modules', function (Blueprint $table) {
            $table->foreignId('subject_id')->nullable()->after('id')->constrained('subjects')->restrictOnDelete();
            $table->index(['subject_id', 'grade', 'semester']);
        });
        Schema::table('assignments', function (Blueprint $table) {
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
        });
        Schema::table('curriculum_assessments', function (Blueprint $table) {
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
        });
        Schema::table('learning_schedules', function (Blueprint $table) {
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->restrictOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
        });

        $this->backfill();
    }

    private function backfill(): void
    {
        DB::transaction(function () {
            $now = now();
            DB::table('subjects')->insert([
                'code' => self::DEFAULT_CODE, 'name' => 'Akidah Akhlak', 'group_name' => 'Pendidikan Agama Islam',
                'active' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $subjectId = DB::table('subjects')->where('code', self::DEFAULT_CODE)->value('id');

            foreach (DB::table('classrooms')->orderBy('id')->get(['id', 'teacher_id']) as $class) {
                DB::table('courses')->insert([
                    'subject_id' => $subjectId, 'classroom_id' => $class->id, 'teacher_id' => $class->teacher_id,
                    'active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            $courseByClass = DB::table('courses')->where('subject_id', $subjectId)->pluck('id', 'classroom_id');

            DB::table('modules')->whereNull('subject_id')->update(['subject_id' => $subjectId]);
            DB::table('learning_schedules')->whereNull('subject_id')->update(['subject_id' => $subjectId]);

            foreach (['assignments', 'curriculum_assessments', 'learning_schedules'] as $table) {
                foreach ($courseByClass as $classId => $courseId) {
                    DB::table($table)->where('classroom_id', $classId)->whereNull('course_id')
                        ->update(['course_id' => $courseId]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('learning_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('course_id');
            $table->dropConstrainedForeignId('subject_id');
        });
        Schema::table('curriculum_assessments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('course_id');
        });
        Schema::table('assignments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('course_id');
        });
        Schema::table('modules', function (Blueprint $table) {
            $table->dropIndex(['subject_id', 'grade', 'semester']);
            $table->dropConstrainedForeignId('subject_id');
        });
        Schema::dropIfExists('courses');
        Schema::dropIfExists('subjects');
    }
};
