<?php

namespace Hyvor\Internal\Bundle\Comms\Async;

use Symfony\Component\Messenger\Attribute\AsMessage;

/**
 * Queued Comms event (CommsInterface::sendAsync()).
 * Holds only JSON-safe data, so it works with any Messenger transport serializer,
 * including `messenger.transport.symfony_serializer`.
 */
#[AsMessage]
final class AsyncCommsMessage
{

    /**
     * @param string $type event wire name (see CommsEventRegistry)
     * @param array<mixed> $data normalized event (see CommsSerializer)
     * @param string $to Component value
     */
    public function __construct(
        public readonly string $type,
        public readonly array $data,
        public readonly string $to,
    ) {}

}
