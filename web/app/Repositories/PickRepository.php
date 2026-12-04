<?php

namespace App\Repositories;

use App\Enums\PickStatus;
use App\Models\Pick;
use Illuminate\Support\Collection;

/** Чтение picks для страницы матча и профиля (запись — в Services/Picks). */
class PickRepository
{
    public const ME_HISTORY_LIMIT = 50;

    public function activeFor(int $userId, int $matchId): ?Pick
    {
        return Pick::query()
            ->with('marketType.outcomes')
            ->active()
            ->where('user_id', $userId)
            ->where('match_id', $matchId)
            ->first();
    }

    /**
     * Действующие прогнозы пользователя для списка матчей, ключ — match_id.
     *
     * @param  list<int>  $matchIds
     * @return Collection<int, Pick>
     */
    public function activeForMatches(int $userId, array $matchIds): Collection
    {
        if ($matchIds === []) {
            return new Collection;
        }

        return Pick::query()
            ->with('marketType.outcomes')
            ->active()
            ->where('user_id', $userId)
            ->whereIn('match_id', $matchIds)
            ->get()
            ->keyBy('match_id');
    }

    /**
     * Сколько действующих picks на каждое событие матча: ключ "marketTypeId|line|outcomeKey".
     *
     * @return array<string, int>
     */
    public function popularity(int $matchId): array
    {
        $rows = Pick::query()
            ->active()
            ->where('match_id', $matchId)
            ->where('status', '!=', PickStatus::Void)
            ->selectRaw('market_type_id, line, outcome_key, count(*) as total')
            ->groupBy('market_type_id', 'line', 'outcome_key')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[self::key($row->market_type_id, $row->line === null ? null : (float) $row->line, $row->outcome_key)] = (int) $row->total;
        }

        return $counts;
    }

    /**
     * Пакетная популярность событий для списка матчей.
     *
     * @param  list<int>  $matchIds
     * @return array<int, array<string, int>>
     */
    public function popularityForMatches(array $matchIds): array
    {
        if ($matchIds === []) {
            return [];
        }

        $rows = Pick::query()
            ->active()
            ->whereIn('match_id', $matchIds)
            ->where('status', '!=', PickStatus::Void)
            ->selectRaw('match_id, market_type_id, line, outcome_key, count(*) as total')
            ->groupBy('match_id', 'market_type_id', 'line', 'outcome_key')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->match_id][self::key(
                (int) $row->market_type_id,
                $row->line === null ? null : (float) $row->line,
                (string) $row->outcome_key,
            )] = (int) $row->total;
        }

        return $counts;
    }

    public static function key(int $marketTypeId, ?float $line, string $outcomeKey): string
    {
        return $marketTypeId.'|'.($line === null ? '' : number_format($line, 2, '.', '')).'|'.$outcomeKey;
    }

    /** История picks пользователя для `/me` и `/users/{id}` (без void), новые сверху. */
    public function activeHistoryForUser(int $userId, int $limit = self::ME_HISTORY_LIMIT): Collection
    {
        return Pick::query()
            ->with(['match.homeTeam', 'match.awayTeam', 'match.competition', 'marketType.outcomes'])
            ->active()
            ->where('user_id', $userId)
            ->where('status', '!=', PickStatus::Void)
            ->latest('picked_at')
            ->limit($limit)
            ->get();
    }

    public function pointsSumForUser(int $userId): int
    {
        return (int) Pick::query()
            ->active()
            ->where('user_id', $userId)
            ->sum('points');
    }
}
