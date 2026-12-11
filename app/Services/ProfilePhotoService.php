<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProfilePhotoService
{
    private const MAX_DIMENSION = 512;
    private const MAX_PIXELS = 16_000_000;
    private const QUALITY = 82;

    public function store(User $user, UploadedFile $upload): void
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
            throw ValidationException::withMessages(['photo'=>'Server belum mendukung konversi foto. Silakan hubungi administrator.']);
        }

        $bytes = file_get_contents($upload->getRealPath());
        $info = $bytes === false ? false : @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? null;
        if (!$info || !in_array($mime,['image/jpeg','image/png','image/webp'],true)) {
            throw ValidationException::withMessages(['photo'=>'Gunakan foto JPG, PNG, atau WebP yang valid.']);
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            throw ValidationException::withMessages(['photo'=>'Resolusi foto terlalu besar. Pilih foto dengan maksimal 16 megapiksel.']);
        }

        $source = @imagecreatefromstring($bytes);
        if (!$source) {
            throw ValidationException::withMessages(['photo'=>'Foto tidak dapat dibaca. Coba simpan ulang lalu unggah kembali.']);
        }
        $source = $this->orientJpeg($source,$upload,$mime);
        $width = imagesx($source);
        $height = imagesy($source);
        $crop = min($width,$height);
        $size = min(self::MAX_DIMENSION,$crop);
        $left = (int) floor(($width - $crop) / 2);
        $top = (int) floor(($height - $crop) / 2);
        $thumbnail = imagecreatetruecolor($size,$size);
        imagealphablending($thumbnail,false);
        imagesavealpha($thumbnail,true);
        imagecopyresampled($thumbnail,$source,0,0,$left,$top,$size,$size,$crop,$crop);

        ob_start();
        $encoded = imagewebp($thumbnail,null,self::QUALITY);
        $optimized = ob_get_clean();
        imagedestroy($source);
        imagedestroy($thumbnail);
        if (!$encoded || !is_string($optimized) || $optimized === '') {
            throw ValidationException::withMessages(['photo'=>'Foto gagal dikonversi. Silakan pilih foto lain.']);
        }

        $relativePath = 'private/profile-photos/'.$user->id.'-'.Str::uuid().'.webp';
        $absolutePath = storage_path('app/'.$relativePath);
        File::ensureDirectoryExists(dirname($absolutePath),0750,true);
        $temporaryPath = $absolutePath.'.tmp';
        if (file_put_contents($temporaryPath,$optimized,LOCK_EX) === false || !rename($temporaryPath,$absolutePath)) {
            @unlink($temporaryPath);
            throw ValidationException::withMessages(['photo'=>'Foto tidak dapat disimpan. Coba lagi.']);
        }
        @chmod($absolutePath,0640);

        $previousPath = $user->photo_path;
        try {
            $user->photo_path = $relativePath;
            $user->save();
        } catch (\Throwable $error) {
            @unlink($absolutePath);
            throw $error;
        }
        $this->deletePath($previousPath);

        Log::info('profile.photo.updated',[
            'user_id'=>$user->id,'role'=>$user->role,'original_bytes'=>$upload->getSize(),
            'stored_bytes'=>strlen($optimized),'width'=>$size,'height'=>$size,'format'=>'webp',
        ]);
    }

    public function response(User $user)
    {
        $path = (string) $user->photo_path;
        if (!preg_match('/\Aprivate\/profile-photos\/\d+-[a-f0-9-]{36}\.webp\z/i',$path)) abort(404);
        $absolutePath = storage_path('app/'.$path);
        abort_unless(is_file($absolutePath),404);

        return response()->file($absolutePath,[
            'Content-Type'=>'image/webp','Content-Disposition'=>'inline; filename="foto-profil.webp"',
            'Cache-Control'=>'private, no-store, max-age=0','X-Content-Type-Options'=>'nosniff',
        ]);
    }

    private function orientJpeg(\GdImage $image, UploadedFile $upload, ?string $mime): \GdImage
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) return $image;
        $exif = @exif_read_data($upload->getRealPath());
        $orientation = (int) ($exif['Orientation'] ?? 1);
        if (in_array($orientation,[2,4],true)) {
            imageflip($image,$orientation === 2 ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
            return $image;
        }
        $degrees = [3=>180,6=>-90,8=>90][$orientation] ?? null;
        if ($degrees === null) return $image;
        $rotated = imagerotate($image,$degrees,0);
        if ($rotated === false) return $image;
        imagedestroy($image);
        return $rotated;
    }

    private function deletePath(?string $path): void
    {
        if (!$path || !preg_match('/\Aprivate\/profile-photos\/\d+-[a-f0-9-]{36}\.webp\z/i',$path)) return;
        $absolutePath = storage_path('app/'.$path);
        if (is_file($absolutePath)) File::delete($absolutePath);
    }
}
