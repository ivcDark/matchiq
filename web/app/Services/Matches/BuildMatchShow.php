<?php

namespace App\Services\Matches;

use App\Domains\Competitions\StandingsVisibility;
use App\Domains\Matches\LeagueTable;
use App\Domains\Matches\PrematchComparison;
use App\Domains\Matches\PrematchGoalMinutes;
use App\Domains\Matches\PrematchGoalProfile;
use App\Domains\Matches\PrematchHomeAway;
use App\Domains\Matches\PrematchTeamPlayers;
use App\Domains\Matches\PrematchTrends;
use App\Domains\Matches\TeamForm;
use App\Domains\Tournaments\PlayerName;
use App\Enums\AbsenceType;
use App\Enums\StatsPeriod;
use App\Http\Responses\Matches\FormBlocksPayload;
use App\Http\Responses\Matches\MatchCenterPayload;
use App\Http\Responses\Matches\MatchHeaderPayload;
use App\Http\Responses\Matches\MatchMarketsPayload;
use App\Http\Responses\Matches\MatchShowResponse;
use App\Http\Responses\Matches\MatchSourceIdsPayload;
use App\Http\Responses\Matches\MiniStandingsPayload;
use App\Models\FootballMatch;
use App\Models\PlayerAbsence;
use App\Models\User;
use App\Repositories\MatchCatalogRepository;
use App\Repositories\PickRepository;
use App\Repositories\SourceProviderRepository;
use App\Services\Picks\PickWindow;
use Illuminate\Support\Collection;

/** Страница матча: реальные поля матча из БД, форма/стата — по сыгранным матчам, прогноз — если он есть. */
class BuildMatchShow
{
    private const LAST5 = 5;

    private const LAST10 = 10;

    public function __construct(
        private readonly MatchCatalogRepository $matches,
        private readonly PickRepository $picks,
        private readonly SourceProviderRepository $providers,
    ) {}

    /** Возвращает null, если матча нет. */
    public function handle(int $matchId, ?string $returnLeague, ?User $user = null): ?MatchShowResponse
    {
        $match = $this->matches->findForShow($matchId);
        if ($match === null) {
            return null;
        }

        $locale = config('matchiq.ui_locale');
        $finished = $this->matches->finishedForTeams(
            [$match->home_team_id, $match->away_team_id],
            $match->kickoff_at,
        );
        $form = new TeamForm($finished);
        $matchCenter = MatchCenterPayload::make($match);
        $markets = MatchMarketsPayload::make($match->currentPrediction, $this->picks->popularity($match->id), $locale);

        $preview = $this->matches->previewFor($match->id, $locale);
        $facts = is_array($preview?->facts) ? array_values(array_filter($preview->facts, 'is_string')) : [];
        $blocks = $this->prematchBlocks($match, $form, $finished, $locale);

        return new MatchShowResponse(
            match: MatchHeaderPayload::make($match, $form, $matchCenter !== null),
            preview: $preview?->preview_text,
            insights: $facts,
            standings: $this->standings($match),
            formBlocks: FormBlocksPayload::make($match, $form),
            matchCenter: $matchCenter,
            returnLeague: $returnLeague,
            markets: $markets,
            userPick: $user === null ? null : MatchMarketsPayload::userPick($this->picks->activeFor($user->id, $match->id), $match->currentPrediction, $locale),
            pickOpen: $markets !== [] && PickWindow::isOpen($match),
            trends: $blocks['trends'],
            goalProfile: $blocks['goalProfile'],
            comparison: $blocks['comparison'],
            homeAway: $blocks['homeAway'],
            scorers: $blocks['scorers'],
            bestPlayers: $blocks['bestPlayers'],
            absences: $blocks['absences'],
            goalMinutes: $blocks['goalMinutes'],
            sourceIds: $user?->is_superadmin === true ? MatchSourceIdsPayload::make($match, $this->providers) : null,
        );
    }

    /**
     * @param  Collection<int, FootballMatch>  $finished
     * @return array{
     *     trends: array{home: list<array<string, mixed>>, away: list<array<string, mixed>>},
     *     goalProfile: array<string, mixed>,
     *     comparison: array{match: list<array<string, mixed>>, first_half: list<array<string, mixed>>, second_half: list<array<string, mixed>>},
     *     homeAway: array{tournament: ?array, last5: ?array, last10: ?array},
     *     scorers: array{home: list<array<string, mixed>>, away: list<array<string, mixed>>},
     *     bestPlayers: array{home: ?array, away: ?array},
     *     absences: array{home: list<array<string, mixed>>, away: list<array<string, mixed>>},
     *     goalMinutes: array{scale: int, scored: list<array<string, mixed>>, conceded: list<array<string, mixed>>}
     * }
     */
    private function prematchBlocks(FootballMatch $match, TeamForm $form, Collection $finished, string $locale): array
    {
        $homeId = $match->home_team_id;
        $awayId = $match->away_team_id;
        $before = $match->kickoff_at;
        $homeName = $match->homeTeam->localized('name', $locale);
        $awayName = $match->awayTeam->localized('name', $locale);

        $homeLast5 = $form->recent($homeId, $before, self::LAST5);
        $awayLast5 = $form->recent($awayId, $before, self::LAST5);
        $homeLast10 = $form->recent($homeId, $before, self::LAST10);
        $awayLast10 = $form->recent($awayId, $before, self::LAST10);

        $homeHome5 = $form->recent($homeId, $before, self::LAST5, fn (FootballMatch $m) => $m->home_team_id === $homeId);
        $awayAway5 = $form->recent($awayId, $before, self::LAST5, fn (FootballMatch $m) => $m->away_team_id === $awayId);
        $homeHome10 = $form->recent($homeId, $before, self::LAST10, fn (FootballMatch $m) => $m->home_team_id === $homeId);
        $awayAway10 = $form->recent($awayId, $before, self::LAST10, fn (FootballMatch $m) => $m->away_team_id === $awayId);
        $homeHomeTournament = $form->recent(
            $homeId,
            $before,
            50,
            fn (FootballMatch $m) => $m->home_team_id === $homeId && $m->competition_id === $match->competition_id,
        );
        $awayAwayTournament = $form->recent(
            $awayId,
            $before,
            50,
            fn (FootballMatch $m) => $m->away_team_id === $awayId && $m->competition_id === $match->competition_id,
        );

        $statMatchIds = $this->ids(array_merge(
            $homeLast5, $awayLast5, $homeHome5, $awayAway5, $homeHome10, $awayAway10, $homeHomeTournament, $awayAwayTournament,
        ));
        $fullStats = $this->matches->teamStatsByMatch($statMatchIds, StatsPeriod::FullTime);
        $firstStats = $this->matches->teamStatsByMatch($statMatchIds, StatsPeriod::FirstHalf);
        $secondStats = $this->matches->teamStatsByMatch($statMatchIds, StatsPeriod::SecondHalf);

        $historyIds = $finished->pluck('id')->all();
        $goalEvents = $this->matches->goalEventsByMatch($historyIds);

        $homeScorerRows = $this->matches->teamScorerTotals($homeId, $historyIds);
        $awayScorerRows = $this->matches->teamScorerTotals($awayId, $historyIds);
        $homeBestRow = $this->matches->teamBestPlayer($homeId, $historyIds);
        $awayBestRow = $this->matches->teamBestPlayer($awayId, $historyIds);
        $playerIds = array_values(array_unique(array_filter([
            ...$homeScorerRows->pluck('player_id')->all(),
            ...$awayScorerRows->pluck('player_id')->all(),
            $homeBestRow?->player_id,
            $awayBestRow?->player_id,
        ])));
        $players = $this->matches->playersByIds($playerIds);
        $shirts = $this->matches->openShirtNumbers([$homeId, $awayId]);

        $absences = $this->matches->activeAbsencesByTeam([$homeId, $awayId]);

        return [
            'trends' => [
                'home' => PrematchTrends::forTeam($homeId, $homeLast5),
                'away' => PrematchTrends::forTeam($awayId, $awayLast5),
            ],
            'goalProfile' => PrematchGoalProfile::make($homeName, $awayName, $homeId, $awayId, $homeLast10, $awayLast10),
            'comparison' => [
                'match' => PrematchComparison::rows($homeId, $awayId, $homeLast5, $awayLast5, $fullStats, StatsPeriod::FullTime),
                'first_half' => PrematchComparison::rows($homeId, $awayId, $homeLast5, $awayLast5, $firstStats, StatsPeriod::FirstHalf),
                'second_half' => PrematchComparison::rows($homeId, $awayId, $homeLast5, $awayLast5, $secondStats, StatsPeriod::SecondHalf),
            ],
            'homeAway' => [
                'tournament' => PrematchHomeAway::sample($homeName, $awayName, $homeId, $awayId, $homeHomeTournament, $awayAwayTournament, $fullStats),
                'last5' => PrematchHomeAway::sample($homeName, $awayName, $homeId, $awayId, $homeHome5, $awayAway5, $fullStats),
                'last10' => PrematchHomeAway::sample($homeName, $awayName, $homeId, $awayId, $homeHome10, $awayAway10, $fullStats),
            ],
            'scorers' => [
                'home' => PrematchTeamPlayers::scorers($homeScorerRows, $players, $locale),
                'away' => PrematchTeamPlayers::scorers($awayScorerRows, $players, $locale),
            ],
            'bestPlayers' => [
                'home' => PrematchTeamPlayers::best($homeBestRow, $players, $shirts, $locale),
                'away' => PrematchTeamPlayers::best($awayBestRow, $players, $shirts, $locale),
            ],
            'absences' => [
                'home' => $this->absenceRows($absences->get($homeId) ?? new Collection, $locale),
                'away' => $this->absenceRows($absences->get($awayId) ?? new Collection, $locale),
            ],
            'goalMinutes' => PrematchGoalMinutes::make($homeId, $awayId, $homeLast10, $awayLast10, $goalEvents),
        ];
    }

    /**
     * @param  Collection<int, PlayerAbsence>  $rows
     * @return list<array{player: string, reason: ?string, status: string}>
     */
    private function absenceRows(Collection $rows, string $locale): array
    {
        return $rows->map(function (PlayerAbsence $row) use ($locale) {
            return [
                'player' => PlayerName::short($row->player?->localized('name', $locale) ?? ''),
                'reason' => $row->reason,
                'status' => $row->type === AbsenceType::Doubtful ? 'doubt' : 'out',
            ];
        })->values()->all();
    }

    /** @param  list<FootballMatch>  $matches @return list<int> */
    private function ids(array $matches): array
    {
        return array_values(array_unique(array_map(fn (FootballMatch $m) => $m->id, $matches)));
    }

    /** @return list<array<string, mixed>> */
    private function standings(FootballMatch $match): array
    {
        if (! StandingsVisibility::visible($match->competition)) {
            return [];
        }

        $finished = $this->matches->finishedInSeason($match->season_id);
        $table = LeagueTable::compute($finished);
        if ($table === []) {
            return [];
        }

        $teamIds = array_column($table, 'team_id');
        $teams = $this->matches->teamsByIds($teamIds);
        $latestForm = new TeamForm($finished);

        $formByTeam = [];
        foreach ($teamIds as $teamId) {
            $formByTeam[$teamId] = array_map(fn ($r) => $r->value, $latestForm->results($teamId));
        }

        return MiniStandingsPayload::make($table, $match->home_team_id, $match->away_team_id, $teams, $formByTeam);
    }
}
