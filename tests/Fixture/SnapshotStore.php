<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\Tests\Fixture;

use Zenstruck\Messenger\Monitor\Snapshot\Attempt;
use Zenstruck\Messenger\Monitor\Snapshot\Store;

final class SnapshotStore implements Store
{
    public function record(Attempt $attempt): void
    {
    }

    public function totals(?\DateTimeImmutable $from, ?\DateTimeImmutable $to, ?string $messageType = null, ?string $transport = null): array
    {
        return ['success_count' => 0, 'failure_count' => 0, 'wait_time_sum' => 0, 'handling_time_sum' => 0];
    }

    public function perMessageType(?\DateTimeImmutable $from, ?\DateTimeImmutable $to): array
    {
        return [];
    }

    public function firstRecordedAt(): ?\DateTimeImmutable
    {
        return null;
    }
}
