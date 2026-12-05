<?php

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Zenstruck\Messenger\Monitor\Snapshot\Storage\ORMStore;

return static function (ContainerConfigurator $container): void {
    $container->parameters()
        ->set('zenstruck_messenger_monitor.snapshot.orm_enabled', true)
    ;

    $container->services()
        ->set('zenstruck_messenger_monitor.snapshot.store', ORMStore::class)
            ->args([abstract_arg('entity manager'), abstract_arg('bucket class')])
    ;
};
