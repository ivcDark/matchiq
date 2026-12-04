<?php

namespace App\Http\Controllers;

use App\Http\Responses\Users\UserProfileShowResponse;
use App\Services\Users\BuildUserProfile;
use Illuminate\Http\Request;

class UserProfileController extends Controller
{
    /** Публичный профиль игрока по числовому id. */
    public function show(Request $request, int $id, BuildUserProfile $build): UserProfileShowResponse
    {
        return new UserProfileShowResponse(
            $build->handle($id, $request->user(), config('matchiq.ui_locale')),
        );
    }
}
