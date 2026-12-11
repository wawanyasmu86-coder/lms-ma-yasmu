<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('classroom_id')->constrained()->restrictOnDelete();
            $table->foreignId('teacher_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('module_id')->nullable()->constrained('modules')->nullOnDelete();
            $table->foreignUuid('material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->string('subject', 120);
            $table->date('scheduled_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('room', 100)->nullable();
            $table->text('lesson_topic')->nullable();
            $table->string('status', 16)->default('scheduled');
            $table->timestamps();
            $table->index(['classroom_id','scheduled_date','start_time']);
            $table->index(['teacher_id','scheduled_date']);
            $table->index(['module_id','scheduled_date']);
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('schedule_id')->constrained('learning_schedules')->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('status', 16);
            $table->text('reason')->nullable();
            $table->string('proof_path', 255)->nullable();
            $table->string('proof_name', 180)->nullable();
            $table->string('proof_mime', 100)->nullable();
            $table->unsignedBigInteger('proof_bytes')->nullable();
            $table->dateTime('checked_in_at');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->unique(['schedule_id','student_id']);
            $table->index(['student_id','checked_in_at']);
        });

        Schema::create('attendance_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('attendance_record_id')->constrained('attendance_records')->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('event', 40);
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['attendance_record_id','created_at']);
        });

        Schema::create('report_verifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('scope', 20);
            $table->char('content_hash', 64);
            $table->longText('snapshot');
            $table->dateTime('issued_at');
            $table->timestamps();
            $table->index(['classroom_id','issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_verifications');
        Schema::dropIfExists('attendance_audit_logs');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('learning_schedules');
    }
};
