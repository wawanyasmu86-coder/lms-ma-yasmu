<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_years', function (Blueprint $table) {
            $table->id(); $table->string('name')->unique(); $table->date('starts_on');
            $table->date('ends_on'); $table->boolean('active')->default(true); $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('username')->unique();
            $table->string('password')->nullable(); $table->enum('role', ['admin','teacher','student']);
            $table->boolean('active')->default(true); $table->rememberToken(); $table->timestamps();
        });
        Schema::create('classrooms', function (Blueprint $table) {
            $table->id(); $table->foreignId('school_year_id')->constrained();
            $table->foreignId('teacher_id')->nullable()->constrained('users');
            $table->string('name'); $table->unsignedTinyInteger('grade'); $table->timestamps();
            $table->unique(['school_year_id', 'name']);
        });
        Schema::create('students', function (Blueprint $table) {
            $table->id(); $table->foreignId('user_id')->unique()->constrained();
            $table->foreignId('classroom_id')->constrained(); $table->string('nis')->unique(); $table->timestamps();
        });
        Schema::create('modules', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->foreignId('teacher_id')->nullable()->constrained('users');
            $table->unsignedTinyInteger('grade'); $table->unsignedTinyInteger('semester');
            $table->string('title'); $table->text('description')->nullable(); $table->boolean('published')->default(false);
            $table->softDeletes(); $table->timestamps();
        });
        Schema::create('materials', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->foreignUuid('module_id')->constrained();
            $table->string('title'); $table->unsignedSmallInteger('chapter'); $table->text('objective');
            $table->longText('body'); $table->text('summary'); $table->text('reflection_prompt')->nullable();
            $table->unsignedSmallInteger('source_page')->nullable(); $table->boolean('published')->default(false);
            $table->softDeletes(); $table->timestamps();
        });
        Schema::create('media', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->foreignUuid('material_id')->constrained();
            $table->enum('kind', ['image','pdf','video']); $table->string('name'); $table->string('mime');
            $table->string('path'); $table->unsignedBigInteger('bytes'); $table->char('sha256',64);
            $table->softDeletes(); $table->timestamps();
        });
        Schema::create('assignments', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->foreignUuid('material_id')->constrained();
            $table->foreignId('classroom_id')->nullable()->constrained(); $table->string('title');
            $table->text('instructions'); $table->dateTime('due_at')->nullable();
            $table->boolean('published')->default(false); $table->softDeletes(); $table->timestamps();
        });
        Schema::create('questions', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->foreignUuid('material_id')->constrained();
            $table->text('prompt'); $table->json('choices'); $table->unsignedTinyInteger('correct_index');
            $table->text('explanation')->nullable(); $table->softDeletes(); $table->timestamps();
        });
        Schema::create('answers', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->foreignId('student_id')->constrained();
            $table->foreignUuid('question_id')->constrained(); $table->unsignedTinyInteger('choice');
            $table->boolean('correct'); $table->text('feedback')->nullable(); $table->timestamps();
            $table->index(['student_id','created_at']);
        });
        Schema::create('submissions', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->foreignId('student_id')->constrained();
            $table->foreignUuid('assignment_id')->constrained(); $table->longText('body'); $table->timestamps();
            $table->index(['student_id','created_at']);
        });
        Schema::create('scores', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->foreignId('student_id')->constrained();
            $table->foreignUuid('answer_id')->nullable()->unique()->constrained();
            $table->foreignUuid('submission_id')->nullable()->unique()->constrained();
            $table->foreignId('teacher_id')->nullable()->constrained('users');
            $table->string('title'); $table->unsignedTinyInteger('value'); $table->text('feedback')->nullable(); $table->timestamps();
        });
        Schema::create('reflections', function (Blueprint $table) {
            $table->id(); $table->foreignId('student_id')->constrained(); $table->foreignUuid('material_id')->constrained();
            $table->longText('body'); $table->timestamps(); $table->unique(['student_id','material_id']);
        });
        Schema::create('learning_progress', function (Blueprint $table) {
            $table->id(); $table->foreignId('student_id')->constrained(); $table->foreignUuid('material_id')->constrained();
            $table->unsignedTinyInteger('percent'); $table->timestamps(); $table->unique(['student_id','material_id']);
        });
        Schema::create('messages', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->foreignId('sender_id')->constrained('users');
            $table->foreignId('classroom_id')->constrained();
            $table->foreignId('student_id')->nullable()->constrained();
            $table->foreignUuid('reply_to')->nullable()->constrained('messages');
            $table->enum('kind',['bimbingan','motivasi','tugas','pengingat','pengumuman','tanggapan','pertanyaan']);
            $table->string('title'); $table->text('body'); $table->timestamps();
            $table->index(['classroom_id','student_id','created_at']);
        });
        Schema::create('pairings', function (Blueprint $table) {
            $table->id(); $table->foreignId('student_id')->unique()->constrained();
            $table->char('code_hash',64)->unique(); $table->dateTime('expires_at'); $table->timestamps();
        });
        Schema::create('student_devices', function (Blueprint $table) {
            $table->id(); $table->foreignId('student_id')->unique()->constrained();
            $table->char('token_hash',64)->unique(); $table->timestamps();
        });
        Schema::create('sync_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->foreignId('student_id')->constrained();
            $table->char('payload_hash',64); $table->string('kind'); $table->timestamps();
            $table->index(['student_id','created_at']);
        });
        Schema::create('school_settings', function (Blueprint $table) {
            $table->string('key')->primary(); $table->string('value');
        });
    }

    public function down(): void
    {
        foreach (['school_settings','sync_receipts','student_devices','pairings','messages','learning_progress',
            'reflections','scores','submissions','answers','questions','assignments','media','materials',
            'modules','students','classrooms','users','school_years'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
