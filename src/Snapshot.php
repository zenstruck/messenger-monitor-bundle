<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor;

use Zenstruck\Messenger\Monitor\Snapshot\MessageTypeMetric;
use Zenstruck\Messenger\Monitor\Snapshot\Metric;
use Zenstruck\Messenger\Monitor\Snapshot\Period;
use Zenstruck\Messenger\Monitor\Snapshot\Store;

use function Symfony\Component\Clock\now;

final class Snapshot extends Metric
{
    /** @var array{success_count: int, failure_count: int, wait_time_sum: int, handling_time_sum: int} */
    private array $totals;

    public function __construct(
        private Store $store,
        private ?\DateTimeImmutable $from = null,
        private ?\DateTimeImmutable $to = null,
    ) {
    }

    public static function forPeriod(Store $store, Period $period): self
    {
        [$from, $to] = $period->timestamps();

        return new self($store, $from, $to);
    }

    /** @return list<MessageTypeMetric> */
    public function perMessageTypeMetrics(): array
    {
        $totalsByType = $this->store->perMessageType($this->from, $this->to);

        if (!$totalsByType) {
            return [];
        }

        $metrics = [];
        $seconds = $this->totalSeconds();

        foreach ($totalsByType as $type => $totals) {
            $metrics[] = new MessageTypeMetric($type, $totals, $seconds);
        }

        return $metrics;
    }

    public function totalCount(): int
    {
        return $this->successCount() + $this->failureCount();
    }

    public function successCount(): int
    {
        return $this->totals()['success_count'];
    }

    public function failureCount(): int
    {
        return $this->totals()['failure_count'];
    }

    public function averageWaitTime(): int
    {
        return $this->totalCount() ? (int) ($this->totals()['wait_time_sum'] / $this->totalCount()) : 0;
    }

    public function averageHandlingTime(): int
    {
        return $this->totalCount() ? (int) ($this->totals()['handling_time_sum'] / $this->totalCount()) : 0;
    }

    protected function totalSeconds(): int
    {
        $from = $this->from ?? $this->store->firstRecordedAt();

        if (!$from) {
            return 0;
        }

        return \max(1, ($this->to ?? now())->getTimestamp() - $from->getTimestamp());
    }

    /** @return array{success_count: int, failure_count: int, wait_time_sum: int, handling_time_sum: int} */
    private function totals(): array
    {
        return $this->totals ??= $this->store->totals($this->from, $this->to);
    }
}
