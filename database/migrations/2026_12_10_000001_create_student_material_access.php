<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_material_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('material_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['student_id','material_id']);
            $table->index(['material_id','completed_at']);
        });

        Schema::create('student_material_access_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('material_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('completed_material_id')->constrained('materials')->cascadeOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('granted_at');
            $table->dateTime('revoked_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['student_id','material_id']);
            $table->index(['student_id','revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_material_access_grants');
        Schema::dropIfExists('student_material_completions');
    }
};
