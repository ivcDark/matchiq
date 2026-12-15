<?php

/*
 * Расписание регулярных ingest-прогонов (php artisan schedule:work). Всё настраивается через env.
 * Интервалы «every_minutes»: 0 — задача выключена; < 60 — каждые N минут; кратно 60 — каждые N/60 часов.
 */

$int = fn (string $key, int $default): int => ($v = env($key)) === null || $v === '' ? $default : (int) $v;
$str = fn (string $key, string $default): string => ($v = env($key)) === null || $v === '' ? $default : (string) $v;

return [
    'schedule' => [
        'enabled' => filter_var(env('INGEST_SCHEDULE_ENABLED', true), FILTER_VALIDATE_BOOL),

        // Override: slug'и соревнований через запятую. Пусто — все с competitions.ingest_enabled = true и внешним id SStats
        // (флаг ingest_enabled не зависит от витринного competitions.status).
        'competitions' => array_values(array_filter(array_map('trim', explode(',', (string) env('INGEST_COMPETITIONS', ''))))),

        // Расписание и результаты: короткое окно вокруг сегодняшней даты (часовой пояс приложения, Москва), часто.
        'fixtures' => [
            'every_minutes' => $int('INGEST_FIXTURES_EVERY_MINUTES', 10),
            'days_back' => $int('INGEST_FIXTURES_DAYS_BACK', 2),
            'days_forward' => $int('INGEST_FIXTURES_DAYS_FORWARD', 2),
        ],

        // Весь текущий сезон без окна: подхватывает переносы матчей и новые туры. Раз в сутки.
        'fixtures_full' => [
            'daily_at' => $str('INGEST_FIXTURES_FULL_DAILY_AT', '03:30'),
        ],

        // Составы, события и статистика матчей, по которым деталей ещё нет (свежие первыми).
        'details_missing' => [
            'every_minutes' => $int('INGEST_DETAILS_MISSING_EVERY_MINUTES', 15),
            'limit' => $int('INGEST_DETAILS_MISSING_LIMIT', 10),
        ],

        // Повторная загрузка недавно завершённых матчей (поздние поправки статистики).
        'details_recent' => [
            'every_minutes' => $int('INGEST_DETAILS_RECENT_EVERY_MINUTES', 60),
            'days_back' => $int('INGEST_DETAILS_RECENT_DAYS_BACK', 1),
            'limit' => $int('INGEST_DETAILS_RECENT_LIMIT', 10),
            // Сдвиг старта (минута часа): 10 → :10 — мимо details_missing (:00, :15, ...) и details_live (:05, :20, ...).
            'offset_minutes' => $int('INGEST_DETAILS_RECENT_OFFSET_MINUTES', 10),
        ],

        // Статистика, события и составы идущих сейчас матчей (status = live, их статус обновляет fixtures каждые 10 мин).
        // max_age_hours — страховка от матчей, «застрявших» в live: старше этого срока от начала не берутся.
        'details_live' => [
            'every_minutes' => $int('INGEST_DETAILS_LIVE_EVERY_MINUTES', 15),
            'limit' => $int('INGEST_DETAILS_LIVE_LIMIT', 20),
            // Сдвиг старта (минуты): 5 → :05, :20, :35, :50 — не совпадает с details_missing (:00, :15, ...), иначе
            // второй sync_match_details по соревнованию в ту же минуту пропускается («уже выполняется»).
            'offset_minutes' => $int('INGEST_DETAILS_LIVE_OFFSET_MINUTES', 5),
            'max_age_hours' => $int('INGEST_DETAILS_LIVE_MAX_AGE_HOURS', 6),
        ],

        // Справочники и структура сезона — не чаще раза в сутки.
        // catalog: по умолчанию лиги включённых соревнований (--league-id); country/league — override-фильтры из env.
        'catalog' => [
            'daily_at' => $str('INGEST_CATALOG_DAILY_AT', '04:00'),
            'country' => $str('INGEST_CATALOG_COUNTRY', ''),
            'league' => $str('INGEST_CATALOG_LEAGUE', ''),
        ],
        'structure' => [
            'daily_at' => $str('INGEST_STRUCTURE_DAILY_AT', '04:10'),
        ],

        // Составы клубов (/Ls/Players по команде): по запросу на клуб, поэтому раз в сутки. По умолчанию — включённые
        // соревнования (ingest_enabled), команды с teams.ingest_enabled. INGEST_SQUADS_COMPETITIONS — override (slug'и через запятую).
        'squads' => [
            'daily_at' => $str('INGEST_SQUADS_DAILY_AT', '04:20'),
            'competitions' => array_values(array_filter(array_map('trim', explode(',', $str('INGEST_SQUADS_COMPETITIONS', ''))))),
        ],

        'reap_stuck' => [
            'every_minutes' => $int('INGEST_REAP_EVERY_MINUTES', 10),
        ],

        // Мониторинг ingest (ingest:health): heartbeat воркера, consumer и DLQ в RabbitMQ, свежесть sync_fixtures.
        // Сдвиг +2 минуты (:02, :07, ...), чтобы не нагружать сервер в минуты запуска fixtures (:00, :10, ...).
        'health' => [
            'every_minutes' => $int('INGEST_HEALTH_EVERY_MINUTES', 5),
            'offset_minutes' => $int('INGEST_HEALTH_OFFSET_MINUTES', 2),
            'heartbeat_stale_seconds' => $int('INGEST_HEALTH_STALE_SECONDS', 120),
            'fixtures_stale_minutes' => $int('INGEST_HEALTH_FIXTURES_STALE_MINUTES', 60),
            'results_backlog_limit' => $int('INGEST_HEALTH_RESULTS_BACKLOG_LIMIT', 1000),
        ],
    ],
];
