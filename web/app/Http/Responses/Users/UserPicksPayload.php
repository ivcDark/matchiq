<?php

namespace App\Http\Responses\Users;

use App\Http\Responses\Matches\MatchMarketsPayload;
use App\Models\Pick;
use Illuminate\Support\Collection;

/** Список picks для `/me` и публичного `/users/{id}`. */
final class UserPicksPayload
{
    /**
     * @param  Collection<int, Pick>  $picks
     * @return list<array<string, mixed>>
     */
    public static function list(Collection $picks, string $locale): array
    {
        return $picks->map(fn (Pick $pick) => self::item($pick, $locale))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function item(Pick $pick, string $locale): array
    {
        $view = MatchMarketsPayload::userPick($pick, null, $locale);
        $match = $pick->match;
        $competition = $match?->competition;
        $league = $competition === null
            ? null
            : ($competition->localized('short_name', $locale) ?: $competition->localized('name', $locale));

        return [
            'id' => $pick->id,
            'match_id' => $pick->match_id,
            'match' => $match === null
                ? 'Матч'
                : $match->homeTeam->localized('name', $locale).' — '.$match->awayTeam->localized('name', $locale),
            'league' => $league,
            'kickoff_at' => $match?->kickoff_at?->toIso8601String(),
            'event' => $view['label'] ?? '',
            'market' => $view['market'] ?? '',
            'probability' => (int) round((float) $pick->probability_at_pick * 100),
            'status' => $pick->status->value,
            'points' => $pick->points,
        ];
    }
}
