<?php

namespace App\Services\Users;

use App\Http\Responses\Matches\MatchMarketsPayload;
use App\Models\User;
use App\Repositories\PickRepository;

/** Сборка props личной страницы `/me`: сводка + история picks. */
final class BuildMeShow
{
    public function __construct(private readonly PickRepository $picks) {}

    /**
     * @return array{profile: array<string, mixed>, picks: list<array<string, mixed>>}
     */
    public function handle(User $user, string $locale): array
    {
        $user->loadMissing('socialAccounts');
        $history = $this->picks->activeHistoryForUser($user->id, PickRepository::ME_HISTORY_LIMIT);

        return [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'points' => $this->picks->pointsSumForUser($user->id),
                'has_password' => $user->hasPassword(),
                'oauth_providers' => $user->socialAccounts
                    ->pluck('provider')
                    ->map(fn (string $provider) => match ($provider) {
                        'yandex' => 'Яндекс ID',
                        'vkid' => 'VK ID',
                        default => $provider,
                    })
                    ->unique()
                    ->values()
                    ->all(),
            ],
            'picks' => $history->map(function ($pick) use ($locale) {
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
                    'event' => $view['label'],
                    'market' => $view['market'],
                    'probability' => (int) round((float) $pick->probability_at_pick * 100),
                    'status' => $pick->status->value,
                    'points' => $pick->points,
                ];
            })->values()->all(),
        ];
    }
}
