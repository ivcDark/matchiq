<?php

namespace App\Domains\Matches;

use App\Models\FootballMatch;

/** Средние голы, сетка тайм/матч и тоталы по таймам. */
final class PrematchGoalProfile
{
    /**
     * @param  list<FootballMatch>  $homeRecent
     * @param  list<FootballMatch>  $awayRecent
     * @return array{averages: ?array, ht_ft: list<array{label: string, pct: int}>, halves: ?array}
     */
    public static function make(string $homeName, string $awayName, int $homeId, int $awayId, array $homeRecent, array $awayRecent): array
    {
        if ($homeRecent === [] && $awayRecent === []) {
            return ['averages' => null, 'ht_ft' => [], 'halves' => null];
        }

        $homeAvg = self::sideAverages($homeName, $homeId, $homeRecent);
        $awayAvg = self::sideAverages($awayName, $awayId, $awayRecent);
        $matchExp = null;
        if ($homeAvg !== null && $awayAvg !== null) {
            $matchExp = round($homeAvg['gf'] + $awayAvg['gf'], 1);
        }

        $sample = [];
        foreach (array_merge($homeRecent, $awayRecent) as $match) {
            $sample[$match->id] = $match;
        }
        $sample = array_values($sample);

        return [
            'averages' => [
                'home' => $homeAvg,
                'away' => $awayAvg,
                'match_exp' => $matchExp,
            ],
            'ht_ft' => self::htFt($sample),
            'halves' => self::halves($sample),
        ];
    }

    /**
     * @param  list<FootballMatch>  $recent
     * @return array{team: string, gf: float, ga: float, total: float}|null
     */
    private static function sideAverages(string $team, int $teamId, array $recent): ?array
    {
        if ($recent === []) {
            return null;
        }
        $gf = 0;
        $ga = 0;
        foreach ($recent as $match) {
            [$g, $a] = PrematchTrends::goals($match, $teamId);
            $gf += $g;
            $ga += $a;
        }
        $n = count($recent);

        return [
            'team' => $team,
            'gf' => round($gf / $n, 1),
            'ga' => round($ga / $n, 1),
            'total' => round(($gf + $ga) / $n, 1),
        ];
    }

    /**
     * @param  list<FootballMatch>  $matches
     * @return list<array{label: string, pct: int}>
     */
    private static function htFt(array $matches): array
    {
        $labels = ['1/1', 'Н/1', '2/1', '1/Н', 'Н/Н', '2/Н', '1/2', 'Н/2', '2/2'];
        $counts = array_fill_keys($labels, 0);
        $total = 0;
        foreach ($matches as $match) {
            if ($match->home_goals_ht === null || $match->away_goals_ht === null) {
                continue;
            }
            $ht = self::outcomeLetter((int) $match->home_goals_ht, (int) $match->away_goals_ht);
            $ft = self::outcomeLetter((int) $match->home_goals, (int) $match->away_goals);
            $key = $ht.'/'.$ft;
            if (! isset($counts[$key])) {
                continue;
            }
            $counts[$key]++;
            $total++;
        }
        if ($total === 0) {
            return [];
        }

        $rows = [];
        foreach ($labels as $label) {
            $rows[] = ['label' => $label, 'pct' => (int) round($counts[$label] * 100 / $total)];
        }

        return $rows;
    }

    /**
     * @param  list<FootballMatch>  $matches
     * @return array{first: array, second: array}|null
     */
    private static function halves(array $matches): ?array
    {
        $first = [];
        $second = [];
        foreach ($matches as $match) {
            if ($match->home_goals_ht === null || $match->away_goals_ht === null) {
                continue;
            }
            $ht = (int) $match->home_goals_ht + (int) $match->away_goals_ht;
            $ft = (int) $match->home_goals + (int) $match->away_goals;
            $first[] = $ht;
            $second[] = max(0, $ft - $ht);
        }
        if ($first === []) {
            return null;
        }

        return [
            'first' => self::halfBucket('1-й тайм', $first),
            'second' => self::halfBucket('2-й тайм', $second),
        ];
    }

    /** @param  list<int>  $totals */
    private static function halfBucket(string $label, array $totals): array
    {
        $n = count($totals);
        $sum = array_sum($totals);
        $over05 = count(array_filter($totals, fn (int $g) => $g >= 1));
        $over15 = count(array_filter($totals, fn (int $g) => $g >= 2));

        return [
            'label' => $label,
            'avg' => round($sum / $n, 1),
            'over_05' => (int) round($over05 * 100 / $n),
            'over_15' => (int) round($over15 * 100 / $n),
        ];
    }

    private static function outcomeLetter(int $home, int $away): string
    {
        return match (true) {
            $home > $away => '1',
            $home < $away => '2',
            default => 'Н',
        };
    }
}
