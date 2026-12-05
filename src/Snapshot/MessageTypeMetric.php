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

use Zenstruck\Messenger\Monitor\Type;

final class MessageTypeMetric extends Metric
{
    private Type $type;

    /**
     * @param class-string                                                                              $messageType
     * @param array{success_count: int, failure_count: int, wait_time_sum: int, handling_time_sum: int} $totals
     */
    public function __construct(string $messageType, private array $totals, private int $seconds)
    {
        $this->type = new Type($messageType);
    }

    public function type(): Type
    {
        return $this->type;
    }

    public function totalCount(): int
    {
        return $this->totals['success_count'] + $this->totals['failure_count'];
    }

    public function failureCount(): int
    {
        return $this->totals['failure_count'];
    }

    public function averageWaitTime(): int
    {
        return $this->totalCount() ? (int) ($this->totals['wait_time_sum'] / $this->totalCount()) : 0;
    }

    public function averageHandlingTime(): int
    {
        return $this->totalCount() ? (int) ($this->totals['handling_time_sum'] / $this->totalCount()) : 0;
    }

    protected function totalSeconds(): int
    {
        return $this->seconds;
    }
}
