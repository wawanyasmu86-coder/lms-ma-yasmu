<?php

namespace App\Services;

use App\Models\{Classroom, LearningModule, Material, Student, User};

final class CurriculumAccess
{
    public function classes(User $user)
    {
        return Classroom::query()->when($user->role !== 'admin',fn ($q)=>$q->where('teacher_id',$user->id));
    }

    public function students(User $user)
    {
        return Student::with(['user','classroom.schoolYear'])->whereIn('classroom_id',$this->classes($user)->select('id'));
    }

    public function modules(User $user)
    {
        return LearningModule::query()->when($user->role !== 'admin',fn ($q)=>$q->where(fn ($q)=>$q
            ->where('teacher_id',$user->id)
            ->orWhere(fn ($q)=>$q->whereNull('teacher_id')->whereIn('grade',$this->classes($user)->select('grade')))));
    }

    public function materials(User $user)
    {
        return Material::with('module')->whereIn('module_id',$this->modules($user)->select('id'));
    }

    public function assessments(User $user)
    {
        return \App\Models\CurriculumAssessment::query()->when($user->role !== 'admin',fn ($q)=>
            $q->where(fn ($q)=>$q->where('author_id',$user->id)
                ->orWhereIn('classroom_id',$this->classes($user)->select('id'))));
    }

    public function importableAssessments(User $user)
    {
        if ($user->role === 'admin') return $this->assessments($user);
        $grades = $this->classes($user)->select('grade');
        $materialIds = Material::withTrashed()->whereIn('module_id',LearningModule::withTrashed()
            ->whereIn('grade',$grades)->select('id'))->select('id');
        return \App\Models\CurriculumAssessment::where(fn ($q)=>$q
            ->whereIn('id',$this->assessments($user)->select('id'))
            ->orWhere(fn ($q)=>$q->whereNull('classroom_id')->whereIn('material_id',$materialIds)));
    }
}
