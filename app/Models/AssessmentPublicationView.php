<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class AssessmentPublicationView extends Model
{
    protected $table = 'assessment_publication_views';
    protected $guarded = [];
    protected $casts = ['opened_at' => 'datetime'];
}
