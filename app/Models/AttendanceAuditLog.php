<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class AttendanceAuditLog extends Model
{
    public $timestamps = false;
    protected $table = 'attendance_audit_logs';
    protected $guarded = [];
    protected $casts = ['metadata'=>'array','created_at'=>'datetime'];
}
