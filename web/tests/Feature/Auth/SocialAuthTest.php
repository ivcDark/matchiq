<?php

namespace Tests\Feature\Auth;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class SocialAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_unconfigured_yandex_redirects_with_message(): void
    {
        config([
            'services.yandex.client_id' => '',
            'services.yandex.client_secret' => '',
            'services.yandex.redirect' => '',
        ]);

        $this->get('/auth/yandex')
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Вход через Яндекс ID пока не настроен');
    }

    public function test_unconfigured_vk_redirects_with_message(): void
    {
        config([
            'services.vkid.client_id' => '',
            'services.vkid.client_secret' => '',
            'services.vkid.redirect' => '',
        ]);

        $this->get('/auth/vk')
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Вход через VK ID пока не настроен');
    }

    public function test_unknown_oauth_provider_is_not_found(): void
    {
        $this->get('/auth/google')->assertNotFound();
    }

    public function test_vk_redirect_goes_to_vk_id_with_pkce(): void
    {
        config([
            'services.vkid.client_id' => '12345',
            'services.vkid.client_secret' => 'secret',
            'services.vkid.redirect' => 'https://pickstat.ru/auth/vk/callback',
        ]);

        $response = $this->get('/auth/vk');

        $response->assertRedirectContains('https://id.vk.ru/authorize?');
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('12345', $query['client_id']);
        $this->assertSame('https://pickstat.ru/auth/vk/callback', $query['redirect_uri']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame('code', $query['response_type']);
        $this->assertArrayHasKey('state', $query);
        $this->assertArrayHasKey('code_challenge', $query);
    }

    public function test_yandex_redirect_goes_to_yandex_oauth(): void
    {
        config([
            'services.yandex.client_id' => 'ya-id',
            'services.yandex.client_secret' => 'secret',
            'services.yandex.redirect' => 'https://pickstat.ru/auth/yandex/callback',
        ]);

        $this->get('/auth/yandex')->assertRedirectContains('https://oauth.yandex.ru/authorize');
    }

    public function test_vk_callback_creates_user_and_social_account(): void
    {
        $this->configureVk();
        $this->mockSocialiteUser('vkid', '777', 'ivan@example.com', 'Иван Петров');

        $this->get('/auth/vk/callback')->assertRedirect(route('matches.index', absolute: false));

        $this->assertAuthenticated();
        $user = User::where('email', 'ivan@example.com')->firstOrFail();
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'vkid',
            'provider_id' => '777',
        ]);
    }

    public function test_vk_callback_links_to_existing_user_by_email(): void
    {
        $this->configureVk();
        $existing = User::factory()->create(['email' => 'ivan@example.com']);
        $this->mockSocialiteUser('vkid', '777', 'ivan@example.com', 'Иван Петров');

        $this->get('/auth/vk/callback')->assertRedirect();

        $this->assertAuthenticatedAs($existing);
        $this->assertSame(1, SocialAccount::where('user_id', $existing->id)->count());
        $this->assertSame(1, User::count());
    }

    public function test_yandex_callback_without_email_creates_placeholder_email(): void
    {
        config([
            'services.yandex.client_id' => 'ya-id',
            'services.yandex.client_secret' => 'secret',
            'services.yandex.redirect' => 'https://pickstat.ru/auth/yandex/callback',
        ]);
        $this->mockSocialiteUser('yandex', 'y-1', null, 'Пётр');

        $this->get('/auth/yandex/callback')->assertRedirect();

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'yandex.y-1@oauth.matchiq.local']);
    }

    public function test_vk_login_is_email_local_part_not_full_name(): void
    {
        $this->configureVk();
        $this->mockSocialiteUser('vkid', '777', 'Gold1995vov@yandex.ru', 'Иван Петров');

        $this->get('/auth/vk/callback')->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'gold1995vov@yandex.ru', 'name' => 'gold1995vov']);
    }

    public function test_yandex_login_is_email_local_part_not_full_name(): void
    {
        $this->configureYandex();
        $this->mockSocialiteUser('yandex', 'y-2', 'gold1995vov@yandex.com', 'Владимир Золотов');

        $this->get('/auth/yandex/callback')->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'gold1995vov@yandex.com', 'name' => 'gold1995vov']);
    }

    public function test_login_collision_gets_numeric_suffix(): void
    {
        $this->configureVk();
        User::factory()->create(['name' => 'gold1995vov', 'email' => 'ivan@mail.ru']);
        $this->mockSocialiteUser('vkid', '778', 'gold1995vov@example.com', 'Иван');

        $this->get('/auth/vk/callback')->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'gold1995vov@example.com', 'name' => 'gold1995vov_1']);
    }

    public function test_vk_without_email_uses_vk_id_login(): void
    {
        $this->configureVk();
        $this->mockSocialiteUser('vkid', '555', null, 'Иван Петров');

        $this->get('/auth/vk/callback')->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'vkid.555@oauth.matchiq.local', 'name' => 'vk_555']);
    }

    public function test_yandex_without_email_uses_yandex_id_login(): void
    {
        $this->configureYandex();
        $this->mockSocialiteUser('yandex', 'y-9', null, 'Пётр');

        $this->get('/auth/yandex/callback')->assertRedirect();

        // Дефис из provider id убирается, чтобы ник соответствовал [a-zA-Z0-9_].
        $this->assertDatabaseHas('users', ['name' => 'yandex_y9']);
    }

    public function test_short_email_local_part_is_padded_with_provider_id(): void
    {
        $this->configureVk();
        $this->mockSocialiteUser('vkid', '777', 'ab@example.com', 'Иван');

        $this->get('/auth/vk/callback')->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'ab@example.com', 'name' => 'ab_777']);
    }

    public function test_invalid_chars_in_local_part_are_stripped(): void
    {
        $this->configureYandex();
        $this->mockSocialiteUser('yandex', 'y42', 'gold.user+tag@yandex.ru', 'Пётр');

        $this->get('/auth/yandex/callback')->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'gold.user+tag@yandex.ru', 'name' => 'goldusertag']);
    }

    public function test_existing_user_with_blank_name_gets_normalized_local_part_on_link(): void
    {
        $this->configureVk();
        $existing = User::factory()->create(['email' => 'ivan@example.com', 'name' => '']);
        $this->mockSocialiteUser('vkid', '777', 'ivan@example.com', 'Иван Петров');

        $this->get('/auth/vk/callback')->assertRedirect();

        // «ivan» короче 5 — добиваем provider id.
        $this->assertSame('ivan_777', $existing->fresh()->name);
    }

    public function test_existing_user_name_is_not_overwritten(): void
    {
        $this->configureVk();
        $existing = User::factory()->create(['email' => 'ivan@example.com', 'name' => 'Custom']);
        $this->mockSocialiteUser('vkid', '777', 'ivan@example.com', 'Иван Петров');

        $this->get('/auth/vk/callback')->assertRedirect();

        $this->assertSame('Custom', $existing->fresh()->name);
    }

    private function configureYandex(): void
    {
        config([
            'services.yandex.client_id' => 'ya-id',
            'services.yandex.client_secret' => 'secret',
            'services.yandex.redirect' => 'https://pickstat.ru/auth/yandex/callback',
        ]);
    }

    private function configureVk(): void
    {
        config([
            'services.vkid.client_id' => '12345',
            'services.vkid.client_secret' => 'secret',
            'services.vkid.redirect' => 'https://pickstat.ru/auth/vk/callback',
        ]);
    }

    private function mockSocialiteUser(string $driver, string $id, ?string $email, string $name): void
    {
        $oauthUser = (new SocialiteUser)->map([
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'avatar' => null,
        ]);

        Socialite::shouldReceive('driver')->with($driver)->andReturn(
            \Mockery::mock(['user' => $oauthUser])
        );
    }
}
