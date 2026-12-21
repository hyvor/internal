<?php

namespace Hyvor\Internal\Tests\Bundle\Comms;

use Hyvor\Internal\Bundle\Comms\Comms;
use Hyvor\Internal\Bundle\Comms\Controller\CommsController;
use Hyvor\Internal\Tests\Bundle\Comms\TestEvent\RegistersTestCommsEvent;
use Hyvor\Internal\Tests\Bundle\Comms\TestEvent\TestEventToCore;
use Hyvor\Internal\Tests\Bundle\Comms\TestEvent\TestEventToCoreResponse;
use Hyvor\Internal\Tests\SymfonyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(CommsController::class)]
class CommsControllerTest extends SymfonyTestCase
{

    use RegistersTestCommsEvent;

    private const string ID = '0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        putenv('DEPLOYMENT=cloud');
        putenv('COMMS_KEY=' . base64_encode('test-comms-key'));
        parent::setUp();
        $this->registerTestCommsEvent($this->container);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        putenv('DEPLOYMENT');
        putenv('COMMS_KEY');
        putenv('COMMS_KEY_PREVIOUS');
    }

    private function reboot(): void
    {
        $this->kernel->shutdown();
        parent::setUp();
        $this->registerTestCommsEvent($this->container);
    }

    private function comms(): Comms
    {
        /** @var Comms $comms */
        $comms = $this->container->get(Comms::class);
        return $comms;
    }

    /**
     * @param array<mixed> $override
     * @return array<mixed>
     */
    private function payload(array $override = []): array
    {
        return array_merge([
            'at' => time(),
            'v' => 2,
            'id' => self::ID,
            'type' => 'test_event_to_core',
            'data' => ['id' => 1],
        ], $override);
    }

    /**
     * @param array<mixed>|string $payload
     */
    private function request(array|string $payload, ?string $key = null): Request
    {
        $content = is_string($payload) ? $payload : json_encode($payload, JSON_THROW_ON_ERROR);
        $request = Request::create('/api/comms/event', 'POST', content: $content);
        $request->headers->set('Content-Type', 'application/json');
        $request->headers->set(
            'X-Signature',
            $key === null ? $this->comms()->signature($content) : hash_hmac('sha256', $content, $key)
        );
        return $request;
    }

    private function onEvent(callable $listener): void
    {
        /** @var EventDispatcherInterface $dispatcher */
        $dispatcher = $this->container->get('event_dispatcher');
        $dispatcher->addListener(TestEventToCore::class, $listener);
    }

    /**
     * @return array<mixed>
     */
    private function assertSignedResponse(Response $response): array
    {
        $this->assertSame(200, $response->getStatusCode());
        $content = (string)$response->getContent();
        $signature = $response->headers->get('X-Signature');
        $this->assertIsString($signature);
        $this->assertSame(
            hash_hmac('sha256', Comms::RESPONSE_SIGNATURE_PREFIX . $content, 'test-comms-key'),
            $signature
        );
        $json = json_decode($content, true);
        $this->assertIsArray($json);
        return $json;
    }

    public function test_fails_on_invalid_signature(): void
    {
        $request = Request::create('/api/comms/event', 'POST', [
            'event' => 'serialized',
            'at' => time()
        ]);
        $request->headers->set('X-Signature', 'wrong');

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('invalid signature');

        $this->kernel->handle($request, catch: false);
    }

    public function test_checks_signature_before_parsing(): void
    {
        $request = $this->request('not json', key: 'wrong-key');

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('invalid signature');

        $this->kernel->handle($request, catch: false);
    }

    public function test_fails_on_non_json_payload(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('invalid payload: not a JSON object');

        $this->kernel->handle($this->request('not json'), catch: false);
    }

    #[TestWith([350])]
    #[TestWith([-350])]
    #[TestWith([null])]
    public function test_fails_when_timestamp_too_long(?int $change): void
    {
        $payload = ['event' => 'serialized', 'at' => $change === null ? null : time() + $change];

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('invalid payload: timestamp out of range');

        $this->kernel->handle($this->request($payload), catch: false);
    }

    public function test_accepts_previous_key(): void
    {
        putenv('COMMS_KEY_PREVIOUS=' . base64_encode('other') . ',' . base64_encode('previous-comms-key'));
        $this->reboot();

        $response = $this->kernel->handle($this->request($this->payload(), key: 'previous-comms-key'));

        $this->assertSignedResponse($response);
    }

    public function test_rejects_unknown_key(): void
    {
        putenv('COMMS_KEY_PREVIOUS=' . base64_encode('previous-comms-key'));
        $this->reboot();

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('invalid signature');

        $this->kernel->handle($this->request($this->payload(), key: 'some-other-key'), catch: false);
    }

    public function test_dispatches_event_and_sends_signed_response(): void
    {
        $userId = null;
        $this->onEvent(function (TestEventToCore $event) use (&$userId) {
            $userId = $event->id;
            $event->setResponse(new TestEventToCoreResponse('bang'));
        });

        // the legacy `event` field is ignored when v2 is present
        $payload = $this->payload(['event' => serialize(new TestEventToCore(99))]);

        $response = $this->kernel->handle($this->request($payload), catch: false);
        $json = $this->assertSignedResponse($response);

        $this->assertSame(1, $userId);
        $this->assertSame(2, $json['v']);
        $this->assertSame(self::ID, $json['id']);
        $this->assertEqualsWithDelta(time(), $json['at'], 2);
        $this->assertSame(['big' => 'bang'], $json['data']);
        $this->assertArrayNotHasKey('response', $json);
    }

    public function test_sends_null_response(): void
    {
        $response = $this->kernel->handle($this->request($this->payload()), catch: false);
        $json = $this->assertSignedResponse($response);
        $this->assertNull($json['data']);
    }

    public function test_dispatches_event_and_sends_error(): void
    {
        $this->onEvent(function (TestEventToCore $event) {
            $event->setError('big bang did not happen', 422);
        });

        $response = $this->kernel->handle($this->request($this->payload()));

        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString(
            '{"message":"big bang did not happen","status":422}',
            (string)$response->getContent()
        );
    }

    public function test_rejects_replayed_request(): void
    {
        // calling the controller directly: the kernel resets services (and the array cache) between requests
        $controller = $this->container->get(CommsController::class);
        $this->assertInstanceOf(CommsController::class, $controller);

        $this->assertSame(200, $controller->event($this->request($this->payload()))->getStatusCode());

        // same event, different id: fine
        $other = $this->request($this->payload(['id' => str_repeat('a', 32)]));
        $this->assertSame(200, $controller->event($other)->getStatusCode());

        $this->expectException(ConflictHttpException::class);
        $this->expectExceptionMessage('replayed request');
        $controller->event($this->request($this->payload()));
    }

    #[TestWith([null])]
    #[TestWith(['short'])]
    #[TestWith(['0123456789ABCDEF0123456789ABCDEF'])]
    public function test_rejects_invalid_id(?string $id): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('invalid payload: id');
        $this->kernel->handle($this->request($this->payload(['id' => $id])), catch: false);
    }

    #[TestWith(['unknown'])]
    #[TestWith([null])]
    #[TestWith([1])]
    public function test_rejects_unknown_type(mixed $type): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('invalid event received: unknown type');
        $this->kernel->handle($this->request($this->payload(['type' => $type])), catch: false);
    }

    /**
     * @param array<mixed>|string|null $data
     */
    #[TestWith([null])]
    #[TestWith(['string'])]
    #[TestWith([[]])]
    #[TestWith([['id' => 'not-an-int']])]
    public function test_rejects_invalid_data(array|string|null $data): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('invalid event received: unable to decode');
        $this->kernel->handle($this->request($this->payload(['data' => $data])), catch: false);
    }

    public function test_rejects_unexpected_response_type(): void
    {
        $this->onEvent(function (TestEventToCore $event) {
            $event->setResponse((object)['big' => 'bang']); // @phpstan-ignore argument.type
        });

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('listener set a response of type stdClass');
        $this->kernel->handle($this->request($this->payload()), catch: false);
    }

    public function test_legacy_fails_on_invalid_event(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('invalid event received: unable to unserialize');

        $this->kernel->handle($this->request(['event' => 'serialized', 'at' => time()]), catch: false);
    }

    public function test_legacy_does_not_unserialize_classes_outside_the_allowlist(): void
    {
        $payload = ['event' => serialize(new \ArrayObject([1])), 'at' => time()];

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('invalid event received: unable to unserialize');

        $this->kernel->handle($this->request($payload), catch: false);
    }

    public function test_legacy_dispatches_event_and_sends_response(): void
    {
        $userId = null;
        $this->onEvent(function (TestEventToCore $event) use (&$userId) {
            $userId = $event->id;
            $event->setResponse(new TestEventToCoreResponse('bang'));
        });

        $payload = ['event' => serialize(new TestEventToCore(1)), 'at' => time()];

        // legacy requests have no unique id, so identical requests must not be treated as replays
        $controller = $this->container->get(CommsController::class);
        $this->assertInstanceOf(CommsController::class, $controller);
        $controller->event($this->request($payload));
        $response = $controller->event($this->request($payload));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull($response->headers->get('X-Signature'));
        $responseObj = json_decode((string)$response->getContent(), true)['response'];
        $responseDeserialized = unserialize($responseObj);

        $this->assertInstanceOf(TestEventToCoreResponse::class, $responseDeserialized);
        $this->assertSame('bang', $responseDeserialized->big);
        $this->assertSame(1, $userId);
    }

    public function test_legacy_dispatches_event_and_sends_error(): void
    {
        $this->onEvent(function (TestEventToCore $event) {
            $event->setError('big bang did not happen', 422);
        });

        $payload = ['event' => serialize(new TestEventToCore(1)), 'at' => time()];
        $response = $this->kernel->handle($this->request($payload));

        $this->assertSame(422, $response->getStatusCode());
    }

    public function test_rejects_non_cloud_deployments(): void
    {
        putenv('DEPLOYMENT=on-prem');
        $this->reboot();

        $this->expectException(NotFoundHttpException::class);
        $this->kernel->handle($this->request($this->payload()), catch: false);
    }

    public function test_rejects_empty_comms_key(): void
    {
        putenv('COMMS_KEY');
        $this->reboot();

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('comms is not configured');
        $this->kernel->handle($this->request($this->payload(), key: ''), catch: false);
    }

}
