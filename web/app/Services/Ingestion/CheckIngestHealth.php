<?php

namespace App\Services\Ingestion;

use App\Enums\IngestionKind;
use App\Enums\SourceProviderCode;
use App\Repositories\CompetitionRepository;
use App\Repositories\IngestionRunRepository;
use App\Repositories\SourceProviderRepository;
use App\Services\Ingestion\Messaging\AmqpIngestionBroker;
use Throwable;

class CheckIngestHealth
{
    public function __construct(
        private readonly ConsumerHeartbeat $heartbeat,
        private readonly AmqpIngestionBroker $broker,
        private readonly IngestionRunRepository $runs,
        private readonly CompetitionRepository $competitions,
        private readonly SourceProviderRepository $providers,
    ) {}

    /**
     * @return array{problems: list<string>, metrics: array<string, mixed>}
     */
    public function check(): array
    {
        $config = config('ingest.schedule');
        $health = $config['health'] ?? [];
        $enabled = (bool) ($config['enabled'] ?? false);
        $problems = [];
        $metrics = [];

        if ($enabled) {
            $lastBeat = $this->heartbeat->lastBeatAt();
            $beatAge = $lastBeat !== null ? max(0, time() - $lastBeat) : null;
            $metrics['heartbeat_age_seconds'] = $beatAge;

            if ($beatAge === null || $beatAge > $this->heartbeat->staleAfterSeconds()) {
                $problems[] = $beatAge === null
                    ? 'Воркер ingest:consume ещё не присылал heartbeat (не запущен?).'
                    : "Воркер ingest:consume не присылает heartbeat {$beatAge} сек (порог {$this->heartbeat->staleAfterSeconds()} сек).";
            }
        }

        $resultsQueue = (string) config('rabbitmq.ingest.results.queue');
        try {
            $results = $this->broker->queueStats($resultsQueue);
            $metrics['results'] = $results;

            if ($results['consumers'] < 1) {
                $problems[] = "У очереди {$resultsQueue} нет активных consumer'ов (ingest:consume не читает результаты).";
            }

            $backlogLimit = (int) ($health['results_backlog_limit'] ?? 1000);
            if ($backlogLimit > 0 && $results['messages'] > $backlogLimit) {
                $problems[] = "В очереди {$resultsQueue} скопилось {$results['messages']} сообщений (порог {$backlogLimit}).";
            }

            foreach (['commands', 'results'] as $kind) {
                $dlqName = (string) config("rabbitmq.ingest.{$kind}.dlq");
                $dlq = $this->broker->queueStats($dlqName);
                $metrics["{$kind}_dlq_messages"] = $dlq['messages'];

                if ($dlq['messages'] > 0) {
                    $problems[] = "В очереди ошибок {$dlqName} накопилось {$dlq['messages']} сообщений.";
                }
            }
        } catch (Throwable $e) {
            $problems[] = 'Не удалось проверить очереди RabbitMQ: '.class_basename($e).': '.$e->getMessage();
        }

        $stuckMinutes = max(1, (int) config('rabbitmq.ingest.stuck_after_minutes', 60)) + 5;
        $stuck = $this->runs->findRunningStartedBefore(now()->subMinutes($stuckMinutes));
        $metrics['stuck_runs'] = $stuck->count();

        if ($stuck->isNotEmpty()) {
            $problems[] = "Прогонов в running дольше {$stuckMinutes} мин: {$stuck->count()} (первый #{$stuck->first()->id} от {$stuck->first()->started_at->toDateTimeString()}).";
        }

        if ($enabled && (int) ($config['fixtures']['every_minutes'] ?? 0) > 0 && $this->hasIngestTargets($config['competitions'] ?? [])) {
            $staleMinutes = max(10, (int) ($health['fixtures_stale_minutes'] ?? 60));
            $lastOkAt = $this->runs->lastSuccessfulFinishedAt(IngestionKind::SyncFixtures);
            $lastOkTimestamp = $lastOkAt?->getTimestamp();
            $metrics['last_fixtures_ok_at'] = $lastOkAt?->toDateTimeString();

            if ($lastOkTimestamp === null || (time() - $lastOkTimestamp) > $staleMinutes * 60) {
                $problems[] = $lastOkAt === null
                    ? 'Нет ни одного успешного прогона sync_fixtures (хотя есть соревнования с ingest_enabled).'
                    : "Последний успешный sync_fixtures был {$metrics['last_fixtures_ok_at']} (старше {$staleMinutes} мин).";
            }
        }

        return ['problems' => $problems, 'metrics' => $metrics];
    }

    /** @param  list<string>  $slugs */
    private function hasIngestTargets(array $slugs): bool
    {
        $providerIds = [
            $this->providers->ensure(SourceProviderCode::SstatsApi)->id,
            $this->providers->ensure(SourceProviderCode::Sstats)->id,
        ];

        return $this->competitions->forScheduledIngest($providerIds, $slugs)->isNotEmpty();
    }
}
