<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class ModulAjarKktp extends Model
{
    use HasUuids;
    protected $table = 'modul_kktp';
    protected $guarded = [];
    public function objective() { return $this->belongsTo(ModulAjarTp::class, 'modul_tp_id'); }
    public function indicator() { return $this->belongsTo(ObjectiveIndicator::class, 'objective_indicator_id'); }
}
