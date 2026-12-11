<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class AssessmentRevision extends Model
{
    use HasUuids;
    protected $table = 'assessment_revisions';
    protected $guarded = [];
    protected $casts = ['previous_result'=>'array', 'previous_marks'=>'array'];
}
