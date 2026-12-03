<?php

namespace App\Domains\Matches;

use App\Domains\Tournaments\PlayerName;
use App\Enums\PlayerPosition;
use App\Models\Player;
use Illuminate\Support\Collection;

/** Бомбардиры и лучший игрок команды по накопленной match_player_stats. */
final class PrematchTeamPlayers
{
    /**
     * @param  Collection<int, object{player_id: int, goals: int, assists: int, pens: int}>  $rows
     * @param  Collection<int, Player>  $players
     * @return list<array{player: string, goals: int, assists: int, pens: int, ga: int}>
     */
    public static function scorers(Collection $rows, Collection $players, string $locale, int $limit = 5): array
    {
        $out = [];
        foreach ($rows as $row) {
            $player = $players->get($row->player_id);
            if ($player === null) {
                continue;
            }
            $goals = (int) $row->goals;
            $assists = (int) $row->assists;
            $pens = (int) $row->pens;
            $ga = $goals + $assists;
            if ($ga <= 0) {
                continue;
            }
            $out[] = [
                'player' => PlayerName::short($player->localized('name', $locale)),
                'goals' => $goals,
                'assists' => $assists,
                'pens' => min($goals, $pens),
                'ga' => $ga,
            ];
        }
        usort($out, fn (array $a, array $b) => [$b['ga'], $b['goals'], $b['assists'], $a['player']]
            <=> [$a['ga'], $a['goals'], $a['assists'], $b['player']]);

        return array_slice($out, 0, $limit);
    }

    /**
     * @param  object{player_id: int, matches: int, goals: int, assists: int, yellow: int, rating: ?float}|null  $row
     * @param  Collection<int, Player>  $players
     * @param  array<int, int|null>  $shirtNumbers
     * @return array<string, mixed>|null
     */
    public static function best(?object $row, Collection $players, array $shirtNumbers, string $locale): ?array
    {
        if ($row === null || $row->rating === null) {
            return null;
        }
        $player = $players->get($row->player_id);
        if ($player === null) {
            return null;
        }

        return [
            'name' => PlayerName::short($player->localized('name', $locale)),
            'position' => self::positionLabel($player->position),
            'number' => $shirtNumbers[$player->id] ?? null,
            'rating' => round((float) $row->rating, 1),
            'photo_url' => $player->photo_url,
            'stats' => [
                'matches' => (int) $row->matches,
                'goals' => (int) $row->goals,
                'assists' => (int) $row->assists,
                'yellow' => (int) $row->yellow,
            ],
        ];
    }

    private static function positionLabel(?PlayerPosition $position): ?string
    {
        return match ($position) {
            PlayerPosition::Goalkeeper => 'Врт',
            PlayerPosition::Defender => 'Защ',
            PlayerPosition::Midfielder => 'ПЗ',
            PlayerPosition::Forward => 'Нап',
            default => null,
        };
    }
}
