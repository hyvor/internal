<?php

namespace Hyvor\Internal\Auth;

use Hyvor\Internal\Auth\Dto\Me;
use Hyvor\Internal\Auth\Dto\Organization;
use Hyvor\Internal\Bundle\Comms\CommsInterface;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\Organization\GetOrganizations;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetMe;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetUsers;
use Hyvor\Internal\Bundle\Comms\Exception\CommsApiFailedException;
use Hyvor\Internal\Component\InstanceUrlResolver;
use Symfony\Component\HttpFoundation\Request;

/**
 * @phpstan-import-type AuthUserArray from AuthUser
 */
class Auth implements AuthInterface
{

    public const string HYVOR_SESSION_COOKIE_NAME = 'authsess';

    public function __construct(
        private InstanceUrlResolver $instanceUrlResolver,
        private CommsInterface $comms,
    ) {
    }

    /**
     * @throws CommsApiFailedException
     */
    public function me(Request $request): ?Me
    {
        $cookie = $request->cookies->get(self::HYVOR_SESSION_COOKIE_NAME);

        if (!$cookie) {
            return null;
        }

        $response = $this->comms->send(new GetMe($cookie));

        $user = $response->getUser();

        if (!$user) {
            return null;
        }

        return new Me(
            $user, 
            $response->getOrganization(),
            $response->getSessionId(),
        );
    }

    /**
     * @param int[] $organizationIds
     * @return array<int, Organization> Indexed by organization ID.
     * @throws CommsApiFailedException
     */
    public function organizations(
        array $organizationIds,
        bool $includeBillingInfo = false,
        bool $includeCreatedUser = false,
    ): array
    {
        $response = $this->comms->send(new GetOrganizations(
            $organizationIds,
            $includeBillingInfo,
            $includeCreatedUser,
        ));

        return $response->getOrganizations();
    }

    public function authUrl(string $page, null|string|Request $redirect = null): string
    {
        $redirect = self::resolveRedirect($redirect);
        $redirectQuery = $redirect ? '?redirect=' . urlencode($redirect) : '';
        return $this->instanceUrlResolver->publicUrlOfCore() . '/' . $page . $redirectQuery;
    }

    public static function resolveRedirect(null|string|Request $redirect): ?string
    {
        if (is_string($redirect)) {
            return $redirect;
        } elseif ($redirect instanceof Request) {
            return $redirect->getUri();
        }
        return null;
    }

    /**
     * @param iterable<int> $ids
     * @return array<int, AuthUser>
     * @throws CommsApiFailedException
     */
    public function fromIds(iterable $ids)
    {
        $ids = (array) $ids;

        if (count($ids) === 0) {
            return [];
        }

        /** @var array<int, AuthUser> $users */
        $users = $this->comms->send(GetUsers::byIds($ids))->getUsers();
        return $users;
    }

    public function fromId(int $id): ?AuthUser
    {
        return $this->fromIds([$id])[$id] ?? null;
    }

    /**
     * @param iterable<string> $emails
     * @return array<string, AuthUser[]>
     */
    public function fromEmails(iterable $emails): array
    {
        $emails = (array) $emails;

        if (count($emails) === 0) {
            return [];
        }

        /** @var array<string, AuthUser> $users email => AuthUser */
        $users = $this->comms->send(GetUsers::byEmails($emails))->getUsers();

        // convert it to email => AuthUser[]
        return array_map(fn($user) => [$user], $users);
    }

    public function fromEmail(string $email): array
    {
        return $this->fromEmails([$email])[$email] ?? [];
    }

    /**
     * @param iterable<string> $usernames
     * @return array<string, AuthUser>
     */
    public function fromUsernames(iterable $usernames): array
    {
        $usernames = (array) $usernames;

        if (count($usernames) === 0) {
            return [];
        }

        /** @var array<string, AuthUser> $users */
        $users = $this->comms->send(GetUsers::byUsernames($usernames))->getUsers();
        return $users;
    }

    public function fromUsername(string $username): ?AuthUser
    {
        return $this->fromUsernames([$username])[$username] ?? null;
    }

}
