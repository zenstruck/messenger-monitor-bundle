<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\History\Storage;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Messenger\Envelope;
use Zenstruck\Collection;
use Zenstruck\Collection\Doctrine\ORM\EntityResult;
use Zenstruck\Messenger\Monitor\History\Model\Flow;
use Zenstruck\Messenger\Monitor\History\Model\MessageTypeMetric;
use Zenstruck\Messenger\Monitor\History\Model\ProcessedMessage;
use Zenstruck\Messenger\Monitor\History\Model\Results;
use Zenstruck\Messenger\Monitor\History\Specification;
use Zenstruck\Messenger\Monitor\History\Storage;

use function Symfony\Component\Clock\now;

/**
 * @author Kevin Bond <kevinbond@gmail.com>
 *
 * @internal
 *
 * @template T of ProcessedMessage
 * @phpstan-import-type Attempt from \Zenstruck\Messenger\Monitor\History\Model\FlowMessage
 */
final class ORMStorage implements Storage
{
    /** @var EntityRepository<T> */
    private EntityRepository $repository;

    /**
     * @param class-string<T> $entityClass
     */
    public function __construct(private ManagerRegistry $registry, private string $entityClass)
    {
    }

    public function find(mixed $id): ?ProcessedMessage
    {
        return $this->repository()->find($id);
    }

    public function flow(string $correlationId): Flow
    {
        $manager = $this->om();
        $metadata = $manager->getClassMetadata($this->entityClass);
        $identifiers = $metadata->getIdentifierFieldNames();

        if (1 !== \count($identifiers) || $metadata->hasAssociation($identifiers[0])) {
            return new Flow();
        }

        $repository = $this->repository();
        $queryBuilder = $repository->createQueryBuilder('m');
        $queryBuilder->select('m.'.$identifiers[0].' AS id', 'm.messageId', 'm.causationId', 'm.type', 'm.description', 'm.transport', 'm.attempt', 'm.failureType', 'm.dispatchedAt', 'm.receivedAt', 'm.finishedAt', 'm.handleTime');
        $queryBuilder->where('m.correlationId = :correlation');
        $queryBuilder->andWhere('m.messageId IS NOT NULL');
        $queryBuilder->setParameter('correlation', $correlationId);
        $queryBuilder->orderBy('m.dispatchedAt', 'ASC');
        $queryBuilder->addOrderBy('m.receivedAt', 'ASC');
        $queryBuilder->addOrderBy('m.finishedAt', 'ASC');
        $queryBuilder->addOrderBy('m.'.$identifiers[0], 'ASC');
        $query = $queryBuilder->getQuery();

        /** @var list<Attempt> $attempts */
        $attempts = $query->getArrayResult();

        return new Flow($attempts);
    }

    public function filter(Specification $specification): Collection
    {
        $queryBuilder = $this->queryBuilderFor($specification);
        $result = new EntityResult($queryBuilder);
        $manager = $queryBuilder->getEntityManager();
        $metadata = $manager->getClassMetadata($this->entityClass);
        $identifiers = $metadata->getIdentifierFieldNames();

        // Doctrine's pagination tree walkers require a single field as the identifier.
        if (1 !== \count($identifiers) || $metadata->hasAssociation($identifiers[0])) {
            return $result;
        }

        return $result->disableOutputWalkers();
    }

    public function purge(Specification $specification): int
    {
        return $this->queryBuilderFor($specification, order: false)->delete()->getQuery()->execute();
    }

    public function perMessageTypeMetrics(Specification $specification): Collection
    {
        $qb = $this->queryBuilderFor($specification->ignoreMessageType(), false)
            ->select('m.type')
            ->addSelect('COUNT(m.type) as total_count')
            ->addSelect('COUNT(m.failureType) as failure_count')
            ->addSelect('AVG(m.waitTime) AS avg_wait_time')
            ->addSelect('AVG(m.handleTime) AS avg_handling_time')
            ->groupBy('m.type')
        ;

        $bounds = $specification->toArray();
        $from = $bounds['from'];
        $to = $bounds['to'];
        $from ??= $this->filter(Specification::new()->sortAscending())->first()?->finishedAt();
        $totalSeconds = $from ? \max(1, \abs(($to ?? now())->getTimestamp() - $from->getTimestamp())) : 0;

        return (new EntityResult($qb))
            ->as(static fn(array $data) => new MessageTypeMetric(
                $data['type'],
                $data['total_count'],
                $data['failure_count'],
                (int) $data['avg_wait_time'],
                (int) $data['avg_handling_time'],
                $totalSeconds,
            ))
        ;
    }

    public function save(Envelope $envelope, Results $results, ?\Throwable $exception = null): void
    {
        $om = $this->om();
        $object = new $this->entityClass($envelope, $results, $exception);

        $om->persist($object);
        $om->flush();
    }

    public function delete(mixed $id): void
    {
        if (!$message = $this->find($id)) {
            return;
        }

        $om = $this->om();

        $om->remove($message);
        $om->flush();
    }

    public function availableMessageTypes(Specification $specification): Collection
    {
        $qb = $this->queryBuilderFor($specification->ignoreMessageType(), false)
            ->select('DISTINCT m.type')
            ->add('orderBy', 'm.type ASC')
        ;

        return (new EntityResult($qb))->asString(); // @phpstan-ignore-line
    }

    public function metrics(Specification $specification): array
    {
        $condition = self::statusCondition($specification->toArray()['status']);
        $queryBuilder = $this->queryBuilderFor($specification, order: false, filterStatus: false);
        $queryBuilder->select(
            'COUNT(m.finishedAt) - COUNT(m.failureType) AS success_count',
            'COUNT(m.failureType) AS failure_count',
            self::averageExpression('m.waitTime', $condition).' AS average_wait_time',
            self::averageExpression('m.handleTime', $condition).' AS average_handling_time',
        );
        $query = $queryBuilder->getQuery();
        /**
         * @var array{
         *     success_count: int|numeric-string,
         *     failure_count: int|numeric-string,
         *     average_wait_time: int|float|numeric-string|null,
         *     average_handling_time: int|float|numeric-string|null,
         * } $row
         */
        $row = $query->getSingleResult();

        return [
            'success_count' => (int) $row['success_count'],
            'failure_count' => (int) $row['failure_count'],
            'average_wait_time' => (int) $row['average_wait_time'],
            'average_handling_time' => (int) $row['average_handling_time'],
        ];
    }

    private function om(): ObjectManager
    {
        return $this->registry->getManagerForClass($this->entityClass) ?? throw new \LogicException(\sprintf('No ObjectManager for "%s".', $this->entityClass));
    }

    /**
     * @return EntityRepository<T>
     */
    private function repository(): EntityRepository
    {
        if (isset($this->repository)) {
            return $this->repository;
        }

        $repository = $this->registry->getRepository($this->entityClass);

        if (!$repository instanceof EntityRepository) {
            throw new \LogicException('Only the ORM is currently supported.');
        }

        return $this->repository = $repository;
    }

    private function queryBuilderFor(Specification $specification, bool $order = true, bool $filterStatus = true): QueryBuilder
    {
        [
            'from' => $from,
            'to' => $to,
            'status' => $status,
            'message_type' => $messageType,
            'transport' => $transport,
            'tags' => $tags,
            'not_tags' => $notTags,
            'sort' => $sort,
            'run_id' => $runId,
            'search' => $search,
        ] = $specification->toArray();

        $qb = $this->repository()->createQueryBuilder('m');

        if ($from) {
            $qb->andWhere('m.finishedAt >= :from')->setParameter('from', $from);
        }

        if ($to) {
            $qb->andWhere('m.finishedAt <= :to')->setParameter('to', $to);
        }

        if ($messageType) {
            $qb->andWhere('m.type = :class')->setParameter('class', $messageType);
        }

        if ($transport) {
            $qb->andWhere('m.transport = :transport')->setParameter('transport', $transport);
        }

        if ($runId) {
            $qb->andWhere('m.runId = :run_id')->setParameter('run_id', $runId);
        }

        if ('' !== $search) {
            $this->applySearch($qb, $search);
        }

        if ($filterStatus && null !== ($condition = self::statusCondition($status))) {
            $qb->andWhere($condition);
        }

        $this->applyTags($qb, $tags);
        $this->applyTags($qb, $notTags, exclude: true);

        if ($order) {
            $qb->add('orderBy', 'm.finishedAt '.\mb_strtoupper($sort));
        }

        return $qb;
    }

    /** @param string[] $tags */
    private function applyTags(QueryBuilder $queryBuilder, array $tags, bool $exclude = false): void
    {
        $field = "CONCAT(',', COALESCE(m.tags, ''), ',')";

        foreach (\array_values($tags) as $index => $tag) {
            $parameter = ($exclude ? 'not_tag' : 'tag').$index;
            $condition = "{$field} LIKE :{$parameter} ESCAPE '!' OR {$field} LIKE :{$parameter}_children ESCAPE '!'";
            $pattern = \strtr($tag, ['!' => '!!', '%' => '!%', '_' => '!_']);

            $queryBuilder->andWhere($exclude ? "NOT ({$condition})" : "({$condition})");
            $queryBuilder->setParameter($parameter, '%,'.$pattern.',%');
            $queryBuilder->setParameter($parameter.'_children', '%,'.$pattern.':%');
        }
    }

    /** @param Specification::SUCCESS|Specification::FAILED|null $status */
    private static function statusCondition(?string $status): ?string
    {
        return match ($status) {
            Specification::SUCCESS => 'm.failureType IS NULL',
            Specification::FAILED => 'm.failureType IS NOT NULL',
            null => null,
        };
    }

    private static function averageExpression(string $field, ?string $condition): string
    {
        if (null === $condition) {
            return "AVG({$field})";
        }

        // DQL requires an expression for ELSE and rejects a bare NULL.
        return "AVG(CASE WHEN {$condition} THEN {$field} ELSE NULLIF(1, 1) END)";
    }

    private function applySearch(QueryBuilder $qb, string $search): void
    {
        $matches = $qb->expr()->orX();

        foreach (['m.description', 'm.tags', 'm.failureMessage', "CONCAT('', m.input)"] as $field) {
            $matches->add("LOWER({$field}) LIKE LOWER(:search) ESCAPE '!'");
        }

        $configuration = $qb->getEntityManager()->getConfiguration();
        $configuration->addCustomNumericFunction('MESSENGER_MONITOR_MATCH_OUTPUT', MatchOutput::class);
        $matches->add('MESSENGER_MONITOR_MATCH_OUTPUT(m.results, :search) = 1');

        $pattern = '%'.\strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $qb->andWhere($matches);
        $qb->setParameter('search', $pattern);
    }
}
