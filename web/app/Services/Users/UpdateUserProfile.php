<?php

namespace App\Services\Users;

use App\Models\User;

/** Обновление email/ника владельца аккаунта. */
final class UpdateUserProfile
{
    /**
     * @param  array{name: string, email: string}  $data
     */
    public function handle(User $user, array $data): User
    {
        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return $user;
    }
}
