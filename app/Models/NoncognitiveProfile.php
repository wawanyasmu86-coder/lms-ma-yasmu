<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class NoncognitiveProfile extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['id','student_id','responses'];
    protected $casts = ['responses'=>'array'];

    // Legacy v1 options are retained only so older offline clients can sync historical self-reports.
    public const OPTIONS = [
        'interest'=>['Sangat tinggi','Tinggi','Sedang','Rendah'],
        'motivation'=>['Intrinsik','Ekstrinsik','Rendah'],
        'preference'=>['Visual','Auditori','Kinestetik','Kombinasi'],
        'independence'=>['Mandiri','Cukup mandiri','Perlu pendampingan'],
        'confidence'=>['Tinggi','Sedang','Rendah'],
        'support'=>['Sangat mendukung','Mendukung','Kurang mendukung'],
    ];
}
