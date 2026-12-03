<?php

namespace App\Http\Responses\Matches;

use App\Enums\ExternalEntityType;
use App\Enums\SourceProviderCode;
use App\Models\ExternalId;
use App\Models\FootballMatch;
use App\Repositories\SourceProviderRepository;

/**
 * Id сущностей матча для суперадмина: наша БД + sstats (числовой /Games) + flashscore + pari из `external_ids`.
 */
final class MatchSourceIdsPayload
{
    /**
     * @return array{
     *     tournament: array{db: int, sstats: ?string, flashscore: ?string, pari: ?string},
     *     match: array{db: int, sstats: ?string, flashscore: ?string, pari: ?string},
     *     home: array{db: int, sstats: ?string, flashscore: ?string, pari: ?string},
     *     away: array{db: int, sstats: ?string, flashscore: ?string, pari: ?string}
     * }
     */
    public static function make(FootballMatch $match, SourceProviderRepository $providers): array
    {
        $providerMap = self::providerIds($providers);
        $slots = [
            'tournament' => [ExternalEntityType::Competition, $match->competition_id],
            'match' => [ExternalEntityType::Match, $match->id],
            'home' => [ExternalEntityType::Team, $match->home_team_id],
            'away' => [ExternalEntityType::Team, $match->away_team_id],
        ];

        $lookup = self::lookup($providerMap, $slots);

        $out = [];
        foreach ($slots as $key => [$type, $dbId]) {
            $out[$key] = [
                'db' => $dbId,
                'sstats' => $lookup[$type->value][$dbId]['sstats'] ?? null,
                'flashscore' => $lookup[$type->value][$dbId]['flashscore'] ?? null,
                'pari' => $lookup[$type->value][$dbId]['pari'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * Код UI → id провайдера. `sstats` в плашке = числовой id основного API (`sstats_api`).
     *
     * @return array{sstats: ?int, flashscore: ?int, pari: ?int}
     */
    private static function providerIds(SourceProviderRepository $providers): array
    {
        return [
            'sstats' => $providers->findByCode(SourceProviderCode::SstatsApi->value)?->id,
            'flashscore' => $providers->findByCode(SourceProviderCode::Flashscore->value)?->id,
            'pari' => $providers->findByCode(SourceProviderCode::Pari->value)?->id,
        ];
    }

    /**
     * @param  array{sstats: ?int, flashscore: ?int, pari: ?int}  $providerMap
     * @param  array<string, array{0: ExternalEntityType, 1: int}>  $slots
     * @return array<string, array<int, array{sstats: ?string, flashscore: ?string, pari: ?string}>>
     */
    private static function lookup(array $providerMap, array $slots): array
    {
        $providerIds = array_values(array_filter($providerMap));
        if ($providerIds === []) {
            return [];
        }

        $rows = ExternalId::query()
            ->whereIn('source_provider_id', $providerIds)
            ->where(function ($q) use ($slots) {
                foreach ($slots as [$type, $entityId]) {
                    $q->orWhere(function ($inner) use ($type, $entityId) {
                        $inner->where('entity_type', $type->value)->where('entity_id', $entityId);
                    });
                }
            })
            ->get(['source_provider_id', 'entity_type', 'entity_id', 'external_id']);

        $byProviderKey = array_flip(array_filter($providerMap));
        $lookup = [];
        foreach ($rows as $row) {
            $source = $byProviderKey[(int) $row->source_provider_id] ?? null;
            if ($source === null) {
                continue;
            }
            $lookup[$row->entity_type][(int) $row->entity_id][$source] = (string) $row->external_id;
        }

        return $lookup;
    }
}
