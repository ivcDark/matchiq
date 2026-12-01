<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\TelescopeApplicationServiceProvider;

class TelescopeServiceProvider extends TelescopeApplicationServiceProvider
{
    public function register(): void
    {
        $this->hideSensitiveRequestDetails();

        // QueryWatcher пишет все запросы, а slow лишь помечает медленные: оставляем только медленные (порог в config/telescope.php)
        Telescope::filter(function (IncomingEntry $entry): bool {
            return $entry->type !== EntryType::QUERY || ($entry->content['slow'] ?? false) === true;
        });
    }

    /**
     * Секреты не попадают в записи ни в одном окружении.
     */
    protected function hideSensitiveRequestDetails(): void
    {
        Telescope::hideRequestParameters([
            '_token',
            'password',
            'password_confirmation',
            'current_password',
            'code',
            'state',
            'code_verifier',
            'device_id',
        ]);

        Telescope::hideRequestHeaders([
            'cookie',
            'set-cookie',
            'authorization',
            'x-csrf-token',
            'x-xsrf-token',
        ]);

        Telescope::hideResponseParameters(['_token']);
    }

    /**
     * Доступ к /telescope — только у суперадмина (users.is_superadmin). Гости и обычные пользователи получают 403.
     */
    protected function gate(): void
    {
        Gate::define('viewTelescope', function (User $user): bool {
            return $user->is_superadmin === true;
        });
    }
}
