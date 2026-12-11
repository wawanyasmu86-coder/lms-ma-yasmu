<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CurriculumRevision extends Model
{
    protected $guarded = [];
    protected $casts = ['snapshot' => 'array'];
    public function changedBy() { return $this->belongsTo(User::class, 'changed_by'); }
}
