<?php

use App\Support\WeeklyTimetable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jadwal pelajaran mingguan sekolah (acuan pertemuan tiap kelas) + kode guru/mapel. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetable_codes', function (Blueprint $table) {
            $table->id();
            $table->string('school_year', 20);
            $table->string('code', 12);
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('label', 120)->nullable();
            $table->timestamps();
            $table->unique(['school_year', 'code']);
        });
        Schema::create('timetable_days', function (Blueprint $table) {
            $table->id();
            $table->string('school_year', 20);
            $table->unsignedTinyInteger('day');
            $table->string('opening', 120)->nullable();
            $table->string('piket', 120)->nullable();
            $table->timestamps();
            $table->unique(['school_year', 'day']);
        });
        Schema::create('timetable_slots', function (Blueprint $table) {
            $table->id();
            $table->string('school_year', 20);
            $table->string('class_label', 40);
            $table->unsignedTinyInteger('day');
            $table->unsignedTinyInteger('period');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('code', 12);
            $table->timestamps();
            $table->unique(['school_year', 'class_label', 'day', 'period']);
            $table->index(['school_year', 'code']);
        });
        WeeklyTimetable::seed();
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_slots');
        Schema::dropIfExists('timetable_days');
        Schema::dropIfExists('timetable_codes');
    }
};
