<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            // guru = materi dibuka guru (lewat tugas); mandiri = pekan berikutnya terbuka otomatis setelah pekan sebelumnya tuntas.
            $table->string('progression', 12)->default('guru');
            $table->unsignedTinyInteger('kkm')->default(75);
        });
        // Kelas khusus Pedagogik memakai alur mandiri (akselerasi) dengan KKM 70.
        $ped = DB::table('subjects')->where('code', 'PED')->value('id');
        if ($ped) DB::table('courses')->where('subject_id', $ped)->update(['progression' => 'mandiri', 'kkm' => 70]);

        // Jenis media kini juga "document" (Word, PowerPoint, Excel, dll.).
        Schema::table('media', function (Blueprint $table) {
            $table->string('kind', 20)->change();
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['progression', 'kkm']);
        });
    }
};
