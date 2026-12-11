<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\SoftDeletes;

class Assignment extends Model
{
    use HasUuids;
    use SoftDeletes;
    protected $table = 'assignments';
    protected $guarded = [];
    public function material() { return $this->belongsTo(Material::class); }
    protected $casts = ['published' => 'boolean'];
}
