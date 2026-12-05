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

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Zenstruck\Messenger\Monitor\Snapshot\Attempt;
use Zenstruck\Messenger\Monitor\Snapshot\Store;

/**
 * @internal
 *
 * @phpstan-import-type Totals from Store
 */
final class ORMStore implements Store
{
    private Connection $connection;
    private string $table;

    /** @var array<string, string> */
    private array $columns;

    /** @param class-string<Bucket> $entityClass */
    public function __construct(EntityManagerInterface $manager, string $entityClass)
    {
        $metadata = $manager->getClassMetadata($entityClass);
        $this->connection = $manager->getConnection();
        $schema = $metadata->getSchemaName();
        $table = $this->connection->quoteSingleIdentifier($metadata->getTableName());
        $this->table = $schema ? $this->connection->quoteSingleIdentifier($schema).'.'.$table : $table;

        foreach (['bucketStart', 'messageType', 'transport', 'successCount', 'failureCount', 'waitTimeSum', 'handlingTimeSum'] as $field) {
            $this->columns[$field] = $this->connection->quoteSingleIdentifier($metadata->getColumnName($field));
        }
    }

    public function record(Attempt $attempt): void
    {
        $values = [
            'bucketStart' => \gmdate('Y-m-d H:i:00', $attempt->finishedAt->getTimestamp()),
            'messageType' => $attempt->messageType,
            'transport' => $attempt->transport,
            'successCount' => $attempt->failed ? 0 : 1,
            'failureCount' => $attempt->failed ? 1 : 0,
            'waitTimeSum' => $attempt->waitTime,
            'handlingTimeSum' => $attempt->handlingTime,
        ];
        $columns = \implode(', ', \array_map($this->column(...), \array_keys($values)));
        $placeholders = \implode(', ', \array_fill(0, \count($values), '?'));
        $sql = \sprintf('INSERT INTO %s (%s) VALUES (%s)', $this->table, $columns, $placeholders);
        $platform = $this->connection->getDatabasePlatform();

        if ($platform instanceof AbstractMySQLPlatform) {
            $updates = [];

            foreach ($this->countColumns() as $column) {
                $updates[] = $column.' = '.$column.' + VALUES('.$column.')';
            }

            $sql .= ' ON DUPLICATE KEY UPDATE '.\implode(', ', $updates);
        } elseif ($platform instanceof SQLitePlatform || $platform instanceof PostgreSQLPlatform) {
            $updates = [];

            foreach ($this->countColumns() as $column) {
                $updates[] = $column.' = '.$column.' + excluded.'.$column;
            }

            $keys = \implode(', ', [$this->column('bucketStart'), $this->column('messageType'), $this->column('transport')]);
            $sql .= ' ON CONFLICT ('.$keys.') DO UPDATE SET '.\implode(', ', $updates);
        } else {
            throw new \LogicException('Snapshot storage supports SQLite, MySQL, MariaDB, and PostgreSQL.');
        }

        $this->connection->executeStatement($sql, \array_values($values));
    }

    public function totals(?\DateTimeImmutable $from, ?\DateTimeImmutable $to, ?string $messageType = null, ?string $transport = null): array
    {
        [$where, $parameters] = $this->conditions($from, $to, $messageType, $transport);
        $row = $this->connection->fetchAssociative('SELECT '.$this->sums().' FROM '.$this->table.$where, $parameters);

        return self::normalize($row ?: []);
    }

    public function perMessageType(?\DateTimeImmutable $from, ?\DateTimeImmutable $to): array
    {
        [$where, $parameters] = $this->conditions($from, $to);
        $type = $this->column('messageType');
        $rows = $this->connection->fetchAllAssociative('SELECT '.$type.' AS message_type, '.$this->sums().' FROM '.$this->table.$where.' GROUP BY '.$type.' ORDER BY '.$type, $parameters);
        $metrics = [];

        foreach ($rows as $row) {
            $metrics[$row['message_type']] = self::normalize($row);
        }

        return $metrics;
    }

    public function firstRecordedAt(): ?\DateTimeImmutable
    {
        $first = $this->connection->fetchOne('SELECT MIN('.$this->column('bucketStart').') FROM '.$this->table);

        return $first ? new \DateTimeImmutable($first, new \DateTimeZone('UTC')) : null;
    }

    private function sums(): string
    {
        return \sprintf(
            'COALESCE(SUM(%s), 0) AS success_count, COALESCE(SUM(%s), 0) AS failure_count, COALESCE(SUM(%s), 0) AS wait_time_sum, COALESCE(SUM(%s), 0) AS handling_time_sum',
            ...$this->countColumns(),
        );
    }

    /** @return list<string> */
    private function countColumns(): array
    {
        return [
            $this->column('successCount'),
            $this->column('failureCount'),
            $this->column('waitTimeSum'),
            $this->column('handlingTimeSum'),
        ];
    }

    private function column(string $field): string
    {
        return $this->columns[$field];
    }

    /**
     * @param  array<string, mixed> $row
     * @return Totals
     */
    private static function normalize(array $row): array
    {
        return [
            'success_count' => (int) ($row['success_count'] ?? 0),
            'failure_count' => (int) ($row['failure_count'] ?? 0),
            'wait_time_sum' => (int) ($row['wait_time_sum'] ?? 0),
            'handling_time_sum' => (int) ($row['handling_time_sum'] ?? 0),
        ];
    }

    /** @return array{string, array<string, string>} */
    private function conditions(?\DateTimeImmutable $from, ?\DateTimeImmutable $to, ?string $messageType = null, ?string $transport = null): array
    {
        $conditions = [];
        $parameters = [];

        if ($from) {
            $conditions[] = $this->column('bucketStart').' >= :from';
            $parameters['from'] = \gmdate('Y-m-d H:i:00', $from->getTimestamp());
        }

        if ($to) {
            $conditions[] = $this->column('bucketStart').' < :to';
            $parameters['to'] = \gmdate('Y-m-d H:i:00', $to->getTimestamp() + 59);
        }

        if ($messageType) {
            $conditions[] = $this->column('messageType').' = :message_type';
            $parameters['message_type'] = $messageType;
        }

        if ($transport) {
            $conditions[] = $this->column('transport').' = :transport';
            $parameters['transport'] = $transport;
        }

        return [$conditions ? ' WHERE '.\implode(' AND ', $conditions) : '', $parameters];
    }
}
