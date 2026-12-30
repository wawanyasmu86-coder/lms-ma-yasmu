<?php

namespace App\Support;

use App\Models\{Classroom, Course, LearningModule, LearningSchedule, Subject, User};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal pelajaran mingguan sekolah: kelas x hari x jam pelajaran (JP) berisi kode guru/mapel.
 * Kode = nomor guru + huruf mapel (mis. 06a); 01 = Akidah Akhlak. Menjadi acuan pertemuan tiap minggu.
 */
final class WeeklyTimetable
{
    public const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];
    public const DEFAULT_YEAR = '2026/2027';

    public static function ready(): bool
    {
        return Schema::hasTable('timetable_slots');
    }

    public static function data(): array
    {
        return json_decode(file_get_contents(__DIR__.'/data/jadwal-mingguan-2026-2027.json'), true);
    }

    /** Daftar JP (jam pelajaran) dan waktu istirahat. */
    public static function periods(): array
    {
        return self::data()['periods'];
    }

    public static function breaks(): array
    {
        return self::data()['breaks'];
    }

    /** Memuat jadwal resmi dari berkas data; aman diulang (data yang sudah ada tidak ditimpa). */
    public static function seed(): void
    {
        if (!self::ready()) return;
        $data = self::data();
        $year = $data['school_year'];
        $now = now();
        $periods = collect($data['periods'])->keyBy('period');
        foreach ($data['days'] as $day) {
            DB::table('timetable_days')->insertOrIgnore(['school_year' => $year, 'day' => $day['day'], 'opening' => $day['opening'],
                'piket' => $day['piket'], 'created_at' => $now, 'updated_at' => $now]);
        }
        $aka = Schema::hasTable('subjects') ? DB::table('subjects')->where('code', Subject::DEFAULT_CODE)->value('id') : null;
        foreach ($data['codes'] as $code) {
            DB::table('timetable_codes')->insertOrIgnore(['school_year' => $year, 'code' => $code,
                'subject_id' => $code === '01' ? $aka : null, 'label' => $code === '01' ? 'Akidah Akhlak' : null,
                'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (array_chunk($data['slots'], 100) as $chunk) {
            DB::table('timetable_slots')->insertOrIgnore(array_map(fn ($slot) => [
                'school_year' => $year, 'class_label' => $slot['class'], 'day' => $slot['day'], 'period' => $slot['period'],
                'start_time' => $periods[$slot['period']]['start'], 'end_time' => $periods[$slot['period']]['end'],
                'code' => $slot['code'], 'created_at' => $now, 'updated_at' => $now,
            ], $chunk));
        }
    }

    public static function normalize(?string $name): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $name));
    }

    /** Label kelas di jadwal ("XI A") -> kelas di LMS (nama "XI A", "XI-A", "XIA"), tahun ajaran yang cocok bila ada. */
    public static function classrooms(string $year): Collection
    {
        $labels = DB::table('timetable_slots')->where('school_year', $year)->distinct()->pluck('class_label');
        $classes = Classroom::with('schoolYear')->get();
        return $labels->mapWithKeys(function ($label) use ($classes, $year) {
            $matches = $classes->filter(fn ($c) => self::normalize($c->name) === self::normalize($label));
            $best = $matches->first(fn ($c) => $c->schoolYear?->name === $year) ?? $matches->sortByDesc('id')->first();
            return [$label => $best];
        });
    }

    /** Guru untuk kode di kelas tertentu: guru pada kode, atau guru pengampu kursus mapel itu di kelas tersebut. */
    public static function teacherFor(?object $code, ?Classroom $classroom): ?int
    {
        if (!$code) return null;
        if ($code->teacher_id) return (int) $code->teacher_id;
        if (!$code->subject_id || !$classroom || !Schema::hasTable('courses')) return null;
        $teacher = Course::where('subject_id', $code->subject_id)->where('classroom_id', $classroom->id)->where('active', true)->value('teacher_id');
        // Kursus lama tanpa guru: mapel bawaan (Akidah Akhlak) mengikuti guru kelas.
        if (!$teacher && (int) $code->subject_id === (int) Subject::defaultId()) $teacher = $classroom->teacher_id;
        return $teacher ? (int) $teacher : null;
    }

    /**
     * Blok pertemuan: JP berurutan dengan kode sama di kelas & hari yang sama digabung (tidak melewati istirahat).
     * @return Collection<int, array{class_label:string, day:int, start:string, end:string, periods:array, code:string}>
     */
    public static function blocks(string $year): Collection
    {
        $breakAfter = collect(self::breaks())->pluck('after')->all();
        $rows = DB::table('timetable_slots')->where('school_year', $year)->orderBy('class_label')->orderBy('day')->orderBy('period')->get();
        $blocks = [];
        foreach ($rows as $row) {
            $last = end($blocks);
            $continues = $last && $last['class_label'] === $row->class_label && $last['day'] === (int) $row->day
                && $last['code'] === $row->code && end($last['periods']) === (int) $row->period - 1
                && !in_array(end($last['periods']), $breakAfter, true);
            if ($continues) {
                $blocks[key($blocks)]['periods'][] = (int) $row->period;
                $blocks[key($blocks)]['end'] = substr($row->end_time, 0, 5);
            } else {
                $blocks[] = ['class_label' => $row->class_label, 'day' => (int) $row->day, 'code' => $row->code,
                    'start' => substr($row->start_time, 0, 5), 'end' => substr($row->end_time, 0, 5), 'periods' => [(int) $row->period]];
            }
        }
        return collect($blocks);
    }

    /** Semester dari tanggal: Juli–Desember = 1, Januari–Juni = 2. */
    public static function semesterFor(CarbonImmutable $date): int
    {
        return $date->month >= 7 ? 1 : 2;
    }

    /**
     * Membuat pertemuan (learning_schedules) di kalender untuk rentang tanggal dari jadwal mingguan.
     * Guru: hanya blok miliknya. Admin: semua blok yang kodenya sudah punya guru. Pertemuan yang bentrok/sudah ada dilewati.
     */
    public static function generate(User $user, string $year, string $from, string $to, ?string $onlyCode = null): array
    {
        $codes = DB::table('timetable_codes')->where('school_year', $year)->get()->keyBy('code');
        $classrooms = self::classrooms($year);
        $subjects = DB::table('subjects')->pluck('name', 'id');
        $created = 0; $skipped = 0; $unmapped = [];
        $start = CarbonImmutable::parse($from, 'Asia/Jakarta'); $end = CarbonImmutable::parse($to, 'Asia/Jakarta');
        abort_if($start->gt($end) || $start->diffInDays($end) > 200, 422, 'Rentang tanggal maksimal 200 hari.');

        foreach (self::blocks($year) as $block) {
            if ($onlyCode && $block['code'] !== $onlyCode) continue;
            $code = $codes->get($block['code']);
            $classroom = $classrooms->get($block['class_label']);
            $teacherId = self::teacherFor($code, $classroom);
            if (!$classroom || !$teacherId || !$code?->subject_id) { $unmapped[$block['code']] = true; continue; }
            if ($user->role !== 'admin' && (int) $teacherId !== (int) $user->id) continue;
            $courseId = Course::where('subject_id', $code->subject_id)->where('classroom_id', $classroom->id)->value('id');

            for ($date = $start; $date->lte($end); $date = $date->addDay()) {
                if ($date->dayOfWeekIso !== $block['day']) continue;
                $exists = LearningSchedule::whereDate('scheduled_date', $date->toDateString())->where('status', '!=', 'cancelled')
                    ->where(fn ($q) => $q->where('classroom_id', $classroom->id)->orWhere('teacher_id', $teacherId))
                    ->where('start_time', '<', $block['end'].':00')->where('end_time', '>', $block['start'].':00')->exists();
                if ($exists) { $skipped++; continue; }
                $module = LearningModule::where('subject_id', $code->subject_id)->where('grade', $classroom->grade)
                    ->where('semester', self::semesterFor($date))->where(fn ($q) => $q->where('teacher_id', $teacherId)->orWhereNull('teacher_id'))
                    ->orderByRaw('teacher_id is null')->first();
                LearningSchedule::create(['classroom_id' => $classroom->id, 'teacher_id' => $teacherId, 'module_id' => $module?->id,
                    'subject' => $subjects[$code->subject_id] ?? ($code->label ?: 'Pembelajaran'), 'subject_id' => $code->subject_id, 'course_id' => $courseId,
                    'scheduled_date' => $date->toDateString(), 'start_time' => $block['start'], 'end_time' => $block['end'],
                    'lesson_topic' => null, 'status' => 'scheduled']);
                $created++;
            }
        }
        return ['created' => $created, 'skipped' => $skipped, 'unmapped' => array_keys($unmapped)];
    }

    /** Jadwal mingguan satu kelas untuk portal siswa (null bila kelas tidak ada di jadwal). */
    public static function forClassroom(?Classroom $classroom): ?array
    {
        if (!$classroom || !self::ready()) return null;
        $year = $classroom->schoolYear?->name;
        $years = DB::table('timetable_slots')->distinct()->pluck('school_year');
        $year = $years->contains($year) ? $year : $years->sort()->last();
        if (!$year) return null;
        $label = DB::table('timetable_slots')->where('school_year', $year)->distinct()->pluck('class_label')
            ->first(fn ($l) => self::normalize($l) === self::normalize($classroom->name));
        if (!$label) return null;
        $slots = DB::table('timetable_slots')->where('school_year', $year)->where('class_label', $label)->get()->keyBy(fn ($s) => $s->day.'|'.$s->period);
        $codes = DB::table('timetable_codes as c')->leftJoin('subjects as s', 's.id', '=', 'c.subject_id')->where('c.school_year', $year)
            ->get(['c.code', 's.name as subject', 'c.label'])->keyBy('code');
        $days = DB::table('timetable_days')->where('school_year', $year)->pluck('opening', 'day');
        $max = (int) $slots->max('period');
        $breaks = collect(self::breaks())->keyBy('after');
        $rows = [];
        foreach (self::periods() as $p) {
            if ($p['period'] === 0 || $p['period'] > max($max, 8)) continue;
            $rows[] = ['period' => $p['period'], 'time' => $p['start'].'–'.$p['end'], 'cells' => collect(self::DAYS)->map(function ($name, $day) use ($slots, $codes, $p) {
                $slot = $slots->get($day.'|'.$p['period']);
                if (!$slot) return null;
                $code = $codes->get($slot->code);
                return ['code' => $slot->code, 'subject' => $code?->subject ?: $code?->label];
            })->all()];
            if ($breaks->has($p['period'])) $rows[] = ['break' => true, 'time' => $breaks[$p['period']]['start'].'–'.$breaks[$p['period']]['end']];
        }
        return ['year' => $year, 'label' => $label, 'days' => self::DAYS, 'opening' => $days->all(), 'rows' => $rows];
    }
}
