<?php

namespace App\Http\Controllers;

use App\Models\{Classroom, LearningSchedule, Material, User};
use App\Services\{CurriculumAccess, ScheduleClock};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Log};
use Illuminate\Validation\ValidationException;

final class TeacherScheduleController
{
    public function __construct(private readonly CurriculumAccess $access) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $range = $request->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d']);
        $from = $range['from'] ?? now(ScheduleClock::TIMEZONE)->startOfWeek()->toDateString();
        $to = $range['to'] ?? now(ScheduleClock::TIMEZONE)->endOfWeek()->toDateString();
        abort_if($from > $to,422,'Rentang tanggal tidak valid.');
        $classes = $this->access->classes($user)->with('schoolYear')->orderBy('name')->get();
        $modules = $this->access->modules($user)->with('materials')->orderBy('title')->get();
        $schedules = LearningSchedule::with(['classroom:id,name,school_year_id','teacher:id,name','module:id,title','material:id,title'])
            ->whereIn('classroom_id',$classes->modelKeys())->whereBetween('scheduled_date',[$from,$to])
            ->orderBy('scheduled_date')->orderBy('start_time')->get()->map(fn ($row)=>$this->serialize($row));
        Log::info('teacher.schedule.list.loaded',['user_id'=>$user->id,'role'=>$user->role,'from'=>$from,'to'=>$to,'count'=>$schedules->count(),'endpoint'=>$request->path(),'status_code'=>200]);
        return response()->json(['schedules'=>$schedules,'classes'=>$classes->map(fn($c)=>['id'=>$c->id,'name'=>$c->name,'grade'=>$c->grade,'school_year_id'=>$c->school_year_id]),
            'modules'=>$modules->map(fn($m)=>['id'=>$m->id,'title'=>$m->title,'grade'=>$m->grade,'semester'=>$m->semester]),
            'materials'=>$this->access->materials($user)->orderBy('title')->get(['id','module_id','title']),
            'teachers'=>$user->role==='admin'?User::where('role','teacher')->where('active',true)->orderBy('name')->get(['id','name']):collect([['id'=>$user->id,'name'=>$user->name]])]);
    }

    public function save(Request $request, ?string $id = null)
    {
        $user = $request->user();
        $input = $request->validate([
            'classroom_id'=>'required|integer','module_id'=>'nullable|uuid','material_id'=>'nullable|uuid',
            'subject'=>'nullable|string|max:120','scheduled_date'=>'required|date_format:Y-m-d',
            'start_time'=>'required|date_format:H:i','end_time'=>'required|date_format:H:i|after:start_time',
            'room'=>'nullable|string|max:100','lesson_topic'=>'nullable|string|max:3000',
            'status'=>'nullable|in:scheduled,cancelled','teacher_id'=>'nullable|integer',
        ]);
        $classroom = $this->access->classes($user)->findOrFail($input['classroom_id']);
        $module = empty($input['module_id']) ? null : $this->access->modules($user)->findOrFail($input['module_id']);
        if ($module && (int)$module->grade !== (int)$classroom->grade) throw ValidationException::withMessages(['module_id'=>'Jenjang modul tidak sesuai dengan kelas tujuan.']);
        if (!empty($input['material_id'])) {
            $material = $this->access->materials($user)->findOrFail($input['material_id']);
            if ($module && $material->module_id !== $module->id) throw ValidationException::withMessages(['material_id'=>'Materi tidak sesuai dengan modul yang dipilih.']);
            $module ??= $material->module;
        }
        if ($user->role === 'admin') {
            // Admin: guru pilihan, atau guru pengampu kursus mapel ini, atau guru kelas; bila tidak ada, admin sendiri.
            $courseTeacher = \App\Models\Subject::ready() ? \App\Models\Course::where('classroom_id',$classroom->id)
                ->where('subject_id',$module?->subject_id ?? \App\Models\Course::defaultSubjectFor($classroom->id))->value('teacher_id') : null;
            $teacherId = $input['teacher_id'] ?? $courseTeacher ?? $classroom->teacher_id;
            $teacher = $teacherId ? User::whereIn('role',['teacher','admin'])->whereKey($teacherId)->first() : null;
            if (isset($input['teacher_id']) && !$teacher) throw ValidationException::withMessages(['teacher_id'=>'Guru pengampu tidak ditemukan.']);
            $teacher ??= $user;
        } else {
            $teacher = $user;
        }
        $teacherId = $teacher->id;
        $row = $id ? LearningSchedule::whereIn('classroom_id',$this->access->classes($user)->select('id'))->findOrFail($id) : new LearningSchedule();
        if ($row->exists && $row->attendanceRecords()->exists()) {
            $immutable = ['classroom_id'=>(int)$row->classroom_id === (int)$classroom->id,'teacher_id'=>(int)$row->teacher_id === (int)$teacher->id,
                'scheduled_date'=>$row->scheduled_date->toDateString() === $input['scheduled_date'],'start_time'=>substr($row->start_time,0,5) === $input['start_time'],
                'end_time'=>substr($row->end_time,0,5) === $input['end_time'],'module_id'=>$row->module_id === $module?->id,
                'material_id'=>$row->material_id === ($input['material_id'] ?? null),'subject'=>$row->subject === (($input['subject'] ?? null) ?: ($module?->title ?? 'Pembelajaran')),
                'room'=>$row->room === ($input['room'] ?? null),'lesson_topic'=>$row->lesson_topic === ($input['lesson_topic'] ?? null)];
            abort_if(in_array(false,$immutable,true),409,'Jadwal yang sudah memiliki presensi hanya dapat dibatalkan.');
        }
        $this->assertNoOverlap($input,$teacherId,$row->exists ? $row->id : null);
        $row->fill(['classroom_id'=>$classroom->id,'teacher_id'=>$teacher->id,'module_id'=>$module?->id,'material_id'=>$input['material_id'] ?? null,
            'subject'=>($input['subject'] ?? null) ?: ($module?->title ?? 'Pembelajaran'),'scheduled_date'=>$input['scheduled_date'],
            'start_time'=>$input['start_time'],'end_time'=>$input['end_time'],'room'=>$input['room'] ?? null,
            'lesson_topic'=>$input['lesson_topic'] ?? null,'status'=>$input['status'] ?? 'scheduled'])->save();
        Log::info('teacher.schedule.saved',['user_id'=>$user->id,'schedule_id'=>$row->id,'classroom_id'=>$row->classroom_id,'status_code'=>$row->wasRecentlyCreated?201:200]);
        return response()->json($this->serialize($row->load(['classroom:id,name','teacher:id,name','module:id,title','material:id,title'])), $row->wasRecentlyCreated ? 201 : 200);
    }

    public function delete(Request $request, string $id)
    {
        $row = LearningSchedule::whereIn('classroom_id',$this->access->classes($request->user())->select('id'))->findOrFail($id);
        abort_if($row->attendanceRecords()->exists(),409,'Jadwal yang sudah memiliki data presensi tidak dapat dihapus. Ubah statusnya menjadi dibatalkan.');
        $row->delete();
        return response()->noContent();
    }

    public function copyWeek(Request $request, string $id)
    {
        $row = LearningSchedule::whereIn('classroom_id',$this->access->classes($request->user())->select('id'))->findOrFail($id);
        abort_if($row->status === 'cancelled',422,'Jadwal yang dibatalkan tidak dapat disalin.');
        $date = $row->scheduled_date->addWeek()->toDateString();
        $input = ['classroom_id'=>$row->classroom_id,'scheduled_date'=>$date,'start_time'=>$row->start_time,'end_time'=>$row->end_time];
        $this->assertNoOverlap($input,$row->teacher_id,null);
        $copy = $row->replicate();
        $copy->scheduled_date = $date;
        $copy->save();
        Log::info('teacher.schedule.copied',['user_id'=>$request->user()->id,'source_id'=>$row->id,'schedule_id'=>$copy->id]);
        return response()->json($this->serialize($copy->load(['classroom:id,name','teacher:id,name','module:id,title','material:id,title'])),201);
    }

    public function attendance(Request $request)
    {
        $user = $request->user();
        $filters = $request->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d','classroom_id'=>'nullable|integer','module_id'=>'nullable|uuid','student_id'=>'nullable|integer','teacher_id'=>'nullable|integer','school_year_id'=>'nullable|integer','semester'=>'nullable|integer|in:1,2']);
        $classes = $this->access->classes($user);
        if (!empty($filters['school_year_id'])) $classes->where('school_year_id',$filters['school_year_id']);
        $query = LearningSchedule::with(['classroom:id,name','teacher:id,name','module:id,title','material:id,title','attendanceRecords.student.user:id,name,username'])
            ->whereIn('classroom_id',$classes->select('id'))->where('status','scheduled');
        if (!empty($filters['from'])) $query->whereDate('scheduled_date','>=',$filters['from']);
        if (!empty($filters['to'])) $query->whereDate('scheduled_date','<=',$filters['to']);
        if (!empty($filters['classroom_id'])) $query->where('classroom_id',$filters['classroom_id']);
        if (!empty($filters['teacher_id'])) $query->where('teacher_id',$filters['teacher_id']);
        if (!empty($filters['module_id'])) $query->where('module_id',$filters['module_id']);
        elseif (!empty($filters['semester'])) $query->whereIn('module_id',$this->access->modules($user)->where('semester',$filters['semester'])->select('id'));
        $schedules = $query->orderByDesc('scheduled_date')->orderByDesc('start_time')->limit(250)->get();
        $students = $this->access->students($user)->when(!empty($filters['classroom_id']),fn($q)=>$q->where('classroom_id',$filters['classroom_id']))
            ->when(!empty($filters['school_year_id']),fn($q)=>$q->whereHas('classroom',fn($c)=>$c->where('school_year_id',$filters['school_year_id'])))->orderBy('id')->get();
        $records = $schedules->flatMap(function ($schedule) use ($students,$filters) {
            $roster = $students->where('classroom_id',$schedule->classroom_id);
            if (!empty($filters['student_id'])) $roster = $roster->where('id',(int)$filters['student_id']);
            $byStudent = $schedule->attendanceRecords->keyBy('student_id');
            return $roster->map(function ($student) use ($schedule,$byStudent) {
                $record = $byStudent->get($student->id);
                $isPast = ScheduleClock::startsAt($schedule)->lte(now(ScheduleClock::TIMEZONE));
                return ['schedule_id'=>$schedule->id,'date'=>$schedule->scheduled_date->toDateString(),'start_time'=>$schedule->start_time,'end_time'=>$schedule->end_time,
                    'subject'=>$schedule->subject,'module'=>$schedule->module?->title,'classroom'=>$schedule->classroom?->name,'classroom_id'=>$schedule->classroom_id,
                    'teacher'=>$schedule->teacher?->name,'student_id'=>$student->id,'student_name'=>$student->user?->name ?? 'Siswa','record_id'=>$record?->id,
                    'status'=>$record?->status ?? ($isPast?'absent':'upcoming'),'checked_in_at'=>$record?->checked_in_at?->timezone(ScheduleClock::TIMEZONE)->format('Y-m-d H:i:s'),
                    'reason'=>$record?->reason,'proof_url'=>$record ? route('teacher.attendance.proof',$record->id) : null];
            });
        })->values();
        $stats = ['present'=>$records->where('status','present')->count(),'permission'=>$records->where('status','permission')->count(),
            'sick'=>$records->where('status','sick')->count(),'absent'=>$records->where('status','absent')->count(),'upcoming'=>$records->where('status','upcoming')->count()];
        $trends = $records->groupBy('date')->map(fn($rows,$date)=>['date'=>$date,'present'=>$rows->where('status','present')->count(),'permission'=>$rows->where('status','permission')->count(),'sick'=>$rows->where('status','sick')->count(),'absent'=>$rows->where('status','absent')->count(),'upcoming'=>$rows->where('status','upcoming')->count()])->values();
        $recentEvents = $records->filter(fn($row)=>$row['record_id'] && $row['checked_in_at'] && $row['checked_in_at'] >= now(ScheduleClock::TIMEZONE)->subMinutes(10)->format('Y-m-d H:i:s'))->values();
        Log::info('teacher.attendance.list.loaded',['user_id'=>$user->id,'role'=>$user->role,'count'=>$records->count(),'endpoint'=>$request->path(),'status_code'=>200]);
        $teachers = $user->role==='admin' ? User::where('role','teacher')->where('active',true)->orderBy('name')->get(['id','name']) : collect([['id'=>$user->id,'name'=>$user->name]]);
        return response()->json(['records'=>$records,'stats'=>$stats,'trends'=>$trends,'recent_events'=>$recentEvents,'classes'=>$classes->get(['id','name','school_year_id']),
            'modules'=>$this->access->modules($user)->get(['id','title','semester']),'students'=>$students->map(fn($s)=>['id'=>$s->id,'name'=>$s->user?->name,'classroom_id'=>$s->classroom_id]),
            'teachers'=>$teachers,'years'=>\App\Models\SchoolYear::whereIn('id',$classes->select('school_year_id'))->orderByDesc('starts_on')->get(['id','name'])]);
    }

    public function proof(Request $request, string $id)
    {
        $record = \App\Models\AttendanceRecord::with('schedule')->findOrFail($id);
        abort_unless($this->access->classes($request->user())->whereKey($record->schedule->classroom_id)->exists(),403);
        abort_unless($record->proof_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($record->proof_path),404);
        $path = \Illuminate\Support\Facades\Storage::disk('local')->path($record->proof_path);
        $safeName = preg_replace('/[^A-Za-z0-9._-]/','_',mb_substr(basename((string)$record->proof_name),0,120));
        return response()->file($path,['Content-Type'=>$record->proof_mime,'Content-Disposition'=>'inline; filename="'.$safeName.'"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    private function assertNoOverlap(array $input, int $teacherId, ?string $ignoreId): void
    {
        $overlap = LearningSchedule::query()->whereDate('scheduled_date',$input['scheduled_date'])->where('status','!=','cancelled')
            ->where(fn($q)=>$q->where('classroom_id',$input['classroom_id'])->orWhere('teacher_id',$teacherId))
            ->where('start_time','<',$input['end_time'])->where('end_time','>',$input['start_time'])
            ->when($ignoreId,fn($q)=>$q->where('id','!=',$ignoreId))->exists();
        if ($overlap) throw ValidationException::withMessages(['start_time'=>'Jadwal bertabrakan dengan jadwal kelas atau guru yang sudah tersimpan.']);
    }

    private function serialize(LearningSchedule $row): array
    {
        return ['id'=>$row->id,'classroom_id'=>$row->classroom_id,'classroom'=>$row->classroom?->name,'teacher_id'=>$row->teacher_id,'teacher'=>$row->teacher?->name,
            'module_id'=>$row->module_id,'module'=>$row->module?->title,'material_id'=>$row->material_id,'material'=>$row->material?->title,'subject'=>$row->subject,
            'scheduled_date'=>$row->scheduled_date->toDateString(),'day'=>$row->scheduled_date->translatedFormat('l'),'start_time'=>substr($row->start_time,0,5),
            'end_time'=>substr($row->end_time,0,5),'room'=>$row->room,'lesson_topic'=>$row->lesson_topic,'status'=>$row->status,
            'meeting_status'=>ScheduleClock::meetingStatus($row),'attendance_window'=>ScheduleClock::attendanceWindow($row)];
    }
}
