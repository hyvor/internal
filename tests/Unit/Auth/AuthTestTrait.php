<?php

namespace Hyvor\Internal\Tests\Unit\Auth;

use Hyvor\Internal\Auth\Auth;
use Hyvor\Internal\Auth\AuthUser;
use Hyvor\Internal\Auth\Dto\Me;
use Hyvor\Internal\Auth\Dto\Organization;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetMe;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetMeResponse;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetUsers;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetUsersBy;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetUsersResponse;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\Organization\GetOrganizations;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\Organization\GetOrganizationsResponse;
use Hyvor\Internal\Bundle\Comms\MockComms;
use Hyvor\Internal\Component\Component;
use Symfony\Component\HttpFoundation\Request;

trait AuthTestTrait
{

    private function getAuth(): Auth
    {
        /** @var Auth $auth */
        $auth = $this->getContainer()->get(Auth::class);
        return $auth;
    }

    private function requestWithCookie(string $cookie): Request
    {
        $request = Request::create('https://example.com');
        $request->cookies->set(Auth::HYVOR_SESSION_COOKIE_NAME, $cookie);
        return $request;
    }

    public function testCheckWhenNoCookieSet(): void
    {
        $this->assertNull($this->getAuth()->me($this->requestWithCookie('')));
    }

    abstract function setComms(MockComms $comms): void;

    public function testCheckWhenCookieIsSet(): void
    {
        /** @var MockComms $mockComms */
        $mockComms = $this->getContainer()->get(MockComms::class);
        $mockComms->addResponse(GetMe::class, new GetMeResponse(
            user: AuthUser::fromArray([
                'id' => 1,
                'name' => 'test',
                'username' => 'test',
                'email' => 'test@test.com'
            ])
        ));
        $this->setComms($mockComms);

        $me = $this->getAuth()->me($this->requestWithCookie('test-cookie'));

        $this->assertInstanceOf(Me::class, $me);

        $user = $me->getUser();
        $this->assertInstanceOf(AuthUser::class, $user);
        $this->assertEquals(1, $user->id);
        $this->assertEquals('test', $user->name);
        $this->assertEquals('test', $user->username);
        $this->assertEquals('test@test.com', $user->email);

        $mockComms->assertSent(GetMe::class, Component::CORE,
            eventValidator: fn ($me) => $this->assertSame('test-cookie', $me->getCookie()));
    }

    public function testReturnsFalseWhenUserIsNull(): void
    {
        /** @var MockComms $mockComms */
        $mockComms = $this->getContainer()->get(MockComms::class);
        $mockComms->addResponse(GetMe::class, new GetMeResponse(
            user: null
        ));
        $mockComms->addResponse(GetOrganizations::class, new GetOrganizationsResponse(
            organizations: []
        ));
        $this->setComms($mockComms);
        $this->assertNull($this->getAuth()->me($this->requestWithCookie('test')));
    }

    public function test_auth_url(): void
    {
        $auth = $this->getAuth();

        $this->assertSame(
            'https://hyvor.com/login',
            $auth->authUrl('login')
        );

        $this->assertSame(
            'https://hyvor.com/login?redirect=https%3A%2F%2Fexample.com',
            $auth->authUrl('login', 'https://example.com')
        );

        $request = Request::create('https://example.com/path/to/page');

        $this->assertSame(
            'https://hyvor.com/signup?redirect=https%3A%2F%2Fexample.com%2Fpath%2Fto%2Fpage',
            $auth->authUrl('signup', $request)
        );
    }

    public function test_from_ids_empty(): void
    {
        $empty = $this->getAuth()->fromIds([]);
        $this->assertCount(0, $empty);
    }


    /**
     * @param array<int|string, AuthUser> $users
     */
    private function mockGetUsers(array $users): MockComms
    {
        /** @var MockComms $mockComms */
        $mockComms = $this->getContainer()->get(MockComms::class);
        $mockComms->addResponse(GetUsers::class, new GetUsersResponse($users));
        $this->setComms($mockComms);
        return $mockComms;
    }

    /**
     * @param array<int|string> $values
     */
    private function assertGetUsersSent(MockComms $mockComms, GetUsersBy $by, array $values): void
    {
        $mockComms->assertSent(
            GetUsers::class,
            Component::CORE,
            eventValidator: function (GetUsers $event) use ($by, $values) {
                $this->assertSame($by, $event->getBy());
                $this->assertSame($values, $event->getValues());
            }
        );
    }

    public function testFromIds(): void
    {
        $mockComms = $this->mockGetUsers([
            1 => new AuthUser(1, 'test', 'test', 'test@hyvor.com'),
            2 => new AuthUser(2, 'test2', 'test2', 'test2@hyvor.com'),
        ]);

        $users = $this->getAuth()->fromIds([1, 2]);
        $this->assertCount(2, $users);

        $this->assertInstanceOf(AuthUser::class, $users[1]);
        $this->assertEquals(1, $users[1]->id);
        $this->assertEquals('test', $users[1]->name);
        $this->assertEquals('test', $users[1]->username);
        $this->assertEquals('test@hyvor.com', $users[1]->email);

        $this->assertInstanceOf(AuthUser::class, $users[2]);
        $this->assertEquals(2, $users[2]->id);
        $this->assertEquals('test2', $users[2]->name);
        $this->assertEquals('test2', $users[2]->username);
        $this->assertEquals('test2@hyvor.com', $users[2]->email);

        $this->assertGetUsersSent($mockComms, GetUsersBy::ID, [1, 2]);
    }

    public function testFromId(): void
    {
        $mockComms = $this->mockGetUsers([
            1 => new AuthUser(1, 'test', 'test', 'test@hyvor.com', 'https://hyvor.com/avatar.png'),
        ]);

        $user = $this->getAuth()->fromId(1);

        $this->assertInstanceOf(AuthUser::class, $user);
        $this->assertEquals(1, $user->id);
        $this->assertEquals('test', $user->name);
        $this->assertEquals('test', $user->username);
        $this->assertEquals('test@hyvor.com', $user->email);
        $this->assertEquals('https://hyvor.com/avatar.png', $user->picture_url);

        $this->assertGetUsersSent($mockComms, GetUsersBy::ID, [1]);
    }

    public function testFromIdNotFound(): void
    {
        $this->mockGetUsers([]);
        $user = $this->getAuth()->fromId(1);
        $this->assertNull($user);
    }

    public function testFromUsernames(): void
    {
        $mockComms = $this->mockGetUsers([
            'test' => new AuthUser(1, 'test', 'test', 'test@hyvor.com'),
            'test2' => new AuthUser(2, 'test2', 'test2', 'test2@hyvor.com'),
        ]);

        $users = $this->getAuth()->fromUsernames(['test', 'test2']);
        $this->assertCount(2, $users);

        $this->assertInstanceOf(AuthUser::class, $users['test']);
        $this->assertEquals(1, $users['test']->id);
        $this->assertEquals('test', $users['test']->name);
        $this->assertEquals('test', $users['test']->username);
        $this->assertEquals('test@hyvor.com', $users['test']->email);

        $this->assertInstanceOf(AuthUser::class, $users['test2']);
        $this->assertEquals(2, $users['test2']->id);
        $this->assertEquals('test2', $users['test2']->name);
        $this->assertEquals('test2', $users['test2']->username);
        $this->assertEquals('test2@hyvor.com', $users['test2']->email);

        $this->assertGetUsersSent($mockComms, GetUsersBy::USERNAME, ['test', 'test2']);
    }

    public function testFromUsername(): void
    {
        $mockComms = $this->mockGetUsers([
            'test' => new AuthUser(1, 'test', 'test', 'test@hyvor.com'),
        ]);

        $user = $this->getAuth()->fromUsername('test');

        $this->assertInstanceOf(AuthUser::class, $user);
        $this->assertEquals(1, $user->id);
        $this->assertEquals('test', $user->name);
        $this->assertEquals('test', $user->username);
        $this->assertEquals('test@hyvor.com', $user->email);

        $this->assertGetUsersSent($mockComms, GetUsersBy::USERNAME, ['test']);
    }

    public function testFromUsernameNotFound(): void
    {
        $this->mockGetUsers([]);
        $user = $this->getAuth()->fromUsername('test');
        $this->assertNull($user);
    }

    public function testFromUsernamesEmpty(): void
    {
        $this->assertSame([], $this->getAuth()->fromUsernames([]));
    }

    public function testFromEmails(): void
    {
        $mockComms = $this->mockGetUsers([
            'test@hyvor.com' => new AuthUser(1, 'test', 'test', 'test@hyvor.com'),
            'test2@hyvor.com' => new AuthUser(2, 'test2', 'test2', 'test2@hyvor.com'),
        ]);

        $users = $this->getAuth()->fromEmails(['test@hyvor.com', 'test2@hyvor.com']);
        $this->assertCount(2, $users);

        $user1 = $users['test@hyvor.com'];
        $this->assertCount(1, $user1);
        $user1 = $user1[0];

        $this->assertInstanceOf(AuthUser::class, $user1);
        $this->assertEquals(1, $user1->id);
        $this->assertEquals('test', $user1->name);
        $this->assertEquals('test', $user1->username);
        $this->assertEquals('test@hyvor.com', $user1->email);

        $user2 = $users['test2@hyvor.com'];
        $this->assertCount(1, $user2);
        $user2 = $user2[0];

        $this->assertInstanceOf(AuthUser::class, $user2);
        $this->assertEquals(2, $user2->id);
        $this->assertEquals('test2', $user2->name);
        $this->assertEquals('test2', $user2->username);
        $this->assertEquals('test2@hyvor.com', $user2->email);

        $this->assertGetUsersSent($mockComms, GetUsersBy::EMAIL, ['test@hyvor.com', 'test2@hyvor.com']);
    }

    public function testFromEmail(): void
    {
        $mockComms = $this->mockGetUsers([
            'test@hyvor.com' => new AuthUser(1, 'test', 'test', 'test@hyvor.com'),
        ]);

        $user = $this->getAuth()->fromEmail('test@hyvor.com');
        $this->assertCount(1, $user);
        $user = $user[0];

        $this->assertInstanceOf(AuthUser::class, $user);
        $this->assertEquals(1, $user->id);
        $this->assertEquals('test', $user->name);
        $this->assertEquals('test', $user->username);
        $this->assertEquals('test@hyvor.com', $user->email);

        $this->assertGetUsersSent($mockComms, GetUsersBy::EMAIL, ['test@hyvor.com']);
    }

    public function testFromEmailNotFound(): void
    {
        $this->mockGetUsers([]);
        $user = $this->getAuth()->fromEmail('test@hyvor.com');
        $this->assertCount(0, $user);
    }

    public function testFromEmailsEmpty(): void
    {
        $this->assertSame([], $this->getAuth()->fromEmails([]));
    }

    public function testOrganizations(): void
    {
        /** @var MockComms $mockComms */
        $mockComms = $this->getContainer()->get(MockComms::class);
        $mockComms->addResponse(GetOrganizations::class, new GetOrganizationsResponse(
            organizations: [
                1 => new Organization(1, 'Org One', 5),
                2 => new Organization(2, 'Org Two', 10),
            ]
        ));
        $this->setComms($mockComms);

        $organizations = $this->getAuth()->organizations([1, 2]);

        $this->assertCount(2, $organizations);
        $this->assertArrayHasKey(1, $organizations);
        $this->assertArrayHasKey(2, $organizations);

        $this->assertInstanceOf(Organization::class, $organizations[1]);
        $this->assertEquals(1, $organizations[1]->getId());
        $this->assertEquals('Org One', $organizations[1]->getName());
        $this->assertEquals(5, $organizations[1]->getMembersCount());

        $this->assertInstanceOf(Organization::class, $organizations[2]);
        $this->assertEquals(2, $organizations[2]->getId());
        $this->assertEquals('Org Two', $organizations[2]->getName());
        $this->assertEquals(10, $organizations[2]->getMembersCount());

        $mockComms->assertSent(GetOrganizations::class, Component::CORE,
            eventValidator: fn (GetOrganizations $event) => $this->assertSame([1, 2], $event->getOrganizationIds()));
    }
}
