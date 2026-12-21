<?php

namespace Hyvor\Internal\Bundle\Comms;

use Hyvor\Internal\Auth\AuthUser;
use Hyvor\Internal\Auth\AuthUserOrganization;
use Hyvor\Internal\Auth\Dto\Organization;
use Hyvor\Internal\Billing\License\Resolved\ResolvedComplimentaryLicense;
use Hyvor\Internal\Billing\License\Resolved\ResolvedComplimentaryLicenseType;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicense;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicenseSubscription;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicenseType;
use Hyvor\Internal\Bundle\Comms\Event\AbstractEvent;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\License\LicenseChanged;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\Member\MemberRemoved;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource\GetResources;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource\GetResourcesResponse;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource\OrganizationResource;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\User\UserDeleted;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\Billing\CreateSubscription;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\Billing\CreateSubscriptionResponse;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\Billing\RecordMeteredUsage;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\CloudApi\GetJwtToken;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\CloudApi\GetJwtTokenResponse;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\License\GetLicenses;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\License\GetLicensesResponse;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\Organization\GetOrganizations;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\Organization\GetOrganizationsResponse;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\Organization\VerifyMember;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\Organization\VerifyMemberResponse;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\OrgMigration\EnsureMembers;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\OrgMigration\InitOrg;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\OrgMigration\InitOrgResponse;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\Resource\ResourceCreated;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetMe;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetMeResponse;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetUsers;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetUsersBy;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetUsersResponse;
use Hyvor\Internal\Bundle\Comms\Ping\PingEvent;
use Hyvor\Internal\Component\Component;

/**
 * The allowlist of Comms events.
 *
 * Every event that is sent over Comms MUST be registered here with a stable wire name.
 * The wire name (not the PHP class name) is what is sent, so classes can be moved/renamed
 * without changing the wire format. Never change a wire name of an existing event.
 *
 * The registry is also where the response class of an event is declared, since the
 * `@extends AbstractEvent<Response>` generic is not available at runtime.
 */
class CommsEventRegistry
{

    /**
     * wire name => [event class, response class or null]
     */
    private const array EVENTS = [
        'ping' => [PingEvent::class, null],

        // from core
        'license_changed' => [LicenseChanged::class, null],
        'member_removed' => [MemberRemoved::class, null],
        'get_resources' => [GetResources::class, GetResourcesResponse::class],
        'user_deleted' => [UserDeleted::class, null],

        // to core
        'create_subscription' => [CreateSubscription::class, CreateSubscriptionResponse::class],
        'record_metered_usage' => [RecordMeteredUsage::class, null],
        'get_jwt_token' => [GetJwtToken::class, GetJwtTokenResponse::class],
        'get_licenses' => [GetLicenses::class, GetLicensesResponse::class],
        'get_organizations' => [GetOrganizations::class, GetOrganizationsResponse::class],
        'verify_member' => [VerifyMember::class, VerifyMemberResponse::class],
        'ensure_members' => [EnsureMembers::class, null],
        'init_org' => [InitOrg::class, InitOrgResponse::class],
        'resource_created' => [ResourceCreated::class, null],
        'get_me' => [GetMe::class, GetMeResponse::class],
        'get_users' => [GetUsers::class, GetUsersResponse::class],
    ];

    /**
     * Classes (other than events and responses) that can appear inside events and responses.
     * Only used to restrict unserialize() in the legacy (serialized) format.
     * @deprecated remove with the legacy format
     */
    private const array LEGACY_NESTED_CLASSES = [
        \DateTimeImmutable::class,
        Component::class,
        AuthUser::class,
        AuthUserOrganization::class,
        Organization::class,
        OrganizationResource::class,
        GetUsersBy::class,
        ResolvedLicense::class,
        ResolvedLicenseType::class,
        ResolvedLicenseSubscription::class,
        ResolvedComplimentaryLicense::class,
        ResolvedComplimentaryLicenseType::class,
    ];

    /**
     * @var array<string, array{class-string<AbstractEvent>, class-string|null}>
     */
    private array $events = self::EVENTS;

    /**
     * Register an additional event. Meant for tests (test events).
     * @param class-string<AbstractEvent> $eventClass
     * @param class-string|null $responseClass
     */
    public function register(string $name, string $eventClass, ?string $responseClass = null): void
    {
        if (isset($this->events[$name]) && $this->events[$name][0] !== $eventClass) {
            throw new \InvalidArgumentException("comms event name $name is already registered");
        }

        $this->events[$name] = [$eventClass, $responseClass];
    }

    /**
     * @return array<string, array{class-string<AbstractEvent>, class-string|null}>
     */
    public function all(): array
    {
        return $this->events;
    }

    /**
     * @param AbstractEvent|class-string<AbstractEvent> $event
     * @throws \InvalidArgumentException if the event is not registered
     */
    public function nameOf(AbstractEvent|string $event): string
    {
        $class = is_string($event) ? $event : $event::class;

        foreach ($this->events as $name => [$eventClass]) {
            if ($eventClass === $class) {
                return $name;
            }
        }

        throw new \InvalidArgumentException("comms event $class is not registered in " . self::class);
    }

    /**
     * @return class-string<AbstractEvent>|null null if the name is unknown
     */
    public function eventClassOf(string $name): ?string
    {
        return $this->events[$name][0] ?? null;
    }

    /**
     * @return class-string|null null if the event has no response (or the name is unknown)
     */
    public function responseClassOf(string $name): ?string
    {
        return $this->events[$name][1] ?? null;
    }

    /**
     * Classes that unserialize() may create in the legacy (php-serialized) format.
     * @return list<class-string>
     * @deprecated remove with the legacy format
     */
    public function legacyAllowedClasses(): array
    {
        $classes = self::LEGACY_NESTED_CLASSES;

        foreach ($this->events as [$eventClass, $responseClass]) {
            $classes[] = $eventClass;
            if ($responseClass !== null) {
                $classes[] = $responseClass;
            }
        }

        foreach (Component::cases() as $component) {
            $classes[] = $component->license();
        }

        return array_values(array_unique($classes));
    }

}
