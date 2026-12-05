<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\Tests\Feature;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;
use Zenstruck\Messenger\Monitor\Snapshot;
use Zenstruck\Messenger\Monitor\Snapshot\Attempt;
use Zenstruck\Messenger\Monitor\Snapshot\Store;
use Zenstruck\Messenger\Monitor\Stamp\DisableHistoryStamp;
use Zenstruck\Messenger\Monitor\Tests\Fixture\Factory\ProcessedMessageFactory;
use Zenstruck\Messenger\Monitor\Tests\Fixture\Message\MessageA;
use Zenstruck\Messenger\Test\InteractsWithMessenger;

final class SnapshotTest extends KernelTestCase
{
    use Factories, InteractsWithMessenger, ResetDatabase;

    /** @test */
    public function snapshot_counts_messages_excluded_from_history(): void
    {
        $this->bus()->dispatch(new MessageA(), [new DisableHistoryStamp()]);
        $this->bus()->dispatch(new MessageA(throw: true));
        $this->transport()->processOrFail(2);

        $snapshot = new Snapshot($this->store());

        $this->assertSame(2, $snapshot->totalCount());
        $this->assertSame(1, $snapshot->failureCount());
        $this->assertSame(2, $snapshot->perMessageTypeMetrics()[0]->totalCount());
        ProcessedMessageFactory::assert()->count(1);
    }

    /** @test */
    public function store_aggregates_attempts_by_minute_type_and_transport(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 12:05:30 UTC');
        $store = $this->store();
        $store->record(new Attempt($now, MessageA::class, 'async', false, 100, 200));
        $store->record(new Attempt($now, MessageA::class, 'async', true, 300, 400));
        $store->record(new Attempt($now->modify('+2 minutes'), MessageA::class, 'other', false, 500, 600));

        $snapshot = new Snapshot($store, $now->modify('-30 seconds'), $now->modify('+1 minute'));

        $this->assertSame(2, $snapshot->totalCount());
        $this->assertSame(1, $snapshot->failureCount());
        $this->assertSame(200, $snapshot->averageWaitTime());
        $this->assertSame(300, $snapshot->averageHandlingTime());
        $this->assertSame(1, $store->totals(null, null, MessageA::class, 'other')['success_count']);
    }

    private function store(): Store
    {
        return self::getContainer()->get('zenstruck_messenger_monitor.snapshot.store');
    }
}
