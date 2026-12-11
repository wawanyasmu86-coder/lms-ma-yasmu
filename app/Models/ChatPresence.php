<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ChatPresence extends Model
{
    protected $table = 'chat_presence';
    protected $primaryKey = 'user_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['seen_at'=>'datetime','typing_until'=>'datetime'];
}
