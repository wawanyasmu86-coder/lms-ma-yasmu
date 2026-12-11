<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private array $tables = ['modul_kktp', 'modul_tp', 'modul_atp', 'diagnosa_awal', 'modul_ajar'];

    public function up(): void
    {
        $existing = array_values(array_filter($this->tables, fn ($table) => Schema::hasTable($table)));
        if ($existing) {
            throw new RuntimeException('Tabel Modul Ajar sudah ada; migration dihentikan tanpa menghapus tabel yang ada: ' . implode(', ', $existing));
        }

        try {
            $this->createTables();
            $counts = DB::transaction(fn () => $this->migrateLegacyData());
            Log::info('Modul Ajar migration completed', ['backfill' => $counts]);
        } catch (Throwable $error) {
            foreach ($this->tables as $table) Schema::dropIfExists($table);
            Log::error('Modul Ajar migration failed; new tables were removed and legacy data was left intact.', [
                'message' => $error->getMessage(),
            ]);
            throw $error;
        }
    }

    private function createTables(): void
    {
        Schema::create('modul_ajar', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('legacy_module_id')->nullable()->unique()->constrained('modules')->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('curriculum_outcome_id')->nullable()->constrained('curriculum_outcomes')->nullOnDelete();
            $table->string('title', 255)->nullable();
            $table->string('subject_name', 180)->nullable();
            $table->string('phase', 8)->nullable();
            $table->string('class_name', 80)->nullable();
            $table->unsignedTinyInteger('grade')->nullable();
            $table->unsignedTinyInteger('semester')->nullable();
            $table->string('school_year', 30)->nullable();
            $table->string('element_name', 180)->nullable();
            $table->text('learning_outcome')->nullable();
            $table->string('author_name', 180)->nullable();
            $table->unsignedSmallInteger('allocation_minutes')->nullable();
            $table->longText('initial_competencies')->nullable();
            $table->json('learning_activities')->nullable();
            $table->json('assessments')->nullable();
            $table->longText('enrichment')->nullable();
            $table->longText('remedial')->nullable();
            $table->longText('teacher_reflection')->nullable();
            $table->longText('student_reflection')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['teacher_id', 'grade', 'semester']);
        });

        Schema::create('diagnosa_awal', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('modul_ajar_id')->constrained('modul_ajar')->cascadeOnDelete();
            $table->string('diagnosis_type', 24);
            $table->text('question');
            $table->string('form_type', 24);
            $table->text('indicator');
            $table->json('choices')->nullable();
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->timestamps();
            $table->index(['modul_ajar_id', 'sequence']);
        });

        Schema::create('modul_atp', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('modul_ajar_id')->constrained('modul_ajar')->cascadeOnDelete();
            $table->foreignId('curriculum_unit_id')->nullable()->constrained('curriculum_units')->nullOnDelete();
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->text('description');
            $table->timestamps();
            $table->index(['modul_ajar_id', 'sequence']);
        });

        Schema::create('modul_tp', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('modul_ajar_id')->constrained('modul_ajar')->cascadeOnDelete();
            $table->foreignUuid('learning_objective_id')->nullable()->constrained('learning_objectives')->nullOnDelete();
            $table->foreignUuid('curriculum_objective_id')->nullable()->constrained('curriculum_objectives')->nullOnDelete();
            $table->string('code', 40)->nullable();
            $table->text('objective');
            $table->json('criterion_snapshot')->nullable();
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->timestamps();
            $table->index(['modul_ajar_id', 'sequence']);
        });

        Schema::create('modul_kktp', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('modul_tp_id')->constrained('modul_tp')->cascadeOnDelete();
            $table->foreignUuid('objective_indicator_id')->nullable()->constrained('objective_indicators')->nullOnDelete();
            $table->foreignUuid('curriculum_indicator_id')->nullable()->constrained('curriculum_indicators')->nullOnDelete();
            $table->text('criterion')->nullable();
            $table->text('indicator')->nullable();
            $table->string('predicate', 180)->nullable();
            $table->string('score_range', 100)->nullable();
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->timestamps();
            $table->index(['modul_tp_id', 'sequence']);
        });
    }

    private function migrateLegacyData(): array
    {
        $counts = ['modul_ajar' => 0, 'diagnosa_awal' => 0, 'modul_atp' => 0, 'modul_tp' => 0, 'modul_kktp' => 0];

        DB::table('modules')->orderBy('id')->chunkById(100, function ($modules) use (&$counts) {
            foreach ($modules as $legacy) {
                $materialIds = DB::table('materials')->where('module_id', $legacy->id)->pluck('id');
                $mappedUnits = collect();
                $outcomes = collect();
                if ($materialIds->isNotEmpty()) {
                    $mappedUnits = DB::table('curriculum_unit_materials as map')
                        ->join('curriculum_units as unit', 'unit.id', '=', 'map.curriculum_unit_id')
                        ->whereIn('map.material_id', $materialIds)
                        ->select('unit.id', 'unit.sequence', 'unit.title', 'unit.outcome_id')
                        ->orderBy('unit.sequence')->get()->unique('id')->values();
                    $outcomes = DB::table('curriculum_outcomes as outcome')
                        ->join('curriculum_elements as element', 'element.id', '=', 'outcome.element_id')
                        ->whereIn('outcome.id', $mappedUnits->pluck('outcome_id')->unique())
                        ->select('outcome.id', 'outcome.statement', 'element.name as element_name')->get();
                }

                $teacher = $legacy->teacher_id ? DB::table('users')->where('id', $legacy->teacher_id)->value('name') : null;
                $outcome = $outcomes->first();
                $moduleAjarId = (string) Str::uuid();
                DB::table('modul_ajar')->insert([
                    'id' => $moduleAjarId,
                    'legacy_module_id' => $legacy->id,
                    'teacher_id' => $legacy->teacher_id,
                    'curriculum_outcome_id' => $outcome?->id,
                    'title' => $legacy->title,
                    'phase' => (int) $legacy->grade === 10 ? 'E' : ((int) $legacy->grade >= 11 ? 'F' : null),
                    'grade' => $legacy->grade,
                    'semester' => $legacy->semester,
                    'element_name' => $outcomes->pluck('element_name')->filter()->unique()->implode('; ') ?: null,
                    'learning_outcome' => $outcomes->pluck('statement')->filter()->unique()->implode("\n\n") ?: null,
                    'author_name' => $teacher,
                    'status' => 'draft',
                    'deleted_at' => $legacy->deleted_at ?? null,
                    'created_at' => $legacy->created_at ?? now(),
                    'updated_at' => now(),
                ]);
                $counts['modul_ajar']++;

                foreach ($mappedUnits as $unit) {
                    DB::table('modul_atp')->insert([
                        'id' => (string) Str::uuid(), 'modul_ajar_id' => $moduleAjarId,
                        'curriculum_unit_id' => $unit->id, 'sequence' => $unit->sequence,
                        'description' => $unit->title, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $counts['modul_atp']++;
                }

                if ($materialIds->isEmpty()) continue;
                $objectives = DB::table('learning_objectives')->whereIn('material_id', $materialIds)->orderBy('code')->get();
                foreach ($objectives as $index => $oldObjective) {
                    $criterion = json_decode($oldObjective->criterion ?: 'null', true);
                    $indicatorRows = DB::table('objective_indicators')->where('objective_id', $oldObjective->id)->orderBy('id')->get();
                    $indicatorText = $indicatorRows->pluck('description')->filter()->implode('; ');
                    $tpId = (string) Str::uuid();
                    DB::table('modul_tp')->insert([
                        'id' => $tpId, 'modul_ajar_id' => $moduleAjarId,
                        'learning_objective_id' => $oldObjective->id,
                        'curriculum_objective_id' => $oldObjective->curriculum_objective_id ?? null,
                        'code' => $oldObjective->code, 'objective' => $oldObjective->name ?: $oldObjective->description,
                        'criterion_snapshot' => $oldObjective->criterion, 'sequence' => $index + 1,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $counts['modul_tp']++;

                    foreach (($criterion['bands'] ?? []) as $bandIndex => $band) {
                        $parts = [];
                        foreach ([
                            'min_inclusive' => '≥ ', 'min_exclusive' => '> ',
                            'max_inclusive' => '≤ ', 'max_exclusive' => '< ',
                        ] as $key => $prefix) {
                            if (isset($band[$key])) $parts[] = $prefix . $band[$key] . (($criterion['mode'] ?? '') === 'percent' ? '%' : '');
                        }
                        DB::table('modul_kktp')->insert([
                            'id' => (string) Str::uuid(), 'modul_tp_id' => $tpId,
                            'criterion' => $oldObjective->name ?: $oldObjective->description,
                            'indicator' => $indicatorText ?: null, 'predicate' => $band['label'] ?? ($band['key'] ?? null),
                            'score_range' => $parts ? implode(' dan ', $parts) : null, 'sequence' => $bandIndex + 1,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $counts['modul_kktp']++;
                    }
                }
            }
        }, 'id');

        return $counts;
    }

    public function down(): void
    {
        foreach ($this->tables as $table) Schema::dropIfExists($table);
    }
};
