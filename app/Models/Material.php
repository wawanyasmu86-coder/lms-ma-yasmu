<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\SoftDeletes;

class Material extends Model
{
    use HasUuids;
    use SoftDeletes;
    protected $table = 'materials';
    protected $guarded = [];
    public function module() { return $this->belongsTo(LearningModule::class); }
    public function media() { return $this->hasMany(Media::class); }
    protected $casts = ['published' => 'boolean'];
}
