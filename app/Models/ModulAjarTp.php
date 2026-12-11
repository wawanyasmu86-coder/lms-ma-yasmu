<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class ModulAjarTp extends Model
{
    use HasUuids;
    protected $table = 'modul_tp';
    protected $guarded = [];
    protected $casts = ['criterion_snapshot' => 'array'];
    public function modulAjar() { return $this->belongsTo(ModulAjar::class, 'modul_ajar_id'); }
    public function learningObjective() { return $this->belongsTo(LearningObjective::class); }
    public function curriculumObjective() { return $this->belongsTo(CurriculumObjective::class); }
    public function criteria() { return $this->hasMany(ModulAjarKktp::class, 'modul_tp_id')->orderBy('sequence'); }
}
