<?php

namespace App\Http\Controllers;

use App\Models\{LearningSchedule, Student};
use App\Services\{CurriculumAccess, ScheduleClock};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Presensi realtime (pertemuan hari ini) dan rekapitulasi per jadwal/pertemuan untuk kelas reguler 10–12.
 * Status dihitung dari jam server (WIB): siswa yang belum presensi setelah masa presensi ditutup dihitung Alpa.
 */
final class AttendanceRecapController
{
    public const GRADES = [10, 11, 12];
    public const CODES = ['present' => 'H', 'permission' => 'I', 'sick' => 'S', 'absent' => 'A', 'waiting' => '…', 'upcoming' => '–'];

    public function __construct(private readonly CurriculumAccess $access) {}

    /** Pertemuan hari ini beserta daftar hadir siswa; dipanggil berkala oleh layar guru. */
    public function live(Request $request)
    {
        $user = $request->user();
        $now = CarbonImmutable::now(ScheduleClock::TIMEZONE);
        $classes = $this->regularClasses($user)->get(['id', 'name', 'grade']);
        $schedules = LearningSchedule::with(['classroom:id,name,grade', 'teacher:id,name', 'material:id,title', 'attendanceRecords'])
            ->whereIn('classroom_id', $classes->modelKeys())->whereDate('scheduled_date', $now->toDateString())
            ->where('status', 'scheduled')
            ->when($user->role !== 'admin', fn ($q) => $q->where('teacher_id', $user->id))
            ->orderBy('start_time')->get();
        $roster = $this->roster($user, $schedules->pluck('classroom_id')->unique()->all());

        $meetings = $schedules->map(function (LearningSchedule $schedule) use ($roster, $now) {
            $rows = $this->statusRows($schedule, $roster->get($schedule->classroom_id, collect()), $now);
            return [
                'id' => $schedule->id, 'classroom' => $schedule->classroom?->name, 'subject' => $schedule->subject,
                'material' => $schedule->material?->title, 'teacher' => $schedule->teacher?->name,
                'start_time' => substr($schedule->start_time, 0, 5), 'end_time' => substr($schedule->end_time, 0, 5),
                'opens_at' => ScheduleClock::opensAt($schedule)->format('H:i'), 'closes_at' => ScheduleClock::closesAt($schedule)->format('H:i'),
                'meeting_status' => ScheduleClock::meetingStatus($schedule, $now),
                'attendance_window' => ScheduleClock::attendanceWindow($schedule, $now),
                'counts' => $this->counts($rows),
                'students' => $rows->sortBy([['order', 'asc'], ['name', 'asc']])->values()->map(fn ($row) => collect($row)->except('order'))->all(),
            ];
        })->values();

        return response()->json(['server_now' => $now->toIso8601String(), 'date' => $now->toDateString(), 'meetings' => $meetings])
            ->header('Cache-Control', 'private, no-store');
    }

    /** Rekap per kelas: kolom = pertemuan (jadwal) berurutan tanggal, baris = siswa, plus total H/I/S/A dan persen hadir. */
    public function recap(Request $request)
    {
        $user = $request->user();
        $input = $request->validate(['classroom_id' => 'nullable|integer', 'subject_id' => 'nullable|integer',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $now = CarbonImmutable::now(ScheduleClock::TIMEZONE);
        $classes = $this->regularClasses($user)->orderBy('grade')->orderBy('name')->get(['id', 'name', 'grade']);
        $classroomId = (int) ($input['classroom_id'] ?? $classes->first()?->id);
        abort_if($classroomId && !$classes->contains('id', $classroomId), 403, 'Kelas tidak tersedia untuk akun Anda.');
        $from = $input['from'] ?? $now->startOfMonth()->toDateString();
        $to = $input['to'] ?? $now->endOfMonth()->toDateString();
        abort_if($from > $to, 422, 'Rentang tanggal tidak valid.');

        $base = LearningSchedule::query()->where('classroom_id', $classroomId)->where('status', 'scheduled');
        $subjects = (clone $base)->whereNotNull('subject_id')->distinct()->pluck('subject_id');
        $subjectOptions = $subjects->isEmpty() ? collect() : \App\Models\Subject::whereIn('id', $subjects)->orderBy('name')->get(['id', 'name']);

        $schedules = (clone $base)->with(['material:id,title,chapter', 'teacher:id,name', 'attendanceRecords'])
            ->when(!empty($input['subject_id']), fn ($q) => $q->where('subject_id', $input['subject_id']))
            ->whereBetween('scheduled_date', [$from, $to])
            ->orderBy('scheduled_date')->orderBy('start_time')->get();
        // Nomor pertemuan dihitung dari awal (bukan hanya dalam rentang) agar "Pertemuan ke-n" konsisten.
        $before = (clone $base)->when(!empty($input['subject_id']), fn ($q) => $q->where('subject_id', $input['subject_id']))
            ->whereDate('scheduled_date', '<', $from)->count();

        $students = $classroomId ? $this->roster($user, [$classroomId])->get($classroomId, collect()) : collect();
        $meetings = $schedules->values()->map(fn ($schedule, $index) => [
            'id' => $schedule->id, 'number' => $before + $index + 1, 'date' => $schedule->scheduled_date->toDateString(),
            'day' => $schedule->scheduled_date->locale('id')->translatedFormat('l'),
            'start_time' => substr($schedule->start_time, 0, 5), 'end_time' => substr($schedule->end_time, 0, 5),
            'subject' => $schedule->subject, 'material' => $schedule->material?->title, 'teacher' => $schedule->teacher?->name,
            'meeting_status' => ScheduleClock::meetingStatus($schedule, $now),
            'attendance_window' => ScheduleClock::attendanceWindow($schedule, $now),
        ]);

        $cells = $schedules->mapWithKeys(fn ($schedule) => [$schedule->id => $this->statusRows($schedule, $students, $now)->keyBy('student_id')]);
        $rows = $students->map(function ($student) use ($schedules, $cells) {
            $statuses = $schedules->mapWithKeys(fn ($schedule) => [$schedule->id => $cells[$schedule->id][$student->id]['status'] ?? 'upcoming']);
            $times = $schedules->mapWithKeys(fn ($schedule) => [$schedule->id => $cells[$schedule->id][$student->id]['checked_in_at'] ?? null]);
            $total = $statuses->filter(fn ($s) => in_array($s, ['present', 'permission', 'sick', 'absent'], true))->count();
            $present = $statuses->filter(fn ($s) => $s === 'present')->count();
            return ['student_id' => $student->id, 'nis' => $student->nis, 'name' => $student->user?->name ?? 'Siswa',
                'statuses' => $statuses, 'times' => $times,
                'totals' => ['present' => $present, 'permission' => $statuses->filter(fn ($s) => $s === 'permission')->count(),
                    'sick' => $statuses->filter(fn ($s) => $s === 'sick')->count(), 'absent' => $statuses->filter(fn ($s) => $s === 'absent')->count()],
                'percent' => $total ? (int) round($present / $total * 100) : null];
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $perMeeting = $schedules->mapWithKeys(fn ($schedule) => [$schedule->id => $this->counts($cells[$schedule->id])]);

        return response()->json([
            'server_now' => $now->toIso8601String(), 'from' => $from, 'to' => $to,
            'classroom_id' => $classroomId, 'subject_id' => $input['subject_id'] ?? null,
            'classes' => $classes, 'subjects' => $subjectOptions,
            'meetings' => $meetings, 'per_meeting' => $perMeeting, 'rows' => $rows, 'codes' => self::CODES,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function regularClasses($user)
    {
        return $this->access->classes($user)->whereIn('grade', self::GRADES);
    }

    /** Siswa per kelas (yang boleh dilihat guru). */
    private function roster($user, array $classroomIds)
    {
        if (!$classroomIds) return collect();
        return $this->access->students($user)->whereIn('classroom_id', $classroomIds)->get()
            ->groupBy('classroom_id');
    }

    /** Status tiap siswa untuk satu pertemuan pada waktu $now. */
    private function statusRows(LearningSchedule $schedule, $students, CarbonImmutable $now)
    {
        $records = $schedule->attendanceRecords->keyBy('student_id');
        $window = ScheduleClock::attendanceWindow($schedule, $now);
        $order = ['waiting' => 0, 'absent' => 1, 'sick' => 2, 'permission' => 3, 'present' => 4, 'upcoming' => 5];
        return collect($students)->map(function (Student $student) use ($records, $window, $order) {
            $record = $records->get($student->id);
            $status = $record?->status ?? match ($window) { 'open' => 'waiting', 'closed' => 'absent', default => 'upcoming' };
            return ['student_id' => $student->id, 'name' => $student->user?->name ?? 'Siswa', 'nis' => $student->nis,
                'status' => $status, 'order' => $order[$status] ?? 9, 'reason' => $record?->reason,
                'checked_in_at' => $record?->checked_in_at?->timezone(ScheduleClock::TIMEZONE)->format('H:i'),
                'proof_url' => $record?->proof_path ? route('teacher.attendance.proof', $record->id) : null];
        })->values();
    }

    private function counts($rows): array
    {
        $rows = collect($rows);
        return ['total' => $rows->count()] + collect(array_keys(self::CODES))->mapWithKeys(fn ($key) => [$key => $rows->where('status', $key)->count()])->all();
    }
}
