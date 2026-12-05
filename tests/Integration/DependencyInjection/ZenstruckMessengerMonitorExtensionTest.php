<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\Tests\Integration\DependencyInjection;

use Matthias\SymfonyDependencyInjectionTest\PhpUnit\AbstractExtensionTestCase;
use Matthias\SymfonyDependencyInjectionTest\PhpUnit\ContainerBuilderHasAliasConstraint;
use Matthias\SymfonyDependencyInjectionTest\PhpUnit\ContainerBuilderHasServiceDefinitionConstraint;
use PHPUnit\Framework\Constraint\LogicalNot;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\MergeExtensionConfigurationPass;
use Symfony\Component\Messenger\Cooldown\CooldownStrategyInterface;
use Symfony\Component\Messenger\Event\HandlerFailureEvent;
use Symfony\Component\Messenger\Event\HandlerStartingEvent;
use Symfony\Component\Messenger\Event\HandlerSuccessEvent;
use Symfony\Component\Messenger\Middleware\InboxMiddleware;
use Zenstruck\Messenger\Monitor\DependencyInjection\ZenstruckMessengerMonitorExtension;
use Zenstruck\Messenger\Monitor\EventListener\AddMonitorStampListener;
use Zenstruck\Messenger\Monitor\EventListener\CaptureExecutionListener;
use Zenstruck\Messenger\Monitor\EventListener\HandleMonitorStampListener;
use Zenstruck\Messenger\Monitor\EventListener\ReceiveMonitorStampListener;
use Zenstruck\Messenger\Monitor\History\Model\ProcessedMessage;
use Zenstruck\Messenger\Monitor\History\Storage;
use Zenstruck\Messenger\Monitor\History\Storage\ORMStorage;
use Zenstruck\Messenger\Monitor\Middleware\InboxMonitoringMiddleware;
use Zenstruck\Messenger\Monitor\Middleware\SchedulerMonitoringMiddleware;
use Zenstruck\Messenger\Monitor\Snapshot\RecordListener;
use Zenstruck\Messenger\Monitor\Snapshot\Storage\ORMStore as SnapshotORMStore;
use Zenstruck\Messenger\Monitor\Snapshot\Store as SnapshotStore;
use Zenstruck\Messenger\Monitor\Tests\Fixture\Entity\ProcessedMessage as ProcessedMessageImpl;
use Zenstruck\Messenger\Monitor\Tests\Fixture\Entity\SnapshotBucket;
use Zenstruck\Messenger\Monitor\Tests\Fixture\SnapshotStore as CustomSnapshotStore;
use Zenstruck\Messenger\Monitor\Transports;
use Zenstruck\Messenger\Monitor\Worker\CooldownStrategyLocator;
use Zenstruck\Messenger\Monitor\Workers;

/**
 * @author Kevin Bond <kevinbond@gmail.com>
 */
final class ZenstruckMessengerMonitorExtensionTest extends AbstractExtensionTestCase
{
    /**
     * @test
     */
    public function no_config(): void
    {
        $this->load();

        $this->assertContainerBuilderHasAlias(Transports::class, 'zenstruck_messenger_monitor.transports');
        $this->assertContainerBuilderHasAlias(Workers::class, 'zenstruck_messenger_monitor.workers');
        $this->assertThat($this->container, new LogicalNot(new ContainerBuilderHasAliasConstraint(Storage::class)));
        $this->assertThat($this->container, new LogicalNot(new ContainerBuilderHasAliasConstraint(SnapshotStore::class)));
        $this->assertThat($this->container, new LogicalNot(new ContainerBuilderHasServiceDefinitionConstraint('.zenstruck_messenger_monitor.listener.add_monitor_stamp')));
        $this->assertThat($this->container, new LogicalNot(new ContainerBuilderHasServiceDefinitionConstraint('.zenstruck_messenger_monitor.listener.receive_monitor_stamp')));
        $this->assertThat($this->container, new LogicalNot(new ContainerBuilderHasServiceDefinitionConstraint('.zenstruck_messenger_monitor.listener.handle_monitor_stamp')));
    }

    /** @test */
    public function snapshots_can_be_enabled_without_history(): void
    {
        $this->load(['snapshots' => ['enabled' => true, 'entity_class' => SnapshotBucket::class]]);

        $this->assertContainerBuilderHasService('zenstruck_messenger_monitor.snapshot.store', SnapshotORMStore::class);
        $this->assertContainerBuilderHasAlias(SnapshotStore::class, 'zenstruck_messenger_monitor.snapshot.store');
        $this->assertContainerBuilderHasService('.zenstruck_messenger_monitor.snapshot.listener', RecordListener::class);
        $this->assertThat($this->container, new LogicalNot(new ContainerBuilderHasAliasConstraint(Storage::class)));
    }

    /** @test */
    public function a_custom_snapshot_store_does_not_load_doctrine_storage(): void
    {
        $this->container->register('app.snapshot_store', CustomSnapshotStore::class);
        $this->load(['snapshots' => ['enabled' => true, 'store' => 'app.snapshot_store']]);

        $this->assertContainerBuilderHasAlias('zenstruck_messenger_monitor.snapshot.store', 'app.snapshot_store');
        $this->assertContainerBuilderHasAlias(SnapshotStore::class, 'zenstruck_messenger_monitor.snapshot.store');
        $this->assertContainerBuilderHasService('.zenstruck_messenger_monitor.snapshot.listener', RecordListener::class);
        $this->assertThat($this->container, new LogicalNot(new ContainerBuilderHasServiceDefinitionConstraint('zenstruck_messenger_monitor.snapshot.store')));
        $this->assertFalse($this->container->hasParameter('zenstruck_messenger_monitor.snapshot.orm_enabled'));
    }

    /** @test */
    public function doctrine_snapshot_store_requires_a_bucket_entity(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The Doctrine snapshot store requires snapshots.entity_class.');

        $this->load(['snapshots' => ['enabled' => true]]);
    }

    /** @test */
    public function history_requires_snapshots(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('History storage requires snapshots.enabled: true.');

        $this->load(['storage' => ['orm' => ['entity_class' => ProcessedMessageImpl::class]]]);
    }

    /** @test */
    public function cooldown_monitoring_is_registered_only_when_supported(): void
    {
        $this->load();
        $service = '.zenstruck_messenger_monitor.cooldown_strategy_locator';

        if (!\interface_exists(CooldownStrategyInterface::class)) {
            $this->assertThat($this->container, new LogicalNot(new ContainerBuilderHasServiceDefinitionConstraint($service)));

            return;
        }

        $this->assertContainerBuilderHasService($service, CooldownStrategyLocator::class);
        $this->assertSame('messenger.cooldown_strategy_locator', $this->container->getDefinition($service)->getDecoratedService()[0]);
    }

    /**
     * @test
     */
    public function orm_config(): void
    {
        $this->load(['snapshots' => ['enabled' => true, 'entity_class' => SnapshotBucket::class], 'storage' => ['orm' => ['entity_class' => ProcessedMessageImpl::class]]]);

        $this->assertContainerBuilderHasAlias(Transports::class, 'zenstruck_messenger_monitor.transports');
        $this->assertContainerBuilderHasAlias(Workers::class, 'zenstruck_messenger_monitor.workers');
        $this->assertContainerBuilderHasService('zenstruck_messenger_monitor.history.storage', ORMStorage::class);
        $this->assertContainerBuilderHasServiceDefinitionWithArgument('zenstruck_messenger_monitor.history.storage', 1, ProcessedMessageImpl::class);
        $this->assertContainerBuilderHasAlias(Storage::class, 'zenstruck_messenger_monitor.history.storage');
        $this->assertContainerBuilderHasService('.zenstruck_messenger_monitor.listener.add_monitor_stamp', AddMonitorStampListener::class);
        $this->assertContainerBuilderHasService('.zenstruck_messenger_monitor.listener.receive_monitor_stamp', ReceiveMonitorStampListener::class);
        $this->assertContainerBuilderHasServiceDefinitionWithArgument('.zenstruck_messenger_monitor.listener.receive_monitor_stamp', 0, []);
        $this->assertContainerBuilderHasService('.zenstruck_messenger_monitor.listener.handle_monitor_stamp', HandleMonitorStampListener::class);
    }

    /**
     * @test
     */
    public function storage_without_auto_stamp(): void
    {
        $this->load(['snapshots' => ['enabled' => true, 'entity_class' => SnapshotBucket::class], 'storage' => [
            'orm' => ['entity_class' => ProcessedMessageImpl::class],
            'auto_stamp' => false,
        ]]);

        $this->assertThat($this->container, new LogicalNot(new ContainerBuilderHasServiceDefinitionConstraint('.zenstruck_messenger_monitor.listener.add_monitor_stamp')));
        $this->assertContainerBuilderHasService('.zenstruck_messenger_monitor.listener.receive_monitor_stamp', ReceiveMonitorStampListener::class);
        $this->assertContainerBuilderHasService('.zenstruck_messenger_monitor.listener.handle_monitor_stamp', HandleMonitorStampListener::class);
        $this->assertContainerBuilderHasService('.zenstruck_messenger_monitor.middleware.scheduler', SchedulerMonitoringMiddleware::class);
    }

    /** @test */
    public function captures_execution_measurements_when_handler_events_are_available(): void
    {
        $this->load(['snapshots' => ['enabled' => true, 'entity_class' => SnapshotBucket::class], 'storage' => ['orm' => ['entity_class' => ProcessedMessageImpl::class]]]);
        $service = '.zenstruck_messenger_monitor.listener.capture_execution';

        if (!\class_exists(HandlerSuccessEvent::class)) {
            $this->assertThat($this->container, new LogicalNot(new ContainerBuilderHasServiceDefinitionConstraint($service)));

            return;
        }

        $this->assertContainerBuilderHasService($service, CaptureExecutionListener::class);
        $this->assertContainerBuilderHasServiceDefinitionWithTag($service, 'kernel.event_listener', ['event' => HandlerStartingEvent::class, 'method' => 'onStart']);
        $this->assertContainerBuilderHasServiceDefinitionWithTag($service, 'kernel.event_listener', ['event' => HandlerSuccessEvent::class]);
        $this->assertContainerBuilderHasServiceDefinitionWithTag($service, 'kernel.event_listener', ['event' => HandlerFailureEvent::class]);
    }

    /** @test */
    public function registers_inbox_monitoring_only_when_supported(): void
    {
        $this->load(['snapshots' => ['enabled' => true, 'entity_class' => SnapshotBucket::class], 'storage' => ['orm' => ['entity_class' => ProcessedMessageImpl::class]]]);
        $service = '.zenstruck_messenger_monitor.middleware.inbox';

        if (!\class_exists(InboxMiddleware::class)) {
            $this->assertThat($this->container, new LogicalNot(new ContainerBuilderHasServiceDefinitionConstraint($service)));

            return;
        }

        $this->assertContainerBuilderHasService($service, InboxMonitoringMiddleware::class);
    }

    /**
     * @test
     */
    public function orm_config_uses_default_entity_manager(): void
    {
        $this->load(['snapshots' => ['enabled' => true, 'entity_class' => SnapshotBucket::class], 'storage' => ['orm' => ['entity_class' => ProcessedMessageImpl::class]]]);

        $this->assertContainerBuilderHasParameter('zenstruck_messenger_monitor.history.orm_manager', 'default');
    }

    /**
     * @test
     */
    public function orm_config_with_custom_entity_manager(): void
    {
        $this->load(['snapshots' => ['enabled' => true, 'entity_class' => SnapshotBucket::class], 'storage' => ['orm' => ['entity_class' => ProcessedMessageImpl::class, 'entity_manager' => 'custom']]]);

        $this->assertContainerBuilderHasParameter('zenstruck_messenger_monitor.history.orm_manager', 'custom');
    }

    /**
     * @test
     */
    public function flat_orm_manager_parameter_takes_precedence(): void
    {
        $this->container->setParameter('zenstruck_messenger_monitor.history.orm_manager', 'legacy');
        $this->container->loadFromExtension('zenstruck_messenger_monitor', [
            'snapshots' => ['enabled' => true, 'entity_class' => SnapshotBucket::class],
            'storage' => ['orm' => ['entity_class' => ProcessedMessageImpl::class, 'entity_manager' => 'custom']],
        ]);

        $mergePass = new MergeExtensionConfigurationPass();
        $mergePass->process($this->container);

        $this->assertContainerBuilderHasParameter('zenstruck_messenger_monitor.history.orm_manager', 'legacy');
    }

    /**
     * @test
     */
    public function storage_with_excluded_classes(): void
    {
        $this->load(['snapshots' => ['enabled' => true, 'entity_class' => SnapshotBucket::class], 'storage' => [
            'orm' => ['entity_class' => ProcessedMessageImpl::class],
            'exclude' => ['stdClass'],
        ]]);

        $this->assertContainerBuilderHasServiceDefinitionWithArgument('.zenstruck_messenger_monitor.listener.receive_monitor_stamp', 0, [\stdClass::class]);
    }

    /**
     * @test
     */
    public function invalid_exclude_class(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['snapshots' => ['enabled' => true, 'entity_class' => SnapshotBucket::class], 'storage' => [
            'exclude' => ['invalid'],
        ]]);
    }

    /**
     * @test
     */
    public function non_orm_entity(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['snapshots' => ['enabled' => true, 'entity_class' => SnapshotBucket::class], 'storage' => ['orm' => ['entity_class' => 'invalid']]]);
    }

    /**
     * @test
     */
    public function non_extended_orm_entity(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['snapshots' => ['enabled' => true, 'entity_class' => SnapshotBucket::class], 'storage' => ['orm' => ['entity_class' => ProcessedMessage::class]]]);
    }

    /**
     * @test
     */
    public function cache_config(): void
    {
        $this->load(['cache' => ['pool' => 'cache.app', 'expired_worker_ttl' => 7200]]);

        $workerCacheDefinition = $this->container->getDefinition('.zenstruck_messenger_monitor.worker_cache');

        $this->assertEquals('cache.app', (string) $workerCacheDefinition->getArgument(0));
        $this->assertEquals(7200, $workerCacheDefinition->getArgument(1));
    }

    protected function getContainerExtensions(): array
    {
        return [new ZenstruckMessengerMonitorExtension()];
    }
}
