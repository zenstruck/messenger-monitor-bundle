<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\Tests\Unit\History;

use PHPUnit\Framework\TestCase;
use Zenstruck\Messenger\Monitor\History\Specification;
use Zenstruck\Messenger\Monitor\History\Storage;
use Zenstruck\Messenger\Monitor\History\Summary;

final class SummaryTest extends TestCase
{
    /** @test */
    public function summarizes_recorded_history(): void
    {
        $specification = Specification::create(['from' => '2026-01-01', 'to' => '2026-01-02']);
        $storage = $this->createMock(Storage::class);
        $storage->expects($this->once())->method('metrics')->with($specification)->willReturn([
            'success_count' => 3,
            'failure_count' => 1,
            'average_wait_time' => 200,
            'average_handling_time' => 400,
        ]);

        $summary = new Summary($storage, $specification);

        $this->assertSame(4, $summary->totalCount());
        $this->assertSame(1, $summary->failureCount());
        $this->assertSame(0.25, $summary->failRate());
        $this->assertSame(200, $summary->averageWaitTime());
        $this->assertSame(400, $summary->averageHandlingTime());
    }
}
