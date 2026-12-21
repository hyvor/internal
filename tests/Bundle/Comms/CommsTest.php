<?php

namespace Hyvor\Internal\Tests\Bundle\Comms;

use Hyvor\Internal\Bundle\Comms\Async\AsyncCommsMessage;
use Hyvor\Internal\Bundle\Comms\Comms;
use Hyvor\Internal\Bundle\Comms\Event\AbstractEvent;
use Hyvor\Internal\Bundle\Comms\Exception\CommsApiFailedException;
use Hyvor\Internal\Bundle\Comms\Serializer\CommsSerializer;
use Hyvor\Internal\Tests\Bundle\Comms\TestEvent\RegistersTestCommsEvent;
use Hyvor\Internal\Tests\Bundle\Comms\TestEvent\TestEventToCoreResponse;
use Hyvor\Internal\Component\Component;
use Hyvor\Internal\Tests\Helper\UpdatesInternalConfig;
use Hyvor\Internal\Tests\SymfonyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[CoversClass(Comms::class)]
class CommsTest extends SymfonyTestCase
{

    use UpdatesInternalConfig;
    use ClockSensitiveTrait;
    use RegistersTestCommsEvent;

    private const string KEY = 'xLsMjPgwsxg2VMt9XtIF+spm2fDDJ3c1/BhrfMaFgtU=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->updateInternalConfig('commsKey', self::KEY);
        $this->registerTestCommsEvent($this->container);
    }

    private function comms(): Comms
    {
        /** @var Comms $comms */
        $comms = $this->container->get(Comms::class);
        return $comms;
    }

    /**
     * @param Component[] $to
     * @param Component[] $from
     * @return AbstractEvent
     */
    private function event(
        array $to = [],
        array $from = [],
    ): AbstractEvent {
        return new class($to, $from) extends AbstractEvent {
            public function __construct(
                /**
                 * @var Component[]
                 */
                private array $to,
                /**
                 * @var Component[]
                 */
                private array $from,
            ) {
            }

            public function from(): array
            {
                return $this->from;
            }

            public function to(): array
            {
                return $this->to;
            }
        };
    }

    public function test_gets_signature(): void
    {
        $signature = $this->comms()->signature('hello');
        $this->assertSame('da59d514b3f136c06912e83f9792e385023f12edbe21f163a876fe193f5492fc', $signature);
    }

    public function test_send_validates_to_has_one_when_to_is_not_set(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('event to() must return exactly one component when $to is null');

        $this->comms()->send($this->event());
    }

    public function test_validates_from(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('event is not allowed to be sent from component blogs');

        $this->updateInternalConfig('component', 'blogs');
        $this->comms()->send($this->event(from: [Component::TALK]), Component::CORE);
    }

    public function test_validates_to(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('event is not allowed to be sent to component core');
        $this->comms()->send($this->event(to: [Component::TALK]), Component::CORE);
    }

    /**
     * Mocks a v2 receiver
     * @param null|callable(array<mixed> $request, array<mixed> $response): array<mixed> $modify
     */
    private function mockV2Receiver(
        ?object $responseObject,
        ?callable $modify = null,
        ?string $signingKey = null,
    ): void {
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (
            $responseObject,
            $modify,
            $signingKey,
        ) {
            $request = json_decode($options['body'], true);
            $responseJson = [
                'v' => 2,
                'id' => $request['id'],
                'at' => $request['at'],
                'data' => $responseObject ? new CommsSerializer()->normalize($responseObject) : null,
            ];
            if ($modify) {
                $responseJson = $modify($request, $responseJson);
            }
            $body = CommsSerializer::jsonEncode($responseJson);
            $key = $signingKey ?? (string)base64_decode(self::KEY);
            return new MockResponse($body, [
                'response_headers' => [
                    'Content-Type' => 'application/json',
                    'X-Signature' => hash_hmac('sha256', Comms::RESPONSE_SIGNATURE_PREFIX . $body, $key),
                ],
            ]);
        });
        $this->container->set(HttpClientInterface::class, $httpClient);
    }

    public function test_sends(): void
    {
        static::mockTime('2025-06-01');

        $requestOptions = null;
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$requestOptions) {
            $requestOptions = $options;
            $this->assertSame('POST', $method);
            $this->assertSame('https://hyvor.internal/api/comms/event', $url);

            $request = json_decode($options['body'], true);
            $body = CommsSerializer::jsonEncode([
                'v' => 2,
                'id' => $request['id'],
                'at' => $request['at'],
                'data' => ['big' => 'world'],
            ]);
            return new MockResponse($body, [
                'response_headers' => [
                    'X-Signature' => $this->comms()->signature(Comms::RESPONSE_SIGNATURE_PREFIX . $body),
                ],
            ]);
        });
        $this->container->set(HttpClientInterface::class, $httpClient);

        // automatically sent to CORE
        $eventResponse = $this->comms()->send(new TestEvent\TestEventToCore(1));

        $this->assertInstanceOf(TestEventToCoreResponse::class, $eventResponse);
        $this->assertSame('world', $eventResponse->big);

        $this->assertNotNull($requestOptions);
        $headers = $requestOptions['headers'];
        $this->assertContains('Content-Type: application/json', $headers);

        $body = $requestOptions['body'];
        $this->assertContains('X-Signature: ' . $this->comms()->signature($body), $headers);

        $json = json_decode($body, true);
        $this->assertSame(1748736000, $json['at']);
        $this->assertSame(2, $json['v']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $json['id']);
        $this->assertSame('test_event_to_core', $json['type']);
        $this->assertSame(['id' => 1], $json['data']);

        // legacy, for receivers that do not support v2 yet
        $event = unserialize($json['event']);
        $this->assertInstanceOf(TestEvent\TestEventToCore::class, $event);
        $this->assertSame(1, $event->id);
    }

    public function test_sends_unique_ids(): void
    {
        $ids = [];
        $this->container->set(HttpClientInterface::class, new MockHttpClient(function ($method, $url, $options) use (&$ids) {
            $ids[] = json_decode($options['body'], true)['id'];
            return new JsonMockResponse(['response' => serialize(null)]);
        }));

        $this->comms()->send(new TestEvent\TestEventToCore(1));
        $this->comms()->send(new TestEvent\TestEventToCore(1));

        $this->assertCount(2, array_unique($ids));
    }

    public function test_receives_null_response(): void
    {
        $this->mockV2Receiver(null);
        $this->assertNull($this->comms()->send(new TestEvent\TestEventToCore(1)));
    }

    public function test_accepts_response_signed_with_previous_key(): void
    {
        $this->updateInternalConfig('commsKeyPrevious', base64_encode('previous'));
        $this->mockV2Receiver(new TestEventToCoreResponse('world'), signingKey: 'previous');

        $response = $this->comms()->send(new TestEvent\TestEventToCore(1));
        $this->assertInstanceOf(TestEventToCoreResponse::class, $response);
    }

    public function test_rejects_response_with_invalid_signature(): void
    {
        $this->mockV2Receiver(new TestEventToCoreResponse('world'), signingKey: 'attacker');

        $this->expectException(CommsApiFailedException::class);
        $this->expectExceptionMessage('Invalid response signature');
        $this->comms()->send(new TestEvent\TestEventToCore(1));
    }

    public function test_rejects_response_without_signature(): void
    {
        $this->container->set(HttpClientInterface::class, new MockHttpClient(
            new JsonMockResponse(['v' => 2, 'id' => 'x', 'at' => time(), 'data' => null])
        ));

        $this->expectException(CommsApiFailedException::class);
        $this->expectExceptionMessage('Invalid response signature');
        $this->comms()->send(new TestEvent\TestEventToCore(1));
    }

    public function test_rejects_response_of_another_request(): void
    {
        $this->mockV2Receiver(null, fn($req, $res) => [...$res, 'id' => str_repeat('a', 32)]);

        $this->expectException(CommsApiFailedException::class);
        $this->expectExceptionMessage('Response id does not match the request id');
        $this->comms()->send(new TestEvent\TestEventToCore(1));
    }

    public function test_rejects_stale_response(): void
    {
        $this->mockV2Receiver(null, fn($req, $res) => [...$res, 'at' => $req['at'] - 301]);

        $this->expectException(CommsApiFailedException::class);
        $this->expectExceptionMessage('Response timestamp out of range');
        $this->comms()->send(new TestEvent\TestEventToCore(1));
    }

    public function test_rejects_undecodable_response(): void
    {
        $this->mockV2Receiver(null, fn($req, $res) => [...$res, 'data' => ['nope' => true]]);

        $this->expectException(CommsApiFailedException::class);
        $this->expectExceptionMessage('Decoding error: unable to denormalize');
        $this->comms()->send(new TestEvent\TestEventToCore(1));
    }

    public function test_rejects_non_json_response(): void
    {
        $this->container->set(HttpClientInterface::class, new MockHttpClient(new MockResponse('oops')));

        $this->expectException(CommsApiFailedException::class);
        $this->expectExceptionMessage('response is not a JSON object');
        $this->comms()->send(new TestEvent\TestEventToCore(1));
    }

    public function test_receives_legacy_response(): void
    {
        $this->container->set(HttpClientInterface::class, new MockHttpClient(
            new JsonMockResponse(['response' => serialize(new TestEventToCoreResponse('world'))])
        ));

        $response = $this->comms()->send(new TestEvent\TestEventToCore(1));
        $this->assertInstanceOf(TestEventToCoreResponse::class, $response);
        $this->assertSame('world', $response->big);
    }

    public function test_receives_legacy_null_response(): void
    {
        $this->container->set(HttpClientInterface::class, new MockHttpClient(
            new JsonMockResponse(['response' => serialize(null)])
        ));

        $this->assertNull($this->comms()->send(new TestEvent\TestEventToCore(1)));
    }

    /**
     * @param mixed $response
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidLegacyResponses')]
    public function test_rejects_invalid_legacy_response(mixed $response): void
    {
        $this->container->set(HttpClientInterface::class, new MockHttpClient(
            new JsonMockResponse(['response' => $response])
        ));

        $this->expectException(CommsApiFailedException::class);
        $this->comms()->send(new TestEvent\TestEventToCore(1));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidLegacyResponses(): iterable
    {
        yield 'class outside the allowlist' => [serialize(new \ArrayObject([1]))];
        yield 'not serialized' => ['garbage'];
        yield 'not an object' => [serialize('string')];
        yield 'not a string' => [123];
    }

    public function test_send_async(): void
    {
        $this->comms()->sendAsync(new TestEvent\TestEventToCore(5), transport: 'default');

        $transport = $this->container->get('messenger.transport.default');
        $this->assertInstanceOf(InMemoryTransport::class, $transport);
        $sent = $transport->getSent();
        $this->assertCount(1, $sent);

        $message = $sent[0]->getMessage();
        $this->assertInstanceOf(AsyncCommsMessage::class, $message);
        $this->assertSame('test_event_to_core', $message->type);
        $this->assertSame(['id' => 5], $message->data);
        $this->assertSame('core', $message->to);
    }

    public function test_verify_signature(): void
    {
        $this->updateInternalConfig('commsKeyPrevious', base64_encode('previous'));

        $this->assertTrue($this->comms()->verifySignature('hello', $this->comms()->signature('hello')));
        $this->assertTrue($this->comms()->verifySignature('hello', hash_hmac('sha256', 'hello', 'previous')));
        $this->assertFalse($this->comms()->verifySignature('hello', hash_hmac('sha256', 'hello', 'other')));
        $this->assertFalse($this->comms()->verifySignature('hello2', $this->comms()->signature('hello')));
    }
}
