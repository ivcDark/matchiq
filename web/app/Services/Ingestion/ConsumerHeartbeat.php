<?php

namespace App\Services\Ingestion;

use Illuminate\Contracts\Cache\Repository as CacheRepository;

/**
 * Признак жизни воркера ingest:consume: метка в общем кэше (читается из других контейнеров)
 * и локальный файл (для дешёвого healthcheck контейнера без обращений к БД/Redis/RabbitMQ).
 */
class ConsumerHeartbeat
{
    public const CACHE_KEY = 'ingest:consumer:heartbeat';

    public const DEFAULT_FILE = '/tmp/ingest-consume.heartbeat';

    private int $lastWrittenAt = 0;

    public function __construct(private readonly CacheRepository $cache) {}

    public function beat(bool $force = false): void
    {
        $now = time();
        if (! $force && $now - $this->lastWrittenAt < 5) {
            return;
        }

        $this->lastWrittenAt = $now;
        $this->cache->put(self::CACHE_KEY, $now, $this->staleAfterSeconds() * 2);
        @touch(self::DEFAULT_FILE, $now);
    }

    public function lastBeatAt(): ?int
    {
        $value = $this->cache->get(self::CACHE_KEY);

        return is_numeric($value) ? (int) $value : null;
    }

    public function staleAfterSeconds(): int
    {
        return max(30, (int) config('ingest.schedule.health.heartbeat_stale_seconds', 120));
    }

    public function isLocalWorkerAlive(string $procCmdline = '/proc/1/cmdline', ?string $heartbeatFile = null): bool
    {
        $cmdline = @file_get_contents($procCmdline);
        if ($cmdline === false || ! str_contains($cmdline, 'ingest:consume')) {
            return false;
        }

        $mtime = @filemtime($heartbeatFile ?? self::DEFAULT_FILE);

        return $mtime !== false && (time() - $mtime) < $this->staleAfterSeconds();
    }
}
