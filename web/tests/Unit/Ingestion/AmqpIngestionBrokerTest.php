<?php

namespace Tests\Unit\Ingestion;

use App\Data\Ingestion\CommandMessage;
use App\Enums\IngestionKind;
use App\Services\Ingestion\Messaging\AmqpIngestionBroker;
use Mockery;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Exception\AMQPRuntimeException;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use Tests\TestCase;

class AmqpIngestionBrokerTest extends TestCase
{
    public function test_confirm_mode_is_enabled_once_for_consecutive_publishes(): void
    {
        $channel = Mockery::mock(AMQPChannel::class);
        $channel->shouldReceive('set_nack_handler')->once();
        $channel->shouldReceive('confirm_select')->once();
        $channel->shouldReceive('basic_publish')->times(3);
        $channel->shouldReceive('wait_for_pending_acks')->times(3)->with(10);

        $broker = $this->brokerWith($channel);
        foreach ([1, 2, 3] as $runId) {
            $broker->publish($this->command($runId));
        }
    }

    public function test_failed_publish_drops_channel_and_rethrows(): void
    {
        $channel = Mockery::mock(AMQPChannel::class);
        $channel->shouldReceive('set_nack_handler', 'confirm_select', 'basic_publish');
        $channel->shouldReceive('wait_for_pending_acks')->andThrow(new AMQPRuntimeException('boom'));
        $channel->shouldReceive('close')->once();

        $broker = $this->brokerWith($channel);

        try {
            $broker->publish($this->command(1));
            $this->fail('Ожидалось исключение публикации.');
        } catch (AMQPRuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $this->assertNull((fn () => $this->channel)->call($broker));
        $this->assertFalse((fn () => $this->confirming)->call($broker));
    }

    public function test_queue_stats_uses_passive_declare(): void
    {
        $channel = Mockery::mock(AMQPChannel::class);
        $channel->shouldReceive('queue_declare')->once()
            ->with('ingest.results', true, true, false, false)
            ->andReturn(['ingest.results', 42, 2]);

        $broker = $this->brokerWith($channel);

        $this->assertSame(['messages' => 42, 'consumers' => 2], $broker->queueStats('ingest.results'));
    }

    public function test_queue_stats_resets_channel_on_failure(): void
    {
        $channel = Mockery::mock(AMQPChannel::class);
        $channel->shouldReceive('queue_declare')->once()->andThrow(new AMQPRuntimeException('gone'));
        $channel->shouldReceive('close')->once();

        $broker = $this->brokerWith($channel);

        try {
            $broker->queueStats('ingest.results');
            $this->fail('Ожидалось исключение AMQP.');
        } catch (AMQPRuntimeException $e) {
            $this->assertSame('gone', $e->getMessage());
        }

        $this->assertNull((fn () => $this->channel)->call($broker));
    }

    public function test_consume_results_invokes_on_tick_each_iteration(): void
    {
        $channel = Mockery::mock(AMQPChannel::class);
        $channel->shouldReceive('basic_qos')->once();
        $channel->shouldReceive('basic_consume')->once();
        $channel->shouldReceive('is_consuming')->times(3)->andReturn(true, true, false);
        $channel->shouldReceive('wait')->twice()->andThrow(new AMQPTimeoutException('idle'));

        $ticks = 0;
        $processed = $this->brokerWith($channel)->consumeResults(
            static fn () => null,
            static fn () => false,
            onTick: static function () use (&$ticks): void {
                $ticks++;
            },
        );

        $this->assertSame(0, $processed);
        $this->assertSame(2, $ticks);
    }

    private function brokerWith(AMQPChannel $channel): AmqpIngestionBroker
    {
        $broker = new AmqpIngestionBroker;
        (fn () => $this->channel = $channel)->call($broker);

        return $broker;
    }

    private function command(int $runId): CommandMessage
    {
        return new CommandMessage($runId, IngestionKind::SyncFixtures, 'sstats', ['competition' => ['id' => 1]]);
    }
}
