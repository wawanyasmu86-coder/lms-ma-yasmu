<?php

use App\Services\ModulAjarDrafts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Modul Ajar per bab (material_id) + draf otomatis untuk semua materi dari analisis, TP, IKTP, dan KKTP. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('modul_ajar')) return;
        if (!Schema::hasColumn('modul_ajar', 'material_id')) {
            Schema::table('modul_ajar', function (Blueprint $table) {
                $table->foreignUuid('material_id')->nullable()->after('legacy_module_id')
                    ->constrained('materials')->nullOnDelete();
                $table->index(['material_id', 'teacher_id']);
            });
        }
        app(ModulAjarDrafts::class)->generateAll();
    }

    public function down(): void
    {
        if (!Schema::hasColumn('modul_ajar', 'material_id')) return;
        Schema::table('modul_ajar', function (Blueprint $table) {
            $table->dropIndex(['material_id', 'teacher_id']);
            $table->dropConstrainedForeignId('material_id');
        });
    }
};
