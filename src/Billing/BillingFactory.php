<?php

namespace Hyvor\Internal\Billing;

use Hyvor\Internal\InternalConfig;
use Hyvor\Internal\InternalFake;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class BillingFactory
{

    public function __construct(
        private InternalConfig $internalConfig,
        private Billing $billing,
        #[Autowire('%kernel.environment%')]
        private string $env,
    ) {
    }

    public function create(): BillingInterface
    {
        if ($this->internalConfig->isFake() && InternalFake::isAllowedInEnv($this->env)) {
            $fake = InternalFake::getInstance();
            return new BillingFake(
                $this->internalConfig,
                fn ($organizationIds, $component) => $fake->licenses($organizationIds, $component),
            );
        }
        return $this->billing;
    }

}
