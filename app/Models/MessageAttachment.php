<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class MessageAttachment extends Model
{
    use HasUuids;

    protected $table = 'message_attachments';
    protected $guarded = [];

    public function message()
    {
        return $this->belongsTo(TeacherMessage::class, 'message_id');
    }
}
