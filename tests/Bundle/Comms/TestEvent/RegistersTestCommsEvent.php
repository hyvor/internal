<?php

namespace Hyvor\Internal\Tests\Bundle\Comms\TestEvent;

use Hyvor\Internal\Bundle\Comms\CommsEventRegistry;
use Symfony\Component\DependencyInjection\Container;

trait RegistersTestCommsEvent
{

    private function registerTestCommsEvent(Container $container): void
    {
        $registry = $container->get(CommsEventRegistry::class);
        assert($registry instanceof CommsEventRegistry);
        $registry->register('test_event_to_core', TestEventToCore::class, TestEventToCoreResponse::class);
    }

}
