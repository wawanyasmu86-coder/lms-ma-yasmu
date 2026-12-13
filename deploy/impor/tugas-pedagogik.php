<?php
/*
 * Buat tugas per pekan untuk kelas Pedagogik (PED-201). Aman dijalankan ulang:
 * pekan yang sudah punya tugas di kelas ini dilewati (tugas buatan guru tidak diubah).
 * Pemakaian (dari folder app Laravel):  php /path/tugas-pedagogik.php [/path/tugas-pedagogik.json]
 */
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\{Assignment, Classroom, SchoolYear, Subject};
use Illuminate\Support\Facades\DB;

$json = $argv[1] ?? __DIR__.'/tugas-pedagogik.json';
$tasks = json_decode(file_get_contents($json), true, 512, JSON_THROW_ON_ERROR);
$subject = Subject::where('code', 'PED')->first();
$year = SchoolYear::where('active', true)->first();
$classroom = $year ? Classroom::where('school_year_id', $year->id)->where('name', 'PED-201 Mahasiswa')->first() : null;
if (!$subject || !$classroom) { fwrite(STDERR, "Mapel PED atau kelas 'PED-201 Mahasiswa' belum ada. Jalankan impor-pedagogik.php dulu.\n"); exit(1); }
$moduleId = DB::table('modules')->where('subject_id', $subject->id)->where('grade', $classroom->grade)->whereNull('deleted_at')->value('id');
if (!$moduleId) { fwrite(STDERR, "Modul Pedagogik tidak ditemukan.\n"); exit(1); }

$made = 0; $skipped = [];
DB::transaction(function () use ($tasks, $classroom, $moduleId, &$made, &$skipped) {
    foreach ($tasks as $task) {
        $materialId = DB::table('materials')->where('module_id', $moduleId)->where('chapter', $task['week'])->whereNull('deleted_at')->value('id');
        if (!$materialId) { $skipped[] = $task['week'].' (materi tidak ada)'; continue; }
        if (Assignment::where('material_id', $materialId)->where('classroom_id', $classroom->id)->exists()) { $skipped[] = $task['week']; continue; }
        Assignment::create(['material_id' => $materialId, 'classroom_id' => $classroom->id, 'title' => $task['title'],
            'instructions' => $task['instructions'], 'published' => true]);
        $made++;
    }
});
echo "Tugas baru: $made".($skipped ? ' | Dilewati (sudah ada tugas): pekan '.implode(', ', $skipped) : '')."\n";
echo "TUGAS-SELESAI\n";
