<?php

namespace App\Services\Users;

use App\Domains\Rating\LeaderboardRanking;
use App\Enums\MarketCategory;
use App\Enums\PickStatus;
use App\Http\Responses\Matches\MatchMarketsPayload;
use App\Http\Responses\Users\UserPicksPayload;
use App\Models\Pick;
use App\Models\User;
use App\Repositories\LeaderboardRepository;
use App\Repositories\PickRepository;
use App\Support\MockLeaderboard;
use App\Support\MockUserProfile;
use App\Support\RatingRules;
use App\Support\RatingSeason;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Публичный профиль `/users/{id}`: живые данные для реальных users, моки для mock-id. */
final class BuildUserProfile
{
    private const CATEGORY_LABELS = [
        'results' => 'Исходы',
        'totals' => 'Тоталы',
        'goals' => 'Голы',
        'handicap' => 'Фора',
        'corners' => 'Угловые',
        'yellows' => 'ЖК',
        'reds' => 'КК',
    ];

    public function __construct(
        private readonly LeaderboardRepository $leaderboard,
        private readonly PickRepository $picks,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(int $id, ?User $viewer, string $locale): array
    {
        if (MockLeaderboard::isMockId($id)) {
            $nick = MockLeaderboard::nickById($id);
            abort_if($nick === null, 404);

            return MockUserProfile::build($id, $nick, null, false) + ['picks' => []];
        }

        $user = User::query()->find($id);
        abort_if($user === null, 404);

        $season = RatingSeason::forDate();
        $allPicks = $this->picks->activeHistoryForUser($user->id, limit: 500);
        $ratings = [];
        $allTime = null;

        foreach (MockLeaderboard::periods($season) as $period) {
            $entry = $this->ratingEntry($user->id, $period['id'], $season);
            $ratings[] = [
                'id' => $period['id'],
                'label' => $period['label'],
                'caption' => $period['caption'] ?? null,
                'rank' => $entry['rank'],
                'points' => $entry['points'],
                'picks' => $entry['picks'],
                'correct' => $entry['correct'],
                'accuracy' => $entry['accuracy'],
            ];
            if ($period['id'] === 'all_time') {
                $allTime = $entry;
            }
        }

        $registeredAt = $user->created_at->copy()->locale('ru');

        return [
            'profile' => [
                'id' => $user->id,
                'nick' => $user->name,
                'registered_at' => $user->created_at->toDateString(),
                'registered_label' => $registeredAt->translatedFormat('j F Y'),
                'is_me' => $viewer?->is($user) ?? false,
                'rank' => $allTime['rank'],
                'points' => $allTime['points'],
                'total_players' => $allTime['total_players'],
            ],
            'season' => $season->toArray(),
            'ratings' => $ratings,
            'championships' => $this->championships($allPicks, $locale),
            'bestPick' => $this->bestPick($allPicks, $locale),
            'frequentEvents' => $this->frequentEvents($allPicks, $locale),
            'picks' => UserPicksPayload::list(
                $allPicks->take(PickRepository::ME_HISTORY_LIMIT)->values(),
                $locale,
            ),
        ];
    }

    /**
     * @return array{rank: int|null, points: int, picks: int, correct: int, accuracy: int|null, total_players: int}
     */
    private function ratingEntry(int $userId, string $period, RatingSeason $season): array
    {
        [$from, $to] = $this->window($period, $season);
        $aggregates = $this->leaderboard->aggregates($from, $to);

        $rows = $aggregates->map(fn ($a) => [
            'id' => $a->user_id,
            'points' => $a->points,
            'picks' => $a->picks,
            'correct' => $a->correct,
            'lost' => $a->lost,
            'pending' => $a->pending,
        ])->values()->all();

        $ranked = LeaderboardRanking::rank($rows);
        $totalPlayers = count($ranked);
        $mine = collect($ranked)->firstWhere('id', $userId);

        if ($mine === null) {
            return [
                'rank' => null,
                'points' => 0,
                'picks' => 0,
                'correct' => 0,
                'accuracy' => null,
                'total_players' => $totalPlayers,
            ];
        }

        $settled = $mine['correct'] + $mine['lost'];

        return [
            'rank' => $mine['rank'],
            'points' => $mine['points'],
            'picks' => $mine['picks'],
            'correct' => $mine['correct'],
            'accuracy' => $settled > 0 ? (int) round($mine['correct'] / $settled * 100) : null,
            'total_players' => $totalPlayers,
        ];
    }

    /**
     * @param  Collection<int, Pick>  $picks
     * @return list<array<string, mixed>>
     */
    private function championships(Collection $picks, string $locale): array
    {
        if ($picks->isEmpty()) {
            return [];
        }

        $groups = $picks->groupBy(fn (Pick $pick) => $pick->match?->competition_id ?? 0);
        $total = $picks->count();
        $rows = [];

        foreach ($groups as $competitionId => $group) {
            $competition = $group->first()?->match?->competition;
            $name = $competition === null
                ? 'Другое'
                : ($competition->localized('short_name', $locale) ?: $competition->localized('name', $locale));

            $count = $group->count();
            $rows[] = [
                'id' => (string) $competitionId,
                'name' => $name,
                'picks' => $count,
                'share' => $total > 0 ? (int) round($count / $total * 100) : 0,
            ];
        }

        usort($rows, fn (array $a, array $b) => $b['picks'] <=> $a['picks']);

        return $rows;
    }

    /**
     * @param  Collection<int, Pick>  $picks
     * @return array<string, mixed>|null
     */
    private function bestPick(Collection $picks, string $locale): ?array
    {
        $won = $picks
            ->filter(fn (Pick $pick) => $pick->status === PickStatus::Won)
            ->sortByDesc(fn (Pick $pick) => [$pick->points, $pick->picked_at?->timestamp ?? 0])
            ->first();

        if ($won === null) {
            return null;
        }

        $item = UserPicksPayload::item($won, $locale);
        $probability = $item['probability'];
        $kickoff = $won->match?->kickoff_at;

        return [
            'match_id' => $item['match_id'],
            'match' => $item['match'],
            'league' => $item['league'] ?? '',
            'market' => $item['market'],
            'event' => $item['event'],
            'date_label' => $kickoff?->copy()->locale('ru')->translatedFormat('j F Y') ?? '',
            'probability' => $probability,
            'odds' => $probability > 0 ? round(100 / $probability, 2) : 0.0,
            'points' => $won->points > 0 ? $won->points : RatingRules::points($probability),
        ];
    }

    /**
     * @param  Collection<int, Pick>  $picks
     * @return list<array<string, mixed>>
     */
    private function frequentEvents(Collection $picks, string $locale): array
    {
        $order = array_keys(self::CATEGORY_LABELS);
        $byCategory = [];

        foreach ($picks as $pick) {
            $type = $pick->marketType;
            if ($type === null) {
                continue;
            }

            $category = $type->category instanceof MarketCategory
                ? $type->category->value
                : (string) $type->category;

            $view = MatchMarketsPayload::userPick($pick, null, $locale);
            $name = $view['label'] ?? $pick->outcome_key;
            $key = $category.'|'.$name;

            $byCategory[$category][$key] ??= [
                'name' => $name,
                'count' => 0,
                'won' => 0,
                'settled' => 0,
            ];
            $byCategory[$category][$key]['count']++;
            if ($pick->status === PickStatus::Won || $pick->status === PickStatus::Lost) {
                $byCategory[$category][$key]['settled']++;
                if ($pick->status === PickStatus::Won) {
                    $byCategory[$category][$key]['won']++;
                }
            }
        }

        $result = [];
        foreach ($order as $category) {
            if (! isset($byCategory[$category])) {
                continue;
            }

            $items = [];
            foreach ($byCategory[$category] as $row) {
                $items[] = [
                    'name' => $row['name'],
                    'count' => $row['count'],
                    'accuracy' => $row['settled'] > 0
                        ? (int) round($row['won'] / $row['settled'] * 100)
                        : 0,
                ];
            }
            usort($items, fn (array $a, array $b) => $b['count'] <=> $a['count']);

            $result[] = [
                'id' => $category,
                'label' => self::CATEGORY_LABELS[$category],
                'total' => array_sum(array_column($items, 'count')),
                'items' => array_slice($items, 0, 5),
            ];
        }

        return $result;
    }

    /** @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null} */
    private function window(string $period, RatingSeason $season): array
    {
        $now = CarbonImmutable::now();

        return match ($period) {
            'week' => [$now->startOfWeek(), null],
            'month' => [$now->startOfMonth(), null],
            'season' => [$season->start, $season->end],
            default => [null, null],
        };
    }
}
