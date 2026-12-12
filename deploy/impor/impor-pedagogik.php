<?php
/*
 * Impor RPS Pedagogik (PED-201) sebagai mapel baru. Aman dijalankan ulang (tidak menggandakan data).
 * Pemakaian (dari folder app Laravel):  php /path/impor-pedagogik.php <username_guru> [/path/pedagogik.json]
 */
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\{Classroom, Course, SchoolYear, Subject, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$username = $argv[1] ?? null;
$json = $argv[2] ?? __DIR__.'/pedagogik.json';
$teacher = $username ? User::where('username', $username)->whereIn('role', ['teacher', 'admin'])->first() : null;
if (!$teacher) { fwrite(STDERR, "Guru dengan username '$username' tidak ditemukan.\n"); exit(1); }
$data = json_decode(file_get_contents($json), true, 512, JSON_THROW_ON_ERROR);
$year = SchoolYear::where('active', true)->firstOrFail();
const GRADE = 13; // kategori "Kelas khusus" (di luar kelas 10-12)

DB::transaction(function () use ($data, $teacher, $year) {
    $subject = Subject::firstOrCreate(['code' => 'PED'], ['name' => 'Pedagogik', 'group_name' => 'Mata Kuliah Kependidikan', 'active' => true, 'sort_order' => 20]);
    $classroom = Classroom::firstOrCreate(['school_year_id' => $year->id, 'name' => 'PED-201 Mahasiswa'], ['grade' => GRADE, 'teacher_id' => $teacher->id]);
    // Kelas mahasiswa tidak memakai mapel Akidah Akhlak.
    Course::where('classroom_id', $classroom->id)->where('subject_id', '!=', $subject->id)->update(['active' => false]);
    Course::updateOrCreate(['subject_id' => $subject->id, 'classroom_id' => $classroom->id], ['teacher_id' => $teacher->id, 'active' => true]);

    $moduleId = DB::table('modules')->where('subject_id', $subject->id)->where('grade', GRADE)->whereNull('deleted_at')->value('id') ?? (string) Str::uuid();
    $description = $data['description']."\n\nCapaian Pembelajaran Mata Kuliah:\n".implode("\n", $data['cpmk'])
        ."\n\nKomponen penilaian:\n".implode("\n", $data['penilaian'])."\n\nRujukan:\n".implode("\n", $data['literatur']);
    DB::table('modules')->updateOrInsert(['id' => $moduleId], ['teacher_id' => $teacher->id, 'grade' => GRADE, 'semester' => 1,
        'title' => 'Pedagogik (PED-201) · 2 SKS', 'description' => $description, 'published' => true, 'subject_id' => $subject->id,
        'deleted_at' => null, 'updated_at' => now(), 'created_at' => now()]);

    $made = 0;
    foreach ($data['weeks'] as $w) {
        $exam = isset($w['asesmen']);
        $body = "Sub-CPMK: {$w['sub_cpmk']}\n\n"
            .($w['topik'] ? "Bahan kajian:\n- ".implode("\n- ", $w['topik'])."\n\n" : '')
            .($exam ? "Bentuk asesmen: {$w['asesmen']}" :
                "Bentuk dan metode pembelajaran: {$w['metode']}\n\nPengalaman belajar: {$w['pengalaman']}\n\nIndikator dan teknik penilaian: {$w['penilaian']}");
        $materialId = DB::table('materials')->where('module_id', $moduleId)->where('chapter', $w['week'])->value('id') ?? (string) Str::uuid();
        DB::table('materials')->updateOrInsert(['id' => $materialId], ['module_id' => $moduleId, 'title' => "Pekan {$w['week']}: {$w['title']}",
            'chapter' => $w['week'], 'objective' => $w['sub_cpmk'], 'body' => $body, 'summary' => $w['sub_cpmk'],
            'reflection_prompt' => 'Apa satu gagasan dari pekan ini yang akan kamu terapkan saat mengajar?', 'published' => true,
            'deleted_at' => null, 'updated_at' => now(), 'created_at' => now()]);
        if (!$exam) {
            preg_match('/mampu\s+(\w+)/u', $w['sub_cpmk'], $m);
            DB::table('learning_objectives')->updateOrInsert(['material_id' => $materialId, 'code' => 'PED.'.$w['week']], [
                'id' => DB::table('learning_objectives')->where('material_id', $materialId)->where('code', 'PED.'.$w['week'])->value('id') ?? (string) Str::uuid(),
                'name' => Str::limit($w['sub_cpmk'], 250, ''), 'description' => $w['sub_cpmk'], 'kko' => Str::limit(ucfirst($m[1] ?? 'Memahami'), 50, ''),
                'topic' => Str::limit($w['title'], 180, ''), 'criterion' => json_encode(['mode' => 'percent', 'minimum' => 70, 'excellent' => 85]),
                'active' => true, 'updated_at' => now(), 'created_at' => now()]);
        }
        $made++;
    }
    echo "Mapel: {$subject->name} (id {$subject->id}) | Kelas: {$classroom->name} (id {$classroom->id}) | Modul: $moduleId | Pekan: $made\n";
});
echo "IMPOR-SELESAI\n";
