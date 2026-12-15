<?php

namespace App\Http\Controllers;

use App\Models\{Answer, AssessmentAttempt, Assignment, Classroom, Course, Subject, LearningModule, LearningProgress, Material, MaterialLink, Media, PracticeAttempt, Question, Reflection, ReflectionEntry, SchoolYear, Score, Student, Submission, TeacherMessage, User};
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Services\SchoolMedia;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class TeacherPanel
{
    private const ADMIN = ['years','teachers','classes','students','subjects','courses'];
    private const EDITABLE = ['years','teachers','classes','students','subjects','courses','modules','materials','assignments','questions','messages','media'];

    private function classQuery(User $user)
    {
        return app(\App\Services\CurriculumAccess::class)->classes($user);
    }

    private function moduleQuery(User $user)
    {
        return LearningModule::query()->when($user->role !== 'admin', fn ($q) => $q->where(fn ($q) => $q
            ->where('teacher_id',$user->id)
            ->orWhere(fn ($q) => $q->whereNull('teacher_id')->whereIn('grade',$this->classQuery($user)->select('grade')))));
    }

    private function query(User $user, string $entity)
    {
        if (in_array($entity,self::ADMIN,true)) abort_unless($user->role === 'admin',403);
        $materials = fn () => Material::whereIn('module_id',$this->moduleQuery($user)->select('id'));
        return match ($entity) {
            'years'=>SchoolYear::query(),
            'teachers'=>User::where('role','teacher'),
            'classes'=>$this->classQuery($user),
            'subjects'=>Subject::orderBy('sort_order')->orderBy('name'),
            'courses'=>Course::with(['subject','classroom','teacher:id,name']),
            'students'=>Student::with('user')->whereIn('classroom_id',$this->classQuery($user)->select('id')),
            'modules'=>$this->moduleQuery($user),
            'materials'=>$materials(),
            'material-links'=>MaterialLink::whereIn('material_id',$materials()->select('id')),
            'assignments'=>Assignment::whereIn('material_id',$materials()->select('id')),
            'questions'=>Question::whereIn('material_id',$materials()->select('id')),
            'media'=>Media::whereIn('material_id',$materials()->select('id')),
            'messages'=>TeacherMessage::whereIn('classroom_id',$this->classQuery($user)->select('id')),
            default=>abort(404),
        };
    }

    public function list(Request $request, string $entity)
    {
        $user = $request->user();
        $context = ['user_id'=>$user->id,'role'=>$user->role,'endpoint'=>$request->path(),'ip'=>$request->ip()];
        try {
            $query = $this->query($user,$entity)->latest();
            $studentSearch = trim((string) $request->query('search',''));
            if ($entity === 'students' && $studentSearch !== '') {
                $like = '%'.$studentSearch.'%';
                $query->where(fn ($students) => $students
                    ->where('nis','like',$like)
                    ->orWhere('nisn','like',$like)
                    ->orWhereHas('user',fn ($account) => $account
                        ->where('name','like',$like)
                        ->orWhere('username','like',$like))
                    ->orWhereHas('classroom',fn ($classroom) => $classroom->where('name','like',$like)));
            }
            if ($entity === 'media' || (!$request->has('page') && !$request->has('per_page'))) {
                $rows = $query->get();
                if ($entity === 'materials') Log::info('teacher.materials.list.loaded',$context + ['count'=>$rows->count(),'status_code'=>200]);
                return response()->json($rows);
            }
            $perPage = min(max($request->integer('per_page', 50), 10), 100);
            $page = $query->paginate($perPage)->withQueryString();
            if ($entity === 'materials') Log::info('teacher.materials.list.loaded',$context + ['count'=>$page->total(),'status_code'=>200]);
            return response()->json($page);
        } catch (\Throwable $error) {
            if ($entity === 'materials') Log::error('teacher.materials.list.failed',$context + ['status_code'=>500,'exception'=>$error::class]);
            throw $error;
        }
    }

    public function save(Request $request, string $entity, ?string $id = null)
    {
        abort_unless(in_array($entity,self::EDITABLE,true) && $entity !== 'media',404);
        abort_if($entity === 'messages' && $id !== null,405);
        $user = $request->user();
        $query = $this->query($user,$entity);
        $row = $id === null ? $query->getModel()->newInstance() : $query->findOrFail($id);
        $username = Rule::unique('users','username')->ignore($entity === 'students' ? $row->user_id : $row->id);
        $title = 'required|string|max:180';
        $body = 'required|string|max:100000';
        $v = $request->validate(match ($entity) {
            'years'=>['name'=>['required','string','max:80',Rule::unique('school_years')->ignore($row->id)],
                'starts_on'=>'required|date_format:Y-m-d','ends_on'=>'required|date_format:Y-m-d|after_or_equal:starts_on','active'=>'required|boolean'],
            'teachers'=>['name'=>$title,'username'=>['required','string','max:100',$username],
                'password'=>[$id ? 'nullable' : 'required','string','min:12','max:72'],'active'=>'required|boolean'],
            'classes'=>['name'=>['required','string','max:100',Rule::unique('classrooms')->where('school_year_id',$request->input('school_year_id'))->ignore($row->id)],
                'grade'=>'required|integer|in:10,11,12,13','school_year_id'=>'required|integer|exists:school_years,id',
                'teacher_id'=>['nullable','integer',Rule::exists('users','id')->where('role','teacher')]],
            'subjects'=>['code'=>['required','string','max:20','alpha_dash',Rule::unique('subjects')->ignore($row->id)],
                'name'=>['required','string','max:120',Rule::unique('subjects')->ignore($row->id)],
                'group_name'=>'nullable|string|max:120','sort_order'=>'nullable|integer|min:0|max:999','active'=>'required|boolean'],
            'courses'=>['subject_id'=>'required|integer|exists:subjects,id','classroom_id'=>['required','integer','exists:classrooms,id',
                    Rule::unique('courses')->where('subject_id',$request->input('subject_id'))->ignore($row->id)],
                'teacher_id'=>['nullable','integer',Rule::exists('users','id')->where('role','teacher')],'active'=>'required|boolean',
                'progression'=>'sometimes|in:guru,mandiri','kkm'=>'sometimes|integer|min:0|max:100'],
            'students'=>['name'=>$title,'username'=>['required','string','max:100',$username],
                'nis'=>['required','string','max:40',Rule::unique('students')->ignore($row->id)],
                'nisn'=>['nullable','digits:10',Rule::unique('students')->ignore($row->id)],
                'password'=>['nullable','string','min:12','max:72',$this->passwordBytes(...)],
                'classroom_id'=>'required|integer|exists:classrooms,id','active'=>'required|boolean'],
            'modules'=>['title'=>$title,'description'=>'nullable|string|max:10000','grade'=>'required|integer|in:10,11,12,13',
                'semester'=>'required|integer|in:1,2','published'=>'required|boolean',
                'teacher_id'=>['nullable','integer',Rule::exists('users','id')->where('role','teacher')]],
            'materials'=>['module_id'=>'required|uuid','title'=>$title,'chapter'=>'required|integer|min:1|max:999',
                'objective'=>'required|string|max:10000','body'=>$body,'summary'=>'required|string|max:10000',
                'reflection_prompt'=>'nullable|string|max:10000','source_page'=>'nullable|integer|min:1|max:10000','published'=>'required|boolean',
                'element'=>'nullable|string|max:80','approach'=>'nullable|string|max:160',
                'approach_activities'=>'nullable|string|max:5000','approach_evidence'=>'nullable|string|max:2000'],
            'questions'=>['material_id'=>'required|uuid','prompt'=>'required|string|max:10000','choices'=>'required|array|min:2|max:10',
                'choices.*'=>'required|string|max:2000','correct_index'=>'required|integer|min:0|max:9','explanation'=>'nullable|string|max:10000',
                'difficulty'=>'required|in:easy,medium,hard'],
            'assignments'=>['material_id'=>'required|uuid','classroom_id'=>'nullable|integer','title'=>$title,
                'instructions'=>'required|string|max:20000','due_at'=>'nullable|date','published'=>'required|boolean',
                'practice_question_count'=>'nullable|integer|min:1|max:40'],
            'messages'=>['classroom_id'=>'required|integer','student_id'=>'nullable|integer','reply_to'=>'nullable|uuid',
                'title'=>'required|string|max:150','body'=>'required|string|max:10000',
                'kind'=>'required|in:bimbingan,motivasi,tugas,pengingat,pengumuman'],
        });

        if ($entity === 'subjects') {
            $v['code'] = strtoupper($v['code']);
            $v['sort_order'] ??= 0;
        }

        if ($entity === 'teachers') {
            $v['role'] = 'teacher';
            if (empty($v['password'])) unset($v['password']);
        }

        if ($entity === 'students') {
            return DB::transaction(function () use ($row,$v) {
                $account = $row->exists ? $row->user : new User();
                $account->fill(['name'=>$v['name'],'username'=>$v['username'],'active'=>$v['active'],'role'=>'student']);
                if (isset($v['password'])) $account->password = $v['password'];
                $account->save();
                $row->fill(['user_id'=>$account->id,'nis'=>$v['nis'],'nisn'=>$v['nisn'] ?? null,'classroom_id'=>$v['classroom_id']])->save();
                return response()->json($row->load('user'));
            });
        }

        if ($entity === 'modules' && $user->role !== 'admin') {
            abort_unless($this->classQuery($user)->where('grade',$v['grade'])->exists(),403);
            $v['teacher_id'] = $user->id;
        }

        if ($entity === 'materials') $this->moduleQuery($user)->findOrFail($v['module_id']);

        if (in_array($entity,['questions','assignments'],true)) {
            $material = $this->query($user,'materials')->with('module')->findOrFail($v['material_id']);
            if ($entity === 'questions' && !array_key_exists($v['correct_index'],$v['choices'])) {
                throw ValidationException::withMessages(['correct_index'=>'Pilih kunci yang ada dalam daftar opsi.']);
            }
            if ($entity === 'assignments') {
                abort_if($user->role !== 'admin' && empty($v['classroom_id']),422,'Guru harus memilih kelas yang diampu.');
                if (!empty($v['classroom_id'])) {
                    $this->classQuery($user)->where('grade',$material->module->grade)->findOrFail($v['classroom_id']);
                }
                if (!empty($v['due_at'])) $v['due_at'] = date('Y-m-d H:i:s',strtotime($v['due_at']));
            }
        }

        if ($entity === 'messages') {
            $this->classQuery($user)->findOrFail($v['classroom_id']);
            if (!empty($v['student_id'])) Student::where('classroom_id',$v['classroom_id'])->findOrFail($v['student_id']);
            if (!empty($v['reply_to'])) {
                $parent = TeacherMessage::where('classroom_id',$v['classroom_id'])->findOrFail($v['reply_to']);
                abort_unless($parent->student_id === null || $parent->student_id === (int) ($v['student_id'] ?? 0),422,
                    'Balasan harus memiliki penerima yang sama.');
            }
            $v['sender_id'] = $user->id;
        }

        if ($entity === 'questions' && $row->exists) {
            $row = DB::transaction(function () use ($row,$v) {
                $current = Question::lockForUpdate()->findOrFail($row->id);
                $current->delete();
                return Question::create($v);
            });
        } else {
            $row->fill($v)->save();
        }
        return response()->json($row);
    }

    public function importStudents(Request $request)
    {
        abort_unless($request->user()->role === 'admin',403);
        $data = $request->validate([
            'classroom_id'=>'required|integer',
            'rows'=>'required|array|min:1|max:50',
            'rows.*.name'=>'required|string|max:180',
            'rows.*.nis'=>'required|string|max:40|distinct:ignore_case|unique:students,nis',
            'rows.*.nisn'=>'nullable|digits:10|distinct|unique:students,nisn',
            'rows.*.password'=>['required','string','min:12','max:72',$this->passwordBytes(...)],
        ], [
            'rows.*.name.required'=>'Nama wajib diisi pada baris data ke-:position.',
            'rows.*.nis.required'=>'NIS wajib diisi pada baris data ke-:position.',
            'rows.*.nis.distinct'=>'NIS ganda pada baris data ke-:position.',
            'rows.*.nis.unique'=>'NIS pada baris data ke-:position sudah terdaftar.',
            'rows.*.nisn.digits'=>'NISN pada baris data ke-:position harus terdiri dari 10 angka.',
            'rows.*.nisn.distinct'=>'NISN ganda pada baris data ke-:position.',
            'rows.*.nisn.unique'=>'NISN pada baris data ke-:position sudah terdaftar.',
            'rows.*.password.required'=>'Kata sandi wajib diisi pada baris data ke-:position.',
            'rows.*.password.min'=>'Kata sandi pada baris data ke-:position minimal 12 karakter.',
        ]);
        $class = Classroom::whereHas('schoolYear',fn ($q)=>$q->where('active',true))->find($data['classroom_id']);
        abort_unless($class,422,'Pilih kelas pada tahun ajaran aktif.');

        try {
            DB::transaction(function () use ($data,$class) {
                foreach ($data['rows'] as $row) {
                    $user = User::create(['name'=>$row['name'],'username'=>'murid-'.Str::uuid(),
                        'password'=>$row['password'],'role'=>'student','active'=>true]);
                    Student::create(['user_id'=>$user->id,'nis'=>$row['nis'],'nisn'=>$row['nisn'] ?? null,
                        'classroom_id'=>$class->id]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['rows'=>'Ada NIS atau NISN yang baru terdaftar. Periksa data lalu ulangi.']);
        }
        return response()->json(['count'=>count($data['rows'])],201);
    }

    private function passwordBytes(string $attribute, mixed $value, \Closure $fail): void
    {
        if (is_string($value) && strlen($value) > 72) $fail('Kata sandi maksimal 72 byte.');
    }

    public function delete(Request $request, string $entity, string $id)
    {
        abort_if($entity === 'messages',405);
        $row = $this->query($request->user(),$entity)->findOrFail($id);
        try {
            DB::transaction(function () use ($row,$entity) {
                $account = $entity === 'students' ? $row->user : null;
                // Kursus kosong ikut terhapus bersama kelasnya; bila kelas masih punya riwayat, transaksi dibatalkan.
                if ($entity === 'classes') Course::where('classroom_id',$row->id)->delete();
                if ($account) {
                    DB::table('pairings')->where('student_id',$row->id)->delete();
                    DB::table('student_devices')->where('student_id',$row->id)->delete();
                }
                $row->delete();
                $account?->delete();
            });
        } catch (QueryException $e) {
            if ($e->getCode() !== '23000') throw $e;
            abort(409,'Data memiliki riwayat atau rujukan. Nonaktifkan data bila opsi tersedia.');
        }
        return response()->noContent();
    }

    public function options(Request $request)
    {
        $user = $request->user();
        $context = ['user_id'=>$user->id,'role'=>$user->role,'endpoint'=>$request->path(),'ip'=>$request->ip()];
        try {
            $classes = $this->classQuery($user)->get();
            $modules = $this->moduleQuery($user)->get();
            $materials = $this->query($user,'materials')->get(['id','title','module_id']);
            Log::info('teacher.materials.options.loaded',$context + ['modules_count'=>$modules->count(),
                'materials_count'=>$materials->count(),'class_count'=>$classes->count(),'status_code'=>200]);
            return response()->json([
                'user'=>$user->only(['id','name','role']),
                'years'=>$user->role === 'admin' ? SchoolYear::all() : [],
                'teachers'=>$user->role === 'admin' ? User::where('role','teacher')->get(['id','name']) : [],
                'classes'=>$classes,
                'subjects'=>Subject::where('active',true)->orderBy('sort_order')->orderBy('name')->get(['id','code','name']),
                'courses'=>app(\App\Services\CurriculumAccess::class)->courses($user)->with(['subject:id,name','classroom:id,name'])->get(),
                'students'=>Student::with('user')->whereIn('classroom_id',$classes->modelKeys())->get(),
                'modules'=>$modules,
                'materials'=>$materials,
            ]);
        } catch (\Throwable $error) {
            Log::error('teacher.materials.options.failed',$context + ['status_code'=>500,'exception'=>$error::class]);
            throw $error;
        }
    }

    public function media(Request $request, string $materialId, SchoolMedia $media)
    {
        $user = $request->user();
        $context = ['user_id'=>$user->id,'role'=>$user->role,'endpoint'=>$request->path(),'ip'=>$request->ip()];
        try {
            $material = $this->query($user,'materials')->findOrFail($materialId);
            $data = $request->validate(['file'=>'required|file|max:153600'],
                ['file.max'=>'Ukuran berkas maksimal 150 MB.']);
            $file = $data['file'];
            $detected = (string) $file->getMimeType();
            $extension = strtolower($file->getClientOriginalExtension());
            // Dokumen Office/ODF sering terbaca sebagai zip/ole; terima hanya bila ekstensi dan isi berkas cocok.
            $documentFamily = ['application/zip','application/octet-stream','application/vnd.ms-office','application/CDFV2',
                'application/x-ole-storage','application/encrypted'];
            $mime = isset(SchoolMedia::DOCUMENTS[$extension])
                && ($detected === SchoolMedia::DOCUMENTS[$extension] || in_array($detected,$documentFamily,true))
                ? SchoolMedia::DOCUMENTS[$extension] : $detected;
            $allowed = array_merge(['image/png','image/jpeg','image/webp','application/pdf','video/mp4'],array_values(SchoolMedia::DOCUMENTS));
            if (!in_array($mime,$allowed,true)) throw ValidationException::withMessages(['file'=>
                'Format berkas belum didukung. Gunakan PDF, Word, PowerPoint, Excel, gambar (JPG/PNG/WebP), atau video MP4.']);
            $saved = $media->add($material,$file->getPathname(),$file->getClientOriginalName(),$mime);
            Log::info('teacher.material.upload.succeeded',$context + ['material_id'=>$material->id,'media_id'=>$saved->id,
                'bytes'=>$saved->bytes,'mime'=>$saved->mime,'status_code'=>201]);
            return response()->json($saved,201);
        } catch (\Throwable $error) {
            $status = $error instanceof \Illuminate\Validation\ValidationException ? 422
                : ($error instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $error->getStatusCode() : 500);
            Log::warning('teacher.material.upload.failed',$context + ['material_id'=>$materialId,'status_code'=>$status,
                'exception'=>$error::class]);
            throw $error;
        }
    }

    public function createMaterialLink(Request $request)
    {
        $user = $request->user();
        $context = ['user_id'=>$user->id,'role'=>$user->role,'endpoint'=>$request->path(),'ip'=>$request->ip()];
        $data = $request->validate([
            'material_id'=>'required|uuid',
            'title'=>'required|string|max:180',
            'url'=>'required|string|max:2048|url',
        ]);
        $parts = parse_url($data['url']);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''),['http','https'],true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw ValidationException::withMessages(['url'=>'Masukkan tautan web http atau https yang valid.']);
        }
        $material = $this->query($user,'materials')->findOrFail($data['material_id']);
        $link = MaterialLink::create(['material_id'=>$material->id,'title'=>trim($data['title']),'url'=>$data['url']]);
        Log::info('teacher.material.link.created',$context + ['material_id'=>$material->id,'link_id'=>$link->id,'status_code'=>201]);
        return response()->json($link,201);
    }

    public function deleteMaterialLink(Request $request, string $id)
    {
        $user = $request->user();
        $link = MaterialLink::whereIn('material_id',$this->query($user,'materials')->select('id'))->findOrFail($id);
        $link->delete();
        Log::info('teacher.material.link.deleted',['user_id'=>$user->id,'role'=>$user->role,'link_id'=>$id,
            'endpoint'=>$request->path(),'status_code'=>204,'ip'=>$request->ip()]);
        return response()->noContent();
    }

    public function grade(Request $request, string $id)
    {
        $values = $request->validate(['value'=>'required|integer|min:0|max:100','feedback'=>'nullable|string|max:10000']);
        $submission = Submission::whereIn('student_id',$this->studentsQuery($request->user())->select('id'))->findOrFail($id);
        $assignment = Assignment::withTrashed()->findOrFail($submission->assignment_id);
        $score = DB::transaction(function () use ($id,$request,$submission,$assignment,$values) {
            Submission::lockForUpdate()->findOrFail($id);
            return Score::updateOrCreate(['submission_id'=>$id],$values + [
                'student_id'=>$submission->student_id,'teacher_id'=>$request->user()->id,'title'=>$assignment->title]);
        });
        return response()->json($score);
    }

    public function submissionFile(Request $request, string $id)
    {
        $submission = Submission::whereIn('student_id',$this->studentsQuery($request->user())->select('id'))
            ->whereNotNull('file_name')->findOrFail($id);
        return \App\Services\SubmissionFiles::response($submission);
    }

    private function studentsQuery(User $user)
    {
        return Student::whereIn('classroom_id',$this->classQuery($user)->select('id'));
    }

    public function dashboard(Request $request)
    {
        $user = $request->user();
        $classes = $this->classQuery($user)->get()->keyBy('id');
        $students = $this->studentsQuery($user)->with('user')->get();
        $ids = $students->modelKeys();
        $catalog = Material::where('published',true)->whereIn('module_id',
            LearningModule::where('published',true)->when($user->role !== 'admin',
                fn ($query) => $query->whereIn('grade',$classes->pluck('grade')))->select('id'))->with('module')->get()->keyBy('id');
        $catalogByGrade = $catalog->groupBy('module.grade');
        $progress = LearningProgress::whereIn('student_id',$ids)->get();
        $byStudent = $progress->groupBy('student_id');
        $scores = Score::whereIn('student_id',$ids)->get();
        $details = $students->map(function ($student) use ($classes,$catalogByGrade,$byStudent,$scores) {
            $class = $classes[$student->classroom_id];
            $materials = $catalogByGrade->get($class->grade,collect());
            $rows = $byStudent->get($student->id,collect())->whereIn('material_id',$materials->pluck('id'));
            $complete = $rows->where('percent',100)->count();
            return ['id'=>$student->id,'name'=>$student->user->name,'classroom_id'=>$class->id,'classroom'=>$class->name,
                'complete'=>$complete,'total'=>$materials->count(),
                'percent'=>$materials->count() ? round(100*$complete/$materials->count()) : 0,
                'average'=>$scores->where('student_id',$student->id)->avg('value')];
        });
        $completion = $catalog->map(fn ($material) => ['label'=>$material->title,
            'value'=>$progress->where('material_id',$material->id)->where('percent',100)->count()])->values();
        $activity = DB::table('sync_receipts')->whereIn('student_id',$ids)->where('created_at','>=',now()->subDays(13)->startOfDay())
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')->groupByRaw('DATE(created_at)')->pluck('total','day');
        $activity = collect(range(13,0))->map(function ($offset) use ($activity) {
            $day = now()->subDays($offset)->toDateString();
            return ['label'=>$day,'value'=>(int) ($activity[$day] ?? 0)];
        });
        $legacyReflections = Reflection::whereIn('student_id',$ids)->latest('updated_at')->limit(30)->get()
            ->map(fn ($r)=>$r->toArray()+['title'=>$catalog->get($r->material_id)?->title ?? 'Materi arsip','responses'=>null,
                'teacher_feedback'=>null,'created_at'=>$r->updated_at?->toIso8601String()]);
        $reflections = ReflectionEntry::whereIn('student_id',$ids)->latest('created_at')->limit(50)->get()
            ->map(fn ($r)=>$r->toArray()+['title'=>$catalog->get($r->material_id)?->title ?? 'Materi arsip'])
            ->concat($legacyReflections)->sortByDesc('created_at')->take(60)->values();
        $practiceAttempts = PracticeAttempt::with('material:id,title')->whereIn('student_id',$ids)
            ->whereNotNull('finished_at')->latest('finished_at')->limit(30)->get();
        $submissions = Submission::whereIn('student_id',$ids)->latest()->get();
        $tasks = Assignment::withTrashed()->whereIn('id',$submissions->pluck('assignment_id'))->pluck('title','id');
        return response()->json([
            'counts'=>['students'=>$students->count(),'classes'=>$classes->count(),'materials'=>$catalog->count(),
                'assignments'=>$this->query($user,'assignments')->count(),'average'=>$scores->avg('value'),
                'reflections'=>$reflections->count(),'practice_attempts'=>$practiceAttempts->count()],
            'students'=>$details,'classes'=>$classes->map(fn ($class)=>['id'=>$class->id,'name'=>$class->name,
                'percent'=>round($details->where('classroom_id',$class->id)->avg('percent') ?? 0)])->values(),
            'completion'=>$completion,'activity'=>$activity,
            'reflections'=>$reflections,'practice_attempts'=>$practiceAttempts,
            'submissions'=>$submissions->map(fn ($s)=>$s->toArray()+['title'=>$tasks[$s->assignment_id] ?? 'Tugas arsip',
                'grade'=>$scores->firstWhere('submission_id',$s->id)]),
        ]);
    }

    public function replyReflection(Request $request, string $id)
    {
        $user = $request->user();
        $data = $request->validate(['feedback'=>'required|string|max:5000']);
        $entry = ReflectionEntry::whereIn('student_id',$this->studentsQuery($user)->select('id'))->findOrFail($id);
        $entry->update(['teacher_feedback'=>trim($data['feedback']),'teacher_id'=>$user->id,'replied_at'=>now()]);
        \App\Models\JournalEntry::create(['id'=>(string) Str::uuid(),'student_id'=>$entry->student_id,
            'material_id'=>$entry->material_id,'teacher_id'=>$user->id,'kind'=>'rekomendasi',
            'body'=>'Tanggapan refleksi: '.trim($data['feedback'])]);
        return response()->json(['saved'=>true,'replied_at'=>$entry->replied_at]);
    }

    public function monitoring(Request $request)
    {
        abort_unless($request->user()->role === 'admin',403);
        $pending = AssessmentAttempt::where('result->status','belum_dinilai')->count();
        return response()->json(['generated_at'=>now()->toIso8601String(),'counts'=>[
            'materials'=>Material::count(),'submitted_assessments'=>AssessmentAttempt::count(),
            'pending_assessments'=>$pending,'active_teacher_notifications'=>$pending,
            'chat_messages'=>DB::table('messages')->count(),'chat_attachments'=>DB::table('message_attachments')->count(),
            'chat_attachment_bytes'=>(int) DB::table('message_attachments')->sum('bytes'),
            'reflection_entries'=>ReflectionEntry::count(),'practice_attempts'=>PracticeAttempt::count(),
        ]]);
    }
}
