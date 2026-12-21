<?php

namespace Hyvor\Internal\Tests\Bundle\Comms\Async;

use Hyvor\Internal\Bundle\Comms\Async\AsyncCommsMessage;
use Hyvor\Internal\Bundle\Comms\Async\AsyncCommsMessageHandler;
use Hyvor\Internal\Bundle\Comms\Async\AsyncMessage;
use Hyvor\Internal\Bundle\Comms\Async\AsyncMessageHandler;
use Hyvor\Internal\Bundle\Comms\CommsInterface;
use Hyvor\Internal\Bundle\Comms\MockComms;
use Hyvor\Internal\Component\Component;
use Hyvor\Internal\Tests\Bundle\Comms\TestEvent\RegistersTestCommsEvent;
use Hyvor\Internal\Tests\Bundle\Comms\TestEvent\TestEventToCore;
use Hyvor\Internal\Tests\SymfonyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[CoversClass(AsyncCommsMessageHandler::class)]
#[CoversClass(AsyncCommsMessage::class)]
class AsyncCommsMessageHandlerTest extends SymfonyTestCase
{

    use RegistersTestCommsEvent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerTestCommsEvent($this->container);
    }

    private function mockComms(): MockComms
    {
        $comms = $this->container->get(CommsInterface::class);
        $this->assertInstanceOf(MockComms::class, $comms);
        return $comms;
    }

    private function handler(): AsyncCommsMessageHandler
    {
        $handler = $this->container->get(AsyncCommsMessageHandler::class);
        $this->assertInstanceOf(AsyncCommsMessageHandler::class, $handler);
        return $handler;
    }

    public function test_sends_the_event(): void
    {
        ($this->handler())(new AsyncCommsMessage('test_event_to_core', ['id' => 5], 'core'));

        $this->mockComms()->assertSent(
            TestEventToCore::class,
            Component::CORE,
            eventValidator: fn(TestEventToCore $event) => $this->assertSame(5, $event->id)
        );
    }

    /**
     * @param array<mixed> $data
     */
    #[TestWith(['unknown', ['id' => 5], 'core', 'unknown comms event type: unknown'])]
    #[TestWith(['test_event_to_core', ['id' => 5], 'nope', 'unknown comms component: nope'])]
    #[TestWith(['test_event_to_core', ['id' => 'x'], 'core', 'unable to denormalize'])]
    public function test_invalid_messages_are_unrecoverable(
        string $type,
        array $data,
        string $to,
        string $message
    ): void {
        $this->expectException(UnrecoverableMessageHandlingException::class);
        $this->expectExceptionMessage($message);

        ($this->handler())(new AsyncCommsMessage($type, $data, $to));
    }

    public function test_legacy_messages_are_still_handled(): void
    {
        $handler = $this->container->get(AsyncMessageHandler::class);
        $this->assertInstanceOf(AsyncMessageHandler::class, $handler);

        $handler(new AsyncMessage(new TestEventToCore(7), Component::CORE));

        $this->mockComms()->assertSent(TestEventToCore::class, Component::CORE);
    }

}
