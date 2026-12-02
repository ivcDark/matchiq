<?php

namespace App\Services\Picks;

use App\Models\FootballMatch;
use App\Models\Pick;
use App\Models\User;

/**
 * Снятие pick. После подтверждения прогноза снять/заменить нельзя —
 * эндпоинт оставлен, чтобы UI-обход получал ту же ошибку, что и смена исхода.
 */
class CancelPick
{
    public function handle(User $user, FootballMatch $match): void
    {
        if (! PickWindow::isOpen($match)) {
            throw PickException::closed();
        }

        $active = Pick::query()
            ->active()
            ->where('user_id', $user->id)
            ->where('match_id', $match->id)
            ->first();

        if ($active !== null) {
            throw PickException::immutable();
        }
    }
}
