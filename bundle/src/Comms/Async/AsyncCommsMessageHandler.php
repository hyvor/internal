<?php

namespace Hyvor\Internal\Bundle\Comms\Async;

use Hyvor\Internal\Bundle\Comms\CommsEventRegistry;
use Hyvor\Internal\Bundle\Comms\CommsInterface;
use Hyvor\Internal\Bundle\Comms\Exception\CommsApiFailedException;
use Hyvor\Internal\Bundle\Comms\Exception\CommsSerializationException;
use Hyvor\Internal\Bundle\Comms\Serializer\CommsSerializer;
use Hyvor\Internal\Component\Component;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler]
class AsyncCommsMessageHandler
{

    public function __construct(
        private CommsInterface $comms,
        private CommsEventRegistry $registry,
        private CommsSerializer $serializer,
    ) {}

    /**
     * @throws CommsApiFailedException
     */
    public function __invoke(AsyncCommsMessage $message): void
    {
        $eventClass = $this->registry->eventClassOf($message->type);
        $to = Component::tryFrom($message->to);

        // retrying will not help with these
        if ($eventClass === null) {
            throw new UnrecoverableMessageHandlingException("unknown comms event type: {$message->type}");
        }
        if ($to === null) {
            throw new UnrecoverableMessageHandlingException("unknown comms component: {$message->to}");
        }

        try {
            $event = $this->serializer->denormalize($message->data, $eventClass);
        } catch (CommsSerializationException $e) {
            throw new UnrecoverableMessageHandlingException($e->getMessage(), previous: $e);
        }

        $this->comms->send($event, $to);
    }

}
