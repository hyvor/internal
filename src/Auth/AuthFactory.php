<?php

namespace Hyvor\Internal\Auth;

use Hyvor\Internal\Auth\Oidc\OidcAuth;
use Hyvor\Internal\InternalConfig;
use Hyvor\Internal\InternalFake;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class AuthFactory
{

    public function __construct(
        private InternalConfig $internalConfig,
        private Auth $hyvorAuth,
        private OidcAuth $oidcAuth,
        #[Autowire('%kernel.environment%')]
        private string $env,
    ) {
    }

    public function create(): AuthInterface
    {
        if ($this->internalConfig->getDeployment()->isCloud()) {
            if ($this->internalConfig->isFake() && InternalFake::isAllowedInEnv($this->env)) {
                $fake = InternalFake::getInstance();
                return new AuthFake($fake->user(), $fake->organization(), $fake->usersDatabase());
            }
            return $this->hyvorAuth;
        }

        return $this->oidcAuth;
    }

}
