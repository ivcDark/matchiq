<?php

namespace App\Domains\Matches;

use App\Models\FootballMatch;

/**
 * Серии и частоты по последним матчам команды (с точки зрения этой команды).
 */
final class PrematchTrends
{
    /**
     * @param  list<FootballMatch>  $recent  от старых к свежим, обычно last-5
     * @return list<array{key: string, label: string, value: string, unit: string, hint: string}>
     */
    public static function forTeam(int $teamId, array $recent): array
    {
        $n = count($recent);
        if ($n === 0) {
            return [];
        }

        $scoredStreak = 0;
        foreach (array_reverse($recent) as $match) {
            [$gf] = self::goals($match, $teamId);
            if ($gf <= 0) {
                break;
            }
            $scoredStreak++;
        }

        $clean = 0;
        $btts = 0;
        $over = 0;
        $under = 0;
        foreach ($recent as $match) {
            [$gf, $ga] = self::goals($match, $teamId);
            if ($ga === 0) {
                $clean++;
            }
            if ($gf > 0 && $ga > 0) {
                $btts++;
            }
            $total = $gf + $ga;
            if ($total > 2.5) {
                $over++;
            }
            if ($total < 2.5) {
                $under++;
            }
        }

        return [
            ['key' => 'scored', 'label' => 'Забьёт', 'value' => (string) $scoredStreak, 'unit' => 'подряд', 'hint' => 'матчи с голом'],
            ['key' => 'clean', 'label' => 'Сухие', 'value' => (string) $clean, 'unit' => 'из '.$n, 'hint' => 'чистый лист'],
            ['key' => 'btts', 'label' => 'Обе забьют', 'value' => (string) $btts, 'unit' => 'из '.$n, 'hint' => 'обе забили'],
            ['key' => 'over', 'label' => 'ТБ 2.5', 'value' => (string) $over, 'unit' => 'из '.$n, 'hint' => 'тотал больше'],
            ['key' => 'under', 'label' => 'ТМ 2.5', 'value' => (string) $under, 'unit' => 'из '.$n, 'hint' => 'тотал меньше'],
        ];
    }

    /** @return array{0: int, 1: int} gf, ga */
    public static function goals(FootballMatch $match, int $teamId): array
    {
        $isHome = $match->home_team_id === $teamId;

        return [
            $isHome ? (int) $match->home_goals : (int) $match->away_goals,
            $isHome ? (int) $match->away_goals : (int) $match->home_goals,
        ];
    }
}
