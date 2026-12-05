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

use Zenstruck\Collection;
use Zenstruck\Messenger\Monitor\History\Model\ProcessedMessage;

/** Results from recorded message history. */
final class ResultSet
{
    /** @var Collection<ProcessedMessage, int> */
    private Collection $messages;

    public function __construct(private Storage $storage, private Specification $specification)
    {
    }

    /** @return Collection<ProcessedMessage, int> */
    public function messages(): Collection
    {
        return $this->messages ??= $this->storage->filter($this->specification);
    }

    public function totalCount(): int
    {
        return \count($this->messages());
    }

    public function failureCount(): int
    {
        if (Specification::SUCCESS === $this->specification->toArray()['status']) {
            return 0;
        }

        return \count($this->storage->filter($this->specification->failures()));
    }
}
