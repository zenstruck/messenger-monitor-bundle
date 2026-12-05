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

/** @internal */
final class Attempt
{
    public function __construct(
        public readonly \DateTimeImmutable $finishedAt,
        public readonly string $messageType,
        public readonly string $transport,
        public readonly bool $failed,
        public readonly int $waitTime,
        public readonly int $handlingTime,
    ) {
    }
}
