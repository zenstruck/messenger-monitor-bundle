<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\Snapshot\Storage;

abstract class Bucket
{
    public function __construct(
        private \DateTimeImmutable $bucketStart,
        private string $messageType,
        private string $transport,
        private int $successCount,
        private int $failureCount,
        private int $waitTimeSum,
        private int $handlingTimeSum,
    ) {
    }

    public function __debugInfo(): array
    {
        return [
            'bucket_start' => $this->bucketStart,
            'message_type' => $this->messageType,
            'transport' => $this->transport,
            'success_count' => $this->successCount,
            'failure_count' => $this->failureCount,
            'wait_time_sum' => $this->waitTimeSum,
            'handling_time_sum' => $this->handlingTimeSum,
        ];
    }
}
