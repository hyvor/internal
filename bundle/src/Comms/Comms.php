<?php

namespace Hyvor\Internal\Bundle\Comms;

use Hyvor\Internal\Bundle\Comms\Async\AsyncCommsMessage;
use Hyvor\Internal\Bundle\Comms\Event\AbstractEvent;
use Hyvor\Internal\Bundle\Comms\Exception\CommsApiFailedException;
use Hyvor\Internal\Bundle\Comms\Exception\CommsSerializationException;
use Hyvor\Internal\Bundle\Comms\Serializer\CommsSerializer;
use Hyvor\Internal\Component\Component;
use Hyvor\Internal\Component\InstanceUrlResolver;
use Hyvor\Internal\InternalConfig;
use Symfony\Component\Clock\ClockAwareTrait;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class Comms implements CommsInterface
{

    use ClockAwareTrait;

    /**
     * Wire format version
     */
    public const int VERSION = 2;

    /**
     * Allowed clock difference (seconds) between components for the `at` timestamp
     */
    public const int MAX_CLOCK_SKEW = 300;

    /**
     * Response signatures are HMAC(key, prefix . body).
     * The prefix separates them from request signatures, so a signed response can never be replayed as a request.
     */
    public const string RESPONSE_SIGNATURE_PREFIX = "hyvor-comms-response\n";

    public function __construct(
        private HttpClientInterface $httpClient,
        private InternalConfig $internalConfig,
        private InstanceUrlResolver $instanceUrlResolver,
        private MessageBusInterface $bus,
        private CommsEventRegistry $registry,
        private CommsSerializer $serializer,
    ) {}

    /**
     * Signs with COMMS_KEY
     */
    public function signature(string $content): string
    {
        return hash_hmac('sha256', $content, $this->internalConfig->getCommsKey());
    }

    /**
     * Verifies against COMMS_KEY and COMMS_KEY_PREVIOUS
     */
    public function verifySignature(string $content, string $signature): bool
    {
        foreach ($this->internalConfig->getCommsVerificationKeys() as $key) {
            if (hash_equals(hash_hmac('sha256', $content, $key), $signature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @template TResponse of object|null
     * @template T of AbstractEvent<TResponse>
     * @param T $event
     * @param Component|null $to if null, the message's to() method MUST return exactly one component, which will be used
     * @return TResponse
     * @throws CommsApiFailedException
     */
    public function send(
        AbstractEvent $event,
        ?Component $to = null,
    ): object|null {

        $to = $this->validateAndGetTo($event, $to);
        $type = $this->registry->nameOf($event);

        $componentUrl = $this->instanceUrlResolver->privateUrlOf($to);
        $url = $componentUrl . '/api/comms/event';

        $failedPrefix = 'comms event ' . get_class($event) . ' to ' . $url . ' failed. ';

        // unique per request: binds the response to this request, and is used by the receiver
        // to reject replays. Note: resending the exact same body (ex: a retrying HTTP client)
        // would be rejected as a replay. Call send() again instead (Messenger retries do that).
        $id = bin2hex(random_bytes(16));

        try {
            $eventData = $this->serializer->normalize($event);
        } catch (CommsSerializationException $e) {
            throw new CommsApiFailedException($failedPrefix . $e->getMessage(), previous: $e);
        }

        $jsonPayload = CommsSerializer::jsonEncode([
            'at' => $this->now()->getTimestamp(),
            'v' => self::VERSION,
            'id' => $id,
            'type' => $type,
            'data' => $eventData,
            // LEGACY: for receivers that do not understand v2 yet. Remove in the next major version.
            'event' => serialize($event),
        ]);

        $headers = [
            'Content-Type' => 'application/json',
            'X-Signature' => $this->signature($jsonPayload),
        ];

        try {
            $response = $this->httpClient->request(
                'POST',
                $url,
                [
                    'headers' => $headers,
                    'body' => $jsonPayload,
                    'timeout' => 15,
                ]
            );

            $content = $response->getContent();
            $responseSignature = $response->getHeaders()['x-signature'][0] ?? null;
        } catch (TransportExceptionInterface $e) { // @codeCoverageIgnoreStart
            throw new CommsApiFailedException($failedPrefix . 'Connection error: ' . $e->getMessage());
        } catch (HttpExceptionInterface $e) {
            throw new CommsApiFailedException(
                $failedPrefix . 'Status code: ' . $e->getResponse()->getStatusCode() .
                    ' - ' . substr($e->getResponse()->getContent(false), 0, 250)
            );
        }
        // @codeCoverageIgnoreEnd

        $output = json_decode($content, true);

        if (!is_array($output)) {
            throw new CommsApiFailedException($failedPrefix . 'Decoding error: response is not a JSON object');
        }

        if (($output['v'] ?? null) === self::VERSION) {
            /** @var TResponse */
            return $this->decodeResponse($type, $id, $content, $output, $responseSignature, $failedPrefix);
        }

        /** @var TResponse */
        return $this->decodeLegacyResponse($output, $failedPrefix);
    }

    /**
     * @param array<mixed> $output
     * @throws CommsApiFailedException
     */
    private function decodeResponse(
        string $type,
        string $id,
        string $content,
        array $output,
        ?string $signature,
        string $failedPrefix,
    ): ?object {
        if ($signature === null || !$this->verifySignature(self::RESPONSE_SIGNATURE_PREFIX . $content, $signature)) {
            throw new CommsApiFailedException($failedPrefix . 'Invalid response signature');
        }

        if (($output['id'] ?? null) !== $id) {
            throw new CommsApiFailedException($failedPrefix . 'Response id does not match the request id');
        }

        $at = $output['at'] ?? null;
        $now = $this->now()->getTimestamp();
        if (!is_int($at) || abs($now - $at) > self::MAX_CLOCK_SKEW) {
            throw new CommsApiFailedException($failedPrefix . 'Response timestamp out of range');
        }

        $data = $output['data'] ?? null;

        if ($data === null) {
            return null;
        }

        $responseClass = $this->registry->responseClassOf($type);

        if ($responseClass === null) {
            throw new CommsApiFailedException($failedPrefix . 'Received a response for an event that has no response');
        }

        try {
            return $this->serializer->denormalize($data, $responseClass);
        } catch (CommsSerializationException $e) {
            throw new CommsApiFailedException($failedPrefix . 'Decoding error: ' . $e->getMessage(), previous: $e);
        }
    }

    /**
     * Response from a receiver that does not support v2 yet (unsigned, php-serialized).
     * unserialize() is restricted to the registry's allowlist so that it cannot instantiate arbitrary classes.
     * @param array<mixed> $output
     * @throws CommsApiFailedException
     * @deprecated remove in the next major version
     */
    private function decodeLegacyResponse(array $output, string $failedPrefix): ?object
    {
        $serialized = $output['response'] ?? null;

        if (!is_string($serialized)) {
            throw new CommsApiFailedException($failedPrefix . 'Decoding error: invalid response');
        }

        try {
            $response = @unserialize($serialized, ['allowed_classes' => $this->registry->legacyAllowedClasses()]);
        } catch (\Throwable) {
            $response = false;
        }

        if ($response === null) {
            return null;
        }

        if (!is_object($response) || $response instanceof \__PHP_Incomplete_Class) {
            throw new CommsApiFailedException($failedPrefix . 'Decoding error: unable to unserialize response');
        }

        return $response;
    }

    /**
     * @throws ExceptionInterface
     */
    public function sendAsync(AbstractEvent $event, ?Component $to = null, string $transport = 'async'): void
    {
        $to = $this->validateAndGetTo($event, $to);

        $message = new AsyncCommsMessage(
            $this->registry->nameOf($event),
            $this->serializer->normalize($event),
            $to->value,
        );

        $this->bus->dispatch($message, [
            new TransportNamesStamp($transport)
        ]);
    }

    protected function validateAndGetTo(AbstractEvent $event, ?Component $to): Component
    {
        $allowedFrom = $event->from();
        $allowedTo = $event->to();

        if ($to === null) {
            if (count($allowedTo) !== 1) {
                throw new \InvalidArgumentException('event to() must return exactly one component when $to is null');
            }
            $to = $allowedTo[0];
        }

        $from = $this->internalConfig->getComponent();

        if (!empty($allowedFrom) && !in_array($from, $allowedFrom, true)) {
            throw new \InvalidArgumentException("event is not allowed to be sent from component {$from->value}");
        }

        if (!empty($allowedTo) && !in_array($to, $allowedTo, true)) {
            throw new \InvalidArgumentException("event is not allowed to be sent to component {$to->value}");
        }

        return $to;
    }
}
