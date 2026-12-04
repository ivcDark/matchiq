<?php

namespace App\Services\Users;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Смена или первичная установка пароля (OAuth без пароля). */
final class UpdateUserPassword
{
    public function handle(User $user, string $password, ?string $currentPassword = null): User
    {
        if ($user->hasPassword()) {
            if ($currentPassword === null || $currentPassword === '' || ! $user->passwordMatches($currentPassword)) {
                throw ValidationException::withMessages([
                    'current_password' => 'Неверный текущий пароль.',
                ]);
            }
        }

        $user->forceFill([
            'password' => $password,
        ])->save();

        return $user;
    }
}
