# Вход через VK ID и Яндекс ID: настройка

Код готов: маршруты `GET /auth/{vk|yandex}` и `GET /auth/{vk|yandex}/callback`, кнопки на `/login` и `/register`. Без ключей кнопки ведут на `/login` с сообщением «пока не настроен».

| | VK ID | Яндекс ID |
|--|-------|-----------|
| Callback (Redirect URI) | `https://pickstat.ru/auth/vk/callback` | `https://pickstat.ru/auth/yandex/callback` |
| Переменные `.env` | `VK_CLIENT_ID`, `VK_CLIENT_SECRET`, `VK_REDIRECT_URI` | `YANDEX_CLIENT_ID`, `YANDEX_CLIENT_SECRET`, `YANDEX_REDIRECT_URI` |

`*_REDIRECT_URI` в `.env.production.example` уже равны callback'ам выше, менять их не нужно. Значение в кабинете и в `.env` должно совпадать посимвольно (https, без слэша в конце).

## VK ID (https://id.vk.com/about/business/go)

1. Создать приложение, платформа **Web**.
2. **Базовый домен:** `https://pickstat.ru/` (или `pickstat.ru`, как требует форма).
3. **Доверенный Redirect URL (Trusted Redirect URL):** `https://pickstat.ru/auth/vk/callback`
4. Доступы (scopes): основные данные профиля (`vkid.personal_info`) и email (`email`). Они запрашиваются в коде. Если в кабинете включена настройка доступов, включить оба.
5. Из настроек приложения взять **ID приложения** → `VK_CLIENT_ID` и **Защищённый ключ** → `VK_CLIENT_SECRET`. Драйвер использует PKCE и ключ при обмене кода не отправляет, но сайт включает кнопку только когда задан и он.

Реализация: `web/app/Support/Socialite/VkIdProvider.php` (`id.vk.ru/authorize`, `id.vk.ru/oauth2/auth`, `id.vk.ru/oauth2/user_info`). Если VK не вернёт email, создаётся аккаунт с адресом `vkid.<id>@oauth.matchiq.local`.

## Яндекс ID (https://oauth.yandex.ru/)

1. «Создать приложение» → платформа **Веб-сервисы**.
2. **Callback URI:** `https://pickstat.ru/auth/yandex/callback`. Можно добавить `http://localhost:8000/auth/yandex/callback` для разработки.
3. Доступы: **Доступ к адресу электронной почты** (`login:email`), **Доступ к логину, имени и фамилии, полу** (`login:info`), **Доступ к портрету пользователя** (`login:avatar`).
4. **ID** → `YANDEX_CLIENT_ID`, **Пароль** → `YANDEX_CLIENT_SECRET`.

## Вставка ключей на VDS (без попадания в git и чат)

```bash
ssh root@46.8.211.232
cd /var/www/pickstat
nano .env            # вписать VK_CLIENT_ID, VK_CLIENT_SECRET, YANDEX_CLIENT_ID, YANDEX_CLIENT_SECRET
chmod 600 .env
docker compose up -d --force-recreate app ingest-consume scheduler
```

Контейнеры нужно пересоздать: `.env` читается при создании контейнера, а `config:cache` пересобирается при старте (`docker/app/entrypoint.prod.sh`). Не выводите значения: не делайте `cat .env` и `docker compose config` без фильтра, оба показывают секреты.

Проверка без раскрытия секретов:

```bash
curl -sI https://pickstat.ru/auth/vk     | grep -i '^location'   # https://id.vk.ru/authorize?...
curl -sI https://pickstat.ru/auth/yandex | grep -i '^location'   # https://oauth.yandex.ru/authorize?...
```

Если вместо этого `location: https://pickstat.ru/login`, то не заданы `CLIENT_ID`, `CLIENT_SECRET` или redirect.

## Локальная проверка

В `web/.env` те же переменные; redirect для localhost: `http://localhost:8000/auth/vk/callback` (VK принимает только https, поэтому локально проверяйте Яндекс, VK тестируйте на проде).

## Привязка к аккаунтам

Таблица `social_accounts` (`provider` = `yandex` | `vkid`, `provider_id`). Повторный вход идёт по `provider_id`. При первом входе пользователь ищется по email из провайдера и привязывается, иначе создаётся новый (пароль случайный).

### Логин (`users.name`)

ФИО из провайдера не используется. Логин = часть email до `@` в нижнем регистре: `gold1995vov@yandex.ru` → `gold1995vov`. Если email не пришёл: `vk_<id>` для VK ID, `yandex_<id>` для Яндекса. В схеме `name` не уникален, но при коллизии добавляется суффикс (`ivan`, `ivan_1`, …). Имя задаётся при создании пользователя и при привязке соцаккаунта к существующему пользователю с пустым именем; уже заполненное имя не перезаписывается.

## Очистка таблицы users

Зависимости от `users`: `social_accounts.user_id`, `picks.user_id`, `leaderboard_entries.user_id` (все `ON DELETE CASCADE`); `sessions.user_id` без FK (при очистке удаляем сессии вручную). `password_reset_tokens` связана по email. Очистка:

```bash
docker compose exec -T postgres psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" \
  -c "TRUNCATE users, sessions, password_reset_tokens RESTART IDENTITY CASCADE"
```

`CASCADE` очистит и `social_accounts`, `picks`, `leaderboard_entries` (данные матчей и прогнозов не затрагиваются). Флаг суперадмина после повторного входа выставляется командой `docker compose exec -u www-data app php artisan users:sync-superadmins` (email из `SUPERADMIN_EMAILS`).
