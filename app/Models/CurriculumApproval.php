<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CurriculumApproval extends Model
{
    protected $guarded = [];
    protected $casts = ['decided_at' => 'datetime'];
    public function curriculum() { return $this->belongsTo(Curriculum::class); }
    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewer_id'); }
}
