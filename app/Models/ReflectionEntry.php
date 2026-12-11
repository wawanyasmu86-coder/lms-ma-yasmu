<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class ReflectionEntry extends Model
{
    use HasUuids;

    protected $table = 'reflection_entries';
    protected $guarded = [];
    protected $casts = ['responses'=>'array','replied_at'=>'datetime'];

    public function material()
    {
        return $this->belongsTo(Material::class);
    }
}
