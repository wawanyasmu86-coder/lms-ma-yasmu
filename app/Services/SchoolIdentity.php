<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SchoolIdentity
{
    public static function id(): string
    {
        return self::value('instance_id');
    }

    public static function generation(): string
    {
        return self::value('generation');
    }

    private static function value(string $key): string
    {
        $id = DB::table('school_settings')->where('key',$key)->value('value');
        if ($id) return $id;
        DB::table('school_settings')->insertOrIgnore(['key'=>$key,'value'=>(string) Str::uuid()]);
        return DB::table('school_settings')->where('key',$key)->value('value');
    }
}
