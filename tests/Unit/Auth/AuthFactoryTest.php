<?php

namespace Hyvor\Internal\Tests\Unit\Auth;

use Hyvor\Internal\Auth\Auth;
use Hyvor\Internal\Auth\AuthFactory;
use Hyvor\Internal\Auth\AuthFake;
use Hyvor\Internal\Auth\Oidc\OidcAuth;
use Hyvor\Internal\InternalConfig;
use Hyvor\Internal\Tests\SymfonyTestCase;

class AuthFactoryTest extends SymfonyTestCase
{

    public function test_create_hyvor_fake(): void
    {
        $_ENV['HYVOR_FAKE'] = '1';
        $_ENV['DEPLOYMENT'] = 'cloud';

        /** @var AuthFactory $factory */
        $factory = $this->container->get(AuthFactory::class);
        $auth = $factory->create();

        $this->assertInstanceOf(AuthFake::class, $auth);

        unset($_ENV['HYVOR_FAKE']);
        unset($_ENV['DEPLOYMENT']);
    }

    public function test_fake_is_ignored_outside_dev_and_test(): void
    {
        $_ENV['HYVOR_FAKE'] = '1';
        $_ENV['DEPLOYMENT'] = 'cloud';

        /** @var InternalConfig $config */
        $config = $this->container->get(InternalConfig::class);
        $this->assertTrue($config->isFake());

        /** @var Auth $hyvorAuth */
        $hyvorAuth = $this->container->get(Auth::class);
        /** @var OidcAuth $oidcAuth */
        $oidcAuth = $this->container->get(OidcAuth::class);

        foreach (['prod', 'staging'] as $env) {
            $factory = new AuthFactory($config, $hyvorAuth, $oidcAuth, $env);
            $this->assertInstanceOf(Auth::class, $factory->create(), "env: $env");
        }

        $factory = new AuthFactory($config, $hyvorAuth, $oidcAuth, 'dev');
        $this->assertInstanceOf(AuthFake::class, $factory->create());

        unset($_ENV['HYVOR_FAKE']);
        unset($_ENV['DEPLOYMENT']);
    }

    public function test_create_hyvor(): void
    {
        $_ENV['DEPLOYMENT'] = 'cloud';

        /** @var AuthFactory $factory */
        $factory = $this->container->get(AuthFactory::class);
        $auth = $factory->create();

        $this->assertInstanceOf(Auth::class, $auth);

        unset($_ENV['DEPLOYMENT']);
    }

    public function test_create_oidc(): void
    {
        $_ENV['DEPLOYMENT'] = 'on-prem';

        /** @var AuthFactory $factory */
        $factory = $this->container->get(AuthFactory::class);
        $auth = $factory->create();

        $this->assertInstanceOf(OidcAuth::class, $auth);

        unset($_ENV['DEPLOYMENT']);
    }

}
