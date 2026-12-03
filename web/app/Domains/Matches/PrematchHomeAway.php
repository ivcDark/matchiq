<?php

namespace App\Domains\Matches;

use App\Models\FootballMatch;
use App\Models\MatchTeamStat;
use Illuminate\Support\Collection;

/** Средние дома (хозяева) / в гостях (гости) для трёх выборок. */
final class PrematchHomeAway
{
    /**
     * @param  list<FootballMatch>  $homeHome  домашние матчи хозяев
     * @param  list<FootballMatch>  $awayAway  гостевые матчи гостей
     * @param  Collection<int, Collection<int, MatchTeamStat>>  $statsByMatch  full_time stats
     * @return array{home: array<string, mixed>, away: array<string, mixed>}|null
     */
    public static function sample(
        string $homeName,
        string $awayName,
        int $homeId,
        int $awayId,
        array $homeHome,
        array $awayAway,
        Collection $statsByMatch,
    ): ?array {
        $home = self::side($homeName, 'дома', $homeId, $homeHome, $statsByMatch);
        $away = self::side($awayName, 'в гостях', $awayId, $awayAway, $statsByMatch);
        if ($home === null || $away === null) {
            return null;
        }

        return ['home' => $home, 'away' => $away];
    }

    /**
     * @param  list<FootballMatch>  $matches
     * @param  Collection<int, Collection<int, MatchTeamStat>>  $statsByMatch
     * @return array<string, mixed>|null
     */
    private static function side(
        string $team,
        string $context,
        int $teamId,
        array $matches,
        Collection $statsByMatch,
    ): ?array {
        if ($matches === []) {
            return null;
        }

        $gf = 0;
        $ga = 0;
        foreach ($matches as $match) {
            [$g, $a] = PrematchTrends::goals($match, $teamId);
            $gf += $g;
            $ga += $a;
        }
        $n = count($matches);

        $avg = static function (string $field) use ($matches, $statsByMatch, $teamId): ?float {
            $sum = 0.0;
            $count = 0;
            foreach ($matches as $match) {
                $stat = $statsByMatch->get($match->id)?->get($teamId);
                $value = $stat?->{$field};
                if ($value === null) {
                    continue;
                }
                $sum += (float) $value;
                $count++;
            }

            return $count > 0 ? $sum / $count : null;
        };

        $r1 = static fn (?float $v): ?float => $v === null ? null : round($v, 1);

        return [
            'team' => $team,
            'context' => $context,
            'gf' => $r1($gf / $n),
            'ga' => $r1($ga / $n),
            'xg' => $r1($avg('xg')),
            'corners' => $r1($avg('corners')),
            'yellows' => $r1($avg('yellow_cards')),
            'sot' => $r1($avg('shots_on_target')),
            'fouls' => ($v = $avg('fouls')) === null ? null : (int) round($v),
            'offsides' => $r1($avg('offsides')),
        ];
    }
}
