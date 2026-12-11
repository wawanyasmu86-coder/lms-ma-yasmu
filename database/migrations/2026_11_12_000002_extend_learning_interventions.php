<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('curriculum_assessments', function (Blueprint $table) {
            $table->string('type', 20)->change();
            $table->foreignId('target_student_id')->nullable()->constrained('students');
        });
        Schema::table('learning_journal', function (Blueprint $table) {
            $table->string('kind', 30)->change();
            $table->foreignUuid('objective_id')->nullable()->constrained('learning_objectives');
        });
        Schema::create('noncognitive_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('student_id')->constrained();
            $table->json('responses');
            $table->timestamps();
            $table->index(['student_id', 'created_at']);
        });
    }

    public function down(): void
    {
        if (DB::table('curriculum_assessments')->whereIn('type', ['diagnostik','remedial'])->exists()) {
            throw new RuntimeException('Cadangkan data diagnostik dan remedial sebelum menurunkan versi.');
        }
        if (DB::table('learning_journal')->whereIn('kind', ['remedial_tugas','remedial_materi'])->exists()
            || DB::table('noncognitive_profiles')->exists()) {
            throw new RuntimeException('Cadangkan intervensi dan profil belajar sebelum menurunkan versi.');
        }
        Schema::dropIfExists('noncognitive_profiles');
        Schema::table('learning_journal', function (Blueprint $table) {
            $table->dropForeign(['objective_id']);
            $table->dropColumn('objective_id');
            $table->enum('kind',['komentar','rekomendasi','tindak_lanjut','iktp','refleksi'])->change();
        });
        Schema::table('curriculum_assessments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('target_student_id');
            $table->enum('type', ['formatif','sumatif'])->change();
        });
    }
};
