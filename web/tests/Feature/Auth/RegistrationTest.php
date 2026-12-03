<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'gold_1',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('matches.index', absolute: false));
        $this->assertDatabaseHas('users', ['name' => 'gold_1', 'email' => 'test@example.com']);
    }

    public function test_registration_requires_matching_passwords(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'nick_ok',
            'email' => 'nick@example.com',
            'password' => 'password',
            'password_confirmation' => 'different',
        ]);

        $this->assertGuest();
        $response
            ->assertRedirect('/register')
            ->assertSessionHasErrors('password');
    }

    public function test_registration_requires_unique_nickname(): void
    {
        User::factory()->create(['name' => 'TakenNick']);

        $response = $this->from('/register')->post('/register', [
            'name' => 'TakenNick',
            'email' => 'other@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertGuest();
        $response
            ->assertRedirect('/register')
            ->assertSessionHasErrors('name');
    }

    public function test_registration_rejects_too_short_nickname_one(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => '1',
            'email' => 'one@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertGuest();
        $response
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['name' => 'Ник должен содержать не меньше 5 символов.']);
    }

    public function test_registration_rejects_too_short_nickname_ab(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'ab',
            'email' => 'ab@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertGuest();
        $response
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['name' => 'Ник должен содержать не меньше 5 символов.']);
    }

    public function test_registration_rejects_cyrillic_nickname(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'Игрок1',
            'email' => 'cyr@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertGuest();
        $response
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['name' => 'Ник может содержать только латинские буквы, цифры и нижнее подчёркивание.']);
    }

    public function test_registration_rejects_nickname_with_spaces(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'gold 1',
            'email' => 'space@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertGuest();
        $response
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['name' => 'Ник может содержать только латинские буквы, цифры и нижнее подчёркивание.']);
    }

    public function test_registration_accepts_latin_digits_underscore(): void
    {
        $response = $this->post('/register', [
            'name' => 'Gold_99',
            'email' => 'ok@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('matches.index', absolute: false));
        $this->assertDatabaseHas('users', ['name' => 'Gold_99']);
    }
}
