<?php

namespace App\Support\Socialite;

use Illuminate\Support\Arr;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User;

/**
 * VK ID (id.vk.ru): OAuth 2.1 + PKCE. Приложение «Web» из кабинета VK ID.
 */
class VkIdProvider extends AbstractProvider
{
    protected $usesPKCE = true;

    protected $scopes = ['vkid.personal_info', 'email'];

    protected $scopeSeparator = ' ';

    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase('https://id.vk.ru/authorize', $state);
    }

    protected function getTokenUrl(): string
    {
        return 'https://id.vk.ru/oauth2/auth';
    }

    public function user()
    {
        if ($this->user) {
            return $this->user;
        }

        if ($this->hasInvalidState()) {
            throw new InvalidStateException;
        }

        $response = $this->getAccessTokenResponse($this->getCode());

        $user = $this->getUserByToken(Arr::get($response, 'access_token'));

        return $this->userInstance($response, $user);
    }

    protected function getTokenFields($code): array
    {
        return [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'code_verifier' => $this->request->session()->pull('code_verifier'),
            'client_id' => $this->clientId,
            'device_id' => (string) $this->request->input('device_id'),
            'redirect_uri' => $this->redirectUrl,
            'state' => (string) $this->request->input('state'),
        ];
    }

    protected function getUserByToken($token): array
    {
        $response = $this->getHttpClient()->post('https://id.vk.ru/oauth2/user_info', [
            'headers' => ['Accept' => 'application/json'],
            'form_params' => [
                'client_id' => $this->clientId,
                'access_token' => $token,
            ],
        ]);

        $data = json_decode((string) $response->getBody(), true);

        return is_array($data['user'] ?? null) ? $data['user'] : [];
    }

    protected function mapUserToObject(array $user): User
    {
        $name = trim(($user['first_name'] ?? '').' '.($user['last_name'] ?? ''));

        return (new User)->setRaw($user)->map([
            'id' => isset($user['user_id']) ? (string) $user['user_id'] : null,
            'nickname' => null,
            'name' => $name !== '' ? $name : null,
            'email' => $user['email'] ?? null,
            'avatar' => $user['avatar'] ?? null,
        ]);
    }
}
