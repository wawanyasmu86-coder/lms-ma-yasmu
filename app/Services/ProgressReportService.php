<?php

namespace App\Services;

use App\Models\{Answer, AssessmentAttempt, Assignment, AttendanceRecord, CurriculumAssessment, LearningModule, LearningObjective, JournalEntry, PracticeAttempt, Question, Score, Student, Submission, User};
use Illuminate\Support\Carbon;

final class ProgressReportService
{
    public function __construct(private readonly CurriculumAccess $access) {}

    public function options(User $user): array
    {
        return ['classes'=>$this->access->classes($user)->with('schoolYear')->get()->map(fn($c)=>['id'=>$c->id,'name'=>$c->name,'grade'=>$c->grade,'school_year_id'=>$c->school_year_id,'school_year'=>$c->schoolYear?->name]),
            'modules'=>$this->access->modules($user)->get(['id','title','grade','semester']),
            'students'=>$this->access->students($user)->get()->map(fn($s)=>['id'=>$s->id,'name'=>$s->user?->name,'nis'=>$s->nis,'nisn'=>$s->nisn,'classroom_id'=>$s->classroom_id]),
            'years'=>\App\Models\SchoolYear::query()->orderByDesc('starts_on')->get(['id','name','starts_on','ends_on'])];
    }

    public function build(User $user,array $filters): array
    {
        $classQuery = $this->access->classes($user);
        $classroom = !empty($filters['classroom_id']) ? $classQuery->with(['schoolYear','teacher'])->findOrFail($filters['classroom_id']) : null;
        $module = !empty($filters['module_id']) ? $this->access->modules($user)->findOrFail($filters['module_id']) : null;
        $moduleTeacher = $module?->teacher_id ? User::find($module->teacher_id)?->name : null;
        if ($classroom && $module && (int)$classroom->grade !== (int)$module->grade) abort(422,'Kelas tidak sesuai dengan jenjang modul yang dipilih.');
        $students = $this->access->students($user)->when($classroom,fn($q)=>$q->where('classroom_id',$classroom->id))
            ->when(!empty($filters['student_id']),fn($q)=>$q->whereKey($filters['student_id']))
            ->when(!empty($filters['school_year_id']),fn($q)=>$q->whereHas('classroom',fn($c)=>$c->where('school_year_id',$filters['school_year_id'])))
            ->when(!empty($filters['semester']) && $module,fn($q)=>$q->whereHas('classroom',fn($c)=>$c->where('grade',$module->grade)))
            ->orderBy('id')->limit(500)->get();
        if (!empty($filters['student_id'])) abort_unless($students->isNotEmpty(),404);
        $reports = $students->map(fn($student)=>$this->student($student,$module,$filters,$moduleTeacher))->values();
        $firstClass = $classroom ?? $students->first()?->classroom;
        $tps = $reports->flatMap(fn($report)=>$report['objectives'])->groupBy('id')->map(function($rows){$first=$rows->first();$values=$rows->pluck('percent')->filter(fn($value)=>$value!==null);return array_merge($first,['percent'=>$values->isNotEmpty()?round($values->avg(),1):null,
            'tuntas'=>$rows->where('status','tuntas')->count(),'perlu_pendampingan'=>$rows->where('status','perlu_pendampingan')->count(),'belum_tuntas'=>$rows->where('status','belum_tuntas')->count()]);})->values();
        $classStats = ['students'=>$reports->count(),'complete'=>$reports->filter(fn($r)=>$r['summary']['completion_percent']>=100)->count(),
            'incomplete'=>$reports->filter(fn($r)=>$r['summary']['completion_percent']<100)->count(),
            'average_score'=>$reports->filter(fn($r)=>$r['summary']['average_score']!==null)->avg('summary.average_score'),
            'average_completion'=>$reports->avg('summary.completion_percent'),
            'highest_tp'=>$this->tpExtreme($tps,'high'),'lowest_tp'=>$this->tpExtreme($tps,'low')];
        return ['generated_at'=>now('Asia/Jakarta')->toIso8601String(),'school'=>'MA Al-Musaa’adah','filters'=>$filters,
            'classroom'=>$firstClass ? ['id'=>$firstClass->id,'name'=>$firstClass->name,'grade'=>$firstClass->grade,'school_year'=>$firstClass->schoolYear?->name,'teacher'=>$firstClass->teacher?->name] : null,
            'module'=>$module ? ['id'=>$module->id,'title'=>$module->title,'description'=>$module->description,'semester'=>$module->semester,'grade'=>$module->grade,'teacher'=>$moduleTeacher] : null,
            'class_summary'=>$classStats,'tp_summary'=>$tps,'students'=>$reports];
    }

    private function student(Student $student,?LearningModule $module,array $filters,?string $moduleTeacher): array
    {
        $materialQuery = \App\Models\Material::query()->whereHas('module',fn($q)=>$q->where('grade',$student->classroom->grade));
        if ($module) $materialQuery->where('module_id',$module->id);
        elseif (!empty($filters['semester'])) $materialQuery->whereHas('module',fn($q)=>$q->where('semester',$filters['semester']));
        $materialIds = $materialQuery->pluck('id');
        $objectives = LearningObjective::with('indicators')->whereIn('material_id',$materialIds)->where('active',true)->orderBy('code')->get();
        $objectiveIds = $objectives->modelKeys();
        $assessmentQuery = CurriculumAssessment::whereIn('material_id',$materialIds)->whereNull('archived_at');
        $assessmentIds = $assessmentQuery->select('id');
        $attempts = AssessmentAttempt::with('assessment:id,title,material_id,type')
            ->where('student_id',$student->id)->whereIn('assessment_id',$assessmentIds)
            ->when(!empty($filters['from']),fn($q)=>$q->whereDate('finished_at','>=',$filters['from']))
            ->when(!empty($filters['to']),fn($q)=>$q->whereDate('finished_at','<=',$filters['to']))
            ->orderBy('finished_at')->get();
        $objectiveAttempt = [];
        foreach ($attempts as $attempt) foreach (($attempt->result['objectives'] ?? []) as $result) {
            if (!isset($result['id'])) continue;
            if (!isset($objectiveAttempt[$result['id']]) || $attempt->finished_at > $objectiveAttempt[$result['id']]['date']) {
                $objectiveAttempt[$result['id']] = ['date'=>$attempt->finished_at,'status'=>$result['status'] ?? null,'percent'=>$result['percent'] ?? null,'title'=>$attempt->assessment?->title];
            }
        }
        $indicatorIds = $objectives->flatMap(fn($tp)=>$tp->indicators->pluck('id'))->all();
        $journal = JournalEntry::query()->where('student_id',$student->id)->where('kind','iktp')->whereNotNull('status')
            ->whereIn('indicator_id',$indicatorIds)->orderByDesc('created_at')->get()->unique('indicator_id')->keyBy('indicator_id');
        $objectiveRows = $objectives->map(function($tp) use($journal,$objectiveAttempt) {
            $indicatorStatuses = $tp->indicators->map(fn($indicator)=>$journal->get($indicator->id)?->status);
            $statuses = $indicatorStatuses->filter();
            $assessment = $objectiveAttempt[$tp->id] ?? null;
            $journalFailed = $statuses->contains('belum_tuntas');
            $journalPassed = $indicatorStatuses->isNotEmpty() && $indicatorStatuses->every(fn($status)=>$status==='tuntas');
            $raw = $journalFailed ? 'belum_tuntas' : ($journalPassed ? 'tuntas' : ($assessment['status'] ?? 'belum_dinilai'));
            $status = $raw === 'tuntas' ? 'tuntas' : ($raw === 'belum_dinilai' ? 'belum_dinilai' : 'belum_tuntas');
            if ($status==='belum_tuntas' && isset($assessment['percent']) && $assessment['percent']>=60) $status='perlu_pendampingan';
            return ['id'=>$tp->id,'code'=>$tp->code,'name'=>$tp->name,'topic'=>$tp->topic,'material_id'=>$tp->material_id,
                'material'=>$tp->material?->title,'percent'=>$assessment['percent'] ?? null,'status'=>$status,
                'status_label'=>match($status){'tuntas'=>'Tuntas','perlu_pendampingan'=>'Perlu Pendampingan','belum_tuntas'=>'Belum Tuntas',default=>'Belum Dinilai'},
                'latest_assessment'=>$assessment['title'] ?? null,'assessed_at'=>isset($assessment['date']) ? Carbon::parse($assessment['date'])->toIso8601String() : null];
        });
        $practices = PracticeAttempt::with('material:id,title')->where('student_id',$student->id)->whereIn('material_id',$materialIds)
            ->whereNotNull('score')->when(!empty($filters['from']),fn($q)=>$q->whereDate('finished_at','>=',$filters['from']))
            ->when(!empty($filters['to']),fn($q)=>$q->whereDate('finished_at','<=',$filters['to']))->orderBy('finished_at')->get();
        $scores = Score::where('student_id',$student->id)->where(fn($q)=>$q->whereIn('answer_id',Answer::whereIn('question_id',Question::whereIn('material_id',$materialIds)->select('id'))->select('id'))
            ->orWhereIn('submission_id',Submission::whereIn('assignment_id',Assignment::whereIn('material_id',$materialIds)->select('id'))->select('id')))
            ->when(!empty($filters['from']),fn($q)=>$q->whereDate('created_at','>=',$filters['from']))
            ->when(!empty($filters['to']),fn($q)=>$q->whereDate('created_at','<=',$filters['to']))->orderBy('created_at')->get();
        $classStart = $student->classroom->schoolYear?->starts_on;
        $classEnd = $student->classroom->schoolYear?->ends_on;
        $scheduleQuery = \App\Models\LearningSchedule::where('classroom_id',$student->classroom_id)->where('status','scheduled');
        if ($module) $scheduleQuery->where('module_id',$module->id);
        if (!empty($filters['from'])) $scheduleQuery->whereDate('scheduled_date','>=',$filters['from']); elseif ($classStart) $scheduleQuery->whereDate('scheduled_date','>=',$classStart);
        if (!empty($filters['to'])) $scheduleQuery->whereDate('scheduled_date','<=',$filters['to']); elseif ($classEnd) $scheduleQuery->whereDate('scheduled_date','<=',$classEnd);
        $scheduleQuery->where(fn($q)=>$q->whereDate('scheduled_date','<',now('Asia/Jakarta')->toDateString())->orWhere(fn($today)=>$today->whereDate('scheduled_date',now('Asia/Jakarta')->toDateString())->where('start_time','<=',now('Asia/Jakarta')->format('H:i:s'))));
        $scheduleIds = $scheduleQuery->pluck('id');
        $attendance = AttendanceRecord::where('student_id',$student->id)->whereIn('schedule_id',$scheduleIds)->get();
        $scheduledCount = $scheduleIds->count();
        $presentCount = $attendance->where('status','present')->count();
        $completion = $objectiveRows->count() ? round($objectiveRows->where('status','tuntas')->count()/$objectiveRows->count()*100,1) : 0;
        $shownScores = $attempts->filter(fn($attempt)=>$attempt->web_published_at && isset($attempt->result['percent']))->map(fn($a)=>['label'=>$a->assessment?->title ?? 'Asesmen','type'=>str_contains(mb_strtolower($a->assessment?->title ?? ''),'diagn')?'Diagnosa':'Evaluasi','value'=>$a->result['percent'],'date'=>$a->finished_at?->toDateString()])->values();
        $shownScores = $shownScores->concat($practices->map(fn($p)=>['label'=>'Latihan · '.($p->material?->title ?? 'Materi'),'type'=>'Latihan','value'=>$p->score,'date'=>$p->finished_at?->toDateString()]))
            ->concat($scores->map(fn($score)=>['label'=>$score->title,'type'=>'Tugas','value'=>$score->value,'date'=>$score->created_at?->toDateString()]))->sortBy('date')->values();
        $average = $shownScores->avg('value');
        $reflectionQuery = \App\Models\ReflectionEntry::with('material:id,title')->where('student_id',$student->id)->whereIn('material_id',$materialIds);
        $reflectionCount = (clone $reflectionQuery)->count();
        $reflectionRows = $reflectionQuery->latest('created_at')->limit(5)->get()->map(fn($entry)=>[
            'material'=>$entry->material?->title,'date'=>$entry->created_at?->toDateString(),
            'difficult'=>trim((string)($entry->responses['difficult'] ?? '')),'questions'=>trim((string)($entry->responses['questions'] ?? '')),
            'plan'=>trim((string)($entry->responses['plan'] ?? ''))])->filter(fn($row)=>$row['difficult']||$row['questions']||$row['plan'])->values();
        $weak = $objectiveRows->whereIn('status',['belum_tuntas','perlu_pendampingan'])->pluck('name')->take(3)->all();
        $strong = $objectiveRows->where('status','tuntas')->pluck('name')->take(3)->all();
        $recommendation = $weak ? 'Remedial dan pendampingan pada: '.implode(', ',$weak).'.' : ($objectiveRows->isNotEmpty() ? 'Pengayaan atau latihan lanjutan pada TP yang telah tuntas.' : 'Tetapkan TP dan kumpulkan hasil asesmen untuk membuat rekomendasi.');
        $analysis = 'Ketuntasan '.number_format($completion,1,',','.').'% dari '. $objectiveRows->count().' TP yang ditetapkan.';
        if ($strong) $analysis .= ' TP yang telah tuntas: '.implode(', ',$strong).'.';
        if ($weak) $analysis .= ' Perlu pendampingan pada: '.implode(', ',$weak).'.';
        $reflectionDifficulties = $reflectionRows->pluck('difficult')->filter()->unique()->take(2)->all();
        if ($reflectionDifficulties) $analysis .= ' Dari refleksi, siswa menyebut kesulitan: '.implode('; ',$reflectionDifficulties).'.';
        if ($reflectionDifficulties && !$weak) $recommendation .= ' Bahas kembali bagian yang disebutkan siswa dalam refleksi.';
        return ['student'=>['id'=>$student->id,'name'=>$student->user?->name,'nis'=>$student->nis,'nisn'=>$student->nisn,'classroom'=>$student->classroom->name,
            'school_year'=>$student->classroom->schoolYear?->name,'semester'=>$module?->semester ?? ($filters['semester'] ?? null),'teacher'=>$moduleTeacher ?? $student->classroom->teacher?->name],
            'summary'=>['total_objectives'=>$objectiveRows->count(),'completed_objectives'=>$objectiveRows->where('status','tuntas')->count(),
                'incomplete_objectives'=>$objectiveRows->whereIn('status',['belum_tuntas','perlu_pendampingan'])->count(),'completion_percent'=>$completion,
                'average_score'=>$average===null?null:round($average,1),'attendance_percent'=>$scheduledCount?round($presentCount/$scheduledCount*100,1):null,
                'attendance'=>['scheduled'=>$scheduledCount,'present'=>$presentCount,'permission'=>$attendance->where('status','permission')->count(),
                    'sick'=>$attendance->where('status','sick')->count(),'not_recorded'=>max(0,$scheduledCount-$attendance->count())]],
            'objectives'=>$objectiveRows->values(),'scores'=>$shownScores,'analysis'=>$analysis,'recommendation'=>$recommendation,'reflections'=>$reflectionRows,
            'practice_count'=>$practices->count(),'assessment_count'=>$attempts->count(),'reflection_count'=>$reflectionCount];
    }

    private function tpExtreme($tps,string $mode): ?array
    {
        $scored = $tps->filter(fn($tp)=>$tp['percent']!==null);
        if ($scored->isEmpty()) return null;
        return $mode==='high' ? $scored->sortByDesc('percent')->first() : $scored->sortBy('percent')->first();
    }
}
