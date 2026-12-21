<?php

use Hyvor\Internal\Billing\BillingFake;
use Hyvor\Internal\Billing\BillingInterface;
use Hyvor\Internal\Bundle\Comms\Comms;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
        ->autowire(true)
        ->autoconfigure(true);

    // load all files as services
    $services
        ->load('Hyvor\\Internal\\Bundle\\', '../src')
        ->exclude([
            '../src/Comms/Event',
            '../src/Testing',
            '../src/TrustedProxies/TrustedProxyRanges.php',
        ]);

    $internalServices = $services
        ->load('Hyvor\\Internal\\', '../../src')
        ->exclude([
            '../../src/config.php',
            '../../src/User/AuthUserOrganization.php',
            '../../src/User/AuthUser.php',
            '../../src/Billing/Dto',
            '../../src/Billing/License',
            '../../src/Billing/Usage',
            '../../src/Metric',
            '../../src/Http',
            '../../src/routes',
            '../../src/InternalServiceProvider.php',
            '../../src/CloudApi/InternalCloudApiTokenProvider.php'
        ]);

    if ($container->env() === 'test') {
        $internalServices->public();

        // Unreferenced service used in tests
        $services->set(\Hyvor\Internal\Bundle\Mail\Component\Brand::class)->public();
        $services->set(Comms::class)->public();
    }

//    $services->load('Hyvor\\Internal\\User\\', '../../src/User');
//    $services->load('Hyvor\\Internal\\InternalApi\\', '../../src/InternalApi');
//    $services->load('Hyvor\\Internal\\Util\\', '../../src/Util');
};
