<?php

namespace App\Services\Matches;

use App\Domains\Competitions\StandingsVisibility;
use App\Domains\Matches\DayFilter;
use App\Domains\Matches\LeagueSelection;
use App\Domains\Matches\LeagueTable;
use App\Domains\Matches\TeamForm;
use App\Enums\CompetitionStatus;
use App\Http\Responses\Matches\LeaguePayload;
use App\Http\Responses\Matches\MatchesIndexResponse;
use App\Http\Responses\Matches\MatchRowPayload;
use App\Models\Competition;
use App\Models\User;
use App\Repositories\CompetitionCatalogRepository;
use App\Repositories\MatchCatalogRepository;
use App\Repositories\PickRepository;

/** Главная: лиги из БД, матчи выбранного дня выбранных лиг, виджеты по первой выбранной лиге. */
class BuildMatchesIndex
{
    private const STANDINGS_WIDGET_ROWS = 8;

    private const SCORERS_WIDGET_ROWS = 5;

    private const HOT_SCORERS_WIDGET_ROWS = 5;

    private const LEADING_SCORERS_WIDGET_ROWS = 5;

    /** Порог минут за год для «Скорострелов»: около трёх полных матчей, иначе лидирует один гол за считанные минуты. */
    private const HOT_SCORERS_MIN_MINUTES = 300;

    public function __construct(
        private readonly CompetitionCatalogRepository $competitions,
        private readonly MatchCatalogRepository $matches,
        private readonly PickRepository $picks,
    ) {}

    public function handle(mixed $leagueInput, ?string $dateInput, ?string $periodInput, ?User $user = null): MatchesIndexResponse
    {
        $visible = $this->competitions->listVisible();
        $active = $visible->where('status', CompetitionStatus::Live)->keyBy('slug');
        $activeSlugs = $active->keys()->all();

        $selection = LeagueSelection::resolve($leagueInput, $activeSlugs);
        $day = DayFilter::resolve($dateInput, $periodInput);

        $selectedSlugs = $selection->effective($activeSlugs);
        $competitionIds = $active
            ->filter(fn (Competition $c) => in_array($c->slug, $selectedSlugs, true))
            ->pluck('id')
            ->all();

        $listed = $this->matches->listInWindow($competitionIds, $day->windowStart(), $day->windowEnd());
        $form = new TeamForm($this->matches->finishedForTeams(
            $listed->flatMap(fn ($m) => [$m->home_team_id, $m->away_team_id])->unique()->values()->all(),
        ));

        $previews = $this->matches->previewsForMatches($listed->pluck('id')->all(), (string) config('matchiq.ui_locale'));
        $matchIds = $listed->pluck('id')->map(fn ($id) => (int) $id)->all();
        $popularity = $this->picks->popularityForMatches($matchIds);
        $userPicks = $user === null
            ? collect()
            : $this->picks->activeForMatches($user->id, $matchIds);

        $widgetSlug = $selection->widgetSlug($activeSlugs);

        return new MatchesIndexResponse(
            leagues: $visible->map(fn (Competition $c) => LeaguePayload::make($c))->values()->all(),
            matches: $listed->map(fn ($m) => MatchRowPayload::make(
                $m,
                $form,
                $previews->get($m->id),
                $popularity[$m->id] ?? [],
                $userPicks->get($m->id),
            ))->values()->all(),
            selection: $selection,
            day: $day,
            widgets: $this->widgets(
                $widgetSlug === null ? null : $active->get($widgetSlug),
                $this->hotScorers($active->pluck('id')->all()),
                $this->leadingScorers($active->pluck('id')->all()),
            ),
        );
    }

    /**
     * Таблица считается по сыгранным матчам; бомбардиры лиги — из событий матчей.
     * Скорострелы (минут на гол) и бомбардиры кросс-лига — за год, не зависят от выбранной лиги (в правом рейле свёрнуты).
     *
     * @param  list<array{pos: int, player: string, team: string, team_id: int, league: string, league_id: string, tournament_id: int, country: string, country_code: ?string, goals: int, minutes: int, goals_per_90: float, minutes_per_goal: int}>  $hotScorers
     * @param  list<array{pos: int, player: string, team: string, team_id: int, league: string, league_id: string, tournament_id: int, country: string, country_code: ?string, goals: int, minutes: int}>  $leadingScorers
     * @return array<string, mixed>
     */
    private function widgets(?Competition $competition, array $hotScorers, array $leadingScorers): array
    {
        $empty = [
            'league' => null,
            'showStandings' => false,
            'standings' => [],
            'scorers' => [],
            'hotScorers' => $hotScorers,
            'leadingScorers' => $leadingScorers,
        ];

        if ($competition === null) {
            return $empty;
        }

        $showStandings = StandingsVisibility::visible($competition);
        $season = $this->matches->currentSeason($competition->id);
        if ($season === null) {
            return ['league' => $this->widgetLeague($competition), 'showStandings' => $showStandings] + $empty;
        }

        $locale = config('matchiq.ui_locale');
        $standings = [];
        if ($showStandings) {
            $table = array_slice(
                LeagueTable::compute($this->matches->finishedInSeason($season->id)),
                0,
                self::STANDINGS_WIDGET_ROWS,
            );
            $teams = $this->matches->teamsByIds(array_column($table, 'team_id'));

            $standings = array_map(fn (array $row) => [
                'pos' => $row['pos'],
                'team' => $teams[$row['team_id']]->localized('name', $locale),
                'team_id' => $row['team_id'],
                'played' => $row['played'],
                'gd' => $row['gd'],
                'pts' => $row['pts'],
            ], $table);
        }

        $scorers = [];
        foreach ($this->matches->topScorers($season->id, self::SCORERS_WIDGET_ROWS) as $i => $row) {
            $scorers[] = [
                'pos' => $i + 1,
                'player' => $row['player']->localized('name', $locale),
                'team' => $row['team']->localized('name', $locale),
                'goals' => $row['goals'],
            ];
        }

        return [
            'league' => $this->widgetLeague($competition),
            'showStandings' => $showStandings,
            'standings' => $standings,
            'scorers' => $scorers,
            'hotScorers' => $hotScorers,
            'leadingScorers' => $leadingScorers,
        ];
    }

    /**
     * «Скорострелы»: кто быстрее забивает за последние 12 месяцев среди всех активных лиг
     * (голы и минуты из `match_player_stats`, порог — HOT_SCORERS_MIN_MINUTES).
     * Ранжирование — по goals/minutes; в UI колонка «Мин/Г» = minutes_per_goal.
     *
     * @param  list<int>  $competitionIds
     * @return list<array{pos: int, player: string, team: string, team_id: int, league: string, league_id: string, tournament_id: int, country: string, country_code: ?string, goals: int, minutes: int, goals_per_90: float, minutes_per_goal: int}>
     */
    private function hotScorers(array $competitionIds): array
    {
        $locale = (string) config('matchiq.ui_locale');
        $rows = $this->matches->fastScorersSince(
            $competitionIds,
            now()->subYear(),
            self::HOT_SCORERS_MIN_MINUTES,
            self::HOT_SCORERS_WIDGET_ROWS,
        );

        return array_map(function (array $row, int $i) use ($locale) {
            $league = LeaguePayload::make($row['competition']);

            return [
                'pos' => $i + 1,
                'player' => $row['player']->localized('name', $locale),
                'team' => $row['team']->localized('name', $locale),
                'team_id' => $row['team']->id,
                'league' => $league['short'] ?: $league['name'],
                'league_id' => $league['id'],
                'tournament_id' => $league['tournament_id'],
                'country' => $league['country'],
                'country_code' => $league['country_code'],
                'goals' => $row['goals'],
                'minutes' => $row['minutes'],
                'goals_per_90' => $row['goals_per_90'],
                'minutes_per_goal' => $row['minutes_per_goal'],
            ];
        }, $rows, array_keys($rows));
    }

    /**
     * «Бомбардиры»: кто забил больше всех за последние 12 месяцев среди всех активных лиг
     * (сумма голов из `match_player_stats`; не Гол/90).
     *
     * @param  list<int>  $competitionIds
     * @return list<array{pos: int, player: string, team: string, team_id: int, league: string, league_id: string, tournament_id: int, country: string, country_code: ?string, goals: int, minutes: int}>
     */
    private function leadingScorers(array $competitionIds): array
    {
        $locale = (string) config('matchiq.ui_locale');
        $rows = $this->matches->leadingScorersSince(
            $competitionIds,
            now()->subYear(),
            self::LEADING_SCORERS_WIDGET_ROWS,
        );

        return array_map(function (array $row, int $i) use ($locale) {
            $league = LeaguePayload::make($row['competition']);

            return [
                'pos' => $i + 1,
                'player' => $row['player']->localized('name', $locale),
                'team' => $row['team']->localized('name', $locale),
                'team_id' => $row['team']->id,
                'league' => $league['short'] ?: $league['name'],
                'league_id' => $league['id'],
                'tournament_id' => $league['tournament_id'],
                'country' => $league['country'],
                'country_code' => $league['country_code'],
                'goals' => $row['goals'],
                'minutes' => $row['minutes'],
            ];
        }, $rows, array_keys($rows));
    }

    /** @return array<string, mixed> */
    private function widgetLeague(Competition $competition): array
    {
        $league = LeaguePayload::make($competition);

        return [
            'id' => $league['id'],
            'label' => LeaguePayload::label($competition),
            'short' => $league['short'],
            'country' => $league['country'],
            'country_code' => $league['country_code'],
            'tournament_id' => $league['tournament_id'],
        ];
    }
}
