<?php

namespace App\Support;

/**
 * Правила ника для рейтинга: латиница, цифры, `_`; минимум 5 символов.
 * Существующие аккаунты с другими никами не трогаем — правила только для новых регистраций/OAuth.
 */
final class Nickname
{
    public const MIN_LENGTH = 5;

    public const MAX_LENGTH = 40;

    /** HTML pattern / hint: латиница, цифры, подчёркивание. */
    public const CHAR_CLASS = 'a-zA-Z0-9_';

    public const REGEX = '/^[a-zA-Z0-9_]+$/';

    /**
     * Правила валидации поля name (без unique — его добавляет Form Request).
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return [
            'required',
            'string',
            'min:'.self::MIN_LENGTH,
            'max:'.self::MAX_LENGTH,
            'regex:'.self::REGEX,
        ];
    }

    /** Оставляет только допустимые символы. */
    public static function sanitize(string $value): string
    {
        return preg_replace('/[^'.self::CHAR_CLASS.']/', '', $value) ?? '';
    }

    /**
     * Нормализует базу логина из OAuth (local-part email или provider_id),
     * чтобы новый ник соблюдал min/charset без массовой миграции старых.
     */
    public static function normalizeOAuthBase(string $candidate, string $providerId): string
    {
        $base = self::sanitize($candidate);
        $safeId = self::sanitize($providerId);

        if ($safeId === '') {
            $safeId = 'user';
        }

        if ($base === '') {
            $base = 'user_'.$safeId;
        }

        if (strlen($base) < self::MIN_LENGTH) {
            $base .= '_'.$safeId;
        }

        if (strlen($base) < self::MIN_LENGTH) {
            $base = str_pad($base, self::MIN_LENGTH, '0');
        }

        if (strlen($base) > self::MAX_LENGTH) {
            $base = substr($base, 0, self::MAX_LENGTH);
        }

        return $base;
    }
}
