<?php

namespace App\Services\Users;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class SyncSuperadmins
{
    /**
     * Выставляет is_superadmin для пользователей из config('access.superadmin_emails'). Идемпотентно.
     *
     * @return int сколько пользователей получили флаг в этом вызове
     */
    public function handle(): int
    {
        $emails = config('access.superadmin_emails', []);

        if ($emails === []) {
            return 0;
        }

        return User::query()
            ->whereIn(DB::raw('lower(email)'), $emails)
            ->where('is_superadmin', false)
            ->update(['is_superadmin' => true]);
    }
}
