<?php

namespace App\Http\Responses\Matches;

use Illuminate\Contracts\Support\Responsable;
use Inertia\Inertia;

final readonly class MatchShowResponse implements Responsable
{
    /**
     * @param  array<string, mixed>  $match
     * @param  list<array<string, mixed>>  $standings
     * @param  list<array<string, mixed>>  $formBlocks
     * @param  array<string, mixed>|null  $matchCenter
     * @param  list<string>  $insights
     * @param  list<array<string, mixed>>  $markets
     * @param  array<string, mixed>|null  $userPick
     * @param  array{home: list<array<string, mixed>>, away: list<array<string, mixed>>}  $trends
     * @param  array<string, mixed>  $goalProfile
     * @param  array{match: list<array<string, mixed>>, first_half: list<array<string, mixed>>, second_half: list<array<string, mixed>>}  $comparison
     * @param  array{tournament: ?array, last5: ?array, last10: ?array}  $homeAway
     * @param  array{home: list<array<string, mixed>>, away: list<array<string, mixed>>}  $scorers
     * @param  array{home: ?array, away: ?array}  $bestPlayers
     * @param  array{home: list<array<string, mixed>>, away: list<array<string, mixed>>}  $absences
     * @param  array{scale: int, scored: list<array<string, mixed>>, conceded: list<array<string, mixed>>}  $goalMinutes
     * @param  array<string, mixed>|null  $sourceIds  только суперадмин: db + sstats + flashscore + pari
     */
    public function __construct(
        private array $match,
        private ?string $preview,
        private array $insights,
        private array $standings,
        private array $formBlocks,
        private ?array $matchCenter,
        private ?string $returnLeague,
        private array $markets = [],
        private ?array $userPick = null,
        private bool $pickOpen = false,
        private array $trends = ['home' => [], 'away' => []],
        private array $goalProfile = ['averages' => null, 'ht_ft' => [], 'halves' => null],
        private array $comparison = ['match' => [], 'first_half' => [], 'second_half' => []],
        private array $homeAway = ['tournament' => null, 'last5' => null, 'last10' => null],
        private array $scorers = ['home' => [], 'away' => []],
        private array $bestPlayers = ['home' => null, 'away' => null],
        private array $absences = ['home' => [], 'away' => []],
        private array $goalMinutes = ['scale' => 12, 'scored' => [], 'conceded' => []],
        private ?array $sourceIds = null,
    ) {}

    public function toResponse($request)
    {
        return Inertia::render('Matches/Show', [
            'match' => $this->match,
            'preview' => $this->preview,
            'insights' => $this->insights,
            'markets' => $this->markets,
            'comparison' => $this->comparison,
            'homeAway' => $this->homeAway,
            'standings' => $this->standings,
            'scorers' => $this->scorers,
            'bestPlayers' => $this->bestPlayers,
            'absences' => $this->absences,
            'goalMinutes' => $this->goalMinutes,
            'formBlocks' => $this->formBlocks,
            'trends' => $this->trends,
            'goalProfile' => $this->goalProfile,
            'refereeStats' => null,
            'comments' => [],
            'matchCenter' => $this->matchCenter,
            'userPick' => $this->userPick,
            'pickOpen' => $this->pickOpen,
            'returnLeague' => $this->returnLeague,
            'sourceIds' => $this->sourceIds,
        ])->toResponse($request);
    }
}
