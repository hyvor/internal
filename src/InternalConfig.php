<?php

namespace Hyvor\Internal;

use Hyvor\Internal\Component\Component;
use Hyvor\Internal\Sudo\SudoPermissionInterface;
use Hyvor\Internal\Sudo\SudoRoleInterface;

class InternalConfig
{

    public function __construct(

        /**
         * This is APP_KEY in laravel, which is base64:<key>
         * and APP_SECRET in symfony which is <key> in base64
         */
        private string $appSecret,

        /**
         * COMMS_KEY env variable, which is used for encrypting communication in the Comms API
         * between the components
         * Previously, the app secret was used in the internal API, but to prevent all apps needing the same app secret,
         * the Comms API uses a separate key
         * Generated using: openssl rand -base64 32
         */
        private string $commsKey,

        /**
         * Component name
         */
        private string $component,

        /**
         * 'cloud' or 'on-prem'
         * env: DEPLOYMENT
         */
        private string $deployment,
        private string $instance,
        private ?string $privateInstance,
        private bool $fake,

        /**
         * I18N
         */
        private string $i18nFolder,
        private ?string $i18nDefaultLocale,

        /**
         * @var ?class-string<\BackedEnum & SudoPermissionInterface>
         */
        private ?string $sudoPermissionEnum,

        /**
         * @var ?class-string<\BackedEnum & SudoRoleInterface>
         */
        private ?string $sudoRoleEnum,

        /**
         * COMMS_KEY_PREVIOUS env variable: comma-separated, base64-encoded previous COMMS_KEYs
         * They are only used to VERIFY signatures (never to sign), so that COMMS_KEY can be rotated
         * without downtime. See COMMS.md for the rotation steps.
         */
        private string $commsKeyPrevious = '',
    ) {
    }

    public function getAppSecretRaw(): string
    {
        return $this->appSecret;
    }

    public function getAppSecret(): string
    {
        return base64_decode($this->appSecret);
    }

    /**
     * The key used to sign Comms requests and responses
     */
    public function getCommsKey(): string
    {
        return base64_decode($this->commsKey);
    }

    /**
     * Decoded COMMS_KEY_PREVIOUS keys
     * @return list<string>
     */
    public function getCommsKeyPrevious(): array
    {
        $keys = [];

        foreach (explode(',', $this->commsKeyPrevious) as $key) {
            $key = trim($key);

            if ($key === '') {
                continue;
            }

            $decoded = base64_decode($key, true);

            if ($decoded === false || $decoded === '') {
                throw new \InvalidArgumentException('COMMS_KEY_PREVIOUS contains an invalid base64 key');
            }

            $keys[] = $decoded;
        }

        return $keys;
    }

    /**
     * Keys that are accepted when verifying Comms signatures: COMMS_KEY first, then COMMS_KEY_PREVIOUS
     * @return list<string>
     */
    public function getCommsVerificationKeys(): array
    {
        $current = $this->getCommsKey();
        $keys = $current === '' ? [] : [$current];
        return [...$keys, ...$this->getCommsKeyPrevious()];
    }

    public function getComponent(): Component
    {
        return Component::from($this->component);
    }

    public function getDeployment(): Deployment
    {
        return Deployment::from($this->deployment);
    }

    public function getInstance(): string
    {
        return $this->instance;
    }

    public function getPrivateInstance(): ?string
    {
        return $this->privateInstance;
    }

    public function getPrivateInstanceWithFallback(): string
    {
        return $this->privateInstance ?? $this->instance;
    }

    public function isFake(): bool
    {
        return $this->fake;
    }

    public function getI18nFolder(): string
    {
        $realpath = realpath($this->i18nFolder);

        if ($realpath === false) {
            return $this->i18nFolder;
        }

        return $realpath;
    }

    public function getI18nDefaultLocale(): string
    {
        return $this->i18nDefaultLocale ?? 'en-US';
    }

    /**
     * @return ?class-string<\BackedEnum & SudoPermissionInterface>
     */
    public function getSudoPermissionEnum(): ?string
    {
        return $this->sudoPermissionEnum;
    }

    /**
     * @return ?class-string<\BackedEnum & SudoRoleInterface>
     */
    public function getSudoRoleEnum(): ?string
    {
        return $this->sudoRoleEnum;
    }

}
