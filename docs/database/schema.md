# PickStat — схема БД: таблицы по доменам

Принципы и границы MVP — в [README.md](README.md). Принятые решения — в [open-questions.md](open-questions.md). Сквозные темы: мультиязычность сущностей — [i18n.md](i18n.md), производительность и индексы — [performance.md](performance.md).

**Соглашения.** `id bigint PK` у каждой таблицы; `created_at` / `updated_at` (`timestamptz`) есть везде и в диаграммах не показаны; перечисления — `varchar` + enum в коде. Тип `numeric` в диаграммах — десятичное число (точность — в тексте). Колонка **MVP**: «да» — нужна для экранов-макетов, «позже» — можно не делать в первой итерации.

**Мультиязычность.** Переводимые сущности (`countries`, `competitions`, `teams`, `venues`, `players`, `coaches`, `referees`, `market_types`) хранят **каноническое английское имя в `name`** и переводы в **`name_i18n jsonb`** (`{"ru": "Зенит"}`, ключ `en` не пишется; `NOT NULL DEFAULT '{}'`); у `teams`/`competitions` — ещё `short_name_i18n`, у `teams`/`venues` — `city_i18n`. Чтение: `name_i18n[locale] ?? name`, без JOIN. Колонки `*_i18n` в ER-диаграммах ниже — jsonb; `created_at`/`updated_at` не показаны. Подробности и обоснование — [i18n.md](i18n.md).

Домены:

1. [География и соревнования](#1-география-и-соревнования)
2. [Клубы, стадионы, игроки, составы клубов](#2-клубы-стадионы-игроки-составы-клубов)
3. [Матчи, события, составы, статистика](#3-матчи-события-составы-статистика)
4. [Турнирные таблицы](#4-турнирные-таблицы)
5. [Вероятности, рынки, AI-превью](#5-вероятности-рынки-ai-превью)
6. [Пользователи, picks и рейтинг](#6-users-picks-и-рейтинг)
7. [Источники данных и маппинг](#7-источники-данных-и-маппинг)

Сквозное: [мультиязычность](i18n.md), [производительность и индексы](performance.md).

---

## 1. География и соревнования

Модель рассчитана на **любой формат соревнования** (круговой чемпионат, кубок, чемпионат + стыки, групповой этап + плей-офф, плей-офф без групп; товарищеские — задел, **вне MVP**; в плей-офф — один матч или два). Формат описывается **не типом соревнования, а цепочкой этапов сезона** (`stages`): у каждого сезона свой набор этапов, поэтому формат может меняться из года в год (UCL до 2024 — 8 групп, с 2024/25 — единая лиговая фаза) без изменения схемы. Готовые «рецепты» по каждому формату — в [formats.md](formats.md).

```mermaid
erDiagram
    countries {
        bigint id PK
        varchar code UK
        varchar kind
        varchar name
        jsonb name_i18n
        smallint sort_order
    }
    competitions {
        bigint id PK
        bigint country_id FK
        varchar slug UK
        varchar name
        jsonb name_i18n
        varchar short_name
        jsonb short_name_i18n
        varchar type
        varchar scope
        varchar participant_type
        smallint tier
        varchar status
        smallint sort_order
        varchar logo_url
    }
    seasons {
        bigint id PK
        bigint competition_id FK
        varchar label
        varchar slug
        date starts_on
        date ends_on
        boolean is_current
        smallint rounds_total
    }
    stages {
        bigint id PK
        bigint season_id FK
        varchar name
        varchar type
        smallint stage_order
        smallint cycles
        smallint matches_per_team
        boolean has_standings
        smallint default_legs
        boolean has_third_place_match
        jsonb rules
    }
    stage_groups {
        bigint id PK
        bigint stage_id FK
        varchar name
        smallint group_order
    }
    stage_teams {
        bigint id PK
        bigint stage_id FK
        bigint team_id FK
        bigint stage_group_id FK
        smallint seed
        smallint initial_points
    }
    rounds {
        bigint id PK
        bigint stage_id FK
        smallint number
        varchar type
        varchar code
        varchar name
        smallint legs
        date starts_on
        date ends_on
    }
    ties {
        bigint id PK
        bigint stage_id FK
        bigint round_id FK
        smallint tie_number
        bigint team_a_id FK
        bigint team_b_id FK
        jsonb source_a
        jsonb source_b
        smallint legs
        varchar status
        bigint winner_team_id FK
        varchar decided_by
        smallint aggregate_a
        smallint aggregate_b
        smallint penalties_a
        smallint penalties_b
        bigint next_tie_id FK
        varchar next_tie_slot
    }
    countries ||--o{ competitions : "country_id"
    competitions ||--o{ seasons : "competition_id"
    seasons ||--o{ stages : "season_id"
    stages ||--o{ stage_groups : "stage_id"
    stages ||--o{ rounds : "stage_id"
    stages ||--o{ stage_teams : "stage_id"
    stage_groups |o--o{ stage_teams : "stage_group_id"
    stages ||--o{ ties : "stage_id"
    rounds ||--o{ ties : "round_id"
    ties |o--o{ ties : "next_tie_id"
```

(`stage_teams.team_id`, `ties.team_a_id` / `team_b_id` / `winner_team_id` → `teams`, см. домен 2; `matches.tie_id` → `ties`, см. домен 3.)

### Иерархия и роли сущностей

```
competition  — постоянная «марка» (РПЛ, Кубок России, UCL, ЧМ, товарищеские)
 └─ season   — одно издание («2026/27», «2026»)
     └─ stage — этап формата, по порядку (league → playoff; group → knockout …)
         ├─ stage_groups — группы (только если есть группы)
         ├─ stage_teams  — кто участвует (+ группа, посев, перенос очков)
         ├─ rounds       — туры (matchday) или раунды плей-офф (1/8, 1/4, финал)
         └─ ties         — пары плей-офф: 1 матч или 2 (первый + ответный)
             └─ matches  — сами матчи (у плей-офф: tie_id + leg)
```

### Таблицы

| Таблица | MVP | Назначение | Ключевые поля / ограничения |
|---------|-----|------------|------------------------------|
| `countries` | да | Страны (табы на главной) и «псевдо-страны» для международных турниров | `code` — ISO 3166-1 alpha-2 (`RU`, `GB-ENG`) либо код региона из SStats `abbr3` (`EUR`, `WRL`); `kind`: `country` \| `region` (UCL → «Европа»); `sort_order` порядок табов; `name` — каноническое EN, переводы в `name_i18n` ([i18n.md](i18n.md)) |
| `competitions` | да | Соревнование как постоянная сущность (РПЛ, ФНЛ, Кубок России, UCL, ЧМ, товарищеские матчи). **Это «турнир» из URL `/tournaments/{id}`**. Описывает «что это за турнир», а не его формат — формат в `stages` | `slug` (`rpl`) UNIQUE; `country_id` NULL для международных; **`type`**: `league` (чемпионат) \| `cup` (кубок) \| `tournament` (многоэтапный: UCL, ЧМ, ЧЕ) \| `friendly` (товарищеские — **вне MVP**, задел); **`scope`**: `domestic` \| `continental` \| `world`; **`participant_type`**: `club` \| `national` (какие `teams.type` допустимы); `tier` — уровень пирамиды; `status`: `live` \| `soon` \| `hidden` (UI «скоро»); **`ingest_enabled`** boolean NOT NULL DEFAULT false (INDEX) — грузит ли планировщик соревнование, **независимо от `status`** (РПЛ, ФНЛ, Кубок России, ЛЧ, ЛЕ, ЛК, АПЛ, Ла Лига, Бундеслига, Серия А, Лига 1, Чемпионшип, Кубок Италии, Кубок Франции, Кубок Англии и Кубок Германии — `true`); `sort_order` — порядок групп в списке матчей; `short_name` — код в чипе; `name`/`short_name` — EN, переводы в `name_i18n`/`short_name_i18n` ([i18n.md](i18n.md)) |
| `seasons` | да | Издание соревнования («2026/27»; ЧМ — «2026») | UNIQUE (`competition_id`, `slug`); `label` для показа, `slug` вида `2026-27` (параметр `?season=`); `is_current` — не более одного на соревнование (partial unique); `rounds_total` — число туров основного этапа (30) или NULL. У турнира без регулярного сезона (ЧМ, товарищеские) — один сезон на издание/год |
| `stages` | да | **Этап формата сезона.** Определяет, как играют и нужна ли таблица | **`type`**: `league` (круговой турнир без групп: чемпионат, лиговая фаза UCL) \| `group` (групповой этап: несколько групп, таблица на группу) \| `knockout` (плей-офф на вылет: сетка, кубок) \| `playoff` (стыковые/переходные матчи после чемпионата — **этап внутри сезона турнира**, не отдельное соревнование; технически та же сетка пар) \| `friendly` (товарищеские, без туров и таблицы — **вне MVP**, задел); `stage_order` — порядок в сезоне; **`cycles`** — кругов в `league`/`group` (1 — каждый с каждым один раз, 2 — дома и в гостях, 4 — четырёхкруговой); **`matches_per_team`** — для неполного кругового турнира (лиговая фаза UCL = 8; NULL, если полный круг); **`has_standings`** — вести ли таблицу (true для `league`/`group`, false для остальных); **`default_legs`** — матчей в паре для `knockout`/`playoff` (1 или 2); `has_third_place_match`; `rules` jsonb — очки за победу/ничью, тай-брейки, правила определения победителя пары (доп. время, пенальти, правило выездных голов — флагами), **продвижение дальше** (`advancement`: «топ-2 каждой группы → 1/8»). У обычной лиги ровно один stage `league` — он создаётся при заведении сезона |
| `stage_groups` | да | Группы внутри `group`-этапа (Кубок России: A–D; ЧМ: A–H; чемпионат из двух групп: «Группа 1/2») | UNIQUE (`stage_id`, `name`); для `league`/`knockout` групп нет |
| `stage_teams` | да | Участие команды в этапе (+ группа, посев, перенос очков) | UNIQUE (`stage_id`, `team_id`); `stage_group_id` NULL вне групп; `seed` — жеребьёвка/посев; **`initial_points`** — очки, перенесённые с предыдущего этапа (чемпионат делится на «чемпионскую» и «турнир за выживание», очки половинятся). Команда может принадлежать другому соревнованию (стыки: РПЛ ↔ ФНЛ). «16 команд сезона» = distinct `team_id` по этапам сезона. Для плей-офф строки создаются, когда состав пары определён |
| `rounds` | да | **Тур** (`matchday`) для круговых этапов или **раунд плей-офф** (1/8, 1/4, финал) | UNIQUE (`stage_id`, `number`); **`type`**: `matchday` \| `knockout_round`; **`code`**: `R64`, `R32`, `R16`, `QF`, `SF`, `THIRD`, `F`, `PO` (стыки) — для сортировки и локализации; `name` («15-й тур», «1/8 финала»); **`legs`** — матчей в паре в этом раунде (1 или 2), переопределяет `stages.default_legs` (финал UCL — 1 матч при остальных раундах по 2); для `matchday` — NULL; `starts_on`/`ends_on` — даты тура. У `friendly` туров нет (матчи с `round_id = NULL`) |
| `ties` | да | **Пара плей-офф** («противостояние»): один матч или два (первый + ответный). Нужна и для одиночных финалов, чтобы сетка читалась единообразно | `stage_id`, `round_id`, `tie_number` — слот в сетке (UNIQUE `round_id`, `tie_number`); `team_a_id` / `team_b_id` — NULL, пока соперник неизвестен; **`source_a` / `source_b`** jsonb — откуда придёт команда: `{"type":"group_position","stage_group_id":1,"position":1}`, `{"type":"standing_position","stage_id":1,"position":5}` (лиговая фаза UCL), `{"type":"tie_winner","tie_id":42}`, `{"type":"tie_loser","tie_id":42}` (матч за 3-е место); **`legs`** (1 \| 2, копия из `rounds.legs`); `status`: `scheduled` \| `in_progress` \| `finished`; `winner_team_id`; **`decided_by`**: `single_match` \| `aggregate` \| `away_goals` \| `extra_time` \| `penalties` \| `walkover`; `aggregate_a`/`aggregate_b` — суммарный счёт пары (для legs=2); `penalties_a`/`penalties_b` — серия пенальти; **`next_tie_id` + `next_tie_slot` (`a`\|`b`)** — куда проходит победитель (строит сетку для UI без пересчёта правил). Матчи пары — `matches.tie_id` + `matches.leg` (1 или 2); команда A — хозяин первого матча |

**Что даёт UI:** табы стран и чипы лиг — `countries` + `competitions` (`status`, `sort_order`, `short_name`); переключатель сезона на турнире — `seasons`; «Тур 15 из 30» — `rounds` + `seasons.rounds_total`; группы кубка на странице клуба — `stage_groups` + `stage_teams`; сетка плей-офф — `ties` (+ `next_tie_id`); у этапа без таблицы (`has_standings = false`) вкладка «Таблица» не показывается.

**Правило целостности:** `stages.type ∈ {league, group}` → есть `rounds.type = matchday`, нет `ties`; `stages.type ∈ {knockout, playoff}` → матчи всегда с `tie_id`; `friendly` → нет `rounds`/`ties`/`standings`. Проверяется сервисом записи и тестами.

---

## 2. Клубы, стадионы, игроки, составы клубов

```mermaid
erDiagram
    teams {
        bigint id PK
        bigint country_id FK
        bigint home_venue_id FK
        bigint parent_team_id FK
        varchar slug UK
        varchar type
        varchar name
        jsonb name_i18n
        varchar short_name
        jsonb short_name_i18n
        varchar city
        jsonb city_i18n
        smallint founded_year
        varchar logo_url
        varchar primary_color
        varchar secondary_color
        boolean is_active
    }
    venues {
        bigint id PK
        bigint country_id FK
        varchar name
        jsonb name_i18n
        varchar city
        jsonb city_i18n
        integer capacity
        varchar surface
        numeric lat
        numeric lng
    }
    players {
        bigint id PK
        bigint country_id FK
        varchar slug UK
        varchar name
        jsonb name_i18n
        varchar first_name
        varchar last_name
        date birth_date
        varchar position
        smallint height_cm
        smallint weight_kg
        varchar preferred_foot
        varchar photo_url
    }
    squad_memberships {
        bigint id PK
        bigint team_id FK
        bigint player_id FK
        smallint shirt_number
        varchar position
        date joined_on
        date left_on
        varchar kind
    }
    player_absences {
        bigint id PK
        bigint player_id FK
        bigint team_id FK
        varchar type
        varchar reason
        date since
        date expected_return
        boolean is_active
    }
    coaches {
        bigint id PK
        bigint country_id FK
        varchar name
        jsonb name_i18n
        date birth_date
    }
    referees {
        bigint id PK
        bigint country_id FK
        varchar name
        jsonb name_i18n
        varchar city
    }
    countries ||--o{ teams : "country_id"
    countries ||--o{ venues : "country_id"
    countries ||--o{ players : "country_id"
    countries |o--o{ coaches : "country_id"
    countries |o--o{ referees : "country_id"
    venues |o--o{ teams : "home_venue_id"
    teams |o--o{ teams : "parent_team_id"
    teams ||--o{ squad_memberships : "team_id"
    players ||--o{ squad_memberships : "player_id"
    players ||--o{ player_absences : "player_id"
    teams ||--o{ player_absences : "team_id"
```

| Таблица | MVP | Назначение | Ключевые поля / ограничения |
|---------|-----|------------|------------------------------|
| `teams` | да | Участник матча. На странице называется «клуб» (`/clubs/{id}`), в модели — `teams` (подходит и для сборных) | `type`: `club` \| `national`; `slug`; `name`/`short_name` — EN («CSKA»), переводы («ЦСКА») в `name_i18n`/`short_name_i18n`, город — `city`/`city_i18n` ([i18n.md](i18n.md)); `primary_color`/`secondary_color` — цвета команды для шкал/кругов; `home_venue_id` — основной стадион; `parent_team_id` — для дублей/молодёжных («Зенит-2» в ФНЛ); `is_active`; `ingest_enabled` boolean NOT NULL DEFAULT true — `false` исключает команду из `sync_squads` |
| `venues` | да | Стадионы | `name`/`name_i18n`, `city`/`city_i18n` ([i18n.md](i18n.md)), `capacity`, `surface`; координаты — для погоды (позже) |
| `players` | да | Игрок как личность (без привязки к клубу) | `name` — EN, переводы в `name_i18n` (`first_name`/`last_name` — канонические EN, не переводятся); `position`: `GK` \| `DF` \| `MF` \| `FW` (подписи ВР/ЗЩ/ПЗ/НАП — в UI); `birth_date` (возраст считается); `height_cm`, `weight_kg`, `photo_url` (пусто → инициалы) |
| `squad_memberships` | да | Принадлежность игрока команде во времени («заявка») | период `joined_on`..`left_on` (NULL = действует); `shirt_number`; `kind`: `permanent` \| `loan`; индекс (`team_id`, `left_on`); на странице клуба состав = membership, пересекающийся с датой сезона/матча. Исторические матчи привязываются к игроку через `match_lineups.team_id`, а не через membership |
| `player_absences` | да | «Потери»: травма / дисквалификация / сомнительный | `type`: `injury` \| `suspension` \| `doubtful`; `since`, `expected_return`; `is_active`. Источник — API (SStats.net) через ingest; для матча берутся активные записи обеих команд на `kickoff_at` |
| `coaches` | да | Тренеры (в составе матча показывается тренер) | `name`/`name_i18n`; связь с матчем — `match_teams.coach_id` |
| `referees` | да | Судьи (шапка матча, статистика судьи) | `name`/`name_i18n`; связь с матчем — `matches.referee_id`; статистика считается |

---

## 3. Матчи, события, составы, статистика

```mermaid
erDiagram
    matches {
        bigint id PK
        bigint competition_id FK
        bigint season_id FK
        bigint stage_id FK
        bigint round_id FK
        bigint stage_group_id FK
        bigint tie_id FK
        bigint home_team_id FK
        bigint away_team_id FK
        bigint venue_id FK
        bigint referee_id FK
        smallint leg
        timestamptz kickoff_at
        varchar status
        varchar period
        smallint minute
        smallint home_goals
        smallint away_goals
        smallint home_goals_ht
        smallint away_goals_ht
        smallint home_goals_et
        smallint away_goals_et
        smallint home_pens
        smallint away_pens
        boolean is_neutral_venue
        integer attendance
        varchar weather_condition
        numeric temperature_c
        numeric wind_speed_ms
        timestamptz finished_at
    }
    match_teams {
        bigint id PK
        bigint match_id FK
        bigint team_id FK
        bigint coach_id FK
        varchar side
        varchar formation
        numeric rating
    }
    match_lineups {
        bigint id PK
        bigint match_id FK
        bigint team_id FK
        bigint player_id FK
        boolean is_starter
        boolean is_captain
        smallint shirt_number
        varchar position
        varchar line
        smallint sort_order
        smallint minute_in
        smallint minute_out
    }
    match_events {
        bigint id PK
        bigint match_id FK
        bigint team_id FK
        bigint player_id FK
        bigint related_player_id FK
        varchar type
        smallint minute
        smallint added_minute
        smallint score_home
        smallint score_away
        smallint sort_order
        jsonb details
    }
    match_team_stats {
        bigint id PK
        bigint match_id FK
        bigint team_id FK
        varchar period
        numeric xg
        numeric xga
        smallint shots
        smallint shots_on_target
        smallint corners
        smallint fouls
        smallint offsides
        smallint yellow_cards
        smallint red_cards
        numeric possession_pct
        smallint passes
        numeric pass_accuracy_pct
        smallint aerials_won
        smallint saves
        jsonb extra
    }
    match_player_stats {
        bigint id PK
        bigint match_id FK
        bigint team_id FK
        bigint player_id FK
        smallint minutes
        smallint goals
        smallint assists
        smallint penalties_scored
        smallint shots
        smallint shots_on_target
        numeric xg
        numeric xa
        smallint yellow_cards
        smallint red_cards
        numeric rating
        boolean is_motm
        jsonb extra
    }
    matches ||--o{ match_teams : "match_id"
    matches ||--o{ match_lineups : "match_id"
    matches ||--o{ match_events : "match_id"
    matches ||--o{ match_team_stats : "match_id"
    matches ||--o{ match_player_stats : "match_id"
    coaches |o--o{ match_teams : "coach_id"
    players ||--o{ match_lineups : "player_id"
    players |o--o{ match_events : "player_id"
    players ||--o{ match_player_stats : "player_id"
```

(`matches.competition_id` → `competitions`, `season_id` → `seasons`, `stage_id` → `stages`, `round_id` → `rounds`, `stage_group_id` → `stage_groups`, `tie_id` → `ties`, `home_team_id`/`away_team_id`/`team_id` → `teams`, `venue_id` → `venues`, `referee_id` → `referees`.)

| Таблица | MVP | Назначение | Ключевые поля / ограничения |
|---------|-----|------------|------------------------------|
| `matches` | да | Матч — ядро домена (`/matches/{id}`) | `kickoff_at timestamptz`; `status`: `scheduled` \| `live` \| `finished` \| `postponed` \| `cancelled` \| `abandoned`; `period`: `first_half` \| `half_time` \| `second_half` \| `extra_time` \| `penalties` (только у live); `minute` — только live; `home_goals`/`away_goals` — счёт после основного времени (и доп. времени, если было), без серии пенальти; `*_ht` — счёт к перерыву; `*_et`, `*_pens` — для кубковых матчей (серия пенальти отдельно); `weather_*` — погода (условие · °C · ветер м/с); `round_id` NULL у товарищеских матчей и стыков без нумерации тура; **`tie_id` + `leg`** — только у матчей плей-офф (`leg` = 1 или 2; одиночный матч — `leg = 1`, пара с `legs = 1`); у круговых этапов и товарищеских — NULL; `stage_group_id` — только на групповом этапе; `is_neutral_venue` — финалы/ЧМ; `CHECK (home_team_id <> away_team_id)`; индексы (полный список с обоснованием — [performance.md](performance.md#ключевые-индексы)): (`kickoff_at`, `id`), (`competition_id`, `kickoff_at`, `id`), (`season_id`, `round_id`, `kickoff_at`), (`stage_id`, `round_id`), (`tie_id`, `leg`), (`home_team_id`, `kickoff_at` DESC) и (`away_team_id`, `kickoff_at` DESC) — оба `WHERE status = 'finished'`, выражение-индекс для H2H (`LEAST`/`GREATEST` по командам, `kickoff_at` DESC) `WHERE status = 'finished'`, **partial** (`kickoff_at`, `id`) `WHERE status = 'live'` и `WHERE status = 'scheduled'` вместо широкого (`status`, `kickoff_at`); живые колонки (`minute`, `period`, счёт) не индексируются, `fillfactor` 85–90 (HOT-обновления). `competition_id` и `season_id` — **денормализация** от `stage` (ради фильтров главной «лиги + день» и ссылки `match.tournament_id`); согласованность обеспечивает сервис записи и тест (без триггеров БД на старте) |
| `match_teams` | да | Данные «стороны» матча: формация, тренер, оценка команды | UNIQUE (`match_id`, `side`) и (`match_id`, `team_id`); `side`: `home` \| `away`; `rating` — оценка команды (только `finished`) |
| `match_lineups` | да | Кто в составе: стартовый и запасные, позиция на поле | UNIQUE (`match_id`, `player_id`); `is_starter`; `position`: `GK/DF/MF/FW`; `line` + `sort_order` — раскладка по линиям для «Расстановки на поле»; `minute_in` (вышел на замену) / `minute_out` (ушёл) — NULL, если нет |
| `match_events` | да | Хроника: голы, ассисты, карточки, замены | `type`: `goal` \| `own_goal` \| `penalty_goal` \| `penalty_missed` \| `yellow` \| `second_yellow` \| `red` \| `substitution` \| `var`; `player_id` — автор / ушедший (при замене); `related_player_id` — ассистент / вышедший; `minute` + `added_minute` (45+2); `score_home`/`score_away` — счёт после гола; `sort_order` внутри минуты; `details` — подтип (удар головой, пенальти, причина карточки). Из событий считаются «голы по минутам», бомбардиры, карточки судьи |
| `match_team_stats` | да | Статистика команды за матч **по периодам** | UNIQUE (`match_id`, `team_id`, `period`); `period`: `full_time` \| `first_half` \| `second_half` (вкладки «Весь матч / 1 тайм / 2 тайм»; по ТЗ «весь матч» = сумма таймов, но хранится явно для источников, отдающих итог отдельно); **ядро — колонками** (xG, xGA, удары, в створ, угловые, фолы, офсайды, карточки, владение, передачи, точность, воздух, сейвы) для агрегатов в SQL; остальное (xG стандартов, блоки, мимо) — в `extra` jsonb |
| `match_player_stats` | да | Статистика игрока за матч | UNIQUE (`match_id`, `player_id`); `rating` (средняя оценка, нужна для «лучших игроков»); `is_motm` — лучший игрок матча (зафиксированный флаг: макс. рейтинг среди обеих команд); `minutes` — для «Гол/90», порогов; остальное — `extra` |

**Решения по домену:**

- Команды-участники в матче всегда известны: «заглушки» сетки (`победитель пары X`, `1-е место группы A`) живут в `ties.source_*`, а матч создаётся, когда обе команды определены (поэтому `home_team_id`/`away_team_id` NOT NULL).
- Каноническая привязка матча — **`stage_id`** (так группы и плей-офф кубка живут в одной таблице); `season_id` и `competition_id` продублированы для быстрых выборок (решение — в [open-questions.md](open-questions.md)).
- Live: `status = live`, `minute`, `period` обновляет Laravel по результату live-сборщика (Go → RabbitMQ); `home_goals/away_goals` — текущий счёт. Статистика live пишется в те же таблицы (режется на момент минуты). Вероятности на live **не пересчитываются** — read-only снимок на kickoff (см. домен 5).
- xG хранится на уровне команды и игрока за матч; построчные удары (shot-level) — **позже** (таблица `match_shots`, см. вопросы).

---

## 4. Турнирные таблицы и сезонные срезы

```mermaid
erDiagram
    standings {
        bigint id PK
        bigint stage_id FK
        bigint stage_group_id FK
        bigint round_id FK
        bigint team_id FK
        varchar context
        smallint position
        smallint played
        smallint wins
        smallint draws
        smallint losses
        smallint goals_for
        smallint goals_against
        smallint goal_diff
        smallint points
        varchar form
        varchar zone_code
        boolean is_current
        timestamptz computed_at
    }
    standing_zones {
        bigint id PK
        bigint stage_id FK
        smallint from_position
        smallint to_position
        varchar code
        varchar label
        varchar color
    }
    player_season_stats {
        bigint id PK
        bigint season_id FK
        bigint competition_id FK
        bigint player_id FK
        bigint team_id FK
        smallint appearances
        smallint starts
        integer minutes
        smallint goals
        smallint assists
        smallint penalties_scored
        smallint shots
        smallint shots_on_target
        numeric xg
        numeric xa
        smallint yellow_cards
        smallint red_cards
        numeric rating_sum
        smallint rated_matches
        smallint motm_count
        smallint clean_sheets
        timestamptz computed_at
    }
    team_season_stats {
        bigint id PK
        bigint season_id FK
        bigint competition_id FK
        bigint team_id FK
        smallint played
        numeric xg_for
        numeric xg_against
        numeric avg_possession_pct
        numeric avg_rating
        jsonb goals_by_interval
        jsonb extra
        timestamptz computed_at
    }
    stages ||--o{ standings : "stage_id"
    rounds ||--o{ standings : "round_id"
    teams ||--o{ standings : "team_id"
    stage_groups |o--o{ standings : "stage_group_id"
    stages ||--o{ standing_zones : "stage_id"
    seasons ||--o{ player_season_stats : "season_id"
    players ||--o{ player_season_stats : "player_id"
    teams ||--o{ player_season_stats : "team_id"
    seasons ||--o{ team_season_stats : "season_id"
    teams ||--o{ team_season_stats : "team_id"
```

**Предложение:** хранить таблицу как **материализованные срезы по турам**, пересчитываемые job'ом при завершении матча, плюс кэш «текущей» таблицы в Redis. Чистый SQL-вид на каждый запрос отвергнут: на странице турнира нужны контексты (все / хозяева / гости), форма в контексте, «срез после N тура» для прошлых сезонов и зоны — это дешевле читать, чем пересчитывать при каждом открытии.

| Таблица | MVP | Назначение | Ключевые поля / ограничения |
|---------|-----|------------|------------------------------|
| `standings` | да | Строка таблицы: команда на этапе (и в группе) после тура `round_id` в контексте | UNIQUE (`stage_id`, `stage_group_id`, `round_id`, `context`, `team_id`); `context`: `overall` \| `home` \| `away`; `form` — строка последних 5 (`WWDLW`, слева старше); `zone_code` — денормализация из `standing_zones` для текущей позиции; **`is_current`** — признак актуального среза (job переключает его при пересчёте в той же транзакции; partial-индекс (`stage_id`, `context`, `position`) `WHERE is_current` — «текущая» таблица без поиска «последнего тура по `rounds.number`»). `goal_diff` хранится для сортировки/индекса |
| `player_season_stats` | да | **Лидеры игроков сезона**, посчитанные заранее: бомбардиры, ассистенты, рейтинг, карточки, сухие матчи вратарей. Нужна главной (мини-бомбардиры лиги), турниру, клубу и профилю игрока | UNIQUE (`season_id`, `player_id`, `team_id`) — игрок мог сменить клуб за сезон; `competition_id` — денормализация; счётчики колонками, средний рейтинг = `rating_sum / rated_matches` (пересчёт точечный); индексы (`season_id`, `goals` DESC), (`season_id`, `assists` DESC), (`season_id`, `team_id`), (`player_id`). **Источник правды — `match_player_stats`**; таблица пересобирается командой; job после `finished` пересчитывает только игроков этого матча. Подробнее — [performance.md](performance.md#player_season_stats-новая-mvp-да) |
| `team_season_stats` | позже | Командные сезонные агрегаты: лучшие команды (владение, рейтинг), Атака/Защита (xG), голы по 15-минуткам | UNIQUE (`season_id`, `team_id`); `goals_by_interval` jsonb (`{"0-15": 3, …}`), хвост — `extra`; до введения — SQL-агрегат + Redis-кэш |
| `standing_zones` | да | Зоны таблицы: Лига чемпионов, Лига Европы, стыки, вылет | `from_position`..`to_position`, `code` (`ucl`, `uel`, `relegation_playoff`, `relegation`), `label`, `color`; конфиг на этап; в UI цветная полоса и легенда |

Таблица ведётся только для этапов с `stages.has_standings = true` (`league`, `group`); в плей-офф вместо таблицы — сетка `ties`, у товарищеских таблицы нет. Для `group` строка таблицы привязана к `stage_group_id`; для `league` без групп — NULL. Перенесённые очки (`stage_teams.initial_points`) входят в `points`. Тай-брейки (личные встречи, победы и т.д.) — в `stages.rules`; штрафные очки (если понадобятся) — через поле `points_adjustment` в `stage_teams` (**позже**, см. вопросы). Лидеры игроков хранятся срезом `player_season_stats` (горячий путь главной и турнира), командные агрегаты («лучшие команды») — пока кэш (таблица `team_season_stats` — позже); см. [README](README.md#что-хранится-в-postgresql-а-что-считаем--кэшируем) и [performance.md](performance.md#что-материализуем-храним-готовым).

---

## 5. Вероятности, рынки, AI-превью

```mermaid
erDiagram
    model_versions {
        bigint id PK
        varchar code UK
        varchar name
        varchar version
        text description
        boolean is_active
        timestamptz trained_at
    }
    match_predictions {
        bigint id PK
        bigint match_id FK
        bigint model_version_id FK
        varchar kind
        boolean is_current
        numeric expected_home_goals
        numeric expected_away_goals
        numeric p_home
        numeric p_draw
        numeric p_away
        timestamptz generated_at
        timestamptz locked_at
    }
    market_types {
        bigint id PK
        varchar code UK
        varchar category
        varchar name
        jsonb name_i18n
        varchar period
        varchar subject
        boolean has_line
        smallint sort_order
        boolean is_popular
    }
    market_type_outcomes {
        bigint id PK
        bigint market_type_id FK
        varchar outcome_key
        varchar label
        jsonb label_i18n
        smallint sort_order
    }
    prediction_outcomes {
        bigint id PK
        bigint match_prediction_id FK
        bigint market_type_id FK
        varchar outcome_key
        numeric line
        numeric probability
        boolean is_hit
        timestamptz resolved_at
    }
    prediction_scorelines {
        bigint id PK
        bigint match_prediction_id FK
        smallint home_goals
        smallint away_goals
        numeric probability
    }
    match_previews {
        bigint id PK
        bigint match_id FK
        bigint match_prediction_id FK
        varchar locale
        text preview_text
        jsonb facts
        varchar generator
        timestamptz generated_at
    }
    matches ||--o{ match_predictions : "match_id"
    model_versions ||--o{ match_predictions : "model_version_id"
    match_predictions ||--o{ prediction_outcomes : "match_prediction_id"
    market_types ||--o{ prediction_outcomes : "market_type_id"
    market_types ||--o{ market_type_outcomes : "market_type_id"
    match_predictions ||--o{ prediction_scorelines : "match_prediction_id"
    matches ||--o{ match_previews : "match_id"
    match_predictions |o--o{ match_previews : "match_prediction_id"
```

| Таблица | MVP | Назначение | Ключевые поля / ограничения |
|---------|-----|------------|------------------------------|
| `model_versions` | да | Версия модели (Poisson v1 → ML позже) | `code` (`poisson_v1`), `version`, `is_active`; нужно, чтобы сравнивать качество моделей и не терять историю |
| `match_predictions` | да | **Один прогон модели по матчу** — заголовок снимка | `kind`: `pre_match` (обновляется до kickoff) \| `locked` (снимок на kickoff, read-only для live/finished); `is_current` — актуальный для показа (partial unique на матч); `expected_*_goals` — λ Пуассона (ожидаемый тотал на странице); **`p_home` / `p_draw` / `p_away`** `numeric(5,4)` — денормализованный заголовок исхода 1X2 для карточек ленты (пишется в одной транзакции с `prediction_outcomes`, где остаётся источником правды для picks) — список матчей читает прогноз **одним JOIN** вместо трёх строк рынка; partial UNIQUE (`match_id`) `WHERE is_current`; `locked_at`. Старые прогоны **не удаляются**: на них ссылаются picks |
| `market_types` | да | Справочник рынков (карточка «События») | `code`: `result_1x2`, `total_goals`, `btts`, `double_chance`, `handicap`, `halftime_fulltime`, `total_corners`, `total_yellow_cards`, `total_red_cards`, …; `category`: `results` \| `totals` \| `goals` \| `corners` \| `yellows` \| `reds` \| `handicap` (табы Исходы · Тоталы · Голы · Угловые · ЖК · КК); `period`: `full_time` \| `first_half` \| `second_half`; `subject`: `match` \| `home_team` \| `away_team` (позже `tie` — рынок «пройдёт дальше»); `has_line` — рынок с линией (тотал 2.5); `is_popular` — для сортировки «Популярные»; `name` — EN, переводы в `name_i18n` ([i18n.md](i18n.md)) |
| `market_type_outcomes` | да | Допустимые исходы рынка (ключ + EN-подпись + переводы) | `outcome_key`: `home`/`draw`/`away`, `over`/`under`, `yes`/`no`, `1_1`/`1_X`/… (тайм/матч); UNIQUE (`market_type_id`, `outcome_key`); порядок отображения; `label` — EN («Home win»), переводы в `label_i18n` |
| `prediction_outcomes` | да | **Вероятность конкретного исхода рынка в конкретном прогоне** — это то, что показывает UI и на что ставят picks | UNIQUE (`match_prediction_id`, `market_type_id`, `line`, `outcome_key`) (`line` NULL → использовать `COALESCE` / `NULLS NOT DISTINCT`); `probability numeric(5,4)`; группа исходов одного рынка в сумме = 1; `is_hit` / `resolved_at` — «зашло / мимо» после финала (для `finished`); строки **неизменяемы** после записи (новый прогон = новый `match_predictions`) |
| `prediction_scorelines` | да | Сетка точных счетов (0..6 × 0..6) для «возможного счёта» и топ-счетов | UNIQUE (`match_prediction_id`, `home_goals`, `away_goals`); хранить полную сетку или топ-N — решает модель; сумма ≈ 1 |
| `match_previews` | да | AI-превью (2–4 предложения) + факты/инсайты | `locale` (`ru`); `facts` jsonb — список 4–6 пунктов; `generator` — модель/версия промпта; блок скрывается, если записи нет |

**Как это связано с UI:**

- «Прогноз исхода» (П1 · Н · П2 + счёт) → `prediction_outcomes` рынка `result_1x2` + `prediction_scorelines`.
- Рынки в «Событиях» → `prediction_outcomes` с `market_types`; сортировка Лучшие / Худшие — по `probability`; «Популярные» — `market_types.is_popular` + число picks.
- До kickoff — текущий прогон, может обновляться; на kickoff job ставит `kind = locked` — live/finished показывают его (read-only).
- Пустое состояние «Вероятности пока считаются» = у матча нет прогона с `is_current`.

---

## 6. Users, picks и рейтинг

```mermaid
erDiagram
    users {
        bigint id PK
        varchar name
        varchar email UK
        timestamptz email_verified_at
        varchar password
        varchar role
        timestamptz created_at
    }
    social_accounts {
        bigint id PK
        bigint user_id FK
        varchar provider
        varchar provider_id
        varchar avatar
    }
    picks {
        bigint id PK
        bigint user_id FK
        bigint match_id FK
        bigint prediction_outcome_id FK
        bigint market_type_id FK
        varchar outcome_key
        numeric line
        numeric probability_at_pick
        varchar status
        smallint points
        timestamptz picked_at
        timestamptz superseded_at
        timestamptz resolved_at
    }
    leaderboard_entries {
        bigint id PK
        bigint user_id FK
        varchar period_type
        varchar period_key
        bigint competition_id FK
        integer rank
        integer points
        integer picks_count
        integer correct_count
        smallint streak
        timestamptz computed_at
    }
    match_comments {
        bigint id PK
        bigint match_id FK
        bigint user_id FK
        bigint parent_id FK
        text body
        timestamptz deleted_at
    }
    users ||--o{ social_accounts : "user_id"
    users ||--o{ picks : "user_id"
    matches ||--o{ picks : "match_id"
    prediction_outcomes ||--o{ picks : "prediction_outcome_id"
    market_types ||--o{ picks : "market_type_id"
    users ||--o{ leaderboard_entries : "user_id"
    competitions |o--o{ leaderboard_entries : "competition_id"
    matches ||--o{ match_comments : "match_id"
    users ||--o{ match_comments : "user_id"
    match_comments |o--o{ match_comments : "parent_id"
```

| Таблица | MVP | Назначение | Ключевые поля / ограничения |
|---------|-----|------------|------------------------------|
| `users` | да (есть) | Аккаунты. `name` — ник в рейтинге (может быть кириллицей с пробелами; в URL не используется — только `users.id`) | Таблица создана ранее; миграцией `add_role_and_locale_to_users_table` добавлены `role` (`user` \| `admin`, по умолчанию `user`) и `locale` (NULL — определяется по cookie / `Accept-Language`, решение № 30); уникальность ника — [принятое решение](open-questions.md) |
| `social_accounts` | да (есть) | Вход через Яндекс / VK | UNIQUE (`provider`, `provider_id`) — уже в миграции |
| `picks` | да | Выбор пользователя: **1 событие на матч**; после подтверждения **изменить нельзя** | Ссылается на `prediction_outcome_id` — неизменяемую строку снимка; `probability_at_pick` — копия (вероятность модели на момент выбора, нужна для очков и профиля); `market_type_id`/`outcome_key`/`line` — денормализация для быстрых агрегатов («частые события»); `status`: `pending` \| `won` \| `lost` \| `void`; `points` = `round(100 × (1 − probability_at_pick))` при `won`, иначе 0 (формула — `RatingRules::points()`); `superseded_at` — для void/истории (не для пользовательской замены); **partial UNIQUE (`user_id`, `match_id`) WHERE `superseded_at IS NULL`**; `resolved_at` — когда посчитан результат. Принимать pick можно только пока `matches.status = scheduled` и `now() < kickoff_at` и нет активного pick (проверка в `PlacePick`/`CancelPick`). Индексы: (`user_id`, `picked_at` DESC) — профиль/история, (`match_id`) `WHERE status = 'pending'` — резолв после матча; «выбрали N%» — счётчики в Redis, не `COUNT(*)` на запрос ([performance.md](performance.md#что-кэшируем-redis)) |
| `leaderboard_entries` | да | Материализованные места/очки по окнам | `period_type`: `week` \| `month` \| `season` \| `all_time`; `period_key`: `2026-W47`, `2026-11`, `2026/27`, `all`; `competition_id` NULL = «все лиги» (MVP — только NULL), потом фильтр по лиге без смены схемы; UNIQUE (`period_type`, `period_key`, `competition_id`, `user_id`) (NULL — `NULLS NOT DISTINCT`, PG15+); `rank`, `points`, `picks_count`, `correct_count`, `streak`; `computed_at`. Пересчитывается job'ом после резолва picks; индексы: (`period_type`, `period_key`, `competition_id`, `rank`) `INCLUDE (points, picks_count, correct_count, streak)` — топ-N без сортировки, (`user_id`, `period_type`, `period_key`) — место пользователя |
| `match_comments` | позже | Тред комментариев под матчем | `parent_id` для ответов; `deleted_at` — мягкое удаление; писать только авторизованным |

**Рейтинг:** точка истины — `picks.points` и `picks.resolved_at`. Рейтинг **не обнуляется**; «неделя / месяц / сезон» — окна по времени над одними и теми же picks. Сезон рейтинга (1 авг — 31 июл) вычисляется кодом (`RatingSeason`) и пишется как `period_key`, отдельной таблицы сезонов рейтинга нет. Резолв: job после `matches.status = finished` выставляет `prediction_outcomes.is_hit`, затем `picks.status/points`, затем пересчёт `leaderboard_entries`. История **мест** во времени хранится только в той мере, в какой окна дают срезы (`period_key`); графика рейтинга в MVP нет.

---

## 7. Источники данных и маппинг

```mermaid
erDiagram
    source_providers {
        bigint id PK
        varchar code UK
        varchar name
        varchar kind
        boolean is_active
        jsonb config
    }
    competition_sources {
        bigint id PK
        bigint competition_id FK
        bigint source_provider_id FK
        smallint priority
        boolean is_enabled
        jsonb settings
    }
    external_ids {
        bigint id PK
        bigint source_provider_id FK
        varchar entity_type
        bigint entity_id
        varchar external_id
        varchar external_url
        varchar matched_by
        timestamptz last_seen_at
        bigint last_ingestion_run_id FK
        jsonb meta
    }
    team_aliases {
        bigint id PK
        bigint team_id FK
        bigint source_provider_id FK
        varchar alias
        varchar locale
    }
    ingestion_runs {
        bigint id PK
        bigint source_provider_id FK
        bigint competition_id FK
        varchar kind
        varchar status
        timestamptz started_at
        timestamptz finished_at
        jsonb stats
        text error
    }
    ingestion_run_errors {
        bigint id PK
        bigint ingestion_run_id FK
        varchar entity_type
        varchar external_id
        bigint entity_id
        varchar phase
        text message
        jsonb context
        timestamptz created_at
    }
    source_providers ||--o{ external_ids : "source_provider_id"
    source_providers ||--o{ competition_sources : "source_provider_id"
    competitions ||--o{ competition_sources : "competition_id"
    teams ||--o{ team_aliases : "team_id"
    source_providers |o--o{ team_aliases : "source_provider_id"
    source_providers ||--o{ ingestion_runs : "source_provider_id"
    competitions |o--o{ ingestion_runs : "competition_id"
    ingestion_runs ||--o{ ingestion_run_errors : "ingestion_run_id"
    ingestion_runs |o--o{ external_ids : "last_ingestion_run_id"
```

| Таблица | MVP | Назначение | Ключевые поля / ограничения |
|---------|-----|------------|------------------------------|
| `source_providers` | да | Источники: парсер сайта, платный API, ручной ввод | `code` (`scraper_xxx`, `api_xxx`, `manual`), `kind`: `scraper` \| `api` \| `manual`; `config` jsonb — базовый URL, лимиты, **без секретов** (секреты — в env) |
| `competition_sources` | да | Какой провайдер питает какую лигу и в каком приоритете | UNIQUE (`competition_id`, `source_provider_id`); `priority` (меньше — приоритетнее при конфликте), `is_enabled`; `settings` — внешний код лиги, частота опроса. Включение лиги = строка тут + `competitions.ingest_enabled = true` (витринный `status` — отдельно) |
| `external_ids` | да | **Единый маппинг сущностей:** (провайдер, тип сущности, внешний id) → наш `id` | UNIQUE (`source_provider_id`, `entity_type`, `external_id`); индекс (`entity_type`, `entity_id`); `entity_type`: `country` \| `competition` \| `season` \| `stage` \| `round` \| `tie` \| `team` \| `venue` \| `player` \| `coach` \| `referee` \| `match` \| `market_type`; `matched_by`: `auto` \| `manual` \| `alias`; `last_seen_at` — когда источник последний раз отдал сущность (и для чистки); `last_ingestion_run_id` — FK на последний прогон, затронувший эту строку (`ON DELETE SET NULL`); `meta` — сырой признак для отладки. Полиморфная связь без FK: целостность проверяет приложение (morph map); при смене источника для той же сущности появляется вторая строка с другим `source_provider_id` |
| `team_aliases` | да | Названия команд для автосопоставления (кириллица/латиница, «Spartak Moscow» / «Спартак») | UNIQUE (`team_id`, `alias`, `source_provider_id`) (провайдер NULL — общий алиас); нормализованная форма (lower, без пробелов/диакритики) считается в коде |
| `ingestion_runs` | да | Журнал запусков (парсер/API/ручной ввод): провайдер, статус, счётчики | `kind`: `schedule` \| `match_stats` \| `lineups` \| `live`; `status`: `running` \| `ok` \| `failed` \| `partial`; `started_at`/`finished_at`; `stats` jsonb — **контракт счётчиков** `created / updated / unchanged / skipped / failed / unmatched`, `by_entity` по типам сущностей, `context.trigger` ([ingestion.md](../architecture/ingestion.md#счётчики--ingestion_runsstats-jsonb-фиксированный-контракт)); `error` — причина падения прогона целиком. Для мониторинга, админки и отката, без бизнес-логики |
| `ingestion_run_errors` | да | Ошибки **по конкретным сущностям** внутри прогона (одна строка — один сбой) | FK `ingestion_run_id` (`ON DELETE CASCADE`); `entity_type` (значение `ExternalEntityType`, nullable), `external_id` (id в источнике), `entity_id` (наш id, если известен); `phase`: `fetch` \| `parse` \| `normalize` \| `match` \| `upsert`; `message`; `context` jsonb (фрагмент входа, без секретов); только `created_at`. Индексы: (`ingestion_run_id`), (`entity_type`, `external_id`) — «ошибки по сущности». Лимит ~1000 строк на прогон, retention 90 дней |

**Поток записи:** **В БД пишет только Laravel** ([№ 36](open-questions.md)). Laravel создаёт прогон и команду в RabbitMQ → Go-коллектор забирает данные у SStats.net и возвращает нормализованный результат в RabbitMQ → Laravel consumer ищет `external_ids` (нет — пробует `team_aliases` / ручной разбор очереди несматченных) → upsert в доменные таблицы по нашему id → обновляет `last_seen_at` и `last_ingestion_run_id`; ошибки по сущностям (в т.ч. присланные Go) пишет в `ingestion_run_errors`, итог — в `ingestion_runs.stats`. Подробный поток, идемпотентность и что видно в админке — [../architecture/ingestion.md](../architecture/ingestion.md). Хранение сырых payload'ов (`raw_payloads`) — **позже**, лучше вне основной БД (S3/объектное хранилище) или с retention.

---

## Сводка таблиц (для миграций)

| Домен | Таблицы |
|-------|---------|
| География / соревнования | `countries`, `competitions`, `seasons`, `stages`, `stage_groups`, `stage_teams`, `rounds`, `ties` |
| Клубы / люди | `teams`, `venues`, `players`, `squad_memberships`, `player_absences`, `coaches`, `referees` |
| Матчи | `matches`, `match_teams`, `match_lineups`, `match_events`, `match_team_stats`, `match_player_stats` |
| Таблицы и срезы | `standings`, `standing_zones`, `player_season_stats`, `team_season_stats` (позже) |
| Прогнозы | `model_versions`, `match_predictions`, `market_types`, `market_type_outcomes`, `prediction_outcomes`, `prediction_scorelines`, `match_previews` |
| Пользователи | `users`*, `social_accounts`*, `picks`, `leaderboard_entries`, `match_comments` (позже) |
| Источники | `source_providers`, `competition_sources`, `external_ids`, `team_aliases`, `ingestion_runs`, `ingestion_run_errors` |

\* уже мигрированы. Итого новых таблиц: **41** (из них «позже» — `match_comments`, `team_season_stats`). Отдельных таблиц переводов нет: переводы — jsonb `*_i18n` в самих таблицах ([i18n.md](i18n.md)); `entity_translations` — возможное расширение, не входит в счёт.
