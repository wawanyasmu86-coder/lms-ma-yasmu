<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ProfilePhotoService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

final class TeacherAuth
{
    public function screen()
    {
        return response()->view('guru')->header('Cache-Control','private, no-store');
    }

    public function loginContext()
    {
        return response()->json(['csrf'=>csrf_token(),'setup'=>!User::where('role','admin')->exists()])
            ->header('Cache-Control','private, no-store');
    }

    public function register(Request $request)
    {
        abort_if(config('school.hosted_web'),403,'Pendaftaran dikelola oleh admin.');
        $data = $request->validate([
            'name'=>'required|string|max:180',
            'username'=>'required|string|min:3|max:100|alpha_dash:ascii|unique:users,username',
            'password'=>'required|string|min:12|max:72|confirmed',
            'setup'=>'required|boolean',
        ]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password'=>'Kata sandi maksimal 72 byte.']);
        }

        try {
            return Cache::lock('school-registration',10)->block(3,function () use ($data) {
                $setup = !User::where('role','admin')->exists();
                abort_unless($setup === (bool) $data['setup'],409,
                    'Status pendaftaran berubah. Buka kembali formulir pendaftaran.');
                User::create([
                    'name'=>$data['name'],'username'=>$data['username'],'password'=>$data['password'],
                    'role'=>$setup ? 'admin' : 'teacher','active'=>$setup,
                ]);
                return response()->json(['message'=>$setup
                    ? 'Akun admin pertama dibuat. Silakan masuk.'
                    : 'Pendaftaran guru diterima. Minta admin mengaktifkan akun melalui menu Guru.'],201);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username'=>'Nama pengguna sudah dipakai.']);
        }
    }

    public function login(Request $request)
    {
        $values = $request->validate(['username'=>'required|string|max:100','password'=>'required|string|max:255']);
        if (!Auth::attempt($values + ['active'=>true, fn ($query) => $query->whereIn('role',['admin','teacher'])])) {
            throw ValidationException::withMessages(['username'=>'Nama pengguna atau kata sandi salah.']);
        }
        $request->session()->regenerate();
        return response()->json(['user'=>$request->user()->only(['id','name','role']), 'csrf'=>csrf_token()]);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->json(['csrf'=>csrf_token()]);
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password'=>'required|current_password:web',
            'password'=>'required|string|min:12|max:72|confirmed|different:current_password',
        ],[
            'current_password.current_password'=>'Kata sandi saat ini tidak sesuai.',
            'password.confirmed'=>'Konfirmasi kata sandi baru tidak sama.',
            'password.different'=>'Kata sandi baru harus berbeda dari kata sandi saat ini.',
        ]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password'=>'Kata sandi baru maksimal 72 byte.']);
        }

        $user = $request->user();
        $user->password = $data['password'];
        $user->save();
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();

        return response()->json(['message'=>'Kata sandi berhasil diperbarui.','csrf'=>csrf_token()]);
    }

    public function uploadPhoto(Request $request, ProfilePhotoService $photos)
    {
        $data = $request->validate(['photo'=>'required|image|mimes:jpg,jpeg,png,webp|max:2048'],[
            'photo.required'=>'Pilih foto terlebih dahulu.','photo.image'=>'Berkas harus berupa foto.','photo.mimes'=>'Gunakan foto JPG, PNG, atau WebP.',
            'photo.max'=>'Ukuran foto maksimal 2 MB.',
        ]);
        $photos->store($request->user(),$data['photo']);
        return response()->json(['message'=>'Foto profil berhasil diperbarui.']);
    }

    public function photo(Request $request, ProfilePhotoService $photos)
    {
        return $photos->response($request->user());
    }
}
