# Comms API

The Comms API is used for sending and receiving messages between components. For example, when a user is deleted, core sends a message to all components to clean up resources.

## Creating an Event

- Add a new event type in the `bundle/src/Comms/Event` directory extending the `AbstractEvent`.
- Register it in `CommsEventRegistry::EVENTS` with a stable wire name (and its response class, if any).
  Events that are not registered cannot be sent or received. Never change the wire name of an existing event.
- Add fixtures of the event (and response) to `CommsSerializerTest::objects()`. The tests fail until you do.

```php
class GetLicense extends AbstractEvent
{

    public function __construct(
        public array $organizationIds,
        public Component $component
    ) {
    }

    // [] to allow any component to call this
    // or set allowed components manually
    public function from(): array
    {
        return [];
    }

    // only allow receiving from the core
    public function to(): array
    {
        return [Component::CORE];
    }
}
```

- If the message has a response, make sure to add the correct generics:

```php
/**
 * @extends AbstractEvent<GetLicensesResponse>
 */
class GetLicenses extends AbstractEvent
{}
```

## Sending an Event

You can send and event and get its typed response.

```php
use Hyvor\Internal\Bundle\Comms\Comms;

class MyService
{

    public function __construct(
        private Comms $comms,
    ) {}
    
    public function getLicense(): void
    {
        $event = new GetLicenses([1], Component::BLOGS);
        
        // since there is only one to() component, this is always sent there (CORE)
        // otherwise, you can explicitly set to: param
        $response = $this->comms->send($event);
        
        dd($response->license);
    }

}
```

## Receiving and Handling an Event

When an event is sent to a component, internally, the component's /api/comms/event endpoint is called with the JSON payload (see CommsController and the wire format below). After validation, the said event is dispatched.

To handle events, create an event listener, as you would normally do in Symfony:

```php
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\License\GetLicenses;

#[AsEventListener]
class GetLicensesEventListener
{

    public function __invoke(GetLicenses $event)
    {
        // do some processing
        
        // finally, set response
        $event->setResponse(new GetLicensesResponse(...));  
        
        // if something fails, use $event->setError() to set the error
        // message and the HTTP status code
    }

}
```

## Event and Response Classes

Events and responses are sent as JSON (see `CommsSerializer`), not with `serialize()`. Keep them simple:

- Use scalars, arrays, backed enums, `\DateTimeImmutable`, `License` and other simple DTOs.
- Add phpdoc types to arrays of objects (`@param OrganizationResource[] $resources`, `@var array<int, ResolvedLicense>`),
  otherwise they are decoded as plain arrays.
- Constructor parameter names must match property names (promoted properties do this automatically).
- New properties should have a default value, so that messages from components on older versions still decode.

## Wire Format

```
POST /api/comms/event
X-Signature: hex(HMAC-SHA256(COMMS_KEY, body))

{"at": <unix ts>, "v": 2, "id": "<32 hex chars>", "type": "<wire name>", "data": {...}, "event": "<legacy>"}
```

```
200 OK
X-Signature: hex(HMAC-SHA256(COMMS_KEY, "hyvor-comms-response\n" . body))

{"v": 2, "id": "<request id>", "at": <unix ts>, "data": {...} | null}
```

- The receiver verifies the signature before parsing, rejects `at` outside ±300 seconds, and rejects a request `id` it
  has already seen (replay protection, uses `cache.app`, so use a cache shared by all replicas, ex: Redis).
- The sender verifies the response signature, and that the response `id` and `at` match.
- `event` (php-serialized) and the `{"response": "<serialized>"}` response are the legacy format, kept so that
  components on older versions keep working during the rollout. Legacy `unserialize()` calls are restricted to the
  classes in `CommsEventRegistry::legacyAllowedClasses()`. The legacy format will be removed in the next major version.

## Async (Messenger)

`sendAsync()` dispatches an `AsyncCommsMessage`, which only contains JSON-safe data (event wire name, normalized event,
component). So, the transport can use the JSON serializer instead of PHP's `unserialize()`:

```yaml
framework:
    messenger:
        transports:
            async:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                serializer: messenger.transport.symfony_serializer
```

Only switch the serializer when the queue is empty: messages already queued with the PHP serializer cannot be read by
the JSON serializer. The deprecated `AsyncMessage` is still handled so that queued messages from older versions drain.

## Rotating COMMS_KEY

`COMMS_KEY` is the signing key. `COMMS_KEY_PREVIOUS` (optional, comma-separated, base64) contains keys that are only
accepted when verifying signatures. All components must run a version that supports `COMMS_KEY_PREVIOUS` before
rotating. Each step must be deployed to **all** components before starting the next:

1. Generate a new key (`openssl rand -base64 32`). Set `COMMS_KEY_PREVIOUS=<new>` (keep `COMMS_KEY=<old>`).
   Everyone still signs with the old key and now also accepts the new one.
2. Set `COMMS_KEY=<new>` and `COMMS_KEY_PREVIOUS=<old>`. Everyone signs with the new key. Components that are not
   updated yet accept the new key from step 1.
3. Remove `COMMS_KEY_PREVIOUS`.

