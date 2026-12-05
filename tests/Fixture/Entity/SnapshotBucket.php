<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\Tests\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;
use Zenstruck\Messenger\Monitor\Snapshot\Storage\Bucket;

#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'snapshot_buckets')]
#[ORM\AttributeOverrides(new ORM\AttributeOverride(name: 'waitTimeSum', column: new ORM\Column(name: 'total_wait_ms', type: 'bigint')))]
final class SnapshotBucket extends Bucket
{
}
