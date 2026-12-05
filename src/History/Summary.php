<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\History;

use function Symfony\Component\Clock\now;

/** Metrics for the history rows selected by a specification. */
final class Summary extends Metric
{
    /** @var array{success_count: int, failure_count: int, average_wait_time: int, average_handling_time: int} */
    private array $metrics;

    public function __construct(private Storage $storage, private Specification $specification)
    {
    }

    public function totalCount(): int
    {
        return $this->successCount() + $this->failureCount();
    }

    public function successCount(): int
    {
        return $this->metrics()['success_count'];
    }

    public function failureCount(): int
    {
        return $this->metrics()['failure_count'];
    }

    public function averageWaitTime(): int
    {
        return $this->metrics()['average_wait_time'];
    }

    public function averageHandlingTime(): int
    {
        return $this->metrics()['average_handling_time'];
    }

    protected function totalSeconds(): int
    {
        $bounds = $this->specification->toArray();
        $from = $bounds['from'];
        $to = $bounds['to'];
        $from ??= $this->storage->filter(Specification::new()->sortAscending())->first()?->finishedAt();

        if (!$from) {
            return 0;
        }

        return \max(1, \abs(($to ?? now())->getTimestamp() - $from->getTimestamp()));
    }

    /** @return array{success_count: int, failure_count: int, average_wait_time: int, average_handling_time: int} */
    private function metrics(): array
    {
        return $this->metrics ??= $this->storage->metrics($this->specification);
    }
}
