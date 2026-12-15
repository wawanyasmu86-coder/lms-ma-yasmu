<?php

use App\Support\AkidahAkhlakPath;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jenjang materi: elemen, pendekatan pembelajaran, dan prasyarat antarbab (termasuk lintas kelas).
 * Prasyarat hanya ditampilkan sebagai pengingat ("Ingat kembali"), tidak mengunci bab.
 * Data awal Akidah Akhlak diisi dari analisis buku teks; isian guru yang sudah ada tidak ditimpa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->string('element', 80)->nullable();
            $table->string('approach', 160)->nullable();
            $table->text('approach_activities')->nullable();
            $table->text('approach_evidence')->nullable();
        });
        Schema::create('material_prerequisites', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('material_id')->constrained('materials')->cascadeOnDelete();
            $table->foreignUuid('prerequisite_id')->constrained('materials')->cascadeOnDelete();
            $table->string('strength', 10)->default('lunak'); // wajib | lunak
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['material_id', 'prerequisite_id']);
        });

        AkidahAkhlakPath::apply();
    }

    public function down(): void
    {
        Schema::dropIfExists('material_prerequisites');
        Schema::table('materials', function (Blueprint $table) {
            $table->dropColumn(['element', 'approach', 'approach_activities', 'approach_evidence']);
        });
    }
};
