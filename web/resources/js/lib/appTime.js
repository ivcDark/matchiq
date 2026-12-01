/**
 * Дни и часы матчей — в поясе приложения (`appTimezone`, Europe/Moscow), а не браузера:
 * иначе у зрителя из UTC+4 матч в 23:00 МСК уезжает во «Завтра» и показывается как 00:00.
 */
export const DEFAULT_APP_TIMEZONE = 'Europe/Moscow';

/** Момент → «YYYY-MM-DD» в поясе `timeZone`. */
export function dateKeyInZone(value, timeZone) {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(value);
    const get = (type) => parts.find((p) => p.type === type)?.value;

    return `${get('year')}-${get('month')}-${get('day')}`;
}

/** Форматирование ISO-момента в поясе `timeZone`. */
export function formatInZone(iso, timeZone, options) {
    return new Intl.DateTimeFormat('ru-RU', { ...options, timeZone }).format(new Date(iso));
}
