<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;

final class CurriculumCriterion
{
    public static function validate(array $criterion): void
    {
        Validator::make(['criterion' => $criterion], [
            'criterion.mode' => 'required|in:score,percent',
            'criterion.minimum' => 'required|numeric|min:0|max:10000',
            'criterion.excellent' => 'required|numeric|min:0|max:10000',
            'criterion.labels' => 'sometimes|array',
            'criterion.bands' => 'required|array|min:2|max:10',
            'criterion.bands.*.key' => 'required|string|max:40',
            'criterion.bands.*.label' => 'required|string|max:180',
            'criterion.bands.*.min_inclusive' => 'sometimes|numeric|min:0|max:10000',
            'criterion.bands.*.min_exclusive' => 'sometimes|numeric|min:0|max:10000',
            'criterion.bands.*.max_inclusive' => 'sometimes|numeric|min:0|max:10000',
            'criterion.bands.*.max_exclusive' => 'sometimes|numeric|min:0|max:10000',
        ])->validate();

        abort_if((float) $criterion['minimum'] >= (float) $criterion['excellent'], 422,
            'Ambang ketuntasan harus lebih rendah daripada ambang pengayaan.');

        if ($criterion['mode'] === 'percent') {
            abort_if((float) $criterion['minimum'] > 100 || (float) $criterion['excellent'] > 100, 422,
                'Ambang persentase harus berada pada rentang 0 sampai 100.');
        }

        foreach ($criterion['bands'] as $band) {
            $hasMinimum = array_key_exists('min_inclusive', $band) || array_key_exists('min_exclusive', $band);
            $hasMaximum = array_key_exists('max_inclusive', $band) || array_key_exists('max_exclusive', $band);
            abort_if(isset($band['min_inclusive'], $band['min_exclusive'])
                || isset($band['max_inclusive'], $band['max_exclusive']), 422,
                'Setiap batas KKTP hanya boleh memiliki satu jenis inklusivitas.');
            abort_unless($hasMinimum || $hasMaximum, 422, 'Setiap rentang KKTP memerlukan batas nilai.');
            if (isset($band['min_inclusive'], $band['max_inclusive'])) {
                abort_if((float) $band['min_inclusive'] > (float) $band['max_inclusive'], 422,
                    'Rentang KKTP tidak valid.');
            }
            if (isset($band['min_exclusive'], $band['max_exclusive'])) {
                abort_if((float) $band['min_exclusive'] >= (float) $band['max_exclusive'], 422,
                    'Rentang KKTP tidak valid.');
            }
            if ($criterion['mode'] === 'percent') {
                foreach (['min_inclusive','min_exclusive','max_inclusive','max_exclusive'] as $key) {
                    abort_if(isset($band[$key]) && (float) $band[$key] > 100, 422,
                        'Batas rentang persentase harus berada pada rentang 0 sampai 100.');
                }
            }
        }

        if ($criterion['mode'] === 'percent') {
            $bands = array_values($criterion['bands']);
            abort_if(isset($bands[0]['min_inclusive']) || isset($bands[0]['min_exclusive']), 422,
                'Rentang pertama KKTP harus dimulai dari batas bawah nilai.');
            $last = $bands[count($bands) - 1];
            abort_unless(isset($last['max_inclusive']) && (float) $last['max_inclusive'] === 100.0, 422,
                'Rentang persentase terakhir harus mencakup nilai 100.');

            for ($index = 0; $index < count($bands) - 1; $index++) {
                $upper = $bands[$index];
                $lower = $bands[$index + 1];
                $upperKey = isset($upper['max_inclusive']) ? 'max_inclusive' : 'max_exclusive';
                $lowerKey = isset($lower['min_inclusive']) ? 'min_inclusive' : 'min_exclusive';
                abort_unless(isset($upper[$upperKey], $lower[$lowerKey])
                    && (float) $upper[$upperKey] === (float) $lower[$lowerKey]
                    && (isset($upper['max_inclusive']) !== isset($lower['min_inclusive'])), 422,
                    'Rentang persentase KKTP harus berurutan tanpa celah atau nilai tumpang tindih.');
            }

            $byKey = collect($bands)->keyBy('key');
            if ($byKey->has('paham_sebagian') && $byKey->has('paham_utuh') && $byKey->has('pengayaan')) {
                abort_unless((float) ($byKey['paham_sebagian']['max_exclusive'] ?? -1) === (float) $criterion['minimum']
                    && (float) ($byKey['paham_utuh']['min_inclusive'] ?? -1) === (float) $criterion['minimum']
                    && (float) ($byKey['paham_utuh']['max_exclusive'] ?? -1) === (float) $criterion['excellent']
                    && (float) ($byKey['pengayaan']['min_inclusive'] ?? -1) === (float) $criterion['excellent'], 422,
                    'Ambang ketuntasan dan pengayaan harus sesuai dengan batas rentang KKTP.');
            }
        }
    }
}
