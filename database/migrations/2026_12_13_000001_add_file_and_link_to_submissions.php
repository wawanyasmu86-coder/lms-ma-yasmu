<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            if (!Schema::hasColumn('submissions', 'file_name')) $table->string('file_name', 255)->nullable();
            if (!Schema::hasColumn('submissions', 'file_size')) $table->unsignedInteger('file_size')->nullable();
            if (!Schema::hasColumn('submissions', 'link_url')) $table->string('link_url', 1000)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            foreach (['file_name', 'file_size', 'link_url'] as $column)
                if (Schema::hasColumn('submissions', $column)) $table->dropColumn($column);
        });
    }
};
