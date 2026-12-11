<?php

namespace App\Services;

use App\Models\{Answer, LearningProgress, Material, Question, Reflection, ReflectionEntry, Score, Student, StudentDevice, Submission, SyncReceipt, TeacherMessage};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use App\Models\NoncognitiveProfile;

final class SyncService
{
    public function __construct(private readonly StudentCatalog $catalog, private readonly CurriculumAttempts $attempts) {}

    public function accept(Student $student, int $deviceId, array $event): array
    {
        $kind = $event['kind'];
        $data = Validator::make($event['payload'], match ($kind) {
            'answer' => ['question_id'=>'required|uuid','choice'=>'required|integer|min:0|max:9'],
            'submission' => ['assignment_id'=>'required|uuid','body'=>'required|string|max:20000'],
            'reflection' => ['material_id'=>'required|uuid','body'=>'required|string|max:10000','responses'=>'nullable|array',
                'responses.*'=>'nullable|string|max:3000'],
            'progress' => ['material_id'=>'required|uuid','percent'=>'required|integer|min:0|max:100'],
            'objective_complete' => ['objective_id'=>'required|uuid'],
            'assessment' => ['assessment_id'=>'required|uuid','answers'=>'required|array|min:1|max:100','finished_at'=>'nullable|date'],
            'noncognitive' => $this->noncognitiveRules($event['payload']),
            'message' => ['title'=>'required|string|max:150','body'=>'required|string|max:10000','reply_to'=>'nullable|uuid'],
        })->validate();
        ksort($data);
        $hash = hash('sha256',json_encode([$kind,$data],JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($student,$deviceId,$event,$kind,$data,$hash) {
            $student = Student::with(['user','classroom.schoolYear'])->lockForUpdate()->findOrFail($student->id);
            abort_unless(StudentDevice::whereKey($deviceId)->where('student_id',$student->id)->exists(),401);
            abort_unless($student->user->active && $student->classroom->schoolYear->active,403);

            $receipt = SyncReceipt::find($event['id']);
            if ($receipt) {
                abort_unless($receipt->student_id === $student->id && hash_equals($receipt->payload_hash,$hash),409);
                return ['id'=>$receipt->id,'accepted'=>true,'duplicate'=>true];
            }

            $attributes = ['student_id'=>$student->id];
            switch ($kind) {
                case 'answer':
                    $question = Question::withTrashed()->find($data['question_id']);
                    $material = $this->accessibleMaterial($student,$question?->material_id);
                    if (!$question || !array_key_exists($data['choice'],$question->choices)) $this->invalid('Pilihan latihan tidak tersedia.');
                    $correct = (int) $data['choice'] === (int) $question->correct_index;
                    Answer::create($attributes + ['id'=>$event['id'],'question_id'=>$question->id,
                        'choice'=>$data['choice'],'correct'=>$correct,'feedback'=>$question->explanation]);
                    Score::create($attributes + ['answer_id'=>$event['id'],'title'=>$material->title,
                        'value'=>$correct ? 100 : 0,'feedback'=>$question->explanation]);
                    break;

                case 'submission':
                    $assignment = $this->catalog->assignments($student)->find($data['assignment_id']);
                    if (!$assignment) $this->invalid('Tugas belum ditetapkan untuk akun siswa ini.');
                    Submission::create($attributes + ['id'=>$event['id'],'assignment_id'=>$assignment->id,'body'=>$data['body']]);
                    break;

                case 'reflection':
                    $material = $this->accessibleMaterial($student,$data['material_id']);
                    Reflection::updateOrCreate($attributes + ['material_id'=>$material->id], ['body'=>$data['body']]);
                    ReflectionEntry::create(['id'=>$event['id'],'student_id'=>$student->id,'material_id'=>$material->id,
                        'responses'=>$data['responses'] ?? ['important'=>$data['body']]]);
                    \App\Models\JournalEntry::firstOrCreate(['id'=>$event['id']],$attributes + ['kind'=>'refleksi',
                        'body'=>$material->title."\n".$data['body']]);
                    break;

                case 'progress':
                    $material = $this->accessibleMaterial($student,$data['material_id']);
                    $key = $attributes + ['material_id'=>$material->id];
                    $previous = LearningProgress::where($key)->value('percent') ?? 0;
                    LearningProgress::updateOrCreate($key,['percent'=>max((int) $previous,(int) $data['percent'])]);
                    break;

                case 'objective_complete':
                    $objective = \App\Models\LearningObjective::find($data['objective_id']);
                    if (!$objective || !$this->catalog->materialIsAccessible($student,$objective->material_id)) {
                        $this->invalid('Materi TP ini belum ditetapkan atau belum mendapat hak akselerasi.');
                    }
                    $this->attempts->complete($student,$data['objective_id']);
                    break;
                case 'assessment':
                    $this->attempts->record($student,$event['id'],$data,'sinkron',$student->user_id);
                    break;
                case 'noncognitive':
                    $profile = NoncognitiveProfile::create($attributes + ['id'=>$event['id'],'responses'=>$data]);
                    app(LearningProfileRecorder::class)->selfReport($student,$profile);
                    break;
                case 'message':
                    $reply = $data['reply_to'] ?? null;
                    if ($reply && !$this->catalog->messages($student)->whereKey($reply)->exists()) {
                        $this->invalid('Pesan yang ditanggapi tidak tersedia.');
                    }
                    TeacherMessage::create($attributes + ['id'=>$event['id'],'sender_id'=>$student->user_id,
                        'classroom_id'=>$student->classroom_id,'reply_to'=>$reply,'kind'=>$reply ? 'tanggapan' : 'pertanyaan',
                        'title'=>$data['title'],'body'=>$data['body']]);
                    break;
            }

            SyncReceipt::create($attributes + ['id'=>$event['id'],'payload_hash'=>$hash,'kind'=>$kind]);
            return ['id'=>$event['id'],'accepted'=>true,'duplicate'=>false];
        },3);
    }

    private function accessibleMaterial(Student $student, ?string $id): Material
    {
        $material = $id ? $this->catalog->materials($student)->whereKey($id)->first() : null;
        if (!$material) $this->invalid('Materi belum ditetapkan atau belum mendapat hak akselerasi.');
        return $material;
    }

    private function noncognitiveRules(array $payload): array
    {
        if ((int) ($payload['schema_version'] ?? 0) === 2) {
            $choices = [
                'readiness'=>['Saya bisa mulai sendiri','Saya ingin melihat contoh dulu','Saya ingin dibantu membagi langkah'],
                'study_habit'=>['Saya belajar dengan jadwal','Saya biasanya belajar saat ada tugas','Saya masih membangun kebiasaan belajar'],
                'activity_preference'=>['Membaca dan merangkum','Latihan bertahap','Diskusi','Simulasi atau praktik','Contoh dikerjakan bersama'],
                'motivation_support'=>['Target kecil','Contoh dekat dengan kehidupan sehari-hari','Diskusi bersama teman','Tantangan bertahap','Umpan balik setelah mencoba'],
                'digital_access'=>['Perangkat dan internet tersedia','Berbagi perangkat','Menggunakan perangkat sekolah','Akses internet atau perangkat terbatas'],
                'barrier'=>['Tidak ada kendala khusus','Akses internet terbatas','Berbagi perangkat','Waktu belajar terbatas','Bacaan atau istilah sulit','Membutuhkan tempat belajar yang tenang','Kendala lainnya'],
            ];
            return ['schema_version'=>['required','integer','in:2']]
                + collect($choices)->mapWithKeys(fn ($items,$field)=>[$field=>['required',Rule::in($items)]])->all()
                + ['interest'=>['nullable','string','max:300'],'support_request'=>['nullable','string','max:500']];
        }

        // Keep older offline clients working; their answers remain historical self-reports.
        return collect(NoncognitiveProfile::OPTIONS)->mapWithKeys(fn ($choices,$field)=>
            [$field=>['required',Rule::in($choices)]])->all();
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['payload'=>$message]);
    }
}
