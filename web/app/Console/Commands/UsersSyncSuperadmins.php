<?php

namespace App\Console\Commands;

use App\Services\Users\SyncSuperadmins;
use Illuminate\Console\Command;

class UsersSyncSuperadmins extends Command
{
    protected $signature = 'users:sync-superadmins';

    protected $description = 'Выставить is_superadmin существующим пользователям из SUPERADMIN_EMAILS (идемпотентно)';

    public function handle(SyncSuperadmins $sync): int
    {
        $this->info('Новых суперадминов: '.$sync->handle());

        return self::SUCCESS;
    }
}
