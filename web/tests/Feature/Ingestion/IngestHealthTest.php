<?php

namespace Tests\Feature\Ingestion;

use App\Enums\ExternalEntityType;
use App\Enums\IngestionKind;
use App\Enums\IngestionStatus;
use App\Enums\SourceProviderCode;
use App\Models\Competition;
use App\Models\Country;
use App\Models\ExternalId;
use App\Models\IngestionRun;
use App\Repositories\SourceProviderRepository;
use App\Services\Ingestion\ConsumerHeartbeat;
use App\Services\Ingestion\Messaging\AmqpIngestionBroker;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class IngestHealthTest extends TestCase
{
    use RefreshDatabase;

    private function fakeBroker(array $overrides = [], ?RuntimeException $failure = null): void
    {
        $stats = array_merge([
            'ingest.results' => ['messages' => 0, 'consumers' => 1],
            'ingest.commands.dlq' => ['messages' => 0, 'consumers' => 0],
            'ingest.results.dlq' => ['messages' => 0, 'consumers' => 0],
        ], $overrides);

        $broker = Mockery::mock(AmqpIngestionBroker::class);
        if ($failure !== null) {
            $broker->shouldReceive('queueStats')->andThrow($failure);
        } else {
            $broker->shouldReceive('queueStats')->andReturnUsing(fn (string $queue) => $stats[$queue]);
        }

        $this->app->instance(AmqpIngestionBroker::class, $broker);
    }

    private function seedIngestTarget(): Competition
    {
        $country = Country::create(['code' => 'RU', 'kind' => 'country', 'name' => 'Russia']);
        $competition = Competition::create([
            'country_id' => $country->id,
            'slug' => 'premier-league',
            'name' => 'Premier League',
            'type' => 'league',
            'scope' => 'domestic',
            'ingest_enabled' => true,
        ]);
        $provider = app(SourceProviderRepository::class)->ensure(SourceProviderCode::SstatsApi);
        ExternalId::create([
            'source_provider_id' => $provider->id,
            'entity_type' => ExternalEntityType::Competition->value,
            'entity_id' => $competition->id,
            'external_id' => '236',
        ]);

        return $competition;
    }

    private function recordFixturesRun(IngestionStatus $status, DateTimeInterface $finishedAt): IngestionRun
    {
        $provider = app(SourceProviderRepository::class)->ensure(SourceProviderCode::SstatsApi);

        return IngestionRun::create([
            'source_provider_id' => $provider->id,
            'kind' => IngestionKind::SyncFixtures,
            'status' => $status,
            'started_at' => $finishedAt,
            'finished_at' => $finishedAt,
        ]);
    }

    public function test_healthy_ingest_passes(): void
    {
        $this->seedIngestTarget();
        app(ConsumerHeartbeat::class)->beat(force: true);
        $this->recordFixturesRun(IngestionStatus::Ok, now()->subMinutes(5));
        $this->fakeBroker(['ingest.results' => ['messages' => 3, 'consumers' => 1]]);

        $this->artisan('ingest:health')
            ->assertSuccessful()
            ->expectsOutputToContain('Ingest в норме');
    }

    public function test_missing_or_stale_heartbeat_fails_and_logs_error(): void
    {
        $this->fakeBroker();
        Log::spy();

        $this->artisan('ingest:health')
            ->assertFailed()
            ->expectsOutputToContain('ещё не присылал heartbeat');

        Log::shouldHaveReceived('error')->once();

        Cache::put(ConsumerHeartbeat::CACHE_KEY, time() - 300, 600);

        $this->artisan('ingest:health')
            ->assertFailed()
            ->expectsOutputToContain('не присылает heartbeat');
    }

    public function test_zero_consumers_and_backlog_fail(): void
    {
        app(ConsumerHeartbeat::class)->beat(force: true);
        $this->fakeBroker(['ingest.results' => ['messages' => 1500, 'consumers' => 0]]);

        $this->artisan('ingest:health')
            ->assertFailed()
            ->expectsOutputToContain("нет активных consumer'ов")
            ->expectsOutputToContain('скопилось 1500 сообщений');
    }

    public function test_dlq_messages_fail(): void
    {
        app(ConsumerHeartbeat::class)->beat(force: true);
        $this->fakeBroker(['ingest.results.dlq' => ['messages' => 2, 'consumers' => 0]]);

        $this->artisan('ingest:health')
            ->assertFailed()
            ->expectsOutputToContain('ingest.results.dlq');
    }

    public function test_stale_or_missing_fixtures_when_competitions_enabled_fails(): void
    {
        $this->seedIngestTarget();
        app(ConsumerHeartbeat::class)->beat(force: true);
        $this->fakeBroker();

        $this->artisan('ingest:health')
            ->assertFailed()
            ->expectsOutputToContain('Нет ни одного успешного прогона sync_fixtures');

        $this->recordFixturesRun(IngestionStatus::Failed, now()->subMinutes(10));
        $this->artisan('ingest:health')->assertFailed();

        $this->recordFixturesRun(IngestionStatus::Partial, now()->subMinutes(90));
        $this->artisan('ingest:health')
            ->assertFailed()
            ->expectsOutputToContain('старше 60 мин');

        $this->recordFixturesRun(IngestionStatus::Ok, now()->subMinutes(10));
        $this->artisan('ingest:health')->assertSuccessful();
    }

    public function test_stuck_runs_and_broker_failure_fail(): void
    {
        app(ConsumerHeartbeat::class)->beat(force: true);
        $provider = app(SourceProviderRepository::class)->ensure(SourceProviderCode::Sstats);
        IngestionRun::create([
            'source_provider_id' => $provider->id,
            'kind' => IngestionKind::SyncSquads,
            'status' => IngestionStatus::Running,
            'started_at' => now()->subMinutes(90),
        ]);
        $this->fakeBroker();

        $this->artisan('ingest:health')
            ->assertFailed()
            ->expectsOutputToContain('Прогонов в running дольше 65 мин: 1');

        $this->fakeBroker([], new RuntimeException('connection refused'));
        $this->artisan('ingest:health')
            ->assertFailed()
            ->expectsOutputToContain('Не удалось проверить очереди RabbitMQ');
    }

    public function test_schedule_disabled_skips_heartbeat_and_fixtures_checks(): void
    {
        config(['ingest.schedule.enabled' => false]);
        $this->fakeBroker();

        $this->artisan('ingest:health')->assertSuccessful();
    }

    public function test_worker_liveness_checks_process_and_heartbeat_file(): void
    {
        $dir = sys_get_temp_dir().'/ingest-health-'.uniqid();
        mkdir($dir);
        $proc = $dir.'/cmdline';
        $beat = $dir.'/heartbeat';

        try {
            file_put_contents($proc, "php\0artisan\0ingest:consume\0");
            touch($beat, time() - 10);

            $heartbeat = app(ConsumerHeartbeat::class);
            $this->assertTrue($heartbeat->isLocalWorkerAlive($proc, $beat));

            touch($beat, time() - 300);
            $this->assertFalse($heartbeat->isLocalWorkerAlive($proc, $beat));

            touch($beat);
            file_put_contents($proc, "php\0artisan\0schedule:work\0");
            $this->assertFalse($heartbeat->isLocalWorkerAlive($proc, $beat));
        } finally {
            @unlink($proc);
            @unlink($beat);
            @rmdir($dir);
        }
    }
}
