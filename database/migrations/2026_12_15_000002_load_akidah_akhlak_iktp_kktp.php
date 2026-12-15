<?php

use App\Support\AkidahAkhlakPath;
use Illuminate\Database\Migrations\Migration;

/**
 * Memuat 72 TP Akidah Akhlak kelas X–XII dari buku teks, masing-masing dengan 3 IKTP bertingkat
 * (Dasar, Cakap, Mahir) dan KKTP (interval nilai + kriteria tuntas). IKTP lama dinonaktifkan, tidak dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        AkidahAkhlakPath::applyObjectives();
    }

    public function down(): void
    {
        // Data kurikulum: tidak dibatalkan otomatis agar riwayat asesmen tetap utuh.
    }
};
