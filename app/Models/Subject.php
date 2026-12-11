<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    public const DEFAULT_CODE = 'AKA';

    protected $table = 'subjects';
    protected $guarded = [];
    protected $casts = ['active' => 'boolean'];

    public function courses() { return $this->hasMany(Course::class); }
    public function modules() { return $this->hasMany(LearningModule::class); }

    /** Struktur mapel/kursus sudah dimigrasikan. */
    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= \Illuminate\Support\Facades\Schema::hasTable('courses');
    }

    /** Mapel bawaan untuk data yang belum menyebut mapel (sementara: Akidah Akhlak). */
    public static function defaultId(): ?int
    {
        static $id = null;
        if ($id !== null) return $id;
        // Kode baru bisa terpasang sesaat sebelum migrasi dijalankan; jangan gagal pada saat itu.
        if (!static::ready()) return null;
        return $id = static::where('code', self::DEFAULT_CODE)->value('id');
    }
}
