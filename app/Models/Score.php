<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Score extends Model
{
    use HasUuids;
    protected $table = 'scores';
    protected $guarded = [];
}
