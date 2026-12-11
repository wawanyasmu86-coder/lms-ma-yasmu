<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class ReportVerification extends Model
{
    use HasUuids;

    protected $table = 'report_verifications';
    protected $guarded = [];
    protected $casts = ['issued_at'=>'datetime'];
}
