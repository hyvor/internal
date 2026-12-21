<?php

namespace Hyvor\Internal\Bundle\Comms\Serializer;

use Hyvor\Internal\Billing\License\License;
use Hyvor\Internal\Component\Component;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * License is abstract (BlogsLicense, TalkLicense, ...), so the concrete class has to travel with the data.
 * Instead of a class name, the component is sent, and the class is resolved using Component::license(),
 * which acts as the allowlist. License::fromArray() fills defaults for properties the sender
 * does not know about yet (ex: sender is on an older version).
 *
 * Shape: {"component": "blogs", "props": {"users": 3, ...}}
 */
class LicenseNormalizer implements NormalizerInterface, DenormalizerInterface
{

    /**
     * @param array<mixed> $context
     * @return array{component: string, props: array<string, mixed>}
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        assert($data instanceof License);

        $component = self::componentOf($data::class);

        if ($component === null) {
            throw new NotNormalizableValueException('license class ' . $data::class . ' is not mapped to a component');
        }

        return [
            'component' => $component->value,
            'props' => get_object_vars($data),
        ];
    }

    /**
     * @param array<mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof License;
    }

    /**
     * @param array<mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): License
    {
        if (
            !is_array($data) ||
            !is_string($data['component'] ?? null) ||
            !is_array($data['props'] ?? null)
        ) {
            throw new NotNormalizableValueException('invalid license data');
        }

        $component = Component::tryFrom($data['component']);

        if ($component === null) {
            throw new NotNormalizableValueException('invalid license component: ' . $data['component']);
        }

        $licenseClass = $component->license();

        if (!is_a($licenseClass, $type, true)) {
            throw new NotNormalizableValueException("license of component {$component->value} is not a $type");
        }

        return $licenseClass::fromArray($data['props']);
    }

    /**
     * @param array<mixed> $context
     */
    public function supportsDenormalization(
        mixed $data,
        string $type,
        ?string $format = null,
        array $context = []
    ): bool {
        return is_a($type, License::class, true);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [License::class => true];
    }

    /**
     * @param class-string<License> $licenseClass
     */
    private static function componentOf(string $licenseClass): ?Component
    {
        foreach (Component::cases() as $component) {
            if ($component->license() === $licenseClass) {
                return $component;
            }
        }
        return null;
    }

}
