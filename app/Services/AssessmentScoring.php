<?php

namespace App\Services;

final class AssessmentScoring
{
    private static function normalize(string $answer): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $answer) ?? ''), 'UTF-8');
    }

    public static function score(array $definition, array $answers, array $manual): array
    {
        $questions = [];
        $rows = [];
        foreach ($definition['questions'] as $q) {
            $answer = $answers[$q['id']] ?? null;
            $weight = (float) $q['weight'];
            $mark = 0;
            if ($q['type'] === 'essay') {
                $mark = isset($manual[$q['id']]) ? (float) $manual[$q['id']] : null;
            } elseif ($q['type'] === 'short') {
                $correct = array_map(self::normalize(...), $q['key']);
                if (is_string($answer) && in_array(self::normalize($answer),$correct,true)) $mark = $weight;
            } elseif ($q['type'] === 'match') {
                if (is_array($answer)) {
                    $correct = 0;
                    foreach ($q['key'] as $index => $right) if (($answer[$index] ?? null) === $right) $correct++;
                    $mark = round($weight * $correct / count($q['key']),4);
                }
            } elseif ($answer === $q['key']) {
                $mark = $weight;
            }
            $questions[$q['id']] = $mark;
            $rows[] = ['objective_id'=>$q['objective_id'],'indicator_id'=>$q['indicator_id'] ?? null,
                'earned'=>$mark,'max'=>$weight];
        }
        $byObjective = [];
        $byIndicator = [];
        foreach ($definition['objectives'] as $tp) {
            $criterion = $definition['criterion'] ?? $tp['criterion'];
            $evidence = array_values(array_filter($rows, fn ($row) => $row['objective_id'] === $tp['id']));
            $byObjective[] = ['id'=>$tp['id'],'code'=>$tp['code'],'name'=>$tp['name']] + self::summary($evidence,$criterion);
            $indicatorCriterion = $criterion;
            if ($criterion['mode'] === 'score' && ($total = array_sum(array_column($evidence,'max'))) > 0) {
                $indicatorCriterion['mode'] = 'percent';
                $indicatorCriterion['minimum'] = 100 * $criterion['minimum'] / $total;
            }
            foreach ($tp['indicators'] as $indicator) {
                $linked = array_values(array_filter($evidence,fn ($row) => $row['indicator_id'] === $indicator['id']));
                $byIndicator[] = ['id'=>$indicator['id'],'objective_id'=>$tp['id'],'description'=>$indicator['description']]
                    + self::summary($linked,$indicatorCriterion);
            }
        }
        $overall = self::summary($rows,$definition['criterion'] ?? ['mode'=>'percent','minimum'=>0,'excellent'=>90]);
        $statuses = array_column($byObjective,'status');
        $overall['status'] = in_array('belum_dinilai',$statuses,true) ? 'belum_dinilai'
            : (in_array('belum_tuntas',$statuses,true) ? 'belum_tuntas' : 'tuntas');
        $overall['predicate'] = self::predicate($overall['status'],$overall['percent'],$definition['criterion']['excellent'] ?? 90,$definition['criterion']['labels'] ?? []);
        return $overall + ['objectives'=>$byObjective,'indicators'=>$byIndicator,'questions'=>$questions];
    }

    private static function summary(array $rows, array $criterion): array
    {
        $earned = round(array_sum(array_column($rows,'earned')),4);
        $maximum = array_sum(array_column($rows,'max'));
        $percent = $maximum ? round($earned / $maximum * 100,2) : null;
        $pending = !$maximum || in_array(null,array_column($rows,'earned'),true);
        $measure = $criterion['mode'] === 'score' ? $earned : $percent;
        $status = $pending ? 'belum_dinilai' : ($measure >= $criterion['minimum'] ? 'tuntas' : 'belum_tuntas');
        return ['earned'=>$earned,'maximum'=>$maximum,'percent'=>$percent,'status'=>$status,
            'predicate'=>self::predicate($status,$percent,$criterion['excellent'],$criterion['labels'] ?? [])];
    }

    private static function predicate(string $status, ?float $percent, float $excellent, array $labels = []): string
    {
        return match ($status) {
            'belum_dinilai'=>'Belum Dinilai',
            'belum_tuntas'=>$labels['below'] ?? 'Belum Tuntas',
            default=>$percent >= $excellent ? ($labels['excellent'] ?? 'Sangat Baik') : ($labels['pass'] ?? 'Tuntas'),
        };
    }
}
