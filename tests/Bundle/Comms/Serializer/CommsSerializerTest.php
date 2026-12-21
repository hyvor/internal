<?php

namespace Hyvor\Internal\Tests\Bundle\Comms\Serializer;

use Hyvor\Internal\Auth\AuthUser;
use Hyvor\Internal\Auth\AuthUserOrganization;
use Hyvor\Internal\Auth\Dto\Organization;
use Hyvor\Internal\Billing\License\BlogsLicense;
use Hyvor\Internal\Billing\License\CoreLicense;
use Hyvor\Internal\Billing\License\License;
use Hyvor\Internal\Billing\License\Resolved\ResolvedComplimentaryLicense;
use Hyvor\Internal\Billing\License\Resolved\ResolvedComplimentaryLicenseType;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicense;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicenseSubscription;
use Hyvor\Internal\Billing\License\Resolved\ResolvedLicenseType;
use Hyvor\Internal\Billing\License\TalkLicense;
use Hyvor\Internal\Bundle\Comms\CommsEventRegistry;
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
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetUsersResponse;
use Hyvor\Internal\Bundle\Comms\Exception\CommsSerializationException;
use Hyvor\Internal\Bundle\Comms\Ping\PingEvent;
use Hyvor\Internal\Bundle\Comms\Serializer\CommsSerializer;
use Hyvor\Internal\Bundle\Comms\Serializer\LicenseNormalizer;
use Hyvor\Internal\Component\Component;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CommsSerializer::class)]
#[CoversClass(LicenseNormalizer::class)]
class CommsSerializerTest extends TestCase
{

    /**
     * Realistic instances of every registered event and response.
     * When you add an event to the CommsEventRegistry, add it (and its response) here.
     * @return iterable<string, array{object}>
     */
    public static function objects(): iterable
    {
        $user = new AuthUser(
            id: 1,
            username: 'supun',
            name: 'Supun',
            email: 'supun@example.com',
            picture_url: 'https://example.com/p.png',
            language: 'en',
        );
        $user2 = new AuthUser(2, 'ishini', 'Ishini', 'ishini@example.com');

        $subscription = new ResolvedLicenseSubscription(
            id: 10,
            status: 'active',
            monthlyPrice: 10.0, // float with zero fraction
            isAnnual: true,
            plan: 'premium',
            planVersion: 2,
            planReadableName: 'Premium',
            cancelAt: new \DateTimeImmutable('2027-01-01 10:00:00', new \DateTimeZone('UTC')),
            isLegacyPaddle: false,
        );
        $blogsLicense = new BlogsLicense(
            users: 3,
            storage: 1_000_000,
            aiCost: 500,
            seoAnalysis: true,
            linkAnalysis: false,
            blogs: -1,
            noBranding: true,
            languages: 2,
        );
        $subscribed = new ResolvedLicense(
            ResolvedLicenseType::SUBSCRIPTION,
            $blogsLicense,
            $subscription,
            null,
            [
                new ResolvedComplimentaryLicense(
                    Component::CORE,
                    ResolvedComplimentaryLicenseType::SUBSCRIPTION,
                    TalkLicense::trial(),
                ),
            ]
        );
        $trial = new ResolvedLicense(
            ResolvedLicenseType::TRIAL,
            BlogsLicense::trial(),
            trialEndsAt: new \DateTimeImmutable('2026-12-31 23:59:59.123456', new \DateTimeZone('+05:30')),
        );
        $none = new ResolvedLicense(ResolvedLicenseType::NONE);
        $core = new ResolvedLicense(ResolvedLicenseType::SUBSCRIPTION, new CoreLicense());

        $orgWithExtras = new Organization(1, 'HYVOR', 5);
        $orgWithExtras->setCreatedUser($user);
        $orgWithExtras->setBillingEmail('billing@example.com');
        $orgWithExtras->setBillingAddress([
            'line1' => '1 Main St',
            'city' => 'Colombo',
            'state' => 'Western',
            'postal_code' => '00100',
            'country' => 'LK',
        ]);
        $orgWithExtras->setHasPaymentMethod(true);
        // created_user is left uninitialized
        $orgPlain = new Organization(2, 'Other', 1);

        yield 'PingEvent' => [new PingEvent()];

        yield 'LicenseChanged' => [new LicenseChanged(1, Component::BLOGS, $trial, $subscribed)];
        yield 'MemberRemoved' => [new MemberRemoved(1, 2)];
        yield 'GetResources' => [new GetResources(1, 2)];
        yield 'GetResources without user' => [new GetResources(1)];
        yield 'GetResourcesResponse' => [
            new GetResourcesResponse([
                new OrganizationResource(10, 'My Blog', ['website.read']),
                new OrganizationResource(11, 'Other'),
            ])
        ];
        yield 'UserDeleted' => [new UserDeleted(1)];

        yield 'CreateSubscription' => [new CreateSubscription(1, Component::BLOGS, 'premium')];
        yield 'CreateSubscriptionResponse' => [new CreateSubscriptionResponse(5)];
        yield 'RecordMeteredUsage' => [
            new RecordMeteredUsage(Component::RELAY, 1, 100, new \DateTimeImmutable('2026-12-01'), true)
        ];
        yield 'GetJwtToken' => [new GetJwtToken(1, Component::RELAY, ['emails.send', 'domains.read'])];
        yield 'GetJwtTokenResponse' => [
            new GetJwtTokenResponse('jwt.token', new \DateTimeImmutable('2026-12-19 10:00:00'))
        ];
        yield 'GetLicenses' => [new GetLicenses([1, 2], Component::BLOGS)];
        yield 'GetLicensesResponse' => [
            new GetLicensesResponse([1 => $subscribed, 2 => $trial, 3 => $none, 4 => $core])
        ];
        yield 'GetOrganizations' => [new GetOrganizations([1, 2], true, true)];
        yield 'GetOrganizationsResponse' => [
            new GetOrganizationsResponse([1 => $orgWithExtras, 2 => $orgPlain])
        ];
        yield 'VerifyMember' => [new VerifyMember(1, 2)];
        yield 'VerifyMemberResponse' => [new VerifyMemberResponse(true, 'admin')];
        yield 'VerifyMemberResponse not member' => [new VerifyMemberResponse(false, null)];
        yield 'EnsureMembers' => [new EnsureMembers(1, [1, 2])];
        yield 'InitOrg' => [new InitOrg(1)];
        yield 'InitOrgResponse' => [new InitOrgResponse(3)];
        yield 'ResourceCreated' => [
            new ResourceCreated(Component::BLOGS, 1, new \DateTimeImmutable('2026-12-19 10:00:00'))
        ];
        yield 'ResourceCreated without at' => [new ResourceCreated(Component::BLOGS, 1)];
        yield 'GetMe' => [new GetMe('cookie-value')];
        yield 'GetMeResponse' => [
            new GetMeResponse($user, new AuthUserOrganization(1, 'HYVOR', 'admin'), 99)
        ];
        yield 'GetMeResponse logged out' => [new GetMeResponse()];
        yield 'GetUsers by ids' => [GetUsers::byIds([1, 2])];
        yield 'GetUsers by emails' => [GetUsers::byEmails(['supun@example.com'])];
        yield 'GetUsersResponse by id' => [new GetUsersResponse([1 => $user, 2 => $user2])];
        yield 'GetUsersResponse by email' => [
            new GetUsersResponse(['supun@example.com' => $user, 'ishini@example.com' => $user2])
        ];
        yield 'GetUsersResponse empty' => [new GetUsersResponse([])];
    }

    #[DataProvider('objects')]
    public function test_round_trip(object $object): void
    {
        $serializer = new CommsSerializer();

        $json = CommsSerializer::jsonEncode($serializer->normalize($object));
        $decoded = $serializer->denormalize(json_decode($json, true), $object::class);

        $this->assertEquals($object, $decoded);
    }

    public function test_every_registered_event_and_response_is_covered(): void
    {
        $covered = [];
        foreach (self::objects() as [$object]) {
            $covered[$object::class] = true;
        }

        foreach (new CommsEventRegistry()->all() as $name => [$eventClass, $responseClass]) {
            $this->assertArrayHasKey($eventClass, $covered, "add a $eventClass ($name) fixture to objects()");
            if ($responseClass !== null) {
                $this->assertArrayHasKey($responseClass, $covered, "add a $responseClass fixture to objects()");
            }
        }
    }

    public function test_keeps_timezone_and_microseconds(): void
    {
        $serializer = new CommsSerializer();
        $date = new \DateTimeImmutable('2026-12-31 23:59:59.123456', new \DateTimeZone('+05:30'));

        $data = $serializer->normalize(new GetJwtTokenResponse('t', $date));
        $this->assertSame('2026-12-31T23:59:59.123456+05:30', $data['expiresAt']);

        $decoded = $serializer->denormalize($data, GetJwtTokenResponse::class);
        $this->assertSame($date->format('Y-m-d H:i:s.u P'), $decoded->getExpiresAt()->format('Y-m-d H:i:s.u P'));
    }

    public function test_keeps_float_fraction(): void
    {
        $json = CommsSerializer::jsonEncode(['price' => 10.0]);
        $this->assertSame('{"price":10.0}', $json);
    }

    public function test_does_not_include_event_response_and_error(): void
    {
        $event = new UserDeleted(1);
        $event->setError('error');

        $this->assertSame(['userId' => 1], new CommsSerializer()->normalize($event));
    }

    public function test_license_shape(): void
    {
        $data = new CommsSerializer()->normalize(new ResolvedLicense(ResolvedLicenseType::TRIAL, TalkLicense::trial()));

        $this->assertIsArray($data['license']);
        $this->assertSame('talk', $data['license']['component']);
        $this->assertSame(get_object_vars(TalkLicense::trial()), $data['license']['props']);
    }

    public function test_license_fills_defaults_for_missing_properties(): void
    {
        // ex: sender is on an older version that does not have a property yet
        $data = new CommsSerializer()->normalize(new ResolvedLicense(ResolvedLicenseType::TRIAL, BlogsLicense::trial()));
        assert(is_array($data['license']) && is_array($data['license']['props']));
        unset($data['license']['props']['languages']);
        $data['license']['props']['unknownProperty'] = 5;

        $decoded = new CommsSerializer()->denormalize($data, ResolvedLicense::class);

        $this->assertInstanceOf(BlogsLicense::class, $decoded->license);
        $this->assertSame(0, $decoded->license->languages);
    }

    #[DataProvider('invalidLicenses')]
    public function test_rejects_invalid_license(mixed $license): void
    {
        $this->expectException(CommsSerializationException::class);

        new CommsSerializer()->denormalize(['type' => 'trial', 'license' => $license], ResolvedLicense::class);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidLicenses(): iterable
    {
        yield 'not an array' => ['blogs'];
        yield 'no component' => [['props' => []]];
        yield 'no props' => [['component' => 'blogs']];
        yield 'unknown component' => [['component' => 'evil', 'props' => []]];
    }

    public function test_rejects_concrete_license_type_mismatch(): void
    {
        $this->expectException(CommsSerializationException::class);
        $this->expectExceptionMessage('license of component talk is not a ' . BlogsLicense::class);

        new CommsSerializer()->denormalize(['component' => 'talk', 'props' => []], BlogsLicense::class);
    }

    public function test_rejects_non_array_data(): void
    {
        $this->expectException(CommsSerializationException::class);
        $this->expectExceptionMessage('data must be an array');

        new CommsSerializer()->denormalize('string', UserDeleted::class);
    }

    public function test_rejects_invalid_enum(): void
    {
        $this->expectException(CommsSerializationException::class);

        new CommsSerializer()->denormalize(['userId' => 1, 'component' => 'nope'], GetJwtToken::class);
    }

    public function test_normalize_fails_for_unmapped_license(): void
    {
        $license = new class extends License {
            public static function trial(): static
            {
                return new static();
            }
        };

        $this->expectException(CommsSerializationException::class);
        $this->expectExceptionMessage('is not mapped to a component');

        new CommsSerializer()->normalize(new ResolvedLicense(ResolvedLicenseType::TRIAL, $license));
    }

}
