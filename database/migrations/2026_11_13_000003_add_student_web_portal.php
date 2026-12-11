<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->timestamp('web_published_at')->nullable();
        });
        Schema::create('web_assessment_drafts', function (Blueprint $table) {
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('assessment_id')->constrained('curriculum_assessments')->cascadeOnDelete();
            $table->json('answers');
            $table->unsignedInteger('revision');
            $table->primary(['student_id','assessment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_assessment_drafts');
        Schema::table('assessment_attempts', fn (Blueprint $table) => $table->dropColumn('web_published_at'));
    }
};
