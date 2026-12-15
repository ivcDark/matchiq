# Деплой PickStat на Ubuntu VDS (pickstat.ru)

Продакшен-стек описан в `docker-compose.prod.yml`: Caddy (HTTPS, Let's Encrypt) → php-fpm (Laravel) + `ingest-consume`, `scheduler`, `collector` (Go), PostgreSQL, Redis, RabbitMQ. Фронт (Vite) собирается при сборке образа (`docker/app/Dockerfile.prod`), vite-dev-сервера нет. Локальный `docker-compose.yml` для разработки не затрагивается.

Наружу открыты только порты **80** и **443**. PostgreSQL, Redis, RabbitMQ и collector доступны только внутри docker-сети.

## 0. Что подготовить заранее

- DNS: `A`-запись `pickstat.ru → 46.8.211.232` (уже сделана). Проверка: `dig +short pickstat.ru`. Для `www.pickstat.ru` тоже нужна `A`-запись (Caddy выпустит сертификат и редиректит `www` → `https://pickstat.ru`, см. `docker/caddy/Caddyfile`). Если `dig @8.8.8.8` отвечает `NXDOMAIN`, а `dig @<ns регистратора>` — адресом, значит делегирование ещё не попало в зону `.ru`: Let's Encrypt выдать сертификат не сможет, ждите.
- SSH-доступ на сервер по ключу.
- **Deploy key** для клона репозитория `ivcDark/matchiq` (если репозиторий приватный): см. шаг 4.
- **`SSTATS_API_KEY`** — ключ SStats.net (без него collector не стартует).
- **Email для Let's Encrypt** (`ACME_EMAIL`).
- По желанию: ключи OAuth Яндекс ID / VK ID (redirect URI: `https://pickstat.ru/auth/yandex/callback`, `https://pickstat.ru/auth/vk/callback`); кабинеты и вставка ключей на VDS — [auth/oauth-setup.md](auth/oauth-setup.md).

## 1. Обновление системы и базовая защита

```bash
ssh root@46.8.211.232
apt update && apt upgrade -y
apt install -y git ca-certificates curl ufw fail2ban
timedatectl set-timezone Europe/Moscow   # необязательно: приложение само работает в APP_TIMEZONE
```

Рекомендуется (после того как убедились, что вход по ключу работает) отключить вход по паролю: в `/etc/ssh/sshd_config` задать `PasswordAuthentication no`, затем `systemctl reload ssh`.

## 2. Docker

Официальная установка Docker Engine и Compose plugin:

```bash
install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
chmod a+r /etc/apt/keyrings/docker.asc
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo $VERSION_CODENAME) stable" > /etc/apt/sources.list.d/docker.list
apt update
apt install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
docker --version && docker compose version
```

## 3. Firewall

Разрешаем только SSH, HTTP, HTTPS (и 443/udp для HTTP/3):

```bash
ufw default deny incoming
ufw default allow outgoing
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw allow 443/udp
ufw enable
ufw status verbose
```

Docker сам прописывает правила iptables для опубликованных портов и **обходит ufw**. Поэтому в `docker-compose.prod.yml` публикуются только `80` и `443`; не добавляйте `ports:` для postgres/redis/rabbitmq/collector.

## 4. Клонирование в /var/www/pickstat

Если репозиторий приватный — создайте deploy key (только чтение) на сервере:

```bash
ssh-keygen -t ed25519 -f /root/.ssh/pickstat_deploy -N "" -C "pickstat-deploy"
cat /root/.ssh/pickstat_deploy.pub
```

Добавьте публичный ключ в GitHub: репозиторий `ivcDark/matchiq` → Settings → Deploy keys → Add deploy key (без write access). Затем:

```bash
cat >> /root/.ssh/config <<'CFG'
Host github.com
  IdentityFile /root/.ssh/pickstat_deploy
  IdentitiesOnly yes
CFG
ssh-keyscan github.com >> /root/.ssh/known_hosts

mkdir -p /var/www/pickstat
git clone git@github.com:ivcDark/matchiq.git /var/www/pickstat
cd /var/www/pickstat
git checkout main
```

Если репозиторий публичный: `git clone https://github.com/ivcDark/matchiq.git /var/www/pickstat`.

## 5. Настройка .env

```bash
cd /var/www/pickstat
cp .env.production.example .env
chmod 600 .env
```

Сгенерируйте секреты и впишите их в `.env` (значения вставляйте без кавычек):

```bash
echo "APP_KEY=base64:$(openssl rand -base64 32)"
echo "DB_PASSWORD=$(openssl rand -hex 24)"
echo "REDIS_PASSWORD=$(openssl rand -hex 24)"
echo "RABBITMQ_PASSWORD=$(openssl rand -hex 24)"
```

Откройте `.env` (`nano .env`) и заполните: `ACME_EMAIL`, `APP_KEY`, `DB_PASSWORD`, `REDIS_PASSWORD`, `RABBITMQ_PASSWORD`, `SSTATS_API_KEY`. `APP_URL=https://pickstat.ru` уже задан. Не меняйте `APP_KEY` после запуска: зашифрованные данные и сессии станут нечитаемыми.

Compose принудительно выставляет `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, логи в stderr (`docker compose logs`), `TRUSTED_PROXIES=*` (Laravel доверяет заголовкам Caddy; php-fpm снаружи недоступен). Переменная `COMPOSE_FILE=docker-compose.prod.yml` в `.env` позволяет писать просто `docker compose ...`.

## 6. Сборка и запуск

```bash
cd /var/www/pickstat
docker compose config -q            # проверка, что все обязательные переменные заданы
docker compose build                # composer install --no-dev + npm ci && npm run build внутри образа
docker compose up -d
docker compose ps
```

Порядок старта обеспечивает compose: postgres/redis/rabbitmq → одноразовый сервис `migrate` (`php artisan migrate --force`) → `app`, `ingest-consume`, `scheduler` → `caddy`. Миграции применяются при каждом `up`. Проверить результат миграции: `docker compose logs migrate`.

## 7. Первичное наполнение данными

После запуска БД пустая. Загрузите справочники и данные (команды и пояснения — в [docs/architecture/ingestion.md](architecture/ingestion.md), раздел «Запуск локально»). Пример для РПЛ (дальше расписание обновляет данные само):

```bash
docker compose exec -u www-data app php artisan ingest:dispatch sync_catalog --country=Russia --league="Premier League"
docker compose exec -u www-data app php artisan ingest:dispatch sync_structure --competition=premier-league
docker compose exec -u www-data app php artisan ingest:dispatch sync_fixtures --competition=premier-league --stage=Main
docker compose exec -u www-data app php artisan ingest:dispatch sync_squads --competition=premier-league
```

Внимание: slug'и, которые `sync_catalog` создаёт из названий SStats, могут отличаться от ожидаемых `IngestFlagsSeeder` (`cup`, `first-league`, `uefa-champions-league`, `uefa-europa-league`, `uefa-europa-conference-league`, `la-liga`). Перед сидером приведите их к `russian-cup`, `fnl`, `champions-league`, `europa-league`, `conference-league`, `laliga` (slug'и новых соревнований — `ligue-1`, `championship`, `coppa-italia`, `coupe-de-france`, `fa-cup`, `dfb-pokal`, `copa-del-rey` — `sync_catalog` генерирует из названий SStats сам, правка не нужна) (`UPDATE competitions SET slug = '…' WHERE slug = '…'`), иначе флаги и витрина для этих соревнований не применятся.

Какие сидеры нужны на свежей БД (например `IngestFlagsSeeder`, `MarketTypesSeeder`, `RussianPremierLeagueSeeder`) и в каком порядке — сверяйтесь с `docs/architecture/ingestion.md`; запуск: `docker compose exec -u www-data app php artisan db:seed --class=<Seeder> --force`. Не запускайте `php artisan db:seed` без `--class`: `DatabaseSeeder` создаёт тестового пользователя `test@example.com`.

## 8. HTTPS (Let's Encrypt)

Отдельной настройки нет: при первом запросе к домену Caddy сам получает сертификат и продлевает его. Условия: DNS указывает на сервер, порты 80 и 443 открыты, `ACME_EMAIL` задан. Сертификаты хранятся в volume `caddy_data` — не удаляйте его (лимиты Let's Encrypt).

```bash
docker compose logs -f caddy        # ищите "certificate obtained successfully"
curl -I https://pickstat.ru
```

## 9. Проверка

```bash
docker compose ps                                  # все сервисы Up/healthy, migrate — Exited (0)
curl -fsS https://pickstat.ru/up                   # health Laravel: 200
curl -I http://pickstat.ru                         # 308 -> https
docker compose logs --tail=50 ingest-consume scheduler collector
docker compose exec -u www-data app php artisan ingest:health   # heartbeat воркера, consumer/DLQ в RabbitMQ, свежесть sync_fixtures
```

`ingest:health` также запускается планировщиком каждые 5 минут: при проблемах (нет consumer'а у `ingest.results`, зависший `ingest:consume`, сообщения в DLQ, нет успешных `sync_fixtures` за последний час) пишет `error` в лог и в Telescope (`/telescope`, раздел Logs).

Проверка, что наружу ничего лишнего не торчит (с другой машины):

```bash
nmap -Pn -p 22,80,443,5432,6379,5672,15672,8081,9000 46.8.211.232   # открыты должны быть только 22, 80, 443
```

## 10. Что НЕ открывать наружу

- `5432` PostgreSQL, `6379` Redis, `5672`/`15672` RabbitMQ, `8081` collector, `9000` php-fpm — только внутри docker-сети. Нужен доступ к БД — через `docker compose exec postgres psql -U pickstat pickstat` или SSH-туннель.
- Файл `.env` (права `600`, не коммитить), `APP_KEY`, `SSTATS_API_KEY`.
- Не включайте `APP_DEBUG=true` на продакшене.
- Не публикуйте порты сервисов через `ports:` в `docker-compose.prod.yml` — ufw этого не остановит.

## 11. Обновление

```bash
cd /var/www/pickstat
git pull origin main
docker compose build
docker compose up -d        # пересоздаст изменившиеся сервисы и применит миграции
docker image prune -f
```

## 12. Эксплуатация

```bash
docker compose logs -f app caddy ingest-consume scheduler collector
docker compose restart ingest-consume
docker compose exec -u www-data app php artisan ingest:dispatch --help
```

Бэкап БД (настройте cron и копируйте дамп за пределы сервера):

```bash
mkdir -p /var/backups/pickstat
docker compose exec -T postgres pg_dump -U pickstat -d pickstat | gzip > /var/backups/pickstat/db-$(date +%F).sql.gz
```

Если вы меняли `DB_USERNAME`/`DB_DATABASE` в `.env`, подставьте свои значения. Данные хранятся в docker-volume'ах `postgres_data`, `redis_data`, `rabbitmq_data`, `storage_data`, `caddy_data`; `docker compose down -v` их удалит — не используйте `-v` на продакшене.

## 13. Telescope (мониторинг страниц и ошибок)

Пакет `laravel/telescope` стоит в `require` (попадает в образ с `--no-dev`). Адрес: `https://pickstat.ru/telescope`.

- Доступ: только вошедший пользователь с `users.is_superadmin = true`. Гостям и обычным пользователям — 403. Войти нужно обычным способом через сайт (Яндекс ID / пароль), затем открыть `/telescope`.
- Флаг выставляет миграция и команда `docker compose exec -u www-data app php artisan users:sync-superadmins` для email из `SUPERADMIN_EMAILS` (только существующим пользователям; при регистрации флаг не выдаётся). Новому суперадмину: пусть один раз войдёт, затем выполните команду.
- Пишется: запросы (с временем), исключения, джобы, медленные запросы (>100 мс), логи уровня error. Кэш, Redis, события, модели, view, письма не пишутся. Пароли, cookie, OAuth `code`/`state` скрыты; `/up` и `/auth/*/callback` не записываются.
- Хранение: `TELESCOPE_RETENTION_HOURS=48`; `telescope:prune` запускает scheduler раз в час. Данные лежат в таблицах `telescope_entries*` основной БД.
- Выключить: `TELESCOPE_ENABLED=false` в `.env` и `docker compose up -d`.

## Известные ограничения

- Пароли в `.env` должны быть hex/буквенно-цифровыми (подставляются в `amqp://` URL и в `env_file`).
- Образ собирается на самом сервере: для `npm ci && vite build` и `composer install` нужно ≥ 2 ГБ свободной памяти/swap. На маленьком VDS добавьте swap (`fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile`).
- Веб-интерфейс RabbitMQ в продакшене отключён (образ без management-плагина).
- Отправка почты настроена в режим `log`; для реальных писем задайте `MAIL_*` в `.env`.
