<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->string('difficulty', 12)->default('medium');
        });
        Schema::table('assignments', function (Blueprint $table) {
            $table->unsignedSmallInteger('practice_question_count')->nullable();
        });
        Schema::table('messages', function (Blueprint $table) {
            $table->string('scope', 16)->default('class');
            $table->foreignUuid('material_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('pinned_at')->nullable();
            $table->timestamp('moderated_at')->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['classroom_id', 'scope', 'created_at']);
        });
        DB::table('messages')->whereNotNull('student_id')->update(['scope'=>'private']);

        Schema::create('practice_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('student_id')->constrained();
            $table->foreignUuid('material_id')->constrained();
            $table->foreignUuid('assignment_id')->nullable()->constrained();
            $table->string('mode', 20);
            $table->string('difficulty_level', 12)->nullable();
            $table->json('question_ids');
            $table->json('answers')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->unsignedSmallInteger('elapsed_seconds')->nullable();
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'created_at']);
            $table->index(['material_id', 'mode', 'finished_at']);
        });
        Schema::table('answers', function (Blueprint $table) {
            $table->foreignUuid('practice_attempt_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('reflection_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('student_id')->constrained();
            $table->foreignUuid('material_id')->constrained();
            $table->json('responses');
            $table->text('teacher_feedback')->nullable();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('replied_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'material_id', 'created_at']);
            $table->index(['teacher_id', 'replied_at']);
        });

        Schema::create('message_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('message_id')->constrained('messages')->cascadeOnDelete();
            $table->string('name', 180);
            $table->string('path', 255);
            $table->string('mime', 100);
            $table->unsignedBigInteger('bytes');
            $table->char('sha256', 64);
            $table->timestamps();
            $table->index(['message_id', 'created_at']);
        });

        Schema::create('message_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignUuid('message_id')->constrained('messages')->cascadeOnDelete();
            $table->dateTime('read_at');
            $table->unique(['user_id', 'message_id']);
        });

        Schema::create('chat_presence', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained();
            $table->dateTime('seen_at');
            $table->dateTime('typing_until')->nullable();
            $table->string('room_key', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_presence');
        Schema::dropIfExists('message_reads');
        Schema::dropIfExists('message_attachments');
        Schema::dropIfExists('reflection_entries');
        Schema::table('answers', function (Blueprint $table) { $table->dropConstrainedForeignId('practice_attempt_id'); });
        Schema::dropIfExists('practice_attempts');
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['classroom_id', 'scope', 'created_at']);
            $table->dropConstrainedForeignId('material_id');
            $table->dropConstrainedForeignId('moderated_by');
            $table->dropColumn(['scope', 'pinned_at', 'moderated_at']);
        });
        Schema::table('assignments', function (Blueprint $table) { $table->dropColumn('practice_question_count'); });
        Schema::table('questions', function (Blueprint $table) { $table->dropColumn('difficulty'); });
    }
};
