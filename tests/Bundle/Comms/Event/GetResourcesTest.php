<?php

namespace Hyvor\Internal\Tests\Bundle\Comms\Event;

use Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource\GetResources;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource\GetResourcesResponse;
use Hyvor\Internal\Bundle\Comms\Event\FromCore\Resource\OrganizationResource;
use Hyvor\Internal\Bundle\Comms\Serializer\CommsSerializer;
use Hyvor\Internal\Component\Component;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GetResources::class)]
#[CoversClass(GetResourcesResponse::class)]
#[CoversClass(OrganizationResource::class)]
class GetResourcesTest extends TestCase
{

    public function test_event(): void
    {
        $all = new GetResources(organizationId: 1);
        $this->assertSame(1, $all->getOrganizationId());
        $this->assertNull($all->getUserId());

        $forUser = new GetResources(organizationId: 1, userId: 2);
        $this->assertSame(2, $forUser->getUserId());

        $this->assertSame([Component::CORE], $forUser->from());
        $this->assertSame([], $forUser->to());
    }

    public function test_response(): void
    {
        $resource = new OrganizationResource(10, 'My Blog', ['website.read']);
        $withoutScopes = new OrganizationResource(11, 'Other');

        $response = new GetResourcesResponse([$resource, $withoutScopes]);

        $this->assertSame([$resource, $withoutScopes], $response->getResources());
        $this->assertSame(10, $resource->getId());
        $this->assertSame('My Blog', $resource->getName());
        $this->assertSame(['website.read'], $resource->getScopes());
        $this->assertNull($withoutScopes->getScopes());
    }

    public function test_survives_serialization(): void
    {
        $response = new GetResourcesResponse([new OrganizationResource(10, 'My Blog', ['website.read'])]);

        $serializer = new CommsSerializer();
        $decoded = $serializer->denormalize($serializer->normalize($response), GetResourcesResponse::class);

        $this->assertEquals($response, $decoded);
    }

}
