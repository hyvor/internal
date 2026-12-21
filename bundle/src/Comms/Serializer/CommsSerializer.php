<?php

namespace Hyvor\Internal\Bundle\Comms\Serializer;

use Hyvor\Internal\Bundle\Comms\Exception\CommsSerializationException;
use Symfony\Component\PropertyInfo\Extractor\PhpStanExtractor;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyInfoExtractor;
use Symfony\Component\Serializer\Exception\ExceptionInterface;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\Normalizer\ArrayDenormalizer;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\PropertyNormalizer;
use Symfony\Component\Serializer\Serializer;

/**
 * Converts Comms events and responses to and from JSON-safe arrays.
 *
 * This is a self-contained serializer (not the app's `serializer` service) so that the wire format
 * cannot be changed by app-level normalizers or name converters.
 *
 * Security: this never instantiates a class named by the payload. It only follows the declared
 * property types of the class it is asked to decode (and the explicit License map, see LicenseNormalizer).
 * The top-level class always comes from the CommsEventRegistry.
 *
 * PropertyNormalizer is used (not ObjectNormalizer) so that object state, including private properties,
 * is transferred like serialize() did. Objects are still created through their public constructor
 * when there is one.
 */
class CommsSerializer
{

    private const string FORMAT = 'json';

    private Serializer $serializer;

    public function __construct()
    {
        $reflectionExtractor = new ReflectionExtractor();
        // PhpStanExtractor is needed for typed arrays: `array<int, Organization>`, `OrganizationResource[]`, etc.
        $phpStanExtractor = new PhpStanExtractor();

        $propertyInfo = new PropertyInfoExtractor(
            listExtractors: [$reflectionExtractor],
            typeExtractors: [$phpStanExtractor, $reflectionExtractor],
            accessExtractors: [$reflectionExtractor],
            initializableExtractors: [$reflectionExtractor],
        );

        $this->serializer = new Serializer(
            normalizers: [
                new LicenseNormalizer(),
                new BackedEnumNormalizer(),
                // keeps microseconds and the timezone offset
                new DateTimeNormalizer([DateTimeNormalizer::FORMAT_KEY => 'Y-m-d\TH:i:s.uP']),
                new ArrayDenormalizer(),
                new PropertyNormalizer(
                    // for #[Ignore] (ex: AbstractEvent::$response)
                    classMetadataFactory: new ClassMetadataFactory(new AttributeLoader()),
                    propertyTypeExtractor: $propertyInfo,
                    defaultContext: [
                        // forward-compatibility: a newer sender may add fields an older receiver does not know
                        AbstractObjectNormalizer::ALLOW_EXTRA_ATTRIBUTES => true,
                    ]
                ),
            ],
        );
    }

    /**
     * @return array<mixed>
     * @throws CommsSerializationException
     */
    public function normalize(object $object): array
    {
        try {
            $data = $this->serializer->normalize($object, self::FORMAT);
        } catch (ExceptionInterface $e) {
            throw new CommsSerializationException(
                'unable to normalize ' . $object::class . ': ' . $e->getMessage(),
                previous: $e
            );
        }

        if (!is_array($data)) {
            throw new CommsSerializationException('unable to normalize ' . $object::class . ': not an object');
        }

        return $data;
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     * @throws CommsSerializationException
     */
    public function denormalize(mixed $data, string $class): object
    {
        if (!is_array($data)) {
            throw new CommsSerializationException("unable to denormalize $class: data must be an array");
        }

        try {
            $object = $this->serializer->denormalize($data, $class, self::FORMAT);
        } catch (ExceptionInterface $e) {
            throw new CommsSerializationException(
                "unable to denormalize $class: " . $e->getMessage(),
                previous: $e
            );
        }

        if (!$object instanceof $class) {
            throw new CommsSerializationException("unable to denormalize $class"); // @codeCoverageIgnore
        }

        return $object;
    }

    /**
     * JSON-encodes a payload. Floats keep their fraction (10.0 stays a float).
     * @param array<mixed> $payload
     */
    public static function jsonEncode(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
    }

}
