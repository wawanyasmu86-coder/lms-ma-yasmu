<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Bab yang sebaiknya dikuasai sebelum bab lain (wajib atau lunak). Hanya pengingat, tidak mengunci bab. */
class MaterialPrerequisite extends Model
{
    use HasUuids;
    protected $guarded = [];
    public const STRENGTHS = ['wajib', 'lunak'];
    public function material() { return $this->belongsTo(Material::class); }
    public function prerequisite() { return $this->belongsTo(Material::class, 'prerequisite_id'); }
}
