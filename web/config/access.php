<?php

return [

    /*
    | Email'ы суперадминов (через запятую в env). Флаг users.is_superadmin выставляется миграцией
    | и командой users:sync-superadmins только для уже существующих пользователей: при регистрации он
    | не выдаётся автоматически, иначе любой мог бы занять чужой email.
    */
    'superadmin_emails' => array_values(array_filter(array_map(
        fn (string $email) => mb_strtolower(trim($email)),
        explode(',', (string) env('SUPERADMIN_EMAILS', 'gold1995vov@yandex.ru,gold1995vov@yandex.com')),
    ))),

];
