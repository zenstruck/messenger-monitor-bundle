<?php

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\Messenger\Event\SendMessageToTransportsEvent;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Zenstruck\Messenger\Monitor\Snapshot\RecordListener;
use Zenstruck\Messenger\Monitor\Snapshot\Store;

return static function (ContainerConfigurator $container): void {
    $container->services()
        ->alias(Store::class, 'zenstruck_messenger_monitor.snapshot.store')

        ->set('.zenstruck_messenger_monitor.snapshot.listener', RecordListener::class)
            ->args([
                service('zenstruck_messenger_monitor.snapshot.store'),
                service('logger')->nullOnInvalid(),
            ])
            ->tag('kernel.event_listener', ['method' => 'onSend', 'event' => SendMessageToTransportsEvent::class])
            ->tag('kernel.event_listener', ['method' => 'onReceive', 'event' => WorkerMessageReceivedEvent::class])
            ->tag('kernel.event_listener', ['method' => 'onSuccess', 'event' => WorkerMessageHandledEvent::class, 'priority' => -90])
            ->tag('kernel.event_listener', ['method' => 'onFailure', 'event' => WorkerMessageFailedEvent::class, 'priority' => -90])
    ;
};
