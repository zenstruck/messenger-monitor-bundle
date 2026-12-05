<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\Tests\Unit\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Zenstruck\Messenger\Monitor\DependencyInjection\Compiler\HistoryRequiresSnapshotsPass;

final class HistoryRequiresSnapshotsPassTest extends TestCase
{
    /** @test */
    public function rejects_a_custom_history_store_without_snapshots(): void
    {
        $container = new ContainerBuilder();
        $container->register('zenstruck_messenger_monitor.history.storage', \stdClass::class);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('History storage requires snapshots to be enabled.');

        (new HistoryRequiresSnapshotsPass())->process($container);
    }

    /** @test */
    public function allows_history_with_snapshots(): void
    {
        $container = new ContainerBuilder();
        $container->register('zenstruck_messenger_monitor.history.storage', \stdClass::class);
        $container->register('zenstruck_messenger_monitor.snapshot.store', \stdClass::class);

        (new HistoryRequiresSnapshotsPass())->process($container);

        $this->assertTrue($container->has('zenstruck_messenger_monitor.history.storage'));
    }
}
