<?php

namespace App\Console\Commands;

use App\Services\Ingestion\CheckIngestHealth;
use App\Services\Ingestion\ConsumerHeartbeat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class IngestHealth extends Command
{
    protected $signature = 'ingest:health
        {--worker : только локальная проверка процесса и heartbeat-файла воркера (для healthcheck контейнера)}';

    protected $description = 'Проверить здоровье ingest: heartbeat воркера, consumer и DLQ в RabbitMQ, свежесть прогонов';

    public function handle(CheckIngestHealth $health, ConsumerHeartbeat $heartbeat): int
    {
        if ($this->option('worker')) {
            return $heartbeat->isLocalWorkerAlive() ? self::SUCCESS : self::FAILURE;
        }

        ['problems' => $problems, 'metrics' => $metrics] = $health->check();

        if ($problems !== []) {
            Log::error('ingest:health: обнаружены проблемы в загрузке данных', [
                'issues' => $problems,
                'metrics' => $metrics,
            ]);

            foreach ($problems as $problem) {
                $this->error($problem);
            }

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Ingest в норме: heartbeat %s, %s — %d сообщ. / %d consumer., DLQ — %d/%d, зависших прогонов — %d, последний sync_fixtures — %s.',
            isset($metrics['heartbeat_age_seconds']) ? "{$metrics['heartbeat_age_seconds']} сек назад" : 'выключен',
            config('rabbitmq.ingest.results.queue'),
            $metrics['results']['messages'] ?? 0,
            $metrics['results']['consumers'] ?? 0,
            $metrics['commands_dlq_messages'] ?? 0,
            $metrics['results_dlq_messages'] ?? 0,
            $metrics['stuck_runs'] ?? 0,
            $metrics['last_fixtures_ok_at'] ?? 'нет данных',
        ));

        return self::SUCCESS;
    }
}
