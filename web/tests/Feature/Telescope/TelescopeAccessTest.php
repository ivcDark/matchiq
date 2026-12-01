<?php

namespace Tests\Feature\Telescope;

use App\Models\User;
use App\Services\Users\SyncSuperadmins;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TelescopeAccessTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = require __DIR__.'/../../../bootstrap/app.php';

        // phpunit.xml отключает Telescope; роуты регистрируются при boot, поэтому включаем до регистрации провайдеров
        $app->beforeBootstrapping(RegisterProviders::class, function () use ($app): void {
            $app['config']->set('telescope.enabled', true);
        });

        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        return $app;
    }

    public function test_guest_gets_403(): void
    {
        $this->get('/telescope')->assertForbidden();
    }

    public function test_regular_user_gets_403(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/telescope')->assertForbidden();
    }

    public function test_superadmin_can_open_telescope(): void
    {
        $user = User::factory()->create(['is_superadmin' => true]);

        $this->actingAs($user)->get('/telescope')->assertOk();
    }

    public function test_telescope_api_is_closed_for_regular_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/telescope/telescope-api/requests')->assertForbidden();
    }

    public function test_sync_grants_flag_to_configured_emails_idempotently(): void
    {
        config(['access.superadmin_emails' => ['boss@example.com']]);
        $boss = User::factory()->create(['email' => 'Boss@Example.com']);
        $other = User::factory()->create();

        $this->assertSame(1, app(SyncSuperadmins::class)->handle());
        $this->assertSame(0, app(SyncSuperadmins::class)->handle());

        $this->assertTrue($boss->fresh()->is_superadmin);
        $this->assertFalse($other->fresh()->is_superadmin);
    }

    public function test_registration_does_not_grant_superadmin_even_for_listed_email(): void
    {
        config(['access.superadmin_emails' => ['boss@example.com']]);

        $this->post('/register', [
            'name' => 'Boss',
            'email' => 'boss@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertFalse(User::where('email', 'boss@example.com')->firstOrFail()->is_superadmin);
    }

    public function test_only_slow_queries_are_recorded(): void
    {
        $filter = fn (array $content) => \Laravel\Telescope\Telescope::$filterUsing[0](
            \Laravel\Telescope\IncomingEntry::make($content)->type(\Laravel\Telescope\EntryType::QUERY)
        );

        $this->assertFalse($filter(['slow' => false, 'sql' => 'select 1']));
        $this->assertTrue($filter(['slow' => true, 'sql' => 'select 1']));
    }
}
