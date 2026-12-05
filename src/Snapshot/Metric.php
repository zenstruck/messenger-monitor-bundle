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

abstract class Metric
{
    final public function failRate(): float
    {
        return $this->totalCount() ? $this->failureCount() / $this->totalCount() : 0.0;
    }

    /** @param positive-int $divisor Seconds */
    final public function handledPer(int $divisor): float
    {
        if (!$this->totalCount()) {
            return 0.0;
        }

        return $this->totalCount() / ($this->totalSeconds() / $divisor);
    }

    final public function handledPerMinute(): float
    {
        return $this->handledPer(60);
    }

    final public function handledPerHour(): float
    {
        return $this->handledPer(3600);
    }

    final public function handledPerDay(): float
    {
        return $this->handledPer(86400);
    }

    final public function averageProcessingTime(): int
    {
        return $this->averageWaitTime() + $this->averageHandlingTime();
    }

    abstract public function totalCount(): int;

    abstract public function failureCount(): int;

    abstract public function averageWaitTime(): int;

    abstract public function averageHandlingTime(): int;

    abstract protected function totalSeconds(): int;
}
