<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\WeeklyTimetable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Halaman Jadwal Mingguan: lihat (semua guru), ubah (admin), dan buat pertemuan di kalender. */
final class TimetableController
{
    public function index(Request $request)
    {
        abort_unless(WeeklyTimetable::ready(), 503, 'Jalankan migration terbaru untuk mengaktifkan Jadwal Mingguan.');
        $user = $request->user();
        $years = DB::table('timetable_slots')->distinct()->orderByDesc('school_year')->pluck('school_year');
        $year = $request->query('year', $years->first() ?? WeeklyTimetable::DEFAULT_YEAR);
        $classrooms = WeeklyTimetable::classrooms($year);
        $codes = DB::table('timetable_codes as code')->leftJoin('subjects', 'subjects.id', '=', 'code.subject_id')
            ->leftJoin('users', 'users.id', '=', 'code.teacher_id')->where('code.school_year', $year)
            ->get(['code.id', 'code.code', 'code.subject_id', 'code.teacher_id', 'code.label', 'subjects.name as subject', 'users.name as teacher']);
        $labels = collect(WeeklyTimetable::data()['classes'])->merge($classrooms->keys())->unique()->values();

        // Guru pengampu tiap kode per kelas (kode -> guru, atau kursus mapel di kelas itu).
        $owners = [];
        foreach ($codes as $code) foreach ($labels as $label) {
            $owners[$code->code][$label] = WeeklyTimetable::teacherFor($code, $classrooms->get($label));
        }
        $teacherNames = User::whereIn('id', collect($owners)->flatten()->filter()->unique())->pluck('name', 'id');
        $slots = DB::table('timetable_slots')->where('school_year', $year)->orderBy('day')->orderBy('period')
            ->get(['id', 'class_label', 'day', 'period', 'start_time', 'end_time', 'code'])
            ->map(function ($slot) use ($owners, $teacherNames, $user) {
                $owner = $owners[$slot->code][$slot->class_label] ?? null;
                return ['id' => $slot->id, 'class_label' => $slot->class_label, 'day' => $slot->day, 'period' => $slot->period,
                    'start' => substr($slot->start_time, 0, 5), 'end' => substr($slot->end_time, 0, 5), 'code' => $slot->code,
                    'teacher' => $owner ? ($teacherNames[$owner] ?? null) : null, 'mine' => $owner && (int) $owner === (int) $user->id];
            });

        return response()->json([
            'year' => $year, 'years' => $years->isEmpty() ? [$year] : $years,
            'days' => collect(WeeklyTimetable::DAYS)->map(fn ($name, $day) => ['day' => $day, 'name' => $name]
                + (array) (DB::table('timetable_days')->where('school_year', $year)->where('day', $day)->first(['opening', 'piket']) ?? []))->values(),
            'periods' => WeeklyTimetable::periods(), 'breaks' => WeeklyTimetable::breaks(),
            'classes' => $labels->map(fn ($label) => ['label' => $label, 'classroom_id' => $classrooms->get($label)?->id,
                'classroom' => $classrooms->get($label)?->name])->values(),
            'codes' => $codes, 'slots' => $slots,
            'subjects' => DB::table('subjects')->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name']),
            'teachers' => $user->role === 'admin' ? User::whereIn('role', ['teacher', 'admin'])->where('active', true)->orderBy('name')->get(['id', 'name']) : [],
            'can_edit' => $user->role === 'admin',
        ]);
    }

    public function saveCode(Request $request)
    {
        $this->admin($request);
        $data = $request->validate(['year' => 'required|string|max:20', 'code' => 'required|string|max:12|regex:/^[0-9A-Za-z]+$/',
            'subject_id' => 'nullable|integer|exists:subjects,id', 'teacher_id' => 'nullable|integer|exists:users,id', 'label' => 'nullable|string|max:120']);
        DB::table('timetable_codes')->updateOrInsert(['school_year' => $data['year'], 'code' => strtolower($data['code'])],
            ['subject_id' => $data['subject_id'] ?? null, 'teacher_id' => $data['teacher_id'] ?? null, 'label' => $data['label'] ?? null,
                'updated_at' => now(), 'created_at' => now()]);
        return response()->json(['ok' => true]);
    }

    public function saveSlot(Request $request)
    {
        $this->admin($request);
        $data = $request->validate(['year' => 'required|string|max:20', 'class_label' => 'required|string|max:40',
            'day' => 'required|integer|between:1,6', 'period' => 'required|integer|between:1,12', 'code' => 'nullable|string|max:12|regex:/^[0-9A-Za-z]*$/']);
        $key = ['school_year' => $data['year'], 'class_label' => $data['class_label'], 'day' => $data['day'], 'period' => $data['period']];
        $code = strtolower(trim((string) ($data['code'] ?? '')));
        if ($code === '') {
            DB::table('timetable_slots')->where($key)->delete();
            return response()->json(['ok' => true]);
        }
        $period = collect(WeeklyTimetable::periods())->firstWhere('period', $data['period']);
        DB::table('timetable_slots')->updateOrInsert($key, ['code' => $code, 'start_time' => $period['start'], 'end_time' => $period['end'],
            'updated_at' => now(), 'created_at' => now()]);
        DB::table('timetable_codes')->insertOrIgnore(['school_year' => $data['year'], 'code' => $code, 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['ok' => true]);
    }

    public function saveDay(Request $request)
    {
        $this->admin($request);
        $data = $request->validate(['year' => 'required|string|max:20', 'day' => 'required|integer|between:1,6',
            'opening' => 'nullable|string|max:120', 'piket' => 'nullable|string|max:120']);
        DB::table('timetable_days')->updateOrInsert(['school_year' => $data['year'], 'day' => $data['day']],
            ['opening' => $data['opening'] ?? null, 'piket' => $data['piket'] ?? null, 'updated_at' => now(), 'created_at' => now()]);
        return response()->json(['ok' => true]);
    }

    /** Buat pertemuan di Jadwal Pembelajaran (kalender) dari jadwal mingguan untuk rentang tanggal. */
    public function generate(Request $request)
    {
        $data = $request->validate(['year' => 'required|string|max:20', 'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from', 'code' => 'nullable|string|max:12']);
        $result = DB::transaction(fn () => WeeklyTimetable::generate($request->user(), $data['year'], $data['from'], $data['to'], $data['code'] ?? null));
        return response()->json($result);
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()->role === 'admin', 403, 'Hanya admin yang dapat mengubah jadwal mingguan.');
    }
}
