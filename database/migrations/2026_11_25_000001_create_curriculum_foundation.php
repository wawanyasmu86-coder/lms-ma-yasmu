<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curricula', function (Blueprint $table) {
            $table->id();
            $table->string('code', 80);
            $table->string('name', 255);
            $table->string('version', 40);
            $table->string('status', 24)->default('draft')->index();
            $table->string('verification_status', 24)->default('needs_review')->index();
            $table->text('source_reference')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['code', 'version']);
        });

        Schema::create('curriculum_phases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('curriculum_id')->constrained()->cascadeOnDelete();
            $table->string('code', 24);
            $table->string('name', 100);
            $table->unsignedTinyInteger('grade_from')->nullable();
            $table->unsignedTinyInteger('grade_to')->nullable();
            $table->string('verification_status', 24)->default('needs_review');
            $table->timestamps();
            $table->unique(['curriculum_id', 'code']);
        });

        Schema::create('curriculum_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('phase_id')->constrained('curriculum_phases')->cascadeOnDelete();
            $table->string('code', 80);
            $table->string('name', 180);
            $table->string('verification_status', 24)->default('needs_review');
            $table->timestamps();
            $table->unique(['phase_id', 'code']);
        });

        Schema::create('curriculum_elements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained('curriculum_subjects')->cascadeOnDelete();
            $table->string('code', 80);
            $table->string('name', 180);
            $table->string('verification_status', 24)->default('needs_review');
            $table->timestamps();
            $table->unique(['subject_id', 'code']);
        });

        Schema::create('curriculum_outcomes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('element_id')->constrained('curriculum_elements')->cascadeOnDelete();
            $table->string('code', 80);
            $table->text('statement')->nullable();
            $table->text('source_note')->nullable();
            $table->string('verification_status', 24)->default('needs_review')->index();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['element_id', 'code']);
        });

        Schema::create('curriculum_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outcome_id')->constrained('curriculum_outcomes')->cascadeOnDelete();
            $table->string('code', 80);
            $table->unsignedTinyInteger('grade');
            $table->unsignedTinyInteger('semester')->nullable();
            $table->unsignedSmallInteger('source_chapter')->nullable();
            $table->string('title', 255);
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->unsignedSmallInteger('allocation_minutes')->nullable();
            $table->string('status', 24)->default('active')->index();
            $table->string('verification_status', 24)->default('needs_review')->index();
            $table->text('source_reference')->nullable();
            $table->text('mapping_note')->nullable();
            $table->timestamps();
            $table->unique(['outcome_id', 'code']);
            $table->index(['grade', 'semester', 'sequence']);
        });

        Schema::create('curriculum_unit_materials', function (Blueprint $table) {
            $table->foreignId('curriculum_unit_id')->constrained('curriculum_units')->cascadeOnDelete();
            $table->foreignUuid('material_id')->constrained('materials')->cascadeOnDelete();
            $table->string('mapping_status', 24)->default('proposed')->index();
            $table->text('mapping_note')->nullable();
            $table->timestamps();
            $table->primary(['curriculum_unit_id', 'material_id']);
        });

        Schema::create('curriculum_objectives', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('curriculum_unit_id')->constrained('curriculum_units')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 255);
            $table->text('description');
            $table->string('kko', 50);
            $table->string('topic', 180);
            $table->json('criterion');
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->unsignedSmallInteger('allocation_minutes')->nullable();
            $table->string('verification_status', 24)->default('needs_review')->index();
            $table->text('source_reference')->nullable();
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
            $table->unique(['curriculum_unit_id', 'code']);
        });

        Schema::create('curriculum_indicators', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('curriculum_objective_id')->constrained('curriculum_objectives')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('dimension', 32)->index();
            $table->string('description', 500);
            $table->string('verification_status', 24)->default('needs_review')->index();
            $table->text('source_reference')->nullable();
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
            $table->unique(['curriculum_objective_id', 'code']);
        });

        Schema::create('curriculum_revisions', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 40);
            $table->string('entity_id', 64);
            $table->unsignedInteger('revision');
            $table->string('action', 24);
            $table->json('snapshot');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['entity_type', 'entity_id', 'revision']);
        });

        Schema::create('curriculum_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('curriculum_id')->constrained()->cascadeOnDelete();
            $table->string('version', 40);
            $table->string('decision', 24)->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('comments')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['curriculum_id', 'version', 'created_at']);
        });

        Schema::table('learning_objectives', function (Blueprint $table) {
            $table->foreignUuid('curriculum_objective_id')->nullable()
                ->constrained('curriculum_objectives')->nullOnDelete();
        });

        Schema::table('objective_indicators', function (Blueprint $table) {
            $table->foreignUuid('curriculum_indicator_id')->nullable()
                ->constrained('curriculum_indicators')->nullOnDelete();
            $table->string('dimension', 32)->nullable()->index();
            $table->string('verification_status', 24)->default('needs_review');
            $table->text('source_reference')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('objective_indicators', function (Blueprint $table) {
            $table->dropForeign(['curriculum_indicator_id']);
            $table->dropIndex(['dimension']);
            $table->dropColumn(['curriculum_indicator_id', 'dimension', 'verification_status', 'source_reference']);
        });

        Schema::table('learning_objectives', function (Blueprint $table) {
            $table->dropForeign(['curriculum_objective_id']);
            $table->dropColumn('curriculum_objective_id');
        });

        foreach (['curriculum_approvals', 'curriculum_revisions', 'curriculum_indicators',
            'curriculum_objectives', 'curriculum_unit_materials', 'curriculum_units',
            'curriculum_outcomes', 'curriculum_elements', 'curriculum_subjects',
            'curriculum_phases', 'curricula'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
