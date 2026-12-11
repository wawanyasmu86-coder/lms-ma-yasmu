<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\SoftDeletes;

class LearningModule extends Model
{
    use HasUuids;
    use SoftDeletes;
    protected $table = 'modules';
    protected $guarded = [];
    public function materials() { return $this->hasMany(Material::class, "module_id"); }
    protected $casts = ['published' => 'boolean'];
    public function subject() { return $this->belongsTo(Subject::class); }

    protected static function booted(): void
    {
        static::creating(function (LearningModule $module) {
            if (!$module->subject_id && ($default = Subject::defaultId())) $module->subject_id = $default;
        });
    }
}
