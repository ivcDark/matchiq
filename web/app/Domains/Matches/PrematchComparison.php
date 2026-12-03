<?php

namespace App\Domains\Matches;

use App\Enums\StatsPeriod;
use App\Models\FootballMatch;
use App\Models\MatchTeamStat;
use Illuminate\Support\Collection;

/** Средние метрики last-N для сравнения команд (матч / 1 тайм / 2 тайм). */
final class PrematchComparison
{
    /**
     * @param  list<FootballMatch>  $homeRecent
     * @param  list<FootballMatch>  $awayRecent
     * @param  Collection<int, Collection<int, MatchTeamStat>>  $statsByMatch  match_id → team_id → stat (нужный period)
     * @return list<array<string, mixed>>
     */
    public static function rows(
        int $homeId,
        int $awayId,
        array $homeRecent,
        array $awayRecent,
        Collection $statsByMatch,
        StatsPeriod $period,
    ): array {
        if ($homeRecent === [] && $awayRecent === []) {
            return [];
        }

        $homeGoals = self::avgGoals($homeId, $homeRecent, $period);
        $awayGoals = self::avgGoals($awayId, $awayRecent, $period);

        $homeStats = self::avgStats($homeId, $homeRecent, $statsByMatch);
        $awayStats = self::avgStats($awayId, $awayRecent, $statsByMatch);

        $rows = [
            self::metric('goals', 'Голы', $homeGoals, $awayGoals, 3),
            self::metric('xg', 'xG', $homeStats['xg'], $awayStats['xg'], 2.5),
            self::metric('shots', 'Удары', $homeStats['shots'], $awayStats['shots'], 20, true),
            self::metric('sot', 'В створ', $homeStats['shots_on_target'], $awayStats['shots_on_target'], 8),
            self::metric('corners', 'Угловые', $homeStats['corners'], $awayStats['corners'], 8),
            self::metric('yellows', 'Жёлтые', $homeStats['yellow_cards'], $awayStats['yellow_cards'], 4),
            self::metric('fouls', 'Фолы', $homeStats['fouls'], $awayStats['fouls'], 18, true),
        ];

        if ($period === StatsPeriod::FullTime) {
            $rows[] = self::metric('possession', 'Владение %', $homeStats['possession_pct'], $awayStats['possession_pct'], 100, true, '%');
            $rows[] = self::metric('btts', 'Обе забьют %', self::ratePct($homeId, $homeRecent, 'btts'), self::ratePct($awayId, $awayRecent, 'btts'), 100, true, '%');
            $rows[] = self::metric('cs', 'Сухие %', self::ratePct($homeId, $homeRecent, 'cs'), self::ratePct($awayId, $awayRecent, 'cs'), 100, true, '%');
        }

        return array_values(array_filter($rows, fn (array $row) => $row['home'] !== null || $row['away'] !== null));
    }

    /**
     * @param  list<FootballMatch>  $recent
     * @param  Collection<int, Collection<int, MatchTeamStat>>  $statsByMatch
     * @return array<string, float|null>
     */
    private static function avgStats(int $teamId, array $recent, Collection $statsByMatch): array
    {
        $fields = ['xg', 'shots', 'shots_on_target', 'corners', 'yellow_cards', 'fouls', 'possession_pct'];
        $sums = array_fill_keys($fields, 0.0);
        $counts = array_fill_keys($fields, 0);

        foreach ($recent as $match) {
            $stat = $statsByMatch->get($match->id)?->get($teamId);
            if ($stat === null) {
                continue;
            }
            foreach ($fields as $field) {
                $value = $stat->{$field};
                if ($value === null) {
                    continue;
                }
                $sums[$field] += (float) $value;
                $counts[$field]++;
            }
        }

        $out = [];
        foreach ($fields as $field) {
            $out[$field] = $counts[$field] > 0 ? $sums[$field] / $counts[$field] : null;
        }

        return $out;
    }

    /** @param  list<FootballMatch>  $recent */
    private static function avgGoals(int $teamId, array $recent, StatsPeriod $period): ?float
    {
        if ($recent === []) {
            return null;
        }
        $sum = 0.0;
        $n = 0;
        foreach ($recent as $match) {
            $gf = self::periodGoals($match, $teamId, $period);
            if ($gf === null) {
                continue;
            }
            $sum += $gf;
            $n++;
        }

        return $n > 0 ? $sum / $n : null;
    }

    private static function periodGoals(FootballMatch $match, int $teamId, StatsPeriod $period): ?float
    {
        $isHome = $match->home_team_id === $teamId;
        if ($period === StatsPeriod::FullTime) {
            return (float) ($isHome ? $match->home_goals : $match->away_goals);
        }
        if ($match->home_goals_ht === null || $match->away_goals_ht === null) {
            return null;
        }
        $ht = (float) ($isHome ? $match->home_goals_ht : $match->away_goals_ht);
        if ($period === StatsPeriod::FirstHalf) {
            return $ht;
        }
        $ft = (float) ($isHome ? $match->home_goals : $match->away_goals);

        return max(0.0, $ft - $ht);
    }

    /** @param  list<FootballMatch>  $recent */
    private static function ratePct(int $teamId, array $recent, string $kind): ?float
    {
        if ($recent === []) {
            return null;
        }
        $hit = 0;
        foreach ($recent as $match) {
            [$gf, $ga] = PrematchTrends::goals($match, $teamId);
            $ok = match ($kind) {
                'btts' => $gf > 0 && $ga > 0,
                'cs' => $ga === 0,
                default => false,
            };
            if ($ok) {
                $hit++;
            }
        }

        return $hit * 100 / count($recent);
    }

    /** @return array<string, mixed> */
    private static function metric(
        string $key,
        string $label,
        ?float $home,
        ?float $away,
        float $scale,
        bool $asInt = false,
        ?string $unit = null,
    ): array {
        $fmt = static function (?float $v) use ($asInt, $unit): int|float|null {
            if ($v === null) {
                return null;
            }
            if ($unit === '%' || $asInt) {
                return (int) round($v);
            }

            return round($v, 1);
        };

        $row = [
            'key' => $key,
            'label' => $label,
            'home' => $fmt($home),
            'away' => $fmt($away),
            'scale' => $scale,
        ];
        if ($unit !== null) {
            $row['unit'] = $unit;
        }

        return $row;
    }
}
