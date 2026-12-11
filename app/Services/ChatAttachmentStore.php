<?php

namespace App\Services;

use App\Models\{MessageAttachment, TeacherMessage};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

final class ChatAttachmentStore
{
    private const MAX_BYTES = 5_242_880;
    private const MAX_TOTAL_BYTES = 6_291_456;

    /** @param array<int, UploadedFile> $files */
    public function store(TeacherMessage $message, array $files): void
    {
        $directory = storage_path('app/chat');
        if (!is_dir($directory) && !mkdir($directory,0750,true) && !is_dir($directory)) {
            throw new \RuntimeException('Penyimpanan lampiran chat tidak tersedia.');
        }
        if (array_sum(array_map(fn (UploadedFile $file)=>(int) $file->getSize(),$files)) > self::MAX_TOTAL_BYTES) {
            throw new \InvalidArgumentException('Jumlah ukuran lampiran dalam satu pesan maksimum 6 MiB setelah kompresi gambar.');
        }
        $storedPaths = [];
        try {
            foreach ($files as $file) {
                if (!$file->isValid() || $file->getSize() < 1 || $file->getSize() > self::MAX_BYTES) {
                    throw new \InvalidArgumentException('Ukuran lampiran maksimum 5 MiB per file.');
                }
                $mime = $file->getMimeType() ?: 'application/octet-stream';
                if (!in_array($mime,['image/jpeg','image/png','image/webp','application/pdf',
                    'application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document'],true)) {
                    throw new \InvalidArgumentException('Lampiran hanya boleh berupa JPG, PNG, WebP, PDF, DOC, atau DOCX.');
                }
                $id = (string) Str::uuid();
                $path = $directory.DIRECTORY_SEPARATOR.$id;
                $name = basename(str_replace(["\0",'\\'],'/',$file->getClientOriginalName()));
                $name = Str::limit(preg_replace('/[\x00-\x1F\x7F]/u','',$name) ?: 'lampiran',180,'');
                $bytes = (int) $file->getSize();
                $hash = hash_file('sha256',$file->getPathname());
                $file->move($directory,$id);
                $storedPaths[] = $path;
                MessageAttachment::create(['id'=>$id,'message_id'=>$message->id,'name'=>$name,
                    'path'=>'chat/'.$id,'mime'=>$mime,'bytes'=>$bytes,'sha256'=>$hash]);
            }
        } catch (\Throwable $error) {
            foreach ($storedPaths as $path) if (is_file($path)) unlink($path);
            throw $error;
        }
    }
}
