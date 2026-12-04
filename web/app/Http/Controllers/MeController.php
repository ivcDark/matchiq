<?php

namespace App\Http\Controllers;

use App\Http\Responses\Profile\MeShowResponse;
use App\Services\Users\BuildMeShow;
use Illuminate\Http\Request;

class MeController extends Controller
{
    /** Личная страница: мои ставки и настройки аккаунта. */
    public function show(Request $request, BuildMeShow $build): MeShowResponse
    {
        $payload = $build->handle($request->user(), config('matchiq.ui_locale'));

        return new MeShowResponse(
            $payload['profile'],
            $payload['picks'],
            $request->session()->get('status'),
        );
    }
}
