<?php

namespace App\Http\Controllers;

use App\Models\{AssessmentAttempt, AssessmentPublish, AssessmentPublicationView, AssessmentRevision, CurriculumAssessment, JournalEntry, LearningModule, LearningObjective, Material, ObjectiveIndicator, Reflection, Student, StudentLearningEvidence};
use App\Services\{AssessmentScoring, CurriculumAccess, CurriculumAttempts, CurriculumBank, LearningProfileRecorder, SchoolIdentity};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class CurriculumPanel
{
    public function __construct(private readonly CurriculumAccess $access,private readonly CurriculumAttempts $attempts) {}

    public function catalog(Request $request)
    {
        $user = $request->user();
        $context = ['user_id'=>$user->id,'role'=>$user->role,'endpoint'=>$request->path(),'ip'=>$request->ip()];
        try {
            AssessmentPublish::synchronizeStatuses();
            $modules = $this->access->modules($user)->get(['id','title','grade','semester','published','teacher_id']);
            $materials = $this->access->materials($user)->get();
            $objectives = LearningObjective::whereIn('material_id',$materials->modelKeys())->where('active',true)->orderBy('code')->get();
            $assessments = $this->access->assessments($user)->latest()->get();
            Log::info('teacher.curriculum.materials.loaded',$context + ['modules_count'=>$modules->count(),
                'materials_count'=>$materials->count(),'status_code'=>200]);
            return response()->json([
                'modules'=>$modules,
                'materials'=>$materials->map(fn ($m)=>['id'=>$m->id,'title'=>$m->title,'module_id'=>$m->module_id,
                    'grade'=>$m->module->grade,'phase'=>(int) $m->module->grade === 10 ? 'E' : 'F','semester'=>$m->module->semester]),
                'objectives'=>$objectives,'indicators'=>ObjectiveIndicator::whereIn('objective_id',$objectives->modelKeys())
                    ->where('active',true)->get(),
                'assessments'=>$assessments,
                'classes'=>$this->access->classes($user)->whereHas('schoolYear',fn ($q)=>$q->where('active',true))->get(['id','name','grade']),
                'students'=>$this->activeStudents($user)->get()->map(fn ($student)=>[
                    'id'=>$student->id,'name'=>$student->user->name,'classroom_id'=>$student->classroom_id,
                    'classroom'=>$student->classroom->name,'grade'=>$student->classroom->grade,
                ]),
                'publications'=>$this->publicationMonitoring($user,$assessments),
                'school'=>SchoolIdentity::id(),'verbs'=>array_values(array_unique(array_column(CurriculumBank::catalog(),'verb'))),'kko'=>CurriculumBank::catalog(),
            ]);
        } catch (\Throwable $error) {
            Log::error('teacher.curriculum.materials.failed',$context + ['status_code'=>500,'exception'=>$error::class]);
            throw $error;
        }
    }

    private function criterion(array $data): array
    {
        return Validator::make($data,[
            'mode'=>'required|in:score,percent',
            'minimum'=>'required|numeric|min:0|max:10000',
            'excellent'=>'required|numeric|min:0|max:100',
            'labels'=>'nullable|array:below,pass,excellent',
            'labels.*'=>'required|string|max:60',
        ])->after(function ($v) use ($data) {
            if (($data['mode'] ?? null) === 'percent' && is_numeric($data['minimum'] ?? null)
                && ((float) $data['minimum'] > 100 || (float) ($data['excellent'] ?? 0) < (float) $data['minimum'])) {
                $v->errors()->add('minimum','Ambang persentase maksimal 100 dan tidak melebihi ambang predikat Sangat Baik.');
            }
        })->validate();
    }

    public function objective(Request $request, ?string $id = null)
    {
        $data = $request->validate([
            'material_id'=>'required|uuid','code'=>'required|string|max:40','name'=>'required|string|max:255',
            'description'=>'required|string|max:5000','topic'=>'required|string|max:180','kko'=>['required',Rule::in(array_column(CurriculumBank::catalog(),'verb'))],
            'criterion'=>'required|array','generate'=>'sometimes|boolean',
        ]);
        $this->access->materials($request->user())->findOrFail($data['material_id']);
        $tp = $id ? $this->ownedObjective($request,$id) : new LearningObjective();
        abort_if($tp->exists && $tp->material_id !== $data['material_id'],422,'Materi TP yang sudah dibuat tidak dapat dipindahkan.');
        Validator::make($data,['code'=>[Rule::unique('learning_objectives','code')
            ->where('material_id',$data['material_id'])->ignore($tp->id)]])->validate();
        $data['criterion'] = $this->criterion($data['criterion']);
        $generate = !$tp->exists || ($data['generate'] ?? false);
        unset($data['generate']);
        DB::transaction(function () use ($tp,$data,$generate) {
            $tp->fill($data)->save();
            if ($generate) foreach (CurriculumBank::indicators($tp->kko,$tp->topic) as $text) {
                ObjectiveIndicator::firstOrCreate(['objective_id'=>$tp->id,'description'=>$text,'active'=>true]);
            }
        });
        return response()->json($tp);
    }

    private function ownedObjective(Request $request, string $id): LearningObjective
    {
        return LearningObjective::where('active',true)->whereIn('material_id',
            $this->access->materials($request->user())->select('id'))->findOrFail($id);
    }

    public function archiveObjective(Request $request, string $id)
    {
        $this->ownedObjective($request,$id)->update(['active'=>false]);
        return response()->noContent();
    }

    public function indicator(Request $request, string $objective, ?string $id = null)
    {
        $tp = $this->ownedObjective($request,$objective);
        $values = $request->validate(['description'=>'required|string|max:500']);
        $row = $id ? ObjectiveIndicator::where('objective_id',$tp->id)->where('active',true)->findOrFail($id)
            : new ObjectiveIndicator(['objective_id'=>$tp->id]);
        $row->fill($values)->save();
        return response()->json($row);
    }

    public function archiveIndicator(Request $request, string $objective, string $id)
    {
        $tp = $this->ownedObjective($request,$objective);
        ObjectiveIndicator::where('objective_id',$tp->id)->findOrFail($id)->update(['active'=>false]);
        return response()->noContent();
    }

    public function assessment(Request $request, ?string $id = null)
    {
        $data = $request->validate([
            'material_id'=>'required|uuid','classroom_id'=>'nullable|integer','type'=>'required|in:formatif,sumatif,diagnostik,remedial',
            'title'=>'required|string|max:255','meeting'=>'nullable|required_if:type,formatif|integer|min:1|max:500',
            'question_count'=>'required|integer|min:1|max:100','questions'=>'required|array|min:1|max:100',
            'target_student_id'=>'nullable|required_if:type,remedial|prohibited_unless:type,remedial|integer','criterion'=>'nullable|array','publish'=>'required|boolean',
            'questions.*.type'=>'required|in:multiple,boolean,short,match,essay',
            'questions.*.objective_id'=>'required|uuid','questions.*.indicator_id'=>'nullable|uuid',
            'questions.*.difficulty'=>'nullable|in:mudah,sedang,sulit','questions.*.prompt'=>'required|string|max:5000','questions.*.weight'=>'required|numeric|min:0.01|max:100',
        ]);
        abort_if($data['publish'],422,'Simpan asesmen sebagai draf, lalu gunakan Publikasikan untuk memilih kelas dan jadwal.');
        abort_unless(count($data['questions']) === (int) $data['question_count'],422,'Jumlah soal tidak sesuai.');
        $user = $request->user();
        $material = $this->access->materials($user)->findOrFail($data['material_id']);
        if (!empty($data['classroom_id'])) {
            $this->access->classes($user)->where('grade',$material->module->grade)->findOrFail($data['classroom_id'] ?? 0);
        }
        if ($data['type'] === 'remedial') {
            $target = $this->access->students($user)->findOrFail($data['target_student_id']);
            abort_unless((int) $target->classroom->grade === (int) $material->module->grade,422,'Kelas murid tidak cocok dengan materi.');
            abort_if(!empty($data['classroom_id']) && (int) $data['classroom_id'] !== (int) $target->classroom_id,422,'Murid tidak terdaftar di rombel ini.');
            $data['classroom_id'] = $target->classroom_id;
        }
        $row = $id ? $this->access->assessments($user)->findOrFail($id) : new CurriculumAssessment(['author_id'=>$user->id]);
        abort_if($row->published_at,409,'Asesmen terbit dikunci untuk menjaga riwayat. Buat versi baru bila perlu.');
        $tps = LearningObjective::where('material_id',$material->id)->where('active',true)->orderBy('code')->get()->keyBy('id');
        $indicators = ObjectiveIndicator::whereIn('objective_id',$tps->keys())->where('active',true)->get()->groupBy('objective_id');
        $questions = [];
        foreach ($data['questions'] as $index=>$q) {
            $raw = $request->input("questions.{$index}",[]);
            abort_unless($tps->has($q['objective_id']),422,'TP pada soal tidak cocok dengan materi.');
            if (!empty($q['indicator_id'])) abort_unless($indicators->get($q['objective_id'],collect())
                ->contains('id',$q['indicator_id']),422,'IKTP pada soal tidak cocok dengan TP.');
            abort_if(in_array($data['type'],['diagnostik','remedial'],true) && empty($q['indicator_id']),422,'Setiap soal diagnostik atau remedial memerlukan IKTP.');
            $q['difficulty'] ??= 'sedang';
            $q['weight'] = (float) $q['weight'];
            $q['id'] = (string) Str::uuid();
            $questions[] = $q + $this->questionKey($q['type'],$raw,$index+1);
        }
        $coverage = array_unique(array_column($questions,'objective_id'));
        if (in_array($data['type'],['sumatif','remedial'],true)) {
            abort_unless(count($coverage) === 1,422,'Asesmen sumatif atau remedial mencakup tepat satu TP.');
        }
        $criterion = isset($data['criterion']) ? $this->criterion($data['criterion']) : null;
        $remediatesAttemptId = null;
        if ($data['type'] === 'remedial') {
            $objectiveId = reset($coverage);
            $prior = AssessmentAttempt::where('student_id',$target->id)
                ->whereIn('assessment_id',CurriculumAssessment::where('type','sumatif')->select('id'))
                ->latest('finished_at')->orderByDesc('id')->get()->first(function ($attempt) use ($objectiveId) {
                    return collect($attempt->result['objectives'])->contains(fn ($tp)=>
                        $tp['id'] === $objectiveId && $tp['status'] !== 'belum_dinilai');
                });
            $previousTp = $prior ? collect($prior->result['objectives'])->firstWhere('id',$objectiveId) : null;
            abort_unless(($previousTp['status'] ?? null) === 'belum_tuntas',422,'Terbitkan remedial untuk TP dengan hasil sumatif belum tuntas.');
            $remediatesAttemptId = $prior->id;
            $original = CurriculumAssessment::findOrFail($prior->assessment_id)->definition;
            $criterion = $original['criterion'] ?? collect($original['objectives'])->firstWhere('id',$objectiveId)['criterion'];
        }
        $objectives = [];
        foreach ($coverage as $objectiveId) {
            $tp = $tps[$objectiveId];
            $weights = array_sum(array_column(array_filter($questions,fn ($q)=>$q['objective_id']===$tp->id),'weight'));
            $rule = $criterion ?? $tp->criterion;
            abort_if($rule['mode'] === 'score' && $rule['minimum'] > $weights,422,
                "Ambang skor mentah {$tp->code} melebihi bobot soal {$weights}.");
            $objectives[] = $tp->only(['id','code','name','criterion']) + [
                'indicators'=>$indicators->get($tp->id,collect())->map(fn ($i)=>$i->only(['id','description']))->values()->all(),
            ];
        }
        $definition = ['material_title'=>$material->title,'grade'=>$material->module->grade,'semester'=>$material->module->semester,
            'objectives'=>$objectives,'questions'=>$questions,'criterion'=>$criterion,'question_count'=>count($questions)];
        if ($remediatesAttemptId) $definition['remediates_attempt_id'] = $remediatesAttemptId;
        DB::transaction(function () use ($row,$data,$definition) {
            if ($row->exists) {
                $locked = CurriculumAssessment::lockForUpdate()->findOrFail($row->id);
                abort_if($locked->published_at,409,'Asesmen telah diterbitkan.');
            }
            $row->fill(collect($data)->only(['material_id','classroom_id','target_student_id','type','title','meeting'])->all()
                + ['target_student_id'=>null,'definition'=>$definition])->save();
        });
        return response()->json($row);
    }

    public function publishAssessment(Request $request,string $id)
    {
        $data = $request->validate([
            'class_ids'=>'required|array|min:1|max:50','class_ids.*'=>'required|integer|distinct|exists:classrooms,id',
            'student_ids'=>'sometimes|array|max:500','student_ids.*'=>'required|integer|distinct|exists:students,id',
            'publish_date'=>'required|date','due_date'=>'nullable|date|after:publish_date','auto_score'=>'required|boolean',
        ]);
        $user = $request->user();
        $assessment = $this->access->assessments($user)->findOrFail($id);
        $material = $this->access->materials($user)->findOrFail($assessment->material_id);
        abort_unless($material->published && $material->module->published,422,'Publikasikan materi sebelum membagikan asesmen.');
        $classes = $this->access->classes($user)->whereIn('id',$data['class_ids'])
            ->where('grade',$material->module->grade)->whereHas('schoolYear',fn ($q)=>$q->where('active',true))->get();
        abort_unless($classes->count() === count($data['class_ids']),403,'Kelas harus merupakan kelas aktif yang Anda ampu dan sesuai tingkat materi.');

        $studentIds = collect($data['student_ids'] ?? [])->map(fn ($id)=>(int) $id)->values();
        $students = $studentIds->isEmpty() ? collect() : $this->activeStudents($user)
            ->whereIn('id',$studentIds)->whereIn('classroom_id',$classes->modelKeys())->get();
        abort_unless($students->count() === $studentIds->count(),403,'Pilih siswa aktif dari kelas tujuan yang Anda ampu.');
        if ($studentIds->isEmpty()) abort_if($this->activeStudents($user)->whereIn('classroom_id',$classes->modelKeys())->doesntExist(),
            422,'Kelas terpilih belum memiliki siswa aktif.');
        if ($assessment->type === 'remedial') {
            abort_unless($studentIds->count() === 1 && (int) $studentIds->first() === (int) $assessment->target_student_id,
                422,'Asesmen remedial hanya dapat dibagikan kepada siswa sasaran.');
        }

        $publishDate = \Illuminate\Support\Carbon::parse($data['publish_date']);
        $dueDate = !empty($data['due_date']) ? \Illuminate\Support\Carbon::parse($data['due_date']) : null;
        abort_if($dueDate && !$dueDate->greaterThan($publishDate),422,'Tanggal berakhir harus setelah tanggal mulai.');
        $targets = $studentIds->isEmpty()
            ? $classes->map(fn ($class)=>['class_id'=>$class->id,'student_id'=>null])
            : $students->map(fn ($student)=>['class_id'=>$student->classroom_id,'student_id'=>$student->id]);

        $rows = DB::transaction(function () use ($assessment,$user,$targets,$publishDate,$dueDate,$data) {
            $locked = CurriculumAssessment::lockForUpdate()->findOrFail($assessment->id);
            abort_if($locked->archived_at,409,'Asesmen sudah diarsipkan.');
            foreach ($targets as $target) {
                $conflict = AssessmentPublish::where('assessment_id',$locked->id)->where('class_id',$target['class_id'])
                    ->whereIn('status',['published','active'])
                    ->where(fn ($q)=>$target['student_id'] === null ? $q : $q->whereNull('student_id')->orWhere('student_id',$target['student_id']))
                    ->exists();
                abort_if($conflict,409,'Asesmen ini masih terbuka untuk salah satu target. Tutup atau tunggu sampai selesai sebelum menerbitkan ulang.');
            }
            $batch = (string) Str::uuid();
            $status = $publishDate->greaterThan(now()) ? 'published' : 'active';
            $rows = $targets->map(fn ($target)=>AssessmentPublish::create([
                'batch_id'=>$batch,'assessment_id'=>$locked->id,'teacher_id'=>$user->id,
                'class_id'=>$target['class_id'],'student_id'=>$target['student_id'],
                'publish_date'=>$publishDate,'due_date'=>$dueDate,'status'=>$status,'auto_score'=>$data['auto_score'],
            ]));
            if (!$locked->published_at) $locked->update(['published_at'=>now()]);
            return $rows;
        },3);
        Log::info('teacher.assessment.published',['teacher_id'=>$user->id,'assessment_id'=>$assessment->id,
            'batch_id'=>$rows->first()->batch_id,'target_count'=>$rows->count(),'class_count'=>$classes->count(),
            'endpoint'=>$request->path(),'status_code'=>201,'ip'=>$request->ip()]);
        return response()->json(['batch_id'=>$rows->first()->batch_id,'status'=>$rows->first()->status,'count'=>$rows->count()],201);
    }

    public function reschedulePublication(Request $request,string $batch)
    {
        $data = $request->validate(['publish_date'=>'required|date','due_date'=>'nullable|date|after:publish_date','auto_score'=>'required|boolean']);
        $rows = $this->ownedPublicationBatch($request,$batch);
        abort_if($rows->isEmpty(),404);
        abort_unless($rows->every(fn ($row)=>in_array($row->status,['published','active'],true)),
            409,'Hanya jadwal distribusi yang masih aktif dapat diubah.');
        abort_if(AssessmentAttempt::whereIn('assessment_publish_id',$rows->modelKeys())->exists()
            || AssessmentPublicationView::whereIn('assessment_publish_id',$rows->modelKeys())->exists(),
            409,'Jadwal tidak dapat diubah setelah siswa membuka atau mulai mengerjakan asesmen.');
        $start = \Illuminate\Support\Carbon::parse($data['publish_date']);
        $due = !empty($data['due_date']) ? \Illuminate\Support\Carbon::parse($data['due_date']) : null;
        abort_if($due && !$due->greaterThan($start),422,'Tanggal berakhir harus setelah tanggal mulai.');
        $status = $due && $due->lessThanOrEqualTo(now()) ? 'closed' : ($start->greaterThan(now()) ? 'published' : 'active');
        if (in_array($status,['published','active'],true)) foreach ($rows as $publication) {
            $conflict = AssessmentPublish::where('assessment_id',$publication->assessment_id)->where('class_id',$publication->class_id)
                ->whereNotIn('id',$rows->modelKeys())->whereIn('status',['published','active'])
                ->where(fn ($q)=>$publication->student_id === null ? $q : $q->whereNull('student_id')->orWhere('student_id',$publication->student_id))
                ->exists();
            abort_if($conflict,409,'Jadwal berbenturan dengan distribusi lain yang masih aktif untuk kelas atau siswa ini.');
        }
        AssessmentPublish::whereIn('id',$rows->modelKeys())->update([
            'publish_date'=>$start,'due_date'=>$due,'auto_score'=>$data['auto_score'],'status'=>$status,'updated_at'=>now(),
        ]);
        return response()->json(['updated'=>$rows->count(),'status'=>$status]);
    }

    public function closePublication(Request $request,string $batch)
    {
        $rows = $this->ownedPublicationBatch($request,$batch);
        abort_if($rows->isEmpty(),404);
        $count = AssessmentPublish::whereIn('id',$rows->modelKeys())->whereNotIn('status',['closed','archived'])
            ->update(['status'=>'closed','updated_at'=>now()]);
        Log::info('teacher.assessment.publication.closed',['teacher_id'=>$request->user()->id,'batch_id'=>$batch,
            'publication_count'=>$count,'endpoint'=>$request->path(),'status_code'=>200,'ip'=>$request->ip()]);
        return response()->json(['closed'=>$count]);
    }

    private function ownedPublicationBatch(Request $request,string $batch)
    {
        return AssessmentPublish::where('batch_id',$batch)->when($request->user()->role !== 'admin',fn ($q)=>$q
            ->where('teacher_id',$request->user()->id)
            ->whereIn('class_id',$this->access->classes($request->user())->select('id')))->get();
    }

    private function activeStudents($user)
    {
        return $this->access->students($user)->whereHas('user',fn ($q)=>$q->where('active',true))
            ->whereHas('classroom.schoolYear',fn ($q)=>$q->where('active',true));
    }

    private function publicationMonitoring($user,$assessments): array
    {
        $rows = AssessmentPublish::whereIn('assessment_id',$assessments->modelKeys())->with(['assessment','classroom','teacher'])
            ->orderByDesc('created_at')->get();
        if ($rows->isEmpty()) return [];
        $roster = $this->activeStudents($user)->whereIn('classroom_id',$rows->pluck('class_id')->unique())
            ->get()->groupBy('classroom_id');
        $attempts = AssessmentAttempt::whereIn('assessment_publish_id',$rows->modelKeys())->get()->groupBy('assessment_publish_id');
        $views = AssessmentPublicationView::whereIn('assessment_publish_id',$rows->modelKeys())->get()->groupBy('assessment_publish_id');
        return $rows->groupBy('batch_id')->map(function ($batch) use ($roster,$attempts,$views) {
            $details = [];
            $targets = $opened = $submitted = $graded = $pending = 0;
            foreach ($batch as $publication) {
                $students = $roster->get($publication->class_id,collect());
                if ($publication->student_id !== null) $students = $students->where('id',$publication->student_id)->values();
                $publicationAttempts = $attempts->get($publication->id,collect())->keyBy('student_id');
                $publicationViews = $views->get($publication->id,collect())->keyBy('student_id');
                foreach ($students as $student) {
                    $attempt = $publicationAttempts->get($student->id);
                    $view = $publicationViews->get($student->id);
                    $status = !$attempt ? ($view ? 'Sudah dibuka' : 'Belum dibuka')
                        : (($attempt->result['status'] ?? null) === 'belum_dinilai' ? 'Menunggu penilaian'
                            : ($attempt->web_published_at ? 'Sudah dinilai' : 'Nilai belum diterbitkan'));
                    $details[] = ['student_id'=>$student->id,'attempt_id'=>$attempt?->id,'name'=>$student->user->name,'classroom'=>$student->classroom->name,
                        'status'=>$status,'opened_at'=>$view?->opened_at,'submitted_at'=>$attempt?->finished_at,
                        'score'=>$attempt?->web_published_at ? ($attempt->result['percent'] ?? null) : null];
                    if ($view || $attempt) $opened++;
                    if ($attempt) $submitted++;
                    if ($attempt && ($attempt->result['status'] ?? null) === 'belum_dinilai') $pending++;
                    if ($attempt && $attempt->web_published_at) $graded++;
                    $targets++;
                }
            }
            return ['batch_id'=>$batch->first()->batch_id,'assessment_id'=>$batch->first()->assessment_id,
                'assessment'=>$batch->first()->assessment?->title,'type'=>$batch->first()->assessment?->type,
                'material'=>$batch->first()->assessment?->definition['material_title'] ?? 'Materi',
                'teacher'=>$batch->first()->teacher?->name ?? 'Guru','publish_date'=>$batch->first()->publish_date,
                'due_date'=>$batch->first()->due_date,'status'=>$batch->first()->status,'auto_score'=>$batch->first()->auto_score,
                'target'=>$targets,'opened'=>$opened,'submitted'=>$submitted,'unstarted'=>max(0,$targets-$submitted),
                'graded'=>$graded,'pending'=>$pending,'details'=>$details];
        })->values()->all();
    }

    private function questionKey(string $type,array $row,int $number): array
    {
        $options = $row['options'] ?? null;
        $left = $row['left'] ?? null;
        $right = $row['right'] ?? null;
        $key = $row['key'] ?? null;
        $texts = fn ($items)=>is_array($items) && array_is_list($items) && count($items)>=2 && count($items)<=10
            && collect($items)->every(fn ($s)=>is_string($s) && trim($s)!=='' && mb_strlen($s)<=300);
        $valid = match ($type) {
            'multiple'=>$texts($options) && is_int($key) && isset($options[$key]),
            'boolean'=>is_bool($key),
            'short'=>is_array($key) && array_is_list($key) && count($key)>=1 && count($key)<=20
                && collect($key)->every(fn ($s)=>is_string($s) && trim($s)!=='' && mb_strlen($s)<=300),
            'match'=>$texts($left) && $texts($right) && is_array($key) && array_is_list($key) && count($key)===count($left)
                && collect($key)->every(fn ($i)=>is_int($i) && isset($right[$i])),
            'essay'=>true,
        };
        abort_unless($valid,422,"Format kunci atau pilihan soal {$number} belum benar.");
        return match ($type) {
            'multiple'=>['options'=>$options,'key'=>$key], 'match'=>['left'=>$left,'right'=>$right,'key'=>$key],
            'essay'=>[], default=>['key'=>$key],
        };
    }

    public function archiveAssessment(Request $request,string $id)
    {
        $assessment = $this->access->assessments($request->user())->findOrFail($id);
        $assessment->update(['archived_at'=>now()]);
        AssessmentPublish::where('assessment_id',$assessment->id)->whereNotIn('status',['archived'])->update(['status'=>'archived','updated_at'=>now()]);
        return response()->noContent();
    }

    public function importResults(Request $request)
    {
        $user = $request->user();
        $context = [
            'user_id' => $user?->id,
            'role' => $user?->role,
            'endpoint' => $request->path(),
            'timestamp' => now()->toIso8601String(),
            'ip' => $request->ip(),
        ];

        try {
            $batch = $request->validate(['rows'=>'required|array|min:1|max:100','rows.*.id'=>'required|uuid|distinct:ignore_case',
                'rows.*.assessment_id'=>'required|uuid','rows.*.school'=>'required|uuid',
                'rows.*.nis'=>'nullable|required_without:rows.*.nisn|string|max:40',
                'rows.*.nisn'=>'nullable|digits:10','rows.*.name'=>'required|string|max:255',
                'rows.*.material_id'=>'required|uuid','rows.*.objective_codes'=>'required|array|min:1',
                'rows.*.objective_codes.*'=>'required|string|max:40','rows.*.answers'=>'required|array|min:1',
                'rows.*.activation_proof'=>'nullable|regex:/^[a-f0-9]{64}$/','rows.*.finished_at'=>'nullable|date','rows.*.completed_objectives'=>'nullable|array','rows.*.completed_objectives.*'=>'uuid']);

            $ids = DB::transaction(function () use ($request,$batch) {
                $ids = [];
                foreach ($batch['rows'] as $index=>$data) {
                    $line = $index+1;
                    abort_unless(!empty($data['nis']) || !empty($data['nisn']),422,"Baris {$line} memerlukan NIS atau NISN.");
                    abort_unless(hash_equals(SchoolIdentity::id(),$data['school']),422,"Baris {$line} berasal dari server berbeda.");
                    $student = $this->access->students($request->user())
                        ->when(!empty($data['nis']),fn ($q)=>$q->where('nis',$data['nis']))
                        ->when(!empty($data['nisn']),fn ($q)=>$q->where('nisn',$data['nisn']))->lockForUpdate()->first();
                    abort_unless($student && mb_strtolower(trim($student->user->name)) === mb_strtolower(trim($data['name'])),
                        422,"Baris {$line} identitas NIS/NISN dan nama tidak cocok.");
                    if (!empty($data['activation_proof'])) {
                        abort_unless(hash_equals(self::activationProof($data['school'],$student->id),$data['activation_proof']),
                            422,"Baris {$line} memiliki bukti aktivasi yang tidak cocok.");
                        abort_unless($student->user->active && $student->classroom->schoolYear->active,
                            422,"Baris {$line} memiliki akun atau tahun ajaran tidak aktif.");
                    }
                    $assessment = $this->access->importableAssessments($request->user())->find($data['assessment_id']);
                    $expected = $assessment ? array_column($assessment->definition['objectives'],'code') : [];
                    $codes = $data['objective_codes'];
                    sort($expected); sort($codes);
                    abort_unless($assessment && $assessment->material_id === $data['material_id'] && $expected === $codes,
                        422,"Baris {$line} materi atau kode TP tidak cocok dengan asesmen.");
                    $ids[] = $this->attempts->record($student,$data['id'],$data,'impor',$request->user()->id)->id;
                }

                return $ids;
            },3);

            Log::info('assessment.import.completed', $context + [
                'status_code' => 200,
                'records_received' => count($batch['rows']),
                'records_processed' => count($ids),
            ]);

            return response()->json(['ids'=>$ids]);
        } catch (Throwable $error) {
            $status = $error instanceof ValidationException ? 422
                : ($error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500);
            Log::warning('assessment.import.failed', $context + [
                'status_code' => $status,
                'records_received' => is_array($request->input('rows')) ? count($request->input('rows')) : 0,
                'exception' => $error::class,
            ]);
            throw $error;
        }
    }

    private static function activationProof(string $school, int $studentId): string
    {
        return hash_hmac('sha256',"akidah-aktivasi-v1:{$school}:{$studentId}",config('app.key'));
    }

    public function reviewQueue(Request $request)
    {
        $user = $request->user();
        $context = ['user_id'=>$user->id,'role'=>$user->role,'endpoint'=>$request->path(),'ip'=>$request->ip()];
        try {
            $students = $this->access->students($user)->get()->keyBy('id');
            $attempts = AssessmentAttempt::whereIn('student_id',$students->keys())
                ->where('result->status','belum_dinilai')->orderBy('finished_at')->orderBy('id')->get();
            $assessments = CurriculumAssessment::whereIn('id',$attempts->pluck('assessment_id'))->get()->keyBy('id');
            $materials = Material::withTrashed()->whereIn('id',$assessments->pluck('material_id'))->get()->keyBy('id');
            $modules = LearningModule::withTrashed()->whereIn('id',$materials->pluck('module_id'))->get()->keyBy('id');
            $rows = $attempts->map(function ($attempt) use ($students,$assessments,$materials,$modules) {
                $student = $students->get($attempt->student_id);
                $assessment = $assessments->get($attempt->assessment_id);
                $material = $assessment ? $materials->get($assessment->material_id) : null;
                $module = $material ? $modules->get($material->module_id) : null;
                if (!$student || !$assessment) return null;
                return ['id'=>$attempt->id,'student_id'=>$student->id,'student_name'=>$student->user->name,
                    'classroom_id'=>$student->classroom_id,'classroom'=>$student->classroom->name,
                    'material_id'=>$material?->id,'material'=>$material?->title ?? 'Materi arsip',
                    'grade'=>$module?->grade,'assessment_id'=>$assessment->id,'assessment'=>$assessment->title,
                    'type'=>$assessment->type,'finished_at'=>$attempt->finished_at,'status'=>$attempt->result['status'] ?? 'belum_dinilai'];
            })->filter()->values();
            Log::info('teacher.assessment.review_queue.loaded',$context + ['pending_count'=>$rows->count(),'status_code'=>200]);
            return response()->json(['count'=>$rows->count(),'items'=>$rows]);
        } catch (\Throwable $error) {
            Log::error('teacher.assessment.review_queue.failed',$context + ['status_code'=>500,'exception'=>$error::class]);
            throw $error;
        }
    }

    public function journal(Request $request)
    {
        $query = $this->access->students($request->user());
        $students = (clone $query)->get();
        $selected = $request->integer('student_id');
        $student = $selected ? $query->whereKey($selected)->firstOrFail() : null;
        $studentMaterials = $student ? app(\App\Services\StudentCatalog::class)->materials($student)->select('id') : null;
        $objectives = $student ? LearningObjective::where('active',true)->whereIn('material_id',$studentMaterials)
            ->get(['id','code','name']) : collect();
        $visible = $students->modelKeys();
        $attempts = AssessmentAttempt::whereIn('student_id',$visible)->latest('finished_at')->orderByDesc('id')->get();
        $assessments = CurriculumAssessment::whereIn('id',$attempts->pluck('assessment_id'))->get()->keyBy('id');
        $detail = $attempts->filter(fn ($a)=>$selected && (int) $a->student_id === $selected)->values();
        $evidence = $student ? StudentLearningEvidence::with('recordedBy:id,name')
            ->where('student_id',$student->id)->latest('observed_at')->latest('id')->get() : collect();
        return response()->json([
            'students'=>$students->map(fn ($s)=>['id'=>$s->id,'name'=>$s->user->name,'classroom_id'=>$s->classroom_id,'classroom'=>$s->classroom->name,'grade'=>$s->classroom->grade]),
            'series'=>$attempts->map(fn ($a)=>$a->only(['id','student_id','class_id','class_name','cohort_id','cohort_name','school_year','finished_at'])
                + ['type'=>$assessments[$a->assessment_id]->type ?? null,'title'=>$assessments[$a->assessment_id]->title ?? null,
                    'semester'=>$assessments[$a->assessment_id]->definition['semester'] ?? null,
                    'remediates_attempt_id'=>$assessments[$a->assessment_id]->definition['remediates_attempt_id'] ?? null,'result'=>collect($a->result)->except('questions')]),
            'objectives'=>$objectives,
            'indicators'=>$student ? ObjectiveIndicator::where('active',true)
                ->whereIn('objective_id',$objectives->modelKeys())->get() : [],
            'attempts'=>$detail->map(fn ($a)=>$a->toArray()+['assessment'=>$assessments[$a->assessment_id]]),
            'notes'=>$selected ? JournalEntry::where('student_id',$selected)->latest()->get() : [],
            'reflections'=>$selected ? Reflection::where('student_id',$selected)->latest()->get() : [],
            'profiles'=>$selected ? \App\Models\NoncognitiveProfile::where('student_id',$selected)->latest()->get() : [],
            'evidence'=>$evidence->map(fn ($row)=>[
                'id'=>$row->id,'source_type'=>$row->source_type,'domain'=>$row->domain,'dimension'=>$row->dimension,
                'value'=>$row->value,'notes'=>$row->notes,'observed_at'=>$row->observed_at,
                'recorded_by'=>$row->recordedBy?->only(['id','name']),
            ]),
            'revisions'=>AssessmentRevision::whereIn('attempt_id',$detail->modelKeys())->latest()->get(),
        ]);
    }

    public function profileEvidence(Request $request,int $student)
    {
        $row = $this->access->students($request->user())->findOrFail($student);
        if (is_string($request->input('value'))) $request->merge(['value'=>trim($request->input('value'))]);
        if (is_string($request->input('notes'))) $request->merge(['notes'=>trim($request->input('notes'))]);
        $data = $request->validate([
            'source_type'=>'required|in:teacher_observation,teacher_interpretation',
            'dimension'=>'required|in:readiness,interest,study_habits,participation,digital_access,barrier,activity_preference,prerequisite_knowledge,literacy,numeracy,conceptual_understanding,analysis,identified_difficulty,support_need',
            'value'=>'required|string|max:2000',
            'notes'=>'required_if:source_type,teacher_interpretation|nullable|string|min:10|max:2000',
            'observed_at'=>'nullable|date|before_or_equal:now',
        ]);
        $academic = ['prerequisite_knowledge','literacy','numeracy','conceptual_understanding','analysis','identified_difficulty'];
        $evidence = StudentLearningEvidence::create([
            'student_id'=>$row->id,'classroom_id'=>$row->classroom_id,'recorded_by'=>$request->user()->id,
            'source_type'=>$data['source_type'],'domain'=>in_array($data['dimension'],$academic,true) ? 'academic' : 'non_academic',
            'dimension'=>$data['dimension'],'value'=>['text'=>trim($data['value'])],
            'notes'=>isset($data['notes']) ? trim($data['notes']) : null,
            'observed_at'=>$data['observed_at'] ?? now(),
        ]);
        return response()->json($evidence->load('recordedBy:id,name'),201);
    }

    public function note(Request $request,int $student)
    {
        $row = $this->access->students($request->user())->findOrFail($student);
        $v = $request->validate(['kind'=>'required|in:komentar,rekomendasi,tindak_lanjut,iktp,remedial_tugas,remedial_materi','body'=>'required|string|max:10000',
            'objective_id'=>'nullable|required_if:kind,remedial_tugas,remedial_materi|uuid',
            'indicator_id'=>'nullable|required_if:kind,iktp|uuid','status'=>'nullable|required_if:kind,iktp|in:belum_dinilai,belum_tuntas,tuntas']);
        if ($v['kind'] === 'iktp') {
            $indicator = ObjectiveIndicator::findOrFail($v['indicator_id']);
            $tp = LearningObjective::findOrFail($indicator->objective_id);
            abort_unless($this->attempts->gradeMatches($row,$tp->material_id),422,'Indikator bukan untuk kelas siswa ini.');
        } else {
            unset($v['indicator_id'],$v['status']);
        }
        if (in_array($v['kind'],['remedial_tugas','remedial_materi'],true)) {
            $tp = LearningObjective::findOrFail($v['objective_id']);
            abort_unless($this->attempts->gradeMatches($row,$tp->material_id),422,'TP bukan untuk kelas siswa ini.');
        } else {
            unset($v['objective_id']);
        }
        $entry = JournalEntry::create($v + ['student_id'=>$row->id,'teacher_id'=>$request->user()->id]);
        Log::info('teacher.assessment.feedback.saved',['teacher_id'=>$request->user()->id,'student_id'=>$row->id,
            'kind'=>$entry->kind,'endpoint'=>$request->path(),'status_code'=>201,'ip'=>$request->ip()]);
        return response()->json($entry,201);
    }

    public function mark(Request $request,string $id)
    {
        $data = $request->validate(['marks'=>'present|array','publish'=>'sometimes|boolean','marks.*'=>'nullable|numeric|min:0|max:100']);
        $attempt = DB::transaction(function () use ($request,$id,$data) {
            $row = AssessmentAttempt::whereIn('student_id',$this->access->students($request->user())->select('id'))
                ->lockForUpdate()->findOrFail($id);
            $assessment = CurriculumAssessment::findOrFail($row->assessment_id);
            $publication = $row->publication;
            if ($request->user()->role !== 'admin') {
                abort_unless($this->access->classes($request->user())->whereKey($row->class_id)->exists()
                    && $this->access->materials($request->user())->whereKey($assessment->material_id)->exists(),
                    403,'Hanya guru pengampu kelas dan materi yang dapat menilai asesmen ini.');
                if ($publication) abort_unless((int) $publication->teacher_id === (int) $request->user()->id,
                    403,'Asesmen ini diterbitkan oleh guru lain.');
            }
            $essays = collect($assessment->definition['questions'])->where('type','essay')->keyBy('id');
            $marks = $row->manual_marks;
            foreach ($data['marks'] as $questionId=>$value) {
                abort_unless($essays->has($questionId) && ($value === null || $value <= $essays[$questionId]['weight']),
                    422,'Nilai uraian melebihi bobot atau soal tidak cocok.');
                if ($value === null) unset($marks[$questionId]);
                else $marks[$questionId] = (float) $value;
            }
            if ($row->manual_marks != $marks) {
                AssessmentRevision::create(['attempt_id'=>$row->id,'teacher_id'=>$request->user()->id,
                    'previous_result'=>$row->result,'previous_marks'=>$row->manual_marks]);
                $row->update(['manual_marks'=>$marks,'result'=>AssessmentScoring::score($assessment->definition,$row->answers,$marks),
                    'teacher_id'=>$request->user()->id,'web_published_at'=>null]);
                app(LearningProfileRecorder::class)->assessment($row->refresh(),$request->user()->id);
            }
            if ($data['publish'] ?? false) {
                abort_if($row->result['status']==='belum_dinilai',422,'Lengkapi penilaian sebelum menerbitkan nilai.');
                $row->update(['web_published_at'=>now()]);
            } elseif ($publication?->auto_score && $row->result['status'] !== 'belum_dinilai') {
                $row->update(['web_published_at'=>now()]);
            }
            return $row->fresh();
        });
        Log::info('teacher.assessment.review.saved',['teacher_id'=>$request->user()->id,'student_id'=>$attempt->student_id,
            'attempt_id'=>$attempt->id,'status'=>$attempt->result['status'] ?? null,'published'=>(bool) $attempt->web_published_at,
            'endpoint'=>$request->path(),'status_code'=>200,'ip'=>$request->ip()]);
        return response()->json($attempt);
    }
}
