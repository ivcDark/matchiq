<?php

namespace Tests\Unit\Domains\Competitions;

use App\Domains\Competitions\StandingsVisibility;
use App\Models\Competition;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StandingsVisibilityTest extends TestCase
{
    public function test_null_competition_is_hidden(): void
    {
        $this->assertFalse(StandingsVisibility::visible(null));
    }

    #[DataProvider('knockoutCups')]
    public function test_knockout_cup_slugs_hide_table_by_default(string $slug): void
    {
        $cup = new Competition(['slug' => $slug, 'show_standings' => null]);
        $this->assertFalse(StandingsVisibility::visible($cup));
    }

    public static function knockoutCups(): array
    {
        return array_map(
            fn (string $slug) => [$slug],
            StandingsVisibility::KNOCKOUT_ONLY_SLUGS,
        );
    }

    public function test_league_and_russian_cup_show_table_by_default(): void
    {
        $this->assertTrue(StandingsVisibility::visible(new Competition(['slug' => 'premier-league', 'show_standings' => null])));
        $this->assertTrue(StandingsVisibility::visible(new Competition(['slug' => 'russian-cup', 'show_standings' => null])));
    }

    public function test_admin_flag_overrides_slug_list(): void
    {
        $hiddenLeague = new Competition(['slug' => 'premier-league', 'show_standings' => false]);
        $forcedCup = new Competition(['slug' => 'fa-cup', 'show_standings' => true]);

        $this->assertFalse(StandingsVisibility::visible($hiddenLeague));
        $this->assertTrue(StandingsVisibility::visible($forcedCup));
    }
}
