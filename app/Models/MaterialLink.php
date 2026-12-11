<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

final class MaterialLink extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'material_links';
    protected $guarded = [];

    public function material()
    {
        return $this->belongsTo(Material::class);
    }
}
