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
}
