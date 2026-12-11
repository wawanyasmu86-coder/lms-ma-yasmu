<?php

namespace Database\Seeders;

use App\Services\CurriculumImportService;
use Illuminate\Database\Seeder;

/**
 * Explicitly imports the source curriculum into a development/test database.
 * This seeder is intentionally not called by DatabaseSeeder and must not be
 * run against an operational database without the school's release approval.
 */
class CurriculumPilotSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(file_get_contents(database_path('data/curriculum-pilot.json')),
            true, 512, JSON_THROW_ON_ERROR);
        app(CurriculumImportService::class)->importRows(CurriculumImportService::flatten($data), null);
    }
}
