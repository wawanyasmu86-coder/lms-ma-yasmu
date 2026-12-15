<?php

namespace Database\Seeders;

use App\Models\LearningModule;
use App\Models\Material;
use App\Models\Question;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $rows = json_decode(file_get_contents(database_path('data/materi.json')), true, 512, JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                $module = LearningModule::withTrashed()->firstOrCreate(
                    ['id'=>sprintf('10000000-0000-4000-8000-%010d%02d',$row['kelas'],$row['semester'])],
                    ['grade'=>$row['kelas'],'semester'=>$row['semester'],'published'=>true,
                        'title'=>"Kelas {$row['kelas']} · Semester {$row['semester']}"]);
                $material = Material::withTrashed()->firstOrCreate(
                    ['id'=>sprintf('20000000-0000-4000-8000-%010d%02d',$row['kelas'],$row['bab'])],
                    ['module_id'=>$module->id,'title'=>$row['judul'],'chapter'=>$row['bab'],'objective'=>$row['tujuan'],
                        'body'=>$row['ringkasan'],'summary'=>$row['ringkasan'],'reflection_prompt'=>$row['refleksi'],
                        'source_page'=>$row['halaman'],'published'=>true]);
                $verb = match (true) {
                    preg_match('/^(Bedakan|Bandingkan)/u',$row['tujuan']) === 1 => 'Membandingkan',
                    preg_match('/^(Analisis|Hubungkan)/u',$row['tujuan']) === 1 => 'Menganalisis',
                    preg_match('/^(Terapkan|Gunakan)/u',$row['tujuan']) === 1 => 'Menerapkan',
                    default => 'Menjelaskan',
                };
                $tp = \App\Models\LearningObjective::firstOrCreate(
                    ['material_id'=>$material->id,'code'=>sprintf('%d.%d.1',$row['kelas'],$row['bab'])],
                    ['name'=>$row['tujuan'],'description'=>$row['tujuan'],'kko'=>$verb,'topic'=>$row['judul'],
                        'criterion'=>['mode'=>'percent','minimum'=>75,'excellent'=>90]]);
                if ($tp->wasRecentlyCreated) foreach (\App\Services\CurriculumBank::indicators($verb,$tp->topic) as $text) {
                    \App\Models\ObjectiveIndicator::create(['objective_id'=>$tp->id,'description'=>$text]);
                }
                Question::withTrashed()->firstOrCreate(
                    ['id'=>sprintf('30000000-0000-4000-8000-%010d%02d',$row['kelas'],$row['bab'])],
                    ['material_id'=>$material->id,'prompt'=>$row['soal']['pertanyaan'],'choices'=>$row['soal']['pilihan'],
                        'correct_index'=>$row['soal']['kunci'],'explanation'=>$row['soal']['bahas']]);
            }
        });
        \App\Support\AkidahAkhlakPath::apply();
        \App\Support\AkidahAkhlakPath::applyObjectives();
        app(\App\Services\ModulAjarDrafts::class)->generateAll();
    }
}
