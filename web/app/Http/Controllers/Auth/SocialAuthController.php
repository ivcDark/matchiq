<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Nickname;
use App\Support\OAuthProviders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class SocialAuthController extends Controller
{
    public function redirect(string $provider): RedirectResponse
    {
        $driver = $this->resolveDriver($provider);

        if ($driver === null) {
            abort(404);
        }

        if (! OAuthProviders::isConfigured($driver)) {
            return redirect()
                ->route('login')
                ->with('status', 'Вход через '.OAuthProviders::label($driver).' пока не настроен');
        }

        try {
            return Socialite::driver($driver)->redirect();
        } catch (Throwable) {
            return redirect()
                ->route('login')
                ->with('status', 'Вход через '.OAuthProviders::label($driver).' пока не настроен');
        }
    }

    public function callback(string $provider): RedirectResponse
    {
        $driver = $this->resolveDriver($provider);

        if ($driver === null) {
            abort(404);
        }

        if (! OAuthProviders::isConfigured($driver)) {
            return redirect()
                ->route('login')
                ->with('status', 'Вход через '.OAuthProviders::label($driver).' пока не настроен');
        }

        try {
            $oauthUser = Socialite::driver($driver)->user();
        } catch (Throwable) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Не удалось войти через '.OAuthProviders::label($driver).'. Попробуйте ещё раз.']);
        }

        $providerId = (string) $oauthUser->getId();
        $email = $oauthUser->getEmail();
        $avatar = $oauthUser->getAvatar();

        $account = SocialAccount::query()
            ->where('provider', $driver)
            ->where('provider_id', $providerId)
            ->first();

        if ($account) {
            $this->fillBlankName($account->user, $email, $driver, $providerId);
            Auth::login($account->user, remember: true);

            return redirect()->intended(route('matches.index', absolute: false));
        }

        $user = DB::transaction(function () use ($driver, $providerId, $email, $avatar) {
            $user = null;

            if (is_string($email) && $email !== '') {
                $user = User::query()->where('email', Str::lower($email))->first();
            }

            if (! $user) {
                // OAuth-only: без локального пароля (задать можно в /me → Настройки).
                $user = User::create([
                    'name' => $this->uniqueLogin($this->loginBase($email, $driver, $providerId)),
                    'email' => $this->resolveEmail($email, $driver, $providerId),
                    'password' => null,
                ]);
            }

            $this->fillBlankName($user, $email, $driver, $providerId);

            SocialAccount::create([
                'user_id' => $user->id,
                'provider' => $driver,
                'provider_id' => $providerId,
                'avatar' => is_string($avatar) ? $avatar : null,
            ]);

            return $user;
        });

        Auth::login($user, remember: true);

        return redirect()->intended(route('matches.index', absolute: false));
    }

    private function resolveDriver(string $provider): ?string
    {
        return match ($provider) {
            'yandex' => OAuthProviders::YANDEX,
            'vk' => OAuthProviders::VK,
            default => null,
        };
    }

    private function resolveEmail(?string $email, string $provider, string $providerId): string
    {
        if (is_string($email) && $email !== '') {
            return Str::lower($email);
        }

        return $provider.'.'.$providerId.'@oauth.matchiq.local';
    }

    /**
     * Логин = часть email до «@» (нормализованная); без email — vk_{id} / yandex_{id}.
     * ФИО провайдера не используем. Короткие/«грязные» local-part доводим до правил Nickname.
     */
    private function loginBase(?string $email, string $driver, string $providerId): string
    {
        $candidate = '';

        if (is_string($email) && str_contains($email, '@')) {
            $candidate = trim(Str::before(Str::lower($email), '@'));
        }

        if ($candidate === '' || Nickname::sanitize($candidate) === '') {
            $prefix = $driver === OAuthProviders::VK ? 'vk' : Nickname::sanitize($driver);
            if ($prefix === '') {
                $prefix = 'user';
            }
            $candidate = $prefix.'_'.$providerId;
        }

        return Nickname::normalizeOAuthBase($candidate, $providerId);
    }

    private function fillBlankName(User $user, ?string $email, string $driver, string $providerId): void
    {
        if (trim((string) $user->name) !== '') {
            return;
        }

        $user->forceFill(['name' => $this->uniqueLogin($this->loginBase($email, $driver, $providerId))])->save();
    }

    private function uniqueLogin(string $base): string
    {
        $clean = Nickname::sanitize($base);
        if ($clean === '' || strlen($clean) < Nickname::MIN_LENGTH) {
            $clean = Nickname::normalizeOAuthBase($base, 'user');
        }
        $clean = substr($clean, 0, Nickname::MAX_LENGTH);
        $candidate = $clean;
        $i = 1;

        while (User::query()->where('name', $candidate)->exists()) {
            $suffix = '_'.$i;
            $candidate = substr($clean, 0, Nickname::MAX_LENGTH - strlen($suffix)).$suffix;
            $i++;
        }

        return $candidate;
    }
}
