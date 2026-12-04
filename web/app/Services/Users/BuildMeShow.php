<?php

namespace App\Services\Users;

use App\Http\Responses\Users\UserPicksPayload;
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
            'picks' => UserPicksPayload::list($history, $locale),
        ];
    }
}
