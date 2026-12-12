<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('diagnosa_awal', 'answer_key')) {
            Schema::table('diagnosa_awal', function (Blueprint $table) {
                $table->string('answer_key', 500)->nullable()->after('choices');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('diagnosa_awal', 'answer_key')) {
            Schema::table('diagnosa_awal', fn (Blueprint $table) => $table->dropColumn('answer_key'));
        }
    }
};
