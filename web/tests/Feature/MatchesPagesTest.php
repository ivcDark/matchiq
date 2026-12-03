<?php

namespace Tests\Feature;

use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Enums\ExternalEntityType;
use App\Enums\MarketCategory;
use App\Enums\MarketSubject;
use App\Enums\MatchEventType;
use App\Enums\MatchStatus;
use App\Enums\SourceProviderCode;
use App\Enums\StageType;
use App\Enums\StatsPeriod;
use App\Models\Competition;
use App\Models\Country;
use App\Models\ExternalId;
use App\Models\FootballMatch;
use App\Models\MatchEvent;
use App\Models\MatchPlayerStat;
use App\Models\MarketType;
use App\Models\MatchPrediction;
use App\Models\MatchPreview;
use App\Models\MatchTeamStat;
use App\Models\ModelVersion;
use App\Models\Player;
use App\Models\Round;
use App\Models\Season;
use App\Models\Stage;
use App\Models\Team;
use App\Models\User;
use App\Repositories\SourceProviderRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MatchesPagesTest extends TestCase
{
    use RefreshDatabase;

    private Country $country;

    private Competition $competition;

    private Season $season;

    private Stage $stage;

    private Round $round;

    /** @var array<string, Team> */
    private array $teams = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-27 12:00:00');

        $this->country = Country::create(['code' => 'RU', 'name' => 'Russia', 'name_i18n' => ['ru' => 'Россия']]);
        $this->competition = $this->makeCompetition('premier-league', 'Premier League', ['ru' => 'Премьер-лига'], CompetitionStatus::Live, 10, 'RPL', ['ru' => 'РПЛ']);
        $this->season = Season::create([
            'competition_id' => $this->competition->id, 'label' => '2026-2027', 'slug' => '2026-2027', 'is_current' => true,
        ]);
        $this->stage = Stage::create([
            'season_id' => $this->season->id, 'name' => 'Main', 'type' => StageType::League, 'cycles' => 2, 'has_standings' => true,
        ]);
        $this->round = Round::create(['stage_id' => $this->stage->id, 'number' => 5, 'type' => 'matchday']);

        foreach ([['zenit', 'Zenit', 'Зенит'], ['spartak', 'Spartak Moscow', 'Спартак'], ['cska', 'CSKA Moscow', 'ЦСКА']] as [$slug, $name, $ru]) {
            $this->teams[$slug] = Team::create([
                'country_id' => $this->country->id, 'slug' => $slug, 'name' => $name, 'name_i18n' => ['ru' => $ru],
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @param  array<string, string>  $nameI18n */
    private function makeCompetition(string $slug, string $name, array $nameI18n, CompetitionStatus $status, int $sort, ?string $short = null, array $shortI18n = []): Competition
    {
        return Competition::create([
            'country_id' => $this->country->id, 'slug' => $slug, 'name' => $name, 'name_i18n' => $nameI18n,
            'short_name' => $short, 'short_name_i18n' => $shortI18n,
            'type' => CompetitionType::League, 'status' => $status, 'sort_order' => $sort,
        ]);
    }

    /** @param  array<string, mixed>  $attrs */
    private function makeMatch(string $home, string $away, string $kickoff, MatchStatus $status = MatchStatus::Scheduled, ?array $score = null, array $attrs = []): FootballMatch
    {
        return FootballMatch::create($attrs + [
            'competition_id' => $this->competition->id,
            'season_id' => $this->season->id,
            'stage_id' => $this->stage->id,
            'round_id' => $this->round->id,
            'home_team_id' => $this->teams[$home]->id,
            'away_team_id' => $this->teams[$away]->id,
            'kickoff_at' => $kickoff,
            'status' => $status,
            'home_goals' => $score[0] ?? null,
            'away_goals' => $score[1] ?? null,
        ]);
    }

    public function test_index_lists_real_leagues_and_matches_for_the_day(): void
    {
        $this->makeMatch('zenit', 'spartak', '2026-11-27 16:00:00');
        $this->makeMatch('cska', 'zenit', '2026-11-27 13:00:00', MatchStatus::Finished, [2, 1]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Matches/Index')
                ->where('selectedLeagues', ['all'])
                ->where('period', 'today')
                ->where('date', '2026-11-27')
                ->has('leagues', 1)
                ->where('leagues.0.id', 'premier-league')
                ->where('leagues.0.country', 'Россия')
                ->where('leagues.0.country_code', 'RU')
                ->where('leagues.0.name', 'Премьер-лига')
                ->where('leagues.0.short', 'РПЛ')
                ->where('leagues.0.status', 'live')
                ->has('matches', 2)
                ->where('matches.0.home', 'ЦСКА')
                ->where('matches.0.away', 'Зенит')
                ->where('matches.0.status', 'finished')
                ->where('matches.0.score_home', 2)
                ->where('matches.0.score_away', 1)
                ->where('matches.0.league_id', 'premier-league')
                ->where('matches.1.home', 'Зенит')
                ->where('matches.1.away', 'Спартак')
                ->where('matches.1.score_home', null)
                ->where('matches.1.prob_home', null)
                ->where('matches.1.top_market', null)
                ->where('matches.1.top_markets', [])
                ->where('matches.1.preview', null)
                ->where('widgets.league.label', 'Россия · Премьер-лига')
                ->where('widgets.league.tournament_id', $this->competition->id));
    }

    public function test_home_links_to_tournament_and_clubs_resolve_to_real_pages(): void
    {
        $this->makeMatch('zenit', 'spartak', '2026-11-01 16:00:00', MatchStatus::Finished, [3, 0]);
        $this->makeMatch('zenit', 'cska', '2026-11-27 16:00:00');

        $props = $this->get('/')->viewData('page')['props'];

        $tournamentId = $props['widgets']['league']['tournament_id'];
        $this->assertNotNull($tournamentId);
        $this->get(route('tournaments.show', $tournamentId))->assertOk()->assertInertia(fn ($page) => $page
            ->component('Tournaments/Show')->where('tournament.id', $tournamentId));

        $this->assertNotEmpty($props['widgets']['standings']);
        foreach ($props['widgets']['standings'] as $row) {
            $this->assertIsInt($row['team_id']);
            $this->get(route('clubs.show', $row['team_id']))->assertOk()->assertInertia(fn ($page) => $page
                ->component('Clubs/Show')->where('club.id', $row['team_id'])->where('club.name', $row['team']));
        }

        $index = file_get_contents(resource_path('js/Pages/Matches/Index.vue'));
        $this->assertStringContainsString("route('clubs.show', row.team_id)", $index);
        $this->assertStringContainsString("route('tournaments.show', widgets.league.tournament_id)", $index);
    }

    public function test_index_hidden_competitions_are_not_exposed(): void
    {
        $hidden = $this->makeCompetition('secret', 'Secret Cup', [], CompetitionStatus::Hidden, 0);
        $this->makeCompetition('soon-league', 'Soon League', [], CompetitionStatus::Soon, 50);
        FootballMatch::create([
            'competition_id' => $hidden->id, 'season_id' => $this->season->id, 'stage_id' => $this->stage->id,
            'home_team_id' => $this->teams['zenit']->id, 'away_team_id' => $this->teams['cska']->id,
            'kickoff_at' => '2026-11-27 15:00:00', 'status' => MatchStatus::Scheduled,
        ]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('leagues', 2)
                ->where('leagues.0.id', 'premier-league')
                ->where('leagues.1.id', 'soon-league')
                ->where('leagues.1.status', 'soon')
                ->has('matches', 0));
    }

    public function test_index_today_is_the_app_timezone_day(): void
    {
        $this->makeMatch('zenit', 'spartak', '2026-11-26 23:30:00');
        $this->makeMatch('cska', 'zenit', '2026-11-27 23:00:00');
        $this->makeMatch('spartak', 'cska', '2026-11-28 00:30:00');

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('appTimezone', 'Europe/Moscow')
                ->where('period', 'today')
                ->has('matches', 1)
                ->where('matches.0.home', 'ЦСКА')
                ->where('matches.0.kickoff_at', '2026-11-27T23:00:00+03:00'));

        $this->get('/?period=tomorrow')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('matches', 1)->where('matches.0.home', 'Спартак'));
    }

    public function test_index_filters_by_date(): void
    {
        $this->makeMatch('zenit', 'spartak', '2026-11-28 11:00:00');
        $this->makeMatch('cska', 'spartak', '2026-12-10 11:00:00');

        $this->get('/?date=2026-11-28')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('period', 'tomorrow')
                ->where('date', '2026-11-28')
                ->has('matches', 1)
                ->where('matches.0.away', 'Спартак'));

        $this->get('/?date=2026-12-10')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('period', null)
                ->where('date', '2026-12-10')
                ->has('matches', 1)
                ->where('matches.0.home', 'ЦСКА'));
    }

    public function test_index_period_and_invalid_filters_fall_back(): void
    {
        $this->get('/?period=yesterday')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('period', 'yesterday')->where('date', '2026-11-26'));

        $this->get('/?period=upcoming&date=garbage&league=nope,all')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('period', 'tomorrow')
                ->where('selectedLeagues', ['all']));
    }

    public function test_index_league_filter_accepts_csv_and_array_and_drops_soon(): void
    {
        $this->makeCompetition('soon-league', 'Soon League', [], CompetitionStatus::Soon, 50);

        foreach (['/?league=premier-league,soon-league', '/?league[]=premier-league&league[]=soon-league'] as $url) {
            $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->where('selectedLeagues', ['premier-league']));
        }

        $this->get('/?league=soon-league')->assertOk()
            ->assertInertia(fn ($page) => $page->where('selectedLeagues', ['all']));
    }

    public function test_index_league_filter_limits_matches(): void
    {
        $other = $this->makeCompetition('other', 'Other League', [], CompetitionStatus::Live, 20);
        $this->makeMatch('zenit', 'spartak', '2026-11-27 16:00:00');
        FootballMatch::create([
            'competition_id' => $other->id, 'season_id' => $this->season->id, 'stage_id' => $this->stage->id,
            'home_team_id' => $this->teams['cska']->id, 'away_team_id' => $this->teams['spartak']->id,
            'kickoff_at' => '2026-11-27 17:00:00', 'status' => MatchStatus::Scheduled,
        ]);

        $this->get('/?league=other')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('selectedLeagues', ['other'])
                ->has('matches', 1)
                ->where('matches.0.league_id', 'other')
                ->where('widgets.league.id', 'other'));

        $this->get('/')->assertInertia(fn ($page) => $page->has('matches', 2));
    }

    public function test_index_form_and_table_widget_come_from_played_matches(): void
    {
        $this->makeMatch('zenit', 'spartak', '2026-11-01 16:00:00', MatchStatus::Finished, [3, 0]);
        $this->makeMatch('cska', 'zenit', '2026-11-08 16:00:00', MatchStatus::Finished, [1, 1]);
        $this->makeMatch('zenit', 'cska', '2026-11-27 16:00:00');

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('matches', 1)
                ->where('matches.0.form_home', ['В', 'Н'])
                ->where('matches.0.form_away', ['Н'])
                ->where('widgets.showStandings', true)
                ->has('widgets.standings', 3)
                ->where('widgets.standings.0.team', 'Зенит')
                ->where('widgets.standings.0.team_id', $this->teams['zenit']->id)
                ->where('widgets.standings.2.team_id', $this->teams['spartak']->id)
                ->where('widgets.standings.0.pts', 4)
                ->where('widgets.standings.0.played', 2)
                ->where('widgets.standings.0.gd', 3)
                ->where('widgets.standings.2.team', 'Спартак')
                ->where('widgets.scorers', [])
                ->where('widgets.hotScorers', [])
                ->where('widgets.leadingScorers', [])
                ->missing('widgets.news'));
    }

    public function test_knockout_cup_hides_standings_widget_and_match_table(): void
    {
        $cup = Competition::create([
            'country_id' => $this->country->id,
            'slug' => 'copa-del-rey',
            'name' => 'Copa del Rey',
            'name_i18n' => ['ru' => 'Кубок Испании'],
            'short_name' => 'Copa',
            'short_name_i18n' => ['ru' => 'Кубок Испании'],
            'type' => CompetitionType::Cup,
            'status' => CompetitionStatus::Live,
            'sort_order' => 160,
        ]);
        $season = Season::create([
            'competition_id' => $cup->id, 'label' => '2026-2027', 'slug' => '2026-2027', 'is_current' => true,
        ]);
        $stage = Stage::create([
            'season_id' => $season->id, 'name' => 'Knockout', 'type' => StageType::Knockout, 'has_standings' => false,
        ]);
        $round = Round::create(['stage_id' => $stage->id, 'number' => 1, 'type' => 'knockout_round']);

        FootballMatch::create([
            'competition_id' => $cup->id, 'season_id' => $season->id, 'stage_id' => $stage->id, 'round_id' => $round->id,
            'home_team_id' => $this->teams['zenit']->id, 'away_team_id' => $this->teams['spartak']->id,
            'kickoff_at' => '2026-11-01 16:00:00', 'status' => MatchStatus::Finished, 'home_goals' => 2, 'away_goals' => 1,
        ]);
        $live = FootballMatch::create([
            'competition_id' => $cup->id, 'season_id' => $season->id, 'stage_id' => $stage->id, 'round_id' => $round->id,
            'home_team_id' => $this->teams['zenit']->id, 'away_team_id' => $this->teams['cska']->id,
            'kickoff_at' => '2026-11-27 16:00:00', 'status' => MatchStatus::Scheduled,
        ]);

        $this->get('/?league=copa-del-rey')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('widgets.league.id', 'copa-del-rey')
                ->where('widgets.showStandings', false)
                ->where('widgets.standings', []));

        $this->get('/matches/'.$live->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('standings', []));

        $this->get('/tournaments/'.$cup->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('showStandings', false)
                ->where('standings', [])
                ->where('standingsByContext.overall', []));
    }

    public function test_index_scorers_widget_counts_goals_from_events(): void
    {
        $match = $this->makeMatch('zenit', 'spartak', '2026-11-01 16:00:00', MatchStatus::Finished, [2, 0]);
        $player = Player::create(['country_id' => $this->country->id, 'slug' => 'glushenkov', 'name' => 'M. Glushenkov', 'name_i18n' => ['ru' => 'М. Глушенков']]);
        foreach ([MatchEventType::Goal, MatchEventType::PenaltyGoal, MatchEventType::OwnGoal] as $i => $type) {
            MatchEvent::create([
                'match_id' => $match->id, 'team_id' => $this->teams['zenit']->id, 'player_id' => $player->id,
                'type' => $type, 'minute' => 10 + $i, 'sort_order' => $i,
            ]);
        }

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('widgets.scorers', 1)
                ->where('widgets.scorers.0.player', 'М. Глушенков')
                ->where('widgets.scorers.0.team', 'Зенит')
                ->where('widgets.scorers.0.goals', 2));
    }

    public function test_index_hot_scorers_widget_ranks_goals_per_minute_with_minutes_threshold(): void
    {
        $recent = $this->makeMatch('zenit', 'spartak', now()->subMonth()->toDateTimeString(), MatchStatus::Finished, [3, 0]);
        $recent2 = $this->makeMatch('zenit', 'spartak', now()->subMonths(2)->toDateTimeString(), MatchStatus::Finished, [3, 0]);
        $old = $this->makeMatch('zenit', 'spartak', now()->subYears(2)->toDateTimeString(), MatchStatus::Finished, [1, 0]);
        $upcoming = $this->makeMatch('zenit', 'spartak', now()->addDay()->toDateTimeString());

        $make = fn (string $slug, ?string $ru = null) => Player::create([
            'country_id' => $this->country->id, 'slug' => $slug, 'name' => $slug,
            'name_i18n' => $ru === null ? null : ['ru' => $ru],
        ]);
        $glushenkov = $make('glushenkov', 'М. Глушенков');
        $workhorse = $make('workhorse', 'Трудяга');
        $cameo = $make('cameo', 'Эпизодист');
        $oldTimer = $make('old-timer', 'Из прошлого');
        $scoreless = $make('scoreless', 'Без голов');

        $stats = [
            [$recent, $glushenkov, 'zenit', 150, 2],
            [$recent2, $glushenkov, 'zenit', 180, 1],
            [$recent, $workhorse, 'zenit', 300, 2],
            [$recent2, $workhorse, 'zenit', 300, 0],
            [$recent, $cameo, 'zenit', 5, 1],
            [$old, $oldTimer, 'zenit', 900, 9],
            [$upcoming, $oldTimer, 'zenit', 90, 5],
            [$recent, $scoreless, 'zenit', 400, 0],
        ];
        foreach ($stats as [$match, $player, $team, $minutes, $goals]) {
            MatchPlayerStat::create([
                'match_id' => $match->id, 'team_id' => $this->teams[$team]->id, 'player_id' => $player->id,
                'minutes' => $minutes, 'goals' => $goals,
            ]);
        }

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('widgets.hotScorers', 2)
                ->where('widgets.hotScorers.0.pos', 1)
                ->where('widgets.hotScorers.0.player', 'М. Глушенков')
                ->where('widgets.hotScorers.0.team', 'Зенит')
                ->where('widgets.hotScorers.0.team_id', $this->teams['zenit']->id)
                ->where('widgets.hotScorers.0.tournament_id', $this->competition->id)
                ->where('widgets.hotScorers.0.league', fn ($league) => is_string($league) && $league !== '')
                ->where('widgets.hotScorers.0.goals', 3)
                ->where('widgets.hotScorers.0.minutes', 330)
                ->where('widgets.hotScorers.0.goals_per_90', 0.82)
                ->where('widgets.hotScorers.0.minutes_per_goal', 110)
                ->where('widgets.hotScorers.1.player', 'Трудяга')
                ->where('widgets.hotScorers.1.goals', 2)
                ->where('widgets.hotScorers.1.minutes', 600)
                ->where('widgets.hotScorers.1.goals_per_90', 0.3));
    }

    public function test_index_leading_scorers_widget_ranks_by_total_goals_across_leagues(): void
    {
        $recent = $this->makeMatch('zenit', 'spartak', now()->subMonth()->toDateTimeString(), MatchStatus::Finished, [3, 0]);
        $recent2 = $this->makeMatch('zenit', 'spartak', now()->subMonths(2)->toDateTimeString(), MatchStatus::Finished, [2, 0]);
        $old = $this->makeMatch('zenit', 'spartak', now()->subYears(2)->toDateTimeString(), MatchStatus::Finished, [5, 0]);

        $other = $this->makeCompetition('fnl', 'First League', ['ru' => 'ФНЛ'], CompetitionStatus::Live, 20, 'ФНЛ', ['ru' => 'ФНЛ']);
        $otherSeason = Season::create([
            'competition_id' => $other->id, 'label' => '2026-2027', 'slug' => 'fnl-2026-2027', 'is_current' => true,
        ]);
        $otherStage = Stage::create([
            'season_id' => $otherSeason->id, 'name' => 'Main', 'type' => StageType::League, 'cycles' => 2, 'has_standings' => true,
        ]);
        $otherRound = Round::create(['stage_id' => $otherStage->id, 'number' => 1, 'type' => 'matchday']);
        $otherMatch = FootballMatch::create([
            'competition_id' => $other->id,
            'season_id' => $otherSeason->id,
            'stage_id' => $otherStage->id,
            'round_id' => $otherRound->id,
            'home_team_id' => $this->teams['cska']->id,
            'away_team_id' => $this->teams['spartak']->id,
            'kickoff_at' => now()->subWeeks(3),
            'status' => MatchStatus::Finished,
            'home_goals' => 1,
            'away_goals' => 0,
        ]);

        $make = fn (string $slug, ?string $ru = null) => Player::create([
            'country_id' => $this->country->id, 'slug' => $slug, 'name' => $slug,
            'name_i18n' => $ru === null ? null : ['ru' => $ru],
        ]);
        $sniper = $make('sniper', 'Снайпер');
        $volume = $make('volume', 'Объёмный');
        $oldTimer = $make('old-volume', 'Из прошлого');
        $scoreless = $make('blank', 'Без голов');

        foreach ([
            [$recent, $sniper, 'zenit', 90, 2],
            [$recent2, $sniper, 'zenit', 90, 1],
            [$recent, $volume, 'zenit', 300, 4],
            [$otherMatch, $volume, 'cska', 90, 1],
            [$old, $oldTimer, 'zenit', 900, 12],
            [$recent, $scoreless, 'zenit', 400, 0],
        ] as [$match, $player, $team, $minutes, $goals]) {
            MatchPlayerStat::create([
                'match_id' => $match->id, 'team_id' => $this->teams[$team]->id, 'player_id' => $player->id,
                'minutes' => $minutes, 'goals' => $goals,
            ]);
        }

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('widgets.leadingScorers', 2)
                ->where('widgets.leadingScorers.0.pos', 1)
                ->where('widgets.leadingScorers.0.player', 'Объёмный')
                ->where('widgets.leadingScorers.0.goals', 5)
                ->where('widgets.leadingScorers.0.team', 'Зенит')
                ->where('widgets.leadingScorers.0.team_id', $this->teams['zenit']->id)
                ->where('widgets.leadingScorers.0.tournament_id', $this->competition->id)
                ->where('widgets.leadingScorers.0.league', fn ($league) => is_string($league) && $league !== '')
                ->where('widgets.leadingScorers.1.player', 'Снайпер')
                ->where('widgets.leadingScorers.1.goals', 3));
    }

    public function test_index_row_exposes_logos_top_markets_and_preview(): void
    {
        $this->teams['zenit']->update(['logo_url' => 'https://img.test/zenit.png']);
        $version = ModelVersion::create(['code' => 'poisson_v1', 'name' => 'Poisson', 'version' => '1']);
        $match = $this->makeMatch('zenit', 'spartak', '2026-11-27 16:00:00');
        $prediction = MatchPrediction::create([
            'match_id' => $match->id, 'model_version_id' => $version->id, 'is_current' => true,
            'p_home' => 0.5, 'p_draw' => 0.3, 'p_away' => 0.2, 'generated_at' => now(),
        ]);

        $totals = MarketType::create([
            'code' => 'total_goals', 'category' => MarketCategory::Totals, 'name' => 'Total goals', 'name_i18n' => ['ru' => 'Тотал голов'],
            'period' => StatsPeriod::FullTime, 'subject' => MarketSubject::Match, 'has_line' => true, 'is_popular' => true,
        ]);
        $totals->outcomes()->createMany([
            ['outcome_key' => 'over', 'label' => 'Over', 'label_i18n' => ['ru' => 'ТБ'], 'sort_order' => 1],
            ['outcome_key' => 'under', 'label' => 'Under', 'label_i18n' => ['ru' => 'ТМ'], 'sort_order' => 2],
        ]);
        $results = MarketType::create([
            'code' => 'result_1x2', 'category' => MarketCategory::Results, 'name' => 'Match result',
            'name_i18n' => ['ru' => 'Исход матча'],
            'period' => StatsPeriod::FullTime, 'subject' => MarketSubject::Match, 'has_line' => false, 'is_popular' => false,
        ]);
        $results->outcomes()->createMany([
            ['outcome_key' => 'home', 'label' => 'Home', 'label_i18n' => ['ru' => 'П1'], 'sort_order' => 1],
            ['outcome_key' => 'draw', 'label' => 'Draw', 'label_i18n' => ['ru' => 'Ничья'], 'sort_order' => 2],
            ['outcome_key' => 'away', 'label' => 'Away', 'label_i18n' => ['ru' => 'П2'], 'sort_order' => 3],
        ]);
        $prediction->outcomes()->createMany([
            ['market_type_id' => $totals->id, 'outcome_key' => 'over', 'line' => 2.5, 'probability' => 0.67],
            ['market_type_id' => $totals->id, 'outcome_key' => 'under', 'line' => 2.5, 'probability' => 0.33],
            ['market_type_id' => $results->id, 'outcome_key' => 'home', 'line' => null, 'probability' => 0.5],
            ['market_type_id' => $results->id, 'outcome_key' => 'draw', 'line' => null, 'probability' => 0.3],
            ['market_type_id' => $results->id, 'outcome_key' => 'away', 'line' => null, 'probability' => 0.2],
        ]);
        MatchPreview::create([
            'match_id' => $match->id, 'match_prediction_id' => $prediction->id, 'locale' => 'ru',
            'preview_text' => 'Зенит дома фаворит. Спартак пропускает мало.', 'generated_at' => now(),
        ]);

        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->where('matches.0.home_logo', 'https://img.test/zenit.png')
            ->where('matches.0.away_logo', null)
            ->where('matches.0.top_market.label', 'ТБ 2.5')
            ->where('matches.0.top_market.market', 'Тотал голов')
            ->where('matches.0.top_market.prob', 67)
            ->where('matches.0.top_market.points', 33)
            ->where('matches.0.top_market.popular_pct', null)
            ->where('matches.0.top_market.picks_total', 0)
            ->has('matches.0.top_market.outcome_id')
            ->where('matches.0.user_pick', null)
            ->has('matches.0.top_markets', 2)
            ->where('matches.0.pick_open', true)
            ->where('matches.0.result_outcomes.home.label', 'П1')
            ->where('matches.0.result_outcomes.home.prob', 50)
            ->where('matches.0.result_outcomes.home.points', 50)
            ->where('matches.0.result_outcomes.draw.label', 'Ничья')
            ->where('matches.0.result_outcomes.away.label', 'П2')
            ->has('matches.0.result_outcomes.home.id')
            ->where('matches.0.preview', 'Зенит дома фаворит. Спартак пропускает мало.'));
    }

    public function test_index_does_not_expose_unverified_model_hit_rate(): void
    {
        $this->get('/')->assertInertia(fn ($page) => $page
            ->missing('modelStats'));
    }

    public function test_index_without_active_leagues_returns_empty_lists(): void
    {
        $this->competition->update(['status' => CompetitionStatus::Hidden]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('leagues', 0)
                ->has('matches', 0)
                ->where('widgets.league', null)
                ->where('widgets.standings', []));
    }

    public function test_show_returns_404_for_unknown_match(): void
    {
        $this->get('/matches/999')->assertNotFound();
    }

    public function test_show_scheduled_match_has_real_header_and_explicit_empty_blocks(): void
    {
        $this->makeMatch('zenit', 'spartak', '2026-11-01 16:00:00', MatchStatus::Finished, [3, 0]);
        $match = $this->makeMatch('zenit', 'spartak', '2026-11-28 16:00:00');

        $this->get('/matches/'.$match->id.'?league=premier-league')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Matches/Show')
                ->where('match.id', $match->id)
                ->where('match.home', 'Зенит')
                ->where('match.away', 'Спартак')
                ->where('match.league', 'Россия · Премьер-лига')
                ->where('match.league_short', 'РПЛ')
                ->where('match.status', 'scheduled')
                ->where('match.round', '5 тур')
                ->where('match.venue', null)
                ->where('match.referee', null)
                ->where('match.weather', null)
                ->where('match.home_club_id', $this->teams['zenit']->id)
                ->where('match.away_club_id', $this->teams['spartak']->id)
                ->where('match.form_home', ['В'])
                ->where('match.form_away', ['П'])
                ->where('returnLeague', 'premier-league')
                ->missing('forecast')
                ->where('preview', null)
                ->where('matchCenter', null)
                ->where('markets', [])
                ->where('comments', [])
                ->where('refereeStats', null)
                ->where('sourceIds', null)
                ->where('formBlocks.0.id', 'h2h')
                ->has('formBlocks', 5)
                ->has('formBlocks.0.matches', 1)
                ->where('formBlocks.0.matches.0.result', 'В')
                ->where('formBlocks.0.matches.0.home', 'Зенит')
                ->where('formBlocks.0.matches.0.competition', 'РПЛ')
                ->has('standings', 2)
                ->where('standings.0.team', 'Зенит')
                ->where('standings.0.highlight', true)
                ->where('standings.0.pts', 3)
                ->has('trends.home', 5)
                ->has('trends.away', 5)
                ->where('trends.home.0.key', 'scored')
                ->where('goalProfile.averages.home.gf', 3)
                ->where('goalProfile.averages.away.ga', 3)
                ->has('comparison.match')
                ->where('comparison.match.0.key', 'goals')
                ->where('comparison.match.0.home', 3)
                ->where('comparison.match.0.away', 0)
                ->where('homeAway.last5.home.context', 'дома')
                ->where('homeAway.last5.home.gf', 3)
                ->where('goalMinutes.scored', []));
    }

    public function test_show_hides_source_ids_from_regular_user(): void
    {
        $match = $this->makeMatch('zenit', 'spartak', '2026-11-28 16:00:00');
        $user = User::factory()->create(['is_superadmin' => false]);

        $this->actingAs($user)->get('/matches/'.$match->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('sourceIds', null));
    }

    public function test_show_exposes_source_ids_only_to_superadmin(): void
    {
        $match = $this->makeMatch('zenit', 'spartak', '2026-11-28 16:00:00');
        $providers = app(SourceProviderRepository::class);
        $sstats = $providers->ensure(SourceProviderCode::SstatsApi);
        $flashscore = $providers->ensure(SourceProviderCode::Flashscore);
        $pari = $providers->ensure(SourceProviderCode::Pari);

        $this->linkExternal($sstats->id, ExternalEntityType::Competition, $this->competition->id, '235');
        $this->linkExternal($flashscore->id, ExternalEntityType::Competition, $this->competition->id, 'jizXHcsM');
        $this->linkExternal($pari->id, ExternalEntityType::Competition, $this->competition->id, '80073');

        $this->linkExternal($sstats->id, ExternalEntityType::Match, $match->id, '1563072');
        $this->linkExternal($flashscore->id, ExternalEntityType::Match, $match->id, 'xWXoFJwP');
        $this->linkExternal($pari->id, ExternalEntityType::Match, $match->id, '66244605');

        $this->linkExternal($sstats->id, ExternalEntityType::Team, $this->teams['zenit']->id, '1078');
        $this->linkExternal($flashscore->id, ExternalEntityType::Team, $this->teams['zenit']->id, 'fPxiAl6T');
        $this->linkExternal($pari->id, ExternalEntityType::Team, $this->teams['zenit']->id, '420730');

        $this->linkExternal($sstats->id, ExternalEntityType::Team, $this->teams['spartak']->id, '6811');
        $this->linkExternal($flashscore->id, ExternalEntityType::Team, $this->teams['spartak']->id, 'bkQFEaqI');
        $this->linkExternal($pari->id, ExternalEntityType::Team, $this->teams['spartak']->id, '420731');

        $admin = User::factory()->create(['is_superadmin' => true]);

        $this->actingAs($admin)->get('/matches/'.$match->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('sourceIds.tournament.db', $this->competition->id)
                ->where('sourceIds.tournament.sstats', '235')
                ->where('sourceIds.tournament.flashscore', 'jizXHcsM')
                ->where('sourceIds.tournament.pari', '80073')
                ->where('sourceIds.match.db', $match->id)
                ->where('sourceIds.match.sstats', '1563072')
                ->where('sourceIds.match.flashscore', 'xWXoFJwP')
                ->where('sourceIds.match.pari', '66244605')
                ->where('sourceIds.home.db', $this->teams['zenit']->id)
                ->where('sourceIds.home.sstats', '1078')
                ->where('sourceIds.home.flashscore', 'fPxiAl6T')
                ->where('sourceIds.home.pari', '420730')
                ->where('sourceIds.away.db', $this->teams['spartak']->id)
                ->where('sourceIds.away.sstats', '6811')
                ->where('sourceIds.away.flashscore', 'bkQFEaqI')
                ->where('sourceIds.away.pari', '420731'));
    }

    private function linkExternal(int $providerId, ExternalEntityType $type, int $entityId, string $externalId): void
    {
        ExternalId::create([
            'source_provider_id' => $providerId,
            'entity_type' => $type->value,
            'entity_id' => $entityId,
            'external_id' => $externalId,
            'matched_by' => 'auto',
        ]);
    }

    public function test_show_exposes_venue_referee_weather_without_forecast_block(): void
    {
        $version = ModelVersion::create(['code' => 'poisson_v1', 'name' => 'Poisson', 'version' => '1']);
        $match = $this->makeMatch('zenit', 'spartak', '2026-11-28 16:00:00', attrs: [
            'temperature_c' => -3.5, 'wind_speed_ms' => 4.0, 'weather_condition' => 'снег',
        ]);
        MatchPrediction::create([
            'match_id' => $match->id, 'model_version_id' => $version->id, 'is_current' => true,
            'p_home' => 0.5, 'p_draw' => 0.3, 'p_away' => 0.2, 'generated_at' => now(),
        ]);

        $this->get('/matches/'.$match->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('match.weather.condition', 'снег')
                ->where('match.weather.temp_c', -3.5)
                ->missing('forecast'));

        $this->get('/?date=2026-11-28')->assertInertia(fn ($page) => $page
            ->where('matches.0.prob_home', 50)
            ->where('matches.0.prob_draw', 30)
            ->where('matches.0.prob_away', 20));
    }

    public function test_show_finished_match_without_details_has_no_match_center(): void
    {
        $match = $this->makeMatch('zenit', 'spartak', '2026-11-20 16:00:00', MatchStatus::Finished, [1, 0]);

        $this->get('/matches/'.$match->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('match.status', 'finished')
                ->where('match.score_home', 1)
                ->where('match.details_loaded', false)
                ->where('matchCenter', null));
    }

    public function test_show_finished_match_exposes_events_and_stats_from_db(): void
    {
        $match = $this->makeMatch('zenit', 'spartak', '2026-11-20 16:00:00', MatchStatus::Finished, [1, 0]);
        $scorer = Player::create(['country_id' => $this->country->id, 'slug' => 'a', 'name' => 'A. Scorer']);
        $assist = Player::create(['country_id' => $this->country->id, 'slug' => 'b', 'name' => 'B. Assist']);

        MatchEvent::create([
            'match_id' => $match->id, 'team_id' => $this->teams['zenit']->id, 'player_id' => $scorer->id,
            'related_player_id' => $assist->id, 'type' => MatchEventType::Goal, 'minute' => 33,
            'score_home' => 1, 'score_away' => 0, 'sort_order' => 1,
        ]);
        MatchEvent::create([
            'match_id' => $match->id, 'team_id' => $this->teams['spartak']->id, 'player_id' => $assist->id,
            'type' => MatchEventType::SecondYellow, 'minute' => 80, 'sort_order' => 2,
        ]);
        MatchEvent::create([
            'match_id' => $match->id, 'team_id' => $this->teams['spartak']->id, 'player_id' => $assist->id,
            'type' => MatchEventType::Var, 'minute' => 81, 'sort_order' => 3,
        ]);
        MatchEvent::create([
            'match_id' => $match->id, 'team_id' => $this->teams['zenit']->id, 'player_id' => $scorer->id,
            'related_player_id' => $assist->id, 'type' => MatchEventType::Substitution, 'minute' => 70, 'sort_order' => 4,
        ]);
        foreach (['zenit' => [55.0, 12, null], 'spartak' => [45.0, 7, null]] as $slug => [$possession, $shots, $xg]) {
            MatchTeamStat::create([
                'match_id' => $match->id, 'team_id' => $this->teams[$slug]->id, 'period' => StatsPeriod::FullTime,
                'possession_pct' => $possession, 'shots' => $shots, 'xg' => $xg,
            ]);
        }

        $this->get('/matches/'.$match->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('match.details_loaded', true)
                ->where('matchCenter.minute', null)
                ->where('matchCenter.lineups', null)
                ->where('matchCenter.best_players', null)
                ->has('matchCenter.events', 3)
                ->where('matchCenter.events.0.type', 'goal')
                ->where('matchCenter.events.0.side', 'home')
                ->where('matchCenter.events.0.player', 'A. Scorer')
                ->where('matchCenter.events.0.assist', 'B. Assist')
                ->where('matchCenter.events.0.score_home', 1)
                ->where('matchCenter.events.1.type', 'red')
                ->where('matchCenter.events.1.side', 'away')
                ->where('matchCenter.events.2.type', 'sub')
                ->where('matchCenter.events.2.player_out', 'A. Scorer')
                ->where('matchCenter.events.2.player_in', 'B. Assist')
                ->where('matchCenter.stats.first_half', null)
                ->where('matchCenter.stats.second_half', null)
                ->where('matchCenter.stats.match.0.id', 'attack')
                ->where('matchCenter.stats.match.0.rows.0.id', 'shots')
                ->where('matchCenter.stats.match.0.rows.0.home', 12)
                ->where('matchCenter.stats.match.0.rows.0.away', 7)
                ->where('matchCenter.stats.match.1.id', 'control')
                ->where('matchCenter.stats.match.1.rows.0.fmt', 'pct')
                ->where('matchCenter.stats.match.1.rows.0.home', 55));
    }
}
