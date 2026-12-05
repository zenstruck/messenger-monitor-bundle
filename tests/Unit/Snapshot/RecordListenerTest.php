<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\Tests\Unit\Snapshot;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\SendMessageToTransportsEvent;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Zenstruck\Messenger\Monitor\Snapshot\Attempt;
use Zenstruck\Messenger\Monitor\Snapshot\RecordListener;
use Zenstruck\Messenger\Monitor\Snapshot\Store;
use Zenstruck\Messenger\Monitor\Stamp\DisableHistoryStamp;

final class RecordListenerTest extends TestCase
{
    /** @test */
    public function records_attempts_without_any_history_stamps(): void
    {
        $store = $this->createMock(Store::class);
        $store->expects($this->once())->method('record')->with($this->callback(static function(Attempt $attempt): bool {
            return \stdClass::class === $attempt->messageType
                && 'async' === $attempt->transport
                && !$attempt->failed;
        }));
        $listener = new RecordListener($store);
        $sent = new SendMessageToTransportsEvent(new Envelope(new \stdClass(), [new DisableHistoryStamp()]), []);
        $listener->onSend($sent);
        $received = new WorkerMessageReceivedEvent($sent->getEnvelope(), 'async');
        $listener->onReceive($received);
        $listener->onSuccess(new WorkerMessageHandledEvent($received->getEnvelope(), 'async'));
    }

    /** @test */
    public function records_failed_attempts(): void
    {
        $store = $this->createMock(Store::class);
        $store->expects($this->once())->method('record')->with($this->callback(static fn(Attempt $attempt) => $attempt->failed));
        $listener = new RecordListener($store);
        $received = new WorkerMessageReceivedEvent(new Envelope(new \stdClass()), 'async');
        $listener->onReceive($received);
        $listener->onFailure(new WorkerMessageFailedEvent($received->getEnvelope(), 'async', new \RuntimeException()));
    }
}
