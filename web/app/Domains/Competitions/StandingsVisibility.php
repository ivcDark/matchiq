<?php

namespace App\Domains\Competitions;

use App\Models\Competition;

/**
 * Нужна ли витринная турнирная таблица у соревнования.
 * Плей-офф-кубки без кругового/группового этапа дают мусорную «таблицу» из сыгранных пар — скрываем.
 * Позже админский чекбокс пишет в `competitions.show_standings` и перекрывает список.
 */
final class StandingsVisibility
{
    /** Кубки только на вылет (без настоящей таблицы). */
    public const KNOCKOUT_ONLY_SLUGS = [
        'fa-cup',
        'dfb-pokal',
        'coppa-italia',
        'copa-del-rey',
        'coupe-de-france',
    ];

    public static function visible(?Competition $competition): bool
    {
        if ($competition === null) {
            return false;
        }

        if ($competition->show_standings !== null) {
            return (bool) $competition->show_standings;
        }

        return ! in_array($competition->slug, self::KNOCKOUT_ONLY_SLUGS, true);
    }
}
