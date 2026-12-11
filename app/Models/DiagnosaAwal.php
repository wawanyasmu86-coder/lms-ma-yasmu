<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class DiagnosaAwal extends Model
{
    use HasUuids;
    protected $table = 'diagnosa_awal';
    protected $guarded = [];
    protected $casts = ['choices' => 'array'];
    public function modulAjar() { return $this->belongsTo(ModulAjar::class, 'modul_ajar_id'); }
}
