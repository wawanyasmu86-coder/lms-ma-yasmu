<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

final class ModulAjar extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'modul_ajar';
    protected $guarded = [];
    protected $casts = ['learning_activities' => 'array', 'assessments' => 'array'];

    public function diagnoses() { return $this->hasMany(DiagnosaAwal::class, 'modul_ajar_id')->orderBy('sequence'); }
    public function atp() { return $this->hasMany(ModulAjarAtp::class, 'modul_ajar_id')->orderBy('sequence'); }
    public function objectives() { return $this->hasMany(ModulAjarTp::class, 'modul_ajar_id')->orderBy('sequence'); }
    public function material() { return $this->belongsTo(Material::class); }
    public function legacyModule() { return $this->belongsTo(LearningModule::class, 'legacy_module_id'); }
    public function outcome() { return $this->belongsTo(CurriculumOutcome::class, 'curriculum_outcome_id'); }
}
