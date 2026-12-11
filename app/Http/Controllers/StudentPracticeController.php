<?php

namespace App\Http\Controllers;

use App\Models\{Answer, PracticeAttempt, Question, Score};
use App\Services\StudentCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class StudentPracticeController
{
    private const LEVELS = ['easy','medium','hard'];

    public function __construct(private readonly StudentWeb $web, private readonly StudentCatalog $catalog) {}

    public function index(Request $request)
    {
        $student = $this->web->student($request);
        return $this->page($student, ['screen'=>'practice']);
    }

    public function start(Request $request)
    {
        $student = $this->web->student($request);
        $data = $request->validate([
            'mode'=>'required|in:mandiri,terarah,acak,bertahap,kompetensi',
            'material_id'=>'nullable|uuid','assignment_id'=>'nullable|uuid',
            'question_count'=>'nullable|integer|min:1|max:40',
        ]);
        $assignment = null;
        if ($data['mode'] === 'terarah') {
            $assignment = $this->catalog->assignments($student)->where('published',true)->findOrFail($data['assignment_id'] ?? '');
            $material = $this->catalog->materials($student)->findOrFail($assignment->material_id);
            $count = min((int) ($assignment->practice_question_count ?: 10),40);
        } else {
            $material = $this->catalog->materials($student)->findOrFail($data['material_id'] ?? '');
            $count = (int) ($data['question_count'] ?? 10);
        }

        $pool = Question::where('material_id',$material->id)->get(['id','material_id','prompt','choices','difficulty','explanation']);
        if ($pool->isEmpty()) throw ValidationException::withMessages(['material_id'=>'Belum ada soal latihan untuk materi ini.']);
        $level = null;
        if ($data['mode'] === 'bertahap') {
            $previous = PracticeAttempt::where('student_id',$student->id)->where('material_id',$material->id)
                ->where('mode','bertahap')->whereNotNull('finished_at')->latest('finished_at')->first();
            $last = $previous?->difficulty_level;
            $index = $last === null ? 0 : array_search($last,self::LEVELS,true);
            $index = $index === false ? 0 : ($previous->score >= 80 ? min($index + 1,count(self::LEVELS)-1) : $index);
            $level = self::LEVELS[$index];
            $filtered = $pool->where('difficulty',$level)->values();
            if ($filtered->isNotEmpty()) $pool = $filtered;
        }
        $selected = $data['mode'] === 'acak' ? $this->balanced($pool,$count) : $pool->shuffle()->take($count)->values();
        if ($selected->isEmpty()) throw ValidationException::withMessages(['material_id'=>'Belum ada soal latihan yang dapat dibuka.']);

        $attempt = PracticeAttempt::create([
            'student_id'=>$student->id,'material_id'=>$material->id,'assignment_id'=>$assignment?->id,
            'mode'=>$data['mode'],'difficulty_level'=>$level,'question_ids'=>$selected->pluck('id')->all(),'started_at'=>now(),
        ]);
        return $this->page($student,[
            'screen'=>'practice','practiceAttempt'=>$attempt,'practiceQuestions'=>$selected->map(fn ($question)=>[
                'id'=>$question->id,'prompt'=>$question->prompt,'choices'=>$question->choices,
            ]),'practiceMaterial'=>$material,
        ]);
    }

    public function submit(Request $request, string $id)
    {
        $student = $this->web->student($request);
        $data = $request->validate(['answers'=>'nullable|array|max:40','answers.*'=>'nullable|integer|min:0|max:9']);
        $data['answers'] ??= [];
        $attempt = PracticeAttempt::where('student_id',$student->id)->findOrFail($id);
        abort_if($attempt->finished_at,409,'Latihan ini sudah dikumpulkan.');
        $expected = array_map('strval',$attempt->question_ids ?? []);
        if (array_diff(array_keys($data['answers']),$expected)) {
            throw ValidationException::withMessages(['answers'=>'Ada jawaban yang tidak termasuk sesi latihan ini.']);
        }

        $result = DB::transaction(function () use ($attempt,$student,$data,$expected) {
            $attempt = PracticeAttempt::lockForUpdate()->where('student_id',$student->id)->findOrFail($attempt->id);
            abort_if($attempt->finished_at,409,'Latihan ini sudah dikumpulkan.');
            $questions = Question::whereIn('id',$expected)->with('material:id,title')->get()->keyBy('id');
            abort_unless($questions->count() === count($expected),409,'Bank soal latihan ini sudah berubah.');
            $rows = [];
            $correctCount = 0;
            foreach ($expected as $questionId) {
                $question = $questions->get($questionId);
                $unanswered = !array_key_exists($questionId,$data['answers']);
                $choice = $unanswered ? 0 : (int) $data['answers'][$questionId];
                if (!$unanswered) abort_unless(array_key_exists($choice,$question->choices),422,'Pilihan jawaban tidak tersedia.');
                $correct = !$unanswered && $choice === (int) $question->correct_index;
                $correctCount += $correct ? 1 : 0;
                $answerId = (string) Str::uuid();
                Answer::create(['id'=>$answerId,'student_id'=>$student->id,'question_id'=>$question->id,
                    'practice_attempt_id'=>$attempt->id,'choice'=>$choice,'correct'=>$correct,'feedback'=>$question->explanation]);
                Score::create(['id'=>(string) Str::uuid(),'student_id'=>$student->id,'answer_id'=>$answerId,
                    'title'=>$question->material?->title ?? 'Latihan','value'=>$correct ? 100 : 0,'feedback'=>$question->explanation]);
                $rows[] = ['id'=>$question->id,'prompt'=>$question->prompt,'choices'=>$question->choices,
                    'selected'=>$unanswered ? null : $choice,'correct_index'=>(int) $question->correct_index,
                    'correct'=>$correct,'explanation'=>$question->explanation];
            }
            $score = (int) round(100*$correctCount/count($expected));
            $elapsed = min(65535,max(0,(int) abs($attempt->started_at->diffInSeconds(now()))));
            $attempt->update(['answers'=>$rows,'score'=>$score,'elapsed_seconds'=>$elapsed,'finished_at'=>now()]);
            return $attempt->fresh();
        },3);
        return redirect()->route('student.practice.result',$result->id);
    }

    public function result(Request $request, string $id)
    {
        $student = $this->web->student($request);
        $attempt = PracticeAttempt::with('material')->where('student_id',$student->id)->findOrFail($id);
        abort_unless($attempt->finished_at,404);
        return $this->page($student,['screen'=>'practice','practiceResult'=>$attempt]);
    }

    private function balanced($pool, int $count)
    {
        $groups = collect(self::LEVELS)->mapWithKeys(fn ($level)=>[$level=>$pool->where('difficulty',$level)->shuffle()->values()]);
        $selected = collect();
        while ($selected->count() < $count && $groups->contains(fn ($group)=>$group->isNotEmpty())) {
            foreach (self::LEVELS as $level) {
                if ($groups[$level]->isEmpty()) continue;
                $selected->push($groups[$level]->shift());
                if ($selected->count() >= $count) break;
            }
        }
        return $selected->shuffle()->values();
    }

    private function page($student, array $state)
    {
        $state += [
            'student'=>$student,
            'materials'=>$this->catalog->materials($student)->orderBy('chapter')->get(['id','title','chapter']),
            'practiceAssignments'=>$this->catalog->assignments($student)->where('published',true)->latest()
                ->get(['id','material_id','title','practice_question_count']),
            'practiceHistory'=>PracticeAttempt::with('material:id,title')->where('student_id',$student->id)->latest()->limit(12)->get(),
        ];
        return $this->web->page($state);
    }
}
