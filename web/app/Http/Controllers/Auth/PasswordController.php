<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePasswordRequest;
use App\Services\Users\UpdateUserPassword;
use Illuminate\Http\RedirectResponse;

class PasswordController extends Controller
{
    /** Сменить пароль или задать его впервые (OAuth без пароля). */
    public function update(UpdatePasswordRequest $request, UpdateUserPassword $update): RedirectResponse
    {
        $hadPassword = $request->user()->hasPassword();

        $update->handle(
            $request->user(),
            $request->validated('password'),
            $request->validated('current_password'),
        );

        return redirect()
            ->route('me', ['tab' => 'settings'])
            ->with('status', $hadPassword ? 'Пароль обновлён.' : 'Пароль задан.');
    }
}
