<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** @internal */
final class HistoryRequiresSnapshotsPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->has('zenstruck_messenger_monitor.history.storage')) {
            return;
        }

        if ($container->has('zenstruck_messenger_monitor.snapshot.store')) {
            return;
        }

        throw new \LogicException('History storage requires snapshots to be enabled.');
    }
}
