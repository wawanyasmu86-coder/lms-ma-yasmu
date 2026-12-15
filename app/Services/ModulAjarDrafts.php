<?php

namespace App\Services;

use App\Models\{Course, Material, ModulAjar, User};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Draf Modul Ajar otomatis: satu draf per bab (materi) per guru pengampu.
 * Isi disusun dari analisis jenjang (elemen, pendekatan, prasyarat) serta TP, IKTP bertingkat,
 * dan KKTP yang sudah dimuat. Draf yang sudah ada (termasuk yang diubah/dihapus guru) tidak disentuh.
 */
final class ModulAjarDrafts
{
    public const PREDICATES = [
        'dasar' => ['Dasar / Paham Sebagian', '61–74'],
        'cakap' => ['Cakap / Tuntas', '75–89'],
        'mahir' => ['Mahir / Pengayaan', '90–100'],
    ];

    public function __construct(private readonly CurriculumAccess $access) {}

    public static function ready(): bool
    {
        return Schema::hasTable('modul_ajar') && Schema::hasColumn('modul_ajar', 'material_id');
    }

    /** Buat draf untuk semua guru aktif; bab tanpa guru pengampu dibuatkan draf tanpa pemilik (terlihat admin). */
    public function generateAll(): int
    {
        if (!self::ready()) return 0;
        $created = 0;
        $covered = [];
        User::where('role', 'teacher')->where('active', true)->orderBy('id')->each(function (User $teacher) use (&$created, &$covered) {
            foreach ($this->access->materials($teacher)->pluck('materials.id') as $id) $covered[$id] = true;
            $created += $this->generateFor($teacher, includeTrashed: true);
        });
        $orphans = Material::with('module')->whereHas('module')->whereNotIn('id', array_keys($covered))->get();
        foreach ($orphans as $material) $created += (int) $this->createDraft($material, null, true);
        return $created;
    }

    /** Buat draf untuk bab yang bisa diakses guru dan belum punya Modul Ajar miliknya. */
    public function generateFor(User $teacher, bool $includeTrashed = false): int
    {
        if (!self::ready()) return 0;
        $created = 0;
        $materials = $this->access->materials($teacher)->whereHas('module')->get();
        foreach ($materials as $material) $created += (int) $this->createDraft($material, $teacher, $includeTrashed);
        return $created;
    }

    private function createDraft(Material $material, ?User $teacher, bool $includeTrashed): bool
    {
        $exists = ModulAjar::query()->when($includeTrashed, fn ($q) => $q->withTrashed())
            ->where('material_id', $material->id)->where('teacher_id', $teacher?->id)->exists();
        if ($exists) return false;

        $draft = $this->build($material, $teacher);
        DB::transaction(function () use ($draft) {
            $document = ModulAjar::create($draft['document']);
            foreach ($draft['diagnoses'] as $i => $row) $document->diagnoses()->create($row + ['choices' => [], 'sequence' => $i + 1]);
            foreach ($draft['atp'] as $i => $row) $document->atp()->create($row + ['sequence' => $i + 1]);
            foreach ($draft['objectives'] as $i => $row) {
                $criteria = $row['criteria'];
                unset($row['criteria']);
                $tp = $document->objectives()->create($row + ['sequence' => $i + 1]);
                foreach ($criteria as $j => $criterion) $tp->criteria()->create($criterion + ['sequence' => $j + 1]);
            }
        });
        return true;
    }

    /** Menyusun isi draf (tanpa menyimpan). */
    public function build(Material $material, ?User $teacher): array
    {
        $module = $material->module;
        $grade = (int) $module->grade;
        $subject = $module->subject_id ? DB::table('subjects')->where('id', $module->subject_id)->value('name') : null;
        $objectives = DB::table('learning_objectives')->where('material_id', $material->id)->where('active', true)
            ->orderByRaw('length(code), code')->get();
        $indicators = DB::table('objective_indicators')->whereIn('objective_id', $objectives->pluck('id'))
            ->where('active', true)->orderBy('created_at')->orderBy('description')->get()->groupBy('objective_id');
        $prerequisites = LearningPath::forMaterials([$material->id])->get($material->id, collect());
        $units = DB::table('curriculum_unit_materials as map')
            ->join('curriculum_units as unit', 'unit.id', '=', 'map.curriculum_unit_id')
            ->where('map.material_id', $material->id)
            ->select('unit.id', 'unit.title', 'unit.sequence', 'unit.outcome_id', 'unit.allocation_minutes')->orderBy('unit.sequence')->get();
        $outcome = $units->first()?->outcome_id ? DB::table('curriculum_outcomes as outcome')
            ->leftJoin('curriculum_elements as element', 'element.id', '=', 'outcome.element_id')
            ->where('outcome.id', $units->first()->outcome_id)->first(['outcome.id', 'outcome.statement', 'element.name as element']) : null;
        $classes = $teacher ? Course::with('classroom.schoolYear')->where('teacher_id', $teacher->id)->where('active', true)
            ->when($module->subject_id, fn ($q) => $q->where('subject_id', $module->subject_id))
            ->whereHas('classroom', fn ($q) => $q->where('grade', $grade))->get()->pluck('classroom')->filter() : collect();

        $tpRows = $objectives->values()->map(function ($objective) use ($indicators) {
            $criterion = json_decode($objective->criterion ?: 'null', true) ?: [];
            $rows = $indicators->get($objective->id, collect())->map(fn ($row) => [
                'id' => $row->id, 'text' => $row->description, 'level' => $this->level($row->description),
            ])->sortBy(fn ($row) => ['dasar' => 0, 'cakap' => 1, 'mahir' => 2][$row['level']] ?? 3)->values();
            return ['objective' => $objective, 'criterion' => $criterion, 'indicators' => $rows];
        });

        $meetings = max(1, $tpRows->count());
        $approachActivities = trim((string) ($material->approach_activities ?? ''));

        return [
            'document' => [
                'material_id' => $material->id,
                'teacher_id' => $teacher?->id,
                'curriculum_outcome_id' => $outcome?->id,
                'title' => 'Modul Ajar · Bab '.$material->chapter.' '.$material->title,
                'subject_name' => $subject,
                'phase' => $grade === 10 ? 'E' : ($grade >= 11 && $grade <= 12 ? 'F' : null),
                'class_name' => $classes->pluck('name')->unique()->sort()->implode(', ') ?: ($grade <= 12 ? 'Kelas '.$grade : null),
                'grade' => $grade,
                'semester' => $module->semester,
                'school_year' => $classes->first()?->schoolYear?->name,
                'element_name' => $material->element ?: $outcome?->element,
                'learning_outcome' => $outcome?->statement,
                'author_name' => $teacher?->name,
                'allocation_minutes' => $units->sum('allocation_minutes') ?: $meetings * 90,
                'initial_competencies' => $this->initialCompetencies($prerequisites),
                'learning_activities' => $this->activities($material, $tpRows, $prerequisites, $approachActivities),
                'assessments' => $this->assessments($material, $tpRows, $prerequisites),
                'enrichment' => $this->enrichment($tpRows),
                'remedial' => $this->remedial($tpRows),
                'teacher_reflection' => "1. Apakah seluruh TP bab ini tercapai oleh sebagian besar peserta didik (≥ 75)?\n2. Bagian kegiatan mana yang paling efektif dan mana yang perlu diubah?\n3. Siapa saja yang masih di bawah KKTP dan bantuan apa yang mereka butuhkan?",
                'student_reflection' => trim(($material->reflection_prompt ? $material->reflection_prompt."\n" : '')
                    ."1. Apa hal terpenting yang saya pelajari pada bab ini?\n2. Sikap apa yang akan saya biasakan mulai hari ini?\n3. Bagian mana yang masih sulit dan ingin saya tanyakan?"),
                'status' => 'draft',
            ],
            'diagnoses' => $this->diagnoses($prerequisites, $tpRows),
            'atp' => $units->isNotEmpty()
                ? $units->map(fn ($unit) => ['curriculum_unit_id' => $unit->id, 'description' => $unit->title])->all()
                : $tpRows->map(fn ($tp) => ['curriculum_unit_id' => null,
                    'description' => trim(($tp['objective']->code ? $tp['objective']->code.' ' : '').$tp['objective']->name)])->all(),
            'objectives' => $tpRows->map(fn ($tp) => [
                'learning_objective_id' => $tp['objective']->id,
                'curriculum_objective_id' => $tp['objective']->curriculum_objective_id ?? null,
                'code' => $tp['objective']->code,
                'objective' => $tp['objective']->name,
                'criterion_snapshot' => $tp['criterion'] ?: null,
                'criteria' => $this->criteria($tp),
            ])->all(),
        ];
    }

    private function level(string $text): ?string
    {
        return preg_match('/^\s*(Dasar|Cakap|Mahir)\s*:/iu', $text, $m) ? strtolower($m[1]) : null;
    }

    private function strip(string $text): string
    {
        return rtrim(trim(preg_replace('/^\s*(Dasar|Cakap|Mahir)\s*:\s*/iu', '', $text)), '.');
    }

    /** KKTP per IKTP: indikator, predikat, rentang nilai, dan bentuk asesmennya. */
    private function criteria(array $tp): array
    {
        $assessment = $tp['criterion']['assessment'] ?? null;
        $mastery = $tp['criterion']['mastery'] ?? null;
        return $tp['indicators']->map(function ($row) use ($assessment, $mastery) {
            [$predicate, $range] = self::PREDICATES[$row['level']] ?? ['Cakap / Tuntas', '75–100'];
            $criterion = match ($row['level']) {
                'dasar' => 'Asesmen formatif: kuis singkat/tanya jawab lisan (3–5 butir) saat Memahami. Tercapai bila ≥ 61% benar.',
                'mahir' => 'Asesmen pengayaan: tugas produk/argumen mandiri dengan rubrik 4 tingkat. Tercapai bila skor rubrik 4 (≥ 90).',
                default => 'Asesmen: '.rtrim($assessment ?: 'tes tertulis/penugasan', '.').'. Kriteria tuntas: '.rtrim($mastery ?: 'nilai ≥ 75', '.').' (nilai 75–89).',
            };
            return ['objective_indicator_id' => $row['id'], 'curriculum_indicator_id' => null,
                'indicator' => $row['text'], 'criterion' => $criterion, 'predicate' => $predicate, 'score_range' => $range];
        })->all();
    }

    private function initialCompetencies(Collection $prerequisites): string
    {
        if ($prerequisites->isEmpty()) return 'Tidak ada bab prasyarat khusus. Peserta didik cukup membawa pengalaman sehari-hari terkait topik bab ini.';
        return "Peserta didik diharapkan sudah menguasai:\n".$prerequisites->map(fn ($p) =>
            '• Kelas '.$p['grade'].' Bab '.$p['chapter'].' – '.$p['title'].' ('.($p['strength'] === 'wajib' ? 'prasyarat wajib' : 'pendukung').')'
            .($p['reason'] ? ': '.$p['reason'] : ''))->implode("\n");
    }

    private function activities(Material $material, Collection $tpRows, Collection $prerequisites, string $approach): array
    {
        $recall = $prerequisites->isNotEmpty()
            ? 'Apersepsi "Ingat kembali": ulas singkat '.$prerequisites->map(fn ($p) => 'Kelas '.$p['grade'].' Bab '.$p['chapter'].' ('.$p['title'].')')->implode(', ').'.'
            : 'Apersepsi: kaitkan topik dengan pengalaman sehari-hari peserta didik.';
        $pendahuluan = implode("\n", [
            '1. Salam, doa pembuka, dan presensi.',
            '2. '.$recall,
            '3. Asesmen awal (diagnostik) bab ini; kelompokkan peserta didik sesuai hasilnya.',
            '4. Sampaikan tujuan pembelajaran'.($tpRows->isNotEmpty() ? ' ('.$tpRows->pluck('objective.code')->filter()->implode(', ').')' : '').' dan kriteria ketuntasan (KKTP ≥ 75).',
            ($material->approach ? '5. Pendekatan: '.$material->approach.'.' : '5. Motivasi: tunjukkan manfaat materi dalam kehidupan.'),
        ]);

        $inti = $tpRows->isEmpty()
            ? "1. Peserta didik mempelajari materi ".$material->title." melalui bacaan/media di LMS.\n2. Diskusi kelompok dan presentasi.\n3. Penguatan dan klarifikasi oleh guru."
              .($approach ? "\n4. Kegiatan khas pendekatan: ".$approach : '')
            : $tpRows->values()->map(function ($tp, $i) use ($approach) {
                $byLevel = $tp['indicators']->keyBy('level');
                $lines = ['Pertemuan '.($i + 1).' – TP '.($tp['objective']->code ?: $i + 1).': '.$tp['objective']->name];
                $lines[] = 'a. Memahami: peserta didik membaca materi di LMS lalu menjawab pertanyaan pemantik'
                    .(isset($byLevel['dasar']) ? ' (IKTP Dasar: '.$this->strip($byLevel['dasar']['text']).')' : '').'.';
                $lines[] = 'b. Mengaplikasi: '.($approach ?: 'diskusi kelompok, analisis kasus, dan presentasi')
                    .(isset($byLevel['cakap']) ? ' (IKTP Cakap: '.$this->strip($byLevel['cakap']['text']).')' : '').'.';
                $lines[] = 'c. Merefleksi: penguatan guru, umpan balik, dan cek pemahaman (exit ticket).'
                    .(isset($byLevel['mahir']) ? ' Peserta didik yang sudah tuntas lanjut ke pengayaan (IKTP Mahir).' : '');
                return implode("\n", $lines);
            })->implode("\n\n");

        $penutup = implode("\n", [
            '1. Peserta didik menyimpulkan poin penting bersama guru.',
            '2. Refleksi'.($material->reflection_prompt ? ': '.$material->reflection_prompt : ' dan muhasabah singkat: sikap apa yang akan dibiasakan?'),
            '3. Asesmen formatif/sumatif sesuai KKTP; informasikan tindak lanjut remedial atau pengayaan.',
            '4. Informasi kegiatan pertemuan berikutnya, doa penutup, dan salam.',
        ]);

        return ['pendahuluan' => $pendahuluan, 'inti' => $inti, 'penutup' => $penutup];
    }

    private function assessments(Material $material, Collection $tpRows, Collection $prerequisites): array
    {
        $diagnostik = 'Asesmen awal sebelum materi dibuka: '
            .($prerequisites->where('strength', 'wajib')->isNotEmpty()
                ? 'soal prasyarat dari '.$prerequisites->where('strength', 'wajib')->map(fn ($p) => 'Kelas '.$p['grade'].' Bab '.$p['chapter'])->implode(', ').', ditambah '
                : '')
            .'pertanyaan pengetahuan awal tentang '.$material->title.' dan angket kesiapan belajar. Hasilnya untuk pengelompokan (belum siap / siap / mahir).';

        $formatif = $tpRows->isEmpty() ? 'Observasi diskusi, tanya jawab, dan exit ticket setiap pertemuan.'
            : $tpRows->map(function ($tp) {
                $lines = ['TP '.$tp['objective']->code.':'];
                foreach ($tp['indicators'] as $row) {
                    $how = match ($row['level']) {
                        'dasar' => 'kuis singkat/tanya jawab',
                        'cakap' => $tp['criterion']['assessment'] ?? 'tugas/LKPD',
                        'mahir' => 'tugas pengayaan dengan rubrik',
                        default => 'observasi/tugas',
                    };
                    $lines[] = '• '.$row['text'].' → '.$how.'.';
                }
                return implode("\n", $lines);
            })->implode("\n\n");

        $sumatif = $tpRows->isEmpty() ? 'Tes akhir bab; tuntas bila nilai ≥ 75.'
            : "Sumatif akhir bab (tuntas bila nilai ≥ 75; Mahir ≥ 90):\n".$tpRows->map(fn ($tp) =>
                '• TP '.$tp['objective']->code.': '.($tp['criterion']['assessment'] ?? 'tes tertulis')
                .(isset($tp['criterion']['mastery']) ? ' – '.$tp['criterion']['mastery'] : ''))->implode("\n")
              .($material->approach_evidence ? "\nBukti belajar yang dikumpulkan: ".$material->approach_evidence : '');

        return ['diagnostik' => $diagnostik, 'formatif' => $formatif, 'sumatif' => $sumatif];
    }

    private function enrichment(Collection $tpRows): string
    {
        $rows = $tpRows->flatMap(fn ($tp) => $tp['indicators']->where('level', 'mahir')->map(fn ($row) => '• '.$this->strip($row['text'])));
        return "Untuk peserta didik dengan nilai ≥ 90 (Mahir):\n".($rows->isNotEmpty() ? $rows->implode("\n")
            : '• Tugas analisis/proyek lanjutan dan menjadi tutor sebaya.');
    }

    private function remedial(Collection $tpRows): string
    {
        $rows = $tpRows->flatMap(fn ($tp) => $tp['indicators']->where('level', 'dasar')->map(fn ($row) => '• '.$this->strip($row['text'])));
        return "Untuk peserta didik dengan nilai < 75: pembelajaran ulang dengan bimbingan/tutor sebaya pada indikator dasar berikut, lalu tes ulang pada IKTP Cakap.\n"
            .($rows->isNotEmpty() ? $rows->implode("\n") : '• Ulas kembali konsep inti bab dengan contoh yang lebih sederhana.');
    }

    private function diagnoses(Collection $prerequisites, Collection $tpRows): array
    {
        $rows = $prerequisites->where('strength', 'wajib')->map(fn ($p) => [
            'diagnosis_type' => 'kognitif', 'form_type' => 'esai',
            'question' => 'Jelaskan secara singkat apa yang kamu ingat tentang '.$p['title'].' (Kelas '.$p['grade'].' Bab '.$p['chapter'].').',
            'indicator' => 'Menguasai prasyarat: '.($p['reason'] ?: $p['title']),
        ])->values()->all();
        $first = $tpRows->first();
        if ($first) $rows[] = ['diagnosis_type' => 'kognitif', 'form_type' => 'esai',
            'question' => 'Apa yang sudah kamu ketahui tentang '.($first['objective']->topic ?: $first['objective']->name).'?',
            'indicator' => 'Pengetahuan awal tentang topik bab.'];
        $rows[] = ['diagnosis_type' => 'non_kognitif', 'form_type' => 'angket',
            'question' => 'Bagaimana kesiapan dan cara belajar yang paling kamu sukai (membaca, berdiskusi, menonton video, praktik)?',
            'indicator' => 'Kesiapan dan gaya belajar peserta didik.'];
        return $rows;
    }
}
