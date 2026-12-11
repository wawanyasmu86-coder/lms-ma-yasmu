<?php

namespace App\Http\Controllers;

use App\Models\{Pairing, Student, StudentDevice};
use App\Services\{SchoolIdentity, StudentCatalog, SyncService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class StudentApi
{
    public function health()
    {
        return response()->json(['protocol'=>1,'school'=>SchoolIdentity::id(),'generation'=>SchoolIdentity::generation(),'name'=>config('app.name')])
            ->header('Cache-Control','no-store');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['nis'=>'required|string|max:40','password'=>'required|string|max:72',
            'student_id'=>'nullable|integer']);
        return DB::transaction(function () use ($data) {
            $student = Student::with(['user','classroom.schoolYear'])->where('nis',$data['nis'])->lockForUpdate()->first();
            abort_unless($student && $student->user->active && $student->user->role === 'student'
                && $student->classroom->schoolYear->active
                && (!isset($data['student_id']) || (int) $data['student_id'] === (int) $student->id)
                && $student->user->password && strlen($data['password']) <= 72
                && Hash::check($data['password'],$student->user->password),422,
                'NIS atau kata sandi salah, atau akun siswa belum aktif.');
            Pairing::where('student_id',$student->id)->delete();
            return $this->deviceResponse($student);
        },3);
    }

    public function pair(Request $request)
    {
        $data = $request->validate(['code'=>'required|string|regex:/^[A-Fa-f0-9]{16}$/D','student_id'=>'nullable|integer']);
        $codeHash = hash('sha256',strtolower($data['code']));
        $studentId = Pairing::where('code_hash',$codeHash)->value('student_id');
        abort_unless($studentId && (!isset($data['student_id']) || (int) $data['student_id'] === (int) $studentId),
            422,'Kode pasangan salah, kedaluwarsa, atau milik siswa lain.');

        return DB::transaction(function () use ($studentId,$codeHash) {
            $student = Student::with(['user','classroom.schoolYear'])->lockForUpdate()->findOrFail($studentId);
            $pairing = Pairing::where('student_id',$studentId)->where('code_hash',$codeHash)
                ->where('expires_at','>',now())->first();
            abort_unless($pairing && $student->user->active && $student->classroom->schoolYear->active,
                422,'Kode pasangan salah atau kedaluwarsa.');
            $pairing->delete();
            return $this->deviceResponse($student);
        },3);
    }

    private function deviceResponse(Student $student)
    {
        $token = bin2hex(random_bytes(32));
        StudentDevice::where('student_id',$student->id)->delete();
        StudentDevice::create(['student_id'=>$student->id,'token_hash'=>hash('sha256',$token)]);
        return response()->json(['token'=>$token,'school'=>SchoolIdentity::id(),'generation'=>SchoolIdentity::generation(),
            'student'=>['id'=>$student->id,'name'=>$student->user->name,'nis'=>$student->nis,'nisn'=>$student->nisn,
                'grade'=>$student->classroom->grade,'classroom_id'=>$student->classroom_id,'classroom'=>$student->classroom->name]])
            ->header('Cache-Control','no-store');
    }

    public function upload(Request $request, SyncService $sync)
    {
        $event = $request->validate([
            'id'=>'required|uuid','kind'=>'required|in:answer,submission,reflection,progress,message,objective_complete,assessment,noncognitive','payload'=>'required|array',
        ]);
        return response()->json($sync->accept($request->attributes->get('student'),
            $request->attributes->get('student_device'),$event));
    }

    public function download(Request $request, StudentCatalog $catalog)
    {
        return response()->json(['protocol'=>1,'data'=>$catalog->snapshot($request->attributes->get('student'))])
            ->header('Cache-Control','no-store');
    }

    public function collection(Request $request, StudentCatalog $catalog, string $collection)
    {
        $student = $request->attributes->get('student');
        $rows = match ($collection) {
            'materials'=>$catalog->materials($student)->orderBy('chapter')->get(),
            'assignments'=>$catalog->assignments($student)->get(),
            'messages'=>$catalog->messages($student)->latest()->get(),
            'progress'=>\App\Models\LearningProgress::where('student_id',$student->id)->get(),
            'journal'=>$catalog->curriculum($student)['learning_journal'],
            'diagnostic','formative','summative','remedial'=>$catalog->curriculum($student)['curriculum_assessments']
                ->where('type',['diagnostic'=>'diagnostik','formative'=>'formatif','summative'=>'sumatif','remedial'=>'remedial'][$collection])->values(),
        };
        return response()->json($rows)->header('Cache-Control','no-store');
    }

    public function media(Request $request, StudentCatalog $catalog, string $id)
    {
        $media = $catalog->media($request->attributes->get('student'))->whereKey($id)->firstOrFail();
        $path = storage_path('app/media/'.$media->id);
        abort_unless(is_file($path) && in_array($media->mime,['image/png','image/jpeg','image/webp','application/pdf','video/mp4'],true),404);
        return response()->file($path,['Content-Type'=>$media->mime,'Cache-Control'=>'private, no-store',
            'X-Content-Type-Options'=>'nosniff']);
    }
}
