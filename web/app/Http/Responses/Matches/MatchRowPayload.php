<?php

namespace App\Http\Responses\Matches;

use App\Domains\Matches\TeamForm;
use App\Domains\Predictions\MarketCatalog;
use App\Enums\MarketCategory;
use App\Enums\MatchStatus;
use App\Models\FootballMatch;
use App\Models\MatchPreview;
use App\Models\Pick;
use App\Models\PredictionOutcome;
use App\Repositories\PickRepository;
use App\Services\Picks\PickWindow;
use App\Support\RatingRules;

final class MatchRowPayload
{
    /** Сколько «лучших событий» уходит в строку матча и в «Матч дня». */
    private const TOP_MARKETS = 3;

    /** Длина превью в строке: полный текст — на странице матча. */
    private const PREVIEW_LIMIT = 400;

    /**
     * Строка списка матчей главной. Вероятности и события — только из текущего прогноза модели, иначе null / пустой список.
     * Лучшие события: популярные рынки (кроме 1X2) по убыванию вероятности исхода.
     *
     * @return array<string, mixed>
     */
    public static function make(
        FootballMatch $match,
        TeamForm $form,
        ?MatchPreview $preview = null,
        array $popularity = [],
        ?Pick $userPick = null,
    ): array
    {
        $locale = config('matchiq.ui_locale');
        $prediction = $match->currentPrediction;
        $pct = static fn ($p): ?int => $p === null ? null : (int) round(((float) $p) * 100);
        $showProbs = $prediction !== null && $match->status !== MatchStatus::Finished;
        $markets = $showProbs ? self::topMarkets($prediction->outcomes, $popularity, (string) $locale) : [];
        $resultOutcomes = $showProbs ? self::resultOutcomes($prediction->outcomes, (string) $locale) : null;

        return [
            'id' => $match->id,
            'league_id' => $match->competition->slug,
            'home' => $match->homeTeam->localized('name', $locale),
            'away' => $match->awayTeam->localized('name', $locale),
            'home_logo' => $match->homeTeam->logo_url,
            'away_logo' => $match->awayTeam->logo_url,
            'kickoff_at' => $match->kickoff_at->toIso8601String(),
            'status' => $match->status->value,
            'minute' => $match->minute,
            'score_home' => $match->home_goals,
            'score_away' => $match->away_goals,
            'form_home' => self::letters($form, $match->home_team_id, $match),
            'form_away' => self::letters($form, $match->away_team_id, $match),
            'prob_home' => $showProbs ? $pct($prediction->p_home) : null,
            'prob_draw' => $showProbs ? $pct($prediction->p_draw) : null,
            'prob_away' => $showProbs ? $pct($prediction->p_away) : null,
            'result_outcomes' => $resultOutcomes,
            'pick_open' => $resultOutcomes !== null && PickWindow::isOpen($match),
            'top_market' => $markets[0] ?? null,
            'top_markets' => $markets,
            'preview' => self::previewText($preview),
            'user_pick' => MatchMarketsPayload::userPick($userPick, $prediction, (string) $locale),
        ];
    }

    /**
     * Исходы 1X2 текущего прогноза — для клика по П1/Х/П2 на главной (тот же picks.store).
     *
     * @param  iterable<PredictionOutcome>  $outcomes
     * @return array{home: array<string, mixed>, draw: array<string, mixed>, away: array<string, mixed>}|null
     */
    private static function resultOutcomes(iterable $outcomes, string $locale): ?array
    {
        $byKey = [];

        foreach ($outcomes as $outcome) {
            $type = $outcome->marketType;
            if ($type === null || $type->code !== MarketCatalog::RESULT) {
                continue;
            }

            $probability = (int) round(((float) $outcome->probability) * 100);
            $label = $type->outcomes->firstWhere('outcome_key', $outcome->outcome_key)?->localized('label', $locale)
                ?? $outcome->outcome_key;

            $byKey[$outcome->outcome_key] = [
                'id' => $outcome->id,
                'key' => $outcome->outcome_key,
                'label' => $label,
                'market' => (string) $type->localized('name', $locale),
                'prob' => $probability,
                'points' => RatingRules::points($probability),
            ];
        }

        if (! isset($byKey['home'], $byKey['draw'], $byKey['away'])) {
            return null;
        }

        return [
            'home' => $byKey['home'],
            'draw' => $byKey['draw'],
            'away' => $byKey['away'],
        ];
    }

    /**
     * @param  iterable<PredictionOutcome>  $outcomes
     * @param  array<string, int>  $popularity
     * @return list<array{outcome_id: int, label: string, market: string, prob: int, points: int, popular_pct: int|null, picks_total: int}>
     */
    private static function topMarkets(iterable $outcomes, array $popularity, string $locale): array
    {
        $rows = [];
        $totalPicks = array_sum($popularity);

        foreach ($outcomes as $outcome) {
            $type = $outcome->marketType;
            if ($type === null || ! $type->is_popular || $type->category === MarketCategory::Results) {
                continue;
            }

            $label = $type->outcomes->firstWhere('outcome_key', $outcome->outcome_key)?->localized('label', $locale)
                ?? $outcome->outcome_key;
            $line = $outcome->line === null ? '' : ' '.rtrim(rtrim((string) $outcome->line, '0'), '.');
            $name = (string) $type->localized('name', $locale);
            $probability = (int) round(((float) $outcome->probability) * 100);
            $count = $popularity[PickRepository::key(
                $type->id,
                $outcome->line === null ? null : (float) $outcome->line,
                $outcome->outcome_key,
            )] ?? 0;

            $rows[] = [
                'outcome_id' => $outcome->id,
                'label' => $type->has_line ? trim($label.$line) : trim($name.': '.$label),
                'market' => $name,
                'prob' => $probability,
                'points' => RatingRules::points($probability),
                'popular_pct' => $totalPicks > 0 ? (int) round($count / $totalPicks * 100) : null,
                'picks_total' => $totalPicks,
            ];
        }

        usort($rows, static fn (array $a, array $b) => $b['prob'] <=> $a['prob']);

        return array_slice($rows, 0, self::TOP_MARKETS);
    }

    private static function previewText(?MatchPreview $preview): ?string
    {
        $text = trim((string) $preview?->preview_text);

        return $text === '' ? null : mb_strimwidth($text, 0, self::PREVIEW_LIMIT, '…');
    }

    /** @return list<string> */
    public static function letters(TeamForm $form, int $teamId, FootballMatch $match): array
    {
        return array_map(
            static fn ($result) => $result->value,
            $form->results($teamId, $match->kickoff_at),
        );
    }
}
