<?php

namespace App\Services;

use App\Models\{Answer, Assignment, LearningModule, LearningProgress, Material, MaterialLink, Media, Question, Reflection, Score, Student, Submission, TeacherMessage};
use Illuminate\Support\Facades\DB;

final class StudentCatalog
{
    public function modules(Student $student)
    {
        return LearningModule::whereIn('modules.id', $this->materials($student)->select('materials.module_id'));
    }

    public function materials(Student $student)
    {
        $assigned = Assignment::where('published', true)
            ->where(fn ($query) => $query->whereNull('classroom_id')->orWhere('classroom_id', $student->classroom_id))
            ->whereIn('material_id', $this->publishedMaterials($student)->select('materials.id'))
            ->select('material_id');
        $accelerated = DB::table('student_material_access_grants')
            ->where('student_id', $student->id)->whereNull('revoked_at')->select('material_id');

        $progression = app(CourseProgression::class);
        $selfPaced = $progression->unlockedMaterialIds($student);
        $gated = $progression->gatedMaterialIds($student);

        return $this->publishedMaterials($student)->where(fn ($query) => $query
            ->where(fn ($q) => $q->whereIn('materials.id', $assigned)->when($gated, fn ($q) => $q->whereNotIn('materials.id', $gated)))
            ->orWhereIn('materials.id', $accelerated)
            ->when($selfPaced, fn ($q) => $q->orWhereIn('materials.id', $selfPaced)));
    }

    public function assignments(Student $student)
    {
        return Assignment::where('published', true)->whereIn('material_id', $this->materials($student)->select('materials.id'))
            ->where(fn ($q) => $q->whereNull('classroom_id')->orWhere('classroom_id', $student->classroom_id));
    }

    public function materialIsAccessible(Student $student, string $materialId): bool
    {
        return $this->materials($student)->where('materials.id', $materialId)->exists();
    }

    private function publishedMaterials(Student $student)
    {
        return Material::where('materials.published', true)->whereIn('materials.module_id',
            LearningModule::where('grade', $student->classroom->grade)->where('published', true)->select('id'));
    }

    public function messages(Student $student)
    {
        return TeacherMessage::where('classroom_id', $student->classroom_id)
            ->where(fn ($q) => $q->whereNull('student_id')->orWhere('student_id', $student->id));
    }

    public function media(Student $student)
    {
        return Media::whereIn('material_id', $this->materials($student)->select('id'));
    }

    public function links(Student $student)
    {
        return MaterialLink::whereIn('material_id', $this->materials($student)->select('id'));
    }

    public function snapshot(Student $student): array
    {
        return DB::transaction(fn () => [
            'material_access_version' => 1,
            'students' => [['id'=>$student->id,'name'=>$student->user->name,'nis'=>$student->nis,
                'nisn'=>$student->nisn,'classroom'=>$student->classroom->name,'classroom_id'=>$student->classroom_id,'grade'=>$student->classroom->grade]],
            'classes' => [['id'=>$student->classroom_id,'name'=>$student->classroom->name,'grade'=>$student->classroom->grade]],
            'modules' => $this->modules($student)->orderBy('semester')->get(),
            'materials' => $this->materials($student)->orderBy('chapter')->get(),
            'media' => $this->media($student)->get(['id','material_id','kind','name','mime','bytes','sha256']),
            'assignments' => $this->assignments($student)->get(),
            'questions' => Question::whereIn('material_id',$this->materials($student)->select('id'))
                ->get(['id','material_id','prompt','choices']),
            'answers' => Answer::where('student_id',$student->id)->latest()->get(),
            'submissions' => Submission::where('student_id',$student->id)->latest()->get(),
            'scores' => Score::where('student_id',$student->id)->latest('updated_at')->get(),
            'reflections' => Reflection::where('student_id',$student->id)->get(),
            'learning_progress' => LearningProgress::where('student_id',$student->id)->get(),
            'teacher_messages' => $this->messages($student)->join('users','users.id','=','messages.sender_id')
                ->latest('messages.created_at')->get(['messages.*','users.name as sender_name','users.role as sender_role']),
        ] + $this->curriculum($student));
    }

    public function curriculum(Student $student): array
    {
        $attempts = \App\Models\AssessmentAttempt::where('student_id',$student->id)->latest('finished_at')->get();
        $assessments = \App\Models\CurriculumAssessment::whereNotNull('published_at')->whereNull('archived_at')
            ->whereIn('material_id',$this->materials($student)->select('materials.id'))
            ->where(fn ($q)=>$q->whereNull('target_student_id')->orWhere('target_student_id',$student->id))
            ->where(fn ($q)=>$q->whereNull('classroom_id')->orWhere('classroom_id',$student->classroom_id))->get();
        $objectives = \App\Models\LearningObjective::whereIn('material_id',$this->materials($student)->select('id'))
            ->where('active',true)->get();
        return [
            'learning_objectives'=>$objectives,
            'objective_indicators'=>\App\Models\ObjectiveIndicator::whereIn('objective_id',$objectives->modelKeys())->where('active',true)->get(),
            'objective_completions'=>\App\Models\ObjectiveCompletion::where('student_id',$student->id)->get(),
            'curriculum_assessments'=>$assessments,
            'assessment_attempts'=>$attempts,
            'noncognitive_profiles'=>\App\Models\NoncognitiveProfile::where('student_id',$student->id)->latest()->get(),
            'learning_journal'=>\App\Models\JournalEntry::where('student_id',$student->id)->latest()->get(),
        ];
    }
}

