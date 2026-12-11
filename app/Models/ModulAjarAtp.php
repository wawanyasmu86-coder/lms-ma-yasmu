<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class ModulAjarAtp extends Model
{
    use HasUuids;
    protected $table = 'modul_atp';
    protected $guarded = [];
    public function modulAjar() { return $this->belongsTo(ModulAjar::class, 'modul_ajar_id'); }
    public function curriculumUnit() { return $this->belongsTo(CurriculumUnit::class); }
}
