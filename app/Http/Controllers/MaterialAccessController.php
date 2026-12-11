<?php

namespace App\Http\Controllers;

use App\Models\{Assignment, Classroom, LearningModule, Material, Student, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MaterialAccessController
{
    private function classes(User $user)
    {
        return Classroom::query()->when($user->role !== 'admin', fn ($query) => $query->where('teacher_id', $user->id));
    }

    private function students(User $user)
    {
        return Student::whereIn('classroom_id', $this->classes($user)->select('id'));
    }

    private function modules(User $user, ?int $grade = null)
    {
        return LearningModule::where('published', true)
            ->when($user->role !== 'admin', fn ($query) => $query->where('teacher_id', $user->id))
            ->when($grade !== null, fn ($query) => $query->where('grade', $grade));
    }

    private function materials(User $user, ?int $grade = null)
    {
        return Material::where('materials.published', true)
            ->whereIn('materials.module_id', $this->modules($user, $grade)->select('id'));
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $classes = $this->classes($user)->orderBy('name')->get(['id','name','grade']);
        $classId = $request->integer('classroom_id') ?: $classes->first()?->id;
        $classroom = $classId ? $this->classes($user)->findOrFail($classId) : null;
        $students = $classroom
            ? $this->students($user)->where('classroom_id', $classroom->id)->with('user:id,name')->orderBy('id')->get()
            : collect();
        $materials = $classroom
            ? $this->materials($user, (int) $classroom->grade)->with('module:id,title,semester')
                ->join('modules as material_modules','material_modules.id','=','materials.module_id')
                ->orderBy('material_modules.semester')->orderBy('materials.chapter')->get([
                    'materials.id','materials.module_id','materials.title','materials.chapter',
                ])
            : collect();
        $studentIds = $students->modelKeys();
        $materialIds = $materials->modelKeys();

        return response()->json([
            'classes'=>$classes,
            'students'=>$students->map(fn ($student) => ['id'=>$student->id,'name'=>$student->user->name]),
            'materials'=>$materials->map(fn ($material) => [
                'id'=>$material->id,'title'=>$material->title,'chapter'=>$material->chapter,
                'module_title'=>$material->module->title,'semester'=>$material->module->semester,
            ]),
            'assigned_material_ids'=>$classroom ? Assignment::where('published',true)
                ->whereIn('material_id',$materialIds)->where(fn ($query) => $query
                    ->whereNull('classroom_id')->orWhere('classroom_id',$classroom->id))->pluck('material_id')->unique()->values() : [],
            'completions'=>$studentIds && $materialIds ? DB::table('student_material_completions')
                ->whereIn('student_id',$studentIds)->whereIn('material_id',$materialIds)->get() : [],
            'grants'=>$studentIds && $materialIds ? DB::table('student_material_access_grants')
                ->whereIn('student_id',$studentIds)->whereIn('material_id',$materialIds)->get() : [],
            'progress'=>$studentIds && $materialIds ? DB::table('learning_progress')
                ->whereIn('student_id',$studentIds)->whereIn('material_id',$materialIds)->get() : [],
        ]);
    }

    public function completion(Request $request)
    {
        $data = $request->validate([
            'student_id'=>'required|integer',
            'material_id'=>'required|uuid',
            'completed'=>'required|boolean',
            'note'=>'nullable|string|max:2000',
        ]);
        $user = $request->user();
        $student = $this->students($user)->findOrFail($data['student_id']);
        $material = $this->materials($user, (int) $student->classroom->grade)->findOrFail($data['material_id']);
        if ($data['completed']) {
            $assigned = Assignment::where('published',true)->where('material_id',$material->id)
                ->where(fn ($query) => $query->whereNull('classroom_id')->orWhere('classroom_id',$student->classroom_id))->exists();
            $accelerated = DB::table('student_material_access_grants')->where('student_id',$student->id)
                ->where('material_id',$material->id)->whereNull('revoked_at')->exists();
            abort_unless($assigned || $accelerated,422,'Tetapkan materi kepada kelas atau beri hak akselerasi sebelum mengonfirmasi ketuntasan.');
        }
        $now = now();
        $current = DB::table('student_material_completions')->where('student_id',$student->id)
            ->where('material_id',$material->id)->first();

        if ($data['completed']) {
            $values = ['marked_by'=>$user->id,'completed_at'=>$now,'note'=>$data['note'] ?? null,'updated_at'=>$now];
            if ($current) DB::table('student_material_completions')->where('id',$current->id)->update($values);
            else DB::table('student_material_completions')->insert($values + [
                'student_id'=>$student->id,'material_id'=>$material->id,'created_at'=>$now,
            ]);
        } elseif ($current) {
            DB::table('student_material_completions')->where('id',$current->id)->update([
                'marked_by'=>$user->id,'completed_at'=>null,'note'=>$data['note'] ?? null,'updated_at'=>$now,
            ]);
            DB::table('student_material_access_grants')->where('student_id',$student->id)
                ->where('completed_material_id',$material->id)->whereNull('revoked_at')->update([
                    'revoked_by'=>$user->id,'revoked_at'=>$now,'updated_at'=>$now,
                ]);
        }

        return response()->json(['saved'=>true]);
    }

    public function acceleration(Request $request)
    {
        $data = $request->validate([
            'student_id'=>'required|integer',
            'completed_material_id'=>'required|uuid',
            'material_id'=>'required|uuid',
            'enabled'=>'required|boolean',
            'note'=>'nullable|string|max:2000',
        ]);
        $user = $request->user();
        $student = $this->students($user)->findOrFail($data['student_id']);
        $source = $this->materials($user, (int) $student->classroom->grade)->with('module:id,semester')->findOrFail($data['completed_material_id']);
        $target = $this->materials($user, (int) $student->classroom->grade)->with('module:id,semester')->findOrFail($data['material_id']);

        if ($data['enabled']) {
            abort_unless(DB::table('student_material_completions')->where('student_id',$student->id)
                ->where('material_id',$source->id)->whereNotNull('completed_at')->exists(),422,
                'Guru perlu menetapkan materi sebelumnya tuntas terlebih dahulu.');
            $sourceSemester = (int) $source->module->semester;
            $targetSemester = (int) $target->module->semester;
            $isAhead = $targetSemester > $sourceSemester
                || ($targetSemester === $sourceSemester && (int) $target->chapter > (int) $source->chapter);
            abort_unless($isAhead,422,'Materi akselerasi harus berada setelah materi yang sudah tuntas.');
            $now = now();
            DB::table('student_material_access_grants')->updateOrInsert(
                ['student_id'=>$student->id,'material_id'=>$target->id],
                ['completed_material_id'=>$source->id,'granted_by'=>$user->id,'revoked_by'=>null,
                    'granted_at'=>$now,'revoked_at'=>null,'note'=>$data['note'] ?? null,'created_at'=>$now,'updated_at'=>$now]
            );
        } else {
            DB::table('student_material_access_grants')->where('student_id',$student->id)
                ->where('material_id',$target->id)->whereNull('revoked_at')->update([
                    'revoked_by'=>$user->id,'revoked_at'=>now(),'updated_at'=>now(),
                ]);
        }

        return response()->json(['saved'=>true]);
    }
}
