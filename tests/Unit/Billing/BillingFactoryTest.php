<?php

namespace Hyvor\Internal\Tests\Unit\Billing;

use Hyvor\Internal\Billing\Billing;
use Hyvor\Internal\Billing\BillingFactory;
use Hyvor\Internal\Billing\BillingFake;
use Hyvor\Internal\InternalConfig;
use Hyvor\Internal\Tests\SymfonyTestCase;

class BillingFactoryTest extends SymfonyTestCase
{

    public function test_fake(): void
    {
        $_ENV['HYVOR_FAKE'] = '1';

        $billingFactory = $this->container->get(BillingFactory::class);
        $this->assertInstanceOf(BillingFactory::class, $billingFactory);

        $billing = $billingFactory->create();
        $this->assertInstanceOf(BillingFake::class, $billing);

        unset($_ENV['HYVOR_FAKE']);
    }

    public function test_fake_is_ignored_outside_dev_and_test(): void
    {
        $_ENV['HYVOR_FAKE'] = '1';

        /** @var InternalConfig $config */
        $config = $this->container->get(InternalConfig::class);
        $this->assertTrue($config->isFake());

        /** @var Billing $billing */
        $billing = $this->container->get(Billing::class);

        foreach (['prod', 'staging'] as $env) {
            $factory = new BillingFactory($config, $billing, $env);
            $this->assertInstanceOf(Billing::class, $factory->create(), "env: $env");
        }

        $factory = new BillingFactory($config, $billing, 'dev');
        $this->assertInstanceOf(BillingFake::class, $factory->create());

        unset($_ENV['HYVOR_FAKE']);
    }

    public function test_real(): void
    {
        $billingFactory = $this->container->get(BillingFactory::class);
        $this->assertInstanceOf(BillingFactory::class, $billingFactory);

        $billing = $billingFactory->create();
        $this->assertInstanceOf(Billing::class, $billing);
    }

}