<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class MessageRead extends Model
{
    protected $table = 'message_reads';
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['read_at'=>'datetime'];
}
