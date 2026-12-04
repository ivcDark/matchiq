<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\Users\UpdateUserProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;

class ProfileController extends Controller
{
    /** Старый Breeze `/profile` → вкладка настроек на `/me`. */
    public function edit(): RedirectResponse
    {
        return Redirect::route('me', ['tab' => 'settings']);
    }

    /** Обновить ник/email. */
    public function update(ProfileUpdateRequest $request, UpdateUserProfile $update): RedirectResponse
    {
        $update->handle($request->user(), $request->validated());

        return Redirect::route('me', ['tab' => 'settings'])
            ->with('status', 'Данные профиля сохранены.');
    }

    /** Удалить аккаунт. */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
