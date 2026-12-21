<?php

namespace Hyvor\Internal\Tests\Unit;

use Hyvor\Internal\Component\Component;
use Hyvor\Internal\Deployment;
use Hyvor\Internal\InternalConfig;
use Hyvor\Internal\Tests\SymfonyTestCase;

class InternalConfigTest extends SymfonyTestCase
{

    public function test_internal_config(): void
    {
        $internalConfig = new InternalConfig(
            appSecret: 'c2VjcmV0',
            commsKey: base64_encode('commskey'),
            component: 'core',
            deployment: 'cloud',
            instance: 'https://hyvor.com',
            privateInstance: 'https://hyvor.internal',
            fake: false,
            i18nFolder: 'i18n',
            i18nDefaultLocale: 'en',
            sudoPermissionEnum: null,
            sudoRoleEnum: null
        );

        $this->assertSame('c2VjcmV0', $internalConfig->getAppSecretRaw());
        $this->assertSame('secret', $internalConfig->getAppSecret());
        $this->assertSame('commskey', $internalConfig->getCommsKey());
        $this->assertSame(Component::CORE, $internalConfig->getComponent());
        $this->assertSame('https://hyvor.com', $internalConfig->getInstance());
        $this->assertSame('https://hyvor.internal', $internalConfig->getPrivateInstance());
        $this->assertSame('https://hyvor.internal', $internalConfig->getPrivateInstanceWithFallback());
        $this->assertFalse($internalConfig->isFake());
        $this->assertSame('i18n', $internalConfig->getI18nFolder());
        $this->assertSame('en', $internalConfig->getI18nDefaultLocale());
        $this->assertSame(Deployment::CLOUD, $internalConfig->getDeployment());
        $this->assertSame(null, $internalConfig->getSudoPermissionEnum());
        $this->assertSame(null, $internalConfig->getSudoRoleEnum());
    }

    public function test_internal_config_i18n_realpath(): void
    {
        $internalConfig = new InternalConfig(
            appSecret: 'c2VjcmV0',
            commsKey: 'commskey',
            component: 'core',
            deployment: 'cloud',
            instance: 'https://hyvor.com',
            privateInstance: 'https://hyvor.internal',
            fake: false,
            i18nFolder: __DIR__ . '/Resource',
            i18nDefaultLocale: 'en',
            sudoPermissionEnum: null,
            sudoRoleEnum: null
        );
        $this->assertStringEndsWith('/tests/Unit/Resource', $internalConfig->getI18nFolder());
    }

    private function configWithPrevious(string $previous): InternalConfig
    {
        return new InternalConfig(
            appSecret: 'c2VjcmV0',
            commsKey: base64_encode('current'),
            component: 'core',
            deployment: 'cloud',
            instance: 'https://hyvor.com',
            privateInstance: null,
            fake: false,
            i18nFolder: 'i18n',
            i18nDefaultLocale: 'en',
            sudoPermissionEnum: null,
            sudoRoleEnum: null,
            commsKeyPrevious: $previous,
        );
    }

    public function test_comms_key_previous(): void
    {
        $none = $this->configWithPrevious('');
        $this->assertSame('current', $none->getCommsKey());
        $this->assertSame([], $none->getCommsKeyPrevious());
        $this->assertSame(['current'], $none->getCommsVerificationKeys());

        $one = $this->configWithPrevious(base64_encode('old'));
        $this->assertSame('current', $one->getCommsKey());
        $this->assertSame(['old'], $one->getCommsKeyPrevious());
        $this->assertSame(['current', 'old'], $one->getCommsVerificationKeys());

        $many = $this->configWithPrevious(' ' . base64_encode('old1') . ' ,, ' . base64_encode('old2') . ',');
        $this->assertSame(['old1', 'old2'], $many->getCommsKeyPrevious());
        $this->assertSame(['current', 'old1', 'old2'], $many->getCommsVerificationKeys());
    }

    public function test_comms_key_previous_rejects_invalid_base64(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('COMMS_KEY_PREVIOUS contains an invalid base64 key');

        $this->configWithPrevious(base64_encode('old') . ',not base64!')->getCommsKeyPrevious();
    }

    public function test_comms_verification_keys_without_comms_key(): void
    {
        $config = new InternalConfig(
            appSecret: 'c2VjcmV0',
            commsKey: '',
            component: 'core',
            deployment: 'cloud',
            instance: 'https://hyvor.com',
            privateInstance: null,
            fake: false,
            i18nFolder: 'i18n',
            i18nDefaultLocale: 'en',
            sudoPermissionEnum: null,
            sudoRoleEnum: null,
            commsKeyPrevious: base64_encode('old'),
        );
        $this->assertSame(['old'], $config->getCommsVerificationKeys());
    }

}
