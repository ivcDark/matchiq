<?php

namespace App\Services\Ingestion\Entity;

use App\Data\Ingestion\ResultEntity;
use App\Data\Ingestion\UpsertContext;
use App\Data\Ingestion\UpsertResult;
use App\Enums\AbsenceType;
use App\Enums\ExternalEntityType;
use App\Enums\MatchEventType;
use App\Enums\MatchPeriod;
use App\Enums\MatchSide;
use App\Enums\MatchStatus;
use App\Enums\PlayerPosition;
use App\Enums\SourceProviderCode;
use App\Enums\StatsPeriod;
use App\Enums\UpsertOutcome;
use App\Models\FootballMatch;
use App\Repositories\ExternalIdRepository;
use App\Repositories\MatchEventRepository;
use App\Repositories\MatchLineupRepository;
use App\Repositories\MatchRepository;
use App\Repositories\MatchStatsRepository;
use App\Repositories\MatchTeamRepository;
use App\Repositories\PlayerAbsenceRepository;
use App\Repositories\PlayerRepository;
use App\Repositories\SourceProviderRepository;
use App\Services\Ingestion\Exceptions\IngestionEntityException;
use Illuminate\Support\Collection;

/**
 * Составы, события и статистика одного матча. Игроки, тренеры и команды ссылаются на уже загруженные сущности.
 * Секция из пустого списка ничего не удаляет; непустая синхронизируется целиком (строки, которых больше нет в источнике, удаляются).
 * Сущность атомарна: любая невалидная ссылка откатывает весь матч.
 *
 * `people_source = sstats_api` (детали из /Games/{id}): игроки названы числовыми id SStats и именами. Их опознаёт
 * `ApiPlayerResolver`; неопознанный игрок события — null (имя уходит в details.person_name), неопознанный участник состава
 * или статистики пропускается (`skipped`), и тогда секция только дополняется, не удаляя строки. Необязательная секция `state`
 * обновляет статус, минуту и счёт самого матча (голы доп. времени `*_goals_et` — когда источник их дал).
 * Матч ищется по flash-id (провайдер `sstats`), а матч без flash-id — по числовому id SStats (`sstats_api`).
 */
class MatchDetailsUpserter implements EntityUpserter
{
    private const SMALLINT_MAX = 32767;

    public function __construct(
        private readonly MatchRepository $matches,
        private readonly MatchTeamRepository $matchTeams,
        private readonly MatchLineupRepository $lineups,
        private readonly MatchEventRepository $events,
        private readonly MatchStatsRepository $stats,
        private readonly ExternalIdRepository $externalIds,
        private readonly PlayerRepository $players,
        private readonly SourceProviderRepository $providers,
        private readonly PlayerAbsenceRepository $absences,
        private readonly SstatsApiIds $apiIds,
    ) {}

    public function type(): ExternalEntityType
    {
        return ExternalEntityType::MatchDetails;
    }

    public function upsert(ResultEntity $entity, UpsertContext $context): UpsertResult
    {
        $data = $entity->data;
        $matchId = $this->externalIds->findEntityId($context->providerId, ExternalEntityType::Match, $entity->externalId)
            ?? $this->externalIds->requireEntityId($this->providers->ensure(SourceProviderCode::SstatsApi)->id, ExternalEntityType::Match, $entity->externalId);
        $match = $this->matches->find($matchId)
            ?? throw IngestionEntityException::missingReference(ExternalEntityType::Match->value, $entity->externalId);

        $peopleSource = $data['people_source'] ?? null;
        if ($peopleSource !== null && $peopleSource !== 'sstats_api') {
            throw IngestionEntityException::invalid('неизвестный people_source', ['people_source' => $peopleSource]);
        }
        $resolver = $peopleSource === null ? null : new ApiPlayerResolver(
            $this->externalIds,
            $this->players,
            $this->providers->ensure(SourceProviderCode::SstatsApi)->id,
            $context->runId,
        );
        $refs = new MatchReferences($this->externalIds, $context->providerId, $match, $resolver);

        $children = [];
        $this->syncTeams($matchId, $this->list($data, 'teams'), $refs, $children);
        $this->syncLineups($matchId, $this->list($data, 'lineup'), $refs, $children);
        $this->syncEvents($matchId, $this->list($data, 'events'), $refs, $children);
        $this->syncTeamStats($matchId, $this->list($data, 'team_stats'), $refs, $children);
        $this->syncPlayerStats($matchId, $this->list($data, 'player_stats'), $refs, $children);
        $this->syncState($match, $data['state'] ?? null, $children);
        if (array_key_exists('injuries', $data)) {
            $this->syncInjuries($match, $this->list($data, 'injuries'), $refs, $children);
        }

        return new UpsertResult($this->aggregate($children), $matchId, $children);
    }

    /** @param  array<string, array<string, int>>  $children */
    private function aggregate(array $children): UpsertOutcome
    {
        $total = fn (string $outcome): int => array_sum(array_column($children, $outcome));

        if ($total('created') > 0 && $total('updated') === 0 && $total('unchanged') === 0) {
            return UpsertOutcome::Created;
        }

        return $total('created') + $total('updated') > 0 ? UpsertOutcome::Updated : UpsertOutcome::Unchanged;
    }

    /** @return list<array> */
    private function list(array $data, string $key): array
    {
        $rows = $data[$key] ?? [];
        if (! is_array($rows) || ! array_is_list($rows)) {
            throw IngestionEntityException::invalid("секция {$key} должна быть списком");
        }
        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw IngestionEntityException::invalid("строка секции {$key} не является объектом");
            }
        }

        return $rows;
    }

    /**
     * @param  array<int|string, callable>  $rows  ключ строки → функция upsert(?existing)
     * @param  array<string, array<string, int>>  $children
     */
    private function sync(string $child, Collection $existing, array $rows, array &$children, callable $delete, int $skipped = 0): void
    {
        if ($skipped > 0) {
            $children[$child][UpsertOutcome::Skipped->value] = $skipped;
        }
        if ($rows === []) {
            return;
        }

        foreach ($rows as $key => $upsert) {
            [, $outcome] = $upsert($existing->get($key));
            $children[$child][$outcome->value] = ($children[$child][$outcome->value] ?? 0) + 1;
        }

        if ($skipped > 0) {
            return;
        }

        $stale = $existing->reject(fn ($model, $key) => array_key_exists($key, $rows))->pluck('id')->all();
        if ($stale !== []) {
            $delete($stale);
            $children[$child][UpsertOutcome::Updated->value] = ($children[$child][UpsertOutcome::Updated->value] ?? 0) + count($stale);
        }
    }

    private function syncTeams(int $matchId, array $list, MatchReferences $refs, array &$children): void
    {
        $rows = [];
        foreach ($list as $row) {
            $side = MatchSide::tryFrom((string) ($row['side'] ?? ''))
                ?? throw IngestionEntityException::invalid('у команды матча неизвестная сторона', ['side' => $row['side'] ?? null]);
            $teamId = $refs->teamOf($row);
            $expected = $side === MatchSide::Home ? $refs->match()->home_team_id : $refs->match()->away_team_id;
            if ($teamId !== $expected) {
                throw IngestionEntityException::conflict('команда не соответствует стороне матча', ['side' => $side->value, 'team_external_id' => $row['team_external_id']]);
            }
            if (isset($rows[$side->value])) {
                throw IngestionEntityException::invalid('сторона матча повторяется', ['side' => $side->value]);
            }

            $coachId = $refs->coach($row['coach_external_id'] ?? null);
            $formation = trim((string) ($row['formation'] ?? ''));
            if (mb_strlen($formation) > 16) {
                throw IngestionEntityException::invalid('слишком длинная формация', ['formation' => $formation]);
            }
            $rating = $this->decimal($row['rating'] ?? null, 'rating', 100);

            $rows[$side->value] = fn ($existing) => $this->matchTeams->upsert($existing, $matchId, $teamId, $side, $coachId, $formation !== '' ? $formation : null, $rating);
        }

        $this->sync('match_team', $this->matchTeams->forMatch($matchId), $rows, $children, fn (array $ids) => $this->matchTeams->delete($ids));
    }

    private function syncLineups(int $matchId, array $list, MatchReferences $refs, array &$children): void
    {
        $rows = [];
        $skipped = 0;
        foreach ($list as $row) {
            $teamId = $refs->teamOf($row);
            if ($refs->resolvesApiPlayers()) {
                $playerId = $refs->apiPlayer($row['player_external_id'] ?? null, $row['player_name'] ?? null, $teamId);
                if ($playerId === null || isset($rows[$playerId])) {
                    $skipped++;

                    continue;
                }
            } else {
                $playerId = $refs->player($row['player_external_id'] ?? null);
                if (isset($rows[$playerId])) {
                    throw IngestionEntityException::invalid('игрок повторяется в составах матча', ['player_external_id' => $row['player_external_id']]);
                }
            }

            $position = PlayerPosition::tryFrom((string) ($row['position'] ?? ''));
            $shirt = $this->int($row['shirt_number'] ?? null, 'shirt_number');
            $line = $this->int($row['line'] ?? null, 'line');
            $sortOrder = $this->int($row['sort_order'] ?? 0, 'sort_order') ?? 0;
            $minuteIn = $this->int($row['minute_in'] ?? null, 'minute_in');
            $minuteOut = $this->int($row['minute_out'] ?? null, 'minute_out');
            $starter = (bool) ($row['is_starter'] ?? false);
            $captain = (bool) ($row['is_captain'] ?? false);

            $rows[$playerId] = fn ($existing) => $this->lineups->upsert(
                $existing, $matchId, $teamId, $playerId, $starter, $captain, $shirt, $position,
                $line !== null ? (string) $line : null, $sortOrder, $minuteIn, $minuteOut,
            );
        }

        $this->sync('match_lineup', $this->lineups->forMatch($matchId), $rows, $children, fn (array $ids) => $this->lineups->delete($ids), $skipped);
    }

    private function syncEvents(int $matchId, array $list, MatchReferences $refs, array &$children): void
    {
        $rows = [];
        foreach ($list as $row) {
            $type = MatchEventType::tryFrom((string) ($row['type'] ?? ''))
                ?? throw IngestionEntityException::invalid('у события неизвестный type', ['type' => $row['type'] ?? null]);
            $minute = $this->int($row['minute'] ?? null, 'minute')
                ?? throw IngestionEntityException::invalid('у события нет minute');
            $sortOrder = $this->int($row['sort_order'] ?? null, 'sort_order')
                ?? throw IngestionEntityException::invalid('у события нет sort_order');
            if (isset($rows[$sortOrder])) {
                throw IngestionEntityException::invalid('sort_order события повторяется', ['sort_order' => $sortOrder]);
            }

            $teamId = $refs->teamOf($row, false);
            $details = is_array($row['details'] ?? null) ? $row['details'] : [];
            if ($refs->resolvesApiPlayers()) {
                $playerTeamId = $type === MatchEventType::OwnGoal && $teamId !== null ? $refs->opposite($teamId) : $teamId;
                $playerId = $refs->apiPlayer($row['player_external_id'] ?? null, $row['player_name'] ?? null, $playerTeamId);
                $relatedId = $refs->apiPlayer($row['related_player_external_id'] ?? null, $row['related_player_name'] ?? null, $teamId);
                if ($playerId === null && is_string($row['player_name'] ?? null) && trim($row['player_name']) !== '') {
                    $details['person_name'] = trim($row['player_name']);
                }
                if ($relatedId === null && is_string($row['related_player_name'] ?? null) && trim($row['related_player_name']) !== '') {
                    $details['related_person_name'] = trim($row['related_player_name']);
                }
            } else {
                $playerId = $refs->optionalPlayer($row['player_external_id'] ?? null);
                $relatedId = $refs->optionalPlayer($row['related_player_external_id'] ?? null);
            }
            $added = $this->int($row['added_minute'] ?? null, 'added_minute');
            $scoreHome = $this->int($row['score_home'] ?? null, 'score_home');
            $scoreAway = $this->int($row['score_away'] ?? null, 'score_away');
            $details = $details !== [] ? $details : null;

            $rows[$sortOrder] = fn ($existing) => $this->events->upsert(
                $existing, $matchId, $teamId, $playerId, $relatedId, $type, $minute, $added, $scoreHome, $scoreAway, $sortOrder, $details,
            );
        }

        $this->sync('match_event', $this->events->forMatch($matchId), $rows, $children, fn (array $ids) => $this->events->delete($ids));
    }

    private function syncTeamStats(int $matchId, array $list, MatchReferences $refs, array &$children): void
    {
        $rows = [];
        foreach ($list as $row) {
            $teamId = $refs->teamOf($row);
            $period = StatsPeriod::tryFrom((string) ($row['period'] ?? ''))
                ?? throw IngestionEntityException::invalid('у командной статистики неизвестный period', ['period' => $row['period'] ?? null]);
            $key = $teamId.':'.$period->value;
            if (isset($rows[$key])) {
                throw IngestionEntityException::invalid('командная статистика повторяется', ['key' => $key]);
            }

            $metrics = [
                'xg' => $this->decimal($row['xg'] ?? null, 'xg', 1000),
                'xga' => $this->decimal($row['xga'] ?? null, 'xga', 1000),
                'possession_pct' => $this->decimal($row['possession_pct'] ?? null, 'possession_pct', 1000),
                'pass_accuracy_pct' => $this->decimal($row['pass_accuracy_pct'] ?? null, 'pass_accuracy_pct', 1000),
                'extra' => $this->extra($row['extra'] ?? null),
            ];
            foreach (['shots', 'shots_on_target', 'corners', 'fouls', 'offsides', 'yellow_cards', 'red_cards', 'passes', 'aerials_won', 'saves'] as $column) {
                $metrics[$column] = $this->int($row[$column] ?? null, $column);
            }

            $rows[$key] = fn ($existing) => $this->stats->upsertTeamStat($existing, $matchId, $teamId, $period, $metrics);
        }

        $this->sync('match_team_stat', $this->stats->teamStatsForMatch($matchId), $rows, $children, fn (array $ids) => $this->stats->deleteTeamStats($ids));
    }

    private function syncPlayerStats(int $matchId, array $list, MatchReferences $refs, array &$children): void
    {
        $rows = [];
        $skipped = 0;
        foreach ($list as $row) {
            $teamId = $refs->teamOf($row);
            if ($refs->resolvesApiPlayers()) {
                $playerId = $refs->apiPlayer($row['player_external_id'] ?? null, $row['player_name'] ?? null, $teamId);
                if ($playerId === null || isset($rows[$playerId])) {
                    $skipped++;

                    continue;
                }
            } else {
                $playerId = $refs->player($row['player_external_id'] ?? null);
                if (isset($rows[$playerId])) {
                    throw IngestionEntityException::invalid('статистика игрока повторяется', ['player_external_id' => $row['player_external_id']]);
                }
            }

            $metrics = [
                'xg' => $this->decimal($row['xg'] ?? null, 'xg', 1000),
                'xa' => $this->decimal($row['xa'] ?? null, 'xa', 1000),
                'rating' => $this->decimal($row['rating'] ?? null, 'rating', 100),
                'is_motm' => (bool) ($row['is_motm'] ?? false),
                'extra' => $this->extra($row['extra'] ?? null),
            ];
            foreach (['minutes', 'shots', 'shots_on_target'] as $column) {
                $metrics[$column] = $this->int($row[$column] ?? null, $column);
            }
            foreach (['goals', 'assists', 'penalties_scored', 'yellow_cards', 'red_cards'] as $column) {
                $metrics[$column] = $this->int($row[$column] ?? null, $column) ?? 0;
            }

            $rows[$playerId] = fn ($existing) => $this->stats->upsertPlayerStat($existing, $matchId, $teamId, $playerId, $metrics);
        }

        $this->sync('match_player_stat', $this->stats->playerStatsForMatch($matchId), $rows, $children, fn (array $ids) => $this->stats->deletePlayerStats($ids), $skipped);
    }

    /**
     * Состояние матча из шапки источника. Завершённый матч не «оживает» обратно. Счёт переписываем у идущего матча и в момент
     * завершения; у уже завершённого он остаётся за sync_fixtures (там учтены доп. время и пенальти).
     *
     * @param  array<string, array<string, int>>  $children
     */
    private function syncState(FootballMatch $match, mixed $state, array &$children): void
    {
        if ($state === null) {
            return;
        }
        if (! is_array($state) || array_is_list($state) && $state !== []) {
            throw IngestionEntityException::invalid('state должен быть объектом');
        }

        $rawStatus = $state['status'] ?? null;
        $status = $rawStatus === null || $rawStatus === '' ? null : (MatchStatus::tryFrom((string) $rawStatus)
            ?? throw IngestionEntityException::invalid('у state неизвестный status', ['status' => $rawStatus]));
        $period = MatchPeriod::tryFrom((string) ($state['period'] ?? ''));
        $minute = $this->int($state['minute'] ?? null, 'minute');

        $wasFinished = $match->status === MatchStatus::Finished;
        if ($status === null || ($wasFinished && $status !== MatchStatus::Finished)) {
            return;
        }

        $attributes = [
            'status' => $status,
            'period' => $status === MatchStatus::Live ? $period : null,
            'minute' => $status === MatchStatus::Live ? $minute : null,
        ];

        $writeScore = $status === MatchStatus::Live || ($status === MatchStatus::Finished && ! $wasFinished) || $match->home_goals === null;
        if ($writeScore && $status !== MatchStatus::Scheduled) {
            foreach (['home_goals', 'away_goals', 'home_goals_ht', 'away_goals_ht'] as $column) {
                $value = $this->int($state[$column] ?? null, $column);
                if ($value !== null) {
                    $attributes[$column] = $value;
                }
            }
        }
        if ($status === MatchStatus::Finished && ($writeScore || $match->home_goals_et === null)) {
            foreach (['home_goals_et', 'away_goals_et'] as $column) {
                $value = $this->int($state[$column] ?? null, $column);
                if ($value !== null) {
                    $attributes[$column] = $value;
                }
            }
        }

        $outcome = $this->matches->applyState($match, $attributes);
        $children['match_state'][$outcome->value] = ($children['match_state'][$outcome->value] ?? 0) + 1;
    }

    /**
     * Потери матча из /Games/injuries → активные player_absences (без закрытия прочих).
     *
     * @param  list<array>  $list
     * @param  array<string, array<string, int>>  $children
     */
    private function syncInjuries(FootballMatch $match, array $list, MatchReferences $refs, array &$children): void
    {
        if ($list === []) {
            return;
        }

        $byTeam = [];
        $skipped = 0;
        foreach ($list as $row) {
            $teamExternalId = trim((string) ($row['team_external_id'] ?? ''));
            $teamId = $teamExternalId === '' ? null : $this->apiIds->find(ExternalEntityType::Team, $teamExternalId);
            if ($teamId === null || ! in_array($teamId, [$match->home_team_id, $match->away_team_id], true)) {
                $skipped++;

                continue;
            }
            $playerId = $refs->resolvesApiPlayers()
                ? $refs->apiPlayer($row['player_external_id'] ?? null, $row['player_name'] ?? null, $teamId)
                : null;
            if ($playerId === null) {
                $playerId = $this->apiIds->find(ExternalEntityType::Player, trim((string) ($row['player_external_id'] ?? '')));
            }
            if ($playerId === null) {
                $skipped++;

                continue;
            }
            $type = AbsenceType::tryFrom((string) ($row['type'] ?? '')) ?? AbsenceType::Injury;
            $byTeam[$teamId][] = [
                'player_id' => $playerId,
                'type' => $type,
                'reason' => mb_substr(trim((string) ($row['reason'] ?? '')), 0, 255) ?: null,
                'since' => null,
                'expected_return' => null,
            ];
        }

        $counts = $skipped > 0 ? ['skipped' => $skipped] : [];
        foreach ($byTeam as $teamId => $absences) {
            foreach ($this->absences->upsertActive($teamId, $absences) as $outcome => $n) {
                $counts[$outcome] = ($counts[$outcome] ?? 0) + $n;
            }
        }
        if ($counts !== []) {
            $children['player_absences'] = $counts;
        }
    }

    private function int(mixed $value, string $field): ?int
    {
        if ($value === null) {
            return null;
        }
        if (! is_int($value) || $value < 0 || $value > self::SMALLINT_MAX) {
            throw IngestionEntityException::invalid("некорректное значение {$field}", [$field => $value]);
        }

        return $value;
    }

    /** Числа в колонки decimal(_, 2): округляем до сотых, предел — по ширине колонки. */
    private function decimal(mixed $value, string $field, int $limit): ?float
    {
        if ($value === null) {
            return null;
        }
        if ((! is_int($value) && ! is_float($value)) || abs($value) >= $limit) {
            throw IngestionEntityException::invalid("некорректное значение {$field}", [$field => $value]);
        }

        return round((float) $value, 2);
    }

    private function extra(mixed $value): ?array
    {
        return is_array($value) && $value !== [] ? $value : null;
    }
}
