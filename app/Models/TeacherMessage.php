<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class TeacherMessage extends Model
{
    use HasUuids;
    protected $table = 'messages';
    protected $guarded = [];

    public function attachments()
    {
        return $this->hasMany(MessageAttachment::class, 'message_id');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function reply()
    {
        return $this->belongsTo(self::class, 'reply_to');
    }
}
