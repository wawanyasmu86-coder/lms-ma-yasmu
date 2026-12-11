<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class JournalEntry extends Model
{
    use HasUuids;
    protected $table = 'learning_journal';
    protected $guarded = [];
    protected $casts = [];
    public function teacher() { return $this->belongsTo(User::class,'teacher_id'); }
}
