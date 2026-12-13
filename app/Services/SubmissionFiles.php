<?php

namespace App\Services;

use App\Models\Submission;
use Illuminate\Support\Facades\Storage;

/** Berkas PDF jawaban tugas siswa (privat, di storage/app/submissions). */
final class SubmissionFiles
{
    public static function path(Submission $submission): string
    {
        return 'submissions/'.$submission->id.'.pdf';
    }

    public static function response(Submission $submission)
    {
        $disk = Storage::disk('local');
        abort_unless($submission->file_name && $disk->exists(self::path($submission)), 404, 'Berkas tugas tidak tersedia.');
        $name = preg_replace('/[^\pL\pN ._-]+/u', '_', pathinfo($submission->file_name, PATHINFO_FILENAME)) ?: 'tugas';
        return response()->file($disk->path(self::path($submission)), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
