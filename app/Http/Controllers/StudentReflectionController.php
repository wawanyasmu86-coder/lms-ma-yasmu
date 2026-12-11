<?php

namespace App\Http\Controllers;

use App\Models\{JournalEntry, Reflection, ReflectionEntry};
use App\Services\StudentCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class StudentReflectionController
{
    public function __construct(private readonly StudentWeb $web, private readonly StudentCatalog $catalog) {}

    public function index(Request $request)
    {
        $student = $this->web->student($request);
        return $this->web->page([
            'screen'=>'reflection','student'=>$student,
            'materials'=>$this->catalog->materials($student)->orderBy('chapter')->get(['id','title','chapter']),
            'reflectionHistory'=>ReflectionEntry::with('material:id,title')->where('student_id',$student->id)
                ->latest('created_at')->limit(50)->get(),
        ]);
    }

    public function save(Request $request)
    {
        $student = $this->web->student($request);
        $data = $request->validate([
            'material_id'=>'required|uuid','responses'=>'required|array',
            'responses.important'=>'required|string|max:3000',
            'responses.understood'=>'required|string|max:3000',
            'responses.difficult'=>'required|string|max:3000',
            'responses.questions'=>'required|string|max:3000',
            'responses.feelings'=>'required|string|max:1000',
            'responses.plan'=>'required|string|max:3000',
        ]);
        $material = $this->catalog->materials($student)->findOrFail($data['material_id']);
        $body = "Hal penting yang dipelajari:\n{$data['responses']['important']}\n\nBagian yang dipahami:\n{$data['responses']['understood']}\n\nBagian yang sulit:\n{$data['responses']['difficult']}\n\nPertanyaan:\n{$data['responses']['questions']}\n\nPerasaan:\n{$data['responses']['feelings']}\n\nRencana belajar:\n{$data['responses']['plan']}";
        $id = (string) Str::uuid();
        ReflectionEntry::create(['id'=>$id,'student_id'=>$student->id,'material_id'=>$material->id,'responses'=>$data['responses']]);
        Reflection::updateOrCreate(['student_id'=>$student->id,'material_id'=>$material->id],['body'=>$body]);
        JournalEntry::create(['id'=>$id,'student_id'=>$student->id,'material_id'=>$material->id,'kind'=>'refleksi',
            'body'=>$material->title."\n".$body]);
        return redirect()->route('student.reflections')->with('success','Refleksi tersimpan. Guru dapat membaca dan memberi tanggapan.');
    }
}
