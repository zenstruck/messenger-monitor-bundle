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

/**
 * @phpstan-type Totals array{success_count: int, failure_count: int, wait_time_sum: int, handling_time_sum: int}
 */
interface Store
{
    public function record(Attempt $attempt): void;

    /** @return Totals */
    public function totals(?\DateTimeImmutable $from, ?\DateTimeImmutable $to, ?string $messageType = null, ?string $transport = null): array;

    /** @return array<class-string, Totals> */
    public function perMessageType(?\DateTimeImmutable $from, ?\DateTimeImmutable $to): array;

    public function firstRecordedAt(): ?\DateTimeImmutable;
}
