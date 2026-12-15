<?php

namespace App\Http\Controllers;

use App\Models\{AssessmentAttempt, AssessmentPublish, AssessmentPublicationView, CurriculumAssessment, JournalEntry, LearningSchedule, ObjectiveCompletion, Score, Student, Submission};
use App\Services\{CurriculumAttempts, MessageReceiptService, PrerequisiteGate, ProfilePhotoService, ScheduleClock, StudentCatalog, StudentCourses};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Hash, Log};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class StudentWeb
{
    public function __construct(
        private readonly StudentCatalog $catalog,
        private readonly CurriculumAttempts $attempts,
        private readonly MessageReceiptService $receipts,
    ) {}

    public function login(Request $request)
    {
        $input = $request->validate(['nis'=>'required|string|max:40','password'=>'required|string|max:72']);
        $student = Student::with(['user','classroom.schoolYear'])->where('nis',$input['nis'])->first();
        if (!$student || !$this->active($student) || !$student->user->password
            || strlen($input['password']) > 72 || !Hash::check($input['password'],$student->user->password)) {
            throw ValidationException::withMessages(['nis'=>'NIS atau kata sandi salah, atau akun belum aktif.']);
        }
        Auth::login($student->user);
        $request->session()->regenerate();
        return redirect()->route('student.web');
    }

    public function logout(Request $request)
    {
        $this->student($request);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('student.web');
    }

    public function uploadPhoto(Request $request, ProfilePhotoService $photos)
    {
        $student = $this->student($request);
        $data = $request->validate(['photo'=>'required|image|mimes:jpg,jpeg,png,webp|max:2048'],[
            'photo.required'=>'Pilih foto terlebih dahulu.','photo.image'=>'Berkas harus berupa foto.','photo.mimes'=>'Gunakan foto JPG, PNG, atau WebP.',
            'photo.max'=>'Ukuran foto maksimal 2 MB.',
        ]);
        $photos->store($student->user,$data['photo']);
        return redirect()->to(route('student.web').'#profile')->with('success','Foto profil berhasil diperbarui.');
    }

    public function photo(Request $request, ProfilePhotoService $photos)
    {
        $student = $this->student($request);
        return $photos->response($student->user);
    }

    public function changePassword(Request $request)
    {
        $student = $this->student($request);
        $data = $request->validate([
            'current_password'=>'required|string|max:72|current_password:web',
            'password'=>'required|string|min:12|max:72|confirmed|different:current_password',
        ],[
            'current_password.current_password'=>'Kata sandi saat ini tidak sesuai.',
            'password.confirmed'=>'Konfirmasi kata sandi baru tidak sama.',
            'password.different'=>'Kata sandi baru harus berbeda dari kata sandi saat ini.',
        ]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password'=>'Kata sandi baru maksimal 72 byte.']);
        }

        $user = $student->user;
        $user->password = $data['password'];
        $user->setRememberToken(Str::random(60));
        $user->save();
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();

        Log::info('student.account.password.changed',['student_id'=>$student->id,'user_id'=>$user->id,
            'endpoint'=>$request->path(),'status_code'=>200,'ip'=>$request->ip()]);

        return redirect()->route('student.web')->with('success','Kata sandi berhasil diperbarui.');
    }

    public function home(Request $request)
    {
        if (!$request->user()) return $this->page(['screen'=>'login']);
        if ($request->user()->role !== 'student') return $this->page(['screen'=>'teacher']);
        $student = $this->student($request);
        AssessmentPublish::synchronizeStatuses();
        $now = \Carbon\CarbonImmutable::now(ScheduleClock::TIMEZONE);
        $studentTodaySchedules = LearningSchedule::with(['attendanceRecords'=>fn($query)=>$query->where('student_id',$student->id)])
            ->where('classroom_id',$student->classroom_id)->whereDate('scheduled_date',$now->toDateString())
            ->where('status','scheduled')->orderBy('start_time')->get()
            ->map(function ($schedule) use ($now) {
                $record = $schedule->attendanceRecords->first();
                $window = ScheduleClock::attendanceWindow($schedule,$now);
                $attendance = $record ? ['present'=>'Hadir','permission'=>'Izin','sick'=>'Sakit'][$record->status] ?? 'Tercatat'
                    : ($window==='open' ? 'Presensi sedang dibuka' : ($window==='not_open' ? 'Presensi belum dibuka' : 'Masa presensi berakhir'));
                return ['subject'=>$schedule->subject,'start_time'=>substr($schedule->start_time,0,5),'attendance'=>$attendance,
                    'attendance_window'=>$window,'meeting_status'=>ScheduleClock::meetingStatus($schedule,$now)];
            });
        $history = AssessmentAttempt::where('student_id',$student->id)->latest('finished_at')->get();
        $publications = AssessmentPublish::availableForStudent($student)->with(['assessment','teacher'])
            ->whereHas('assessment',fn ($q)=>$q->whereNull('archived_at')
                ->whereIn('material_id',$this->catalog->materials($student)->select('id')))
            ->orderBy('publish_date')->get();
        $attemptsByPublication = AssessmentAttempt::where('student_id',$student->id)
            ->whereIn('assessment_publish_id',$publications->modelKeys())->get()->groupBy('assessment_publish_id')
            ->map(fn ($rows)=>$rows->sortByDesc('finished_at')->first());
        $viewed = AssessmentPublicationView::where('student_id',$student->id)
            ->whereIn('assessment_publish_id',$publications->modelKeys())->pluck('assessment_publish_id')->flip();
        $assignments = $publications->map(function ($publication) use ($attemptsByPublication,$viewed) {
            $attempt = $attemptsByPublication->get($publication->id);
            return [
                'publication_id'=>$publication->id,
                'id'=>$publication->assessment_id,
                'title'=>$publication->assessment->title,
                'type'=>$publication->assessment->type,
                'material'=>$publication->assessment->definition['material_title'] ?? 'Materi',
                'teacher'=>$publication->teacher?->name ?? 'Guru',
                'publish_date'=>$publication->publish_date,
                'due_date'=>$publication->due_date,
                'status'=>$attempt
                    ? (($attempt->result['status'] ?? null)==='belum_dinilai'?'waiting':($attempt->web_published_at?'graded':'waiting_publish'))
                    : 'new',
                'score'=>$attempt?->web_published_at ? ($attempt->result['percent'] ?? null) : null,
                'unread'=>!$viewed->has($publication->id),
            ];
        });
        $worksheetAssignments = $this->catalog->assignments($student)->with('material:id,title')
            ->orderByDesc('created_at')->get();
        $worksheetSubmissions = Submission::where('student_id',$student->id)
            ->whereIn('assignment_id',$worksheetAssignments->modelKeys())->orderByDesc('created_at')->get()
            ->groupBy('assignment_id')->map(fn ($rows)=>$rows->first());
        $worksheetScores = Score::where('student_id',$student->id)
            ->whereIn('submission_id',$worksheetSubmissions->pluck('id'))->get()->keyBy('submission_id');
        $progression = app(\App\Services\CourseProgression::class);
        $kkmByMaterial = [];
        foreach ($progression->courses($student) as $course) {
            foreach (array_keys($progression->status($student,$course)) as $materialId) $kkmByMaterial[$materialId] = (int) $course->kkm;
        }
        $prerequisites = app(PrerequisiteGate::class)->pending($student);
        $worksheets = $worksheetAssignments->map(function ($assignment) use ($worksheetSubmissions,$worksheetScores,$kkmByMaterial,$prerequisites) {
            $submission = $worksheetSubmissions->get($assignment->id);
            $score = $submission ? $worksheetScores->get($submission->id) : null;
            return [
                'id'=>$assignment->id,
                'title'=>$assignment->title,
                'material'=>$assignment->material?->title ?? 'Materi',
                'instructions'=>$assignment->instructions,
                'due_at'=>$assignment->due_at,
                'submission_id'=>$submission?->id,
                'body'=>$submission?->body ?? '',
                'file_name'=>$submission?->file_name,
                'link_url'=>$submission?->link_url,
                'score'=>$score ? ['value'=>$score->value,'feedback'=>$score->feedback] : null,
                'remedial'=>$score && isset($kkmByMaterial[$assignment->material_id]) && $score->value < $kkmByMaterial[$assignment->material_id],
                'kkm'=>$kkmByMaterial[$assignment->material_id] ?? null,
                'prerequisite'=>$prerequisites[$assignment->material_id] ?? null,
                'status'=>$score ? 'Sudah dinilai' : ($submission ? 'Menunggu penilaian' : 'Belum dikirim'),
            ];
        });
        $pendingWorksheetCount = $worksheets->where('status','Belum dikirim')->count();
        $unreadCount = $assignments->where('unread',true)->count();
        $unreadSignature = hash('sha256',$assignments->where('unread',true)->pluck('publication_id')->sort()->implode(','));
        $unreadChatCount = $this->unreadChatCount($student);
        $latestTeacherMessages = $this->catalog->messages($student)
            ->whereHas('sender',fn ($query)=>$query->whereIn('role',['admin','teacher']))
            ->with(['sender:id,name,role','attachments'])
            ->latest('created_at')->limit(5)->get();
        return $this->page(['screen'=>'home','student'=>$student,
            'courses'=>app(StudentCourses::class)->cards($student),
            'materials'=>$this->catalog->materials($student)->orderBy('chapter')->get(['id','title','chapter','module_id']),
            'studentTodaySchedules'=>$studentTodaySchedules,
            'latestTeacherMessages'=>$latestTeacherMessages,
            'teacherFeedback'=>JournalEntry::with('teacher:id,name')->where('student_id',$student->id)
                ->whereIn('kind',['komentar','rekomendasi','tindak_lanjut'])->latest()->get(),
            'assessments'=>$assignments,
            'worksheets'=>$worksheets,
            'pendingWorksheetCount'=>$pendingWorksheetCount,
            'unreadCount'=>$unreadCount,
            'unreadSignature'=>$unreadSignature,
            'unreadChatCount'=>$unreadChatCount,
            'history'=>$history,
            'titles'=>CurriculumAssessment::whereIn('id',$history->pluck('assessment_id'))->pluck('title','id'),
        ]);
    }

    public function course(Request $request, StudentCourses $courses, string $id)
    {
        $student = $this->student($request);
        AssessmentPublish::synchronizeStatuses();
        $course = $courses->find($student,(int) $id);
        return $this->page(['screen'=>'course','student'=>$student,'course'=>$course,
            'detail'=>$courses->detail($student,$course)]);
    }

    /** Kursus mandiri: peserta menandai pekan tanpa tugas sebagai selesai dipelajari. */
    public function finishMaterial(Request $request, string $id)
    {
        $student = $this->student($request);
        $material = $this->catalog->materials($student)->findOrFail($id);
        $progression = app(\App\Services\CourseProgression::class);
        $row = null; $course = null;
        foreach ($progression->courses($student) as $candidate) {
            $status = $progression->status($student,$candidate);
            if (isset($status[$material->id])) { $row = $status[$material->id]; $course = $candidate; break; }
        }
        abort_unless($row && $row['open'] && $row['tasks'] === 0,422,'Pekan ini dituntaskan dengan mengerjakan tugasnya.');
        DB::table('student_material_completions')->updateOrInsert(['student_id'=>$student->id,'material_id'=>$material->id],
            ['marked_by'=>$student->user_id,'completed_at'=>now(),'note'=>'Ditandai selesai oleh peserta','updated_at'=>now(),'created_at'=>now()]);
        \App\Services\CourseProgression::forget();
        return redirect()->route('student.course',$course->id)->with('success','Pekan ditandai selesai. Pekan berikutnya sudah terbuka.');
    }

    public function submitWorksheet(Request $request, string $id)
    {
        $student = $this->student($request);
        $input = $request->validate([
            'body'=>'nullable|string|max:20000',
            'file'=>'nullable|file|mimes:pdf|mimetypes:application/pdf|max:10240',
            'link_url'=>'nullable|url:http,https|max:1000',
        ],[
            'body.max'=>'Jawaban maksimal 20.000 karakter.',
            'file.mimes'=>'Berkas tugas harus berformat PDF.',
            'file.mimetypes'=>'Berkas tugas harus berformat PDF.',
            'file.max'=>'Ukuran berkas PDF maksimal 10 MB.',
            'file.uploaded'=>'Berkas gagal diunggah. Pastikan ukurannya tidak lebih dari 10 MB.',
            'link_url.url'=>'Tautan harus diawali http:// atau https://, misalnya tautan Google Drive.',
        ]);
        $input['body'] = trim((string) ($input['body'] ?? ''));
        $input['link_url'] = trim((string) ($input['link_url'] ?? '')) ?: null;

        return DB::transaction(function () use ($request,$student,$id,$input) {
            $student = Student::with(['user','classroom.schoolYear'])->lockForUpdate()->findOrFail($student->id);
            abort_unless($this->active($student),403,'Akun siswa atau tahun ajaran tidak aktif.');
            $assignment = $this->catalog->assignments($student)->where('assignments.id',$id)->lockForUpdate()->firstOrFail();
            abort_if(app(PrerequisiteGate::class)->blocks($student,$assignment->material_id),422,'Kerjakan dulu asesmen awal materi ini sebelum mengirim tugas.');
            $submission = Submission::where('student_id',$student->id)->where('assignment_id',$assignment->id)
                ->latest('created_at')->first();
            $score = $submission ? Score::where('student_id',$student->id)->where('submission_id',$submission->id)->first() : null;
            if ($score) {
                // Kursus mandiri: nilai di bawah KKM boleh diperbaiki (remedial); nilai lama dihapus dan menunggu dinilai ulang.
                $progression = app(\App\Services\CourseProgression::class);
                $remedial = $progression->courses($student)->first(fn ($course) =>
                    array_key_exists($assignment->material_id, $progression->status($student,$course)) && $score->value < $course->kkm);
                abort_unless($remedial,422,'Lembar kerja ini sudah dinilai dan tidak dapat diubah.');
                $score->delete();
            }

            // Sedikitnya satu bentuk jawaban: teks, PDF (baru atau yang sudah ada), atau tautan.
            $hasFile = $request->hasFile('file') || ($submission?->file_name);
            if ($input['body'] === '' && !$hasFile && !$input['link_url'])
                throw ValidationException::withMessages(['body'=>'Isi jawaban, unggah PDF, atau tempel tautan tugas sebelum mengirim.']);

            if ($submission) {
                $submission->body = $input['body'];
                $submission->link_url = $input['link_url'];
                $submission->save();
            } else {
                $submission = Submission::create([
                    'id'=>(string) Str::uuid(),
                    'student_id'=>$student->id,
                    'assignment_id'=>$assignment->id,
                    'body'=>$input['body'],
                    'link_url'=>$input['link_url'],
                ]);
            }
            if ($file = $request->file('file')) {
                // Disimpan privat (storage/app/submissions), hanya dapat dibuka pemilik dan guru kelasnya.
                $file->storeAs('submissions', $submission->id.'.pdf', 'local');
                $submission->file_name = mb_substr($file->getClientOriginalName(), 0, 255);
                $submission->file_size = $file->getSize();
                $submission->save();
            }

            Log::info('student.assignment.submitted',['student_id'=>$student->id,'classroom_id'=>$student->classroom_id,
                'assignment_id'=>$assignment->id,'submission_id'=>$submission->id,'endpoint'=>$request->path(),
                'status_code'=>200,'ip'=>$request->ip()]);

            return redirect()->to(route('student.web',['section'=>'tugas']).'#tugas')
                ->with('success','Jawaban lembar kerja berhasil dikirim.');
        },3);
    }

    /** Siswa membuka PDF tugas miliknya sendiri. */
    public function submissionFile(Request $request, string $id)
    {
        $student = $this->student($request);
        $submission = Submission::where('student_id',$student->id)->whereNotNull('file_name')->findOrFail($id);
        return \App\Services\SubmissionFiles::response($submission);
    }

    public function material(Request $request, string $id)
    {
        $student = $this->student($request);
        $material = $this->catalog->materials($student)->findOrFail($id);
        if ($gate = app(PrerequisiteGate::class)->blocks($student,$material->id))
            return redirect()->route('student.assessment',$gate['id'])
                ->with('success','Kerjakan dulu asesmen awal "'.$gate['title'].'" sebelum membuka materi ini.');
        $media = $this->catalog->media($student)->where('material_id',$material->id)->orderBy('created_at')->get();
        $links = $this->catalog->links($student)->where('material_id',$material->id)->orderBy('created_at')->get();
        $prerequisites = \App\Services\LearningPath::forStudent($material,$student);
        return $this->page(['screen'=>'material','student'=>$student,'material'=>$material,'media'=>$media,'links'=>$links,
            'prerequisites'=>$prerequisites]);
    }

    public function media(Request $request, string $id, string $mediaId)
    {
        $student = $this->student($request);
        $material = $this->catalog->materials($student)->findOrFail($id);
        abort_if(app(PrerequisiteGate::class)->blocks($student,$material->id),403,'Kerjakan dulu asesmen awal materi ini.');
        $media = $this->catalog->media($student)->where('material_id',$material->id)->findOrFail($mediaId);
        Log::info('student.material.media.opened',['student_id'=>$student->id,'material_id'=>$material->id,
            'media_id'=>$media->id,'endpoint'=>$request->path(),'status_code'=>200,'ip'=>$request->ip()]);
        return self::mediaResponse($media);
    }

    /** Mengirim berkas materi: gambar/PDF/MP4 dibuka di browser, dokumen Office diunduh dengan nama aslinya. */
    public static function mediaResponse(\App\Models\Media $media)
    {
        $documents = array_flip(\App\Services\SchoolMedia::DOCUMENTS);
        $inline = ['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','application/pdf'=>'pdf','video/mp4'=>'mp4'];
        abort_unless(isset($inline[$media->mime]) || isset($documents[$media->mime]),404);
        $path = storage_path('app/media/'.$media->id);
        abort_unless(is_file($path),404,'Berkas materi tidak tersedia.');
        if (isset($documents[$media->mime])) {
            $name = preg_replace('/[^\pL\pN ._-]+/u','_',pathinfo($media->name,PATHINFO_FILENAME)) ?: 'materi';
            return response()->download($path,$name.'.'.$documents[$media->mime],['Content-Type'=>$media->mime,
                'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
        }
        return response()->file($path,['Content-Type'=>$media->mime,
            'Content-Disposition'=>'inline; filename="materi-'.$media->id.'.'.$inline[$media->mime].'"',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    public function assessment(Request $request, string $id)
    {
        $student = $this->student($request);
        AssessmentPublish::synchronizeStatuses();
        $assessment = $this->available($student)->findOrFail($id);
        if ($this->submitted($student,$id)) return redirect()->route('student.web');
        if ($assessment->type !== 'diagnostik' && ($gate = app(PrerequisiteGate::class)->blocks($student,$assessment->material_id)))
            return redirect()->route('student.assessment',$gate['id'])
                ->with('success','Kerjakan dulu asesmen awal "'.$gate['title'].'" sebelum asesmen ini.');
        $publication = $this->publication($student,$id);
        if ($publication) {
            $view = AssessmentPublicationView::firstOrCreate(
                ['assessment_publish_id'=>$publication->id,'student_id'=>$student->id],
                ['opened_at'=>now()]
            );
            if ($view->wasRecentlyCreated) Log::info('student.assessment.publication.opened',[
                'student_id'=>$student->id,'teacher_id'=>$publication->teacher_id,'classroom_id'=>$student->classroom_id,
                'assessment_id'=>$id,'assessment_publish_id'=>$publication->id,'endpoint'=>$request->path(),
                'status_code'=>200,'ip'=>$request->ip(),
            ]);
        }
        $draft = $this->draft($student,$id)->first();
        $objectives = collect($assessment->definition['objectives'])->map(fn ($tp)=>[
            'id'=>$tp['id'],'name'=>$tp['name'],
        ]);
        $completed = ObjectiveCompletion::where('student_id',$student->id)->whereIn('objective_id',$objectives->pluck('id'))
            ->pluck('objective_id')->all();
        $questions = collect($assessment->definition['questions'])->map(fn ($q)=>collect($q)
            ->only(['id','type','prompt','options','left','right','weight'])->all())->values();
        return $this->page(['screen'=>'assessment','student'=>$student,'assessment'=>$assessment,
            'questions'=>$questions,'objectives'=>$objectives,'completed'=>$completed,
            'answers'=>$draft ? json_decode($draft->answers,true,512,JSON_THROW_ON_ERROR) : [],
            'revision'=>$draft?->revision ?? 0,
        ]);
    }

    public function save(Request $request, string $id)
    {
        $student = $this->student($request);
        AssessmentPublish::synchronizeStatuses();
        $input = $request->validate(['answers'=>'present|array|max:100','revision'=>'required|integer|min:0','submit'=>'required|boolean']);
        try {
            return DB::transaction(function () use ($request,$student,$id,$input) {
            $student = Student::with(['user','classroom.schoolYear'])->lockForUpdate()->findOrFail($student->id);
            abort_unless($this->active($student),403,'Akun siswa atau tahun ajaran tidak aktif.');
            $existing = $this->submitted($student,$id);
            if ($existing) return response()->json(['submitted'=>true]);
            $assessment = $this->available($student)->lockForUpdate()->findOrFail($id);
            abort_if($assessment->type !== 'diagnostik' && app(PrerequisiteGate::class)->blocks($student,$assessment->material_id),
                422,'Kerjakan dulu asesmen awal materi ini.');
            $publication = $this->publication($student,$id);
            $draft = $this->draft($student,$id);
            $revision = (int) ($draft->value('revision') ?? 0);
            abort_unless($revision === (int) $input['revision'],409,'Draf telah berubah di tab lain. Muat ulang untuk membuka versi tersimpan.');
            $answers = $this->attempts->answers($assessment->definition,$input['answers'],!$input['submit']);
            if ($input['submit']) {
                if ($assessment->type === 'formatif') {
                    $objectiveIds = array_column($assessment->definition['objectives'],'id');
                    $completed = ObjectiveCompletion::where('student_id',$student->id)
                        ->whereIn('objective_id',$objectiveIds)->count();
                    abort_unless($completed === count($objectiveIds),422,'Selesaikan TP pertemuan sebelum mengumpulkan formatif.');
                }
                $attempt = $this->attempts->record($student,(string) Str::uuid(),[
                    'assessment_id'=>$id,'assessment_publish_id'=>$publication?->id,'answers'=>$answers,
                ],'web');
                Log::info('student.assessment.submitted',['student_id'=>$student->id,'classroom_id'=>$student->classroom_id,
                    'teacher_id'=>$student->classroom->teacher_id,'assessment_id'=>$id,'attempt_id'=>$attempt->id,
                    'source'=>'web','status'=>$attempt->result['status'] ?? null,'endpoint'=>$request->path(),
                    'status_code'=>200,'ip'=>$request->ip()]);
                $draft->delete();
                return response()->json(['submitted'=>true]);
            }
            DB::table('web_assessment_drafts')->updateOrInsert(['student_id'=>$student->id,'assessment_id'=>$id],
                ['answers'=>json_encode($answers,JSON_THROW_ON_ERROR),'revision'=>$revision+1]);
            return response()->json(['revision'=>$revision+1]);
            },3);
        } catch (\Throwable $error) {
            $status = $error instanceof \Illuminate\Validation\ValidationException ? 422
                : ($error instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $error->getStatusCode() : 500);
            Log::warning('student.assessment.submission.failed',['student_id'=>$student->id,'assessment_id'=>$id,
                'endpoint'=>$request->path(),'status_code'=>$status,'exception'=>$error::class,'ip'=>$request->ip()]);
            throw $error;
        }
    }

    public function complete(Request $request, string $id, string $objective)
    {
        $student = $this->student($request);
        $assessment = $this->available($student)->findOrFail($id);
        abort_unless(in_array($objective,array_column($assessment->definition['objectives'],'id'),true),404);
        $this->attempts->complete($student,$objective);
        return redirect()->route('student.assessment',$id);
    }

    public function assessmentNotifications(Request $request)
    {
        $student = $this->student($request);
        $this->receipts->markDelivered((int) $student->user_id,$this->catalog->messages($student)->latest('messages.created_at')->limit(100)->get());
        AssessmentPublish::synchronizeStatuses();
        $ids = $this->unreadPublicationIds($student);
        Log::info('student.assessment.notifications.loaded',['student_id'=>$student->id,'classroom_id'=>$student->classroom_id,
            'unread_count'=>count($ids),'endpoint'=>$request->path(),'status_code'=>200,'ip'=>$request->ip()]);
        return response()->json(['count'=>count($ids),'signature'=>hash('sha256',implode(',',$ids)),
            'messages'=>$this->unreadChatCount($student)])->header('Cache-Control','private, no-store');
    }

    private function unreadPublicationIds(Student $student): array
    {
        return AssessmentPublish::availableForStudent($student)
            ->whereHas('assessment',fn ($q)=>$q->whereNull('archived_at')
                ->whereIn('material_id',$this->catalog->materials($student)->select('id')))
            ->whereDoesntHave('views',fn ($q)=>$q->where('student_id',$student->id))
            ->orderBy('id')->pluck('id')->map(fn ($id)=>(string) $id)->all();
    }

    public function page(array $data)
    {
        if (isset($data['student']) && (!array_key_exists('unreadCount',$data) || !array_key_exists('unreadSignature',$data))) {
            AssessmentPublish::synchronizeStatuses();
            $ids = $this->unreadPublicationIds($data['student']);
            $data += ['unreadCount'=>count($ids),'unreadSignature'=>hash('sha256',implode(',',$ids))];
        }
        if (isset($data['student']) && !array_key_exists('unreadChatCount',$data)) {
            $data['unreadChatCount'] = $this->unreadChatCount($data['student']);
        }
        $data += ['unreadCount'=>0,'unreadSignature'=>hash('sha256','')];
        $data += ['unreadChatCount'=>0];
        return response()->view('student',$data)->header('Cache-Control','private, no-store');
    }

    private function unreadChatCount(Student $student): int
    {
        return DB::table('messages')->where('classroom_id',$student->classroom_id)->whereNull('moderated_at')
            ->where('sender_id','!=',$student->user_id)
            ->where(fn ($q)=>$q->whereNull('student_id')->orWhere('student_id',$student->id))
            ->whereNotExists(fn ($q)=>$q->selectRaw('1')->from('message_reads')
                ->whereColumn('message_reads.message_id','messages.id')->where('message_reads.user_id',$student->user_id))->count();
    }

    public function student(Request $request): Student
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'student',403);
        $student = $user->student()->with(['user','classroom.schoolYear'])->first();
        abort_unless($student && $this->active($student),403,'Akun siswa atau tahun ajaran tidak aktif.');
        return $student;
    }

    private function active(Student $student): bool
    {
        return $student->user->role === 'student' && $student->user->active && $student->classroom?->schoolYear?->active;
    }

    private function available(Student $student)
    {
        return CurriculumAssessment::whereNull('archived_at')
            ->whereIn('material_id',$this->catalog->materials($student)->select('id'))
            ->where(function ($query) use ($student) {
            $query->whereHas('publications',fn ($q)=>$q->whereIn('id',AssessmentPublish::availableForStudent($student)->select('id')))
                ->orWhere(fn ($legacy)=>$legacy->whereDoesntHave('publications')->whereNotNull('published_at')
                    ->whereIn('material_id',$this->catalog->materials($student)->select('id'))
                    ->where(fn ($q)=>$q->whereNull('classroom_id')->orWhere('classroom_id',$student->classroom_id))
                    ->where(fn ($q)=>$q->whereNull('target_student_id')->orWhere('target_student_id',$student->id)));
        });
    }

    private function publication(Student $student, string $assessmentId): ?AssessmentPublish
    {
        return AssessmentPublish::availableForStudent($student)->where('assessment_id',$assessmentId)->first();
    }

    private function draft(Student $student, string $id)
    {
        return DB::table('web_assessment_drafts')->where('student_id',$student->id)->where('assessment_id',$id);
    }

    private function submitted(Student $student, string $id): bool
    {
        return AssessmentAttempt::where('student_id',$student->id)->where('assessment_id',$id)->exists();
    }
}
