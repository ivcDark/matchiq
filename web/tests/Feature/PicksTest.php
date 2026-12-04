<?php

namespace Tests\Feature;

use App\Enums\MatchStatus;
use App\Enums\PickStatus;
use App\Models\FootballMatch;
use App\Models\MarketType;
use App\Models\MatchPrediction;
use App\Models\MatchTeamStat;
use App\Models\Pick;
use App\Models\PredictionOutcome;
use App\Models\User;
use App\Services\Picks\ResolveMatchPicks;
use App\Services\Predictions\GenerateMatchPredictions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Concerns\CreatesLeagueData;
use Tests\TestCase;

class PicksTest extends TestCase
{
    use CreatesLeagueData, RefreshDatabase;

    private FootballMatch $match;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-27 12:00:00');
        $this->createLeague();
        $this->match = $this->match('zenit', 'spartak', '2026-11-27 16:00:00');
        app(GenerateMatchPredictions::class)->handle($this->match);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function outcome(string $code, string $key, ?float $line = null, ?FootballMatch $match = null): PredictionOutcome
    {
        $type = MarketType::where('code', $code)->firstOrFail();

        return PredictionOutcome::query()
            ->where('market_type_id', $type->id)
            ->where('outcome_key', $key)
            ->when($line, fn ($q) => $q->where('line', $line))
            ->whereHas('matchPrediction', fn ($q) => $q->where('match_id', ($match ?? $this->match)->id)->where('is_current', true))
            ->firstOrFail();
    }

    private function place(User $user, PredictionOutcome $outcome, ?FootballMatch $match = null)
    {
        return $this->actingAs($user)->post(route('picks.store', ($match ?? $this->match)->id), ['prediction_outcome_id' => $outcome->id]);
    }

    public function test_generate_creates_current_snapshot_with_all_markets(): void
    {
        $prediction = MatchPrediction::where('match_id', $this->match->id)->sole();

        $this->assertTrue($prediction->is_current);
        $this->assertSame(28, $prediction->outcomes()->count());
        $this->assertGreaterThan(0, $prediction->scorelines()->count());
        $this->assertNotNull($prediction->p_home);

        $this->assertNull(app(GenerateMatchPredictions::class)->handle($this->match));
        $this->assertSame(1, MatchPrediction::count());

        $second = app(GenerateMatchPredictions::class)->handle($this->match, force: true);
        $this->assertTrue($second->is_current);
        $this->assertSame(1, MatchPrediction::where('is_current', true)->count());
    }

    public function test_generate_skips_started_and_finished_matches(): void
    {
        $finished = $this->match('cska', 'dynamo', '2026-11-20 16:00:00', [1, 0]);
        $live = $this->match('spartak', 'cska', '2026-11-27 11:00:00', null, 1, ['status' => MatchStatus::Live]);

        $this->assertNull(app(GenerateMatchPredictions::class)->handle($finished));
        $this->assertNull(app(GenerateMatchPredictions::class)->handle($live));
    }

    public function test_generate_command_fills_upcoming_matches(): void
    {
        $other = $this->match('cska', 'dynamo', '2026-11-28 16:00:00');

        $this->artisan('predictions:generate', ['--days' => 3])->assertSuccessful();

        $this->assertTrue(MatchPrediction::where('match_id', $other->id)->where('is_current', true)->exists());
        $this->assertSame(2, MatchPrediction::count());
    }

    public function test_show_exposes_markets_for_guest_without_pick(): void
    {
        $this->get(route('matches.show', $this->match->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Matches/Show')
                ->where('pickOpen', true)
                ->where('userPick', null)
                ->has('markets', 13)
                ->where('markets.0.code', 'result_1x2')
                ->where('markets.0.name', 'Исход матча')
                ->where('markets.0.outcomes.0.label', 'П1')
                ->has('markets.0.outcomes.0.prob')
                ->has('markets.0.outcomes.0.points')
                ->where('markets.0.outcomes.0.popular_pct', null)
                ->where('markets.0.outcomes.0.picks_count', null));
    }

    public function test_guest_cannot_place_a_pick(): void
    {
        $outcome = $this->outcome('btts', 'yes');

        $this->post(route('picks.store', $this->match->id), ['prediction_outcome_id' => $outcome->id])
            ->assertRedirect(route('login'));

        $this->assertSame(0, Pick::count());
    }

    public function test_user_places_pick_with_probability_snapshot(): void
    {
        $user = User::factory()->create();
        $outcome = $this->outcome('total_goals', 'over', 2.5);

        $this->place($user, $outcome)->assertRedirect()->assertSessionHasNoErrors();

        $pick = Pick::sole();
        $this->assertSame($user->id, $pick->user_id);
        $this->assertSame($this->match->id, $pick->match_id);
        $this->assertSame($outcome->id, $pick->prediction_outcome_id);
        $this->assertSame('over', $pick->outcome_key);
        $this->assertSame(PickStatus::Pending, $pick->status);
        $this->assertEquals($outcome->probability, $pick->probability_at_pick);

        $pct = (int) round((float) $outcome->probability * 100);
        $this->actingAs($user)->get(route('matches.show', $this->match->id))->assertInertia(fn ($page) => $page
            ->where('userPick.outcome_id', $outcome->id)
            ->where('userPick.label', 'ТБ 2.5')
            ->where('userPick.market', 'Тотал голов 2.5')
            ->where('userPick.status', 'pending')
            ->where('userPick.probability', $pct)
            ->where('userPick.potential_points', 100 - $pct)
            ->where('markets.3.outcomes.0.popular_pct', 100)
            ->where('markets.3.outcomes.1.popular_pct', 0)
            ->where('markets.3.popular_pct', 100)
            ->where('markets.3.outcomes.0.picks_count', 1)
            ->where('markets.3.outcomes.1.picks_count', 0)
            ->where('markets.3.picks_count', 1));

        $this->actingAs($user)->get('/')->assertInertia(fn ($page) => $page
            ->where('matches.0.user_pick.outcome_id', $outcome->id)
            ->where('matches.0.user_pick.label', 'ТБ 2.5')
            ->where('matches.0.user_pick.status', 'pending')
            ->where('matches.0.top_market.picks_total', 1)
            ->has('matches.0.top_market.points')
            ->has('matches.0.top_market.popular_pct'));
    }

    public function test_confirmed_pick_cannot_be_changed_or_cancelled(): void
    {
        $user = User::factory()->create();
        $first = $this->outcome('btts', 'yes');
        $other = $this->outcome('result_1x2', 'home');

        $this->place($user, $first)->assertRedirect()->assertSessionHasNoErrors();

        $this->place($user, $other)
            ->assertRedirect()
            ->assertSessionHasErrors(['pick' => 'Прогноз уже сохранён и изменить его нельзя.']);

        $this->place($user, $first)->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($user)->delete(route('picks.destroy', $this->match->id))
            ->assertRedirect()
            ->assertSessionHasErrors(['pick' => 'Прогноз уже сохранён и изменить его нельзя.']);

        $this->assertSame(1, Pick::count());
        $this->assertSame(1, Pick::active()->count());
        $pick = Pick::active()->sole();
        $this->assertSame($first->id, $pick->prediction_outcome_id);
        $this->assertSame('yes', $pick->outcome_key);
        $this->assertSame(PickStatus::Pending, $pick->status);
        $this->assertNull($pick->superseded_at);

        $this->actingAs($user)->get(route('matches.show', $this->match->id))->assertInertia(fn ($page) => $page
            ->where('userPick.outcome_id', $first->id)
            ->where('userPick.status', 'pending'));
    }

    public function test_first_pick_on_match_succeeds_and_home_lists_it_readonly(): void
    {
        $user = User::factory()->create();
        $outcome = $this->outcome('btts', 'no');

        $this->place($user, $outcome)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, Pick::active()->count());
        $this->actingAs($user)->get('/')->assertInertia(fn ($page) => $page
            ->where('matches.0.user_pick.outcome_id', $outcome->id)
            ->where('matches.0.user_pick.label', 'Нет')
            ->where('matches.0.user_pick.status', 'pending'));
    }

    public function test_pick_is_closed_after_kickoff_and_for_foreign_outcome(): void
    {
        $user = User::factory()->create();
        $outcome = $this->outcome('btts', 'yes');

        $other = $this->match('cska', 'dynamo', '2026-11-28 16:00:00');
        app(GenerateMatchPredictions::class)->handle($other);
        $this->place($user, $outcome, $other)->assertSessionHasErrors('pick');

        Carbon::setTestNow('2026-11-27 16:01:00');
        $this->place($user, $outcome)->assertSessionHasErrors('pick');
        $this->actingAs($user)->delete(route('picks.destroy', $this->match->id))->assertSessionHasErrors('pick');

        $this->assertSame(0, Pick::count());
        $this->actingAs($user)->get(route('matches.show', $this->match->id))
            ->assertInertia(fn ($page) => $page->where('pickOpen', false));
    }

    public function test_resolve_awards_points_for_hit_and_zero_for_miss(): void
    {
        $winner = User::factory()->create();
        $loser = User::factory()->create();
        $over = $this->outcome('total_goals', 'over', 2.5);
        $under = $this->outcome('total_goals', 'under', 2.5);
        $this->place($winner, $over);
        $this->place($loser, $under);

        $this->match->update(['status' => MatchStatus::Finished, 'home_goals' => 2, 'away_goals' => 1]);
        $result = app(ResolveMatchPicks::class)->handle($this->match->fresh());

        $this->assertSame(['resolved' => 2, 'pending' => 0, 'void' => 0], $result);

        $won = Pick::where('user_id', $winner->id)->sole();
        $this->assertSame(PickStatus::Won, $won->status);
        $this->assertSame(100 - (int) round((float) $over->probability * 100), $won->points);
        $this->assertNotNull($won->resolved_at);

        $lost = Pick::where('user_id', $loser->id)->sole();
        $this->assertSame(PickStatus::Lost, $lost->status);
        $this->assertSame(0, $lost->points);

        $this->assertTrue($over->fresh()->is_hit);
        $this->assertFalse($under->fresh()->is_hit);

        $this->assertSame(['resolved' => 0, 'pending' => 0, 'void' => 0], app(ResolveMatchPicks::class)->handle($this->match->fresh()));

        $this->actingAs($winner)->get(route('matches.show', $this->match->id))->assertInertia(fn ($page) => $page
            ->where('pickOpen', false)
            ->where('userPick.status', 'won')
            ->where('userPick.points', $won->points)
            ->where('markets.3.outcomes.0.hit', true)
            ->where('markets.3.outcomes.1.hit', false));
    }

    public function test_resolve_waits_for_stats_needed_by_the_market(): void
    {
        $user = User::factory()->create();
        $this->place($user, $this->outcome('total_corners', 'over', 9.5));
        $this->match->update(['status' => MatchStatus::Finished, 'home_goals' => 1, 'away_goals' => 0]);

        $this->assertSame(['resolved' => 0, 'pending' => 1, 'void' => 0], app(ResolveMatchPicks::class)->handle($this->match->fresh()));

        $this->actingAs($user)->get(route('matches.show', $this->match->id))->assertInertia(fn ($page) => $page
            ->where('pickOpen', false)
            ->where('userPick.status', 'pending')
            ->where('userPick.points', 0));

        foreach (['zenit' => 6, 'spartak' => 5] as $team => $corners) {
            MatchTeamStat::create([
                'match_id' => $this->match->id, 'team_id' => $this->teams[$team]->id, 'period' => 'full_time',
                'corners' => $corners, 'yellow_cards' => 1, 'red_cards' => 0,
            ]);
        }

        $this->assertSame(1, app(ResolveMatchPicks::class)->handle($this->match->fresh())['resolved']);
        $this->assertSame(PickStatus::Won, Pick::sole()->status);
    }

    public function test_cancelled_match_voids_picks_without_points(): void
    {
        $user = User::factory()->create();
        $this->place($user, $this->outcome('btts', 'yes'));
        $this->match->update(['status' => MatchStatus::Cancelled]);

        $this->artisan('picks:resolve')->assertSuccessful();

        $pick = Pick::sole();
        $this->assertSame(PickStatus::Void, $pick->status);
        $this->assertSame(0, $pick->points);
    }

    public function test_resolve_command_picks_up_finished_matches(): void
    {
        $user = User::factory()->create();
        $this->place($user, $this->outcome('result_1x2', 'home'));
        $this->match->update(['status' => MatchStatus::Finished, 'home_goals' => 3, 'away_goals' => 0]);

        $this->artisan('picks:resolve')->assertSuccessful();

        $this->assertSame(PickStatus::Won, Pick::sole()->status);
        $this->assertGreaterThan(0, Pick::sole()->points);
    }

    public function test_me_lists_own_picks_and_points(): void
    {
        $user = User::factory()->create();
        $this->place($user, $this->outcome('btts', 'yes'));
        $this->match->update(['status' => MatchStatus::Finished, 'home_goals' => 1, 'away_goals' => 1]);
        $this->artisan('picks:resolve');

        $this->actingAs($user)->get('/me')->assertInertia(fn ($page) => $page
            ->where('profile.points', Pick::sole()->points)
            ->has('picks', 1)
            ->where('picks.0.match', 'Зенит — Спартак')
            ->where('picks.0.status', 'won'));
    }

    public function test_public_user_profile_lists_live_picks_without_private_fields(): void
    {
        $user = User::factory()->create(['name' => 'public_tipster']);
        $this->place($user, $this->outcome('btts', 'yes'));
        $this->match->update(['status' => MatchStatus::Finished, 'home_goals' => 1, 'away_goals' => 1]);
        $this->artisan('picks:resolve');

        $points = Pick::sole()->points;

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->get('/users/'.$user->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Users/Show')
                ->where('profile.id', $user->id)
                ->where('profile.nick', 'public_tipster')
                ->where('profile.is_me', false)
                ->where('profile.points', $points)
                ->where('profile.rank', 1)
                ->has('picks', 1)
                ->where('picks.0.match', 'Зенит — Спартак')
                ->where('picks.0.league', 'РПЛ')
                ->where('picks.0.status', 'won')
                ->where('picks.0.points', $points)
                ->where('bestPick.match', 'Зенит — Спартак')
                ->where('bestPick.points', $points)
                ->where('championships.0.name', 'РПЛ')
                ->missing('profile.email')
                ->missing('profile.has_password'));
    }
}
