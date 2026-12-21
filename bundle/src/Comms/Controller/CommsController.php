<?php

namespace Hyvor\Internal\Bundle\Comms\Controller;

use Hyvor\Internal\Bundle\Comms\Comms;
use Hyvor\Internal\Bundle\Comms\CommsEventRegistry;
use Hyvor\Internal\Bundle\Comms\CommsInterface;
use Hyvor\Internal\Bundle\Comms\Event\AbstractEvent;
use Hyvor\Internal\Bundle\Comms\Exception\CommsSerializationException;
use Hyvor\Internal\Bundle\Comms\Serializer\CommsSerializer;
use Hyvor\Internal\InternalConfig;
use Psr\Cache\CacheItemPoolInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

class CommsController extends AbstractController
{

    private const string REPLAY_CACHE_PREFIX = 'hyvor_comms_replay_';

    public function __construct(
        private EventDispatcherInterface $ed,
        private CommsInterface $comms,
        private InternalConfig $internalConfig,
        private CommsEventRegistry $registry,
        private CommsSerializer $serializer,
        private CacheItemPoolInterface $cache,
    ) {}

    #[Route('/api/comms/event', methods: 'POST')]
    public function event(Request $request): JsonResponse
    {
        if (!$this->internalConfig->getDeployment()->isCloud()) {
            throw new NotFoundHttpException();
        }

        if ($this->internalConfig->getCommsKey() === '') {
            throw new HttpException(503, 'comms is not configured');
        }

        // authenticate first, parse later
        $jsonPayload = $request->getContent();
        $signature = $request->headers->get('x-signature');

        if (!is_string($signature) || !$this->comms->verifySignature($jsonPayload, $signature)) {
            throw new BadRequestHttpException('invalid signature');
        }

        $input = json_decode($jsonPayload, true);

        if (!is_array($input)) {
            throw new BadRequestHttpException('invalid payload: not a JSON object');
        }

        $at = $input['at'] ?? null;
        if (!is_int($at) || abs(time() - $at) > Comms::MAX_CLOCK_SKEW) {
            throw new BadRequestHttpException('invalid payload: timestamp out of range');
        }

        if (($input['v'] ?? null) === Comms::VERSION) {
            return $this->handle($input);
        }

        return $this->handleLegacy($input);
    }

    /**
     * @param array<mixed> $input
     */
    private function handle(array $input): JsonResponse
    {
        $id = $input['id'] ?? null;
        if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/', $id)) {
            throw new BadRequestHttpException('invalid payload: id');
        }

        $this->rejectReplay($id);

        $type = $input['type'] ?? null;
        $eventClass = is_string($type) ? $this->registry->eventClassOf($type) : null;

        if ($eventClass === null) {
            throw new BadRequestHttpException('invalid event received: unknown type');
        }

        try {
            $event = $this->serializer->denormalize($input['data'] ?? null, $eventClass);
        } catch (CommsSerializationException) {
            throw new BadRequestHttpException('invalid event received: unable to decode');
        }

        $response = $this->dispatch($event);

        $responseClass = $this->registry->responseClassOf($type);
        if ($response !== null && ($responseClass === null || !$response instanceof $responseClass)) {
            throw new \LogicException(
                'comms event ' . $eventClass . ' listener set a response of type ' . $response::class .
                ', expected ' . ($responseClass ?? 'no response')
            );
        }

        $body = CommsSerializer::jsonEncode([
            'v' => Comms::VERSION,
            'id' => $id,
            'at' => time(),
            'data' => $response !== null ? $this->serializer->normalize($response) : null,
        ]);

        return new JsonResponse($body, json: true, headers: [
            'X-Signature' => $this->comms->signature(Comms::RESPONSE_SIGNATURE_PREFIX . $body),
        ]);
    }

    /**
     * Requests from senders that do not support v2 yet.
     * unserialize() is restricted to the registry's allowlist.
     * No replay protection here: legacy requests have no unique id
     * (identical requests in the same second have identical signatures).
     * @param array<mixed> $input
     * @deprecated remove in the next major version
     */
    private function handleLegacy(array $input): JsonResponse
    {
        $eventSerialized = $input['event'] ?? null;

        try {
            $event = is_string($eventSerialized) ?
                @unserialize($eventSerialized, ['allowed_classes' => $this->registry->legacyAllowedClasses()]) :
                false;
        } catch (\Throwable) {
            $event = false;
        }

        if (!$event instanceof AbstractEvent) {
            throw new BadRequestHttpException('invalid event received: unable to unserialize');
        }

        $response = $this->dispatch($event);

        return new JsonResponse([
            'response' => serialize($response)
        ]);
    }

    private function rejectReplay(string $id): void
    {
        $item = $this->cache->getItem(self::REPLAY_CACHE_PREFIX . $id);

        if ($item->isHit()) {
            throw new ConflictHttpException('replayed request');
        }

        // a request is only valid within ±MAX_CLOCK_SKEW, so remembering it for 2x that covers the whole window
        $item->set(true);
        $item->expiresAfter(Comms::MAX_CLOCK_SKEW * 2);
        $this->cache->save($item);
    }

    /**
     * @param AbstractEvent<object|null> $event
     */
    private function dispatch(AbstractEvent $event): ?object
    {
        $this->ed->dispatch($event);

        $error = $event->getError();
        if ($error !== null) {
            throw new HttpException($error['code'], $error['message']);
        }

        return $event->getResponse();
    }

}
