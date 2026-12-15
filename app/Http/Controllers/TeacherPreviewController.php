<?php

namespace App\Http\Controllers;

use App\Models\{MaterialLink, Media};
use App\Services\CurriculumAccess;
use Illuminate\Http\Request;

/** Guru melihat halaman materi persis seperti tampilan siswa (pratinjau, hanya baca). */
final class TeacherPreviewController
{
    public function __construct(private readonly CurriculumAccess $access) {}

    public function material(Request $request, string $id)
    {
        $material = $this->access->materials($request->user())->findOrFail($id);
        return response()->view('student', [
            'screen' => 'material', 'preview' => true, 'material' => $material,
            'media' => Media::where('material_id', $material->id)->orderBy('created_at')->get(),
            'links' => MaterialLink::where('material_id', $material->id)->orderBy('created_at')->get(),
            'prerequisites' => \App\Services\LearningPath::forStudent($material, null),
            'mediaUrl' => fn ($file) => url('/guru/pratinjau/materi/'.$material->id.'/berkas/'.$file->id),
            'unreadCount' => 0, 'unreadSignature' => '', 'unreadChatCount' => 0,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function media(Request $request, string $id, string $mediaId)
    {
        $material = $this->access->materials($request->user())->findOrFail($id);
        $media = Media::where('material_id', $material->id)->findOrFail($mediaId);
        return StudentWeb::mediaResponse($media);
    }
}
