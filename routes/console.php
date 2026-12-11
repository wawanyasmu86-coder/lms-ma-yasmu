<?php

use App\Models\User;
use App\Services\SchoolIdentity;
use Illuminate\Support\Facades\Artisan;

Artisan::command('sekolah:admin {username=admin}', function () {
    $username = $this->argument('username');
    if (User::where('username',$username)->exists()) {
        $this->error('Nama pengguna sudah dipakai.');
        return 1;
    }
    $password = $this->secret('Kata sandi admin (minimal 12 karakter)');
    if (!is_string($password) || strlen($password) < 12) {
        $this->error('Kata sandi terlalu pendek.');
        return 1;
    }
    User::create(['name'=>'Administrator','username'=>$username,'password'=>$password,'role'=>'admin']);
    $this->info('Akun admin dibuat.');
    return 0;
});

Artisan::command('sekolah:reset-password {username}', function () {
    $user = User::whereIn('role',['admin','teacher'])->where('username',$this->argument('username'))->first();
    if (!$user) { $this->error('Akun admin atau guru tidak ditemukan.'); return 1; }
    $password = $this->secret('Kata sandi baru (minimal 12 karakter)');
    if (!is_string($password) || mb_strlen($password) < 12 || strlen($password) > 72) {
        $this->error('Kata sandi harus minimal 12 karakter dan maksimal 72 byte.');
        return 1;
    }
    if ($password !== $this->secret('Ulangi kata sandi baru')) {
        $this->error('Konfirmasi kata sandi berbeda.');
        return 1;
    }
    $user->update(['password'=>$password,'remember_token'=>null]);
    $this->info('Kata sandi diperbarui.');
    return 0;
});

Artisan::command('sekolah:discovery {--port=8001}', function () {
    $port = filter_var($this->option('port'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
    if (!$port) { $this->error('Port HTTP tidak valid.'); return 1; }
    $listener = stream_socket_server('udp://0.0.0.0:45881',$errno,$error,STREAM_SERVER_BIND);
    if (!$listener) { $this->error("UDP 45881 tidak dapat dibuka: {$error}"); return 1; }
    $id = SchoolIdentity::id();
    $this->info("Penemuan server aktif pada UDP 45881, HTTP {$port}. Ctrl+C untuk berhenti.");
    while ($listener) {
        $data = stream_socket_recvfrom($listener,128,0,$peer);
        if ($data === 'AKIDAH-DISCOVER-1' && $peer) {
            stream_socket_sendto($listener,"AKIDAH-1 {$id} {$port}",0,$peer);
        }
    }
    return 0;
});

Artisan::command('sekolah:buku {folder?}', function () {
    $folder = $this->argument('folder') ?: storage_path('app/buku');
    $success = 0;
    foreach ([10,11,12] as $grade) {
        $name = "Akidah Akhlak Kelas {$grade}.pdf";
        $source = rtrim($folder,"/\\").DIRECTORY_SEPARATOR.$name;
        if (!is_file($source) || mime_content_type($source) !== 'application/pdf') {
            $this->warn("Berkas tidak ditemukan atau bukan PDF: {$name}");
            continue;
        }
        $material = \App\Models\Material::find(sprintf('20000000-0000-4000-8000-%010d01',$grade));
        if (!$material) { $this->warn("Bab pembuka belum tersedia: {$grade}"); continue; }
        app(\App\Services\SchoolMedia::class)->add($material,$source,$name,'application/pdf');
        $this->info("Buku tersedia di Bab 1 kelas {$grade}.");
        $success++;
    }
    return $success ? 0 : 1;
});
