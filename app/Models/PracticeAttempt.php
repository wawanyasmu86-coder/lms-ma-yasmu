<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class PracticeAttempt extends Model
{
    use HasUuids;

    protected $table = 'practice_attempts';
    protected $guarded = [];
    protected $casts = ['question_ids'=>'array','answers'=>'array','started_at'=>'datetime','finished_at'=>'datetime'];

    public function material()
    {
        return $this->belongsTo(Material::class);
    }
}
