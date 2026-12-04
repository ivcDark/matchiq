<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_edit_redirects_to_me_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/profile')
            ->assertRedirect(route('me', ['tab' => 'settings']));
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create([
            'name' => 'old_nick',
        ]);

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'old_nick',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('me', ['tab' => 'settings']));

        $user->refresh();

        $this->assertSame('old_nick', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_legacy_nick_is_kept_when_only_email_changes(): void
    {
        $user = User::factory()->create([
            'name' => 'Новичок Вася',
            'email' => 'vasya@example.com',
        ]);

        $this->actingAs($user)
            ->patch('/profile', [
                'name' => 'Новичок Вася',
                'email' => 'new@example.com',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('me', ['tab' => 'settings']));

        $this->assertSame('Новичок Вася', $user->refresh()->name);
        $this->assertSame('new@example.com', $user->email);
    }

    public function test_nick_change_requires_latin_rules(): void
    {
        $user = User::factory()->create(['name' => 'old_nick']);

        $this->actingAs($user)
            ->from(route('me', ['tab' => 'settings']))
            ->patch('/profile', [
                'name' => 'Вася',
                'email' => $user->email,
            ])
            ->assertSessionHasErrors('name');
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create(['name' => 'same_nick']);

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'same_nick',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('me', ['tab' => 'settings']));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_me_exposes_settings_flags(): void
    {
        $user = User::factory()->create(['name' => 'player_one']);

        $this->actingAs($user)
            ->get('/me')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Profile/Show')
                ->where('profile.name', 'player_one')
                ->where('profile.has_password', true)
                ->where('profile.oauth_providers', [])
                ->has('picks'));
    }

    public function test_oauth_user_without_password_can_set_password(): void
    {
        $user = User::factory()->create([
            'password' => null,
        ]);

        $this->assertFalse($user->hasPassword());

        $this->actingAs($user)
            ->from(route('me', ['tab' => 'settings']))
            ->put('/password', [
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('me', ['tab' => 'settings']));

        $this->assertTrue($user->refresh()->hasPassword());
        $this->assertTrue($user->passwordMatches('new-password'));
    }

    public function test_oauth_user_without_password_does_not_need_current_password(): void
    {
        $user = User::factory()->create(['password' => null]);

        $this->actingAs($user)
            ->from(route('me', ['tab' => 'settings']))
            ->put('/password', [
                'current_password' => 'anything',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertSessionHasNoErrors();
    }
}
