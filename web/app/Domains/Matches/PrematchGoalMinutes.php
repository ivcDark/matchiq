<?php

namespace App\Domains\Matches;

use App\Enums\MatchEventType;
use App\Models\FootballMatch;
use App\Models\MatchEvent;
use Illuminate\Support\Collection;

/** Голы по 15-минутным отрезкам: забитые и пропущенные. */
final class PrematchGoalMinutes
{
    private const BANDS = ['0–15', '15–30', '30–45', '45–60', '60–75', '75–90'];

    /**
     * @param  list<FootballMatch>  $homeMatches
     * @param  list<FootballMatch>  $awayMatches
     * @param  Collection<int, Collection<int, MatchEvent>|list<MatchEvent>>  $eventsByMatch
     * @return array{scale: int, scored: list<array{band: string, home: int, away: int}>, conceded: list<array{band: string, home: int, away: int}>}
     */
    public static function make(int $homeId, int $awayId, array $homeMatches, array $awayMatches, Collection $eventsByMatch): array
    {
        $scoredHome = self::emptyBands();
        $scoredAway = self::emptyBands();
        $concededHome = self::emptyBands();
        $concededAway = self::emptyBands();

        self::accumulate($homeId, $homeMatches, $eventsByMatch, $scoredHome, $concededHome);
        self::accumulate($awayId, $awayMatches, $eventsByMatch, $scoredAway, $concededAway);

        $scored = [];
        $conceded = [];
        $max = 0;
        foreach (self::BANDS as $band) {
            $scored[] = ['band' => $band, 'home' => $scoredHome[$band], 'away' => $scoredAway[$band]];
            $conceded[] = ['band' => $band, 'home' => $concededHome[$band], 'away' => $concededAway[$band]];
            $max = max($max, $scoredHome[$band], $scoredAway[$band], $concededHome[$band], $concededAway[$band]);
        }
        if ($max === 0) {
            return ['scale' => 12, 'scored' => [], 'conceded' => []];
        }

        return [
            'scale' => max(12, $max),
            'scored' => $scored,
            'conceded' => $conceded,
        ];
    }

    /** @return array<string, int> */
    private static function emptyBands(): array
    {
        return array_fill_keys(self::BANDS, 0);
    }

    /**
     * @param  list<FootballMatch>  $matches
     * @param  \Illuminate\Support\Collection<int, list<MatchEvent>|Collection>  $eventsByMatch
     * @param  array<string, int>  $scored
     * @param  array<string, int>  $conceded
     */
    private static function accumulate(
        int $teamId,
        array $matches,
        $eventsByMatch,
        array &$scored,
        array &$conceded,
    ): void {
        foreach ($matches as $match) {
            $events = $eventsByMatch->get($match->id) ?? [];
            foreach ($events as $event) {
                if (! self::isGoal($event->type)) {
                    continue;
                }
                $band = self::band((int) $event->minute);
                if ($event->team_id === $teamId) {
                    $scored[$band]++;
                } else {
                    $conceded[$band]++;
                }
            }
        }
    }

    private static function isGoal(MatchEventType $type): bool
    {
        return in_array($type, [
            MatchEventType::Goal,
            MatchEventType::PenaltyGoal,
            MatchEventType::OwnGoal,
        ], true);
    }

    private static function band(int $minute): string
    {
        $minute = max(1, $minute);
        if ($minute <= 15) {
            return '0–15';
        }
        if ($minute <= 30) {
            return '15–30';
        }
        if ($minute <= 45) {
            return '30–45';
        }
        if ($minute <= 60) {
            return '45–60';
        }
        if ($minute <= 75) {
            return '60–75';
        }

        return '75–90';
    }
}
