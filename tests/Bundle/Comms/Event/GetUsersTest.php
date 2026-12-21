<?php

namespace Hyvor\Internal\Tests\Bundle\Comms\Event;

use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetUsers;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetUsersBy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GetUsers::class)]
class GetUsersTest extends TestCase
{

    public function test_by_ids_dedupes_values(): void
    {
        $event = GetUsers::byIds([3 => 1, 5 => 2, 7 => 1]);

        $this->assertSame(GetUsersBy::ID, $event->getBy());
        $this->assertSame([1, 2], $event->getValues());
    }

    public function test_by_emails_dedupes_values(): void
    {
        $event = GetUsers::byEmails(['a@hyvor.com', 'b@hyvor.com', 'a@hyvor.com']);

        $this->assertSame(GetUsersBy::EMAIL, $event->getBy());
        $this->assertSame(['a@hyvor.com', 'b@hyvor.com'], $event->getValues());
    }

    public function test_by_usernames_dedupes_values(): void
    {
        $event = GetUsers::byUsernames(['a', 'a', 'b']);

        $this->assertSame(GetUsersBy::USERNAME, $event->getBy());
        $this->assertSame(['a', 'b'], $event->getValues());
    }

}
