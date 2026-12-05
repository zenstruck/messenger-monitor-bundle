<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\Snapshot;

use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Event\SendMessageToTransportsEvent;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Messenger\Stamp\SentStamp;
use Symfony\Component\Messenger\Transport\Sender\OutboxSender;
use Symfony\Component\Scheduler\Messenger\ScheduledStamp;
use Zenstruck\Messenger\Monitor\Snapshot\Stamp\DispatchedAtStamp;
use Zenstruck\Messenger\Monitor\Snapshot\Stamp\ReceivedAtStamp;

use function Symfony\Component\Clock\now;

/** @internal */
final class RecordListener
{
    public function __construct(private Store $store, private ?LoggerInterface $logger = null)
    {
    }

    public function onSend(SendMessageToTransportsEvent $event): void
    {
        $event->setEnvelope($event->getEnvelope()->with(new DispatchedAtStamp(now())));
    }

    public function onReceive(WorkerMessageReceivedEvent $event): void
    {
        if (!$event->shouldHandle()) {
            return;
        }

        $envelope = $event->getEnvelope();
        $dispatchedAt = $envelope->last(DispatchedAtStamp::class)?->at;
        $dispatchedAt ??= $envelope->last(ScheduledStamp::class)?->messageContext->triggeredAt;
        $receivedAt = now();

        $event->addStamps(new ReceivedAtStamp($dispatchedAt ?? $receivedAt, $receivedAt));
    }

    public function onSuccess(WorkerMessageHandledEvent $event): void
    {
        $envelope = $event->getEnvelope();
        $sent = $envelope->last(SentStamp::class);

        if ($sent && $sent->getSenderAlias() !== $event->getReceiverName() && ($envelope->getMessage() instanceof RedispatchMessage || (\class_exists(OutboxSender::class) && OutboxSender::class === $sent->getSenderClass()))) {
            return;
        }

        $this->record($event, false);
    }

    public function onFailure(WorkerMessageFailedEvent $event): void
    {
        $this->record($event, true);
    }

    private function record(WorkerMessageHandledEvent|WorkerMessageFailedEvent $event, bool $failed): void
    {
        $envelope = $event->getEnvelope();

        if (!$stamp = $envelope->last(ReceivedAtStamp::class)) {
            return;
        }

        $finishedAt = now();
        $attempt = new Attempt(
            $finishedAt,
            $envelope->getMessage()::class,
            $event->getReceiverName(),
            $failed,
            self::milliseconds($stamp->dispatchedAt, $stamp->receivedAt),
            self::milliseconds($stamp->receivedAt, $finishedAt),
        );

        try {
            $this->store->record($attempt);
        } catch (\Throwable $error) {
            $this->logger?->error('Failed to record Messenger Monitor snapshot for message "{class}".', [
                'class' => $attempt->messageType,
                'exception' => $error,
            ]);
        }
    }

    private static function milliseconds(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int) \max(0, $to->format('Uv') - $from->format('Uv'));
    }
}
