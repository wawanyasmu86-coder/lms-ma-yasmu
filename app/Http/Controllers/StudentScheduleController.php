<?php

namespace App\Http\Controllers;

use App\Models\{AttendanceAuditLog, AttendanceRecord, LearningSchedule, Student};
use App\Services\ScheduleClock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Log, Storage};
use Illuminate\Validation\ValidationException;

final class StudentScheduleController
{
    public function __construct(private readonly StudentWeb $web) {}

    public function schedule(Request $request)
    {
        $student = $this->web->student($request);
        $view = $request->query('view','week');
        abort_unless(in_array($view,['day','week','month'],true),404);
        $today = now(ScheduleClock::TIMEZONE);
        [$from,$to] = match($view) {
            'day'=>[$today->toDateString(),$today->toDateString()],
            'month'=>[$today->copy()->startOfMonth()->toDateString(),$today->copy()->endOfMonth()->toDateString()],
            default=>[$today->copy()->startOfWeek()->toDateString(),$today->copy()->endOfWeek()->toDateString()],
        };
        $schedules = $this->studentSchedules($student,$from,$to);
        $weekly = \App\Support\WeeklyTimetable::forClassroom($student->classroom()->with('schoolYear')->first());
        return $this->web->page(['screen'=>'schedule','student'=>$student,'studentSchedules'=>$schedules,'scheduleView'=>$view,'weeklyTimetable'=>$weekly]);
    }

    public function attendancePage(Request $request)
    {
        $student = $this->web->student($request);
        $from = now(ScheduleClock::TIMEZONE)->startOfDay()->toDateString();
        $to = now(ScheduleClock::TIMEZONE)->addDays(14)->toDateString();
        $schedules = $this->studentSchedules($student,$from,$to);
        return $this->web->page(['screen'=>'attendance','student'=>$student,'studentSchedules'=>$schedules]);
    }

    public function notifications(Request $request)
    {
        $student = $this->web->student($request);
        $today = now(ScheduleClock::TIMEZONE)->toDateString();
        $rows = LearningSchedule::with(['teacher:id,name','module:id,title','material:id,title','attendanceRecords'=>fn($q)=>$q->where('student_id',$student->id)])
            ->where('classroom_id',$student->classroom_id)->whereDate('scheduled_date',$today)->where('status','scheduled')->orderBy('start_time')->get()
            ->map(fn($row)=>$this->serialize($row,$student));
        $current = now(ScheduleClock::TIMEZONE);
        $reminders = $rows->filter(function($row) use($current) {
            $at = \Carbon\CarbonImmutable::parse($row['date'].' '.$row['start_time'],ScheduleClock::TIMEZONE);
            return $current->diffInMinutes($at,false) <= 30 && $current->diffInMinutes($at,false) >= -15;
        })->values();
        return response()->json(['schedules'=>$reminders,'server_now'=>$current->toIso8601String()])->header('Cache-Control','private, no-store');
    }

    public function submit(Request $request, string $id)
    {
        $student = $this->web->student($request);
        $input = $request->validate(['status'=>'required|in:present,permission,sick','reason'=>'nullable|string|max:1000',
            'proof'=>'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048','latitude'=>'nullable|numeric|between:-90,90','longitude'=>'nullable|numeric|between:-180,180']);
        if ($input['status'] !== 'present') {
            $request->validate(['reason'=>'required|string|min:3|max:1000','proof'=>'required|file|mimes:jpg,jpeg,png,pdf|max:2048']);
        }
        try {
            return DB::transaction(function () use ($request,$student,$id,$input) {
                $schedule = LearningSchedule::whereKey($id)->where('classroom_id',$student->classroom_id)->lockForUpdate()->firstOrFail();
                abort_if($schedule->status !== 'scheduled',409,'Jadwal ini dibatalkan.');
                $now = now(ScheduleClock::TIMEZONE);
                $window = ScheduleClock::attendanceWindow($schedule,\Carbon\CarbonImmutable::instance($now));
                if ($window !== 'open') throw ValidationException::withMessages(['attendance'=>$window === 'not_open' ? 'Presensi belum dibuka.' : 'Masa presensi telah berakhir.']);
                if (AttendanceRecord::where('schedule_id',$schedule->id)->where('student_id',$student->id)->exists()) abort(409,'Presensi untuk jadwal ini sudah tercatat dan tidak dapat diubah.');
                $proof = $input['status']==='present' ? null : $request->file('proof');
                $path = $proof ? Storage::disk('local')->putFile('attendance-proofs',$proof) : null;
                $record = AttendanceRecord::create(['schedule_id'=>$schedule->id,'student_id'=>$student->id,'status'=>$input['status'],
                    'reason'=>$input['status']==='present' ? null : trim($input['reason']),
                    'proof_path'=>$path,'proof_name'=>$proof ? mb_substr(basename($proof->getClientOriginalName()),0,170) : null,'proof_mime'=>$proof?->getMimeType(),'proof_bytes'=>$proof?->getSize(),
                    'checked_in_at'=>$now,'latitude'=>$input['latitude'] ?? null,'longitude'=>$input['longitude'] ?? null,'ip_address'=>$request->ip()]);
                AttendanceAuditLog::create(['attendance_record_id'=>$record->id,'actor_id'=>$student->user_id,'event'=>'attendance_submitted',
                    'metadata'=>['status'=>$record->status,'schedule_id'=>$schedule->id],'ip_address'=>$request->ip(),'user_agent'=>substr((string)$request->userAgent(),0,1000),'created_at'=>$now]);
                Log::info('student.attendance.submitted',['student_id'=>$student->id,'classroom_id'=>$student->classroom_id,'schedule_id'=>$schedule->id,
                    'status'=>$record->status,'endpoint'=>$request->path(),'status_code'=>201,'ip'=>$request->ip()]);
                return response()->json(['message'=>'Presensi berhasil dicatat pada pukul '.$now->format('H:i').' WIB.','checked_in_at'=>$now->toIso8601String(),'status'=>$record->status],201);
            },3);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $error) {
            return response()->json(['message'=>'Presensi untuk jadwal ini sudah tercatat dan tidak dapat diubah.'],409);
        } catch (\Throwable $error) {
            $status = $error instanceof \Illuminate\Validation\ValidationException ? 422
                : ($error instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $error->getStatusCode() : 500);
            Log::warning('student.attendance.submission.failed',['student_id'=>$student->id,'schedule_id'=>$id,'status_code'=>$status,'exception'=>$error::class,'ip'=>$request->ip()]);
            throw $error;
        }
    }

    private function studentSchedules(Student $student,string $from,string $to)
    {
        return LearningSchedule::with(['teacher:id,name','module:id,title','material:id,title','attendanceRecords'=>fn($q)=>$q->where('student_id',$student->id)])
            ->where('classroom_id',$student->classroom_id)->whereBetween('scheduled_date',[$from,$to])
            ->orderBy('scheduled_date')->orderBy('start_time')->get()->map(fn($row)=>$this->serialize($row,$student));
    }

    private function serialize(LearningSchedule $row,Student $student): array
    {
        return ['id'=>$row->id,'date'=>$row->scheduled_date->toDateString(),'day'=>$row->scheduled_date->translatedFormat('l'),'start_time'=>substr($row->start_time,0,5),
            'end_time'=>substr($row->end_time,0,5),'subject'=>$row->subject,'teacher'=>$row->teacher?->name ?? 'Guru','module'=>$row->module?->title,
            'material'=>$row->material?->title,'topic'=>$row->lesson_topic,'room'=>$row->room,'status'=>$row->status,
            'meeting_status'=>ScheduleClock::meetingStatus($row),'attendance_window'=>ScheduleClock::attendanceWindow($row),
            'attendance'=>$row->attendanceRecords->first()?->only(['id','status','reason','checked_in_at'])];
    }
}
