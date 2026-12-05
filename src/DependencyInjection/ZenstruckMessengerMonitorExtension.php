<?php

/*
 * This file is part of the zenstruck/messenger-monitor-bundle package.
 *
 * (c) Kevin Bond <kevinbond@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Zenstruck\Messenger\Monitor\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\DependencyInjection\ConfigurableExtension;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Scheduler\Schedule;
use Zenstruck\Messenger\Monitor\History\Model\ProcessedMessage;
use Zenstruck\Messenger\Monitor\Snapshot\Storage\Bucket;

/**
 * @author Kevin Bond <kevinbond@gmail.com>
 */
final class ZenstruckMessengerMonitorExtension extends ConfigurableExtension implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $builder = new TreeBuilder('zenstruck_messenger_monitor');

        $builder->getRootNode()
            ->children()
                ->arrayNode('storage')
                    ->children()
                        ->booleanNode('auto_stamp')
                            ->info('Whether to add a MonitorStamp when dispatching messages to a transport.')
                            ->defaultTrue()
                        ->end()
                        ->booleanNode('store_input')
                            ->info('Whether to store message input in history by default.')
                            ->defaultFalse()
                        ->end()
                        ->arrayNode('exclude')
                            ->info('Message classes to exclude from history (can be abstract/interface)')
                            ->scalarPrototype()
                                ->validate()
                                    ->ifTrue(static fn($v) => !\class_exists($v) && !\interface_exists($v))
                                    ->thenInvalid('Class/interface does not exist.')
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('orm')
                            ->children()
                                ->scalarNode('entity_class')
                                    ->info(\sprintf('Your Doctrine entity class that extends "%s"', ProcessedMessage::class))
                                    ->validate()
                                        ->ifTrue(static fn($v) => ProcessedMessage::class === $v || !\is_a($v, ProcessedMessage::class, true))
                                        ->thenInvalid(\sprintf('Your Doctrine entity class must extend "%s"', ProcessedMessage::class))
                                    ->end()
                                ->end()
                                ->scalarNode('entity_manager')
                                    ->info('Doctrine entity manager to use.')
                                    ->defaultValue('default')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('snapshots')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->scalarNode('store')
                            ->info('Use "doctrine" or a service ID implementing Snapshot\\Store.')
                            ->cannotBeEmpty()
                            ->defaultValue('doctrine')
                        ->end()
                        ->scalarNode('entity_class')
                            ->info(\sprintf('For the Doctrine store, your entity class extending "%s".', Bucket::class))
                            ->validate()
                                ->ifTrue(static fn($v) => Bucket::class === $v || !\is_a($v, Bucket::class, true))
                                ->thenInvalid(\sprintf('Your snapshot entity class must extend "%s".', Bucket::class))
                            ->end()
                        ->end()
                        ->scalarNode('entity_manager')->defaultValue('default')->end()
                    ->end()
                ->end()
                ->arrayNode('cache')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('pool')
                            ->info('Cache pool to use for worker cache.')
                            ->defaultValue('cache.app')
                        ->end()
                        ->integerNode('expired_worker_ttl')
                            ->info('How long to keep expired workers in cache (in seconds).')
                            ->defaultValue(3600)
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;

        return $builder;
    }

    public function getConfiguration(array $config, ContainerBuilder $container): ConfigurationInterface // @phpstan-ignore-line
    {
        return $this;
    }

    protected function loadInternal(array $mergedConfig, ContainerBuilder $container): void // @phpstan-ignore-line
    {
        $loader = new PhpFileLoader($container, new FileLocator(__DIR__.'/../../config'));
        $loader->load('services.php');

        $container->getDefinition('.zenstruck_messenger_monitor.worker_cache')
            ->setArgument(0, new Reference($mergedConfig['cache']['pool']))
            ->setArgument(1, $mergedConfig['cache']['expired_worker_ttl']);

        if (\class_exists(Schedule::class)) {
            $loader->load('schedule.php');
        }

        if (\class_exists(MessageEvent::class)) {
            $loader->load('mailer.php');
        }

        $entity = $mergedConfig['storage']['orm']['entity_class'] ?? null;

        if ($entity && !$mergedConfig['snapshots']['enabled']) {
            throw new InvalidConfigurationException('History storage requires snapshots.enabled: true.');
        }

        if ($entity) {
            $loader->load('storage_orm.php');
            $container->setParameter(
                'zenstruck_messenger_monitor.history.orm_manager',
                $mergedConfig['storage']['orm']['entity_manager'],
            );
            $container->getDefinition('zenstruck_messenger_monitor.history.storage')
                ->setArgument(1, $entity)
            ;
            $container->getDefinition('.zenstruck_messenger_monitor.listener.receive_monitor_stamp')
                ->setArgument(0, $mergedConfig['storage']['exclude'])
                ->setArgument(2, $mergedConfig['storage']['store_input'])
            ;

            if (!$mergedConfig['storage']['auto_stamp']) {
                $container->removeDefinition('.zenstruck_messenger_monitor.listener.add_monitor_stamp');
            }

            if (!\class_exists(Schedule::class)) {
                $container->removeDefinition('.zenstruck_messenger_monitor.command.schedule_purge');
            }
        }

        if ($mergedConfig['snapshots']['enabled']) {
            $loader->load('snapshot.php');

            if ('doctrine' === $mergedConfig['snapshots']['store']) {
                $bucketClass = $mergedConfig['snapshots']['entity_class'] ?? null;

                if (!$bucketClass) {
                    throw new InvalidConfigurationException('The Doctrine snapshot store requires snapshots.entity_class.');
                }

                $loader->load('snapshot_orm.php');
                $manager = $mergedConfig['snapshots']['entity_manager'];
                $container->setParameter('zenstruck_messenger_monitor.snapshot.orm_manager', $manager);
                $container->getDefinition('zenstruck_messenger_monitor.snapshot.store')
                    ->setArgument(0, new Reference('doctrine.orm.'.$manager.'_entity_manager'))
                    ->setArgument(1, $bucketClass);
            } else {
                $container->setAlias('zenstruck_messenger_monitor.snapshot.store', $mergedConfig['snapshots']['store']);
            }
        }
    }
}
