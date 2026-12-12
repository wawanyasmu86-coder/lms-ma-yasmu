<?php

namespace App\Services;

use App\Models\{Material, Media};
use Illuminate\Support\Str;

final class SchoolMedia
{
    /** Ekstensi dokumen yang diterima beserta tipe MIME bakunya. */
    public const DOCUMENTS = [
        'doc'=>'application/msword','docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'ppt'=>'application/vnd.ms-powerpoint','pptx'=>'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'xls'=>'application/vnd.ms-excel','xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'odt'=>'application/vnd.oasis.opendocument.text','odp'=>'application/vnd.oasis.opendocument.presentation',
        'ods'=>'application/vnd.oasis.opendocument.spreadsheet',
    ];

    public function add(Material $material, string $source, string $name, string $mime): Media
    {
        $kind = match ($mime) {
            'image/png','image/jpeg','image/webp'=>'image',
            'application/pdf'=>'pdf',
            'video/mp4'=>'video',
            'application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-powerpoint','application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/vnd.ms-excel','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.oasis.opendocument.text','application/vnd.oasis.opendocument.presentation',
            'application/vnd.oasis.opendocument.spreadsheet'=>'document',
            default=>throw new \InvalidArgumentException('Format media tidak didukung.'),
        };
        $bytes = filesize($source);
        if ($bytes === false || $bytes < 1 || $bytes > 150 * 1024 * 1024) {
            throw new \InvalidArgumentException('Ukuran media harus antara 1 byte dan 150 MiB.');
        }
        $hash = hash_file('sha256',$source);
        $existing = Media::where('material_id',$material->id)->where('sha256',$hash)->first();
        if ($existing && is_file(storage_path('app/media/'.$existing->id))) return $existing;
        $id = $existing?->id ?? (string) Str::uuid();
        $destination = storage_path('app/media/'.$id);
        $folder = dirname($destination);
        if (!is_dir($folder) && !mkdir($folder,0750,true) && !is_dir($folder)) {
            throw new \RuntimeException('Folder media tidak tersedia.');
        }
        $temporary = $destination.'.partial';
        try {
            if (!copy($source,$temporary) || hash_file('sha256',$temporary) !== $hash || !rename($temporary,$destination)) {
                throw new \RuntimeException('Media gagal disalin atau verifikasi hash gagal.');
            }
            return $existing ?? Media::create(['id'=>$id,'material_id'=>$material->id,'kind'=>$kind,
                'name'=>Str::limit($name,180,''),'mime'=>$mime,'path'=>'media/'.$id,'sha256'=>$hash,'bytes'=>$bytes]);
        } catch (\Throwable $error) {
            if (is_file($temporary)) unlink($temporary);
            if (!$existing && is_file($destination)) unlink($destination);
            throw $error;
        }
    }
}
